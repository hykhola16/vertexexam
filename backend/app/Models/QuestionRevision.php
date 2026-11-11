<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class QuestionRevision extends Model {
    protected $table='question_revisions';
    protected $guarded=[];
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_QUESTION_HISTORY'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_QUESTION_HISTORY'));
    }
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}
    public function options(){return $this->hasMany(QuestionRevisionOption::class,'revision_id')->orderBy('label');}
    public function media(){return $this->hasMany(QuestionRevisionMedia::class,'revision_id')->orderBy('context')->orderBy('id');}
}
