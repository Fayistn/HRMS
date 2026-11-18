<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ClockInRequest;
use App\Http\Requests\Tenant\ReviewManualAttendanceRequest;
use App\Http\Requests\Tenant\StoreManualAttendanceRequest;
use App\Http\Requests\Tenant\UpdateAttendanceRequest;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Department;
use App\Models\Tenant\Employee;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\OvertimeService;
use App\Services\Tenant\PayrollPeriodGuard;
use App\Support\CompanyTime;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

class AttendanceController extends Controller
{
    public function __construct(
        protected AttendanceService $attendanceService
    ) {}

    /**
     * Display the daily attendance tracker and real-time punch list.
     */
    public function index(Request $request): View
    {
        $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', 'in:daily,monthly'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'log' => ['nullable', 'boolean'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:present,late,half_day,absent,on_leave,holiday'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        if ($request->input('view') === 'monthly') {
            return $this->monthly($request);
        }

        $date = $request->get('date', now()->toDateString());
        $branchId = $request->filled('branch_id') ? (int) $request->get('branch_id') : null;
        $departmentId = $request->filled('department_id') ? (int) $request->get('department_id') : null;
        $statusFilter = $request->get('status');
        $search = trim((string) $request->get('search'));

        $visibleEmployeeQuery = $this->visibleEmployeeQuery();
        $visibleEmployeeIds = (clone $visibleEmployeeQuery)->pluck('id')->all();

        $isSelfServiceAttendance = ! auth()->user()->hasAnyPermission(['view_attendance', 'view_team_attendance']);

        // Management totals are not needed for an employee's personal summary.
        $stats = $isSelfServiceAttendance ? null : $this->attendanceService->getDailyAttendanceStats($date, $branchId, $departmentId, $visibleEmployeeIds);

        // 2. Fetch Employees with attendance record for the date
        $query = (clone $visibleEmployeeQuery)->with([
            'branch',
            'department',
            'designation',
            'attendances' => function ($q) use ($date) {
                $q->whereDate('date', $date);
            },
        ]);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        if ($departmentId) {
            $query->where('department_id', $departmentId);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'LIKE', "%{$search}%")
                    ->orWhere('last_name', 'LIKE', "%{$search}%")
                    ->orWhere('employee_code', 'LIKE', "%{$search}%");
            });
        }

        if ($statusFilter) {
            if ($statusFilter === 'absent') {
                $query->whereDoesntHave('attendances', function ($q) use ($date) {
                    $q->whereDate('date', $date);
                });
            } else {
                $query->whereHas('attendances', function ($q) use ($date, $statusFilter) {
                    $q->whereDate('date', $date)->where('status', $statusFilter);
                });
            }
        }

        $employees = $query->orderBy('first_name')->paginate(20)->withQueryString();

        // 3. Form dependencies
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $departments = Department::orderBy('name')->get();

        // 4. Logged-in employee's today status
        $loggedInEmployee = auth()->user()->employee;
        $todayRecord = $loggedInEmployee ? $loggedInEmployee->current_shift_attendance : null;
        $personalAttendance = $isSelfServiceAttendance && $loggedInEmployee
            ? Attendance::where('employee_id', $loggedInEmployee->id)->whereDate('date', $date)->first()
            : null;
        $retryAttendance = auth()->user()->hasPermission('manage_attendance') && old('attendance_form') === 'edit' && is_numeric(old('attendance_id'))
            ? Attendance::with('employee')->whereIn('employee_id', $visibleEmployeeIds)->find((int) old('attendance_id'))
            : null;

        $savedExceptionReasons = [];
        if (auth()->user()->hasPermission('manage_attendance')) {
            $attendanceIds = $employees->getCollection()
                ->flatMap(fn (Employee $employee) => $employee->attendances->pluck('id'))->all();
            if ($retryAttendance) {
                $attendanceIds[] = $retryAttendance->id;
            }
            $savedExceptionReasons = $this->attendanceService->savedExceptionReasons($attendanceIds);
        }

        $retryBreakAttendance = auth()->user()->hasPermission('view_own_attendance') && is_numeric(old('break_attendance_id'))
            ? Attendance::with('employee')->where('employee_id', auth()->user()->employee_id ?? 0)->find((int) old('break_attendance_id'))
            : null;

        return view('tenant.attendance.index', [
            'overtimeRows' => $this->overtimeRows(Attendance::with('employee')->whereIn('id', $employees->getCollection()->flatMap(fn ($employee) => $employee->attendances->pluck('id')))),
            'date' => $date,
            'stats' => $stats,
            'isSelfServiceAttendance' => $isSelfServiceAttendance,
            'personalAttendance' => $personalAttendance,
            'employees' => $employees,
            'branches' => $branches,
            'departments' => $departments,
            'loggedInEmployee' => $loggedInEmployee,
            'todayRecord' => $todayRecord,
            'retryAttendance' => $retryAttendance,
            'savedExceptionReasons' => $savedExceptionReasons,
            'retryBreakAttendance' => $retryBreakAttendance,
            ...$this->manualFormData($request, $date),
        ]);
    }

    /**
     * Keep previously bookmarked manual URLs on the combined attendance page.
     */
    public function manual(Request $request): RedirectResponse
    {
        $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return redirect()->route('tenant.attendance.index', [
            ...$request->only(['date', 'employee_id']),
            'log' => 1,
        ]);
    }

    public function sheet(Request $request): RedirectResponse
    {
        return redirect()->route('tenant.attendance.index', [
            ...$request->only(['year', 'month', 'branch_id', 'department_id']),
            'view' => 'monthly',
        ]);
    }

    private function manualFormData(Request $request, string $date): array
    {
        $canManage = auth()->user()->hasPermission('manage_attendance');
        $employees = $canManage ? $this->visibleEmployeeQuery()->orderBy('first_name')->get() : collect();
        $selectedEmployeeId = null;
        if ($request->filled('employee_id')) {
            abort_unless($canManage, 403);
            $selectedEmployeeId = $employees->find((int) $request->input('employee_id'))?->id;
            abort_if($selectedEmployeeId === null, 404);
        }

        return [
            'date' => $date,
            'manualEmployees' => $employees,
            'selectedEmployeeId' => $selectedEmployeeId,
        ];
    }

    /**
     * Display the monthly attendance sheet grid matrix.
     */
    private function monthly(Request $request): View
    {
        $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $year = (int) $request->get('year', (int) now()->format('Y'));
        $month = (int) $request->get('month', (int) now()->format('n'));
        $branchId = $request->filled('branch_id') ? (int) $request->get('branch_id') : null;
        $departmentId = $request->filled('department_id') ? (int) $request->get('department_id') : null;

        $visibleEmployeeIds = $this->visibleEmployeeQuery()->pluck('id')->all();
        $matrixData = $this->attendanceService->getMonthlyAttendanceMatrix(
            $year,
            $month,
            $branchId,
            $departmentId,
            $visibleEmployeeIds
        );
        $branches = Branch::where('is_active', true)->orderBy('name')->get();
        $departments = Department::orderBy('name')->get();

        $firstDay = Carbon::createFromDate($year, $month, 1);
        $date = $request->input('date') ?: ($firstDay->isSameMonth(now()) ? now()->toDateString() : $firstDay->toDateString());

        return view('tenant.attendance.sheet', [
            'overtimeRows' => $this->overtimeRows(Attendance::with('employee')->whereIn('employee_id', collect($matrixData['matrix'])->pluck('employee.id'))->whereDate('date', '>=', $firstDay->toDateString())->whereDate('date', '<=', $firstDay->copy()->endOfMonth()->toDateString())),
            'matrixData' => $matrixData,
            'year' => $year,
            'month' => $month,
            ...$this->manualFormData($request, $date),
            'branches' => $branches,
            'departments' => $departments,
        ]);
    }

    /**
     * Self-service clock-in for the logged-in employee.
     */
    public function clockIn(ClockInRequest $request): RedirectResponse
    {
        $employee = auth()->user()->employee;

        if (! $employee) {
            return back()->with('error', 'Your user account is not linked to an employee profile.');
        }

        try {
            $attendance = $this->attendanceService->clockIn($employee, [
                ...$request->only(['challenge', 'latitude', 'longitude', 'accuracy', 'captured_at', 'location_error']),
                'notes' => $request->input('notes'),
                'location' => $request->input('location'),
                'ip' => $request->ip(),
            ]);

            $timeFormatted = Carbon::parse($attendance->clock_in)->format(CompanyTime::pattern());
            $statusText = $attendance->status === 'late' ? ' (Late Arrival recorded)' : '';
            $verification = ucfirst(str_replace('_', ' ', $attendance->punches()->latest('id')->first()?->verification['result'] ?? 'unrestricted'));

            return back()->with('success', "Clocked in successfully at {$timeFormatted}{$statusText}! {$verification}.");
        } catch (\App\Services\Tenant\AttendanceVerificationException $e) {
            return back()->with('error', $e->getMessage())->with('attendance_verification_attempt', $e->attemptId);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Clock-in could not be recorded. Please try again or contact HR.');
        }
    }

    /**
     * Self-service clock-out for the logged-in employee.
     */
    public function clockOut(Request $request): RedirectResponse
    {
        $request->validate([
            'challenge' => 'nullable|string|size:64', 'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180', 'accuracy' => 'nullable|numeric|min:0',
            'captured_at' => 'nullable|numeric', 'notes' => 'nullable|string|max:255',
        ]);
        $employee = auth()->user()->employee;

        if (! $employee) {
            return back()->with('error', 'Your user account is not linked to an employee profile.');
        }

        try {
            $attendance = $this->attendanceService->clockOut($employee, [
                ...$request->only(['challenge', 'latitude', 'longitude', 'accuracy', 'captured_at', 'location_error']),
                'notes' => $request->input('notes'),
            ]);

            $timeFormatted = Carbon::parse($attendance->clock_out)->format(CompanyTime::pattern()).' on '.($attendance->clock_out_date ?? $attendance->date)->format('d M');

            $summary = "Total time worked: {$attendance->formatted_total_hours}.";
            $verification = ucfirst(str_replace('_', ' ', $attendance->punches()->latest('id')->first()?->verification['result'] ?? 'unrestricted'));

            return back()->with('success', "Clocked out successfully at {$timeFormatted}! {$summary} {$verification}.");
        } catch (\App\Services\Tenant\AttendanceVerificationException $e) {
            return back()->with('error', $e->getMessage())->with('attendance_verification_attempt', $e->attemptId);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Clock-out could not be recorded. Please try again or contact HR.');
        }
    }

    public function reviewManual(ReviewManualAttendanceRequest $request): JsonResponse
    {
        $data = $request->validated();
        $employee = $this->visibleEmployeeQuery()->findOrFail($data['employee_id']);
        $existing = ! empty($data['attendance_id'])
            ? Attendance::where('employee_id', $employee->id)->whereDate('date', $data['date'])->findOrFail($data['attendance_id'])
            : Attendance::withTrashed()->where('employee_id', $employee->id)->whereDate('date', $data['date'])->first();
        try {
            $review = DB::transaction(function () use ($employee, $data, $existing) {
                resolve(PayrollPeriodGuard::class)->assertOpen($data['date']);

                return $this->attendanceService->reviewManualAttendance($employee, $data['date'], $data, $existing);
            });
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if ($existing && ! $existing->trashed() && empty($data['attendance_id'])) {
            $review['errors'][] = 'Attendance already exists for this employee and date. Use Edit to correct it.';
        }

        return response()->json($review);
    }

    /**
     * Store a manually logged attendance entry (HR action).
     */
    public function store(StoreManualAttendanceRequest $request): RedirectResponse
    {
        try {
            $this->attendanceService->logManualAttendance($request->validated());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Attendance record logged successfully.');
    }

    /**
     * Update an attendance record.
     */
    public function update(UpdateAttendanceRequest $request, Attendance $attendance): RedirectResponse
    {
        try {
            $this->attendanceService->updateAttendance($attendance, $request->validated());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Attendance record updated successfully.');
    }

    /**
     * Remove an attendance record.
     */
    public function destroy(Attendance $attendance): RedirectResponse
    {
        $this->attendanceService->deleteAttendance($attendance);

        return back()->with('success', 'Attendance entry removed successfully.');
    }

    private function overtimeRows(Builder $query): array
    {
        if (! auth()->user()->hasAnyPermission(['manage_attendance', 'process_payroll'])) {
            // Team attendance access does not expose another employee's OT pay rate.
            $query->where('employee_id', auth()->user()->employee_id ?? 0);
        }

        return resolve(OvertimeService::class)->rows($query->get());
    }

    private function visibleEmployeeQuery(): Builder
    {
        $user = auth()->user();
        $query = Employee::query()->where('employment_status', 'active');

        if ($user->hasPermission('view_attendance')) {
            return $query;
        }

        $employeeId = $user->employee_id;

        if (! $employeeId) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasPermission('view_team_attendance')) {
            return $query->where(function (Builder $teamQuery) use ($employeeId): void {
                $teamQuery->where('id', $employeeId)
                    ->orWhere('reporting_manager_id', $employeeId);
            });
        }

        return $query->whereKey($employeeId);
    }
}
