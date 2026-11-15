<?php
namespace Tests\Unit;
use App\Services\Questions\AutoPublishImportSyllabus;
use DomainException;
use PHPUnit\Framework\TestCase;
final class AutoPublishImportWeightsTest extends TestCase {
    public function test_guided_question_import_uses_batch_provenance_instead_of_manual_syllabus_source():void {
        self::assertFalse(AutoPublishImportSyllabus::requiresOfficialSource(['question_type'=>'normal']));
        self::assertFalse(AutoPublishImportSyllabus::requiresOfficialSource(['question_type'=>'pyq']));
        self::assertTrue(AutoPublishImportSyllabus::requiresOfficialSource(['question_type'=>'legacy']));
        self::assertTrue(AutoPublishImportSyllabus::requiresOfficialSource([]));
    }

    public function test_existing_valid_weights_unchanged():void {
        self::assertSame([6000,4000],AutoPublishImportSyllabus::normalizedWeights([6000,4000]));
    }
    public function test_new_zero_child_gets_positive_weight_without_large_shift():void {
        self::assertSame([9999,1],AutoPublishImportSyllabus::normalizedWeights([10000,0]));
    }
    public function test_existing_zero_weight_node_stays_zero():void {
        self::assertSame([9999,0,1],AutoPublishImportSyllabus::normalizedWeights([10000,0,0],[false,false,true]));
    }
    public function test_empty_new_group_is_deterministically_balanced():void {
        self::assertSame([3334,3333,3333],AutoPublishImportSyllabus::normalizedWeights([0,0,0]));
    }
    public function test_existing_invalid_nonzero_weights_fail_closed():void {
        $this->expectException(DomainException::class);
        AutoPublishImportSyllabus::normalizedWeights([2000,2000]);
    }
}
