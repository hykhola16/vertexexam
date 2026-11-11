<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class RecoverySaveReceipt extends Model {
    public $timestamps=false; protected $table='recovery_save_receipts'; protected $guarded=[];
    protected static function booted():void {static::updating(fn()=>throw new \DomainException('IMMUTABLE_RECOVERY_EVIDENCE'));static::deleting(fn()=>throw new \DomainException('IMMUTABLE_RECOVERY_EVIDENCE'));}
    protected function casts():array {return ['receipt'=>'array'];}
}
