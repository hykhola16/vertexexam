<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class PracticeRuleVersion extends Model {
    protected $table='practice_rule_versions';protected $guarded=[];
    protected static function booted():void {
        static::updating(function(self $v):void {
            if(in_array($v->getOriginal('status'),['published','superseded'],true) &&
                $v->isDirty(['version','revision','rules_json','rules_sha256','published_at','published_by']))
                throw new \DomainException('PUBLISHED_PRACTICE_RULES_IMMUTABLE');
            if($v->isDirty('status')&&!in_array([$v->getOriginal('status'),$v->status],
                [['draft','published'],['published','superseded']],true))
                throw new \DomainException('INVALID_PRACTICE_RULE_TRANSITION');
        });
        static::deleting(function(self $v):void {
            if($v->status!=='draft')throw new \DomainException('PRACTICE_RULE_HISTORY_IMMUTABLE');
        });
    }
    protected function casts():array{return ['rules_json'=>'array','allocation_json'=>'array',
        'option_map'=>'array','receipt'=>'array','marked_for_review'=>'boolean',
        'started_at'=>'immutable_datetime','deadline_at'=>'immutable_datetime',
        'submitted_at'=>'immutable_datetime','visited_at'=>'immutable_datetime'];}
}
