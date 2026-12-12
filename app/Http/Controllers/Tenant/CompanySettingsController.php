<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveBalance;
use App\Models\Tenant\LeaveType;
use App\Services\Tenant\AuditService;
use App\Services\Tenant\PayrollPeriodGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CompanySettingsController extends Controller
{
    public function updateDisplay(Request $request): RedirectResponse
    {
        $data = $request->validate(['time_format' => ['required', 'string', 'in:12,24']]);
        DB::connection('tenant')->transaction(function () use ($data): void {
            $settings = CompanySetting::query()->lockForUpdate()->findOrFail(1);
            $old = $settings->only('time_format');
            if ($settings->time_format === $data['time_format']) {
                return;
            }
            $settings->update($data);
            resolve(AuditService::class)->log('settings.time_format_updated', $old, $settings->fresh()->only('time_format'));
        });

        return back()->with('success', 'Time format saved. Attendance and payroll calculations are unchanged.');
    }

    public function index(): View
    {
        return view('tenant.settings.v1', ['settings' => CompanySetting::findOrFail(1), 'leaveTypes' => LeaveType::all(), 'employees' => Employee::orderBy('first_name')->get()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'unpaid_basis' => 'required|in:basic,gross', 'unpaid_divisor' => 'required|in:calendar,fixed_30',
            'leave_counting' => 'required|in:calendar,working', 'holidays' => 'nullable|string|max:5000', 'reviewed' => 'accepted',
        ]);
        $holidays = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $data['holidays'] ?? '')))));
        sort($holidays);
        validator(['dates' => $holidays], ['dates' => 'array|max:100', 'dates.*' => 'date_format:Y-m-d'])->validate();
        DB::connection('tenant')->transaction(function () use ($data, $holidays): void {
            $settings = resolve(PayrollPeriodGuard::class)->lock();
            $old = $settings->toArray();
            $policy = $settings->payroll_policy;
            $policy['unpaid_basis'] = $data['unpaid_basis'];
            $policy['unpaid_divisor'] = $data['unpaid_divisor'];
            unset($policy['overtime_monthly_hours']);
            $settings->update(['payroll_policy' => $policy, 'holidays' => $holidays, 'leave_counting' => $data['leave_counting'], 'reviewed_at' => now(), 'reviewed_by' => auth()->id()]);
            resolve(AuditService::class)->log('settings.payroll_reviewed', $old, $settings->fresh()->toArray());
        });

        return back()->with('success', 'Company settings saved. Regenerate any existing payroll drafts before approval.');
    }

    public function leavePolicy(Request $request, LeaveType $leaveType): RedirectResponse
    {
        $data = $request->validate(['days_per_year' => 'required|integer|between:0,366', 'is_paid' => 'required|boolean', 'requires_proof' => 'required|boolean']);
        if ($leaveType->requests()->whereIn('status', ['pending', 'approved'])->exists() && (bool) $data['is_paid'] !== $leaveType->is_paid) {
            return back()->with('error', 'Paid/unpaid classification cannot change after use. Preserve this category and request a separately reviewed policy change.');
        }
        DB::connection('tenant')->transaction(function () use ($leaveType, $data): void {
            resolve(PayrollPeriodGuard::class)->lock();
            $old = $leaveType->toArray();
            $leaveType->update($data);
            // Preserve already allocated balances; new years use the updated entitlement.
            resolve(AuditService::class)->log('leave.policy_updated', $old, $leaveType->fresh()->toArray());
            CompanySetting::findOrFail(1)->update(['reviewed_at' => null, 'reviewed_by' => null]);
        });

        return back()->with('success', 'Leave policy saved for new allocations. Existing balances were preserved. Review company settings again.');
    }

    public function openingBalance(Request $request): RedirectResponse
    {
        $data = $request->validate(['employee_id' => 'required|exists:tenant.employees,id', 'leave_type_id' => 'required|exists:tenant.leave_types,id',
            'year' => 'required|integer|between:2020,2100', 'allocated_days' => 'required|integer|between:0,730', 'opening_used_days' => 'required|integer|between:0,730', 'reason' => 'required|string|min:10|max:500']);
        try {
            DB::connection('tenant')->transaction(function () use ($data): void {
                resolve(PayrollPeriodGuard::class)->lock();
                $balance = LeaveBalance::firstOrCreate(array_intersect_key($data, array_flip(['employee_id', 'leave_type_id', 'year'])), ['allocated_days' => 0, 'used_days' => 0, 'pending_days' => 0]);
                $old = $balance->toArray();
                $used = $balance->used_days - ($balance->opening_used_days ?? 0) + $data['opening_used_days'];
                if ($data['allocated_days'] < $used + $balance->pending_days) {
                    throw new \InvalidArgumentException('Allocation must cover opening usage, approved leave and pending requests.');
                }
                $balance->forceFill(['allocated_days' => $data['allocated_days'], 'used_days' => $used, 'opening_used_days' => $data['opening_used_days']])->save();
                resolve(AuditService::class)->log('leave.opening_balance', $old, $balance->toArray() + ['reason' => $data['reason']]);
            });
        } catch (\InvalidArgumentException $error) {
            return back()->with('error', $error->getMessage());
        }

        return back()->with('success', 'Opening balance saved. Approved and pending requests were preserved.');
    }
}
