<?php
declare(strict_types=1);

require __DIR__.'/../backend/app/Services/Questions/QuestionImportPolicy.php';

use App\Services\Questions\QuestionImportPolicy as Policy;

$check=static function(bool $ok,string $message):void {
    if(!$ok)throw new RuntimeException($message);
};
$fails=static function(callable $fn,string $message):void {
    try{$fn();throw new RuntimeException($message);}catch(DomainException){/* expected */}
};
$check(count(Policy::FULL_COLUMNS)===26,'Standard Normal XLSX contract must contain exactly 26 columns');

$row=[];
foreach(Policy::FULL_COLUMNS as $column)$row[$column]=$column;
$row=array_replace($row,[
    'subject_code'=>'english','subject_name_en'=>' English ','subject_name_hi'=>'अंग्रेज़ी',
    'master_topic_code'=>'grammar','master_topic_name_en'=>'Grammar','master_topic_name_hi'=>'व्याकरण',
    'category_code'=>'tense','category_name_en'=>'Tense','category_name_hi'=>'काल',
    'micro_concept_code'=>'present','micro_concept_name_en'=>'Present Tense','micro_concept_name_hi'=>'वर्तमान काल',
    'stem_en'=>'Choose the correct word.','stem_hi'=>'सही शब्द चुनें।',
    'option_a_en'=>'A','option_b_en'=>'B','option_c_en'=>'C','option_d_en'=>'D',
    'option_a_hi'=>'ए','option_b_hi'=>'बी','option_c_hi'=>'सी','option_d_hi'=>'डी',
    'explanation_en'=>'A is correct.','explanation_hi'=>'ए सही है।','correct_label'=>'A',
    'effective_difficulty'=>'Easy','year'=>'2025','shift'=>'Morning','question_fingerprint'=>'client-value',
]);
Policy::assertFullContract($row);
$english=Policy::normalizeRow($row,'English','normal');
$check($english['stem_hi']===''&&$english['option_a_hi']===''&&$english['explanation_hi']==='',
    'English subject must discard Hindi question content');
$check($english['stem_en']==='Choose the correct word.','English content must remain');
$check($english['expected_seconds']===30,'Easy timing must be automatic');
$check($english['source_type']==='original'&&!isset($english['year'],$english['shift'],$english['question_fingerprint']),
    'Normal metadata must be server-owned');

$hindi=$row;$hindi['subject_name_en']='Hindi';$hindi=Policy::normalizeRow($hindi,'Hindi','normal');
$check($hindi['stem_en']===''&&$hindi['option_a_en']===''&&$hindi['explanation_en']==='',
    'Hindi subject must discard English question content');
$check($hindi['stem_hi']==='सही शब्द चुनें।','Hindi content must remain');

$general=$row;$general['subject_name_en']='General Knowledge';
$general=Policy::normalizeRow($general,'General Knowledge','normal');
$content=[
    'stem_en'=>$general['stem_en'],'stem_hi'=>$general['stem_hi'],
    'explanation_en'=>$general['explanation_en'],'explanation_hi'=>$general['explanation_hi'],
    'options'=>array_map(static fn(string $label):array=>[
        'text_en'=>$general['option_'.strtolower($label).'_en'],
        'text_hi'=>$general['option_'.strtolower($label).'_hi'],
        'media_asset_id'=>null,
    ],['A','B','C','D']),
];
Policy::assertContent($content,'bilingual');

// Numeric choices are language-neutral: a single XLSX value must be stored in
// both bilingual columns, while the player deduplicates identical display text.
$numeric=$row;
$numeric['subject_name_en']='General Knowledge';
$numeric['option_a_en']='1';$numeric['option_b_en']='2';
$numeric['option_c_en']='3';$numeric['option_d_en']='0';
$numeric['option_a_hi']='';$numeric['option_b_hi']='';
$numeric['option_c_hi']='';$numeric['option_d_hi']='';
$numeric=Policy::normalizeRow($numeric,'General Knowledge','normal');
$check($numeric['option_a_hi']==='1'&&$numeric['option_d_hi']==='0',
    'Numeric bilingual options must mirror into the missing language');
$numericContent=[
    'stem_en'=>$numeric['stem_en'],'stem_hi'=>$numeric['stem_hi'],
    'explanation_en'=>$numeric['explanation_en'],'explanation_hi'=>$numeric['explanation_hi'],
    'options'=>array_map(static fn(string $label):array=>[
        'text_en'=>$numeric['option_'.strtolower($label).'_en'],
        'text_hi'=>$numeric['option_'.strtolower($label).'_hi'],
        'media_asset_id'=>null,
    ],['A','B','C','D']),
];
Policy::assertContent($numericContent,'bilingual');

$pyq=Policy::normalizeRow($row,'English','pyq');
$check($pyq['source_type']==='pyq'&&$pyq['year']===2025&&$pyq['shift']==='Morning',
    'PYQ year and shift must be preserved');
$missingYear=$row;unset($missingYear['year']);
$fails(static fn()=>Policy::normalizeRow($missingYear,'English','pyq'),'PYQ year must be required');
$missingColumn=$row;unset($missingColumn['category_name_hi']);
$fails(static fn()=>Policy::assertFullContract($missingColumn),'All 26 columns must be required');
$check(Policy::expectedSeconds('medium')===60&&Policy::expectedSeconds('hard')===100,
    'Medium and hard timing rules must be automatic');

echo "Question import language policy contract passed.\n";
