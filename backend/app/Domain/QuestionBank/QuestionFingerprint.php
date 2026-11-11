<?php
namespace App\Domain\QuestionBank;
/** Exam-independent exact-content identity; deliberately not a fuzzy/semantic duplicate detector. */
final class QuestionFingerprint {
    private static function clean(?string $value):string {
        $value=preg_replace('/\s+/u',' ',trim((string)$value));
        return function_exists('mb_strtolower')?mb_strtolower($value,'UTF-8'):strtolower($value);
    }
    public static function identity(array $normalized):string {
        $texts=[];
        foreach($normalized['options'] as $option){
            $texts[]=[(string)$option['label'],self::clean($option['text_en']??null),
                self::clean($option['text_hi']??null),(int)($option['media_asset_id']??0)];
        }
        $data=[self::clean($normalized['stem_en']??null),self::clean($normalized['stem_hi']??null),
            (int)($normalized['metadata']['stem_media_asset_id']??0),$texts];
        return hash('sha256',json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
}
