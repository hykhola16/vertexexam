<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RecoverySession extends Model {
     protected $table='recovery_sessions'; protected $guarded=[];

    protected function casts():array {return ['started_at'=>'immutable_datetime','deadline_at'=>'immutable_datetime','submitted_at'=>'immutable_datetime'];}
}
