<?php
namespace App\Services\Recovery;
use App\Domain\Recovery\RecoveryRules;
use App\Models\RecoveryRuleVersion;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;
final class RecoveryRuleManager {
    public function active():RecoveryRuleVersion {
        $r=RecoveryRuleVersion::where('status','published')->orderByDesc('version')->first();
        if(!$r)throw new DomainException('RECOVERY_RULES_NOT_SEEDED');
        if(!hash_equals($r->rules_sha256,RecoveryRules::sha($r->rules_json)))
            throw new DomainException('RECOVERY_RULES_TAMPERED');
        return $r;
    }
    public function versions(){return RecoveryRuleVersion::orderByDesc('version')->paginate(20);}
    public function draft(int $actor,array $values):RecoveryRuleVersion {
        $sha=RecoveryRules::sha($values);
        return DB::transaction(function()use($actor,$values,$sha){
            $last=RecoveryRuleVersion::orderByDesc('version')->lockForUpdate()->first();
            if($last?->status==='draft')throw new DomainException('RECOVERY_RULE_DRAFT_EXISTS');
            $r=RecoveryRuleVersion::create(['version'=>($last?->version??0)+1,'status'=>'draft','revision'=>1,
                'rules_json'=>$values,'rules_sha256'=>$sha]);
            app(AuditWriter::class)->record($actor,'recovery.rules.draft','recovery_rule',(string)$r->id,[]);
            return $r;
        },3);
    }
    public function updateDraft(int $actor,int $version,int $expectedRevision,array $values):RecoveryRuleVersion {
        $sha=RecoveryRules::sha($values);
        return DB::transaction(function()use($actor,$version,$expectedRevision,$values,$sha){
            $r=RecoveryRuleVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($r->status!=='draft')throw new DomainException('ONLY_DRAFT_RECOVERY_RULES_EDITABLE');
            if((int)$r->revision!==$expectedRevision)throw new DomainException('RECOVERY_DRAFT_REVISION_CONFLICT');
            $before=$r->rules_sha256;$r->rules_json=$values;$r->rules_sha256=$sha;
            $r->revision=$expectedRevision+1;$r->save();
            app(AuditWriter::class)->record($actor,'recovery.rules.update','recovery_rule',(string)$r->id,
                ['version'=>$r->version,'revision'=>$r->revision,'before_sha256'=>$before,'sha256'=>$sha]);
            return $r->refresh();
        },3);
    }
    public function discardDraft(int $actor,int $version,int $expectedRevision):void {
        DB::transaction(function()use($actor,$version,$expectedRevision){
            $r=RecoveryRuleVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($r->status!=='draft')throw new DomainException('ONLY_DRAFT_RECOVERY_RULES_DISCARDABLE');
            if((int)$r->revision!==$expectedRevision)throw new DomainException('RECOVERY_DRAFT_REVISION_CONFLICT');
            app(AuditWriter::class)->record($actor,'recovery.rules.discard','recovery_rule',(string)$r->id,
                ['version'=>$r->version,'revision'=>$r->revision,'sha256'=>$r->rules_sha256]);
            $r->delete();
        },3);
    }
    public function publish(int $actor,int $version,?int $expectedRevision=null):RecoveryRuleVersion {
        return DB::transaction(function()use($actor,$version,$expectedRevision){
            $r=RecoveryRuleVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($r->status!=='draft')throw new DomainException('RECOVERY_NOT_DRAFT');
            if($expectedRevision!==null&&(int)$r->revision!==$expectedRevision)
                throw new DomainException('RECOVERY_DRAFT_REVISION_CONFLICT');
            if(!hash_equals($r->rules_sha256,RecoveryRules::sha($r->rules_json)))
                throw new DomainException('RECOVERY_RULES_TAMPERED');
            RecoveryRuleVersion::where('status','published')->lockForUpdate()->get()->each(function($old){
                $old->status='superseded';$old->save();
            });
            $r->status='published';$r->revision=((int)$r->revision)+1;
            $r->published_at=now('UTC');$r->published_by=$actor;$r->save();
            app(AuditWriter::class)->record($actor,'recovery.rules.publish','recovery_rule',(string)$r->id,[]);
            return $r;
        },3);
    }
}
