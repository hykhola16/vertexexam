<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class LeaderboardEntry extends Model {
    protected $table='leaderboard_entries';
    public $timestamps=false;
    protected $guarded=[];
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
    }
}
