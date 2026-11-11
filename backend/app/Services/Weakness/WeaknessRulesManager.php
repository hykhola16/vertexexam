<?php
namespace App\Services\Weakness;
use App\Domain\Weakness\WeaknessEstimator;
use App\Models\WeaknessEngineVersion;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;

final class WeaknessRulesManager {
    public static function fingerprint(array $rules):string {
        WeaknessEstimator::validateRules($rules);ksort($rules);
        return hash('sha256',json_encode($rules,JSON_THROW_ON_ERROR));
    }
    public function active():WeaknessEngineVersion {
        $v=WeaknessEngineVersion::where('status','published')->orderByDesc('version')->first();
        if(!$v)throw new DomainException('WEAKNESS_RULES_NOT_SEEDED');
        if(!hash_equals((string)$v->rules_sha256,self::fingerprint($v->rules_json)))
            throw new DomainException('WEAKNESS_RULE_HASH_MISMATCH');
        return $v;
    }
    public function draft(int $actor,array $rules):WeaknessEngineVersion {
        $hash=self::fingerprint($rules);
        return DB::transaction(function()use($actor,$rules,$hash){
            $last=WeaknessEngineVersion::orderByDesc('version')->lockForUpdate()->first();
            if($last?->status==='draft')throw new DomainException('WEAKNESS_DRAFT_ALREADY_EXISTS');
            $v=WeaknessEngineVersion::create(['version'=>($last?->version??0)+1,'status'=>'draft','revision'=>1,
                'rules_json'=>$rules,'rules_sha256'=>$hash]);
            app(AuditWriter::class)->record($actor,'weakness.rules.draft','weakness_rules',(string)$v->id,
                ['version'=>$v->version,'rules_sha256'=>$hash]);
            return $v;
        },3);
    }
    public function updateDraft(int $actor,int $version,int $expectedRevision,array $rules):WeaknessEngineVersion {
        $hash=self::fingerprint($rules);
        return DB::transaction(function()use($actor,$version,$expectedRevision,$rules,$hash){
            $v=WeaknessEngineVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($v->status!=='draft')throw new DomainException('ONLY_DRAFT_WEAKNESS_RULES_EDITABLE');
            if((int)$v->revision!==$expectedRevision)throw new DomainException('WEAKNESS_DRAFT_REVISION_CONFLICT');
            $before=$v->rules_sha256;$v->rules_json=$rules;$v->rules_sha256=$hash;
            $v->revision=$expectedRevision+1;$v->save();
            app(AuditWriter::class)->record($actor,'weakness.rules.update','weakness_rules',(string)$v->id,
                ['version'=>$v->version,'revision'=>$v->revision,'before_sha256'=>$before,'rules_sha256'=>$hash]);
            return $v->refresh();
        },3);
    }
    public function discardDraft(int $actor,int $version,int $expectedRevision):void {
        DB::transaction(function()use($actor,$version,$expectedRevision){
            $v=WeaknessEngineVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($v->status!=='draft')throw new DomainException('ONLY_DRAFT_WEAKNESS_RULES_DISCARDABLE');
            if((int)$v->revision!==$expectedRevision)throw new DomainException('WEAKNESS_DRAFT_REVISION_CONFLICT');
            app(AuditWriter::class)->record($actor,'weakness.rules.discard','weakness_rules',(string)$v->id,
                ['version'=>$v->version,'revision'=>$v->revision,'rules_sha256'=>$v->rules_sha256]);
            $v->delete();
        },3);
    }
    public function publish(int $actor,int $version,?int $expectedRevision=null):WeaknessEngineVersion {
        return DB::transaction(function()use($actor,$version,$expectedRevision){
            $v=WeaknessEngineVersion::where('version',$version)->lockForUpdate()->firstOrFail();
            if($v->status!=='draft')throw new DomainException('ONLY_DRAFT_WEAKNESS_RULES_PUBLISHABLE');
            if($expectedRevision!==null&&(int)$v->revision!==$expectedRevision)
                throw new DomainException('WEAKNESS_DRAFT_REVISION_CONFLICT');
            if(!hash_equals($v->rules_sha256,self::fingerprint($v->rules_json)))
                throw new DomainException('WEAKNESS_RULE_HASH_MISMATCH');
            WeaknessEngineVersion::where('status','published')->lockForUpdate()->get()->each(function($old){
                $old->status='superseded';$old->save();
            });
            $v->status='published';$v->revision=((int)$v->revision)+1;
            $v->published_by=$actor;$v->published_at=now('UTC');$v->save();
            app(AuditWriter::class)->record($actor,'weakness.rules.publish','weakness_rules',(string)$v->id,
                ['version'=>$v->version]);
            return $v;
        },3);
    }
}
