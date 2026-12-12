<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\EmployeeWorkSchedule;
use App\Models\Tenant\WorkSchedule;
use App\Services\TenantService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class CompanyCalendar
{
    private ?Collection $assignments = null;

    private ?WorkSchedule $defaultSchedule = null;

    public function preload(array $employeeIds, string $start, string $end): void
    {
        $this->assignments = EmployeeWorkSchedule::with('workSchedule')->whereIn('employee_id', $employeeIds)
            ->whereDate('effective_from', '<=', $end)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start))
            ->orderByDesc('effective_from')->orderByDesc('id')->get();
        $this->defaultSchedule = WorkSchedule::where('is_active', true)->where('is_default', true)->first();
    }

    public function scheduleFor(int $employeeId, string $date): ?WorkSchedule
    {
        $assignment = $this->assignments !== null
            ? $this->assignments->first(fn ($row) => $row->employee_id === $employeeId
                && $row->effective_from->toDateString() <= $date
                && (! $row->effective_to || $row->effective_to->toDateString() >= $date))
            : EmployeeWorkSchedule::with('workSchedule')->where('employee_id', $employeeId)
                ->whereDate('effective_from', '<=', $date)
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
                ->orderByDesc('effective_from')->orderByDesc('id')->first();
        if ($assignment?->workSchedule?->is_active) {
            return $assignment->workSchedule;
        }

        return $this->assignments !== null ? $this->defaultSchedule
            : WorkSchedule::where('is_active', true)->where('is_default', true)->first();
    }

    public function context(int $employeeId, string $date, CompanySetting $settings): array
    {
        $schedule = $this->scheduleFor($employeeId, $date);
        $days = $schedule?->working_days ?? ($settings->payroll_policy['working_days'] ?? [1, 2, 3, 4, 5]);
        $holiday = in_array($date, $settings->holidays ?? [], true);
        $working = ! $holiday && in_array(Carbon::parse($date)->isoWeekday(), $days, true);
        $tenant = request()->attributes->get('tenant') ?? resolve(TenantService::class)->getTenant();

        return ['is_working_day' => $working, 'day_type' => $holiday ? 'Company holiday' : ($working ? 'Working day' : 'Scheduled day off'),
            'schedule_id' => $schedule?->id, 'overtime_after_minutes' => $schedule?->overtime_after_minutes,
            'schedule_rules' => $schedule ? [...($schedule->ends_next_day ? ['ends_next_day' => true] : []), ...$schedule->only(['shift_start', 'shift_end', 'working_days', 'grace_minutes', 'unpaid_break_minutes', 'standard_day_minutes', 'half_day_minutes', 'overtime_after_minutes', 'timezone'])] : null,
            'timezone' => $schedule?->timezone ?: ($tenant?->timezone ?: config('app.timezone'))];
    }

    public function isWorkingDay(int $employeeId, string $date, CompanySetting $settings): bool
    {
        return $this->context($employeeId, $date, $settings)['is_working_day'];
    }

    public function leaveDates(int $employeeId, string $start, string $end): array
    {
        $settings = CompanySetting::findOrFail(1);
        $dates = [];
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $day = $date->toDateString();
            if ($settings->leave_counting === 'calendar' || $this->isWorkingDay($employeeId, $day, $settings)) {
                $dates[] = $day;
            }
        }

        return $dates;
    }
}
