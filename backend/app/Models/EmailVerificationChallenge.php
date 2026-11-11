<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class EmailVerificationChallenge extends Model {
    public $incrementing=false;
    protected $keyType='string';
    protected $guarded=[];
    protected $hidden=['code_digest'];
    protected function casts():array {return ['expires_at'=>'datetime','consumed_at'=>'datetime','wrong_attempts'=>'integer'];}
}
