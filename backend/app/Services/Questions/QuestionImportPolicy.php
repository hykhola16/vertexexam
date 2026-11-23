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

    /**
     * Validate the XLSX contract. The downloaded template is deliberately
     * bilingual, but legacy language-specific files are also accepted: an
     * English subject does not need Hindi content columns and a Hindi subject
     * does not need English content columns. Passing no mode preserves the
     * original strict 26-column contract used by the template/contract tests.
     */
    public static function assertFullContract(array $row,?string $mode=null): void
    {
        if($mode===null){
            foreach(self::FULL_COLUMNS as $column){
                if(!array_key_exists($column,$row))
                    throw new DomainException('IMPORT_TEMPLATE_COLUMN_MISSING_'.strtoupper($column));
            }
            foreach(self::TAXONOMY_COLUMNS as $column){
                if(trim((string)($row[$column]??''))==='')
                    throw new DomainException('IMPORT_TAXONOMY_VALUE_REQUIRED_'.strtoupper($column));
            }
            return;
        }

        if(!in_array($mode,['en','hi','bilingual'],true))
            throw new DomainException('INVALID_QUESTION_LANGUAGE_MODE');

        $required=['subject_code','master_topic_code','category_code','micro_concept_code',
            'correct_label','effective_difficulty'];
        foreach(['subject','master_topic','category','micro_concept'] as $prefix){
            foreach(['en','hi'] as $language){
                if($mode!=='bilingual'&&$language!==$mode)continue;
                $required[]=$prefix==='subject'?'subject_name_'.$language:
                    $prefix.'_name_'.$language;
            }
        }
        foreach(self::requiredLanguages($mode) as $language){
            $required[]='stem_'.$language;
            $required[]='explanation_'.$language;
            foreach(['a','b','c','d'] as $label)$required[]='option_'.$label.'_'.$language;
        }
        foreach($required as $column){
            if(!array_key_exists($column,$row))
                throw new DomainException('IMPORT_TEMPLATE_COLUMN_MISSING_'.strtoupper($column));
            // Codes and taxonomy labels must not silently become empty. The
            // question fields are checked by assertContent after normalization.
            if(in_array($column,['subject_code','master_topic_code','category_code','micro_concept_code',
                'subject_name_en','subject_name_hi','master_topic_name_en','master_topic_name_hi',
                'category_name_en','category_name_hi','micro_concept_name_en','micro_concept_name_hi'],true)
                &&trim((string)($row[$column]??''))==='')
                throw new DomainException('IMPORT_TAXONOMY_VALUE_REQUIRED_'.strtoupper($column));
        }
    }

    public static function subjectLanguageMode(?string $subjectNameEn,?string $subjectNameHi=null): string
    {
        // canonical mappings: 'english'=>'en', 'hindi'=>'hi'
        $name=trim(preg_replace('/\s+/u',' ',(string)$subjectNameEn));
        $name=function_exists('mb_strtolower')?mb_strtolower($name,'UTF-8'):strtolower($name);
        if($name==='english')return 'en';
        if($name==='hindi')return 'hi';
        // Hindi-only legacy sheets often omit subject_name_en completely.
        // Treat a populated Hindi name with no English name as Hindi mode;
        // complete bilingual sheets still carry both names and remain so.
        $hi=trim(preg_replace('/\s+/u',' ',(string)$subjectNameHi));
        $hi=function_exists('mb_strtolower')?mb_strtolower($hi,'UTF-8'):strtolower($hi);
        if($name===''&&$hi!=='')return 'hi';
        if(in_array($hi,['hindi','हिंदी'],true))return 'hi';
        return 'bilingual';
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
    public static function normalizeRow(array $row,?string $resolvedSubjectNameEn, string $questionType='legacy',?string $resolvedSubjectNameHi=null): array
    {
        $rowSubjectEn=trim((string)($row['subject_name_en']??''));
        $rowSubjectHi=trim((string)($row['subject_name_hi']??''));
        // If a row explicitly carries only a Hindi subject name, do not let a
        // resolved English database label turn that legacy sheet bilingual.
        $subjectEn=$rowSubjectEn!==''?$rowSubjectEn:($rowSubjectHi!==''
            ?null:$resolvedSubjectNameEn);
        $subjectHi=$rowSubjectHi!==''?$rowSubjectHi:$resolvedSubjectNameHi;
        $mode=self::subjectLanguageMode($subjectEn,$subjectHi);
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

        // Numeric answer choices are language-neutral. Keep the canonical
        // bilingual storage contract for such choices even when the XLSX has
        // supplied the number in only one language column. Textual choices
        // still require their actual Hindi and English values separately.
        if($mode==='bilingual'){
            foreach(['a','b','c','d','e'] as $label)
                self::mirrorNumericPair($row,'option_'.$label.'_en','option_'.$label.'_hi');
            if(isset($row['options'])&&is_array($row['options'])){
                foreach($row['options'] as &$option){
                    if(is_array($option))self::mirrorNumericPair($option,'text_en','text_hi');
                }
                unset($option);
            }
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
        $content=self::normalizeLanguageNeutralOptions($content,$mode);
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

    /**
     * Mirror a numeric option into the missing language without duplicating it
     * in the student UI. The persisted bilingual record remains complete.
     */
    public static function normalizeLanguageNeutralOptions(array $content,string $mode='bilingual'): array
    {
        if($mode!=='bilingual')return $content;
        if(isset($content['options'])&&is_array($content['options'])){
            foreach($content['options'] as &$option){
                if(is_array($option))self::mirrorNumericPair($option,'text_en','text_hi');
            }
            unset($option);
        }
        return $content;
    }

    private static function mirrorNumericPair(array &$values,string $enKey,string $hiKey): void
    {
        $en=trim((string)($values[$enKey]??''));
        $hi=trim((string)($values[$hiKey]??''));
        if($en!==''&&$hi===''&&self::isLanguageNeutralNumber($en))$values[$hiKey]=$en;
        elseif($hi!==''&&$en===''&&self::isLanguageNeutralNumber($hi))$values[$enKey]=$hi;
    }

    private static function isLanguageNeutralNumber(string $value): bool
    {
        $value=trim($value);
        if($value==='')return false;
        $compact=preg_replace('/[\s,]+/u','',$value);
        return $compact!==null&&is_numeric($compact);
    }
}
