<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\SalaryRevision;
use App\Models\Tenant\SalaryStructure;
use Carbon\Carbon;
use Illuminate\Support\Collection;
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
            ->latestEffective()->first();

        return $this->components($revision?->components ?? $employee->salaryStructure?->toArray() ?? ['basic_salary' => $employee->basic_salary]);
    }

    public function currentOvertime(Employee $employee): array
    {
        $date = now()->toDateString();
        $revision = SalaryRevision::where('employee_id', $employee->id)->whereDate('effective_from', '<=', $date)->latestEffective()->first();

        return $this->displayOvertime($employee, $revision, $date);
    }

    /** Read-only applicability information; the highest ID wins on a shared date. */
    public function revisionPeriods(Collection $revisions): array
    {
        $periods = [];
        $today = now()->toDateString();
        foreach ($revisions->groupBy('employee_id') as $employeeRevisions) {
            $nextDate = null;
            $winner = null;
            foreach ($employeeRevisions->sortBy([['effective_from', 'desc'], ['id', 'desc']]) as $revision) {
                $from = $revision->effective_from->toDateString();
                if ($from === $nextDate) {
                    $periods[$revision->id] = ['from' => $from, 'to' => null, 'status' => 'Replaced', 'replaced_by' => $winner];

                    continue;
                }
                $to = $nextDate ? Carbon::parse($nextDate)->subDay()->toDateString() : null;
                $status = $from > $today ? 'Scheduled' : (($to === null || $to >= $today) ? 'Current' : 'Previous');
                $periods[$revision->id] = ['from' => $from, 'to' => $to, 'status' => $status, 'replaced_by' => null];
                $nextDate = $from;
                $winner = $revision->id;
            }
        }

        return $periods;
    }

    /** Load a complete package for the chosen date without modifying any records. */
    public function packageAt(Employee $employee, string $date): array
    {
        $revisions = SalaryRevision::where('employee_id', $employee->id)->latestEffective()->get();
        $revision = $revisions->first(fn ($item) => $item->effective_from->toDateString() <= $date);
        $period = $revision ? $this->revisionPeriods($revisions)[$revision->id] : null;
        $source = $revision ? 'saved' : ($revisions->isEmpty() ? 'starter' : 'uncovered');
        $components = $revision?->components;
        if ($source === 'starter') {
            $employee->loadMissing('salaryStructure');
            $components = $employee->salaryStructure?->toArray() ?? ['basic_salary' => $employee->basic_salary];
        }

        return [
            'date' => $date,
            'source' => $source,
            'revision_id' => $revision?->id,
            'period' => $period,
            'components' => $this->components($components ?? []),
            'overtime_policy' => $revision?->overtime_policy ?? ['enabled' => false, 'hourly_rate' => '0.00'],
            'overtime_display' => $this->displayOvertime($employee, $revision, $date),
        ];
    }

    public function displayOvertime(Employee $employee, ?SalaryRevision $revision, string $date, ?array $calendar = null): array
    {
        $policy = $revision?->overtime_policy ?? ['enabled' => false, 'hourly_rate' => '0.00'];
        $rates = resolve(OvertimeRate::class);
        if (! $rates->usesSchedule($policy)) {
            return $policy;
        }
        $calendar ??= resolve(CompanyCalendar::class)->context($employee->id, $date, CompanySetting::findOrFail(1));
        try {
            return ['enabled' => true] + $rates->scheduled($revision->components['basic_salary'], $date, $policy['percentage'], $calendar);
        } catch (InvalidArgumentException $error) {
            return $policy + ['hourly_rate' => null, 'error' => $error->getMessage()];
        }
    }

    public function save(Employee $employee, array $data): SalaryStructure
    {
        return DB::connection('tenant')->transaction(function () use ($employee, $data): SalaryStructure {
            $effective = Carbon::parse($data['effective_from'] ?? now()->startOfMonth())->toDateString();
            resolve(PayrollPeriodGuard::class)->assertOpen($effective, '9999-12-31');
            if ($effective < $employee->joining_date->toDateString()) {
                throw new InvalidArgumentException('Salary cannot start before the employee joins.');
            }
            $previous = SalaryRevision::where('employee_id', $employee->id)
                ->whereDate('effective_from', $effective)->latestEffective()->first();
            $components = $this->components($data);
            $enabled = filter_var($data['overtime_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $method = $data['overtime_rate_method'] ?? 'fixed';
            if ($enabled && ! in_array($method, ['fixed', 'percentage'], true)) {
                throw new InvalidArgumentException('Choose a valid OT calculation method.');
            }
            if ($enabled && $method === 'percentage') {
                $calendar = resolve(CompanyCalendar::class)->context($employee->id, $effective, CompanySetting::findOrFail(1));
                $rates = resolve(OvertimeRate::class);
                if (isset($data['overtime_schedule_token']) && ! hash_equals($rates->scheduleToken($effective, $calendar), $data['overtime_schedule_token'])) {
                    throw new InvalidArgumentException('The work schedule changed. Reload the salary form and review the updated hourly rate.');
                }
                $preview = $rates->scheduled($components['basic_salary'], $effective, $data['overtime_percentage'] ?? '0', $calendar);
                // Save the rule. Attendance resolves the rate for its own month and applicable schedule.
                $overtime = ['enabled' => true, 'rate_method' => 'percentage', 'rate_basis' => 'calendar_schedule', 'percentage' => $preview['percentage']];
            } else {
                $rate = $enabled ? Money::minor($data['overtime_hourly_rate'] ?? '0') : 0;
                if ($enabled && $rate <= 0) {
                    throw new InvalidArgumentException('Enter a positive hourly OT rate when OT pay is enabled.');
                }
                $overtime = ['enabled' => $enabled, 'hourly_rate' => Money::decimal($rate)];
            }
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
            $revision = SalaryRevision::create(['employee_id' => $employee->id, 'effective_from' => $effective,
                'components' => $components, 'overtime_policy' => $overtime, 'reason' => $data['reason'] ?? 'Salary setup', 'created_by' => auth()->id()]);
            // Compatibility display only. Payroll reads dated revisions, never this projection when revisions exist.
            $current = SalaryRevision::where('employee_id', $employee->id)->whereDate('effective_from', '<=', now()->toDateString())->latestEffective()->first();
            $display = $current?->components ?? $this->components($structure?->toArray() ?? ['basic_salary' => $employee->basic_salary]);
            $net = array_sum(array_map(fn ($k) => Money::minor($display[$k]), self::EARNINGS)) - array_sum(array_map(fn ($k) => Money::minor($display[$k]), self::DEDUCTIONS));
            $structure ??= new SalaryStructure(['employee_id' => $employee->id]);
            if ($structure->trashed()) {
                $structure->restore();
            }
            $structure->fill($display + ['net_salary' => Money::decimal($net)])->save();
            $employee->update(['basic_salary' => $display['basic_salary']]);
            resolve(AuditService::class)->log('payroll.salary_revision', $previous?->only(['id', 'employee_id', 'effective_from', 'components', 'overtime_policy', 'reason']),
                ['employee_id' => $employee->id, 'revision_id' => $revision->id, 'supersedes_revision_id' => $previous?->id,
                    'effective_from' => $effective, 'components' => $components, 'overtime_policy' => $overtime, 'reason' => $data['reason'] ?? 'Salary setup']);

            return $structure->fresh();
        });
    }
}
