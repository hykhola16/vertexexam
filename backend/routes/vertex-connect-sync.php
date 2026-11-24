<?php
// Pure normalization helpers. Provider response examples are not documented;
// accept recognizable shapes only, never treat unknown structures as empty success.
function vcSyncList(array $j,array $keys): array {
 if(!empty($j['hasError'])||($j['success']??true)===false||!empty($j['errors'])||in_array(strtolower(is_string($j['status']??null)?$j['status']:''),['error','failed','fail','failure'],true)||in_array(strtolower((string)($j['type']??'')),['error','failed','fail'],true)) throw new RuntimeException('MSG91 returned an error. Check Auth Key and IP permissions.');
 if(array_is_list($j))return $j;
 $empty=false;foreach($keys as $k){if(isset($j[$k])&&is_array($j[$k])){try{$rows=vcSyncList($j[$k],$keys);if($rows)return $rows;$empty=true;}catch(UnexpectedValueException $e){}}}if($empty)return [];
 throw new UnexpectedValueException('Unrecognized MSG91 response; existing settings were not replaced.');
}
function vcSyncNumbers(array $rows):array {
 $ns=[];foreach($rows as $r){$v=is_array($r)?($r['integrated_number']??$r['integratedNumber']??$r['display_phone_number']??$r['phone_number']??$r['phoneNumber']??$r['whatsapp_number']??$r['whatsappNumber']??$r['number']??$r['mobile']??null):$r;
 if(!is_string($v)&&!is_int($v))throw new UnexpectedValueException('Unrecognized number record from MSG91.');
 $n=preg_replace('/[+\s()-]/','',(string)$v);if(!preg_match('/^[1-9][0-9]{7,14}$/',$n))throw new UnexpectedValueException('Invalid integrated number returned.');$ns[]=$n;}
 return array_values(array_unique($ns));
}
function vcSyncTemplates(array $rows,string $sender,array $old,bool $approvedOnly=false):array {
 $out=[];$unapproved=0;
 foreach($rows as $r){
  if(!is_array($r))throw new UnexpectedValueException('Unrecognized template record.');
  $variants=[];$languages=$r['languages']??null;if(is_string($languages))$languages=json_decode($languages,true);
  if(is_array($languages)&&$languages){
   if(array_is_list($languages))foreach($languages as $variant){if(is_array($variant))$variants[]=$variant;}
   else foreach($languages as $code=>$variant){if(is_array($variant)){if(!isset($variant['language']))$variant['language']=$code;$variants[]=$variant;}}
  }
  if(!$variants)$variants=[[]];
  foreach($variants as $variant){
   $name=$r['name']??$r['template_name']??$r['templateName']??$variant['name']??$variant['template_name']??null;
   $lang=$variant['language']??$variant['code']??$variant['language_code']??$r['language']??$r['template_language']??$r['templateLanguage']??null;if(is_array($lang))$lang=$lang['code']??$lang['name']??null;
   $statusValue=$variant['status']??$variant['template_status']??$variant['templateStatus']??$variant['approval_status']??$variant['approvalStatus']??$variant['state']??$r['status']??$r['template_status']??$r['templateStatus']??$r['approval_status']??$r['approvalStatus']??$r['state']??'';if(is_array($statusValue))$statusValue=$statusValue['name']??$statusValue['status']??$statusValue['value']??'';$status=strtolower(trim((string)$statusValue));if($status===''&&$approvedOnly)$status='approved';if($status==='')throw new UnexpectedValueException('Template approval status missing.');if($status!=='approved'){$unapproved++;continue;}
   if(!is_string($name)||!preg_match('/^[a-z0-9_]{1,128}$/',$name)||!is_string($lang)||!preg_match('/^[a-zA-Z_]{1,15}$/',$lang))throw new UnexpectedValueException('Template name or language missing.');
   $parts=$variant['code']??$variant['components']??$variant['template']['components']??$r['components']??null;if(is_string($parts))$parts=json_decode($parts,true);
   if(is_array($parts)&&!array_is_list($parts)){if(isset($parts['type']))$parts=[$parts];else{$normalized=[];foreach(['header'=>'HEADER','body'=>'BODY','footer'=>'FOOTER','buttons'=>'BUTTONS'] as $key=>$type){if(array_key_exists($key,$parts)){$value=$parts[$key];$normalized[]=$type==='BUTTONS'?['type'=>$type,'buttons'=>is_array($value)?$value:[]]:['type'=>$type,'text'=>is_scalar($value)?(string)$value:''];}}$parts=$normalized?:array_values($parts);}}
   if((!is_array($parts)||!$parts)&&isset($variant['body']))$parts=[['type'=>'BODY','text'=>(string)$variant['body']]];
   if(!is_array($parts)||!$parts)throw new UnexpectedValueException('Template components missing.');
   $t=['sender'=>$sender,'name'=>$name,'language'=>$lang,'label'=>$name,'body'=>'','header'=>'','footer'=>'','media_url'=>null,'buttons'=>[],'components'=>[],'required_parameters'=>[],'unsupported'=>false,'provider_synced'=>true];
   foreach($parts as $p){if(!is_array($p))throw new UnexpectedValueException('Unrecognized template component.');$type=strtoupper((string)($p['type']??''));$txt=(string)($p['text']??'');
    if(in_array($type,['BODY','HEADER'],true)){$t[$type==='BODY'?'body':'header']=$txt;if(preg_match_all('/\{\{\s*([^}]+)\s*\}\}/',$txt,$matches))foreach($matches[1] as $v){if(!ctype_digit(trim($v))){$t['unsupported']=true;continue;}$t['required_parameters'][]=strtolower($type).'_'.trim($v);}if($type==='HEADER'&&in_array(strtoupper((string)($p['format']??'TEXT')),['IMAGE','VIDEO','DOCUMENT'],true))$t['required_parameters'][]='header_1';elseif($type==='HEADER'&&!in_array(strtoupper((string)($p['format']??'TEXT')),['TEXT',''],true))$t['unsupported']=true;}
    elseif($type==='BUTTONS'){foreach($p['buttons']??[] as $idx=>$b){$bt=strtoupper((string)($b['type']??''));$label=(string)($b['text']??$b['title']??'');if(!$label){$t['unsupported']=true;continue;}if($bt==='URL'){$url=(string)($b['url']??'');if(!str_starts_with($url,'https://')){$t['unsupported']=true;continue;}if(str_contains($url,'{{')){$t['required_parameters'][]='button_'.($idx+1);$t['unsupported']=true;continue;}$t['buttons'][]=['type'=>'url','label'=>$label,'url'=>$url];}elseif($bt==='QUICK_REPLY')$t['buttons'][]=['type'=>'reply','label'=>$label];elseif($bt==='PHONE_NUMBER')$t['buttons'][]=['type'=>'phone','label'=>$label];else $t['unsupported']=true;}}
    elseif($type==='FOOTER')$t['footer']=$txt;else $t['unsupported']=true;
   }
   if($t['body']==='')$t['unsupported']=true;$t['required_parameters']=array_values(array_unique($t['required_parameters']));
   foreach($old as $o)if(($o['sender']??'')===$sender&&($o['name']??'')===$name&&($o['language']??'')===$lang){$t['label']=$o['label']??$name;$t['components']=$o['components']??[];$t['media_url']=$o['media_url']??null;break;}
   $out[$name.'|'.$lang]=$t;
  }
 }
 return ['templates'=>array_values($out),'unapproved'=>$unapproved];
}
