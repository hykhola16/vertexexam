<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class ExamQuestionPatternVersion extends Model {
    protected $table='exam_question_pattern_versions';
    protected $guarded=[];
    protected static function booted():void {
        static::updating(function(self $model):void {
            if(in_array($model->getOriginal('state'),['published','superseded'],true)){
                if($model->isDirty(['exam_id','version','fifth_option_mode','answer_choice_count',
                    'correct_marks','wrong_marks','explicit_skip_marks','blank_marks',
                    'source_reference','source_note','published_by','published_at']))
                    throw new \DomainException('PUBLISHED_QUESTION_PATTERN_IMMUTABLE');
                if($model->getOriginal('state')==='superseded' && $model->isDirty('state'))
                    throw new \DomainException('SUPERSEDED_QUESTION_PATTERN_IMMUTABLE');
            }
        });
        static::deleting(function(self $model):void {
            if(in_array($model->state,['published','superseded'],true))
                throw new \DomainException('PUBLISHED_QUESTION_PATTERN_IMMUTABLE');
        });
    }
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}

}
