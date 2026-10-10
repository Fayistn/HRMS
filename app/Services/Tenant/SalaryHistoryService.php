<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Employee;
use App\Models\Tenant\SalaryRevision;
use App\Models\Tenant\SalaryStructure;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SalaryHistoryService
{
    public const EARNINGS = ['basic_salary', 'housing_allowance', 'transport_allowance', 'medical_allowance', 'other_allowances'];

    public const DEDUCTIONS = ['tax_deduction', 'provident_fund_pension', 'other_deductions'];

    public function components(array $data): array
    {
        $result = [];
        foreach (array_merge(self::EARNINGS, self::DEDUCTIONS) as $key) {
            $result[$key] = Money::decimal(Money::minor($data[$key] ?? '0'));
        }

        return $result;
    }

    public function currentComponents(Employee $employee): array
    {
        $revision = SalaryRevision::where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', now()->toDateString())
            ->latest('effective_from')->first();

        return $this->components($revision?->components ?? $employee->salaryStructure?->toArray() ?? ['basic_salary' => $employee->basic_salary]);
    }

    public function currentOvertime(Employee $employee): array
    {
        return SalaryRevision::where('employee_id', $employee->id)->whereDate('effective_from', '<=', now()->toDateString())
            ->latest('effective_from')->first()?->overtime_policy ?? ['enabled' => false, 'hourly_rate' => '0.00'];
    }

    public function save(Employee $employee, array $data): SalaryStructure
    {
        return DB::connection('tenant')->transaction(function () use ($employee, $data): SalaryStructure {
            $effective = Carbon::parse($data['effective_from'] ?? now()->startOfMonth())->toDateString();
            resolve(PayrollPeriodGuard::class)->assertOpen($effective, '9999-12-31');
            if ($effective < $employee->joining_date->toDateString()) {
                throw new InvalidArgumentException('Salary cannot start before the employee joins.');
            }
            if (SalaryRevision::withTrashed()->where('employee_id', $employee->id)->whereDate('effective_from', $effective)->exists()) {
                throw new InvalidArgumentException('A revision already exists on this date. Use a later effective date; saved revisions are preserved.');
            }
            $components = $this->components($data);
            $enabled = filter_var($data['overtime_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $rate = $enabled ? Money::minor($data['overtime_hourly_rate'] ?? '0') : 0;
            if ($enabled && $rate <= 0) {
                throw new InvalidArgumentException('Enter a positive hourly OT rate when OT pay is enabled.');
            }
            $overtime = ['enabled' => $enabled, 'hourly_rate' => Money::decimal($rate)];
            $gross = array_sum(array_map(fn ($key) => Money::minor($components[$key]), self::EARNINGS));
            $deductions = array_sum(array_map(fn ($key) => Money::minor($components[$key]), self::DEDUCTIONS));
            if ($deductions > $gross) {
                throw new InvalidArgumentException('Recurring deductions cannot exceed gross salary.');
            }
            $structure = SalaryStructure::withTrashed()->where('employee_id', $employee->id)->first();
            if (! SalaryRevision::where('employee_id', $employee->id)->exists() && $employee->joining_date->toDateString() < $effective) {
                $baseline = $this->components($structure?->toArray() ?? ['basic_salary' => $employee->basic_salary]);
                SalaryRevision::create(['employee_id' => $employee->id, 'effective_from' => $employee->joining_date->toDateString(),
                    'components' => $baseline, 'reason' => 'Preserved previous salary; verify historical accuracy', 'created_by' => auth()->id()]);
            }
            SalaryRevision::create(['employee_id' => $employee->id, 'effective_from' => $effective,
                'components' => $components, 'overtime_policy' => $overtime, 'reason' => $data['reason'] ?? 'Salary setup', 'created_by' => auth()->id()]);
            // Compatibility display only. Payroll reads dated revisions, never this projection when revisions exist.
            $current = SalaryRevision::where('employee_id', $employee->id)->whereDate('effective_from', '<=', now()->toDateString())->latest('effective_from')->first();
            $display = $current?->components ?? $this->components($structure?->toArray() ?? ['basic_salary' => $employee->basic_salary]);
            $net = array_sum(array_map(fn ($k) => Money::minor($display[$k]), self::EARNINGS)) - array_sum(array_map(fn ($k) => Money::minor($display[$k]), self::DEDUCTIONS));
            $structure ??= new SalaryStructure(['employee_id' => $employee->id]);
            if ($structure->trashed()) {
                $structure->restore();
            }
            $structure->fill($display + ['net_salary' => Money::decimal($net)])->save();
            $employee->update(['basic_salary' => $display['basic_salary']]);
            resolve(AuditService::class)->log('payroll.salary_revision', null, ['employee_id' => $employee->id, 'effective_from' => $effective, 'reason' => $data['reason'] ?? 'Salary setup']);

            return $structure->fresh();
        });
    }
}
