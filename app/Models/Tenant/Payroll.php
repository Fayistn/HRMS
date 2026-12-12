<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payroll extends Model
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
        'month',
        'year',
        'total_employees',
        'total_gross',
        'total_deductions',
        'total_net',
        'status',
        'processed_by',
        'processed_at',
        'policy_snapshot', 'review_issues', 'input_fingerprint', 'prepared_by_user_id',
        'approved_by_user_id', 'paid_by_user_id', 'approved_at', 'paid_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'month' => 'integer',
        'year' => 'integer',
        'total_employees' => 'integer',
        'total_gross' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'total_net' => 'decimal:2',
        'processed_at' => 'datetime',
        'policy_snapshot' => 'array', 'review_issues' => 'array',
        'approved_at' => 'datetime', 'paid_at' => 'datetime',
    ];

    /**
     * Get the employee who processed this payroll batch.
     */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'processed_by');
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by_user_id')->withTrashed();
    }

    /**
     * Get all salary slips belonging to this payroll batch.
     */
    public function salarySlips(): HasMany
    {
        return $this->hasMany(SalarySlip::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }

    /**
     * Formatted period string, e.g. "August 2026".
     */
    public function getFormattedPeriodAttribute(): string
    {
        return Carbon::createFromDate($this->year, $this->month, 1)->format('F Y');
    }

    /**
     * Status badge styling class.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25',
            'approved' => 'bg-info bg-opacity-10 text-info border border-info border-opacity-25',
            'paid' => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
            default => 'bg-light text-dark border',
        };
    }

    /**
     * Human-readable label for status.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'Draft Review',
            'approved' => 'Approved & Locked',
            'paid' => 'Disbursed / Paid',
            default => ucfirst((string) $this->status),
        };
    }
}
