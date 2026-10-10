<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalaryStructure extends Model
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
        'basic_salary',
        'housing_allowance',
        'transport_allowance',
        'medical_allowance',
        'other_allowances',
        'tax_deduction',
        'provident_fund_pension',
        'other_deductions',
        'net_salary',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'basic_salary'           => 'decimal:2',
        'housing_allowance'      => 'decimal:2',
        'transport_allowance'    => 'decimal:2',
        'medical_allowance'      => 'decimal:2',
        'other_allowances'       => 'decimal:2',
        'tax_deduction'          => 'decimal:2',
        'provident_fund_pension' => 'decimal:2',
        'other_deductions'       => 'decimal:2',
        'net_salary'             => 'decimal:2',
    ];

    /**
     * Get the employee this salary structure belongs to.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Calculate total allowances.
     */
    public function getTotalAllowancesAttribute(): float
    {
        return (float) (
            (float) $this->housing_allowance +
            (float) $this->transport_allowance +
            (float) $this->medical_allowance +
            (float) $this->other_allowances
        );
    }

    /**
     * Calculate gross salary (Basic + All Allowances).
     */
    public function getGrossSalaryAttribute(): float
    {
        return (float) ((float) $this->basic_salary + $this->total_allowances);
    }

    /**
     * Calculate total deductions.
     */
    public function getTotalDeductionsAttribute(): float
    {
        return (float) (
            (float) $this->tax_deduction +
            (float) $this->provident_fund_pension +
            (float) $this->other_deductions
        );
    }
}
