<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Operator-only recovery: old schema did not store phone_verified_at. Never auto-merge legacy accounts. */
final class LinkLegacyVertexExamUser extends Command {
    protected $signature='billing:legacy-link-user {legacy_id} {student_id} {--review= : Mandatory identity-review case/reference}';
    protected $description='Link archived old account to an independently phone-verified V2 account after manual review';
    public function handle():int {
        $old=(string)$this->argument('legacy_id');$new=(string)$this->argument('student_id');
        $review=trim((string)$this->option('review'));
        if(!preg_match('/^[0-9]{1,18}$/',$old)||!preg_match('/^[0-9]{1,18}$/',$new)||strlen($review)<12){
            $this->error('Valid legacy/new IDs and review ticket (>=12 chars) required.');return 2;}
        try{
            $out=DB::transaction(function()use($old,$new,$review){
                $row=DB::table('billing_legacy_mappings')->where('source','vertexexam-legacy')
                    ->where('entity','users')->where('legacy_id',$old)->lockForUpdate()->first();
                if(!$row)throw new \DomainException('Legacy user has not been archived');
                if($row->status==='mapped'&&$row->target_id && (int)$row->target_id!==(int)$new)
                    throw new \DomainException('Legacy identity already belongs to another account');
                $archive=DB::table('billing_legacy_records')->where('mapping_id',$row->id)->first();
                if(!$archive)throw new \DomainException('Legacy source evidence missing');
                $original=json_decode(Crypt::decryptString($archive->payload_ciphertext),true,512,JSON_THROW_ON_ERROR);
                $digits=preg_replace('/\D/','',(string)($original['phone']??''));
                if(!preg_match('/^(?:91)?[6-9][0-9]{9}$/',$digits))throw new \DomainException('Legacy phone not eligible for automated proof');
                $phone='+91'.substr($digits,-10);
                $student=DB::table('users')->where('id',(int)$new)->lockForUpdate()->first();
                if(!$student||!$student->phone_verified_at||$student->phone_e164!==$phone || $student->status!=='active')
                    throw new \DomainException('New student does not have matching independently verified mobile');
                DB::table('billing_legacy_mappings')->where('id',$row->id)->update([
                    'target_type'=>'user','target_id'=>(int)$new,'status'=>'mapped',
                    'reason'=>substr('Manually reviewed verified phone, ticket '.$review,0,240),'updated_at'=>now()]);
                // Archive already contains provider tokens; queue only mapped purchases for V2 provider verification.
                $purchases=DB::table('billing_legacy_mappings')->where('source','vertexexam-legacy')
                    ->where('entity','purchase_transactions')->where('status','review')->lockForUpdate()->get();
                $linked=0;
                foreach($purchases as $purchase){
                    $evidence=DB::table('billing_legacy_records')->where('mapping_id',$purchase->id)->first();
                    if(!$evidence)continue;
                    $payload=json_decode(Crypt::decryptString($evidence->payload_ciphertext),true,512,JSON_THROW_ON_ERROR);
                    if((string)($payload['user_id']??'')!==$old || ($payload['source']??'google_play')!=='google_play'
                        || ($payload['package_name']??'')!==config('billing.play.package'))continue;
                    $token=(string)($payload['purchase_token']??'');
                    if(strlen($token)<16 || strlen($token)>4096)continue;
                    $hash=hash('sha256',$token);
                    $other=DB::table('billing_legacy_tokens')->where('purchase_token_hash',$hash)->first();
                    if($other && (int)$other->user_id!==(int)$new)throw new \DomainException('LEGACY_TOKEN_OWNERSHIP_CONFLICT');
                    DB::table('billing_legacy_tokens')->insertOrIgnore([
                        'purchase_token_hash'=>$hash,'user_id'=>(int)$new,'legacy_purchase_id'=>$purchase->legacy_id,
                        'status'=>'awaiting_provider','created_at'=>now(),'updated_at'=>now()]);
                    DB::table('billing_legacy_mappings')->where('id',$purchase->id)->update([
                        'target_type'=>'user','target_id'=>(int)$new,'status'=>'mapped',
                        'reason'=>'Only provider verification can grant premium','updated_at'=>now()]);
                    $linked++;
                }
                return $linked;
            },3);
            $this->info('Identity mapping reviewed. '.$out.' purchase tokens queued for provider verification; no premium granted.');
            return 0;
        }catch(\Throwable $e){$this->error('Mapping refused: '.$e->getMessage());return 1;}
    }
}
