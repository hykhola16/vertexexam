<?php

namespace App\Exceptions;

use RuntimeException;

class GooglePlayBillingException extends RuntimeException
{
    public function __construct(
        public readonly string $category,
        string $message,
        public readonly int $status = 422,
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }
}
