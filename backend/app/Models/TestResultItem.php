<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestResultItem extends Model {
    protected $table='test_result_items';
    public $timestamps=false;
    protected $guarded=[];
    protected function casts():array{return ['marked_for_review'=>'boolean'];}
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_RESULT_EVIDENCE'));
    }
}
