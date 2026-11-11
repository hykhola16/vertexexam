<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestResultDispute extends Model {
    protected $table='test_result_disputes';
    public $timestamps=true;
    protected $guarded=[];
    protected function casts():array{return ['resolved_at'=>'immutable_datetime'];}
}
