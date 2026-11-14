<?php
namespace App\Services\Questions;

use DomainException;

/**
 * Normalises the public XLSX contract without changing the canonical question model.
 * Taxonomy remains bilingual; question content follows the canonical subject name.
 */
final class QuestionImportPolicy
{
    public const FULL_COLUMNS = [
        'subject_code','subject_name_en','subject_name_hi',
        'master_topic_code','master_topic_name_en','master_topic_name_hi',
        'category_code','category_name_en','category_name_hi',
        'micro_concept_code','micro_concept_name_en','micro_concept_name_hi',
        'stem_hi','option_a_hi','option_b_hi','option_c_hi','option_d_hi',
        'correct_label','explanation_hi','effective_difficulty',
        'stem_en','option_a_en','option_b_en','option_c_en','option_d_en','explanation_en',
    ];

    private const TAXONOMY_COLUMNS = [
        'subject_code','subject_name_en','subject_name_hi',
        'master_topic_code','master_topic_name_en','master_topic_name_hi',
        'category_code','category_name_en','category_name_hi',
        'micro_concept_code','micro_concept_name_en','micro_concept_name_hi',
    ];

    public static function usesFullContract(array $row): bool
    {
        return array_key_exists('subject_name_en',$row) || array_key_exists('micro_concept_code',$row);
    }

    /** Backward compatibility for rows saved by the visual editor as an options array. */
    public static function hydrateFullContractOptions(array $row): array
    {
        if(!isset($row['options'])||!is_array($row['options']))return $row;
        foreach($row['options'] as $option){
            if(!is_array($option))continue;
            $label=strtolower(trim((string)($option['label']??'')));
            if(!in_array($label,['a','b','c','d','e'],true))continue;
            foreach(['en','hi'] as $language){
                $key='option_'.$label.'_'.$language;
                if(!array_key_exists($key,$row))$row[$key]=(string)($option['text_'.$language]??'');
            }
        }
        return $row;
    }

    public static function assertFullContract(array $row): void
    {
        foreach(self::FULL_COLUMNS as $column){
            if(!array_key_exists($column,$row))
                throw new DomainException('IMPORT_TEMPLATE_COLUMN_MISSING_'.strtoupper($column));
        }
        foreach(self::TAXONOMY_COLUMNS as $column){
            if(trim((string)($row[$column]??''))==='')
                throw new DomainException('IMPORT_TAXONOMY_VALUE_REQUIRED_'.strtoupper($column));
        }
    }

    public static function subjectLanguageMode(?string $subjectNameEn): string
    {
        $name=trim(preg_replace('/\s+/u',' ',(string)$subjectNameEn));
        $name=function_exists('mb_strtolower')?mb_strtolower($name,'UTF-8'):strtolower($name);
        return match($name){
            'english'=>'en',
            'hindi'=>'hi',
            default=>'bilingual',
        };
    }

    public static function expectedSeconds(string $difficulty): int
    {
        return match(strtolower(trim($difficulty))){
            'easy'=>30,
            'medium'=>60,
            'hard'=>100,
            default=>throw new DomainException('INVALID_DIFFICULTY'),
        };
    }

    /** @return list<string> */
    public static function requiredLanguages(string $mode): array
    {
        return match($mode){
            'en'=>['en'],
            'hi'=>['hi'],
            'bilingual'=>['hi','en'],
            default=>throw new DomainException('INVALID_QUESTION_LANGUAGE_MODE'),
        };
    }

    /**
     * `legacy` preserves old source metadata. New UI uploads always send normal/pyq.
     */
    public static function normalizeRow(array $row,?string $resolvedSubjectNameEn,string $questionType='legacy'): array
    {
        $mode=self::subjectLanguageMode($row['subject_name_en']??$resolvedSubjectNameEn);
        $difficulty=strtolower(trim((string)($row['effective_difficulty']??'medium')));
        $row['effective_difficulty']=$difficulty;
        $row['expected_seconds']=self::expectedSeconds($difficulty);
        unset($row['question_fingerprint']);

        if(!in_array($questionType,['legacy','normal','pyq'],true))
            throw new DomainException('INVALID_QUESTION_IMPORT_TYPE');
        if($questionType==='normal'){
            $row['source_type']='original';
            unset($row['year'],$row['shift']);
        }elseif($questionType==='pyq'){
            $year=trim((string)($row['year']??''));
            if($year==='')throw new DomainException('PYQ_YEAR_REQUIRED');
            if(!preg_match('/^(19|20|21)\d{2}$/D',$year))throw new DomainException('INVALID_PYQ_YEAR');
            $row['source_type']='pyq';$row['year']=(int)$year;
            $shift=trim((string)($row['shift']??''));
            if($shift==='')unset($row['shift']);else $row['shift']=$shift;
        }

        $ignored=$mode==='en'?'hi':($mode==='hi'?'en':null);
        if($ignored!==null){
            foreach(['stem','explanation'] as $field)$row[$field.'_'.$ignored]='';
            foreach(['a','b','c','d','e'] as $label)$row['option_'.$label.'_'.$ignored]='';
            if(isset($row['options'])&&is_array($row['options'])){
                foreach($row['options'] as &$option)if(is_array($option))$option['text_'.$ignored]=null;
                unset($option);
            }
        }
        return $row;
    }

    /** Validate a normalized QuestionPayload for the subject's allowed language(s). */
    public static function assertContent(array $content,string $mode): void
    {
        foreach(self::requiredLanguages($mode) as $lang){
            if(!trim((string)($content['stem_'.$lang]??'')))
                throw new DomainException('QUESTION_STEM_'.strtoupper($lang).'_REQUIRED');
            if(!trim((string)($content['explanation_'.$lang]??'')))
                throw new DomainException('QUESTION_EXPLANATION_'.strtoupper($lang).'_REQUIRED');
            $seen=[];
            foreach((array)($content['options']??[]) as $option){
                $text=trim((string)($option['text_'.$lang]??''));
                if($text===''&&empty($option['media_asset_id']))
                    throw new DomainException('QUESTION_OPTIONS_'.strtoupper($lang).'_REQUIRED');
                if($text!==''){
                    $key=hash('sha256',function_exists('mb_strtolower')
                        ?mb_strtolower($text,'UTF-8'):strtolower($text));
                    if(isset($seen[$key]))throw new DomainException('DUPLICATE_QUESTION_OPTION_'.$lang);
                    $seen[$key]=true;
                }
            }
        }
    }
}
