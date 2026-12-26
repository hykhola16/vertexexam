<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestQuestionTimeSegment extends Model {
    public $timestamps=false;
    protected $guarded=[];
    protected function casts():array{return ['position'=>'integer','duration_seconds'=>'integer','created_at'=>'immutable_datetime'];}
}
