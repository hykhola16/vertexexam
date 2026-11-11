<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class WeaknessEngineVersion extends Model {
    protected $guarded=[];
    protected function casts():array{return ['rules_json'=>'array','published_at'=>'immutable_datetime'];}
    protected static function booted():void {
        static::updating(function(self $v):void {
            if($v->isDirty(['rules_json','rules_sha256','revision','version','published_by','published_at'])&&$v->getOriginal('status')!=='draft')
                throw new \DomainException('IMMUTABLE_PUBLISHED_WEAKNESS_RULES');
            if($v->isDirty('status')&&!in_array([$v->getOriginal('status'),$v->status],
                [['draft','published'],['published','superseded']],true))
                throw new \DomainException('INVALID_WEAKNESS_RULE_TRANSITION');
        });
        static::deleting(function(self $v):void {
            if($v->status!=='draft')throw new \DomainException('WEAKNESS_RULE_HISTORY_IMMUTABLE');
        });
    }
}
