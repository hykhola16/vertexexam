<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
final class Exam extends Model {
    protected $guarded=[];
    protected function casts():array{return ['revision'=>'integer','published_syllabus_version_id'=>'integer'];}
    public function getRouteKeyName():string{return 'slug';}
    public function subjects():HasMany{return $this->hasMany(ExamSubject::class);}
    public function syllabusVersions():HasMany{return $this->hasMany(ExamSyllabusVersion::class);}
}
