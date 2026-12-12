<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\Employee;
use App\Models\Tenant\EmployeeWorkSchedule;
use App\Models\Tenant\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class WorkScheduleService
{
    public function __construct(private readonly AuditService $auditService) {}

    /** @param array<string, mixed> $data */
    public function save(?WorkSchedule $schedule, array $data): WorkSchedule
    {
        $data = $this->calculateScheduleMinutes($data);

        return DB::transaction(function () use ($schedule, $data): WorkSchedule {
            resolve(PayrollPeriodGuard::class)->lock();
            $schedule ??= new WorkSchedule;
            $oldValues = $schedule->exists ? $schedule->toArray() : null;

            if ((bool) $data['is_default']) {
                WorkSchedule::query()->whereKeyNot($schedule->id)->update(['is_default' => false]);
            }

            $schedule->fill($data);
            $schedule->save();
            $this->auditService->log(
                $oldValues ? 'attendance.schedule_update' : 'attendance.schedule_create',
                $oldValues,
                $schedule->fresh()->toArray()
            );

            return $schedule->fresh();
        });
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function calculateScheduleMinutes(array $data): array
    {
        [$startHour, $startMinute] = array_map('intval', explode(':', $data['shift_start']));
        [$endHour, $endMinute] = array_map('intval', explode(':', $data['shift_end']));
        $shiftMinutes = ($endHour * 60 + $endMinute) - ($startHour * 60 + $startMinute);
        $data['ends_next_day'] = filter_var($data['ends_next_day'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($data['ends_next_day']) {
            $shiftMinutes += 1440;
        }

        if ($shiftMinutes <= 0 || $shiftMinutes > 1440) {
            throw ValidationException::withMessages([
                'shift_end' => 'Check the end time and Ends next day option. A shift must be longer than zero and no longer than 24 hours.',
            ]);
        }

        if ($data['unpaid_break_minutes'] >= $shiftMinutes) {
            throw ValidationException::withMessages([
                'unpaid_break_minutes' => 'Unpaid break must be shorter than the shift.',
            ]);
        }

        $data['standard_day_minutes'] = $shiftMinutes - (int) $data['unpaid_break_minutes'];
        // Existing integrations that submit a limit without a mode retain that limit.
        $mode = $data['half_day_mode'] ?? (isset($data['half_day_minutes']) ? 'custom' : 'auto');
        $data['half_day_minutes'] = $mode === 'auto'
            ? intdiv($data['standard_day_minutes'] + 1, 2)
            : (int) $data['half_day_minutes'];

        if ($data['half_day_minutes'] < 1 || $data['half_day_minutes'] >= $data['standard_day_minutes']) {
            throw ValidationException::withMessages([
                'half_day_minutes' => 'Half-day limit must be at least 1 minute and shorter than the standard day.',
            ]);
        }

        $overtimeMode = $data['overtime_mode'] ?? (isset($data['overtime_after_minutes']) ? 'custom' : 'auto');
        $data['overtime_after_minutes'] = $overtimeMode === 'auto'
            ? $data['standard_day_minutes']
            : (int) ($data['overtime_after_minutes'] ?? 0);

        if ($data['overtime_after_minutes'] < 1 || $data['overtime_after_minutes'] > 1440) {
            throw ValidationException::withMessages([
                'overtime_after_minutes' => 'Overtime limit must be between 1 and 1440 minutes.',
            ]);
        }

        unset($data['half_day_mode'], $data['overtime_mode']);

        return $data;
    }

    /** @param array<string, mixed> $data */
    public function assign(array $data): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($data): EmployeeWorkSchedule {
            resolve(PayrollPeriodGuard::class)->lock();
            $this->assertValidAssignment($data);
            $this->assertAssignmentPeriodsOpen((int) $data['employee_id'], [[$data['effective_from'], $data['effective_to'] ?? '9999-12-31']]);

            $assignment = EmployeeWorkSchedule::create($data);
            $this->auditService->log('attendance.schedule_assign', null, $assignment->toArray());

            return $assignment;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateAssignment(EmployeeWorkSchedule $assignment, array $data): EmployeeWorkSchedule
    {
        return DB::transaction(function () use ($assignment, $data): EmployeeWorkSchedule {
            resolve(PayrollPeriodGuard::class)->lock();
            $assignment = EmployeeWorkSchedule::query()->lockForUpdate()->findOrFail($assignment->id);
            // Assignment edits cannot transfer a record to another employee.
            $data['employee_id'] = $assignment->employee_id;
            $data['effective_to'] = $data['effective_to'] ?? null;
            $oldValues = $assignment->toArray();
            $oldRange = [$assignment->effective_from->toDateString(), $assignment->effective_to?->toDateString() ?? '9999-12-31'];
            $assignment->fill($data);
            if (! $assignment->isDirty(['work_schedule_id', 'effective_from', 'effective_to'])) {
                return $assignment;
            }

            $this->assertValidAssignment($data, $assignment->id, (int) $oldValues['work_schedule_id']);
            $newRange = [$data['effective_from'], $data['effective_to'] ?? '9999-12-31'];
            $changedRanges = (int) $oldValues['work_schedule_id'] !== (int) $data['work_schedule_id']
                ? [$oldRange, $newRange]
                : [...$this->subtractDateRange($oldRange, $newRange), ...$this->subtractDateRange($newRange, $oldRange)];
            $this->assertAssignmentPeriodsOpen($assignment->employee_id, $changedRanges);
            $assignment->save();
            $this->auditService->log('attendance.schedule_assignment_update', $oldValues, $assignment->fresh()->toArray());

            return $assignment->fresh();
        });
    }

    /** @param array<string, mixed> $data */
    private function assertValidAssignment(array $data, ?int $exceptId = null, ?int $currentScheduleId = null): void
    {
        Employee::query()->findOrFail($data['employee_id']);
        $schedule = WorkSchedule::query()->findOrFail($data['work_schedule_id']);
        if (! $schedule->is_active && $schedule->id !== $currentScheduleId) {
            throw new InvalidArgumentException('Choose an active work schedule.');
        }

        $overlap = EmployeeWorkSchedule::query()
            ->where('employee_id', $data['employee_id'])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereDate('effective_from', '<=', $data['effective_to'] ?? '9999-12-31')
            ->where(function ($query) use ($data): void {
                $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $data['effective_from']);
            })
            ->exists();
        if ($overlap) {
            throw new InvalidArgumentException('This employee already has a schedule assignment overlapping the selected dates.');
        }
    }

    public function removeAssignment(EmployeeWorkSchedule $assignment): void
    {
        DB::transaction(function () use ($assignment): void {
            resolve(PayrollPeriodGuard::class)->lock();
            $assignment = EmployeeWorkSchedule::query()->lockForUpdate()->findOrFail($assignment->id);
            $start = $assignment->effective_from->toDateString();
            $end = $assignment->effective_to?->toDateString() ?? '9999-12-31';
            if ($start <= now()->toDateString()) {
                throw new InvalidArgumentException('This assignment has already started. Use Edit to set an end date.');
            }

            $this->assertAssignmentPeriodsOpen($assignment->employee_id, [[$start, $end]]);
            if (Attendance::withTrashed()->where('employee_id', $assignment->employee_id)
                ->whereDate('date', '>=', $start)->whereDate('date', '<=', $end)->exists()) {
                throw new InvalidArgumentException('Attendance has already been recorded for this employee within the assignment dates. This assignment cannot be removed.');
            }

            $oldValues = $assignment->toArray();
            $assignment->delete();
            $this->auditService->log('attendance.schedule_assignment_remove', $oldValues, $assignment->toArray());
        });
    }

    /** @param list<array{0: string, 1: string}> $ranges */
    private function assertAssignmentPeriodsOpen(int $employeeId, array $ranges): void
    {
        foreach ($ranges as [$start, $end]) {
            resolve(PayrollPeriodGuard::class)->assertOpen($start, $end);
            if (Attendance::withTrashed()->where('employee_id', $employeeId)
                ->where('is_finalized', true)->whereDate('date', '>=', $start)->whereDate('date', '<=', $end)->exists()) {
                throw new InvalidArgumentException('This change affects finalized attendance. Choose dates outside the finalized period.');
            }
        }
    }

    /** @param array{0: string, 1: string} $range
     * @param  array{0: string, 1: string}  $exclude
     * @return list<array{0: string, 1: string}>
     */
    private function subtractDateRange(array $range, array $exclude): array
    {
        [$start, $end] = $range;
        [$excludeStart, $excludeEnd] = $exclude;
        if ($end < $excludeStart || $start > $excludeEnd) {
            return [$range];
        }

        $remaining = [];
        if ($start < $excludeStart) {
            $remaining[] = [$start, Carbon::parse($excludeStart)->subDay()->toDateString()];
        }
        if ($end > $excludeEnd) {
            $remaining[] = [Carbon::parse($excludeEnd)->addDay()->toDateString(), $end];
        }

        return $remaining;
    }
}
