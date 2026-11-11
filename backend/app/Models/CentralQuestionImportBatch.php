<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CentralQuestionImportBatch extends Model {
    protected $guarded=[];
    protected function casts():array{return ['target_exam_ids'=>'array','settings'=>'array'];}
    public function rows(){return $this->hasMany(CentralQuestionImportRow::class,'batch_id');}
}
