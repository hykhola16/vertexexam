<?php

namespace App\Http\Controllers\Api\V1\Gsm;

use App\Domain\Auth\{OtpPurpose,PhoneNormalizer};
use App\Models\OtpChallenge;
use App\Services\Auth\ChallengeService;
use App\Services\Gsm\{GsmPayment,GsmPolicy,GsmReceiptNumber,GsmSupporterPhoto,GsmVillageRequests};
use App\Services\SystemSettings;
use Illuminate\Http\{JsonResponse,Request};
use Illuminate\Support\Facades\{Crypt,DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GsmSupporterController
{
    public function __construct(private readonly ChallengeService $challenges,private readonly SystemSettings $settings) {}

    public function otpStart(Request $request): JsonResponse
    {
        $data=$request->validate(['phone'=>'required|string|max:25']);
        try{$phone=PhoneNormalizer::indianMobile($data['phone']);}
        catch(\InvalidArgumentException){throw ValidationException::withMessages(['phone'=>'सही 10 अंकों का भारतीय WhatsApp नंबर दर्ज करें।']);}
        $demoCode=$this->demoOtpFor($phone);
        if($demoCode===null&&!$this->otpReady())return response()->json(['ok'=>false,'code'=>'WHATSAPP_OTP_NOT_CONFIGURED','error'=>'WhatsApp OTP सेवा अभी configured नहीं है। Admin को MSG91 Auth Key, integrated number और enabled setting पूरी करनी होगी।'],503);
        $challenge=$demoCode!==null
            ?$this->challenges->startLocalDemo($phone,OtpPurpose::GsmSupporter,$demoCode)
            :$this->challenges->start($phone,OtpPurpose::GsmSupporter);
        return response()->json(['ok'=>true,'data'=>$challenge],202);
    }

    public function otpResend(Request $request): JsonResponse
    {
        $data=$request->validate(['challenge_id'=>'required|uuid']);
        $challenge=OtpChallenge::whereKey($data['challenge_id'])->where('purpose',OtpPurpose::GsmSupporter->value)->first();
        if(!$challenge)throw ValidationException::withMessages(['challenge_id'=>'Verification request is no longer valid.']);
        $demoCode=$this->demoOtpFor($challenge->phone_e164);
        $result=$demoCode!==null?$this->challenges->resendLocalDemo($challenge->id,$demoCode):$this->challenges->resend($challenge->id);
        return response()->json(['ok'=>true,'data'=>$result],202);
    }

    public function otpStatus(Request $request): JsonResponse
    {
        $data=$request->validate(['challenge_id'=>'required|uuid']);
        $exists=OtpChallenge::whereKey($data['challenge_id'])->where('purpose',OtpPurpose::GsmSupporter->value)->exists();
        return response()->json(['ok'=>true,'data'=>$exists?$this->challenges->status($data['challenge_id']):['status'=>'pending']]);
    }

    public function otpVerify(Request $request): JsonResponse
    {
        $data=$request->validate(['challenge_id'=>'required|uuid','otp'=>'required|digits:6']);
        $result=$this->challenges->consume($data['challenge_id'],$data['otp'],OtpPurpose::GsmSupporter,function($challenge)use($request){
            $existing=DB::table('gsm_supporter_accounts')->where('phone_e164',$challenge->phone_e164)->first();
            if($existing){
                abort_unless($existing->status==='active',403,'Supporter account is not active.');
                $accountId=(int)$existing->id;
                DB::table('gsm_supporter_accounts')->where('id',$accountId)->update(['phone_verified_at'=>now(),'last_login_at'=>now(),'updated_at'=>now()]);
            }else{
                $accountId=DB::table('gsm_supporter_accounts')->insertGetId(['phone_e164'=>$challenge->phone_e164,'status'=>'active','phone_verified_at'=>now(),'last_login_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            }
            $token=bin2hex(random_bytes(32));
            DB::table('gsm_supporter_sessions')->insert(['id'=>(string)Str::uuid(),'supporter_account_id'=>$accountId,'token_digest'=>hash('sha256',$token),'ip_address'=>$request->ip(),'user_agent'=>substr((string)$request->userAgent(),0,255),'last_seen_at'=>now(),'expires_at'=>now()->addDays(30),'created_at'=>now(),'updated_at'=>now()]);
            $old=DB::table('gsm_supporter_sessions')->where('supporter_account_id',$accountId)->orderByDesc('created_at')->pluck('id')->skip(5)->all();
            if($old)DB::table('gsm_supporter_sessions')->whereIn('id',$old)->delete();
            $draft=$this->activeDraft($accountId);
            return ['access_token'=>$token,'token_type'=>'Bearer','expires_at'=>now()->addDays(30)->toIso8601String(),'is_new'=>!$existing,'next_step'=>$this->nextStep($draft,$accountId)];
        });
        if(is_array($result)&&!empty($result['otp_locked']))abort(429,'Too many verification attempts.');
        if(is_array($result)&&isset($result['otp_error']))throw ValidationException::withMessages(['otp'=>$result['otp_error']]);
        return response()->json(['ok'=>true,'data'=>$result]);
    }

    public function session(Request $request): JsonResponse
    {
        $account=$this->account($request);$draft=$this->activeDraft((int)$account->id);
        return response()->json(['ok'=>true,'data'=>['phone'=>$this->phoneForDisplay($account->phone_e164),'next_step'=>$this->nextStep($draft,(int)$account->id),'draft'=>$this->draftPayload($draft)]]);
    }

    public function logout(Request $request): JsonResponse
    {
        [, $session]=$this->accountAndSession($request);
        DB::table('gsm_supporter_sessions')->where('id',$session->id)->delete();
        return response()->json(['ok'=>true]);
    }

    public function saveLocation(Request $request): JsonResponse
    {
        $account=$this->account($request);
        $data=$request->validate(['district_id'=>'required|integer|min:1','block_id'=>'required|integer|min:1','village_group_id'=>'nullable|required_without:custom_village_name|integer|min:1','custom_village_name'=>['nullable','required_without:village_group_id','string','min:2','max:160','regex:/^[\p{L}\p{M}0-9 .()\/&,\-]+$/u']]);
        if(!empty($data['village_group_id'])&&!empty($data['custom_village_name']))throw ValidationException::withMessages(['village_group_id'=>'सूची का गाँव या नया गाँव—इनमें से केवल एक चुनें।']);
        $this->validateLocation($data);
        $draft=DB::transaction(function()use($account,$data){
            $draft=$this->activeDraft((int)$account->id,true);
            if($draft&&$draft->contribution_id)abort(409,'Payment शुरू होने के बाद गाँव नहीं बदला जा सकता।');
            $values=['district_id'=>$data['district_id'],'block_id'=>$data['block_id'],'village_group_id'=>$data['village_group_id']??null,'custom_village_name'=>isset($data['custom_village_name'])?trim($data['custom_village_name']):null,'status'=>'details_pending','current_step'=>2,'last_activity_at'=>now(),'updated_at'=>now()];
            if($draft){DB::table('gsm_registration_drafts')->where('id',$draft->id)->update($values);return DB::table('gsm_registration_drafts')->where('id',$draft->id)->first();}
            // Returning supporters only choose the next village and pay. Reuse their latest
            // verified profile while collecting payment/publicity consent per village.
            $profile=DB::table('gsm_contributions')->where('supporter_account_id',$account->id)
                ->where('status','paid')->orderByDesc('paid_at')->orderByDesc('created_at')->first();
            if($profile)$values=array_merge($values,['supporter_name'=>$profile->supporter_name,
                'supporter_role'=>$profile->supporter_role,'email'=>$profile->email,
                'supporter_photo_path'=>$profile->supporter_photo_path,'supporter_photo_mime'=>$profile->supporter_photo_mime,
                'supporter_photo_size'=>$profile->supporter_photo_size,'status'=>'details_completed','current_step'=>3,
                'details_completed_at'=>now()]);
            $id=(string)Str::uuid();DB::table('gsm_registration_drafts')->insert($values+['id'=>$id,'supporter_account_id'=>$account->id,'created_at'=>now()]);return DB::table('gsm_registration_drafts')->where('id',$id)->first();
        });
        return response()->json(['ok'=>true,'data'=>$this->draftPayload($draft)]);
    }

    public function saveDetails(Request $request,GsmSupporterPhoto $photos): JsonResponse
    {
        $account=$this->account($request);$draft=$this->activeDraft((int)$account->id);
        if(!$draft||!$draft->district_id||!$draft->block_id)abort(409,'पहले गाँव चुनें।');
        if($draft->contribution_id)abort(409,'Payment शुरू होने के बाद विवरण नहीं बदला जा सकता।');
        $data=$request->validate(['supporter_name'=>'required|string|min:2|max:160','supporter_role'=>'required|in:sarpanch,panch,gramvasi,former_sarpanch,nri,other','email'=>'nullable|email:rfc|max:191','supporter_photo'=>['nullable','file','image','mimetypes:image/jpeg,image/png,image/webp','max:51200','dimensions:min_width=150,min_height=150,max_width=12000,max_height=12000']]);
        $photo=null;if($file=$request->file('supporter_photo')){try{$photo=$photos->store($file,$draft->id);}catch(\DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}}
        $values=['supporter_name'=>trim($data['supporter_name']),'supporter_role'=>$data['supporter_role'],'email'=>isset($data['email'])&&$data['email']!==''?strtolower($data['email']):null,'status'=>'details_completed','current_step'=>3,'details_completed_at'=>now(),'last_activity_at'=>now(),'updated_at'=>now()];
        if($photo)$values+=['supporter_photo_path'=>$photo['path'],'supporter_photo_mime'=>$photo['mime'],'supporter_photo_size'=>$photo['size']];
        DB::table('gsm_registration_drafts')->where('id',$draft->id)->update($values);
        return response()->json(['ok'=>true,'data'=>$this->draftPayload(DB::table('gsm_registration_drafts')->where('id',$draft->id)->first())]);
    }

    public function completeRegistration(Request $request): JsonResponse
    {
        $account=$this->account($request);$draft=$this->activeDraft((int)$account->id);
        if(!$draft||!$draft->details_completed_at)abort(409,'पहले सहयोगी का विवरण पूरा करें।');
        $data=$request->validate(['amount_rupees'=>'required|integer|min:1|max:500000','public_recognition_consent'=>'sometimes|boolean','banner_photo_consent'=>'sometimes|boolean','agree'=>'required|accepted']);
        $minimum=(int)ceil(GsmPolicy::settings()->annual_fee_paise/100);if((int)$data['amount_rupees']<$minimum)return response()->json(['ok'=>false,'error'=>'MINIMUM_CONTRIBUTION_AMOUNT','minimum_amount_rupees'=>$minimum],422);
        if($draft->contribution_id)return response()->json(['ok'=>true,'data'=>['registration_id'=>$draft->contribution_id,'amount_paise'=>$draft->amount_paise,'status'=>$draft->status]]);
        try{$result=DB::transaction(function()use($account,$draft,$data){
            $locked=DB::table('gsm_registration_drafts')->where('id',$draft->id)->lockForUpdate()->first();
            if($locked->contribution_id)return ['registration_id'=>$locked->contribution_id,'amount_paise'=>$locked->amount_paise,'status'=>$locked->status];
            $location=['district_id'=>(int)$locked->district_id,'block_id'=>(int)$locked->block_id,'village_group_id'=>$locked->village_group_id,'custom_village_name'=>$locked->custom_village_name];$this->validateLocation($location);
            $village=$locked->custom_village_name?GsmVillageRequests::resolveOrCreate((int)$locked->district_id,(int)$locked->block_id,$locked->custom_village_name):['is_custom'=>false,'group_id'=>(int)$locked->village_group_id];
            $groupId=(int)$village['group_id'];$additional=GsmPolicy::coverageFunded($groupId);
            $alreadyAdded=DB::table('gsm_contributions')->where('supporter_account_id',$account->id)
                ->where('village_group_id',$groupId)->whereIn('status',['pending','provider_error','paid'])->exists();
            if($alreadyAdded)throw new \DomainException('This village is already added to your GSM dashboard.');
            if(!$additional&&!DB::table('gsm_coverages')->where('village_group_id',$groupId)->exists()&&DB::table('gsm_contributions')->where('village_group_id',$groupId)->where('kind','annual_service')->where('status','paid')->exists())throw new \DomainException('SPONSORSHIP_RECONCILIATION_REQUIRED');
            $id=(string)Str::uuid();$secret=bin2hex(random_bytes(32));$public=(bool)($data['public_recognition_consent']??false);$banner=(bool)($data['banner_photo_consent']??false);$amount=(int)$data['amount_rupees']*100;
            DB::table('gsm_contributions')->insert(['id'=>$id,'supporter_account_id'=>$account->id,'gsm_draft_id'=>$locked->id,'village_group_id'=>$groupId,'supporter_name'=>$locked->supporter_name,'supporter_role'=>$locked->supporter_role,'phone'=>substr($account->phone_e164,-10),'email'=>$locked->email,'supporter_photo_path'=>$locked->supporter_photo_path,'supporter_photo_mime'=>$locked->supporter_photo_mime,'supporter_photo_size'=>$locked->supporter_photo_size,'secret_hash'=>hash('sha256',$secret),'public_recognition_consent'=>$public,'banner_photo_consent'=>$banner,'policy_version'=>config('legal.policy_version'),'terms_accepted_at'=>now(),'public_recognition_consented_at'=>$public?now():null,'banner_photo_consented_at'=>$banner?now():null,'amount_paise'=>$amount,'kind'=>$additional?'additional_support':'annual_service','status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            GsmVillageRequests::record((int)$locked->district_id,(int)$locked->block_id,$village,$id);
            DB::table('gsm_registration_drafts')->where('id',$locked->id)->update(['amount_paise'=>$amount,'public_recognition_consent'=>$public,'banner_photo_consent'=>$banner,'policy_version'=>config('legal.policy_version'),'terms_accepted_at'=>now(),'status'=>'payment_pending','current_step'=>4,'contribution_id'=>$id,'contribution_secret_ciphertext'=>Crypt::encryptString($secret),'payment_started_at'=>now(),'last_activity_at'=>now(),'updated_at'=>now()]);
            return ['registration_id'=>$id,'amount_paise'=>$amount,'status'=>'payment_pending','custom_village_pending'=>(bool)$village['is_custom']];
        },3);}catch(\DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);}
        return response()->json(['ok'=>true,'data'=>$result],201);
    }

    public function checkout(Request $request,string $id,GsmPayment $payment): JsonResponse
    {
        $account=$this->account($request);$draft=$this->ownedDraftForContribution((int)$account->id,$id);
        try{$result=$payment->create($id,Crypt::decryptString($draft->contribution_secret_ciphertext));return response()->json(['ok'=>true,'data'=>$result],201);}
        catch(\DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],409);}catch(\Throwable $e){report($e);return response()->json(['ok'=>false,'error'=>'PROVIDER_UNAVAILABLE'],503);}
    }

    public function paymentStatus(Request $request,string $id,GsmPayment $payment): JsonResponse
    {
        $account=$this->account($request);$draft=$this->ownedDraftForContribution((int)$account->id,$id);$row=DB::table('gsm_contributions')->where('id',$id)->first();
        if($row->cf_order_id&&in_array($row->status,['pending','provider_error','paid'],true)){try{$payment->sync($row->cf_order_id);}catch(\Throwable $e){report($e);}}
        $row=DB::table('gsm_contributions')->where('id',$id)->first();if($row->status==='paid'&&$draft->status!=='paid')DB::table('gsm_registration_drafts')->where('id',$draft->id)->update(['status'=>'paid','current_step'=>4,'last_activity_at'=>now(),'updated_at'=>now()]);
        return response()->json(['ok'=>true,'data'=>['status'=>$row->status,'amount_paise'=>$row->amount_paise,'order_id'=>$row->cf_order_id,'digital_assets_ready'=>$row->status==='paid']]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $account=$this->account($request);
        // Provider verification can complete while the dashboard is closed. Sync paid drafts so
        // a supporter can immediately start the next village instead of being stuck at payment.
        $paidDraftIds=DB::table('gsm_registration_drafts as x')->join('gsm_contributions as c','c.id','=','x.contribution_id')
            ->where('x.supporter_account_id',$account->id)->where('c.status','paid')->where('x.status','!=','paid')->pluck('x.id');
        if($paidDraftIds->isNotEmpty())DB::table('gsm_registration_drafts')->whereIn('id',$paidDraftIds)->update([
            'status'=>'paid','current_step'=>4,'last_activity_at'=>now(),'updated_at'=>now(),
        ]);
        $draft=$this->activeDraft((int)$account->id);
        $rows=DB::table('gsm_contributions as c')->join('gsm_village_groups as g','g.id','=','c.village_group_id')
            ->join('gsm_blocks as b','b.id','=','g.block_id')->join('gsm_districts as d','d.id','=','b.district_id')
            ->leftJoin('gsm_coverages as coverage','coverage.village_group_id','=','g.id')
            ->where('c.supporter_account_id',$account->id)->orderByDesc('c.created_at')
            ->get(['c.id','c.village_group_id','c.amount_paise','c.kind','c.status','c.cf_order_id','c.cf_payment_id',
                'c.paid_at','c.created_at','c.supporter_name','c.supporter_photo_path','g.display_name as village',
                'b.name as block','d.name as district','coverage.status as coverage_status','coverage.starts_at','coverage.expires_at']);
        $currentFee=(int)(GsmPolicy::settings()->annual_fee_paise??0);
        $rows->transform(function($row)use($currentFee){
            // Pending annual checkouts always show the current admin fee. The
            // contribution amount is persisted/repriced when checkout starts.
            if($row->kind==='annual_service'&&$row->status!=='paid'&&$currentFee>0)$row->amount_paise=$currentFee;
            $row->has_photo=!empty($row->supporter_photo_path);unset($row->supporter_photo_path);
            $row->assets_ready=$row->status==='paid';
            $row->activation_status=$row->status==='paid'?($row->coverage_status?:'payment_verified'):'payment_pending';return $row;});
        $activeVillages=$rows->filter(fn($row)=>$row->status==='paid'&&$row->coverage_status==='active')
            ->pluck('village_group_id')->unique()->count();
        return response()->json(['ok'=>true,'data'=>['phone'=>$this->phoneForDisplay($account->phone_e164),
            'next_step'=>$this->nextStep($draft,(int)$account->id),'draft'=>$this->draftPayload($draft),
            'active_villages'=>$activeVillages,'can_add_village'=>$draft===null,'contributions'=>$rows]]);
    }

    public function receipt(Request $request,string $id,GsmReceiptNumber $receipts): \Illuminate\Http\Response
    {
        $account=$this->account($request);
        $row=DB::table('gsm_contributions as c')
            ->join('gsm_village_groups as g','g.id','=','c.village_group_id')
            ->join('gsm_blocks as b','b.id','=','g.block_id')
            ->join('gsm_districts as d','d.id','=','b.district_id')
            ->where('c.id',$id)->where('c.supporter_account_id',$account->id)
            ->first(['c.*','g.display_name as village','b.name as block','d.name as district']);
        if(!$row)abort(404);if($row->status!=='paid')abort(403);

        $receiptNumber=$receipts->ensure($id);
        $tax=$receipts->inclusiveGstBreakdown((int)$row->amount_paise);
        $e=fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
        $money=fn(int $paise)=>number_format(abs($paise)/100,2);
        $roundOff=($tax['round_off_paise']>0?'+':($tax['round_off_paise']<0?'−':'' )).'₹'.$money($tax['round_off_paise']);
        $date=$row->paid_at?date('d-m-Y H:i',strtotime($row->paid_at)):'—';
        $phone=preg_replace('/\D+/','',(string)$row->phone);
        if(strlen($phone)>10)$phone=substr($phone,-10);
        $phoneDisplay=strlen($phone)===10?'+91 '.substr($phone,0,5).' '.substr($phone,5):$phone;
        $location=implode(' / ',array_filter([$row->village,$row->block,$row->district]));
        $logoPath=public_path('assets/approved/vertexexam-official-logo.png');
        $logo=is_file($logoPath)?'data:image/png;base64,'.base64_encode((string)file_get_contents($logoPath)):'';
        $logoHtml=$logo!==''?'<img src="'.$logo.'" alt="Vertex Exam logo">':'';
        $supplierName=(string)config('vertexexam.gsm_receipt.supplier_name','VERTEX GROUPS');
        $gstin=(string)config('vertexexam.gsm_receipt.gstin','');
        $sac=(string)config('vertexexam.gsm_receipt.sac','');
        $taxMeta=array_filter([$gstin!==''?'GSTIN: '.$gstin:'',$sac!==''?'SAC: '.$sac:'']);
        $taxMetaHtml=$taxMeta?'<span class="tax-id">'.$e(implode(' · ',$taxMeta)).'</span>':'';

        $html='<!doctype html><html lang="hi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($receiptNumber).' · Payment Receipt</title><style>
        *{box-sizing:border-box}body{font:15px/1.5 Arial,"Noto Sans Devanagari",sans-serif;color:#17324d;background:#f3f7fb;margin:0;padding:32px}.receipt{max-width:780px;margin:auto;background:#fff;border:2px solid #174b78;border-radius:16px;padding:30px;box-shadow:0 10px 28px #14345118}.brand{display:flex;align-items:center;gap:14px;padding-bottom:18px;border-bottom:2px solid #e1e9f0}.brand img{width:70px;height:70px;object-fit:contain;border-radius:14px}.brand h1{margin:0;color:#0b3459;font-size:25px}.brand small{display:block;margin-top:3px;color:#526b7e;font-weight:800;letter-spacing:.12em}.brand .tax-id{display:block;margin-top:4px;color:#294961;font-size:12px;font-weight:700}.receipt h2{margin:24px 0 14px;color:#0b3459}.details,.amounts{width:100%;border-collapse:collapse}.details td,.amounts td{padding:10px 12px;border-bottom:1px solid #dce5ec}.details td:first-child,.amounts td:first-child{font-weight:700;width:42%;color:#294961}.amounts td:last-child{text-align:right;font-variant-numeric:tabular-nums}.amounts .total td{font-size:18px;font-weight:900;color:#0b3459;border-top:2px solid #174b78;border-bottom:0}.office{margin:24px 0 0;padding-top:16px;border-top:1px solid #dce5ec;color:#526b7e;font-size:13px}@media print{body{background:#fff;padding:0}.receipt{box-shadow:none;border-radius:0}}@media(max-width:560px){body{padding:12px}.receipt{padding:18px}.brand img{width:56px;height:56px}.brand h1{font-size:20px}.details td,.amounts td{padding:8px 5px}}
        </style></head><body><main class="receipt"><header class="brand">'.$logoHtml.'<div><h1>Vertex Exam · ग्राम शिक्षा मिशन</h1><small>'.$e($supplierName).'</small>'.$taxMetaHtml.'</div></header><h2>Payment Receipt / भुगतान रसीद</h2><table class="details"><tr><td>Receipt ID</td><td>'.$e($receiptNumber).'</td></tr><tr><td>Payment Date</td><td>'.$e($date).'</td></tr><tr><td>Name</td><td>'.$e($row->supporter_name).'</td></tr><tr><td>Contact Number</td><td>'.$e($phoneDisplay).'</td></tr><tr><td>Village / Block / District</td><td>'.$e($location).'</td></tr></table><h2>Amount</h2><table class="amounts"><tr><td>Annual Service Charge</td><td>₹'.$money($tax['service_paise']).'</td></tr><tr><td>CGST @ 9%</td><td>₹'.$money($tax['cgst_paise']).'</td></tr><tr><td>SGST @ 9%</td><td>₹'.$money($tax['sgst_paise']).'</td></tr><tr><td>Round Off</td><td>'.$roundOff.'</td></tr><tr class="total"><td>Total Amount</td><td>₹'.$money($tax['total_paise']).'</td></tr></table><p class="office">कार्यालय: '.$e($supplierName).', 242A, Darauli, Rewari, Haryana – 123411<br>Contact: +91 8278282745</p></main></body></html>';
        return response($html,200,['Content-Type'=>'text/html; charset=UTF-8','Content-Disposition'=>'attachment; filename="'.$receiptNumber.'.html"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function certificate(Request $request,string $id): \Illuminate\Http\Response {return $this->asset($request,$id,'certificate');}
    public function banner(Request $request,string $id): \Illuminate\Http\Response {return $this->asset($request,$id,'banner');}

    private function asset(Request $request,string $id,string $kind): \Illuminate\Http\Response
    {
        $account=$this->account($request);$draft=$this->ownedDraftForContribution((int)$account->id,$id);$request->headers->set('X-GSM-Access-Secret',Crypt::decryptString($draft->contribution_secret_ciphertext));return app(GsmPublicController::class)->{$kind}($request,$id);
    }

    private function account(Request $request): object {return $this->accountAndSession($request)[0];}
    private function accountAndSession(Request $request): array
    {
        $header=(string)$request->bearerToken();if(!preg_match('/^[a-f0-9]{64}$/',$header))abort(401,'GSM supporter login required.');
        $session=DB::table('gsm_supporter_sessions')->where('token_digest',hash('sha256',$header))->where('expires_at','>',now())->first();if(!$session)abort(401,'GSM supporter session expired.');
        $account=DB::table('gsm_supporter_accounts')->where('id',$session->supporter_account_id)->where('status','active')->first();if(!$account)abort(401);
        DB::table('gsm_supporter_sessions')->where('id',$session->id)->update(['last_seen_at'=>now(),'updated_at'=>now()]);return [$account,$session];
    }
    private function activeDraft(int $accountId,bool $lock=false): ?object {$q=DB::table('gsm_registration_drafts')->where('supporter_account_id',$accountId)->whereIn('status',['location_pending','details_pending','details_completed','payment_pending','provider_error'])->orderByDesc('created_at');if($lock)$q->lockForUpdate();return $q->first();}
    private function nextStep(?object $draft,?int $accountId=null): string {if(!$draft)return $accountId&&DB::table('gsm_contributions')->where('supporter_account_id',$accountId)->exists()?'dashboard':'location';return match($draft->status){'location_pending'=>'location','details_pending'=>'details','details_completed'=>'payment','payment_pending','provider_error'=>'payment',default=>'dashboard'};}
    private function draftPayload(?object $draft): ?array {if(!$draft)return null;return ['id'=>$draft->id,'district_id'=>$draft->district_id,'block_id'=>$draft->block_id,'village_group_id'=>$draft->village_group_id,'custom_village_name'=>$draft->custom_village_name,'supporter_name'=>$draft->supporter_name,'supporter_role'=>$draft->supporter_role,'email'=>$draft->email,'has_photo'=>!empty($draft->supporter_photo_path),'amount_paise'=>$draft->amount_paise,'status'=>$draft->status,'current_step'=>$draft->current_step,'contribution_id'=>$draft->contribution_id,'last_activity_at'=>$draft->last_activity_at];}
    private function phoneForDisplay(string $phone): string {return substr($phone,-10);}
    private function ownedDraftForContribution(int $accountId,string $id): object {$draft=DB::table('gsm_registration_drafts')->where('supporter_account_id',$accountId)->where('contribution_id',$id)->first();if(!$draft||!$draft->contribution_secret_ciphertext)abort(404);return $draft;}
    private function validateLocation(array $data): void
    {
        $base=DB::table('gsm_blocks as b')->join('gsm_districts as d','d.id','=','b.district_id')->where('b.id',$data['block_id'])->where('b.district_id',$data['district_id'])->where('b.active',true)->where('d.active',true)->exists();if(!$base)throw ValidationException::withMessages(['block_id'=>'चुना गया ब्लॉक इस जिले में उपलब्ध नहीं है।']);
        if(!empty($data['village_group_id'])){$valid=DB::table('gsm_village_groups as g')->where('g.id',$data['village_group_id'])->where('g.block_id',$data['block_id'])->where('g.active',true)->whereExists(function($q){$q->selectRaw('1')->from('gsm_villages as v')->whereColumn('v.village_group_id','g.id')->where('v.active',true);})->exists();if(!$valid)throw ValidationException::withMessages(['village_group_id'=>'सूची से सही गाँव चुनें।']);}
    }
    private function otpReady(): bool
    {
        $read=fn(string $adminKey,string $configKey)=>(string)($this->settings->readForServer('auth',$adminKey)?:config('services.msg91.'.$configKey,''));
        return filter_var($read('msg91_enabled','enabled'),FILTER_VALIDATE_BOOLEAN)
            && $read('msg91_auth_key','auth_key')!==''
            && $read('msg91_sender_number','integrated_number')!==''
            && $read('msg91_template_namespace','template_namespace')!==''
            && $read('gsm_template','gsm_template')!=='';
    }
    private function demoOtpFor(string $phone): ?string
    {
        if(!app()->environment('local')||!config('vertexexam.gsm_demo_otp.enabled',false))return null;
        $configuredPhone=preg_replace('/\D+/','',(string)config('vertexexam.gsm_demo_otp.phone',''));
        if(strlen($configuredPhone)>10)$configuredPhone=substr($configuredPhone,-10);
        $code=(string)config('vertexexam.gsm_demo_otp.code','');
        return $configuredPhone!==''&&substr($phone,-10)===$configuredPhone&&preg_match('/^\d{6}$/',$code)?$code:null;
    }
}
