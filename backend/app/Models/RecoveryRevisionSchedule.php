<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RecoveryRevisionSchedule extends Model {
     protected $table='recovery_revision_schedules'; protected $guarded=[];

    protected function casts():array {return ['due_at'=>'immutable_datetime','completed_at'=>'immutable_datetime'];}
}
