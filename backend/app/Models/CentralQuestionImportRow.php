<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CentralQuestionImportRow extends Model {
    protected $guarded=[];
    protected function casts():array{return ['source'=>'array','resolved'=>'array','errors'=>'array','outcome'=>'array'];}
}
