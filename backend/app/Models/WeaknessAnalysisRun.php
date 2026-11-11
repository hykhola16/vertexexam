<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class WeaknessAnalysisRun extends Model {
    protected $guarded=[];
    protected function casts():array{return ['sample_truncated'=>'boolean','completed_at'=>'immutable_datetime'];}
    protected static function booted():void {
        static::updating(function(self $r):void {
            if($r->getOriginal('status')==='completed')throw new \DomainException('IMMUTABLE_COMPLETED_WEAKNESS_RUN');
        });
        static::deleting(fn()=>throw new \DomainException('WEAKNESS_RUN_HISTORY_IMMUTABLE'));
    }
}
