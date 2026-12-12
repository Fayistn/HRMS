<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use InvalidArgumentException;

class AttendanceVerificationException extends InvalidArgumentException
{
    public function __construct(string $message, public readonly int $attemptId)
    {
        parent::__construct($message);
    }
}
