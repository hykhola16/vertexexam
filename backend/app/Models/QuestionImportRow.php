<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class QuestionImportRow extends Model {
    protected $table='question_import_rows';
    protected $guarded=[];
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}

}
