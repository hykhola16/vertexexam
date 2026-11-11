<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class OtpChallenge extends Model {
    public $incrementing=false;
    protected $keyType='string';
    protected $guarded=[];
    protected $hidden=['code_digest','payload_ciphertext'];
    protected function casts(): array {return ['expires_at'=>'datetime','last_requested_at'=>'datetime','consumed_at'=>'datetime',
        'generation'=>'integer','wrong_attempts'=>'integer','send_count'=>'integer'];}
}
