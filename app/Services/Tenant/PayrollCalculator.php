<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceBreakRequest;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\PayrollAdjustment;
use App\Models\Tenant\SalaryRevision;
use App\Services\TenantService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use InvalidArgumentException;

/** V1 salary preparation. Statutory deductions are reviewed input amounts, not legal determinations. */
class PayrollCalculator
{
    public function calculate(int $month, int $year, CompanySetting $settings): array
    {
        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            throw new InvalidArgumentException('Choose a valid payroll month and year.');
        }
        $tenant = request()->attributes->get('tenant') ?? resolve(TenantService::class)->getTenant();
        if (! $tenant || ! in_array($tenant->country, ['India', 'IN'], true) || $tenant->currency !== 'INR') {
            throw new InvalidArgumentException('Salary preparation currently supports India with INR only. Existing records remain available.');
        }
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $policy = $settings->payroll_policy;
        $policy += ['unpaid_basis' => 'basic', 'unpaid_divisor' => 'calendar'];
        $policy['version'] = 'salary-preparation-ot-2';
        $policy['attendance_deductions'] = 'working_days_only';
        $policy['overtime'] = ['rate' => 'effective_dated_hourly_fixed_or_percentage', 'percentage_basis' => 'calendar_days_and_applicable_standard_minutes', 'confirmation' => 'hr_required', 'days_off' => 'all_worked_minutes', 'rounding' => 'aggregate_before_rounding'];
        $policy['country'] = 'India';
        $policy['currency'] = 'INR';
        $policy['statutory_mode'] = 'reviewed_manual_amounts';
        $policy['proration'] = 'actual_calendar_days';
        $policy['rounding'] = 'half_up_component_total_to_paise';
        $policy['settings_reviewed_at'] = $settings->reviewed_at?->toISOString();
        $policy['holidays'] = $settings->holidays ?? [];
        $policy['leave_counting'] = $settings->leave_counting;
        $employees = Employee::with(['salaryStructure', 'department', 'designation', 'branch'])
            ->where('payroll_enabled', true)
            ->whereDate('joining_date', '<=', $end->toDateString())
            ->where(fn ($q) => $q->whereNull('leaving_date')->orWhereDate('leaving_date', '>=', $start->toDateString()))
            ->orderBy('id')->get();
        $issues = [];
        $slips = [];
        $calendar = resolve(CompanyCalendar::class);
        $calendar->preload($employees->pluck('id')->all(), $start->toDateString(), $end->toDateString());
        $overtime = resolve(OvertimeService::class);
        $pendingCorrectionEmployees = \App\Models\Tenant\AttendanceCorrection::where('status', 'pending')
            ->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())
            ->pluck('employee_id')->unique()->all();
        foreach ($employees as $employee) {
            if (in_array($employee->id, $pendingCorrectionEmployees, true)) {
                $issues[] = $employee->employee_code.': resolve pending attendance correction requests before payroll approval.';
            }
            if (in_array($employee->employment_status, ['resigned', 'terminated'], true) && ! $employee->leaving_date) {
                $issues[] = $employee->employee_code.': enter a leaving date for this inactive employee.';

                continue;
            }
            $revisions = SalaryRevision::where('employee_id', $employee->id)->effectiveTimeline()->get();
            $attendance = Attendance::where('employee_id', $employee->id)->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString())->get()->keyBy(fn ($row) => $row->date->toDateString());
            if (AttendanceBreakRequest::where('employee_id', $employee->id)->where('status', 'pending')
                ->whereHas('attendance', fn ($query) => $query->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $end->toDateString()))->exists()) {
                $issues[] = $employee->employee_code.': resolve pending break time correction requests before payroll approval.';
            }
            $leaves = LeaveRequest::with('leaveType')->where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->get();
            if ($leaves->contains('status', 'pending')) {
                $issues[] = $employee->employee_code.': resolve pending leave requests.';
            }
            $sums = array_fill_keys(array_merge(SalaryHistoryService::EARNINGS, SalaryHistoryService::DEDUCTIONS), 0);
            $lossNumerator = 0;
            $overtimeNumerator = 0;
            $missing = 0;
            $lossHalfDays = 0;
            $daysWorked = 0;
            $dailyInputs = [];
            foreach (CarbonPeriod::create($start->toDateString(), $end->toDateString()) as $date) {
                $day = $date->toDateString();
                if ($day < $employee->joining_date->toDateString() || ($employee->leaving_date && $day > $employee->leaving_date->toDateString())) {
                    continue;
                }
                $revision = $revisions->filter(fn ($row) => $row->effective_from->toDateString() <= $day)->last();
                if ($revisions->isNotEmpty() && ! $revision) {
                    $issues[] = $employee->employee_code.': no salary revision covers '.$day;

                    continue;
                }
                $components = resolve(SalaryHistoryService::class)->components($revision?->components ?? $employee->salaryStructure?->toArray() ?? ['basic_salary' => $employee->basic_salary]);
                foreach ($sums as $key => $value) {
                    $sums[$key] += Money::minor($components[$key]);
                }
                $dayContext = $calendar->context($employee->id, $day, $settings);
                $working = $dayContext['is_working_day'];
                $record = $attendance->get($day);
                $onLeave = $leaves->filter(fn ($leave) => $leave->status === 'approved' && ($leave->chargeable_dates !== null ? in_array($day, $leave->chargeable_dates, true) : $day >= $leave->start_date->toDateString() && $day <= $leave->end_date->toDateString()));
                if ($onLeave->count() > 1) {
                    $issues[] = $employee->employee_code.': overlapping approved leave on '.$day;
                }
                $leave = $onLeave->first();
                if ($working && ! $record && ! $leave) {
                    $missing++;
                }
                if ($record?->clock_in && ! $record?->clock_out) {
                    $issues[] = $employee->employee_code.': missing clock-out on '.$day;
                }
                if ($record?->status === 'on_leave' && ! $leave) {
                    $issues[] = $employee->employee_code.': attendance has no approved leave on '.$day;
                }
                if ($leave && $record && in_array($record->status, ['present', 'late', 'half_day'], true)) {
                    $issues[] = $employee->employee_code.': worked attendance conflicts with leave on '.$day;
                }
                $lossUnits = $leave ? ($leave->leaveType->is_paid ? 0 : 2) : (! $working ? 0 : match ($record?->status) {
                    'absent' => 2, 'half_day' => 1, default => 0
                });
                $lossHalfDays += $lossUnits;
                $basis = $policy['unpaid_basis'] === 'gross' ? array_sum(array_map(fn ($k) => Money::minor($components[$k]), SalaryHistoryService::EARNINGS)) : Money::minor($components['basic_salary']);
                $lossNumerator += $basis * $lossUnits;
                $daysWorked++;
                $ot = null;
                if ($record) {
                    $record->setRelation('employee', $employee);
                    $ot = $overtime->preview($record, $settings, $overtime->salaryInput($revision), $dayContext, $leave !== null);
                    if ($ot['needs_review']) {
                        $issues[] = $employee->employee_code.': '.$day.' — '.($ot['error'] ?? 'confirm payable OT minutes before payroll approval.');
                    }
                    $overtimeNumerator += $ot['pay_numerator'];
                }
                $dailyInputs[] = ['date' => $day, 'revision_id' => $revision?->id, 'components' => $components, 'is_working_day' => $working,
                    'day_type' => $dayContext['day_type'], 'overtime' => $ot,
                    'attendance' => $record ? [...$record->only(['id', 'status', 'clock_in', 'clock_out', 'notes', 'break_minutes', 'scheduled_break_minutes', 'worked_minutes', 'overtime_minutes']), ...AttendanceInterval::snapshot($record)] : null, 'leave_id' => $leave?->id, 'unpaid_half_days' => $lossUnits];
            }
            if ($missing) {
                $issues[] = $employee->employee_code.": {$missing} working days need attendance or approved leave.";
            }
            $earnings = [];
            $deductions = [];
            foreach (SalaryHistoryService::EARNINGS as $key) {
                $earnings[$key] = Money::decimal(Money::divide($sums[$key], $start->daysInMonth));
            }
            foreach (SalaryHistoryService::DEDUCTIONS as $key) {
                $deductions[$key] = Money::decimal(Money::divide($sums[$key], $start->daysInMonth));
            }
            $loss = Money::divide($lossNumerator, 2 * ($policy['unpaid_divisor'] === 'fixed_30' ? 30 : $start->daysInMonth));
            $deductions['total_unpaid_deduction'] = Money::decimal($loss);
            $deductions['unpaid_days'] = $lossHalfDays / 2;
            $earnings['overtime_pay'] = Money::decimal(Money::divide($overtimeNumerator, 60));
            $gross = array_sum(array_map(fn ($v) => Money::minor($v), $earnings));
            $totalDeductions = $loss + array_sum(array_map(fn ($k) => Money::minor($deductions[$k]), SalaryHistoryService::DEDUCTIONS));
            $adjustments = PayrollAdjustment::where('employee_id', $employee->id)
                ->whereIn('payroll_id', Payroll::withTrashed()->where('month', $month)->where('year', $year)->select('id'))->orderBy('id')->get();
            $extraEarnings = $adjustments->where('kind', 'earning')->sum(fn ($row) => Money::minor($row->amount));
            $extraDeductions = $adjustments->where('kind', 'deduction')->sum(fn ($row) => Money::minor($row->amount));
            $gross += $extraEarnings;
            $totalDeductions += $extraDeductions;
            $earnings['period_adjustment'] = Money::decimal($extraEarnings);
            $deductions['period_adjustment'] = Money::decimal($extraDeductions);
            if ($totalDeductions > $gross) {
                throw new InvalidArgumentException($employee->employee_code.': deductions exceed gross pay; correct the inputs.');
            }
            if ($gross === 0) {
                $issues[] = $employee->employee_code.': zero gross salary requires a salary setup.';
            }
            $slips[] = ['employee_id' => $employee->id, 'basic_salary' => $earnings['basic_salary'],
                'total_allowances' => Money::decimal($gross - Money::minor($earnings['basic_salary'])),
                'total_deductions' => Money::decimal($totalDeductions), 'net_salary' => Money::decimal($gross - $totalDeductions),
                'earnings_breakdown' => $earnings, 'deductions_breakdown' => $deductions,
                'employee_snapshot' => ['name' => $employee->full_name, 'code' => $employee->employee_code, 'department' => $employee->department?->name, 'designation' => $employee->designation?->title, 'branch' => $employee->branch?->name, 'company' => $tenant->company_name, 'currency' => 'INR'],
                'calculation_snapshot' => ['eligible_calendar_days' => $daysWorked, 'calendar_days' => $start->daysInMonth, 'daily_inputs' => $dailyInputs, 'adjustments' => $adjustments->map->only(['id', 'kind', 'amount', 'reason', 'created_by'])->all()]];
        }
        if (! $slips) {
            throw new InvalidArgumentException('No eligible employees with dated salary inputs were found for this month.');
        }
        $issues = array_values(array_unique($issues));
        $payload = ['policy' => $policy, 'issues' => $issues, 'slips' => $slips];
        $payload['fingerprint'] = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return $payload;
    }
}
