<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RecoverySessionQuestion extends Model {
     protected $table='recovery_session_questions'; protected $guarded=[];
    protected static function booted():void {static::updating(fn()=>throw new \DomainException('IMMUTABLE_RECOVERY_EVIDENCE'));static::deleting(fn()=>throw new \DomainException('IMMUTABLE_RECOVERY_EVIDENCE'));}
    protected function casts():array {return ['option_map'=>'array'];}
}
