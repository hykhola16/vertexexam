<?php
namespace App\Services\Practice;
use App\Domain\Practice\PracticePolicy;
use App\Models\PracticeRuleVersion;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;
final class PracticeRulesManager {
    public static function sha(array $rules):string {
        PracticePolicy::validateRules($rules);ksort($rules);
        return hash('sha256',json_encode($rules,JSON_THROW_ON_ERROR));
    }
    public function active():PracticeRuleVersion {
        $row=PracticeRuleVersion::where('status','published')->orderByDesc('version')->first();
        if(!$row)throw new DomainException('PRACTICE_RULES_NOT_SEEDED');
        if(!hash_equals((string)$row->rules_sha256,self::sha($row->rules_json)))
            throw new DomainException('PRACTICE_RULE_TAMPERED');
        return $row;
    }
    public function draft(int $actor,array $rules):PracticeRuleVersion {
        $sha=self::sha($rules);
        return DB::transaction(function()use($actor,$rules,$sha){
            // Lock existing published row, serialising competing admin writes.
            $last=PracticeRuleVersion::orderByDesc('version')->lockForUpdate()->first();
            if($last?->status==='draft')throw new DomainException('PRACTICE_DRAFT_ALREADY_EXISTS');
            $row=PracticeRuleVersion::create(['version'=>($last?->version??0)+1,'status'=>'draft','revision'=>1,
                'rules_json'=>$rules,'rules_sha256'=>$sha]);
            app(AuditWriter::class)->record($actor,'practice.rules.draft','practice_rule',(string)$row->id,['sha256'=>$sha]);
            return $row;
        },3);
    }
    public function updateDraft(int $actor,int $version,int $expectedRevision,array $rules):PracticeRuleVersion {
        $sha=self::sha($rules);
        return DB::transaction(function()use($actor,$version,$expectedRevision,$rules,$sha){
            $row=PracticeRuleVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($row->status!=='draft')throw new DomainException('ONLY_DRAFT_PRACTICE_RULES_EDITABLE');
            if((int)$row->revision!==$expectedRevision)throw new DomainException('PRACTICE_DRAFT_REVISION_CONFLICT');
            $before=$row->rules_sha256;$row->rules_json=$rules;$row->rules_sha256=$sha;
            $row->revision=$expectedRevision+1;$row->save();
            app(AuditWriter::class)->record($actor,'practice.rules.update','practice_rule',(string)$row->id,
                ['version'=>$row->version,'revision'=>$row->revision,'before_sha256'=>$before,'sha256'=>$sha]);
            return $row->refresh();
        },3);
    }
    public function discardDraft(int $actor,int $version,int $expectedRevision):void {
        DB::transaction(function()use($actor,$version,$expectedRevision){
            $row=PracticeRuleVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($row->status!=='draft')throw new DomainException('ONLY_DRAFT_PRACTICE_RULES_DISCARDABLE');
            if((int)$row->revision!==$expectedRevision)throw new DomainException('PRACTICE_DRAFT_REVISION_CONFLICT');
            app(AuditWriter::class)->record($actor,'practice.rules.discard','practice_rule',(string)$row->id,
                ['version'=>$row->version,'revision'=>$row->revision,'sha256'=>$row->rules_sha256]);
            $row->delete();
        },3);
    }
    public function publish(int $actor,int $version,?int $expectedRevision=null):PracticeRuleVersion {
        return DB::transaction(function()use($actor,$version,$expectedRevision){
            $row=PracticeRuleVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($row->status!=='draft')throw new DomainException('ONLY_DRAFT_PRACTICE_RULES_PUBLISHABLE');
            if($expectedRevision!==null&&(int)$row->revision!==$expectedRevision)
                throw new DomainException('PRACTICE_DRAFT_REVISION_CONFLICT');
            if(!hash_equals((string)$row->rules_sha256,self::sha($row->rules_json)))
                throw new DomainException('PRACTICE_RULE_TAMPERED');
            PracticeRuleVersion::where('status','published')->lockForUpdate()->get()->each(function($old){
                $old->status='superseded';$old->save();
            });
            $row->status='published';$row->revision=((int)$row->revision)+1;
            $row->published_by=$actor;$row->published_at=now('UTC');$row->save();
            app(AuditWriter::class)->record($actor,'practice.rules.publish','practice_rule',(string)$row->id,
                ['version'=>$row->version]);
            return $row;
        },3);
    }
}
