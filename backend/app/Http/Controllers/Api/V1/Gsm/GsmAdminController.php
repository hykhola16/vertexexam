<?php
namespace App\Http\Controllers\Api\V1\Gsm;
use App\Services\Gsm\{GsmPolicy,GsmPayment,GsmDirectoryImport};
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class GsmAdminController {
    public function overview():JsonResponse {return response()->json(['ok'=>true,'data'=>[
        'districts'=>DB::table('gsm_districts')->count(),'blocks'=>DB::table('gsm_blocks')->count(),
        'villages'=>DB::table('gsm_villages')->count(),'village_groups'=>DB::table('gsm_village_groups')->count(),
        'supporters'=>DB::table('gsm_contributions')->count(),'paid_supporters'=>DB::table('gsm_contributions')->where('status','paid')->count(),
        'registration_drafts'=>DB::table('gsm_registration_drafts')->where('status','!=','paid')->count(),
        'details_complete_payment_pending'=>DB::table('gsm_registration_drafts')->whereIn('status',['details_completed','payment_pending','provider_error'])->count(),
        'verified_students'=>DB::table('gsm_student_addresses')->whereNotNull('verified_at')->count(),
        'pending_address_changes'=>DB::table('gsm_address_change_requests')->where('status','pending')->count(),
        'pending_village_requests'=>DB::table('gsm_village_requests')->where('status','pending_payment')->count(),
        'paid_village_requests'=>DB::table('gsm_village_requests')->where('status','paid_activated')->count(),
        'lgd_reference_villages'=>DB::table('gsm_lgd_village_registry')->count(),
        'lgd_review_pending'=>DB::table('gsm_lgd_village_registry')->where('mapping_status','!=','VERIFIED_FOR_IMPORT')->count(),
        'settings'=>GsmPolicy::settings()]]);}
    public function villageRequests(Request $r):JsonResponse {
        $d=$r->validate(['status'=>'sometimes|in:pending_payment,paid_activated,reviewed,refunded','q'=>'sometimes|string|max:100']);
        $q=DB::table('gsm_village_requests as r')->join('gsm_districts as d','d.id','=','r.district_id')
            ->join('gsm_blocks as b','b.id','=','r.block_id')->join('gsm_contributions as c','c.id','=','r.contribution_id');
        if(isset($d['status']))$q->where('r.status',$d['status']);
        if(!empty($d['q']))$q->where('r.proposed_name','like','%'.addcslashes($d['q'],'%_\\').'%');
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('r.id')->paginate(50,[
            'r.id','r.proposed_name','r.status','r.paid_at','r.reviewed_at','r.review_note','r.created_at',
            'r.village_group_id','r.village_id','d.name as district','b.name as block','c.id as contribution_id',
            'c.supporter_name','c.phone','c.amount_paise','c.status as payment_status',
        ])]);
    }
    public function reviewVillageRequest(Request $r,int $id):JsonResponse {
        $d=$r->validate(['note'=>'nullable|string|max:500']);
        DB::transaction(function()use($r,$id,$d){$request=DB::table('gsm_village_requests')->where('id',$id)->lockForUpdate()->first();
            if(!$request)abort(404);if(!in_array($request->status,['paid_activated','reviewed'],true))abort(409,'Only paid and activated village requests can be reviewed.');
            DB::table('gsm_village_requests')->where('id',$id)->update(['status'=>'reviewed','reviewed_by'=>$r->user()->id,
                'reviewed_at'=>now(),'review_note'=>$d['note']??null,'updated_at'=>now()]);
            GsmPolicy::audit($r->user()->id,'gsm.custom_village.reviewed','village_request',$id,['note'=>$d['note']??null]);
        });return response()->json(['ok'=>true]);
    }
    public function directory(Request $r):JsonResponse {$d=$r->validate(['district_id'=>'sometimes|integer|min:1','block_id'=>'sometimes|integer|min:1','q'=>'sometimes|string|max:100']);$q=DB::table('gsm_villages as v')->join('gsm_blocks as b','b.id','=','v.block_id')->join('gsm_districts as d','d.id','=','b.district_id')->leftJoin('gsm_village_groups as g','g.id','=','v.village_group_id');if(isset($d['block_id']))$q->where('b.id',$d['block_id']);if(isset($d['district_id']))$q->where('d.id',$d['district_id']);if(!empty($d['q']))$q->where('v.name','like','%'.addcslashes($d['q'],'%_\\').'%');return response()->json(['ok'=>true,'data'=>$q->orderBy('v.name')->paginate(50,['v.id','v.name','v.lgd_code','v.active','v.block_id','v.village_group_id','g.display_name as group_name','b.name as block','d.name as district'])]);}
    /** LGD official records requiring human review; never eligible for automated GSM Premium. */
    public function lgdReview(Request $r):JsonResponse {
        $d=$r->validate(['district_code'=>'sometimes|regex:/^[0-9]{1,24}$/','q'=>'sometimes|string|max:100']);
        $query=DB::table('gsm_lgd_village_registry as v')
            ->where('v.mapping_status','!=','VERIFIED_FOR_IMPORT');
        if (!empty($d['district_code'])) $query->where('v.district_lgd_code',$d['district_code']);
        if (!empty($d['q'])) $query->where('v.village_name','like','%'.addcslashes($d['q'],'%_\\').'%');
        return response()->json(['ok'=>true,'data'=>$query->orderBy('v.district_name')->orderBy('v.village_name')->paginate(50,[
            'v.village_lgd_code','v.village_name','v.district_name','v.district_lgd_code',
            'v.block_name','v.block_lgd_code','v.panchayat_link_count','v.mapping_status'
        ])]);
    }
    public function createDistrict(Request $r):JsonResponse {$d=$r->validate(['name'=>'required|string|min:2|max:125','lgd_code'=>'nullable|digits_between:1,24']);$s=GsmPolicy::slug($d['name']);$id=DB::table('gsm_districts')->insertGetId(['name'=>$d['name'],'slug'=>$s,'lgd_code'=>$d['lgd_code']??null,'created_at'=>now(),'updated_at'=>now()]);GsmPolicy::audit($r->user()->id,'directory.create','district',$id,$d);return response()->json(['ok'=>true,'id'=>$id],201);}
    public function createBlock(Request $r):JsonResponse {$d=$r->validate(['district_id'=>'required|exists:gsm_districts,id','name'=>'required|string|min:2|max:125','lgd_code'=>'nullable|digits_between:1,24']);$id=DB::table('gsm_blocks')->insertGetId(['district_id'=>$d['district_id'],'name'=>$d['name'],'slug'=>GsmPolicy::slug($d['name']),'lgd_code'=>$d['lgd_code']??null,'created_at'=>now(),'updated_at'=>now()]);GsmPolicy::audit($r->user()->id,'directory.create','block',$id,$d);return response()->json(['ok'=>true,'id'=>$id],201);}
    public function createGroup(Request $r):JsonResponse {$d=$r->validate(['block_id'=>'required|exists:gsm_blocks,id','display_name'=>'required|string|min:2|max:220','panchayat_lgd_code'=>'nullable|digits_between:1,24']);$id=DB::table('gsm_village_groups')->insertGetId(['block_id'=>$d['block_id'],'display_name'=>$d['display_name'],'slug'=>GsmPolicy::slug($d['display_name']),'panchayat_lgd_code'=>$d['panchayat_lgd_code']??null,'custom_display'=>true,'created_at'=>now(),'updated_at'=>now()]);GsmPolicy::audit($r->user()->id,'directory.create','group',$id,$d);return response()->json(['ok'=>true,'id'=>$id],201);}
    public function createVillage(Request $r):JsonResponse {$d=$r->validate(['block_id'=>'required|exists:gsm_blocks,id','village_group_id'=>'required|exists:gsm_village_groups,id','name'=>'required|string|min:2|max:160','lgd_code'=>'nullable|digits_between:1,24']);$g=DB::table('gsm_village_groups')->where('id',$d['village_group_id'])->where('block_id',$d['block_id'])->first();if(!$g)throw ValidationException::withMessages(['village_group_id'=>'Group does not belong to this block.']);$id=DB::table('gsm_villages')->insertGetId(['block_id'=>$d['block_id'],'village_group_id'=>$d['village_group_id'],'name'=>$d['name'],'slug'=>GsmPolicy::slug($d['name']),'lgd_code'=>$d['lgd_code']??null,'created_at'=>now(),'updated_at'=>now()]);GsmPolicy::audit($r->user()->id,'directory.create','village',$id,$d);return response()->json(['ok'=>true,'id'=>$id],201);}
    public function updateVillage(Request $r,int $id):JsonResponse {$d=$r->validate(['name'=>'sometimes|string|min:2|max:160','active'=>'sometimes|boolean','village_group_id'=>'sometimes|exists:gsm_village_groups,id']);$v=DB::table('gsm_villages')->where('id',$id)->first();if(!$v)abort(404);if(isset($d['village_group_id']) && !DB::table('gsm_village_groups')->where('id',$d['village_group_id'])->where('block_id',$v->block_id)->exists())throw ValidationException::withMessages(['village_group_id'=>'Group must be in the same block.']);if(isset($d['name']))$d['slug']=GsmPolicy::slug($d['name']);DB::table('gsm_villages')->where('id',$id)->update($d+['updated_at'=>now()]);GsmPolicy::audit($r->user()->id,'directory.update','village',$id,['old'=>$v,'new'=>$d]);return response()->json(['ok'=>true]);}
    public function archiveVillage(Request $r,int $id):JsonResponse {if(!DB::table('gsm_villages')->where('id',$id)->exists())abort(404);DB::table('gsm_villages')->where('id',$id)->update(['active'=>false,'updated_at'=>now()]);GsmPolicy::audit($r->user()->id,'directory.archive','village',$id);return response()->json(['ok'=>true,'message'=>'Archived; records retained for students and payment audit.']);}
    public function import(Request $r,GsmDirectoryImport $service):JsonResponse {$d=$r->validate(['csv'=>'required|file|mimes:csv,txt|max:5120','dry_run'=>'sometimes|boolean']);$result=$service->import($d['csv']->getRealPath(),(bool)($d['dry_run']??true));GsmPolicy::audit($r->user()->id,'directory.import','batch','csv',$result);return response()->json(['ok'=>true,'data'=>$result]);}
    public function settings(Request $r):JsonResponse {$d=$r->validate(['annual_fee_rupees'=>'sometimes|integer|min:1|max:500000','activation_mode'=>'sometimes|in:immediate,scheduled,campaign','scheduled_start_at'=>'required_if:activation_mode,scheduled|nullable|date','require_student_verification'=>'sometimes|boolean']);$values=[];if(isset($d['annual_fee_rupees']))$values['annual_fee_paise']=$d['annual_fee_rupees']*100;foreach(['activation_mode','scheduled_start_at','require_student_verification'] as $key)if(array_key_exists($key,$d))$values[$key]=$d[$key];DB::table('gsm_settings')->updateOrInsert(['id'=>1],$values+['updated_at'=>now()]);GsmPolicy::audit($r->user()->id,'gsm.settings','settings',1,$values);return response()->json(['ok'=>true,'data'=>GsmPolicy::settings()]);}
    public function contributions(Request $r):JsonResponse {
        $d=$r->validate([
            'status'=>'sometimes|in:paid,pending,provider_error,refunded',
            'group_id'=>'sometimes|integer|min:1',
        ]);
        $q=DB::table('gsm_contributions as c')
            ->join('gsm_village_groups as g','g.id','=','c.village_group_id')
            ->join('gsm_blocks as b','b.id','=','g.block_id')
            ->join('gsm_districts as d','d.id','=','b.district_id');
        // This endpoint is the verified contribution ledger. Payment-pending and
        // provider-error records remain visible through the Registration Drafts
        // endpoint and must never appear in the paid contribution list.
        $q->where('c.status','paid');
        if(isset($d['status']))$q->where('c.status',$d['status']);
        if(isset($d['group_id']))$q->where('g.id',$d['group_id']);
        $rows=$q->orderByDesc('c.created_at')->paginate(50,[
            'c.id','c.supporter_name','c.supporter_role','c.phone','c.email',
            'c.amount_paise','c.kind','c.status','c.paid_at','c.created_at',
            'c.supporter_photo_path','g.display_name as village',
            'b.name as block','d.name as district',
        ]);
        $rows->getCollection()->transform(function($row){
            $row->has_photo=!empty($row->supporter_photo_path);
            unset($row->supporter_photo_path);
            return $row;
        });
        return response()->json(['ok'=>true,'data'=>$rows]);
    }
    public function drafts(Request $r):JsonResponse {$d=$r->validate(['status'=>'sometimes|in:location_pending,details_pending,details_completed,payment_pending,provider_error,paid','q'=>'sometimes|string|max:100']);$q=DB::table('gsm_registration_drafts as x')->join('gsm_supporter_accounts as a','a.id','=','x.supporter_account_id')->leftJoin('gsm_districts as d','d.id','=','x.district_id')->leftJoin('gsm_blocks as b','b.id','=','x.block_id')->leftJoin('gsm_village_groups as g','g.id','=','x.village_group_id')->leftJoin('gsm_contributions as c','c.id','=','x.contribution_id');if(isset($d['status']))$q->where('x.status',$d['status']);else $q->where('x.status','!=','paid');if(!empty($d['q'])){$needle='%'.addcslashes($d['q'],'%_\\').'%';$q->where(function($find)use($needle){$find->where('x.supporter_name','like',$needle)->orWhere('a.phone_e164','like',$needle)->orWhere('x.custom_village_name','like',$needle)->orWhere('g.display_name','like',$needle);});}$rows=$q->orderByDesc('x.last_activity_at')->paginate(50,['x.id','x.supporter_name','x.supporter_role','x.email','x.status','x.current_step','x.supporter_photo_path','x.custom_village_name','x.amount_paise','x.contribution_id','x.last_activity_at','x.created_at','a.phone_e164','d.name as district','b.name as block','g.display_name as village','c.status as payment_status']);$rows->getCollection()->transform(function($row){$row->has_photo=!empty($row->supporter_photo_path);unset($row->supporter_photo_path);$row->village=$row->village?:$row->custom_village_name;unset($row->custom_village_name);return $row;});return response()->json(['ok'=>true,'data'=>$rows]);}
    public function draftPhoto(string $id):\Symfony\Component\HttpFoundation\StreamedResponse {$row=DB::table('gsm_registration_drafts')->where('id',$id)->first(['supporter_photo_path','supporter_photo_mime']);if(!$row||!$row->supporter_photo_path)abort(404);$disk=\Illuminate\Support\Facades\Storage::disk('local');abort_unless($disk->exists($row->supporter_photo_path),404);return $disk->response($row->supporter_photo_path,'gsm-draft-supporter-photo.webp',['Content-Type'=>$row->supporter_photo_mime?:'image/webp','Content-Disposition'=>'inline','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
    public function contributionPhoto(string $id):\Symfony\Component\HttpFoundation\StreamedResponse {$row=DB::table('gsm_contributions')->where('id',$id)->first(['supporter_photo_path','supporter_photo_mime']);if(!$row||!$row->supporter_photo_path)abort(404);$disk=\Illuminate\Support\Facades\Storage::disk('local');abort_unless($disk->exists($row->supporter_photo_path),404);$extension=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$row->supporter_photo_mime]??'bin';return $disk->response($row->supporter_photo_path,'gsm-supporter-photo.'.$extension,['Content-Type'=>$row->supporter_photo_mime,'Content-Disposition'=>'inline','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
    public function studentAddresses(Request $r):JsonResponse {
        $d=$r->validate(['status'=>'sometimes|in:pending,verified']);
        $q=DB::table('gsm_student_addresses as a')->join('users as u','u.id','=','a.user_id')
            ->leftJoin('gsm_village_groups as g','g.id','=','a.village_group_id');
        if(($d['status']??'pending')==='pending')$q->whereNull('a.verified_at');else $q->whereNotNull('a.verified_at');
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('a.updated_at')
            ->paginate(50,['a.user_id','u.name as student_name','a.area','a.district_id','a.block_id',
                'a.village_group_id','g.display_name as village','a.city','a.other_state','a.other_district','a.verified_at','a.updated_at'])]);
    }
    public function addressChanges():JsonResponse {return response()->json(['ok'=>true,'data'=>DB::table('gsm_address_change_requests')->where('status','pending')->orderBy('id')->paginate(50)]);}
    public function decideChange(Request $r,int $id):JsonResponse {$d=$r->validate(['decision'=>'required|in:approved,rejected','note'=>'nullable|string|max:500']);DB::transaction(function()use($r,$id,$d){$change=DB::table('gsm_address_change_requests')->where('id',$id)->lockForUpdate()->first();if(!$change||$change->status!=='pending')abort(409);$address=json_decode($change->proposed_address,true,512,JSON_THROW_ON_ERROR);if($d['decision']==='approved'){DB::table('gsm_student_addresses')->where('user_id',$change->user_id)->update($address+['verified_at'=>null,'verified_by'=>null,'updated_at'=>now()]);}DB::table('gsm_address_change_requests')->where('id',$id)->update(['status'=>$d['decision'],'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'review_note'=>$d['note']??null,'updated_at'=>now()]);GsmPolicy::audit($r->user()->id,'address.change.'.$d['decision'],'change',$id,['user_id'=>$change->user_id]);});return response()->json(['ok'=>true]);}
    public function verifyStudent(Request $r,int $user):JsonResponse {$d=$r->validate(['approved'=>'required|boolean']);$updated=DB::table('gsm_student_addresses')->where('user_id',$user)->update(['verified_at'=>$d['approved']?now():null,'verified_by'=>$d['approved']?$r->user()->id:null,'updated_at'=>now()]);if(!$updated)abort(404);GsmPolicy::audit($r->user()->id,'student.address.verify','student',$user,$d);return response()->json(['ok'=>true]);}
    /** Only a PAID, currently pending campaign can be activated. Never re-use an old expired annual payment. */
    public function activateCampaign(Request $r,GsmPayment $payment):JsonResponse {
        $data=$r->validate(['group_ids'=>'required|array|min:1|max:1000','group_ids.*'=>'required|integer|min:1','start_at'=>'required|date']);
        $requested=\Illuminate\Support\Carbon::parse($data['start_at'],'Asia/Kolkata')->utc();
        $start=$requested->greaterThan(now())?$requested:now();
        $activated=0;$skipped=0;
        foreach(array_unique($data['group_ids']) as $groupId){
            $changed=DB::transaction(function()use($groupId,$start){
                $coverage=DB::table('gsm_coverages')->where('village_group_id',$groupId)->lockForUpdate()->first();
                if(!$coverage || $coverage->status!=='pending_campaign' || $coverage->starts_at!==null) return false;
                $funding=DB::table('gsm_contributions')->where('id',$coverage->funding_contribution_id)
                    ->where('village_group_id',$groupId)->where('status','paid')->where('kind','annual_service')->exists();
                if(!$funding)return false;
                $validGroup=DB::table('gsm_village_groups as g')->join('gsm_blocks as b','b.id','=','g.block_id')
                    ->join('gsm_districts as d','d.id','=','b.district_id')
                    ->where('g.id',$groupId)->where('g.active',true)->where('b.active',true)->where('d.active',true)
                    ->whereExists(function($q){$q->selectRaw('1')->from('gsm_villages as v')
                        ->whereColumn('v.village_group_id','g.id')->where('v.active',true);})->exists();
                if(!$validGroup)return false;
                DB::table('gsm_coverages')->where('id',$coverage->id)->update([
                    'status'=>'active','starts_at'=>$start,'expires_at'=>$start->copy()->addYear(),'updated_at'=>now()
                ]);
                return true;
            },3);
            if($changed)$activated++;else $skipped++;
        }
        GsmPolicy::audit($r->user()->id,'gsm.campaign.activate','group','bulk',[
            'activated'=>$activated,'skipped'=>$skipped,'starts_at'=>$start->toIso8601String()
        ]);
        return response()->json(['ok'=>true,'activated'=>$activated,'skipped'=>$skipped]);
    }
}
