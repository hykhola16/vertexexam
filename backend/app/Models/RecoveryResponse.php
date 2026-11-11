<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RecoveryResponse extends Model {
     protected $table='recovery_responses'; protected $guarded=[];

    protected function casts():array {return ['marked_for_review'=>'boolean','visited_at'=>'immutable_datetime'];}
}
