<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class StudentConceptRecoveryState extends Model {
     protected $table='student_concept_recovery_states'; protected $guarded=[];

    protected function casts():array {return ['provisional_at'=>'immutable_datetime','verified_at'=>'immutable_datetime','last_practice_at'=>'immutable_datetime'];}
}
