<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Employee;
use App\Models\Tenant\EmployeeWorkSchedule;
use App\Models\Tenant\WorkSchedule;
use App\Services\Tenant\WorkScheduleService;
use App\Support\CompanyTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class WorkScheduleController extends Controller
{
    public function __construct(private readonly WorkScheduleService $service) {}

    public function index(): View
    {
        return view('tenant.attendance.schedules', [
            'schedules' => WorkSchedule::query()->orderByDesc('is_default')->orderBy('name')->get(),
            'employees' => Employee::query()->where('employment_status', 'active')->orderBy('first_name')->get(),
            'assignments' => EmployeeWorkSchedule::query()
                ->with(['employee', 'workSchedule'])
                ->latest('effective_from')
                ->limit(50)
                ->get(),
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->save(null, $this->validatedSchedule($request));

        return back()->with('success', 'Work schedule created.');
    }

    public function update(Request $request, WorkSchedule $workSchedule): RedirectResponse
    {
        $this->service->save($workSchedule, $this->validatedSchedule($request));

        return back()->with('success', 'Work schedule updated.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:tenant.employees,id'],
            'work_schedule_id' => ['required', 'exists:tenant.work_schedules,id'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ]);

        try {
            $this->service->assign($data);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Employee schedule assigned.');
    }

    public function updateAssignment(Request $request, EmployeeWorkSchedule $assignment): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['prohibited'],
            'work_schedule_id' => ['required', 'exists:tenant.work_schedules,id'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ]);

        try {
            $this->service->updateAssignment($assignment, $data);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Employee schedule assignment updated.');
    }

    public function removeAssignment(EmployeeWorkSchedule $assignment): RedirectResponse
    {
        try {
            $this->service->removeAssignment($assignment);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Employee schedule assignment removed.');
    }

    /** @return array<string, mixed> */
    private function validatedSchedule(Request $request): array
    {
        CompanyTime::normalizeInputs($request, ['shift_start', 'shift_end']);
        $normalizedTimes = [];
        foreach (['shift_start', 'shift_end'] as $field) {
            $value = $request->input($field);
            // Browsers can submit the :00 seconds returned by a MySQL TIME column.
            if (is_string($value) && preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d:00\z/', $value) === 1) {
                $normalizedTimes[$field] = substr($value, 0, 5);
            }
        }
        $request->merge($normalizedTimes);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'timezone' => ['nullable', 'timezone:all'],
            'shift_start' => ['required', 'date_format:H:i'],
            'shift_end' => ['required', 'date_format:H:i', 'different:shift_start'],
            'ends_next_day' => ['nullable', 'boolean'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', Rule::in([1, 2, 3, 4, 5, 6, 7])],
            'grace_minutes' => ['required', 'integer', 'between:0,180'],
            'half_day_mode' => ['nullable', Rule::in(['auto', 'custom'])],
            'half_day_minutes' => ['required_if:half_day_mode,custom', 'nullable', 'integer', 'between:1,1440'],
            'unpaid_break_minutes' => ['required', 'integer', 'between:0,480'],
            'overtime_mode' => ['nullable', Rule::in(['auto', 'custom'])],
            'overtime_after_minutes' => ['required_if:overtime_mode,custom', 'nullable', 'integer', 'between:1,1440'],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ], [
            'shift_start.date_format' => 'Enter a valid start time.',
            'shift_end.date_format' => 'Enter a valid end time.',
        ]);

        return $data;
    }
}
