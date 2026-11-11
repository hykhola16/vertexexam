<?php
namespace App\Domain\QuestionBank;
use DomainException;
/** Explicit E=decline is NOT an answer and MUST differ from no selection. */
final class ResponsePolicy {
    public const NONE='none';public const DECLINE='decline';public const ANSWER='answer';
    public static function validate(string $mode,int $choices):void {
        if(!in_array($mode,[self::NONE,self::DECLINE,self::ANSWER],true))throw new DomainException('INVALID_FIFTH_OPTION_MODE');
        if($choices!==($mode===self::ANSWER?5:4))throw new DomainException('ANSWER_COUNT_POLICY_MISMATCH');
    }
    public static function displayLabels(string $mode,int $choices):array {
        self::validate($mode,$choices);
        $labels=$choices===5?['A','B','C','D','E']:['A','B','C','D'];
        if($mode===self::DECLINE)$labels[]='E';
        return $labels;
    }
    public static function classify(?string $response,string $correctLabel,string $mode,int $choices):string {
        self::validate($mode,$choices);
        // Validate the answer key before accepting a blank/skip response.
        $answers=$choices===5?['A','B','C','D','E']:['A','B','C','D'];
        if(!in_array(strtoupper(trim($correctLabel)),$answers,true))throw new DomainException('INVALID_ANSWER_KEY');
        if($response===null||trim($response)==='')return 'blank';
        $response=strtoupper(trim($response));
        if($mode===self::DECLINE && $response==='E')return 'explicit_skip';
        if(!in_array($response,$answers,true))throw new DomainException('INVALID_RESPONSE');
        return $response===strtoupper($correctLabel)?'correct':'wrong';
    }
    public static function score(?string $response,string $correctLabel,array $pattern):array {
        $classification=self::classify($response,$correctLabel,$pattern['fifth_option_mode'],(int)$pattern['answer_choice_count']);
        $column=match($classification){'correct'=>'correct_marks','wrong'=>'wrong_marks',
            'explicit_skip'=>'explicit_skip_marks','blank'=>'blank_marks'};
        return ['response_state'=>$classification,'score'=>(float)$pattern[$column]];
    }
}
