<?php
/** Standalone VDAE-04 validator regression checks; no Composer/MySQL needed. */
require __DIR__.'/../app/Services/DynamicApp/BuilderPresentation.php';
require __DIR__.'/../app/Services/DynamicApp/BuilderCatalog.php';
require __DIR__.'/../app/Services/DynamicApp/BuilderGlobalSpecs.php';
use App\Services\DynamicApp\BuilderCatalog;
use App\Services\DynamicApp\BuilderGlobalSpecs;
$checks=[];
function check04(string $label,bool $condition):void {global $checks;$checks[$label]=$condition;}
function rejected04(string $screen,array $doc):bool{try{BuilderCatalog::validateStage($screen,$doc);return false;}catch(\InvalidArgumentException $e){return true;}}
$screens=BuilderCatalog::screens();$ids=array_column($screens,'screenId');
check04('exactly_28_native_routes',count($screens)===28&&count(array_unique($ids))===28);
check04('home_only_native_publishable',array_values(array_map(fn($s)=>$s['screenId'],array_filter($screens,fn($s)=>$s['nativePublishing'])))===['HOME']);
check04('every_screen_has_settings_widgets',count(array_filter($screens,fn($s)=>count($s['options'])>=6&&count($s['widgets'])>=2))===28);
check04('missing_pngs_explicit',count(array_filter($screens,fn($s)=>$s['reference']===null))===3);
check04('all_staged_valid_defaults',count(array_filter($ids,fn($s)=>$s!=='HOME'&&BuilderCatalog::validateStage($s,BuilderCatalog::defaultDocument($s))))===27);
$doc=BuilderCatalog::defaultDocument('PLAYER');check04('player_slot_required',!empty($screens[array_search('PLAYER',$ids)]['widgets']));
$bad=$doc;$bad['unexpected']='script';check04('top_level_injection_rejected',rejected04('PLAYER',$bad));
$bad=$doc;$bad['screenId']='LOGIN';check04('screen_mismatch_rejected',rejected04('PLAYER',$bad));
$bad=$doc;$bad['settings']['arbitraryAPI']='https://evil.test';check04('unsafe_setting_rejected',rejected04('PLAYER',$bad));
$bad=$doc;$bad['settings']['layoutPreset']='execute_kotlin';check04('unsupported_preset_rejected',rejected04('PLAYER',$bad));
$bad=$doc;$bad['settings']['titleEn']="Hi\nBye";check04('invalid_control_text_rejected',rejected04('PLAYER',$bad));
$bad=$doc;$bad['widgets'][0]['id']='billing';check04('unknown_widget_rejected',rejected04('PLAYER',$bad));
$bad=$doc;$bad['widgets'][1]=$bad['widgets'][0];check04('duplicate_widget_rejected',rejected04('PLAYER',$bad));
$bad=$doc;$bad['widgets'][0]['visible']=false;check04('protected_player_question_rejected',rejected04('PLAYER',$bad));
$bad=$doc;array_pop($bad['widgets']);check04('missing_widget_rejected',rejected04('PLAYER',$bad));
$bad=$doc;$bad['widgets'][0]['script']='alert(1)';check04('widget_script_rejected',rejected04('PLAYER',$bad));
$doc=BuilderCatalog::defaultDocument('CENTER');$doc['widgets']=array_reverse($doc['widgets']);check04('reordering_allowed',BuilderCatalog::validateStage('CENTER',$doc)['screenId']==='CENTER');
check04('unknown_screen_not_available',BuilderCatalog::find('PAYMENT_HACK')===null);
check04('home_staged_write_blocked',rejected04('HOME',BuilderCatalog::defaultDocument('HOME')));
$theme=BuilderGlobalSpecs::defaults('theme');
check04('global_theme_valid',BuilderGlobalSpecs::validate('theme',$theme)['tokens']['radiusDp']===12);
$bad=$theme;$bad['tokens']['executeKotlin']='yes';
try{BuilderGlobalSpecs::validate('theme',$bad);$reject=false;}catch(\InvalidArgumentException $e){$reject=true;}
check04('global_theme_unknown_token_rejected',$reject);
$bad=$theme;$bad['tokens']['radiusDp']=-4;
try{BuilderGlobalSpecs::validate('theme',$bad);$reject=false;}catch(\InvalidArgumentException $e){$reject=true;}
check04('global_theme_invalid_range_rejected',$reject);
$nav=BuilderGlobalSpecs::defaults('navigation');
check04('global_nav_valid',BuilderGlobalSpecs::validate('navigation',$nav)['schemaVersion']===1);
$bad=$nav;$bad['items'][0]['visible']=false;
try{BuilderGlobalSpecs::validate('navigation',$bad);$reject=false;}catch(\InvalidArgumentException $e){$reject=true;}
check04('global_nav_home_protected',$reject);
$bad=$nav;$bad['items'][1]=$bad['items'][0];
try{BuilderGlobalSpecs::validate('navigation',$bad);$reject=false;}catch(\InvalidArgumentException $e){$reject=true;}
check04('global_nav_duplicate_route_blocked',$reject);
$bad=$nav;$bad['items'][2]['route']='PAYMENT';
try{BuilderGlobalSpecs::validate('navigation',$bad);$reject=false;}catch(\InvalidArgumentException $e){$reject=true;}
check04('global_nav_unknown_route_blocked',$reject);
$failed=array_keys(array_filter($checks,fn($v)=>!$v));
$result=['checks'=>count($checks),'passed'=>count($checks)-count($failed),'failed'=>$failed,'status'=>$failed?'FAIL':'PASS'];
echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";exit($failed?1:0);
