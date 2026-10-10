<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Payroll;
use Carbon\Carbon;
use InvalidArgumentException;

class PayrollPeriodGuard
{
    /** Call inside a tenant transaction: serializes payroll and its input mutations. */
    public function lock(): CompanySetting
    {
        return CompanySetting::query()->lockForUpdate()->findOrFail(1);
    }

    public function assertOpen(string $start, ?string $end = null): void
    {
        $this->lock();
        foreach (Payroll::withTrashed()->whereIn('status', ['approved', 'paid'])->get() as $payroll) {
            $period = Carbon::create($payroll->year, $payroll->month, 1)->startOfDay();
            if ($period->copy()->endOfMonth()->toDateString() >= $start && $period->toDateString() <= ($end ?? $start)) {
                throw new InvalidArgumentException('This change affects locked payroll for '.$payroll->formatted_period.'. Record a reviewed adjustment in an open period instead.');
            }
        }
    }
}
