<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class Question extends Model {
    protected $table='questions';
    protected $guarded=[];
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}
    public function revisions(){return $this->hasMany(QuestionRevision::class);} public function assignments(){return $this->hasMany(QuestionExamAssignment::class);}
}
