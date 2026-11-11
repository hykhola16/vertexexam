<?php
declare(strict_types=1);
require __DIR__.'/../backend/app/Services/Questions/CentralQuestionImportService.php';

$m=new ReflectionMethod(\App\Services\Questions\CentralQuestionImportService::class,'batchProductionChecks');
$valid=[
  'stem_hi'=>'हरियाणा का सबसे बड़ा जिला कौन सा है?',
  'stem_en'=>'Which is the largest district of Haryana?',
  'explanation_hi'=>'आधिकारिक जानकारी के आधार पर उत्तर की पुष्टि करें।',
  'explanation_en'=>'Verify this answer against an official source.',
  'options'=>[
    ['label'=>'A','text_hi'=>'हिसार','text_en'=>'Hisar'],
    ['label'=>'B','text_hi'=>'सिरसा','text_en'=>'Sirsa'],
    ['label'=>'C','text_hi'=>'करनाल','text_en'=>'Karnal'],
    ['label'=>'D','text_hi'=>'पानीपत','text_en'=>'Panipat']
  ],
];
$m->invoke(null,$valid);
$invalid=[];
$a=$valid;$a['stem_en']='';$invalid[]=$a;
$a=$valid;$a['explanation_hi']='';$invalid[]=$a;
$a=$valid;$a['options'][1]['text_hi']='';$invalid[]=$a;
$a=$valid;$a['options'][2]['text_en']='Karnal';$a['options'][3]['text_en']='Karnal';$invalid[]=$a;
foreach($invalid as $case){
    try{$m->invoke(null,$case);throw new RuntimeException('Expected production gate failure');}
    catch(DomainException $e){/* correct */}
}
echo "Batch production preview checks passed: bilingual content, unique options, invalid-row blocking.\n";
