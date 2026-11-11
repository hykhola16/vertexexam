<?php
namespace App\Models;
use DomainException;
use Illuminate\Database\Eloquent\Model;
final class MockTestEvent extends Model {
    public $timestamps=false;protected $guarded=[];
    protected function casts():array{return ['details'=>'array','created_at'=>'datetime'];}
    protected static function booted():void {
        static::updating(fn()=>throw new DomainException('MOCK_EVENT_IMMUTABLE'));
        static::deleting(fn()=>throw new DomainException('MOCK_EVENT_IMMUTABLE'));
    }
}
