<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use App\Services\Billing\GoogleSubscriptions;
class VerifyLegacyPurchases extends Command {
    protected $signature='billing:legacy-verify {--limit=100}';
    protected $description='Provider-verify mapped legacy Google purchases; no grants from unsigned historical snapshots';
    public function handle(GoogleSubscriptions $google):int {
        $rows=DB::table('billing_legacy_tokens')->where('status','awaiting_provider')
            ->orderBy('id')->limit(max(1,min(250,(int)$this->option('limit'))))->get();
        $passed=0;$failed=0;
        foreach($rows as $row){
            $mapping=DB::table('billing_legacy_mappings')->where('entity','purchase_transactions')
                ->where('legacy_id',$row->legacy_purchase_id)->where('target_id',$row->user_id)->first();
            if(!$mapping){$failed++;continue;}
            $archive=DB::table('billing_legacy_records')->where('mapping_id',$mapping->id)->first();
            if(!$archive){$failed++;continue;}
            $payload=json_decode(Crypt::decryptString($archive->payload_ciphertext),true);
            $token=(string)($payload['purchase_token']??'');
            if(!hash_equals($row->purchase_token_hash,hash('sha256',$token))){$failed++;continue;}
            try{$google->verifyForStudent((int)$row->user_id,$token);
                $passed++;}catch(\Throwable $e){$failed++;$this->warn('Legacy purchase pending review #'.$row->id.' '.get_class($e));}
        }
        $this->info('Google-verified='.$passed.' pending/manual review='.$failed);
        return $failed?1:0;
    }
}
