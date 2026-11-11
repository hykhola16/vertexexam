<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use DomainException;
final class TestSubmissionReceipt extends Model {
    public $timestamps=false;protected $guarded=[];
    protected function casts():array{return ['created_at'=>'immutable_datetime','responses_snapshot'=>'array',
        'snapshot_schema_version'=>'integer','not_visited_count'=>'integer'];}
    protected static function booted():void {
        static::updating(fn()=>throw new DomainException('SUBMISSION_RECEIPT_IMMUTABLE'));
        static::deleting(fn()=>throw new DomainException('SUBMISSION_RECEIPT_IMMUTABLE'));
    }
}
