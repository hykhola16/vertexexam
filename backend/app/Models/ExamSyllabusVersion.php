<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
final class ExamSyllabusVersion extends Model {
    protected $guarded=[];
    protected function casts():array{return ['published_at'=>'datetime','version'=>'integer'];}
    protected static function booted():void {
        static::updating(function (self $version):void {
            if($version->isDirty(['exam_id','version','snapshot_json','snapshot_sha256','published_by','published_at']))
                throw new \DomainException('Historical syllabus snapshot is immutable.');
        });
    }
    public function items():HasMany{return $this->hasMany(ExamSyllabusVersionItem::class,'syllabus_version_id');}
}
