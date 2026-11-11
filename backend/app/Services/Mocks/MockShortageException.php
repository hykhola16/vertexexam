<?php
namespace App\Services\Mocks;
use DomainException;
final class MockShortageException extends DomainException {
    public function __construct(public readonly array $shortages){parent::__construct('INSUFFICIENT_APPROVED_QUESTION_POOL');}
}
