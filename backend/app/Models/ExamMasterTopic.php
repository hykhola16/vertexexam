<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
final class ExamMasterTopic extends Model {
    protected $table='exam_master_topics';protected $guarded=[];
    protected function casts():array{return ['is_active'=>'boolean','revision'=>'integer'];}
    public function categories():HasMany{return $this->hasMany(ExamCategoryTopic::class,'master_topic_id');}
}
