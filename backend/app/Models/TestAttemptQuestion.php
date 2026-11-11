<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use DomainException;
final class TestAttemptQuestion extends Model {
    protected $guarded=[];
    protected function casts():array{return ['option_map'=>'array','position'=>'integer'];}
    protected static function booted():void {
        static::updating(fn()=>throw new DomainException('ATTEMPT_QUESTION_MAPPING_IMMUTABLE'));
        static::deleting(fn()=>throw new DomainException('ATTEMPT_QUESTION_MAPPING_IMMUTABLE'));
    }
    public function paperQuestion(){return $this->belongsTo(MockTestQuestion::class,'mock_test_question_id');}
}
