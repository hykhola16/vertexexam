<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class PracticeSession extends Model {
    protected $table='practice_sessions';protected $guarded=[];
    protected function casts():array{return ['rules_json'=>'array','allocation_json'=>'array',
        'option_map'=>'array','receipt'=>'array','marked_for_review'=>'boolean',
        'started_at'=>'immutable_datetime','deadline_at'=>'immutable_datetime',
        'submitted_at'=>'immutable_datetime','visited_at'=>'immutable_datetime',
        'paused_remaining_seconds'=>'integer'];}
}
