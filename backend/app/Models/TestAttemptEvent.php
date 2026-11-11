<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestAttemptEvent extends Model {
    public $timestamps=false;protected $guarded=[];
    protected function casts():array{return ['details'=>'array','created_at'=>'immutable_datetime'];}
}
