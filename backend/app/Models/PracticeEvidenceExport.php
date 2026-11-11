<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class PracticeEvidenceExport extends Model {
    public $timestamps=false;
    protected $table='practice_evidence_exports';protected $guarded=[];
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_PRACTICE_EVIDENCE'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_PRACTICE_EVIDENCE'));
    }
    protected function casts():array{return ['created_at'=>'immutable_datetime','rules_json'=>'array','allocation_json'=>'array',
        'option_map'=>'array','receipt'=>'array','marked_for_review'=>'boolean',
        'started_at'=>'immutable_datetime','deadline_at'=>'immutable_datetime',
        'submitted_at'=>'immutable_datetime','visited_at'=>'immutable_datetime'];}
}
