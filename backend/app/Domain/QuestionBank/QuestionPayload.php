<?php
namespace App\Domain\QuestionBank;
use DomainException;
final class QuestionPayload {
    /** Normalises submitted answers. E is excluded for OMR decline policy. */
    public static function normalize(array $payload,string $mode,int $choices):array {
        ResponsePolicy::validate($mode,$choices);
        $stemEn=trim((string)($payload['stem_en']??''));$stemHi=trim((string)($payload['stem_hi']??''));
        if($stemEn===''&&$stemHi==='')throw new DomainException('QUESTION_STEM_REQUIRED');
        $options=$payload['options']??[];
        if(!is_array($options)||count($options)!==$choices)throw new DomainException('INVALID_ANSWER_OPTION_COUNT');
        $labels=array_slice(['A','B','C','D','E'],0,$choices);
        $normalized=[];
        foreach($options as $index=>$option){
            if(!is_array($option))throw new DomainException('INVALID_OPTION');
            $label=strtoupper(trim((string)($option['label']??'')));
            if($label!==$labels[$index])throw new DomainException('OPTION_ORDER_INVALID');
            $en=trim((string)($option['text_en']??''));$hi=trim((string)($option['text_hi']??''));
            if($en===''&&$hi==='')throw new DomainException('EMPTY_OPTION');
            $mediaId=$option['media_asset_id']??null;
            if($mediaId!==null&&(!is_int($mediaId)&&!(is_string($mediaId)&&ctype_digit($mediaId))))throw new DomainException('INVALID_OPTION_MEDIA_ID');
            // Do not use `?: null` here: the legitimate text value "0" is
            // falsey in PHP, but it is still a valid numeric answer option.
            $normalized[]=['label'=>$label,'text_en'=>$en!==''?$en:null,'text_hi'=>$hi!==''?$hi:null,
                'media_asset_id'=>$mediaId!==null?(int)$mediaId:null];
        }
        $correct=strtoupper(trim((string)($payload['correct_label']??'')));
        if(!in_array($correct,$labels,true))throw new DomainException('INVALID_ANSWER_KEY');
        // Every new revision is immutable. Metadata is versioned with the content.
        $explanationEn=trim((string)($payload['explanation_en']??''));
        $explanationHi=trim((string)($payload['explanation_hi']??''));
        $content=['stem_en'=>$stemEn!==''?$stemEn:null,'stem_hi'=>$stemHi!==''?$stemHi:null,
            'explanation_en'=>$explanationEn!==''?$explanationEn:null,
            'explanation_hi'=>$explanationHi!==''?$explanationHi:null,
            'correct_label'=>$correct,'choice_count'=>$choices,'options'=>$normalized,
            'metadata'=>$payload['metadata']??[]];
        if(!is_array($content['metadata']))throw new DomainException('INVALID_METADATA');
        foreach($content['metadata'] as $key=>$value){
            if(!in_array($key,['stem_media_asset_id','explanation_media_asset_id'],true))
                throw new DomainException('UNSUPPORTED_QUESTION_METADATA');
            if(!is_int($value) && !(is_string($value)&&ctype_digit($value)))
                throw new DomainException('INVALID_QUESTION_MEDIA_ID');
            if((int)$value<=0)throw new DomainException('INVALID_QUESTION_MEDIA_ID');
            $content['metadata'][$key]=(int)$value;
        }
        return $content;
    }
    public static function digest(array $normalized):string {
        return hash('sha256',json_encode($normalized,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }
}
