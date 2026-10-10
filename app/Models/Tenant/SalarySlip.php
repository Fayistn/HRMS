<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalarySlip extends Model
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
        'payroll_id',
        'employee_id',
        'basic_salary',
        'total_allowances',
        'total_deductions',
        'net_salary',
        'earnings_breakdown',
        'deductions_breakdown',
        'payment_status',
        'payment_date',
        'employee_snapshot', 'calculation_snapshot',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'basic_salary' => 'decimal:2',
        'total_allowances' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'net_salary' => 'decimal:2',
        'earnings_breakdown' => 'array',
        'deductions_breakdown' => 'array',
        'payment_date' => 'date',
        'employee_snapshot' => 'array', 'calculation_snapshot' => 'array',
    ];

    /**
     * Get the payroll batch this slip belongs to.
     */
    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    /**
     * Get the employee this slip belongs to.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * Calculate gross salary (Basic + Allowances).
     */
    public function getGrossSalaryAttribute(): float
    {
        return (float) ((float) $this->basic_salary + (float) $this->total_allowances);
    }

    /**
     * Status badge styling class.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->payment_status) {
            'paid' => 'bg-success bg-opacity-10 text-success border border-success border-opacity-25',
            'unpaid' => 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25',
            default => 'bg-light text-dark border',
        };
    }

    /**
     * Human-readable label for status.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->payment_status) {
            'paid' => 'Paid',
            'unpaid' => 'Pending Payout',
            default => ucfirst((string) $this->payment_status),
        };
    }
}
