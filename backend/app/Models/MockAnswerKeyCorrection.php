<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use DomainException;

/** Correction content is immutable; only processing metadata can change. */
final class MockAnswerKeyCorrection extends Model {
    protected $table='mock_answer_key_corrections';
    public $timestamps=false;
    protected $guarded=[];
    protected function casts():array{return ['answer_key_overrides'=>'array','created_at'=>'immutable_datetime',
        'completed_at'=>'immutable_datetime','revision'=>'integer'];}
    protected static function booted():void {
        static::updating(function(self $row):void {
            if($row->getOriginal('status')==='completed'||
                ($row->isDirty('status') && ($row->getOriginal('status')!=='processing'||$row->status!=='completed')))
                throw new DomainException('IMMUTABLE_COMPLETED_CORRECTION');
            if($row->isDirty(array_diff(array_keys($row->getAttributes()),['status','last_error','completed_at'])))
                throw new DomainException('IMMUTABLE_PAPER_CORRECTION');
        });
        static::deleting(fn()=>throw new DomainException('IMMUTABLE_PAPER_CORRECTION'));
    }
}
