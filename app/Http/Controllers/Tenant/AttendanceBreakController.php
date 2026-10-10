<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\AttendanceBreakRequest;
use App\Services\Tenant\AttendanceBreakService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class AttendanceBreakController extends Controller
{
    public function __construct(private readonly AttendanceBreakService $breakService) {}

    public function index(Request $request): View
    {
        $data = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,all']]);
        $canReview = auth()->user()->hasPermission('manage_attendance');
        $status = $data['status'] ?? ($canReview ? 'pending' : 'all');
        $query = AttendanceBreakRequest::with(['attendance', 'employee']);
        if (! $canReview) {
            $query->where('employee_id', auth()->user()->employee_id ?? 0);
        }
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        return view('tenant.attendance.break-requests', [
            'requests' => $query->latest('id')->paginate(15)->withQueryString(),
            'canReview' => $canReview, 'status' => $status,
        ]);
    }

    public function store(Request $request, Attendance $attendance): RedirectResponse
    {
        abort_unless(auth()->user()->employee_id !== null && auth()->user()->employee_id === $attendance->employee_id, 403);
        $data = $request->validate([
            'requested_break_minutes' => ['required', 'integer', 'between:0,1440'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        try {
            $this->breakService->submit($attendance, auth()->user(), (int) $data['requested_break_minutes'], $data['reason']);

            return redirect()->route('tenant.attendance.breakRequests.index')->with('success', 'Break time correction requested. Attendance stays unchanged until HR approves it.');
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }

    public function review(Request $request, AttendanceBreakRequest $breakRequest): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_notes' => ['nullable', 'string', 'max:500', 'required_if:decision,rejected'],
        ]);
        try {
            $this->breakService->review($breakRequest, auth()->user(), $data['decision'], $data['review_notes'] ?? null);

            return back()->with('success', $data['decision'] === 'approved' ? 'Break change approved and attendance updated.' : 'Break change rejected. Attendance is unchanged.');
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }
}
