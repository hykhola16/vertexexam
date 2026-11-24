<?php
use Illuminate\Support\Facades\{DB,Crypt,Http};
function vcRank(string $s):int {return ['sending'=>0,'unknown'=>1,'accepted'=>2,'sent'=>3,'failed'=>4,'delivered'=>5,'read'=>6,'received'=>6][$s]??0;}
function vcStatus(string $old,string $new):string {return vcRank($new)>vcRank($old)?$new:$old;}
function vcId($value):?string {return is_string($value)&&trim($value)!==''&&strlen($value)<=191?trim($value):null;}
function vcRender(string $text,array $values,string $prefix):string {return preg_replace_callback('/\{\{\s*([^}]+?)\s*\}\}/',function($m)use($values,$prefix){$p=$values[$prefix.'_'.trim($m[1])]??null;$v=is_array($p)?($p['text']??$p['value']??null):$p;return is_scalar($v)?(string)$v:$m[0];},$text);}
function vcDecodeContent($value):array {
 if(is_array($value))return $value;
 if(!is_string($value)||trim($value)==='')return [];
 $decoded=json_decode($value,true);
 return is_array($decoded)?$decoded:[];
}
function vcPayloadLayers(array $payload):array {
 $layers=[$payload];
 foreach(['data','payload','message','event'] as $key){$value=$payload[$key]??null;if(is_array($value)&&!array_is_list($value))$layers[]=$value;}
 return $layers;
}
function vcPickPayload(array $layers,array $keys){foreach($layers as $layer)foreach($keys as $key){if(array_key_exists($key,$layer)&&$layer[$key]!==null&&$layer[$key]!=='')return $layer[$key];}return null;}
function vcInboundMessages(array $payload):array {
 $layers=vcPayloadLayers($payload);
 foreach($layers as $layer){
  foreach(['messages','message'] as $key){$value=$layer[$key]??null;if(is_string($value))$value=json_decode($value,true)?:null;if(is_array($value)&&$value){return array_is_list($value)?array_values(array_filter($value,'is_array')):[$value];}}
 }
 foreach($layers as $layer){foreach(['id','message_id','messageId','wamid','from','text','body','caption','interactive','button','timestamp'] as $key){if(array_key_exists($key,$layer))return [$layer];}}
 return [];
}
function vcTextValue($value):string {
 if(is_string($value)||is_numeric($value))return trim((string)$value);
 if(!is_array($value))return '';
 foreach(['text','value','body','title','caption','content','data'] as $key){if(array_key_exists($key,$value)){$text=vcTextValue($value[$key]);if($text!=='')return $text;}}
 return '';
}
function vcMessageBody(array $payload,array $message,array $content,array $interactive,array $button):string {
 $candidates=[
  $message['text']['body']??null,$message['text']??null,$message['body']??null,$message['caption']??null,
  $message['interactive']['button_reply']['title']??null,$message['interactive']['list_reply']['title']??null,
  $message['button']['text']??null,$message['button']['title']??null,
  $interactive['body']['text']??null,$interactive['text']??null,
  $interactive['button_reply']['title']??null,$interactive['list_reply']['title']??null,
  $button['text']??null,$button['title']??null,
  $payload['text']??null,$payload['body']??null,$payload['caption']??null,
 $content['text']??null,$content['body']??null,$content['body_text']??null,$content['message']??null,
  $content['button_reply']??null,
 ];
 foreach(vcPayloadLayers($payload) as $layer){$candidates[]=$layer['text']??null;$candidates[]=$layer['body']??null;$candidates[]=$layer['caption']??null;$candidates[]=$layer['message']??null;$candidates[]=$layer['data']??null;$decodedButton=vcDecodeContent($layer['button']??null);$candidates[]=$decodedButton['text']??null;$candidates[]=$decodedButton['title']??null;$candidates[]=$decodedButton['payload']??null;}$decodedContentButton=vcDecodeContent($content['button']??null);$candidates[]=$decodedContentButton['text']??null;$candidates[]=$decodedContentButton['title']??null;$candidates[]=$decodedContentButton['payload']??null;
 foreach($candidates as $candidate){$text=vcTextValue($candidate);if($text!=='')return $text;}
 // MSG91 log content is a JSON string such as {"body_1":{"type":"text","text":"..."}}.
 foreach($content as $key=>$candidate){if(preg_match('/^(body|message|text)(?:_[0-9]+)?$/i',(string)$key)){$text=vcTextValue($candidate);if($text!=='')return $text;}}
 return '';
}
function vcCanonical($p){if(!is_array($p))return $p;if(!array_is_list($p))ksort($p);foreach($p as &$v)$v=vcCanonical($v);return $p;}
function vcFingerprint(string $direction,array $payload):string{return hash('sha256',$direction.'|'.json_encode(vcCanonical($payload),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
function vcEvent(string $direction,array $p,string $source):void{
 DB::table('vc_events')->insertOrIgnore(['fingerprint'=>vcFingerprint($direction,$p),'direction'=>$direction,'source'=>$source,'payload'=>Crypt::encryptString(json_encode($p,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)),'state'=>'pending','received_at'=>time(),'available_at'=>time()]);
}
// Each event is committed before acknowledging HTTP. A transaction owns the row during processing.
function vcDrain(callable $ingest,int $limit=200):array{
 $counts=['processed'=>0,'retried'=>0];
 $ids=DB::table('vc_events')->whereIn('state',['pending','retry'])->where('available_at','<=',time())->orderBy('id')->limit($limit)->pluck('id');
 foreach($ids as $id){try{DB::transaction(function()use($id,$ingest,&$counts){$e=DB::table('vc_events')->where('id',$id)->lockForUpdate()->first();if(!$e||!in_array($e->state,['pending','retry'],true)||$e->available_at>time())return;$p=json_decode(Crypt::decryptString($e->payload),true,512,JSON_THROW_ON_ERROR);$result=$ingest($p,$e->direction);if(empty($result['processed'])||!empty($result['skipped']))throw new UnexpectedValueException('Unmapped or incomplete event; inspect provider payload.');DB::table('vc_events')->where('id',$id)->update(['state'=>'done','error'=>null,'attempts'=>$e->attempts+1]);$counts['processed']++;});}catch(Throwable $ex){DB::transaction(function()use($id,&$counts){$e=DB::table('vc_events')->where('id',$id)->lockForUpdate()->first();if(!$e||!in_array($e->state,['pending','retry'],true))return;$a=$e->attempts+1;DB::table('vc_events')->where('id',$id)->update(['state'=>$a>=12?'dead':'retry','attempts'=>$a,'available_at'=>time()+min(3600,15*(2**min($a,8))),'error'=>'Processing failed: inspect mapped fields / IDs / sender / database.']);$counts['retried']++;});}}
 return $counts;
}
function vcProviderGet(string $key,string $path,array $query=[]):array {
 $res=Http::withOptions(['allow_redirects'=>false])->acceptJson()->withHeaders(['authkey'=>$key])->connectTimeout(5)->timeout(45)->get('https://control.msg91.com'.$path,$query);$j=$res->json();if(!$res->successful()||!is_array($j))throw new RuntimeException('MSG91 rejected read request or returned invalid JSON.');return $j;
}
function vcKey():string {$s=DB::table('vc_settings')->where('key','authkey')->value('value');if(!$s)throw new RuntimeException('MSG91 key not configured');return Crypt::decryptString($s);}
function vcRun(string $kind,callable $task):array {
 $id=DB::table('vc_sync_runs')->insertGetId(['kind'=>$kind,'state'=>'running','started_at'=>time()]);try{$r=$task();DB::table('vc_sync_runs')->where('id',$id)->update(['state'=>!empty($r['possibly_truncated'])?'partial':'ok','finished_at'=>time(),'summary'=>json_encode($r,JSON_THROW_ON_ERROR)]);return $r;}catch(Throwable $e){DB::table('vc_sync_runs')->where('id',$id)->update(['state'=>'failed','finished_at'=>time(),'summary'=>'Provider read or processing failed; verify connection and response.']);throw $e;}
}
function vcReconcile(string $start,string $end,int $limit):array {
 $j=vcProviderGet(vcKey(),'/api/v5/report/logs/wa',['startDate'=>$start,'endDate'=>$end,'limit'=>$limit]);$rows=vcSyncList($j,['logs','results','items','data']);$queued=0;$invalid=0;
 foreach($rows as $row){if(!is_array($row)){$invalid++;continue;}$d=(string)($row['direction']??'');$direction=match($d){'0','inbound'=>'inbound','1','outbound'=>'outbound',default=>'unknown'};vcEvent($direction,$row,'logs');$queued++;if($direction==='unknown')$invalid++;}
 return ['processed'=>$queued,'queued'=>$queued,'skipped'=>$invalid,'returned'=>count($rows),'possibly_truncated'=>count($rows)>=$limit||$invalid>0];
}
function vcHealth():array {
 return ['events'=>DB::table('vc_events')->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total','state'),'last_webhook'=>DB::table('vc_events')->where('source','webhook')->max('received_at'),'last_inbound'=>DB::table('vc_events')->where('source','webhook')->where('direction','inbound')->max('received_at'),'last_outbound'=>DB::table('vc_events')->where('source','webhook')->where('direction','outbound')->max('received_at'),'runs'=>DB::table('vc_sync_runs')->orderByDesc('id')->limit(10)->get()];
}
