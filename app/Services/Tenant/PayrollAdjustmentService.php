<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Employee;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\PayrollAdjustment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PayrollAdjustmentService
{
    public function __construct(private PayrollService $payrollService) {}

    public function create(Payroll $payroll, array $data): void
    {
        DB::connection('tenant')->transaction(function () use ($payroll, $data): void {
            $draft = $this->lockDraft($payroll);
            $this->assertEmployeeInDraft($draft, (int) $data['employee_id']);
            $adjustment = $draft->adjustments()->create($this->values($data) + ['created_by' => auth()->id()]);
            resolve(AuditService::class)->log('payroll.adjustment_added', null, $adjustment->toArray());
            $this->recalculate($draft, $adjustment->employee_id);
        });
    }

    public function update(Payroll $payroll, PayrollAdjustment $adjustment, array $data): void
    {
        DB::connection('tenant')->transaction(function () use ($payroll, $adjustment, $data): void {
            $draft = $this->lockDraft($payroll);
            $saved = $draft->adjustments()->lockForUpdate()->findOrFail($adjustment->id);
            $this->assertEmployeeInDraft($draft, (int) $data['employee_id']);
            $oldValues = $saved->toArray();
            $saved->fill($this->values($data));
            if (! $saved->isDirty()) {
                $this->recalculate($draft, $saved->employee_id);

                return;
            }
            $saved->save();
            resolve(AuditService::class)->log('payroll.adjustment_updated', $oldValues, $saved->fresh()->toArray());
            $this->recalculate($draft, $saved->employee_id);
        });
    }

    public function remove(Payroll $payroll, PayrollAdjustment $adjustment): void
    {
        DB::connection('tenant')->transaction(function () use ($payroll, $adjustment): void {
            $draft = $this->lockDraft($payroll);
            $saved = $draft->adjustments()->lockForUpdate()->findOrFail($adjustment->id);
            $oldValues = $saved->toArray();
            $saved->delete();
            resolve(AuditService::class)->log('payroll.adjustment_removed', $oldValues, $saved->toArray());
            $this->recalculate($draft);
        });
    }

    private function lockDraft(Payroll $payroll): Payroll
    {
        // Share the lock used by approval and payroll input changes to avoid racing approval.
        resolve(PayrollPeriodGuard::class)->lock();
        $draft = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);
        if ($draft->status !== 'draft') {
            throw new InvalidArgumentException('Adjustments can only be changed while payroll is Draft. Approved and paid payroll are locked.');
        }

        return $draft;
    }

    private function assertEmployeeInDraft(Payroll $payroll, int $employeeId): void
    {
        if (! $payroll->salarySlips()->where('employee_id', $employeeId)->exists()) {
            throw new InvalidArgumentException('Choose an employee included in this draft payroll.');
        }
    }

    private function values(array $data): array
    {
        return [
            'employee_id' => (int) $data['employee_id'],
            'kind' => $data['kind'],
            'amount' => Money::decimal(Money::minor($data['amount'])),
            'reason' => $data['reason'],
        ];
    }

    private function processor(): Employee
    {
        $employee = auth()->user()?->employee;
        if (! $employee) {
            throw new InvalidArgumentException('Your account must be linked to an employee.');
        }

        return $employee;
    }

    private function recalculate(Payroll $payroll, ?int $employeeId = null): void
    {
        $updated = $this->payrollService->generateMonthlyPayroll($payroll->month, $payroll->year, $this->processor());
        if ($employeeId !== null && ! $updated->salarySlips()->where('employee_id', $employeeId)->exists()) {
            throw new InvalidArgumentException('This employee is no longer eligible for the payroll period. Recalculate the draft and choose an eligible employee.');
        }
    }
}
