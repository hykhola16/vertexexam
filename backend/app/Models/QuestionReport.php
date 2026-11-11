<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class QuestionReport extends Model {
    protected $table='question_reports';
    protected $guarded=[];
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}
    public function assignment(){return $this->belongsTo(QuestionExamAssignment::class,'assignment_id');}
}
