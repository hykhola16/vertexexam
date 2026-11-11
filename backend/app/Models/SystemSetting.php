<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class SystemSetting extends Model
{
    protected $fillable = ['namespace','key','value','is_secret','version'];
    protected $hidden = ['value'];
    protected function casts(): array { return ['value'=>'array','is_secret'=>'boolean','version'=>'integer']; }
}
