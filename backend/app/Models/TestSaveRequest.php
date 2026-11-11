<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestSaveRequest extends Model {
    public $timestamps=false;protected $guarded=[];
    protected function casts():array{return ['receipt'=>'array','created_at'=>'immutable_datetime'];}
}
