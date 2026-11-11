<?php
namespace App\Domain\Attempts;
use App\Domain\QuestionBank\ResponsePolicy;
use DomainException;

/** Only a positive allow-list may cross the student transport boundary. */
final class AttemptQuestionPresenter {
    public static function sanitize(array $frozen,array $pattern,array $optionMap,int $position):array {
        ResponsePolicy::validate((string)$pattern['fifth_option_mode'],(int)$pattern['answer_choice_count']);
        if(empty($frozen['options'])||!is_array($frozen['options']))throw new DomainException('INVALID_FROZEN_OPTIONS');
        $byLabel=[];
        foreach($frozen['options'] as $option)$byLabel[(string)$option['label']]=$option;
        $answerCount=(int)$pattern['answer_choice_count'];
        $keys=array_slice(['A','B','C','D','E'],0,$answerCount);
        $expectedMapKeys=$keys;
        if($pattern['fifth_option_mode']==='decline')$expectedMapKeys[]='E';
        if(count($byLabel)!==$answerCount || count($optionMap)!==count($expectedMapKeys) ||
            array_keys($optionMap)!==$expectedMapKeys ||
            array_values(array_intersect_key($optionMap,array_flip($keys)))===[])
            throw new DomainException('FROZEN_OPTION_MAPPING_BROKEN');
        $answerMap=array_intersect_key($optionMap,array_flip($keys));
        $targets=array_values($answerMap);sort($targets);
        if($targets!==$keys || ($pattern['fifth_option_mode']==='decline'&&($optionMap['E']??null)!=='E'))
            throw new DomainException('FROZEN_OPTION_MAPPING_BROKEN');
        $options=[];
        foreach($optionMap as $display=>$canonical){
            if($display==='E'&&$pattern['fifth_option_mode']==='decline'){
                $options[]=['label'=>'E','role'=>'decline_to_attempt','text_en'=>'Not Attempted',
                    'text_hi'=>'प्रश्न नहीं करना चाहता','media_asset_id'=>null];
                continue;
            }
            if(!isset($byLabel[$canonical]))throw new DomainException('FROZEN_OPTION_MAPPING_BROKEN');
            $o=$byLabel[$canonical];
            $options[]=['label'=>$display,'role'=>'answer','text_en'=>$o['text_en']??null,
                'text_hi'=>$o['text_hi']??null,'media_asset_id'=>$o['media_asset_id']??null];
        }
        $media=[];
        foreach(($frozen['media']??[]) as $m){
            if(in_array($m['context']??'',['stem','question','question_stem'],true))
                $media[]=['media_asset_id'=>$m['media_asset_id'],'context'=>$m['context'],
                    'alt_en'=>$m['alt_en']??null,'alt_hi'=>$m['alt_hi']??null];
        }
        return ['position'=>$position,'stem_en'=>$frozen['stem_en']??null,'stem_hi'=>$frozen['stem_hi']??null,
            'options'=>$options,'media'=>$media,'response_policy'=>[
                'fifth_option_mode'=>$pattern['fifth_option_mode'],
                'answer_choice_count'=>(int)$pattern['answer_choice_count']]];
    }
}
