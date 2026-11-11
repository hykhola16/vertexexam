<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class SiteContent extends Model { protected $guarded=[]; protected function casts():array{return ['published_at'=>'datetime'];} }
