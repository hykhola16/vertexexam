<?php
namespace App\Models;
use DomainException;
use Illuminate\Database\Eloquent\Model;
final class MockTestVersion extends Model {
    protected $guarded=[];
    protected function casts():array{return ['blueprint_snapshot'=>'array','pattern_snapshot'=>'array','published_at'=>'datetime',
        'mock_test_id'=>'integer','exam_id'=>'integer','version'=>'integer','syllabus_version_id'=>'integer',
        'pattern_version_id'=>'integer','question_count'=>'integer','duration_seconds'=>'integer'];}
    protected static function booted():void {
        static::updating(function(self $v):void {
            if($v->isDirty(array_diff(array_keys($v->getAttributes()),['state','updated_at'])))throw new DomainException('PUBLISHED_MOCK_VERSION_IMMUTABLE');
            if($v->getOriginal('state')!=='published'||$v->state!=='superseded')throw new DomainException('MOCK_VERSION_STATE_IMMUTABLE');
        });
        static::deleting(fn()=>throw new DomainException('PUBLISHED_MOCK_VERSION_IMMUTABLE'));
    }
    public function questions(){return $this->hasMany(MockTestQuestion::class,'mock_test_version_id')->orderBy('position');}
}
