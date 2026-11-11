<?php
namespace App\Console\Commands;

use App\Domain\QuestionBank\QuestionFingerprint;
use App\Models\QuestionRevision;
use App\Services\Questions\CentralQuestionRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Offline, review-first legacy identity backfill. No canonical merge, delete or answer rewrite.
 * Snapshot/backup MySQL before --commit; stop writers until this completes.
 */
final class BackfillCentralQuestionIdentities extends Command {
    protected $signature='questions:identity-backfill
        {--commit : After dry-run, write safe identities and canonical ledger rows}
        {--report= : Local JSON file for all conflicts and counts}';
    protected $description='Audit and backfill missing question identity hashes; never merge contradictory canonical questions';

    public function handle():int {
        $output=$this->option('report');
        if($output && file_exists((string)$output)){
            $this->error('Report already exists; choose a new path before running any backfill');
            return self::FAILURE;
        }
        $groups=[];$invalid=[];$scanned=0;
        QuestionRevision::with('options')->orderBy('id')->chunkById(300,function($rows)use(&$groups,&$invalid,&$scanned){
            foreach($rows as $r){
                $scanned++;
                try{
                    $content=CentralQuestionRegistry::revisionContent($r);
                    $identity=QuestionFingerprint::identity($content);
                    $groups[$identity][]=['revision_id'=>(int)$r->id,'question_id'=>(int)$r->question_id,
                        'answer'=>$r->correct_label,'explanation_hash'=>hash('sha256',json_encode([
                            (string)($r->explanation_en??''),(string)($r->explanation_hi??'')],JSON_THROW_ON_ERROR)),
                        'existing_hash'=>$r->identity_sha256];
                }catch(\Throwable $e){$invalid[]=['revision_id'=>$r->id,'reason'=>'FINGERPRINT_RECONSTRUCTION_FAILED'];}
            }
        });
        $commit=(bool)$this->option('commit');$conflicts=[];$mismatches=[];$warnings=[];$written=0;$reserved=0;
        foreach($groups as $identity=>$records){
            $questionIds=array_values(array_unique(array_column($records,'question_id')));
            $answers=array_unique(array_column($records,'answer'));
            $explanations=array_unique(array_column($records,'explanation_hash'));
            if(count($questionIds)>1){
                $conflicts[]=['identity'=>$identity,'question_ids'=>$questionIds,'reason'=>'MULTIPLE_CANONICAL_QUESTIONS'];continue;
            }
            if(count($answers)>1 || count($explanations)>1)
                $warnings[]=['identity'=>$identity,'question_id'=>$questionIds[0],
                    'reason'=>'HISTORICAL_ANSWER_OR_EXPLANATION_VARIANTS_REQUIRE_IMPORT_REVIEW'];
            $different=array_values(array_filter($records,fn($r)=>$r['existing_hash']!==null && $r['existing_hash']!==$identity));
            if($different){$mismatches[]=['identity'=>$identity,'revision_ids'=>array_column($different,'revision_id'),
                'reason'=>'STORED_HASH_MISMATCH'];continue;}
            if(!$commit)continue;
            try{
                $changes=DB::transaction(function()use($identity,$records,$questionIds){
                    DB::table('central_question_identities')->insertOrIgnore([
                        'identity_sha256'=>$identity,'question_id'=>null,'created_at'=>now(),'updated_at'=>now()]);
                    $ledger=DB::table('central_question_identities')->where('identity_sha256',$identity)
                        ->lockForUpdate()->first();
                    if($ledger->question_id && (int)$ledger->question_id!==(int)$questionIds[0])
                        throw new \DomainException('LEDGER_CANONICAL_ID_CONFLICT');
                    $changed=0;
                    foreach($records as $r){
                        $changed+=QuestionRevision::whereKey($r['revision_id'])->whereNull('identity_sha256')
                            ->update(['identity_sha256'=>$identity]);
                    }
                    DB::table('central_question_identities')->where('identity_sha256',$identity)
                        ->whereNull('question_id')->update(['question_id'=>$questionIds[0],'updated_at'=>now()]);
                    return $changed;
                },3);
                $written+=$changes;$reserved++;
            }catch(\Throwable $e){$conflicts[]=['identity'=>$identity,'question_ids'=>$questionIds,'reason'=>'LEDGER_OR_DB_CONFLICT'];}
        }
        $summary=['commit'=>$commit,'revisions_scanned'=>$scanned,'identities'=>count($groups),
            'revisions_backfilled'=>$written,'ledger_identities_examined'=>$reserved,
            'duplicate_canonical_conflicts'=>$conflicts,'invalid_records'=>$invalid,
            'stored_hash_mismatches'=>$mismatches,'historical_variants'=>$warnings,
            'next'=>'Resolve duplicate canonical IDs manually; do not delete approved history or silently merge answers.'];
        if($output){
            $path=(string)$output;
            if(file_put_contents($path,json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false){
                $this->error('Could not write report');return self::FAILURE;
            }
        }
        $this->line(json_encode(array_diff_key($summary,array_flip(['duplicate_canonical_conflicts','invalid_records','stored_hash_mismatches','historical_variants']))
            +['duplicate_conflict_count'=>count($conflicts),'invalid_count'=>count($invalid),
                'stored_hash_mismatch_count'=>count($mismatches),'historical_variant_count'=>count($warnings)],
            JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
        if($conflicts||$mismatches||$invalid){$this->error('Identity exceptions require manual review.');return self::FAILURE;}
        return self::SUCCESS;
    }
}
