<?php
namespace App\Http\Controllers\Api\V1\Gsm;
use App\Services\Gsm\{GsmBannerRenderer,GsmCertificateRenderer,GsmPolicy,GsmPayment,GsmReceiptNumber,GsmSupporterPhoto,GsmVillageRequests};
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
final class GsmPublicController {
    public function districts():JsonResponse {return response()->json(['ok'=>true,'data'=>DB::table('gsm_districts')->where('active',true)->orderBy('name')->get(['id','name'])]);}
    public function blocks(Request $r):JsonResponse {$d=$r->validate(['district_id'=>'required|integer|min:1']);return response()->json(['ok'=>true,'data'=>DB::table('gsm_blocks')->where('active',true)->where('district_id',$d['district_id'])->orderBy('name')->get(['id','name'])]);}
    public function villages(Request $r):JsonResponse {$d=$r->validate(['block_id'=>'required|integer|min:1','q'=>'sometimes|nullable|string|max:80']);$q=DB::table('gsm_village_groups as g')->join('gsm_blocks as b','b.id','=','g.block_id')->join('gsm_districts as d','d.id','=','b.district_id')->where('g.block_id',$d['block_id'])->where('g.active',true)->where('b.active',true)->where('d.active',true)->whereExists(function($sub){$sub->selectRaw('1')->from('gsm_villages as v')->whereColumn('v.village_group_id','g.id')->where('v.active',true);});if(!empty($d['q']))$q->where('g.display_name','like','%'.addcslashes($d['q'],'%_\\').'%');return response()->json(['ok'=>true,'data'=>$q->orderBy('g.display_name')->limit(200)->get(['g.id','g.display_name as name'])]);}
    public function groupStatus(int $group):JsonResponse {
        $row=DB::table('gsm_village_groups as g')->join('gsm_blocks as b','b.id','=','g.block_id')
            ->where('g.id',$group)->where('g.active',true)->where('b.active',true)->first(['g.id']);
        if(!$row)abort(404);
        $hasPaid=GsmPolicy::coverageFunded($group);
        return response()->json(['ok'=>true,'data'=>['annual_fee_sponsored'=>$hasPaid,
            'coverage_active'=>(bool)GsmPolicy::activeCoverage($group),'unlimited_supporters_allowed'=>true]]);
    }
    public function config():JsonResponse {$s=GsmPolicy::settings();return response()->json(['ok'=>true,'data'=>['annual_fee_paise'=>$s->annual_fee_paise,'activation_mode'=>$s->activation_mode,'scheduled_start_at'=>$s->scheduled_start_at,'village_only'=>true,'recognition_digital_only'=>true]]);}
    public function register(Request $r,GsmSupporterPhoto $photos):JsonResponse {
        $d=$r->validate(['district_id'=>'required|integer|min:1','block_id'=>'required|integer|min:1',
            'village_group_id'=>'nullable|required_without:custom_village_name|integer|min:1',
            'custom_village_name'=>['nullable','required_without:village_group_id','string','min:2','max:160','regex:/^[\p{L}\p{M}0-9 .()\/&,\-]+$/u'],
            'supporter_name'=>'required|string|min:2|max:160','supporter_role'=>'required|in:sarpanch,panch,gramvasi,former_sarpanch,nri,other',
            'phone'=>'required|regex:/^[6-9][0-9]{9}$/','email'=>'nullable|email:rfc|max:191',
            'supporter_photo'=>['nullable','file','image','mimetypes:image/jpeg,image/png,image/webp','max:51200','dimensions:min_width=150,min_height=150,max_width=12000,max_height=12000'],
            'public_recognition_consent'=>'sometimes|boolean','agree'=>'required|accepted','amount_rupees'=>'sometimes|integer|min:1|max:500000',
            'additional_amount_rupees'=>'sometimes|integer|min:100|max:500000']);
        if(!empty($d['village_group_id'])&&!empty($d['custom_village_name']))return response()->json(['ok'=>false,'error'=>'CHOOSE_EXISTING_OR_CUSTOM_VILLAGE'],422);
        $settings=GsmPolicy::settings();
        $minimumRupees=(int)ceil($settings->annual_fee_paise/100);
        $requestedRupees=(int)($d['amount_rupees']??$d['additional_amount_rupees']??$minimumRupees);
        if($requestedRupees<$minimumRupees)return response()->json(['ok'=>false,'error'=>'MINIMUM_CONTRIBUTION_AMOUNT',
            'minimum_amount_rupees'=>$minimumRupees],422);
        $amount=$requestedRupees*100;
        $isCustom=!empty($d['custom_village_name']);
        if(!$isCustom){
            $exists=DB::table('gsm_village_groups as g')->join('gsm_blocks as b','b.id','=','g.block_id')->join('gsm_districts as di','di.id','=','b.district_id')
                ->where('g.id',$d['village_group_id'])->where('g.block_id',$d['block_id'])->where('b.district_id',$d['district_id'])->where('g.active',true)->where('b.active',true)->where('di.active',true)->whereExists(function($sub){$sub->selectRaw('1')->from('gsm_villages as v')->whereColumn('v.village_group_id','g.id')->where('v.active',true);})->exists();
            if(!$exists)return response()->json(['ok'=>false,'error'=>'INVALID_VILLAGE_SELECTION'],422);
        }
        $id=(string)Str::uuid();$secret=bin2hex(random_bytes(32));$photoPath=null;$photoMime=null;$photoSize=null;
        if($photo=$r->file('supporter_photo')){
            try{$stored=$photos->store($photo,$id);}catch(\DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
            $photoPath=$stored['path'];$photoMime=$stored['mime'];$photoSize=$stored['size'];
        }
        try{$created=DB::transaction(function()use($d,$isCustom,$amount,$id,$secret,$photoPath,$photoMime,$photoSize){
            $village=$isCustom
                ?GsmVillageRequests::resolveOrCreate((int)$d['district_id'],(int)$d['block_id'],(string)$d['custom_village_name'])
                :['is_custom'=>false,'group_id'=>(int)$d['village_group_id']];
            $groupId=(int)$village['group_id'];
            $additional=GsmPolicy::coverageFunded($groupId);
            // Do not charge another annual fee if a paid legacy contribution has no reconciled coverage.
            if(!$additional && !DB::table('gsm_coverages')->where('village_group_id',$groupId)->exists()
                && DB::table('gsm_contributions')->where('village_group_id',$groupId)->where('kind','annual_service')->where('status','paid')->exists())
                throw new \DomainException('SPONSORSHIP_RECONCILIATION_REQUIRED');
            DB::table('gsm_contributions')->insert(['id'=>$id,'village_group_id'=>$groupId,'supporter_name'=>trim($d['supporter_name']),
                'supporter_role'=>$d['supporter_role'],'phone'=>$d['phone'],'email'=>$d['email']??null,
                'supporter_photo_path'=>$photoPath,'supporter_photo_mime'=>$photoMime,'supporter_photo_size'=>$photoSize,
                'secret_hash'=>hash('sha256',$secret),'public_recognition_consent'=>(bool)($d['public_recognition_consent']??false),
                'policy_version'=>config('legal.policy_version'),'terms_accepted_at'=>now(),
                'public_recognition_consented_at'=>!empty($d['public_recognition_consent'])?now():null,
                'amount_paise'=>$amount,'kind'=>$additional?'additional_support':'annual_service','status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            GsmVillageRequests::record((int)$d['district_id'],(int)$d['block_id'],$village,$id);
            return ['registration_id'=>$id,'access_secret'=>$secret,'amount_paise'=>$amount,'status'=>'pending',
                'kind'=>$additional?'additional_support':'annual_service','custom_village_pending'=>(bool)$village['is_custom']];
        },3);}catch(\DomainException $e){if($photoPath)Storage::disk('local')->delete($photoPath);return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);}catch(\Throwable $e){if($photoPath)Storage::disk('local')->delete($photoPath);throw $e;}
        return response()->json(['ok'=>true,'data'=>$created],201);
    }
    private function owned(string $id,Request $r):object {$secret=(string)$r->header('X-GSM-Access-Secret');if(!preg_match('/^[a-f0-9]{64}$/',$secret))abort(404);return DB::table('gsm_contributions')->where('id',$id)->where('secret_hash',hash('sha256',$secret))->firstOrFail();}
    public function checkout(Request $r,string $id,GsmPayment $payment):JsonResponse {$row=$this->owned($id,$r);try{return response()->json(['ok'=>true,'data'=>$payment->create($row->id,(string)$r->header('X-GSM-Access-Secret'))],201);}catch(\DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);}catch(\Throwable $e){report($e);return response()->json(['ok'=>false,'error'=>'PROVIDER_UNAVAILABLE'],503);}}
    public function status(Request $r,string $id,GsmPayment $payment):JsonResponse {$row=$this->owned($id,$r);if($row->cf_order_id && in_array($row->status,['pending','paid'],true)){try{$payment->sync($row->cf_order_id);}catch(\Throwable $e){report($e);}}$row=DB::table('gsm_contributions')->where('id',$id)->first();$villageRequest=DB::table('gsm_village_requests')->where('contribution_id',$id)->value('status');return response()->json(['ok'=>true,'data'=>['status'=>$row->status,'amount_paise'=>$row->amount_paise,'order_id'=>$row->cf_order_id,'digital_assets_ready'=>$row->status==='paid','custom_village_status'=>$villageRequest]]);}
    public function banner(Request $r,string $id):\Illuminate\Http\Response {
        $row=$this->owned($id,$r);if($row->status!=='paid')abort(403);
        $location=DB::table('gsm_village_groups as g')->join('gsm_blocks as b','b.id','=','g.block_id')->join('gsm_districts as d','d.id','=','b.district_id')->where('g.id',$row->village_group_id)->first(['g.display_name as village','b.name as block','d.name as district']);
        if(!$location)abort(404);
        $bannerId=app(GsmReceiptNumber::class)->ensure($id);
        $svg=app(GsmBannerRenderer::class)->render($row,$location,$bannerId);
        return response($svg,200,['Content-Type'=>'image/svg+xml; charset=UTF-8','Content-Disposition'=>'attachment; filename="gsm-digital-banner-'.$bannerId.'.svg"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function certificate(Request $r,string $id):\Illuminate\Http\Response {
        $row=$this->owned($id,$r);if($row->status!=='paid')abort(403);
        $location=DB::table('gsm_village_groups as g')->join('gsm_blocks as b','b.id','=','g.block_id')->join('gsm_districts as d','d.id','=','b.district_id')->where('g.id',$row->village_group_id)->first(['g.display_name as village','b.name as block','d.name as district']);
        if(!$location)abort(404);
        $certificateId=app(GsmReceiptNumber::class)->ensure($id);
        $svg=app(GsmCertificateRenderer::class)->render($row,$location,$certificateId);
        return response($svg,200,['Content-Type'=>'image/svg+xml; charset=UTF-8','Content-Disposition'=>'attachment; filename="gsm-samman-patra-'.$certificateId.'.svg"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
}
