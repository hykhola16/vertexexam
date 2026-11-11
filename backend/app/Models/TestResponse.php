<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestResponse extends Model {
    protected $guarded=[];
    protected function casts():array{return ['marked_for_review'=>'boolean','visited_at'=>'immutable_datetime',
        'last_answered_at'=>'immutable_datetime','client_sequence'=>'integer','revision'=>'integer'];}
}
