<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\SalaryRevision;
use Illuminate\Support\Collection;

/** Explains saved changes without treating a complete package as one independently active event. */
class SalaryChangeHistoryService
{
    private const FIELDS = [
        'basic_salary' => ['Basic salary', 'Salary'],
        'housing_allowance' => ['Housing allowance', 'Allowances'],
        'transport_allowance' => ['Transport allowance', 'Allowances'],
        'medical_allowance' => ['Medical allowance', 'Allowances'],
        'other_allowances' => ['Other allowances', 'Allowances'],
        'tax_deduction' => ['Income tax / TDS', 'Deductions'],
        'provident_fund_pension' => ['Pension / social security', 'Deductions'],
        'other_deductions' => ['Other deductions', 'Deductions'],
    ];

    public function describe(Collection $revisions): array
    {
        $history = [];
        foreach ($revisions->groupBy('employee_id') as $employeeRevisions) {
            $saved = collect();
            foreach ($employeeRevisions->sortBy('id') as $revision) {
                // Use only packages already recorded when this entry was saved.
                // A subsequently saved backdated entry must not rewrite this comparison.
                $previous = $saved
                    ->filter(fn (SalaryRevision $item) => $item->effective_from <= $revision->effective_from)
                    ->sortBy([['effective_from', 'desc'], ['id', 'desc']])->first();
                $changes = [];
                foreach (self::FIELDS as $key => [$label, $category]) {
                    $after = Money::minor($revision->components[$key] ?? '0');
                    $before = $previous ? Money::minor($previous->components[$key] ?? '0') : null;
                    if ($before === $after || ($previous === null && $after === 0 && $key !== 'basic_salary')) {
                        continue;
                    }
                    $changes[] = [
                        'field' => $key, 'label' => $label, 'category' => $category, 'kind' => 'money',
                        'before' => $before === null ? null : Money::decimal($before),
                        'after' => Money::decimal($after),
                    ];
                }
                $beforeOt = $previous ? $this->overtimePolicy($previous->overtime_policy) : null;
                $afterOt = $this->overtimePolicy($revision->overtime_policy);
                if (($previous !== null && $beforeOt !== $afterOt) || ($previous === null && $afterOt['enabled'])) {
                    $changes[] = ['field' => 'overtime_policy', 'label' => 'Overtime', 'category' => 'Overtime',
                        'kind' => 'overtime', 'before' => $beforeOt, 'after' => $afterOt];
                }
                $categories = array_values(array_unique(array_column($changes, 'category')));
                $history[$revision->id] = [
                    'compared_with_id' => $previous?->id,
                    'categories' => $previous === null ? ['Package recorded'] : ($categories ?: ['No value changes']),
                    'changes' => $changes,
                ];
                $saved->push($revision);
            }
        }

        return $history;
    }

    /** Compare saved rules, without recalculating historical rates from today's settings. */
    private function overtimePolicy(?array $policy): array
    {
        if (! ($policy['enabled'] ?? false)) {
            return ['enabled' => false];
        }
        if (($policy['rate_method'] ?? 'fixed') === 'fixed') {
            return ['enabled' => true, 'rate_method' => 'fixed', 'hourly_rate' => $this->decimal($policy['hourly_rate'] ?? null)];
        }

        $result = ['enabled' => true, 'rate_method' => 'percentage',
            'rate_basis' => $policy['rate_basis'] ?? 'saved_hours',
            'percentage' => $this->decimal($policy['percentage'] ?? null)];
        if ($result['rate_basis'] !== 'calendar_schedule') {
            foreach (['base_monthly_hours', 'basic_monthly_salary', 'basic_hourly_rate', 'hourly_rate'] as $key) {
                $result[$key] = $this->decimal($policy[$key] ?? null);
            }
        }

        return $result;
    }

    private function decimal(mixed $value): ?string
    {
        return $value === null ? null : Money::decimal(Money::minor($value));
    }
}
