<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
final class ExamSubject extends Model {
    protected $table='exam_subjects';protected $guarded=[];
    protected function casts():array{return ['is_active'=>'boolean','revision'=>'integer'];}
    public function masters():HasMany{return $this->hasMany(ExamMasterTopic::class,'exam_subject_id');}
    public function questionAssignments():HasMany{return $this->hasMany(QuestionExamAssignment::class,'exam_subject_id');}
}
