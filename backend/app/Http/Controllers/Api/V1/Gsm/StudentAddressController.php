<?php
namespace App\Http\Controllers\Api\V1\Gsm;
use App\Services\Gsm\GsmPolicy;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class StudentAddressController {
    public function show(Request $r):JsonResponse {$row=DB::table('gsm_student_addresses')->where('user_id',$r->user()->id)->first();$pending=DB::table('gsm_address_change_requests')->where('user_id',$r->user()->id)->where('status','pending')->exists();return response()->json(['ok'=>true,'data'=>['completed'=>(bool)$row,'address'=>$row,'change_pending'=>$pending,'gsm_premium_eligible'=>(bool)GsmPolicy::studentCoverage((int)$r->user()->id)]]);}
    public static function validated(Request $r):array {
        $d=$r->validate(['area'=>'required|in:haryana_village,haryana_urban,other','district_id'=>'required_if:area,haryana_village,haryana_urban|nullable|integer|min:1',
            'block_id'=>'required_if:area,haryana_village|nullable|integer|min:1','village_group_id'=>'required_if:area,haryana_village|nullable|integer|min:1',
            'city'=>'required_if:area,haryana_urban|nullable|string|max:160','sector'=>'nullable|string|max:160',
            'other_state'=>'required_if:area,other|nullable|string|max:120','other_district'=>'required_if:area,other|nullable|string|max:120']);
        if($d['area']==='haryana_village'){
            $ok=DB::table('gsm_village_groups as g')->join('gsm_blocks as b','b.id','=','g.block_id')->join('gsm_districts as di','di.id','=','b.district_id')
            ->where('g.id',$d['village_group_id'])->where('g.block_id',$d['block_id'])->where('b.district_id',$d['district_id'])
            ->where('g.active',true)->where('b.active',true)->where('di.active',true)
            ->whereExists(function($q){$q->selectRaw('1')->from('gsm_villages as v')->whereColumn('v.village_group_id','g.id')->where('v.active',true);})
            ->exists();if(!$ok)throw ValidationException::withMessages(['village_group_id'=>'Invalid Haryana village/block/district mapping.']);
        }
        if($d['area']==='haryana_urban' && !DB::table('gsm_districts')->where('id',$d['district_id'])->where('active',true)->exists())throw ValidationException::withMessages(['district_id'=>'Invalid district.']);
        return ['area'=>$d['area'],'district_id'=>$d['area']==='other'?null:($d['district_id']??null),
            'block_id'=>$d['area']==='haryana_village'?$d['block_id']:null,'village_group_id'=>$d['area']==='haryana_village'?$d['village_group_id']:null,
            'city'=>$d['area']==='haryana_urban'?trim($d['city']):null,'sector'=>$d['area']==='haryana_urban'?trim($d['sector']??''):null,
            'other_state'=>$d['area']==='other'?trim($d['other_state']):null,'other_district'=>$d['area']==='other'?trim($d['other_district']):null];
    }
    public function save(Request $r):JsonResponse {$data=self::validated($r);$uid=(int)$r->user()->id;
        $out=DB::transaction(function()use($uid,$data){$u=DB::table('users')->where('id',$uid)->lockForUpdate()->first();if(!$u)abort(404);
            $row=DB::table('gsm_student_addresses')->where('user_id',$uid)->first();
            if(!$row){DB::table('gsm_student_addresses')->insert($data+['user_id'=>$uid,'verified_at'=>null,'created_at'=>now(),'updated_at'=>now()]);GsmPolicy::audit($uid,'address.initial','student_address',$uid,$data);return ['status'=>'saved','completed'=>true,'verification'=>'pending'];}
            $reason=request()->validate(['reason'=>'required|string|min:5|max:500'])['reason'];
            $existing=DB::table('gsm_address_change_requests')->where('user_id',$uid)->where('status','pending')->exists();if($existing)throw ValidationException::withMessages(['address'=>'A change request is already pending.']);
            DB::table('gsm_address_change_requests')->insert(['user_id'=>$uid,'proposed_address'=>json_encode($data,JSON_THROW_ON_ERROR),'reason'=>$reason,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            GsmPolicy::audit($uid,'address.change_requested','student_address',$uid,$data);return ['status'=>'pending_admin_approval','completed'=>true];
        });return response()->json(['ok'=>true,'data'=>$out]);}
}
