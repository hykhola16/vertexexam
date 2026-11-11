<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestResultReleasePolicy extends Model {
    protected $table='test_result_release_policies';
    public $timestamps=true;
    protected $guarded=[];
    protected function casts():array{return ['result_releases_at'=>'immutable_datetime','review_releases_at'=>'immutable_datetime','leaderboard_releases_at'=>'immutable_datetime','leaderboard_enabled'=>'boolean'];}
}
