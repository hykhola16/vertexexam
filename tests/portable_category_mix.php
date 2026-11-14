<?php
declare(strict_types=1);
require __DIR__.'/../backend/app/Services/Questions/CentralImportDifficultyPolicy.php';
use App\Services\Questions\CentralImportDifficultyPolicy;
$uploaded=['full'=>['total'=>100,'valid'=>['easy'=>25,'medium'=>45,'hard'=>30]]];
$result=CentralImportDifficultyPolicy::assess($uploaded);
if($result['production_blockers']!==[] || $result['warnings']!==[])
    throw new RuntimeException('Informational difficulty mix must never block');
$actual=$result['category_distributions'][0]['actual']??null;
if($actual!==['easy'=>25,'medium'=>45,'hard'=>30])
    throw new RuntimeException('Actual uploaded difficulty counts were not preserved');
$partial=['partial'=>['total'=>7,'valid'=>['easy'=>7]]];
if(CentralImportDifficultyPolicy::assess($partial)['production_blockers']!==[])
    throw new RuntimeException('Small upload was incorrectly blocked');
echo "Informational category difficulty contract PASS\n";
