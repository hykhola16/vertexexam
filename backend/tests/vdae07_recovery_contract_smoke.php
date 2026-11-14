<?php
/** SDUI-07 non-Laravel safety smoke. Run: php backend/tests/vdae07_recovery_contract_smoke.php */
require __DIR__.'/../app/Services/DynamicApp/BuilderPresentation.php';
require __DIR__.'/../app/Services/DynamicApp/BuilderCatalog.php';
require __DIR__.'/../app/Services/DynamicApp/PresentationBundleSchema.php';

use App\Services\DynamicApp\BuilderCatalog;
use App\Services\DynamicApp\PresentationBundleSchema;

$pass=0;
function check07(bool $ok,string $message):void {
    global $pass;
    if (!$ok) throw new RuntimeException($message);
    ++$pass;
}
function denied07(callable $action,string $message):void {
    global $pass;
    try { $action(); }
    catch (InvalidArgumentException $e) { ++$pass; return; }
    throw new RuntimeException('Expected rejection: '.$message);
}
$draft=BuilderCatalog::defaultDocument('WEAKNESS');
$projection=PresentationBundleSchema::project('WEAKNESS',$draft)+['sourceDraftRevision'=>1];
$raw=PresentationBundleSchema::encode(1,['WEAKNESS'=>$projection]);
$decoded=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
check07($decoded['schemaVersion']===4 && count($decoded['screens'])===1,'Valid single-screen release');
denied07(fn()=>PresentationBundleSchema::encode(1,[]),'A zero-screen release cannot be rendered by Android');
denied07(fn()=>PresentationBundleSchema::encode(0,['WEAKNESS'=>$projection]),'No release version zero');
denied07(fn()=>PresentationBundleSchema::encode(2,['HOME'=>['screenId'=>'HOME']]),'HOME must use its own pipeline');
$draft['widgets'][0]['mediaId']=10;
$asset=['id'=>10,'sha256'=>str_repeat('a',64),'bytes'=>32000,'width'=>200,'height'=>160,'mime'=>'image/png'];
check07(PresentationBundleSchema::project('WEAKNESS',$draft,fn()=> $asset)['widgets'][0]['media']['width']===200,'Valid bounded image');
denied07(fn()=>PresentationBundleSchema::project('WEAKNESS',$draft,fn()=>array_replace($asset,['width'=>4097,'height'=>1])),
    'Reject width greater than Android parser maximum even with small pixel count');
denied07(fn()=>PresentationBundleSchema::project('WEAKNESS',$draft,fn()=>array_replace($asset,['width'=>1,'height'=>4097])),
    'Reject height greater than Android parser maximum');
denied07(fn()=>PresentationBundleSchema::project('WEAKNESS',$draft,fn()=>array_replace($asset,['bytes'=>2097153])),
    'Reject asset above 2MiB limit');
$player=PresentationBundleSchema::project('PLAYER',BuilderCatalog::defaultDocument('PLAYER'));
check07($player['mode']==='protected' && $player['widgets']===[],'Protected player cannot receive interactive JSON');
check07(PresentationBundleSchema::MIN_NATIVE_VERSION===39 && PresentationBundleSchema::CAPABILITY==='screen_widgets.v3',
    'Android V4 capability/version contract');
echo json_encode(['status'=>'PASS','checks'=>$pass,'feature'=>'SDUI-07 release/media/protected safety'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
