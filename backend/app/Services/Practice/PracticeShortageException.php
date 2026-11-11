<?php
namespace App\Services\Practice;
final class PracticeShortageException extends \DomainException {
    public function __construct(public readonly array $shortage){parent::__construct('PRACTICE_QUESTION_SHORTAGE');}
}
