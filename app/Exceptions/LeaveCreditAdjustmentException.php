<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class LeaveCreditAdjustmentException extends RuntimeException
{
    /** @param array<string, mixed>|null $preview */
    public function __construct(
        public readonly string $category,
        string $message,
        public readonly int $httpStatus = 422,
        public readonly ?array $preview = null,
    ) {
        parent::__construct($message);
    }
}
