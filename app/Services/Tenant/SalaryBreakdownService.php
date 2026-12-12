<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\SalarySlip;
use App\Support\DurationFormatter;
use App\Support\PayrollAttendanceSummary;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/** Read-only explanations of saved payroll inputs; never reads current attendance or policies. */
final class SalaryBreakdownService
{
    private const LABELS = [
        'basic_salary' => 'Basic salary', 'housing_allowance' => 'Housing allowance',
        'transport_allowance' => 'Transport allowance', 'medical_allowance' => 'Medical allowance',
        'other_allowances' => 'Other allowances', 'tax_deduction' => 'Tax',
        'provident_fund_pension' => 'Provident fund / pension', 'other_deductions' => 'Other regular deductions',
        'total_unpaid_deduction' => 'Attendance / unpaid leave deduction',
        'absent_deduction' => 'Absence deduction', 'half_day_deduction' => 'Half-day deduction',
        'overtime_pay' => 'Overtime pay',
    ];

    public function explain(SalarySlip $slip): array
    {
        $snapshot = $slip->calculation_snapshot ?? [];
        $policy = $slip->payroll->policy_snapshot ?? [];
        $earnings = $slip->earnings_breakdown ?: ['basic_salary' => $slip->basic_salary, 'allowances' => $slip->total_allowances];
        $deductions = $slip->deductions_breakdown ?? [];
        $gross = Money::minor($slip->basic_salary) + Money::minor($slip->total_allowances);
        $totalDeductions = Money::minor($slip->total_deductions);
        $attendanceDeduction = isset($deductions['total_unpaid_deduction'])
            ? Money::minor($deductions['total_unpaid_deduction'])
            : (isset($deductions['absent_deduction']) || isset($deductions['half_day_deduction'])
                ? Money::minor($deductions['absent_deduction'] ?? '0') + Money::minor($deductions['half_day_deduction'] ?? '0') : null);
        $hasDetails = isset($snapshot['daily_inputs'], $snapshot['calendar_days'], $snapshot['eligible_calendar_days'])
            && is_array($snapshot['daily_inputs']) && (int) $snapshot['calendar_days'] > 0
            && in_array($policy['unpaid_basis'] ?? null, ['basic', 'gross'], true)
            && in_array($policy['unpaid_divisor'] ?? null, ['calendar', 'fixed_30'], true);
        if ($hasDetails) {
            $componentKeys = array_merge(SalaryHistoryService::EARNINGS, SalaryHistoryService::DEDUCTIONS);
            $hasDetails = collect($snapshot['daily_inputs'])->every(fn ($input): bool => is_array($input)
                && isset($input['date'], $input['components'], $input['unpaid_half_days'])
                && is_array($input['components'])
                && array_diff($componentKeys, array_keys($input['components'])) === []);
        }
        $result = [
            'currency' => $slip->employee_snapshot['currency'] ?? $policy['currency'] ?? request()->attributes->get('tenant')?->currency ?? '',
            'gross' => Money::decimal($gross), 'deductions' => Money::decimal($totalDeductions), 'net' => $slip->net_salary,
            'attendance_deduction' => $attendanceDeduction === null ? null : Money::decimal($attendanceDeduction),
            'other_deductions' => $attendanceDeduction === null ? null : Money::decimal($totalDeductions - $attendanceDeduction),
            'earnings' => $this->lines($earnings, true), 'deduction_lines' => $this->lines($deductions ?: ['deductions_detail_unavailable' => $slip->total_deductions], false),
            'adjustments' => $snapshot['adjustments'] ?? [], 'has_details' => $hasDetails,
            'pending_days' => PayrollAttendanceSummary::pendingDays($slip->calculation_snapshot),
            'unmarked_days' => [],
            'days' => [], 'rate_groups' => [], 'rate_periods' => [], 'proration' => [], 'warnings' => [],
            'has_ot_details' => $hasDetails && isset($policy['overtime']) && collect($snapshot['daily_inputs'])->every(fn ($input) => array_key_exists('overtime', $input)),
            'ot_groups' => [], 'ot_minutes' => 0, 'ot_pay' => $earnings['overtime_pay'] ?? null, 'ot_review_days' => 0,
            'working_day_deductions' => ($policy['attendance_deductions'] ?? null) === 'working_days_only',
            'daily_basic_total' => null, 'daily_salary_summary' => null,
        ];
        if (! $hasDetails) {
            return $result;
        }

        $calendarDays = (int) $snapshot['calendar_days'];
        $divisor = $policy['unpaid_divisor'] === 'fixed_30' ? 30 : $calendarDays;
        $inputs = collect($snapshot['daily_inputs'])->keyBy('date');
        $fullDays = $halfDays = $missingDays = $lossNumerator = 0;
        $basicSalaryNumerator = $basicLossNumerator = 0;
        $groups = [];
        $otGroups = [];
        $otNumerator = 0;
        $start = Carbon::create($slip->payroll->year, $slip->payroll->month, 1)->startOfDay();
        foreach (CarbonPeriod::create($start, $start->copy()->endOfMonth()) as $date) {
            $day = $date->toDateString();
            $input = $inputs->get($day);
            $row = ['date' => $day, 'label' => $date->format('d M · D'), 'day_type' => '—', 'attendance' => '—',
                'clock_in' => '—', 'clock_out' => '—', 'working' => '—', 'break' => '—', 'overtime' => '—',
                'effect' => 'Not included in the saved calculation', 'review' => false, 'paid_ot' => '—', 'ot_rate' => null,
                'basic_earning' => null, 'basic_monthly' => null, 'daily_basic_deduction' => null, 'daily_attendance_deduction' => null,
                'unpaid_units' => null, 'ot_earning' => null, 'ot_review' => false];
            if (! $input) {
                $result['days'][] = $row;

                continue;
            }
            $attendance = $input['attendance'] ?? null;
            $hasLeave = ! empty($input['leave_id']);
            $units = (int) $input['unpaid_half_days'];
            $fullDays += $units === 2 ? 1 : 0;
            $halfDays += $units === 1 ? 1 : 0;
            $missing = PayrollAttendanceSummary::isPending($input);
            $missingDays += $missing ? 1 : 0;
            $row['day_type'] = in_array($day, $policy['holidays'] ?? [], true) ? 'Company holiday'
                : (isset($input['is_working_day']) ? ($input['is_working_day'] ? 'Working day' : 'Non-working day') : '—');
            $row['attendance'] = match ($attendance['status'] ?? null) {
                'present' => 'Present', 'late' => 'Late arrival', 'half_day' => 'Half day',
                'absent' => 'Absent', 'on_leave' => 'On leave', 'holiday' => 'Holiday', default => 'No attendance record',
            };
            if ($hasLeave) {
                $row['attendance'] .= $units > 0 ? ' · Approved unpaid leave' : ' · Approved paid leave';
            }
            $completed = ! empty($attendance['clock_in']) && ! empty($attendance['clock_out']);
            $row['clock_in'] = empty($attendance['clock_in']) ? '—' : Carbon::parse($attendance['clock_in'])->format('H:i');
            $row['clock_out'] = empty($attendance['clock_out']) ? '—' : Carbon::parse($attendance['clock_out'])->format('H:i');
            if (! empty($attendance['clock_out_date']) && $attendance['clock_out_date'] !== $day) {
                $row['clock_out'] .= ' · '.Carbon::parse($attendance['clock_out_date'])->format('d M');
            }
            foreach (['working' => 'worked_minutes', 'break' => 'break_minutes', 'overtime' => 'overtime_minutes'] as $display => $field) {
                $row[$display] = DurationFormatter::compact($completed ? ($attendance[$field] ?? null) : null);
            }
            $ot = $input['overtime'] ?? null;
            if ($result['has_ot_details']) {
                $row['ot_earning'] = Money::decimal(Money::divide(Money::minor($ot['hourly_rate'] ?? '0') * (int) ($ot['payable_minutes'] ?? 0), 60));
                $row['ot_review'] = (bool) ($ot['needs_review'] ?? false);
            }
            if ($ot) {
                $row['overtime'] = DurationFormatter::compact($completed ? $ot['eligible_minutes'] : null);
                $row['paid_ot'] = DurationFormatter::compact($ot['payable_minutes']);
                $row['ot_rate'] = $ot['hourly_rate'];
                if ($ot['payable_minutes'] > 0) {
                    $rate = $ot['hourly_rate'];
                    $details = $ot['context']['salary']['policy'] ?? [];
                    $details = ($details['rate_method'] ?? 'fixed') === 'percentage' ? $details : [];
                    $groupKey = $rate.'|'.json_encode($details, JSON_THROW_ON_ERROR);
                    $otGroups[$groupKey] ??= ['rate' => $rate, 'rate_details' => $details, 'minutes' => 0, 'dates' => []];
                    $otGroups[$groupKey]['minutes'] += $ot['payable_minutes'];
                    $otGroups[$groupKey]['dates'][] = $day;
                    $result['ot_minutes'] += $ot['payable_minutes'];
                    $otNumerator += Money::minor($rate) * $ot['payable_minutes'];
                }
            }
            $row['review'] = $missing || (! empty($attendance['clock_in']) && ! $completed)
                || (($attendance['status'] ?? null) === 'on_leave' && ! $hasLeave)
                || ($hasLeave && in_array($attendance['status'] ?? null, ['present', 'late', 'half_day'], true));
            if ($units > 0 && ! $hasLeave && ($input['is_working_day'] ?? null) === false) {
                $row['review'] = true;
                $result['warnings'][] = 'Unpaid attendance was counted on a non-working day. Review the marked dates and company policy; the saved deduction is unchanged.';
            }
            $row['effect'] = match ($units) {
                2 => '1 unpaid day', 1 => 'Half an unpaid day', default => 'No attendance deduction'
            };
            if ($missing) {
                $row['attendance'] = 'Unmarked';
                $row['effect'] = 'Unmarked attendance — requires review';
            }
            if ($ot && $ot['needs_review']) {
                $result['ot_review_days']++;
                $row['review'] = true;
                $row['effect'] .= ' · OT requires review';
            } elseif (($ot['payable_minutes'] ?? 0) > 0) {
                $row['effect'] .= ' · Confirmed OT earns extra pay';
            }
            $components = $input['components'];
            $regularMinor = array_sum(array_map(fn (string $key): int => Money::minor($components[$key]), SalaryHistoryService::EARNINGS));
            $basicMinor = Money::minor($components['basic_salary']);
            $basis = $policy['unpaid_basis'] === 'gross' ? $regularMinor : $basicMinor;
            // Explain only basic salary in the daily cell; allowances remain a monthly contribution.
            // Both saved deduction bases include basic. Combine fractions before display rounding.
            $basicNumerator = $basicMinor * 2 * $divisor - $basicMinor * $units * $calendarDays;
            $dailyBasicMinor = Money::divide(abs($basicNumerator), $calendarDays * 2 * $divisor);
            $row['basic_earning'] = Money::decimal($basicNumerator < 0 ? -$dailyBasicMinor : $dailyBasicMinor);
            $row['basic_monthly'] = Money::decimal($basicMinor);
            $row['daily_basic_deduction'] = Money::decimal(Money::divide($basicMinor * $units, 2 * $divisor));
            $row['daily_attendance_deduction'] = Money::decimal(Money::divide($basis * $units, 2 * $divisor));
            $basicSalaryNumerator += $basicMinor;
            $basicLossNumerator += $basicMinor * $units;
            $row['unpaid_units'] = $units;
            $result['days'][] = $row;
            if ($missing) {
                $result['unmarked_days'][] = $row;
            }

            $periodIndex = count($result['rate_periods']) - 1;
            $previousPeriod = $result['rate_periods'][$periodIndex] ?? null;
            if ($previousPeriod && $previousPeriod['components'] === $components
                && Carbon::parse($previousPeriod['to'])->addDay()->toDateString() === $day) {
                $result['rate_periods'][$periodIndex]['to'] = $day;
                $result['rate_periods'][$periodIndex]['days']++;
            } else {
                $result['rate_periods'][] = ['from' => $day, 'to' => $day, 'days' => 1, 'components' => $components,
                    'basic' => $components['basic_salary'],
                    'allowances' => Money::decimal(array_sum(array_map(fn (string $key): int => Money::minor($components[$key]), array_slice(SalaryHistoryService::EARNINGS, 1)))),
                    'deductions' => Money::decimal(array_sum(array_map(fn (string $key): int => Money::minor($components[$key]), SalaryHistoryService::DEDUCTIONS)))];
            }
            $lossNumerator += $basis * $units;
            $key = (string) $basis;
            $groups[$key] ??= ['basis' => Money::decimal($basis), 'dates' => [], 'units' => 0];
            $groups[$key]['dates'][] = $day;
            $groups[$key]['units'] += $units;
        }
        foreach ($groups as $group) {
            $group['unpaid_days'] = $group['units'] / 2;
            $basisMinor = Money::minor($group['basis']);
            $group['daily_rate'] = Money::decimal(Money::divide($basisMinor, $divisor));
            $group['daily_rate_rounded'] = $basisMinor % $divisor !== 0;
            $group['contribution'] = Money::decimal(Money::divide($basisMinor * $group['units'], 2 * $divisor));
            $group['date_ranges'] = $this->dateRanges($group['dates']);
            $result['rate_groups'][] = $group;
        }
        foreach ($otGroups as $group) {
            $group['date_ranges'] = $this->dateRanges($group['dates']);
            $group['contribution'] = Money::decimal(Money::divide(Money::minor($group['rate']) * $group['minutes'], 60));
            $result['ot_groups'][] = $group;
        }
        if ($result['has_ot_details'] && ($result['ot_pay'] === null || Money::divide($otNumerator, 60) !== Money::minor($result['ot_pay']))) {
            $result['warnings'][] = 'Saved overtime pay does not reconcile with its daily inputs. Review this payroll; the saved amount is shown.';
        }
        foreach (array_merge(SalaryHistoryService::EARNINGS, SalaryHistoryService::DEDUCTIONS) as $key) {
            $rates = [];
            $numerator = 0;
            foreach ($inputs as $input) {
                $amount = $input['components'][$key];
                $rates[$amount] = ($rates[$amount] ?? 0) + 1;
                $numerator += Money::minor($amount);
            }
            $saved = $earnings[$key] ?? $deductions[$key] ?? null;
            if ($saved === null || ($numerator === 0 && Money::minor($saved) === 0)) {
                continue;
            }
            $terms = [];
            foreach ($rates as $amount => $days) {
                $terms[] = Money::decimal(Money::minor((string) $amount)).' × '.$days.' days';
            }
            $result['proration'][] = ['label' => self::LABELS[$key], 'terms' => implode(' + ', $terms), 'amount' => $saved];
            if (Money::divide($numerator, $calendarDays) !== Money::minor($saved)) {
                $result['warnings'][] = 'Saved '.$this->label($key).' differs from the recorded calculation inputs. Review this payroll; the saved amount is shown.';
            }
        }
        $result += ['calendar_days' => $calendarDays, 'included_days' => (int) $snapshot['eligible_calendar_days'],
            'full_unpaid_days' => $fullDays, 'half_unpaid_days' => $halfDays, 'unpaid_days' => $fullDays + $halfDays / 2,
            'missing_days' => $missingDays, 'basis_label' => $policy['unpaid_basis'] === 'gross' ? 'Gross earnings' : 'Basic salary',
            'divisor' => $divisor, 'divisor_label' => $policy['unpaid_divisor'] === 'fixed_30' ? 'Fixed 30-day divisor' : 'Calendar days in this month'];
        if ($attendanceDeduction === null || Money::divide($lossNumerator, 2 * $divisor) !== $attendanceDeduction) {
            $result['warnings'][] = 'The saved attendance deduction cannot be reconciled with the recorded daily inputs. Review this payroll; the saved amount is shown.';
        }
        if ($inputs->count() !== $result['included_days']) {
            $result['warnings'][] = 'The included-day count differs from the saved daily records. Review this payroll.';
        }
        $earningSum = array_sum(array_map(fn (array $line): int => Money::minor($line['amount']), $result['earnings']));
        $deductionSum = array_sum(array_map(fn (array $line): int => Money::minor($line['amount']), $result['deduction_lines']));
        if ($earningSum !== $gross || $deductionSum !== $totalDeductions || $gross - $totalDeductions !== Money::minor($slip->net_salary)) {
            $result['warnings'][] = 'Saved earnings, deductions and net payable do not reconcile. Review this payroll; saved amounts have not been changed.';
        }

        // Attribute the saved absence loss without changing pay or distributing one-time adjustments.
        // Keep the aggregate-rounded loss authoritative; its remainder belongs to allowances in gross mode.
        $canExplainBasic = $attendanceDeduction !== null
            && array_diff(SalaryHistoryService::EARNINGS, array_keys($earnings)) === []
            && $inputs->count() === $result['included_days']
            && Money::divide($basicSalaryNumerator, $calendarDays) === Money::minor($earnings['basic_salary'])
            && Money::divide($lossNumerator, 2 * $divisor) === $attendanceDeduction;
        if ($canExplainBasic) {
            $basicLoss = Money::divide($basicLossNumerator, 2 * $divisor);
            $earnedBasic = Money::minor($earnings['basic_salary']) - $basicLoss;
            $allowances = array_sum(array_map(fn (string $key): int => Money::minor($earnings[$key]), array_slice(SalaryHistoryService::EARNINGS, 1)));
            $allowanceLoss = $attendanceDeduction - $basicLoss;
            $earnedAllowances = $allowances - $allowanceLoss;
            $extraEarnings = $earnings['period_adjustment'] ?? null;
            $otPay = $result['ot_pay'];
            $canReconcileNet = $extraEarnings !== null && $otPay !== null
                && $earnedBasic + $earnedAllowances + Money::minor($otPay) + Money::minor($extraEarnings) === $gross - $attendanceDeduction
                && $gross - $totalDeductions === Money::minor($slip->net_salary)
                && $deductionSum === $totalDeductions;
            $result['daily_basic_total'] = Money::decimal($earnedBasic);
            $result['daily_salary_summary'] = [
                'basic_deduction' => Money::decimal($basicLoss),
                'monthly_allowances' => Money::decimal($allowances),
                'allowance_deduction' => Money::decimal($allowanceLoss),
                'earned_allowances' => Money::decimal($earnedAllowances),
                'extra_earnings' => $extraEarnings, 'can_reconcile_net' => $canReconcileNet,
            ];
        }

        $result['warnings'] = array_values(array_unique($result['warnings']));

        return $result;
    }

