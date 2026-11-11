<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class QuestionRevisionMedia extends Model {
    protected $table='question_revision_media';
    public $timestamps=false; // question_revision_media migration intentionally has no timestamp columns
    protected $guarded=[];
    public function asset(){return $this->belongsTo(MediaAsset::class,'media_asset_id');}
    protected static function booted():void {
        static::updating(fn()=>throw new \DomainException('IMMUTABLE_QUESTION_HISTORY'));
        static::deleting(fn()=>throw new \DomainException('IMMUTABLE_QUESTION_HISTORY'));
    }
    protected function casts():array{return ['metadata'=>'array','misconception_tags'=>'array','source_metadata'=>'array','payload'=>'array','errors'=>'array','details'=>'array'];}

}
