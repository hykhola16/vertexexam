<?php
/** VDAE-06B strict PHP contract smoke; no Laravel vendor required. */
require __DIR__.'/../app/Services/DynamicApp/BuilderPresentation.php';
require __DIR__.'/../app/Services/DynamicApp/BuilderCatalog.php';
require __DIR__.'/../app/Services/DynamicApp/PresentationBundleSchema.php';
use App\Services\DynamicApp\BuilderCatalog as Catalog;
use App\Services\DynamicApp\PresentationBundleSchema as Schema;
$checks=0;
function good(bool $v,string $why):void {global $checks;if(!$v)throw new RuntimeException($why);++$checks;}
function reject(callable $fn,string $why):void {global $checks;try{$fn();}catch(InvalidArgumentException $e){++$checks;return;}throw new RuntimeException('Expected rejection: '.$why);}
$all=Catalog::screens();good(count($all)===28,'28 routes required');
$full=[];$protected=[];
foreach($all as $spec){
    $id=$spec['screenId'];if($id==='HOME')continue;
    $doc=Catalog::defaultDocument($id);
    $proj=Schema::project($id,$doc)+['sourceDraftRevision'=>1];
    if(Schema::eligible($id)){
        $full[$id]=$proj;
        good($proj['mode']==='widgets','Widget projection '.$id);
        good(count($proj['widgets'])===count($spec['widgets']),'Completeness '.$id);
        good($proj['widgets'][0]['dataSource']==='sample','Default source '.$id);
        good(array_key_exists('visibilityRule',$proj['widgets'][0]),'Target rules '.$id);
        good(array_key_exists('media',$proj['widgets'][0])&&$proj['widgets'][0]['media']===null,'Media descriptor '.$id);
        good($spec['shellCapability']===Schema::CAPABILITY,'Native V4 capability '.$id);
    }else{
        $protected[$id]=$proj;
        good(Schema::protected($id)&&$proj['mode']==='protected','Protected projection '.$id);
        good($proj['widgets']===[],'Protected widgets MUST be stripped '.$id);
        good(array_keys($proj['settings'])===['accent','layoutPreset'],'Protected settings restricted '.$id);
    }
}
good(count($full)===16 && count($protected)===11,'16+11 split');
$bundle=Schema::encode(1,$full+$protected);
$data=json_decode($bundle,true,512,JSON_THROW_ON_ERROR);
good($data['schemaVersion']===4&&$data['minAppVersionCode']===39,'V4 version');
good(count($data['screens'])===27,'All non-HOME routes');
good(strlen($bundle)<Schema::MAX_BYTES,'Size ceiling');
$doc=Catalog::defaultDocument('WEAKNESS');
$doc['widgets'][0]['content']['titleHi']='मेरे कमजोर विषय';
$doc['widgets'][0]['style']['accent']='teal';
$doc['widgets'][0]['visibilityRule']['audience']='premium';
$doc['widgets'][0]['dataSource']='weakness_summary';
$doc['widgets'][0]['mediaId']=17;
$asset=['id'=>17,'sha256'=>str_repeat('a',64),'bytes'=>12345,'width'=>400,'height'=>200,'mime'=>'image/png'];
reject(fn()=>Schema::project('WEAKNESS',$doc),'Media cannot publish without resolver');
$p=Schema::project('WEAKNESS',$doc,fn($id)=>$asset);
good($p['widgets'][0]['content']['titleHi']==='मेरे कमजोर विषय','Hi title');
good($p['widgets'][0]['visibilityRule']['audience']==='premium','Visibility preserved');
good($p['widgets'][0]['dataSource']==='weakness_summary','Approved binding preserved');
good($p['widgets'][0]['media']['sha256']===$asset['sha256'],'Approved media digest');
$bad=$doc;$bad['widgets'][0]['mediaId']=18;
reject(fn()=>Schema::project('WEAKNESS',$bad,fn($id)=>$asset),'Cross asset injection');
$bad=$doc;$bad['widgets'][0]['style']['onClick']='eval(1)';
reject(fn()=>Schema::project('WEAKNESS',$bad,fn($id)=>$asset),'Script injection');
$bad=$doc;$bad['widgets'][0]['dataSource']='https://evil.invalid';
reject(fn()=>Schema::project('WEAKNESS',$bad,fn($id)=>$asset),'Remote URL injection');
$bad=$doc;$bad['widgets'][0]['mediaId']=0;
reject(fn()=>Schema::project('WEAKNESS',$bad,fn($id)=>$asset),'Unapproved media ID');
$bad=$doc;$bad['widgets'][0]['visibilityRule']['audience']='admin';
reject(fn()=>Schema::project('WEAKNESS',$bad,fn($id)=>$asset),'Unapproved audience');
$bad=$doc;$bad['widgets'][0]['content']['titleHi']=str_repeat('A',140);
reject(fn()=>Schema::project('WEAKNESS',$bad,fn($id)=>$asset),'Long title');
$bad=$doc;$bad['widgets'][0]['id']='javascript';
reject(fn()=>Schema::project('WEAKNESS',$bad,fn($id)=>$asset),'Unknown widget');
$bad=$doc;$bad['widgets'][0]['style']['paddingDp']=33;
reject(fn()=>Schema::project('WEAKNESS',$bad,fn($id)=>$asset),'Invalid sizing');
$player=Catalog::defaultDocument('PLAYER');
$player['settings']['accent']='teal';
$player['widgets'][0]['content']['titleEn']='TRY TO SHOW AN ANSWER';
$player['widgets'][0]['dataSource']='sample';
$protectedProjection=Schema::project('PLAYER',$player);
good($protectedProjection['settings']['accent']==='teal','Allowed theme accent');
good(!str_contains(json_encode($protectedProjection),'TRY TO SHOW AN ANSWER'),'Protected data never exported');
reject(fn()=>Schema::project('HOME',[]),'HOME injection');
reject(fn()=>Schema::encode(0,$full),'Invalid release');
reject(fn()=>Schema::encode(1,['HOME'=>['screenId'=>'HOME']]),'HOME bundle injection');
$old=['schemaVersion'=>3,'screens'=>['WEAKNESS'=>[
    'screenId'=>'WEAKNESS','settings'=>array_intersect_key(Catalog::defaultDocument('WEAKNESS')['settings'],array_flip(['titleHi','titleEn','subtitleHi','subtitleEn','accent','layoutPreset'])),
    'widgets'=>array_map(static fn($w)=>['id'=>$w['id'],'visible'=>$w['visible'],'content'=>$w['content'],'style'=>$w['style']],Catalog::defaultDocument('WEAKNESS')['widgets']),
    'sourceDraftRevision'=>1]]];
$migrated=Schema::migrateScreens($old);
good($migrated['WEAKNESS']['mode']==='widgets','Legacy V3 migration');
good($migrated['WEAKNESS']['widgets'][0]['media']===null,'Legacy image defaults');
echo json_encode(['status'=>'PASS','checks'=>$checks,'full'=>count($full),'protected'=>count($protected),'bytes'=>strlen($bundle)],JSON_PRETTY_PRINT).PHP_EOL;
