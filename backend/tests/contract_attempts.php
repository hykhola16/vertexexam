<?php
/** Executable without Composer, Laravel or MySQL; validates core Part 07 security rules. */
require_once __DIR__.'/../app/Domain/QuestionBank/ResponsePolicy.php';
require_once __DIR__.'/../app/Domain/Attempts/AttemptRules.php';
require_once __DIR__.'/../app/Domain/Attempts/AttemptQuestionPresenter.php';
use App\Domain\Attempts\{AttemptRules,AttemptQuestionPresenter};
$passed=0;
$ok=function(bool $v,string $msg)use(&$passed){if(!$v)throw new RuntimeException($msg);$passed++;};
$reject=function(callable $cb,string $expected)use(&$passed){
    try{$cb();}catch(DomainException $e){if($e->getMessage()===$expected){$passed++;return;}throw $e;}
    throw new RuntimeException('Expected '.$expected);
};
$start=new DateTimeImmutable('2027-02-20T10:00:00+05:30');
$end=AttemptRules::deadline($start,5400);
$ok($end->format('H:i:s')==='11:30:00','server fixed deadline');
$limited=AttemptRules::deadline($start,5400,new DateTimeImmutable('2027-02-20T11:00:00+05:30'));
$ok($limited->format('H:i:s')==='11:00:00','live end cap');
$reject(fn()=>AttemptRules::deadline($start,0),'INVALID_TEST_DURATION');
AttemptRules::canWrite('active',$end,new DateTimeImmutable('2027-02-20T10:59:59+05:30'));$passed++;
$reject(fn()=>AttemptRules::canWrite('active',$end,$end),'ATTEMPT_DEADLINE_EXPIRED');
$reject(fn()=>AttemptRules::canWrite('submitted',$end,$start),'ATTEMPT_ALREADY_FINALIZED');
$decline=['fifth_option_mode'=>'decline','answer_choice_count'=>4];
$normal5=['fifth_option_mode'=>'answer','answer_choice_count'=>5];
$four=['fifth_option_mode'=>'none','answer_choice_count'=>4];
$ok(AttemptRules::validateSelection('E',$decline)==='explicit_skip','Haryana E skip');
$ok(AttemptRules::validateSelection(null,$decline)==='blank','Haryana blank');
$ok(AttemptRules::validateSelection('E',$normal5)==='answered','actual fifth answer');
$ok(AttemptRules::validateSelection('D',$four)==='answered','four answer');
$reject(fn()=>AttemptRules::validateSelection('E',$four),'INVALID_RESPONSE_OPTION');
$reject(fn()=>AttemptRules::validateSelection('F',$normal5),'INVALID_RESPONSE_OPTION');
$reject(fn()=>AttemptRules::validateSelection('e',$decline),'INVALID_RESPONSE_OPTION');
AttemptRules::mustAdvance(3,2);$passed++;
$reject(fn()=>AttemptRules::mustAdvance(2,2),'STALE_RESPONSE_SEQUENCE');
$reject(fn()=>AttemptRules::mustAdvance(1,4),'STALE_RESPONSE_SEQUENCE');
$freeze=['stem_hi'=>'5 का प्रतिशत?', 'stem_en'=>'Calculate percent',
    'correct_label'=>'C','explanation_hi'=>'गुप्त उत्तर','metadata'=>['correct_label'=>'C','stem_media_asset_id'=>40],
    'options'=>[
        ['label'=>'A','text_hi'=>'क','media_asset_id'=>null],
        ['label'=>'B','text_hi'=>'ख','media_asset_id'=>null],
        ['label'=>'C','text_hi'=>'ग','media_asset_id'=>null],
        ['label'=>'D','text_hi'=>'घ','media_asset_id'=>null],
    ],'media'=>[['context'=>'stem','media_asset_id'=>40,'alt_hi'=>'चित्र'],
        ['context'=>'explanation','media_asset_id'=>41,'alt_hi'=>'उत्तर की फोटो']]];
$render=AttemptQuestionPresenter::sanitize($freeze,$decline,['A'=>'C','B'=>'A','C'=>'D','D'=>'B','E'=>'E'],1);
$serialized=json_encode($render,JSON_UNESCAPED_UNICODE);
$ok(str_contains($serialized,'प्रश्न नहीं करना चाहता'),'E label');
$ok($render['options'][0]['label']==='A'&&$render['options'][0]['text_hi']==='ग','per-attempt option swap');
$ok(!str_contains($serialized,'correct_label')&&!str_contains($serialized,'explanation_hi')&&!str_contains($serialized,'गुप्त उत्तर'),'answer leak avoided');
$ok(!str_contains($serialized,'41'),'explanation image excluded');
$ok(isset($render['media'][0]['media_asset_id'])&&$render['media'][0]['media_asset_id']===40,'stem image remains');
$reject(fn()=>AttemptQuestionPresenter::sanitize($freeze,$normal5,['A'=>'A'],1),'FROZEN_OPTION_MAPPING_BROKEN');
echo "PART_07_PORTABLE_ASSERTIONS_PASSED=$passed\n";
