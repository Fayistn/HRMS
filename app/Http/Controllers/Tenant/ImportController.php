<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\EmployeeService;
use App\Services\Tenant\PayrollPeriodGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ImportController extends Controller
{
    private function authorizeKind(string $kind): void
    {
        abort_unless(in_array($kind, ['employees', 'attendance'], true), 404);
        abort_unless(auth()->user()->hasPermission($kind === 'employees' ? 'create_employees' : 'manage_attendance'), 403);
    }

    private function headers(string $kind): array
    {
        return $kind === 'employees' ? ['employee_code', 'first_name', 'last_name', 'email', 'joining_date', 'basic_salary'] : ['employee_code', 'date', 'status', 'notes'];
    }

    public function index(string $kind): View
    {
        $this->authorizeKind($kind);

        return view('tenant.imports.index', ['kind' => $kind, 'headers' => $this->headers($kind), 'preview' => session('v1_import.'.$kind)]);
    }

    public function template(string $kind): Response
    {
        $this->authorizeKind($kind);

        return response(implode(',', $this->headers($kind))."\r\n", 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="'.$kind.'-template.csv"']);
    }

    public function preview(Request $request, string $kind): RedirectResponse
    {
        $this->authorizeKind($kind);
        $request->session()->forget('v1_import.'.$kind);
        $request->validate(['csv' => ['required', 'file', 'max:512', 'extensions:csv']]);
        $stream = fopen($request->file('csv')->getRealPath(), 'r');
        try {
            $headers = fgetcsv($stream, 0, ',', '"', '');
            if ($headers) {
                $headers[0] = ltrim($headers[0], "\xEF\xBB\xBF");
            }
            if ($headers !== $this->headers($kind)) {
                throw ValidationException::withMessages(['csv' => 'Use the supplied template with the exact header order.']);
            }
            $rows = [];
            while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($headers)) {
                    throw ValidationException::withMessages(['csv' => 'A row does not match the template columns.']);
                }
                $rows[] = array_combine($headers, array_map('trim', $values));
                if (count($rows) > 500) {
                    throw ValidationException::withMessages(['csv' => 'Import at most 500 rows at a time.']);
                }
            }
        } finally {
            fclose($stream);
        }
        if (! $rows) {
            throw ValidationException::withMessages(['csv' => 'The CSV contains no data rows.']);
        }
        $reviews = $this->validateRows($kind, $rows);
        $request->session()->put('v1_import.'.$kind, ['rows' => $rows, 'reviews' => $reviews, 'tenant_id' => $request->attributes->get('tenant')->id, 'user_id' => auth()->id(), 'expires_at' => now()->addMinutes(15)->timestamp]);

        return back()->with('success', 'Preview validated. Review every row, then confirm the import.');
    }

    public function commit(Request $request, string $kind): RedirectResponse
    {
        $this->authorizeKind($kind);
        $preview = $request->session()->get('v1_import.'.$kind);
        abort_unless($preview && $preview['tenant_id'] === $request->attributes->get('tenant')->id && $preview['user_id'] === auth()->id() && $preview['expires_at'] >= now()->timestamp, 419, 'Import preview expired. Upload again.');
        try {
            DB::connection('tenant')->transaction(function () use ($request, $kind, $preview): void {
                resolve(PayrollPeriodGuard::class)->lock();
                $reviews = $this->validateRows($kind, $preview['rows']);
                if ($reviews) {
                    $request->session()->put('v1_import.'.$kind.'.reviews', $reviews);
                    $request->validate(['override_confirmed' => 'required|accepted'], [
                        'override_confirmed.required' => 'Review the attendance warnings and confirm the HR exceptions before importing.',
                        'override_confirmed.accepted' => 'Confirm the HR exceptions before importing.',
                    ]);
                }
                foreach ($preview['rows'] as $index => $row) {
                    if ($kind === 'employees') {
                        resolve(EmployeeService::class)->createEmployee($row + ['employment_type' => 'full_time', 'employment_status' => 'active']);
                    } else {
                        $employee = Employee::where('employee_code', $row['employee_code'])->firstOrFail();
                        resolve(AttendanceService::class)->logManualAttendance([
                            'employee_id' => $employee->id, 'date' => $row['date'],
                            'status' => $row['status'], 'notes' => $row['notes'],
                            'override_confirmed' => isset($reviews[$index]),
                            'override_reason' => $row['notes'],
                        ]);
                    }
                }
            });
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['csv' => $exception->getMessage()]);
        }
        $request->session()->forget('v1_import.'.$kind);

        return back()->with('success', count($preview['rows']).' rows imported successfully.');
    }

    /** @return array<int, array<string, mixed>> */
    private function validateRows(string $kind, array $rows): array
    {
        $seen = [];
        $emails = [];
        $reviews = [];
        foreach ($rows as $index => $row) {
            $rules = $kind === 'employees' ? [
                'employee_code' => ['required', 'string', 'max:50', Rule::unique('tenant.employees', 'employee_code')],
                'first_name' => 'required|string|max:100', 'last_name' => 'nullable|string|max:100',
                'email' => ['required', 'email', 'max:255', Rule::unique('tenant.employees', 'email')],
                'joining_date' => 'required|date_format:Y-m-d', 'basic_salary' => 'required|numeric|min:0|max:999999999.99|decimal:0,2',
            ] : ['employee_code' => ['required', Rule::exists('tenant.employees', 'employee_code')->whereNull('deleted_at')],
                'date' => 'required|date_format:Y-m-d', 'status' => 'required|in:present,late,absent,half_day,holiday', 'notes' => 'required|string|min:5|max:500'];
            $validator = validator($row, $rules);
            $key = strtolower($row['employee_code']).($kind === 'attendance' ? ':'.$row['date'] : '');
            $error = $validator->fails() ? $validator->errors()->first() : null;
            if (isset($seen[$key])) {
                $error = 'Duplicate employee/date in this file.';
            }
            $seen[$key] = true;
            if ($kind === 'employees') {
                $email = strtolower($row['email']);
                if (isset($emails[$email])) {
                    $error = 'Duplicate email in this file.';
                }
                $emails[$email] = true;
            }
            if (! $error && $kind === 'attendance') {
                $employee = Employee::where('employee_code', $row['employee_code'])->firstOrFail();
                if ($row['date'] < $employee->joining_date->toDateString() || ($employee->leaving_date && $row['date'] > $employee->leaving_date->toDateString())) {
                    $error = 'Attendance must fall within employment dates.';
                }
                if (Attendance::where('employee_id', $employee->id)->whereDate('date', $row['date'])->where('is_finalized', true)->exists()) {
                    $error = 'Finalized attendance cannot be imported over.';
                }
                if (LeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')->whereDate('start_date', '<=', $row['date'])->whereDate('end_date', '>=', $row['date'])->exists()) {
                    $error = 'An approved leave request overlaps this date.';
                }
                if (! $error) {
                    $existing = Attendance::withTrashed()->where('employee_id', $employee->id)->whereDate('date', $row['date'])->first();
                    $review = resolve(AttendanceService::class)->reviewManualAttendance($employee, $row['date'], $row, $existing);
                    if ($review['errors']) {
                        $error = implode(' ', $review['errors']);
                    } elseif ($review['warnings']) {
                        $reviews[$index] = $review;
                    }
                }
            }
            if ($error) {
                throw ValidationException::withMessages(['csv' => 'Row '.($index + 2).': '.$error]);
            }
        }

        return $reviews;
    }
}
