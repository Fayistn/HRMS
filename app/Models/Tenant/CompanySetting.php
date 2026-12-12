<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $connection = 'tenant';

    protected $table = 'company_settings';

    protected $guarded = ['id'];

    protected $casts = ['attendance_policy' => 'array', 'payroll_policy' => 'array', 'holidays' => 'array', 'reviewed_at' => 'datetime'];
}
