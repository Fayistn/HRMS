<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\UpdateSalaryStructureRequest;
use App\Models\Tenant\Branch;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Department;
use App\Models\Tenant\Employee;
use App\Models\Tenant\SalaryRevision;
use App\Services\Tenant\CompanyCalendar;
use App\Services\Tenant\OvertimeRate;
use App\Services\Tenant\PayrollService;
use App\Services\Tenant\SalaryChangeHistoryService;
use App\Services\Tenant\SalaryHistoryService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SalaryStructureController extends Controller
{
    public function __construct(
        protected PayrollService $payrollService
    ) {}

    /**
     * Display salary structures matrix for all employees.
     */
    public function index(Request $request): View
    {
        $request->validate(['employee_id' => ['nullable', 'integer', 'exists:tenant.employees,id']]);
        $query = Employee::with(['branch', 'department', 'designation', 'salaryStructure'])
            ->where('employment_status', 'active');

        if ($request->filled('employee_id')) {
            $query->whereKey((int) $request->input('employee_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->input('department_id'));
        }

        if ($request->filled('search')) {
            $search = '%'.$request->input('search').'%';
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', $search)
                    ->orWhere('last_name', 'like', $search)
                    ->orWhere('employee_code', 'like', $search);
            });
        }

        $employees = $query->orderBy('first_name', 'asc')->paginate(15)->withQueryString();
        $branches = Branch::where('is_active', true)->get();
        $departments = Department::all();

        $revisions = SalaryRevision::whereIn('employee_id', $employees->pluck('id'))->latestEffective()->get();
        $currentRevisions = $revisions->filter(fn ($revision) => $revision->effective_from->toDateString() <= now()->toDateString())->groupBy('employee_id');
        $history = resolve(SalaryHistoryService::class);
        $revisionPeriods = $history->revisionPeriods($revisions);
        $date = now()->toDateString();
        $settings = CompanySetting::findOrFail(1);
        $calendar = resolve(CompanyCalendar::class);
        $calendar->preload($employees->pluck('id')->all(), $date, $date);
        $currentPackages = $employees->mapWithKeys(fn ($employee) => [$employee->id => $history->components(
            $currentRevisions->get($employee->id)?->first()?->components ?? $employee->salaryStructure?->toArray() ?? ['basic_salary' => $employee->basic_salary]
        )]);

        return view('tenant.employees.salary-benefits', [
            'revisions' => $revisions,
            'currentPackages' => $currentPackages,
            'revisionChanges' => resolve(SalaryChangeHistoryService::class)->describe($revisions),
            'currentPeriods' => $employees->mapWithKeys(fn ($employee) => [$employee->id => ($revisionPeriods[$currentRevisions->get($employee->id)?->first()?->id] ?? null)]),
            'currentOvertime' => $employees->mapWithKeys(fn ($employee) => [$employee->id => $history->displayOvertime($employee, $currentRevisions->get($employee->id)?->first(), $date, $calendar->context($employee->id, $date, $settings))]),
            'revisionNames' => $employees->mapWithKeys(fn ($employee) => [$employee->id => $employee->full_name]),
            'employees' => $employees,
            'branches' => $branches,
            'departments' => $departments,
        ]);
    }

    /** Read-only saved salary and OT settings for the selected effective date. */
    public function package(Request $request, Employee $employee): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(resolve(SalaryHistoryService::class)->packageAt($employee, $data['date']));
    }

    /** Read-only schedule data for the salary form's effective-date preview. */
    public function overtimeSchedule(Request $request, Employee $employee): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = $data['date'];
        $calendar = resolve(CompanyCalendar::class)->context($employee->id, $date, CompanySetting::findOrFail(1));
        $minutes = $calendar['schedule_rules']['standard_day_minutes'] ?? null;
        if (! $calendar['schedule_id'] || ! is_int($minutes) || $minutes <= 0 || $minutes > 1440) {
            return response()->json(['message' => 'Assign a valid work schedule with positive standard working minutes before using percentage OT.'], 422);
        }

        return response()->json(['calendar_days' => Carbon::parse($date)->daysInMonth,
            'month' => Carbon::parse($date)->format('F Y'), 'standard_day_minutes' => $minutes,
            'schedule_token' => resolve(OvertimeRate::class)->scheduleToken($date, $calendar)]);
    }

    /**
     * Update an employee's salary structure.
     */
    public function update(UpdateSalaryStructureRequest $request, Employee $employee): RedirectResponse
    {
        try {
            $this->payrollService->updateSalaryStructure($employee, $request->validated());

            return back()->with('success', "Salary structure for {$employee->full_name} updated successfully.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
