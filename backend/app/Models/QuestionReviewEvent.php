<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class QuestionReviewEvent extends Model {
    protected $table='question_review_events';
    protected $guarded=[];
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_QUESTION_HISTORY'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_QUESTION_HISTORY'));
    }
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}

}
