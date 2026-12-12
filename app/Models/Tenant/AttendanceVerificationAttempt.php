<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class AttendanceVerificationAttempt extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = ['evidence' => 'array'];
}
