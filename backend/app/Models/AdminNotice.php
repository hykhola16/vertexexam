<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class AdminNotice extends Model { protected $guarded=[]; protected function casts():array{return ['active'=>'boolean'];} }
