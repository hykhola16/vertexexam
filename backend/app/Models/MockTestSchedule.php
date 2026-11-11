<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class MockTestSchedule extends Model {
    public $timestamps=false;protected $guarded=[];
    protected function casts():array{return ['starts_at'=>'datetime','join_closes_at'=>'datetime','ends_at'=>'datetime','result_releases_at'=>'datetime','allow_late_join'=>'boolean'];}
}
