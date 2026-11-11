<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class StudentNotification extends Model {
    protected $fillable=['user_id','event_key','title','message','read_at'];
    protected function casts():array {return ['read_at'=>'datetime'];}
}
