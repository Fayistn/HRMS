<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveBalance;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\LeaveType;
use Carbon\CarbonPeriod;
use InvalidArgumentException;

class LeaveLedger
{
    public function dates(LeaveRequest $leave): array
    {
        return $leave->chargeable_dates ?? array_map(fn ($date) => $date->toDateString(), iterator_to_array(CarbonPeriod::create($leave->start_date, $leave->end_date)));
    }

    public function move(Employee $employee, LeaveType $type, array $dates, string $action): void
    {
        if (! $type->is_paid) {
            return;
        }
        $years = [];
        foreach ($dates as $date) {
            $year = (int) substr($date, 0, 4);
            $years[$year] = ($years[$year] ?? 0) + 1;
        }
        ksort($years);
        foreach ($years as $year => $days) {
            $balance = LeaveBalance::firstOrCreate(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year],
                ['allocated_days' => $type->days_per_year, 'used_days' => 0, 'pending_days' => 0]);
            $balance = LeaveBalance::query()->lockForUpdate()->findOrFail($balance->id);
            if ($action === 'reserve') {
                if ($balance->remaining_days < $days) {
                    throw new InvalidArgumentException("Insufficient leave balance for {$year}.");
                }
                $balance->increment('pending_days', $days);
            } elseif ($action === 'approve') {
                $balance->decrement('pending_days', min($balance->pending_days, $days));
                $balance->increment('used_days', $days);
            } elseif ($action === 'release') {
                $balance->decrement('pending_days', min($balance->pending_days, $days));
            } elseif ($action === 'cancel_approved') {
                $balance->decrement('used_days', min($balance->used_days, $days));
            }
        }
    }
}
