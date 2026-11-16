<?php
namespace Tests\Unit;

use App\Domain\Learning\{BayesianKnowledgeTracer,EvidencePolicy,IrtCalibrator,PredictiveReadiness,ModelReadinessGate};
use App\Services\Learning\LearningIntelligenceService;
use PHPUnit\Framework\TestCase;

final class AdvancedLearningModelsTest extends TestCase {
    public function test_bkt_is_sequential_but_remains_shadow():void {
        $pass=BayesianKnowledgeTracer::trace([true,true,true]);
        $fail=BayesianKnowledgeTracer::trace([false,false,false]);
        self::assertGreaterThan($fail['p_mastery'],$pass['p_mastery']);
        self::assertSame('shadow_uncalibrated',$pass['status']);
    }
    public function test_high_stakes_sources_have_greater_reliability():void {
        self::assertGreaterThan(EvidencePolicy::weight('expert'),EvidencePolicy::weight('live'));
        self::assertGreaterThan(EvidencePolicy::weight('full'),EvidencePolicy::weight('expert'));
        self::assertGreaterThan(EvidencePolicy::weight('weakness'),EvidencePolicy::weight('full'));
    }
    public function test_irt_refuses_tiny_samples():void {
        $r=IrtCalibrator::fit1PL([['student_id'=>1,'item_id'=>1,'correct'=>true]]);
        self::assertSame('collecting',$r['status']);
    }
    public function test_practice_cannot_change_mock_assessment_severity():void {
        $p=[['id'=>1,'subject_id'=>1,'severity'=>'critical','mastery_bps'=>2700,'evidence_status'=>'sufficient']];
        $events=[['event_id'=>1,'concept_id'=>1,'question_sha256'=>'a','classification'=>'correct','source'=>'weakness','at'=>1000]];
        $r=(new LearningIntelligenceService())->analyze($p,$events,[],1000,[]);
        self::assertSame('critical',$r['practice_progress'][1]['assessment_severity_unchanged']);
        self::assertSame('collecting',$r['predictive_readiness']['status']);
    }
    public function test_canonical_duplicate_does_not_gain_extra_independence():void {
        $events=[['event_id'=>1,'concept_id'=>2,'question_sha256'=>'same','classification'=>'wrong','at'=>1],
            ['event_id'=>2,'concept_id'=>2,'question_sha256'=>'same','classification'=>'correct','at'=>2]];
        self::assertCount(1,EvidencePolicy::independent($events));
    }
    public function test_model_promotion_requires_signed_approval():void {
        $metrics=['events'=>15000,'students'=>250,'held_out_validation_completed'=>true,
            'log_loss'=>0.6,'drift'=>0.02,'fairness_pass'=>true,
            'calibration_pass'=>true,'stability_pass'=>true];
        self::assertSame('ELIGIBLE',ModelReadinessGate::status('bkt',$metrics)['state']);
        self::assertSame('ACTIVE',ModelReadinessGate::status('bkt',$metrics,
            ['signed_policy'=>true,'automatic_promotion_preapproved'=>true])['state']);
    }
}
