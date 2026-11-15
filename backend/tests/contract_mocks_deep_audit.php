<?php
/** Independent domain regression suite, no Laravel/Composer/database required. */
require_once __DIR__.'/../app/Domain/Mocks/ExamBlueprintCoverage.php';
require_once __DIR__.'/../app/Domain/Mocks/FrozenPaperHash.php';
require_once __DIR__.'/../app/Domain/Mocks/BlueprintRules.php';
require_once __DIR__.'/../app/Domain/Mocks/LiveScheduleRules.php';
use App\Domain\Mocks\{ExamBlueprintCoverage,FrozenPaperHash,BlueprintRules,LiveScheduleRules};
$passed=0;
$check=static function(bool $condition,string $message)use(&$passed):void {
    if(!$condition)throw new RuntimeException($message);$passed++;
};
$reject=static function(callable $action,string $reason)use(&$passed):void {
    try{$action();}catch(DomainException $e){if($e->getMessage()===$reason){$passed++;return;}throw $e;}
    throw new RuntimeException('Expected rejection: '.$reason);
};
$policyA=['easy_pct'=>20,'medium_pct'=>50,'hard_pct'=>30];
$policyB=['easy_pct'=>50,'medium_pct'=>25,'hard_pct'=>25];
$subjects=[['id'=>11,'weight_bps'=>6000,'policy'=>$policyA],
    ['id'=>22,'weight_bps'=>4000,'policy'=>$policyB]];
$alloc=[['exam_subject_id'=>11,'difficulty'=>'easy','question_count'=>1],
    ['exam_subject_id'=>11,'difficulty'=>'medium','question_count'=>3],
    ['exam_subject_id'=>11,'difficulty'=>'hard','question_count'=>2],
    ['exam_subject_id'=>22,'difficulty'=>'easy','question_count'=>2],
    ['exam_subject_id'=>22,'difficulty'=>'medium','question_count'=>1],
    ['exam_subject_id'=>22,'difficulty'=>'hard','question_count'=>1]];
$check(ExamBlueprintCoverage::apportion(10,[11=>6000,22=>4000])===[11=>6,22=>4],'split subject weights');
$check(ExamBlueprintCoverage::apportion(6,['easy'=>20,'medium'=>50,'hard'=>30])===['easy'=>1,'medium'=>3,'hard'=>2],'subject difficulty quotas');
ExamBlueprintCoverage::assertFullMock($subjects,$alloc,10);$passed++;
$reject(static function()use($subjects,$alloc){
    $bad=$alloc;$bad[0]['question_count']=2;$bad[4]['question_count']=0;
    ExamBlueprintCoverage::assertFullMock($subjects,$bad,10);
},'FULL_MOCK_SUBJECT_WEIGHTAGE_MISMATCH');
$reject(static function()use($subjects,$alloc){
    $bad=$alloc;$bad[0]['question_count']=2;$bad[1]['question_count']=2;
    ExamBlueprintCoverage::assertFullMock($subjects,$bad,10);
},'FULL_MOCK_DIFFICULTY_PROFILE_MISMATCH');
$reject(static function()use($subjects,$alloc){
    $bad=$subjects;$bad[0]['policy']=['easy_pct'=>0,'medium_pct'=>0,'hard_pct'=>0];
    ExamBlueprintCoverage::assertFullMock($bad,$alloc,10);
},'INVALID_PUBLISHED_DIFFICULTY_PROFILE');
$reject(static fn()=>ExamBlueprintCoverage::apportion(10,[]),'INVALID_EXAM_WEIGHTAGE');
$check(array_sum(ExamBlueprintCoverage::apportion(97,[1=>3333,2=>3333,3=>3334]))===97,'largest remainder conserves total');
$paper=[['position'=>1,'assignment_id'=>4,'revision_id'=>5,'exam_subject_id'=>11,
    'exam_micro_concept_id'=>77,'effective_difficulty'=>'medium',
    'content_sha256'=>str_repeat('0',64),'question_snapshot'=>['stem_hi'=>'कितना?',
    'options'=>[['label'=>'A','media_asset_id'=>1,'media_sha256'=>'file-sha']],
    'media'=>[['context'=>'stem','media_asset_id'=>2,'sha256'=>'original-image']],
    'correct_label'=>'A']]];
$hash=FrozenPaperHash::paper($paper);
$check(strlen($hash)===64,'sha256 length');
$check($hash===FrozenPaperHash::paper($paper),'stable paper hash');
$reordered=$paper;
$reordered[0]['question_snapshot']=array_reverse($reordered[0]['question_snapshot'],true);
$check($hash===FrozenPaperHash::paper($reordered),'object key order does not change paper hash');
$tampered=$paper;$tampered[0]['question_snapshot']['media'][0]['sha256']='changed-image';
$check($hash!==FrozenPaperHash::paper($tampered),'image mutation changes paper hash');
$version=['mock_test_id'=>9,'exam_id'=>15,'version'=>1,'syllabus_version_id'=>11,
    'pattern_version_id'=>22,'question_count'=>1,'duration_seconds'=>900,
    'test_type'=>'full','name_en'=>'Test','name_hi'=>null,'blueprint_snapshot'=>['question_count'=>1],
    'pattern_snapshot'=>['fifth_option_mode'=>'decline','blank_marks'=>'-1.000'],
    'paper_sha256'=>$hash];
$pub=FrozenPaperHash::publication($version);
$check(strlen($pub)===64,'publication digest length');
$check($pub===FrozenPaperHash::publication($version),'publication hash stable');
$reorderedVersion=$version;
$reorderedVersion['pattern_snapshot']=array_reverse($reorderedVersion['pattern_snapshot'],true);
$check($pub===FrozenPaperHash::publication($reorderedVersion),'object key order does not change publication hash');
$changed=$version;$changed['pattern_snapshot']['blank_marks']='0.000';
$check($pub!==FrozenPaperHash::publication($changed),'blank penalty immutable');
$changed=$version;$changed['blueprint_snapshot']['question_count']=2;
$check($pub!==FrozenPaperHash::publication($changed),'blueprint immutable');
$changed=$version;$changed['exam_id']=16;
$check($pub!==FrozenPaperHash::publication($changed),'exam scope immutable');
$changed=$version;$changed['paper_sha256']=str_repeat('f',64);
$check($pub!==FrozenPaperHash::publication($changed),'paper digest pinned');
$validStart=new DateTimeImmutable('2027-03-01T10:00:00+05:30');
$validJoin=new DateTimeImmutable('2027-03-01T10:05:00+05:30');
$validEnd=new DateTimeImmutable('2027-03-01T11:00:00+05:30');
LiveScheduleRules::validate($validStart,$validJoin,$validEnd,null,1800);$passed++;
$reject(static fn()=>LiveScheduleRules::validate($validStart,$validJoin,$validEnd,
    new DateTimeImmutable('2027-03-01T10:45:00+05:30'),1800),'RESULT_BEFORE_LIVE_END');
echo "PART_06_DEEP_AUDIT_PORTABLE_PASS={$passed}\n";
