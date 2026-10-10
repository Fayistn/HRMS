<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveBalance extends Model
{
    use SoftDeletes;

    /**
     * The database connection used by the model.
     *
     * @var string
     */
    protected $connection = 'tenant';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'employee_id',
        'leave_type_id',
        'year',
        'allocated_days',
        'used_days',
        'pending_days',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'year' => 'integer',
        'allocated_days' => 'integer',
        'used_days' => 'integer',
        'pending_days' => 'integer',
    ];

    /**
     * Get the employee this leave balance belongs to.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get the leave type for this balance.
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * Helper to compute remaining available days.
     */
    public function getRemainingDaysAttribute(): int
    {
        return max(0, $this->allocated_days - $this->used_days - $this->pending_days);
    }

    /**
     * Helper to get used percentage for progress bars.
     */
    public function getUsedPercentageAttribute(): int
    {
        if ($this->allocated_days <= 0) {
            return 0;
        }

        return (int) min(100, round(($this->used_days / $this->allocated_days) * 100));
    }
}
