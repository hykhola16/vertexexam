<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class AuthDeviceSession extends Model { protected $guarded = []; protected function casts(): array { return ['last_seen_at'=>'datetime']; } }
