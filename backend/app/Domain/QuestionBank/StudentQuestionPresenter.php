<?php
namespace App\Domain\QuestionBank;
use DomainException;
/** Pre-submit transport DTO: never returns answer key, explanations or grading metadata. */
final class StudentQuestionPresenter {
    public static function forPlayer(array $revision,array $pattern):array {
        ResponsePolicy::validate((string)$pattern['fifth_option_mode'],(int)$pattern['answer_choice_count']);
        if((int)($revision['choice_count']??count($revision['options']??[]))!==(int)$pattern['answer_choice_count'])
            throw new DomainException('QUESTION_PATTERN_INCOMPATIBLE');
        $choices=$revision['options'];
        usort($choices,fn($a,$b)=>strcmp((string)$a['label'],(string)$b['label']));
        $answers=array_map(fn(array $option)=>[
            'label'=>$option['label'],'text_en'=>$option['text_en']??null,
            'text_hi'=>$option['text_hi']??null,'role'=>'answer',
            'media_asset_id'=>$option['media_asset_id']??null,
        ],$choices);
        if($pattern['fifth_option_mode']===ResponsePolicy::DECLINE){
            $answers[]=['label'=>'E','text_en'=>'Not Attempted',
                'text_hi'=>'प्रश्न नहीं करना चाहता','role'=>'decline_to_attempt'];
        }
        return [
            'question_id'=>$revision['question_id'],'stem_en'=>$revision['stem_en'],
            'stem_hi'=>$revision['stem_hi'],
            'stem_media_asset_id'=>$revision['metadata']['stem_media_asset_id']??null,
            'options'=>$answers,'response_policy'=>[
                'fifth_option_mode'=>$pattern['fifth_option_mode'],
                'answer_choice_count'=>(int)$pattern['answer_choice_count'],
            ],
        ];
    }
}
