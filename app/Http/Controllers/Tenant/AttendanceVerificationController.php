<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceArrangement;
use App\Models\Tenant\Branch;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Services\Tenant\AttendancePolicyService;
use App\Services\Tenant\AttendanceVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class AttendanceVerificationController extends Controller
{
    public function index(): View
    {
        return view('tenant.attendance.settings', [
            'policy' => CompanySetting::findOrFail(1)->attendance_policy ?? ['enabled' => false, 'method' => 'location', 'max_accuracy' => 50],
            'branches' => Branch::orderBy('name')->get(), 'employees' => Employee::orderBy('first_name')->get(),
            'arrangements' => AttendanceArrangement::with('employee')->latest('id')->paginate(15),
        ]);
    }

    public function save(Request $request, AttendancePolicyService $service): RedirectResponse
    {
        $data = $request->validate(['enabled' => 'nullable|boolean', 'method' => 'required|in:location,network,both', 'max_accuracy' => 'required|integer|between:1,1000']);
        $service->save($data);

        return back()->with('success', 'Attendance policy saved.');
    }

    public function branch(Request $request, Branch $branch, AttendancePolicyService $service): RedirectResponse
    {
        $data = $request->validate(['latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180', 'radius' => 'required|integer|between:10,5000', 'networks' => 'nullable|string|max:5000']);
        $service->saveBranch($branch, $data);

        return back()->with('success', 'Office saved. Test verification at the office before enabling protection.');
    }

    public function test(Request $request, Branch $branch, AttendancePolicyService $service): JsonResponse
    {
        $data = $request->validate(['latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180', 'accuracy' => 'nullable|numeric|min:0', 'captured_at' => 'nullable|numeric']);
        try {
            return response()->json($service->test($branch, $data));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function arrangement(Request $request, AttendancePolicyService $service): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:tenant.employees,id', 'mode' => 'required|in:office,remote,field',
            'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on',
            'branch_ids' => 'nullable|array|max:100', 'branch_ids.*' => 'integer|exists:tenant.branches,id', 'reason' => 'required|string|max:500',
        ]);
        $service->arrangement(Employee::findOrFail($data['employee_id']), $data);

        return back()->with('success', 'Employee attendance arrangement saved.');
    }

    public function removeArrangement(AttendanceArrangement $arrangement, AttendancePolicyService $service): RedirectResponse
    {
        $service->removeArrangement($arrangement);

        return back()->with('success', 'Arrangement removed. Existing open sessions retain their saved policy.');
    }

    public function challenge(Request $request, AttendanceVerificationService $service): JsonResponse
    {
        $data = $request->validate(['action' => 'required|in:clock_in,clock_out']);
        abort_unless(auth()->user()->employee, 403);
        try {
            return response()->json($service->challenge(auth()->user()->employee, $data['action']));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function evidence(Attendance $attendance): View
    {
        abort_unless(auth()->user()->hasPermission('manage_attendance') || (auth()->user()->hasPermission('view_own_attendance') && auth()->user()->employee_id === $attendance->employee_id), 403);

        return view('tenant.attendance.verification', ['attendance' => $attendance->load(['employee', 'punches'])]);
    }
}
