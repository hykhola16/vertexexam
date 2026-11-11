<?php
namespace App\Models;
use DomainException;
use Illuminate\Database\Eloquent\Model;
final class MockTestQuestion extends Model {
    protected $guarded=[];
    protected function casts():array{return ['question_snapshot'=>'array','position'=>'integer',
        'assignment_id'=>'integer','revision_id'=>'integer','exam_subject_id'=>'integer',
        'exam_micro_concept_id'=>'integer'];}
    protected static function booted():void {
        static::updating(fn()=>throw new DomainException('FROZEN_PAPER_IMMUTABLE'));
        static::deleting(fn()=>throw new DomainException('FROZEN_PAPER_IMMUTABLE'));
    }
    public function revision(){return $this->belongsTo(QuestionRevision::class,'revision_id');}
}
