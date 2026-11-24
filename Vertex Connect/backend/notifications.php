<?php
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
// Called only after existing operator authentication; never trust a sender from the client.
function vcNotificationDevice(Request $r,string $uuid):object {
 $principal=hash('sha256',(string)$r->bearerToken());
 $where=['principal'=>$principal,'device_uuid'=>strtolower($uuid)];
 $device=DB::table('vc_notification_devices')->where($where)->first();
 if(!$device){
  // Baseline preexisting history, so setup does not ring for thousands of imported chats.
  // A recent unread overlap also covers messages arriving during enrollment.
  $floor=(int)DB::table('vc_messages')->max('id');
  DB::table('vc_notification_devices')->insertOrIgnore($where+['floor_id'=>$floor,'last_seen_at'=>time()]);
  $device=DB::table('vc_notification_devices')->where($where)->firstOrFail();
 }
 if((int)$device->last_seen_at<time()-60)DB::table('vc_notification_devices')->where('id',$device->id)->update(['last_seen_at'=>time()]);
 return $device;
}
function vcNotificationQuery(object $device,array $senders) {
 return DB::table('vc_messages as m')->join('vc_chats as c','c.id','=','m.chat_id')->where('m.direction','in')->whereIn('c.sender',$senders)
  ->where(function($q)use($device){$q->where('m.id','>',$device->floor_id)->orWhere(function($x){$x->where('m.sent_at','>=',time()-300)->whereColumn('m.id','>','c.last_read_id');});})
  ->whereNotExists(function($q)use($device){$q->selectRaw('1')->from('vc_notification_receipts as nr')->where('nr.device_id',$device->id)->whereColumn('nr.message_id','m.id');});
}
function vcNotificationFeed(Request $r,array $senders):array {
 $v=$r->validate(['device'=>'required|uuid']);$device=vcNotificationDevice($r,$v['device']);
 $rows=vcNotificationQuery($device,$senders)->orderBy('m.id')->limit(51)->get(['m.id','m.chat_id','m.body','m.kind','m.sent_at','c.customer','c.sender','c.name']);
 $items=$rows->take(50)->map(fn($m)=>['id'=>(int)$m->id,'chat_id'=>(int)$m->chat_id,'sender'=>$m->sender,'customer'=>$m->customer,'name'=>$m->name,'body'=>mb_substr($m->body,0,240),'kind'=>$m->kind,'sent_at'=>(int)$m->sent_at])->values();
 return ['items'=>$items,'has_more'=>$rows->count()>50];
}
function vcNotificationAck(Request $r,array $senders):array {
 $v=$r->validate(['device'=>'required|uuid','ids'=>'required|array|min:1|max:50','ids.*'=>'required|integer|min:1|distinct']);$device=vcNotificationDevice($r,$v['device']);
 // ACK only messages that belong to currently authorized senders; repeated ACK is harmless.
 $ids=DB::table('vc_messages as m')->join('vc_chats as c','c.id','=','m.chat_id')->where('m.direction','in')->whereIn('c.sender',$senders)->whereIn('m.id',$v['ids'])->pluck('m.id');
 foreach($ids as $id)DB::table('vc_notification_receipts')->insertOrIgnore(['device_id'=>$device->id,'message_id'=>$id,'acked_at'=>time()]);
 return ['ok'=>true];
}
