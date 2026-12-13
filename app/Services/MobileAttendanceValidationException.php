<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class MobileAttendanceValidationException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'attendance_invalid')
    {
        parent::__construct($message);
    }
}
