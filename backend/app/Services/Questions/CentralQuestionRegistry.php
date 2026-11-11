<?php
namespace App\Services\Questions;

use App\Domain\QuestionBank\{QuestionFingerprint,QuestionPayload};
use App\Models\QuestionRevision;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Single canonical-identity arbitration point for manual create/revision and all import routes.
 * Must be called INSIDE a DB transaction. The unique identity row is the cross-exam lock.
 * Do not use on legacy data until `questions:identity-backfill --commit` has been reviewed.
 */
final class CentralQuestionRegistry {
    public function claim(array $content,?int $editingQuestionId=null):?QuestionRevision {
        if(DB::transactionLevel()<1)throw new DomainException('CANONICAL_IDENTITY_TRANSACTION_REQUIRED');
        // An unindexed legacy revision could be an identical question; fail closed rather than clone it.
        if(QuestionRevision::whereNull('identity_sha256')->exists())
            throw new DomainException('IDENTITY_BACKFILL_REQUIRED');
        $identity=QuestionFingerprint::identity($content);
        DB::table('central_question_identities')->insertOrIgnore([
            'identity_sha256'=>$identity,'question_id'=>null,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $ledger=DB::table('central_question_identities')->where('identity_sha256',$identity)
            ->lockForUpdate()->first();
        if(!$ledger)throw new DomainException('CANONICAL_IDENTITY_LEDGER_UNAVAILABLE');
        $matches=QuestionRevision::where('identity_sha256',$identity)->orderBy('id')->get();
        $ids=$matches->pluck('question_id')->unique();
        if($ids->count()>1)throw new DomainException('EXISTING_CANONICAL_DUPLICATES_REVIEW_REQUIRED');
        if($ledger->question_id && $ids->isNotEmpty() && (int)$ids->first()!==(int)$ledger->question_id)
            throw new DomainException('CANONICAL_IDENTITY_LEDGER_CONFLICT');

        if($editingQuestionId!==null){
            if($ledger->question_id && (int)$ledger->question_id!==$editingQuestionId)
                throw new DomainException('IDENTITY_BELONGS_TO_ANOTHER_QUESTION');
            if($ids->isNotEmpty() && (int)$ids->first()!==$editingQuestionId)
                throw new DomainException('IDENTITY_BELONGS_TO_ANOTHER_QUESTION');
            $this->assignIfEmpty($identity,$editingQuestionId);
            // Revising an owned question is allowed; historical revisions remain immutable.
            return $matches->first();
        }
        if($ledger->question_id && $matches->isEmpty())
            throw new DomainException('CANONICAL_IDENTITY_LEDGER_MISSING_REVISION');
        foreach($matches as $revision){
            if((string)$revision->correct_label!==(string)$content['correct_label'])
                throw new DomainException('SAME_QUESTION_DIFFERENT_ANSWER_REVIEW');
            if((string)($revision->explanation_en??'')!==(string)($content['explanation_en']??'') ||
                (string)($revision->explanation_hi??'')!==(string)($content['explanation_hi']??''))
                throw new DomainException('SAME_QUESTION_EXPLANATION_CONFLICT_REVIEW');
            if((int)$revision->choice_count!==(int)$content['choice_count'])
                throw new DomainException('QUESTION_PATTERN_INCOMPATIBLE');
        }
        if($matches->isNotEmpty())$this->assignIfEmpty($identity,(int)$matches->first()->question_id);
        return $matches->first();
    }

    /** Attach an entirely new question only after its immutable revision is created. */
    public function attachNew(array $content,int $questionId):void {
        if(DB::transactionLevel()<1)throw new DomainException('CANONICAL_IDENTITY_TRANSACTION_REQUIRED');
        $identity=QuestionFingerprint::identity($content);
        $this->assignIfEmpty($identity,$questionId);
        $ledger=DB::table('central_question_identities')->where('identity_sha256',$identity)->lockForUpdate()->first();
        if(!$ledger||(int)$ledger->question_id!==$questionId)
            throw new DomainException('CANONICAL_IDENTITY_LEDGER_CONFLICT');
    }
    private function assignIfEmpty(string $identity,int $id):void {
        DB::table('central_question_identities')->where('identity_sha256',$identity)
            ->whereNull('question_id')->update(['question_id'=>$id,'updated_at'=>now()]);
    }

    /** Fingerprint reconstruction used by safe legacy backfill and explicit sharing. */
    public static function revisionContent(QuestionRevision $revision):array {
        return [
            'stem_en'=>$revision->stem_en,'stem_hi'=>$revision->stem_hi,
            'explanation_en'=>$revision->explanation_en,'explanation_hi'=>$revision->explanation_hi,
            'correct_label'=>$revision->correct_label,'choice_count'=>(int)$revision->choice_count,
            'metadata'=>$revision->metadata??[],
            'options'=>$revision->options->map(fn($o)=>[
                'label'=>$o->label,'text_en'=>$o->text_en,'text_hi'=>$o->text_hi,
                'media_asset_id'=>$o->media_asset_id,
            ])->all(),
        ];
    }
}
