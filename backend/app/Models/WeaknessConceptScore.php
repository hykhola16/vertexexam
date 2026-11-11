<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class WeaknessConceptScore extends Model {
    public $timestamps=false;protected $guarded=[];
    protected function casts():array{return ['prerequisite_candidates'=>'array'];}
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_WEAKNESS_SCORE'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_WEAKNESS_SCORE'));
    }
}
