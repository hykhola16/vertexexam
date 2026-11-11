<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class LeaderboardSnapshot extends Model {
    protected $table='leaderboard_snapshots';
    public $timestamps=false;
    protected $guarded=[];
    protected function casts():array{return ['published_at'=>'immutable_datetime','max_result_revision_id'=>'integer'];}
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
    }
}
