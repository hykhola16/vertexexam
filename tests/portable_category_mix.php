<?php
declare(strict_types=1);
require __DIR__.'/../backend/app/Services/Questions/CentralImportDifficultyPolicy.php';
use App\Services\Questions\CentralImportDifficultyPolicy;
$good=['full'=>['total'=>100,'valid'=>['easy'=>20,'medium'=>50,'hard'=>30]]];
$ok=CentralImportDifficultyPolicy::assess($good);
if($ok['production_blockers']!==[])throw new RuntimeException('Valid category wrongly blocked');
$bad=['full'=>['total'=>100,'valid'=>['easy'=>25,'medium'=>45,'hard'=>30]]];
$r=CentralImportDifficultyPolicy::assess($bad);
if(count($r['production_blockers'])!==1)throw new RuntimeException('Wrong mix not blocked');
$partial=['partial'=>['total'=>79,'valid'=>['easy'=>16,'medium'=>40,'hard'=>23]]];
$r=CentralImportDifficultyPolicy::assess($partial);
if($r['production_blockers']!==[] || count($r['partial_categories'])!==1)
    throw new RuntimeException('Partial batch incorrectly blocked');
$blocked=['failed'=>['total'=>100,'valid'=>['easy'=>20,'medium'=>49,'hard'=>30]]];
$r=CentralImportDifficultyPolicy::assess($blocked);
if(count($r['production_blockers'])!==1)throw new RuntimeException('Invalid row bypass');
$double=['double'=>['total'=>200,'valid'=>['easy'=>40,'medium'=>100,'hard'=>60]]];
if(CentralImportDifficultyPolicy::assess($double)['production_blockers']!==[])
    throw new RuntimeException('200-question category rejected');
echo "Category distribution contract PASS (100/200, incorrect, partial, invalid-row)\n";
