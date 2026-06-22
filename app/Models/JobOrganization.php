<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JobOrganization extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'scope_type',
        'state_name',
    ];
}
