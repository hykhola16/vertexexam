<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RecoveryRuleVersion extends Model {
     protected $table='recovery_rule_versions'; protected $guarded=[];

    protected static function booted():void {
        static::updating(function(self $m):void {
            if(in_array($m->getOriginal('status'),['published','superseded'],true) &&
                $m->isDirty(['version','revision','rules_json','rules_sha256','published_by','published_at']))
                throw new \DomainException('PUBLISHED_RECOVERY_RULES_IMMUTABLE');
            if($m->isDirty('status')&&!in_array([$m->getOriginal('status'),$m->status],
                [['draft','published'],['published','superseded']],true))
                throw new \DomainException('INVALID_RECOVERY_RULE_TRANSITION');
        });
        static::deleting(function(self $m):void {
            if(in_array($m->status,['published','superseded'],true))
                throw new \DomainException('PUBLISHED_RECOVERY_RULES_IMMUTABLE');
        });
    }
    protected function casts():array {return ['rules_json'=>'array','published_at'=>'immutable_datetime'];}
}