    private function lines(array $amounts, bool $earnings): array
    {
        $lines = [];
        foreach ($amounts as $key => $amount) {
            if (in_array($key, ['unpaid_days', 'absent_days', 'half_days'], true)
                || (! $earnings && isset($amounts['total_unpaid_deduction']) && in_array($key, ['absent_deduction', 'half_day_deduction'], true))) {
                continue;
            }
            $lines[] = ['label' => $key === 'period_adjustment' ? ($earnings ? 'One-time extra earnings' : 'One-time extra deductions') : $this->label($key), 'amount' => $amount];
        }

        return $lines;
    }

    private function dateRanges(array $dates): string
    {
        $ranges = [];
        $start = $end = null;
        foreach ($dates as $date) {
            if ($end !== null && Carbon::parse($end)->addDay()->toDateString() !== $date) {
                $ranges[] = Carbon::parse($start)->format('d M').' – '.Carbon::parse($end)->format('d M');
                $start = null;
            }
            $start ??= $date;
            $end = $date;
        }
        if ($start !== null) {
            $ranges[] = Carbon::parse($start)->format('d M').' – '.Carbon::parse($end)->format('d M');
        }

        return implode(', ', $ranges);
    }

    private function label(string $key): string
    {
        if ($key === 'deductions_detail_unavailable') {
            return 'Deductions (detail unavailable)';
        }

        return self::LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }
}
