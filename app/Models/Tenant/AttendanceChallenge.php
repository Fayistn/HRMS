<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class AttendanceChallenge extends Model
{
    protected $connection = 'tenant';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['employee_id' => 'integer', 'user_id' => 'integer', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
}
