<?php
namespace App\Domain\Taxonomy;
use DomainException;
final class ExamIsolation {
    public static function assertSameExam(int $expected,int $actual):void {
        if($expected!==$actual) throw new DomainException('Cross-exam data mixing is forbidden.');
    }
    public static function assertQuestionMappingApproved(bool $explicitApproval):void {
        if(!$explicitApproval) throw new DomainException('Cross-exam question reuse requires explicit admin approval.');
    }
}
