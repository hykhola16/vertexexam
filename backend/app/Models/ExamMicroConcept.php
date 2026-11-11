<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
final class ExamMicroConcept extends Model {
    protected $table='exam_micro_concepts';protected $guarded=[];
    protected function casts():array{return ['is_active'=>'boolean','revision'=>'integer'];}

}
