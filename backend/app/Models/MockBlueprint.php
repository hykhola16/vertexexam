<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class MockBlueprint extends Model {
    protected $guarded=[];
    protected function casts():array{return ['access_rules'=>'array','is_free'=>'boolean','option_shuffle'=>'boolean','show_result_immediately'=>'boolean'];}
}
