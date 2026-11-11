<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class WeaknessEvidenceItem extends Model {
    public $timestamps=false;protected $guarded=[];
    protected function casts():array{return ['independent_answer'=>'boolean','observed_at'=>'immutable_datetime'];}
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_WEAKNESS_EVIDENCE'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_WEAKNESS_EVIDENCE'));
    }
}
