<?php
namespace Tests\Unit;
use App\Domain\Taxonomy\ExamIsolation;
use App\Domain\Taxonomy\PrerequisiteGraph;
use App\Domain\Taxonomy\SyllabusRules;
use DomainException;
use PHPUnit\Framework\TestCase;
final class ExamIsolationDomainTest extends TestCase {
    public function test_distinct_exam_ids_are_not_interchangeable():void {
        ExamIsolation::assertSameExam(12,12);
        $this->expectException(DomainException::class);
        ExamIsolation::assertSameExam(12,13);
    }
    public function test_unapproved_cross_exam_question_sharing_is_rejected():void {
        $this->expectException(DomainException::class);
        ExamIsolation::assertQuestionMappingApproved(false);
    }
    public function test_different_exam_difficulty_profiles_are_valid():void {
        SyllabusRules::validateDifficulty(15,55,30,'Police Maths');
        SyllabusRules::validateDifficulty(65,30,5,'Group D Maths');
        $this->assertTrue(true);
    }
    public function test_bad_difficulty_mix_is_rejected():void {
        $this->expectException(DomainException::class);
        SyllabusRules::validateDifficulty(50,50,50,'Invalid');
    }
    public function test_cyclic_prerequisite_is_rejected():void {
        $this->expectException(DomainException::class);
        PrerequisiteGraph::assertAcyclic([[10,11],[11,12],[12,10]]);
    }
    public function test_multi_level_weights_validated():void {
        SyllabusRules::validateExamTree([['code'=>'maths','weight_bps'=>10000,
            'easy_pct'=>20,'medium_pct'=>60,'hard_pct'=>20,
            'masters'=>[['code'=>'arithmetic','weight_bps'=>10000,
                'categories'=>[['code'=>'percentage','weight_bps'=>10000,
                    'concepts'=>[['code'=>'basic','weight_bps'=>7000],['code'=>'advanced','weight_bps'=>3000]]]]]]]]);
        $this->assertTrue(true);
    }
}
