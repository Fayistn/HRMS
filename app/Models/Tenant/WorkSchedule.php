<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WorkSchedule extends Model
{
    use SoftDeletes;

    protected $connection = 'tenant';

    protected $fillable = [
        'name', 'timezone', 'shift_start', 'shift_end', 'ends_next_day', 'working_days',
        'grace_minutes', 'standard_day_minutes', 'half_day_minutes',
        'unpaid_break_minutes', 'overtime_after_minutes', 'is_default', 'is_active',
    ];

    protected $casts = [
        'working_days' => 'array',
        'ends_next_day' => 'boolean',
        'grace_minutes' => 'integer',
        'standard_day_minutes' => 'integer',
        'half_day_minutes' => 'integer',
        'unpaid_break_minutes' => 'integer',
        'overtime_after_minutes' => 'integer',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeWorkSchedule::class);
    }

    public function isWorkingDay(int $isoWeekday): bool
    {
        return in_array($isoWeekday, $this->working_days ?? [], true);
    }
}
