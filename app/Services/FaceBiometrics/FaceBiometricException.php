<?php

declare(strict_types=1);

namespace App\Services\FaceBiometrics;

use RuntimeException;

final class FaceBiometricException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $httpStatus = 422,
    ) {
        parent::__construct($message);
    }
}
