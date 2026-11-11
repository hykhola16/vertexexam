<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestResultRevision extends Model {
    protected $table='test_result_revisions';
    public $timestamps=false;
    protected $guarded=[];
    protected function casts():array{return ['answer_key_overrides'=>'array','computed_at'=>'immutable_datetime'];}
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
    }
}
