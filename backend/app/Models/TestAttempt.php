<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class TestAttempt extends Model {
    protected $guarded=[];
    protected function casts():array{return ['started_at'=>'immutable_datetime','deadline_at'=>'immutable_datetime',
        'submitted_at'=>'immutable_datetime','finalized_at'=>'immutable_datetime','revision'=>'integer',
        'paused_remaining_seconds'=>'integer','instruction_version_id'=>'integer','instructions_accepted_at'=>'immutable_datetime'];}
    public function questions(){return $this->hasMany(TestAttemptQuestion::class,'attempt_id')->orderBy('position');}
    public function responses(){return $this->hasMany(TestResponse::class,'attempt_id');}
    public function result(){return $this->hasOne(TestResult::class,'attempt_id');}
    public function receipt(){return $this->hasOne(TestSubmissionReceipt::class,'attempt_id');}
    public function version(){return $this->belongsTo(MockTestVersion::class,'mock_test_version_id');}
    public function mock(){return $this->belongsTo(MockTest::class,'mock_test_id');}
}
