<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class PasswordResetGrant extends Model { public $incrementing=false; protected $keyType='string'; protected $guarded=[]; protected $hidden=['token_digest']; protected function casts(): array {return ['expires_at'=>'datetime','consumed_at'=>'datetime'];} }
