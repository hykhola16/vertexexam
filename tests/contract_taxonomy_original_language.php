<?php
declare(strict_types=1);

// Framework-free regression: writer must NOT translate or demand two names.
require __DIR__.'/../backend/app/Services/Taxonomy/TaxonomyWriter.php';
require __DIR__.'/../backend/app/Http/Controllers/Api/V1/Admin/TaxonomyImportController.php';

$writerClass=new ReflectionClass(\App\Services\Taxonomy\TaxonomyWriter::class);
$writer=$writerClass->newInstanceWithoutConstructor();
$attributes=$writerClass->getMethod('attributes');
$sampleNames=[
    'हरियाणा का भूगोल',
    'History of Haryana',
    'Haryana की नदियाँ',
    'महत्त्वपूर्ण Rivers'
];
foreach($sampleNames as $original) {
    $values=$attributes->invoke($writer,
        ['code'=>'demo-category','name'=>$original,'weight_bps'=>5000],
        'categories',true);
    assert($values['name_en']===$original,'Original label changed in legacy name_en field.');
    assert($values['name_hi']===$original,'Original label changed in legacy name_hi field.');
    assert(!array_key_exists('name',$values),'Unmapped canonical field leaked into model insert.');
}
$subject=$attributes->invoke($writer,
    ['code'=>'sample','name'=>'राज्य के जिले','weight_bps'=>10000],
    'subjects',true);
assert([$subject['easy_pct'],$subject['medium_pct'],$subject['hard_pct']] === [20,50,30]);

$importClass=new ReflectionClass(\App\Http\Controllers\Api\V1\Admin\TaxonomyImportController::class);
$name=$importClass->getMethod('name');
foreach($sampleNames as $original){
    assert($name->invoke(null,$original)===$original,'Importer changed source language.');
}
echo "Taxonomy original-language contract passed for Hindi, English and mixed-language names.\n";
