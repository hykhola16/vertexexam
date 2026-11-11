<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestResultAuditEvent extends Model {
    protected $table='test_result_audit_events';
    public $timestamps=false;
    protected $guarded=[];
    protected function casts():array{return ['details'=>'array','created_at'=>'immutable_datetime'];}
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
    }
}
