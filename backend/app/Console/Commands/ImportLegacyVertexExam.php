<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
/** No live DB is bundled with legacy source ZIP. Imports an externally exported, reviewed JSONL snapshot. */
final class ImportLegacyVertexExam extends Command {
    protected $signature='billing:legacy-import {file : JSONL snapshot path} {--commit : Save archive + safe verified identity mapping}';
    protected $description='Dry-run/commit audited legacy snapshot, encrypted archive and ID mapping (never blindly grant premium)';
    private const ENTITIES=['users','purchase_transactions','subscriptions','payment_orders','questions',
        'question_options','mock_tests','mock_attempts','mock_attempt_answers','practice_sessions',
        'practice_session_questions','exams','subjects','topics','payment_transactions','taxonomy_mock_attempts',
        'taxonomy_mock_questions','taxonomy_questions','taxonomy_practice_session_questions','pricing_plans',
        'mock_test_questions','mock_attempt_results','results','question_attempts','exam_categories',
        'taxonomy_exams','taxonomy_subjects','taxonomy_master_topics','taxonomy_category_topics'];
    public function handle():int {
        $path=realpath((string)$this->argument('file'));
        if(!$path||!is_file($path)||filesize($path)>1024*1024*1024){$this->error('Snapshot path/size invalid');return 1;}
        $commit=(bool)$this->option('commit');$sha=hash_file('sha256',$path);$counts=[];$issues=[];$lines=0;
        $stream=fopen($path,'rb');if(!$stream)return 1;
        $batch=DB::table('billing_migration_batches')->where('batch_sha256',$sha)->first();
        if($commit&&$batch&&$batch->status==='committed'){$this->warn('Snapshot already committed; idempotently skipped.');return 0;}
        if($commit)DB::table('billing_migration_batches')->updateOrInsert(['batch_sha256'=>$sha],
            ['source'=>'vertexexam-legacy','status'=>'processing','counts'=>json_encode([]),'updated_at'=>now(),'created_at'=>now()]);
        try{while(($line=fgets($stream))!==false){$lines++;if(strlen($line)>1_000_000)throw new \DomainException('Oversized record at line '.$lines);
            $row=json_decode($line,true,512,JSON_THROW_ON_ERROR);
            $entity=$row['entity']??null;$id=(string)($row['id']??'');$data=$row['data']??null;
            if(!in_array($entity,self::ENTITIES,true)||!preg_match('/^[0-9A-Za-z_-]{1,128}$/',$id)||!is_array($data)){
                $issues[]=[$lines,'Unsupported/malformed record'];continue;}
            $counts[$entity]=($counts[$entity]??0)+1;
            if(!$commit)continue;
            $this->commitRow($entity,$id,$data);
        }}catch(\Throwable $e){$this->error('Import interrupted: '.$e->getMessage());return 1;}
        finally{fclose($stream);}
        if($commit){
            $pending=(int)DB::table('billing_legacy_mappings')->where('source','vertexexam-legacy')
                ->where('status','review')->count();
            DB::table('billing_migration_batches')->where('batch_sha256',$sha)->update([
                'status'=>$issues?'review_required':($pending?'archived_for_review':'committed'),
                'counts'=>json_encode($counts+['unmapped_records'=>$pending]),'updated_at'=>now()]);
        }
        $this->line(json_encode(['dry_run'=>!$commit,'rows'=>$lines,'entity_counts'=>$counts,'issues'=>array_slice($issues,0,100),
            'file_sha256'=>$sha],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
        return $issues?2:0;
    }
    private function commitRow(string $entity,string $id,array $data):void {
        $source='vertexexam-legacy';$hash=hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
        // Sensitive passwords must not move from old JSON dumps into the new archive.
        unset($data['password'],$data['remember_token'],$data['password_hash']);
        DB::transaction(function()use($entity,$id,$source,$hash,$data){
            $existing=DB::table('billing_legacy_mappings')->where('source',$source)->where('entity',$entity)->where('legacy_id',$id)->lockForUpdate()->first();
            if($existing){if($existing->source_row_sha256!==$hash)throw new \DomainException('Changed legacy record requires new reviewed snapshot: '.$entity.':'.$id);return;}
            $targetId=null;$status='review';$reason='Archived; needs semantic mapping and validation';
            if($entity==='users' && ($data['phone_verified_at']??null)){
                // Accept strictly verified India phone format; never merge by unverified email.
                $raw=preg_replace('/\D+/','',(string)($data['phone']??''));
                $phone= $raw && preg_match('/^(?:91)?[6-9][0-9]{9}$/',$raw)?'+91'.substr($raw,-10):null;
                if($phone){$old=DB::table('users')->where('phone_e164',$phone)->first();
                    if($old){$targetId=(int)$old->id;$status='mapped';$reason='Matched verified phone (review account ownership before access)';}
                    else{$targetId=(int)DB::table('users')->insertGetId(['name'=>substr((string)($data['name']??'Student'),0,160),
                        'phone_e164'=>$phone,'phone_verified_at'=>$data['phone_verified_at'],
                        'password'=>null,'email'=>null,'status'=>'active',
                        'locale'=>in_array(($data['preferred_language']??''),['hindi','hi'],true)?'hi':'en',
                        'created_at'=>now(),'updated_at'=>now()]);$status='mapped';
                        $reason='New account with password reset/OTP login required';}
                }}
            if($entity==='purchase_transactions' && ($data['package_name']??'')===config('billing.play.package') &&
                ($data['source']??'google_play')==='google_play' &&
                isset($data['purchase_token'],$data['user_id'])){
                $related=DB::table('billing_legacy_mappings')->where('source',$source)->where('entity','users')
                    ->where('legacy_id',(string)$data['user_id'])->where('status','mapped')->first();
                if($related && $related->target_id && strlen((string)$data['purchase_token'])>=16){
                    $targetId=(int)$related->target_id;$status='mapped';
                    $reason='Provider verification required before granting premium';
                    DB::table('billing_legacy_tokens')->insertOrIgnore(['purchase_token_hash'=>hash('sha256',$data['purchase_token']),
                        'user_id'=>$targetId,'legacy_purchase_id'=>$id,'status'=>'awaiting_provider',
                        'created_at'=>now(),'updated_at'=>now()]);
                }
            }
            $mappingId=DB::table('billing_legacy_mappings')->insertGetId(['source'=>$source,'entity'=>$entity,'legacy_id'=>$id,
                'target_type'=>$targetId?'user':null,'target_id'=>$targetId,'status'=>$status,
                'source_row_sha256'=>$hash,'reason'=>$reason,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('billing_legacy_records')->insert(['mapping_id'=>$mappingId,
                'payload_ciphertext'=>Crypt::encryptString(json_encode($data,JSON_THROW_ON_ERROR)),
                'created_at'=>now(),'updated_at'=>now()]);
        },3);
    }
}
