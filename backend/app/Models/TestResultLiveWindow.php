<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestResultLiveWindow extends Model {
    protected $table='test_result_live_windows';
    protected $guarded=[];
    protected function casts():array{return ['starts_at'=>'immutable_datetime','ends_at'=>'immutable_datetime',
        'result_releases_at'=>'immutable_datetime','schedule_revision'=>'integer'];}
}
