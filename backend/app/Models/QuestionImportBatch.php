<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class QuestionImportBatch extends Model {
    protected $table='question_import_batches';
    protected $guarded=[];
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}
    public function rows(){return $this->hasMany(QuestionImportRow::class,'batch_id');}
}
