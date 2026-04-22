<?php

namespace App\Exceptions;

use RuntimeException;

class WeaknessAnalysisException extends RuntimeException
{
    public function __construct(
        protected string $errorCode,
        string $message,
        protected array $details = [],
        protected int $status = 422,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function toArray(): array
    {
        return [
            'message' => $this->getMessage(),
            'error' => [
                'code' => $this->errorCode,
                'details' => $this->details,
            ],
        ];
    }
}
