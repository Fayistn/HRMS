<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Attendance;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\SalarySlip;
use App\Models\Tenant\SalaryStructure;
use App\Models\Tenant\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PayrollService
{
    public function updateSalaryStructure(Employee $employee, array $data): SalaryStructure
    {
        return resolve(SalaryHistoryService::class)->save($employee, $data);
    }

    public function generateMonthlyPayroll(int $month, int $year, Employee|User $processor): Payroll
    {
        return DB::connection('tenant')->transaction(function () use ($month, $year, $processor): Payroll {
            $settings = resolve(PayrollPeriodGuard::class)->lock();
            $payroll = Payroll::withTrashed()->where('month', $month)->where('year', $year)->lockForUpdate()->first();
            if ($payroll && $payroll->status !== 'draft') {
                throw new InvalidArgumentException('Approved or paid payroll cannot be regenerated, including archived batches.');
            }
            $result = resolve(PayrollCalculator::class)->calculate($month, $year, $settings);
            $gross = $deductions = $net = 0;
            foreach ($result['slips'] as $slip) {
                $gross += Money::minor($slip['basic_salary']) + Money::minor($slip['total_allowances']);
                $deductions += Money::minor($slip['total_deductions']);
                $net += Money::minor($slip['net_salary']);
            }
            $payroll ??= new Payroll(['month' => $month, 'year' => $year]);
            if ($payroll->trashed()) {
                $payroll->restore();
            }
            $payroll->fill(['total_employees' => count($result['slips']), 'total_gross' => Money::decimal($gross),
                'total_deductions' => Money::decimal($deductions), 'total_net' => Money::decimal($net), 'status' => 'draft',
                'processed_by' => $processor instanceof Employee ? $processor->id : $processor->employee_id, 'processed_at' => now(), 'prepared_by_user_id' => $processor instanceof User ? $processor->id : auth()->id(),
                'policy_snapshot' => $result['policy'], 'review_issues' => $result['issues'], 'input_fingerprint' => $result['fingerprint']])->save();
            $payroll->salarySlips()->delete();
            foreach ($result['slips'] as $data) {
                $slip = SalarySlip::withTrashed()->firstOrNew(['payroll_id' => $payroll->id, 'employee_id' => $data['employee_id']]);
                if ($slip->exists && $slip->trashed()) {
                    $slip->restore();
                }
                $slip->fill($data + ['payment_status' => 'unpaid', 'payment_date' => null])->save();
            }
            resolve(AuditService::class)->log('payroll.generated', null, ['payroll_id' => $payroll->id, 'fingerprint' => $result['fingerprint'], 'employees' => count($result['slips'])]);

            return $payroll->fresh(['salarySlips.employee.department']);
        });
    }

    public function approvePayroll(Payroll $payroll, Employee|User $approver): Payroll
    {
        return DB::connection('tenant')->transaction(function () use ($payroll, $approver): Payroll {
            $settings = resolve(PayrollPeriodGuard::class)->lock();
            $payroll = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);
            if ($payroll->status !== 'draft') {
                throw new InvalidArgumentException('Only draft payroll can be approved.');
            }
            if (! $settings->reviewed_at) {
                throw new InvalidArgumentException('Review and confirm the company payroll settings before approval.');
            }
            $result = resolve(PayrollCalculator::class)->calculate($payroll->month, $payroll->year, $settings);
            if ($result['issues']) {
                throw new InvalidArgumentException('Resolve payroll review issues: '.implode(' ', array_slice($result['issues'], 0, 3)));
            }
            if (! $payroll->input_fingerprint || ! hash_equals($payroll->input_fingerprint, $result['fingerprint'])) {
                throw new InvalidArgumentException('Payroll inputs changed after calculation. Regenerate and review this draft before approval.');
            }
            $slips = $payroll->salarySlips()->get();
            $total = $slips->sum(fn ($slip) => Money::minor($slip->net_salary));
            if ($slips->count() !== $payroll->total_employees || $total !== Money::minor($payroll->total_net)) {
                throw new InvalidArgumentException('Batch totals do not reconcile with payslips. Regenerate the draft.');
            }
            $payroll->update(['status' => 'approved', 'approved_by_user_id' => $approver instanceof User ? $approver->id : auth()->id(), 'approved_at' => now()]);
            $start = Carbon::create($payroll->year, $payroll->month, 1)->startOfDay();
            Attendance::whereIn('employee_id', $slips->pluck('employee_id'))->whereDate('date', '>=', $start->toDateString())->whereDate('date', '<=', $start->copy()->endOfMonth()->toDateString())
                ->update(['is_finalized' => true, 'finalized_at' => now(), 'finalized_by' => auth()->id()]);
            resolve(AuditService::class)->log('payroll.approved', null, ['payroll_id' => $payroll->id, 'approver_user_id' => $approver instanceof User ? $approver->id : auth()->id(), 'approver_employee_id' => $approver instanceof Employee ? $approver->id : $approver->employee_id]);

            return $payroll->fresh();
        });
    }

    public function markPayrollAsPaid(Payroll $payroll): Payroll
    {
        return DB::connection('tenant')->transaction(function () use ($payroll): Payroll {
            resolve(PayrollPeriodGuard::class)->lock();
            $payroll = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);
            if ($payroll->status !== 'approved') {
                throw new InvalidArgumentException('Only approved payroll can be marked paid.');
            }
            $payroll->update(['status' => 'paid', 'paid_by_user_id' => auth()->id(), 'paid_at' => now()]);
            $payroll->salarySlips()->update(['payment_status' => 'paid', 'payment_date' => now()->toDateString()]);
            resolve(AuditService::class)->log('payroll.paid', null, ['payroll_id' => $payroll->id]);

            return $payroll->fresh();
        });
    }

    public function deleteDraft(Payroll $payroll): void
    {
        DB::connection('tenant')->transaction(function () use ($payroll): void {
            resolve(PayrollPeriodGuard::class)->lock();
            $payroll = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);
            if ($payroll->status !== 'draft') {
                throw new InvalidArgumentException('Only draft payroll can be deleted.');
            }
            $payroll->salarySlips()->delete();
            $payroll->delete();
            resolve(AuditService::class)->log('payroll.draft_deleted', null, ['payroll_id' => $payroll->id]);
        });
    }

    public function getEmployeeSalarySlips(Employee $employee): Collection
    {
        return SalarySlip::with('payroll')->where('employee_id', $employee->id)
            ->whereHas('payroll', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->latest('id')->get();
    }
}
