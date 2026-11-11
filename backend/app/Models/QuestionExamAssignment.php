<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class QuestionExamAssignment extends Model {
    protected $table='question_exam_assignments';
    protected $guarded=[];
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}
    public function revision(){return $this->belongsTo(QuestionRevision::class,'revision_id');} public function question(){return $this->belongsTo(Question::class);} public function exam(){return $this->belongsTo(Exam::class);}
}
