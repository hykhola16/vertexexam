<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
final class ExamCategoryTopic extends Model {
    protected $table='exam_category_topics';protected $guarded=[];
    protected function casts():array{return ['is_active'=>'boolean','revision'=>'integer'];}
    public function concepts():HasMany{return $this->hasMany(ExamMicroConcept::class,'category_topic_id');}
}
