<?php
namespace App\Services\Gsm;

use Illuminate\Support\Facades\DB;

final class GsmVillageRequests
{
    public static function normalize(string $name): string
    {
        $clean=trim((string)preg_replace('/\s+/u',' ',$name));
        return function_exists('mb_strtolower')?mb_strtolower($clean,'UTF-8'):strtolower($clean);
    }

    public static function resolveOrCreate(int $districtId,int $blockId,string $name): array
    {
        $name=trim((string)preg_replace('/\s+/u',' ',$name));
        $normalized=self::normalize($name);
        $key=hash('sha256',$normalized);
        $block=DB::table('gsm_blocks as b')->join('gsm_districts as d','d.id','=','b.district_id')
            ->where('b.id',$blockId)->where('b.district_id',$districtId)->where('b.active',true)->where('d.active',true)
            ->first(['b.id']);
        if(!$block)abort(422,'INVALID_BLOCK_SELECTION');

        $existing=DB::table('gsm_villages')->where('block_id',$blockId)->where('active',true)
            ->get(['id','village_group_id','name'])->first(fn($v)=>self::normalize($v->name)===$normalized);
        if($existing)return ['is_custom'=>false,'group_id'=>(int)$existing->village_group_id,'village_id'=>(int)$existing->id,'name'=>$existing->name];

        $pending=DB::table('gsm_village_requests')->where('block_id',$blockId)->where('normalized_key',$key)
            ->where('status','pending_payment')->orderByDesc('id')->first();
        if($pending)return ['is_custom'=>true,'group_id'=>(int)$pending->village_group_id,'village_id'=>(int)$pending->village_id,
            'name'=>$pending->proposed_name,'normalized_key'=>$key];

        $suffix=substr($key,0,10);
        $base=substr(GsmPolicy::slug($name),0,190);
        $slug='custom-'.$base.'-'.$suffix;
        $groupId=DB::table('gsm_village_groups')->insertGetId([
            'block_id'=>$blockId,'display_name'=>$name,'slug'=>$slug,'panchayat_lgd_code'=>null,
            'panchayat_official_name'=>null,'custom_display'=>true,'active'=>false,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $villageId=DB::table('gsm_villages')->insertGetId([
            'block_id'=>$blockId,'village_group_id'=>$groupId,'name'=>$name,'slug'=>$slug,
            'lgd_code'=>null,'active'=>false,'created_at'=>now(),'updated_at'=>now(),
        ]);
        return ['is_custom'=>true,'group_id'=>$groupId,'village_id'=>$villageId,'name'=>$name,'normalized_key'=>$key];
    }

    public static function record(int $districtId,int $blockId,array $village,string $contributionId): void
    {
        if(!$village['is_custom'])return;
        DB::table('gsm_village_requests')->insert([
            'district_id'=>$districtId,'block_id'=>$blockId,'village_group_id'=>$village['group_id'],
            'village_id'=>$village['village_id'],'contribution_id'=>$contributionId,'proposed_name'=>$village['name'],
            'normalized_key'=>$village['normalized_key'],'status'=>'pending_payment','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public static function activatePaid(string $contributionId): void
    {
        $contribution=DB::table('gsm_contributions')->where('id',$contributionId)->first(['id','status']);
        if(!$contribution||$contribution->status!=='paid')return;
        $request=DB::table('gsm_village_requests')->where('contribution_id',$contributionId)->lockForUpdate()->first();
        if(!$request||!in_array($request->status,['pending_payment','paid_activated'],true))return;
        DB::table('gsm_village_groups')->where('id',$request->village_group_id)->update(['active'=>true,'updated_at'=>now()]);
        DB::table('gsm_villages')->where('id',$request->village_id)->update(['active'=>true,'updated_at'=>now()]);
        DB::table('gsm_village_requests')->where('id',$request->id)->update([
            'status'=>'paid_activated','paid_at'=>$request->paid_at?:now(),'updated_at'=>now(),
        ]);
        GsmPolicy::audit(null,'gsm.custom_village.paid_activated','village_request',$request->id,[
            'district_id'=>$request->district_id,'block_id'=>$request->block_id,'village_id'=>$request->village_id,
            'contribution_id'=>$contributionId,
        ]);
    }

    public static function markRefunded(string $contributionId): void
    {
        DB::table('gsm_village_requests')->where('contribution_id',$contributionId)
            ->update(['status'=>'refunded','updated_at'=>now()]);
    }
}
