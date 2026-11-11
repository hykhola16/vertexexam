<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestResult extends Model {
    protected $table='test_results';
    public $timestamps=true;
    protected $guarded=[];
    protected function casts():array{return ['current_revision_id'=>'integer'];}
    public function attempt(){return $this->belongsTo(TestAttempt::class,'attempt_id');}
    public function currentRevision(){return $this->belongsTo(TestResultRevision::class,'current_revision_id');}
    public function revisions(){return $this->hasMany(TestResultRevision::class,'test_result_id');}
}
