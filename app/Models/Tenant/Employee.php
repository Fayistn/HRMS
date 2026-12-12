<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use App\Services\TenantService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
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
        'employee_code',
        'first_name',
        'last_name',
        'email',
        'personal_email',
        'phone',
        'gender',
        'nationality',
        'date_of_birth',
        'national_id_number',
        'passport_number',
        'passport_expiry_date',
        'visa_number',
        'visa_expiry_date',
        'emergency_contact_name',
        'emergency_contact_phone',
        'emergency_contact_relation',
        'joining_date',
        'leaving_date',
        'payroll_enabled',
        'probation_end_date',
        'employment_type',
        'employment_status',
        'branch_id',
        'department_id',
        'designation_id',
        'reporting_manager_id',
        'avatar_path',
        'current_address',
        'permanent_address',
        'bank_name',
        'bank_account_number',
        'bank_swift_iban',
        'basic_salary',
        'insurance_provider',
        'insurance_policy_number',
        'insurance_card_number',
        'insurance_coverage_category',
        'insurance_expiry_date',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date_of_birth' => 'date',
        'joining_date' => 'date',
        'leaving_date' => 'date',
        'payroll_enabled' => 'boolean',
        'probation_end_date' => 'date',
        'passport_expiry_date' => 'date',
        'visa_expiry_date' => 'date',
        'insurance_expiry_date' => 'date',
        'basic_salary' => 'decimal:2',
    ];

    /**
     * Helper to get full name.
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
    }

    /**
     * Get the branch the employee belongs to.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the department the employee belongs to.
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Get the designation the employee holds.
     */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    /**
     * Get the employee's user portal account.
     */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * Get the supervisor / reporting manager of this employee.
     */
    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reporting_manager_id');
    }

    /**
     * Get the subordinates who report to this employee.
     */
    public function subordinates(): HasMany
    {
        return $this->hasMany(Employee::class, 'reporting_manager_id');
    }

    /**
     * Get all documents in the employee vault.
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * Get all attendance logs for this employee.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function workScheduleAssignments(): HasMany
    {
        return $this->hasMany(EmployeeWorkSchedule::class);
    }

    /**
     * Get today's attendance record for this employee.
     */
    public function getCurrentShiftAttendanceAttribute(): ?Attendance
    {
        $zone = resolve(TenantService::class)->getTenant()?->timezone ?: config('app.timezone');

        return $this->attendances()->whereNotNull('clock_in')->whereNull('clock_out')->orderBy('date')->first()
            ?? $this->attendances()->forDate(now($zone))->first();
    }

    public function getTodayAttendanceAttribute(): ?Attendance
    {
        return $this->attendances()->forDate(now())->first();
    }

    /**
     * Get all leave balances for this employee.
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * Get all leave requests submitted by this employee.
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * Get the salary structure for this employee.
     */
    public function salaryStructure(): HasOne
    {
        return $this->hasOne(SalaryStructure::class);
    }

    /**
     * Get all salary slips generated for this employee.
     */
    public function salarySlips(): HasMany
    {
        return $this->hasMany(SalarySlip::class);
    }

    /**
     * Get all company assets currently assigned to this employee.
     */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /**
     * Get all asset assignment historical logs for this employee.
     */
    public function assetAssignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }
}
