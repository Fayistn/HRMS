<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\AttendanceCorrection;
use App\Models\Tenant\AttendanceVerificationAttempt;
use App\Services\Tenant\AttendanceCorrectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class AttendanceCorrectionController extends Controller
{
    public function index(Request $request, AttendanceCorrectionService $service): View
    {
        $data = $request->validate(['status' => 'nullable|in:all,pending,approved,rejected,cancelled', 'attempt' => 'nullable|integer']);
        $canReview = auth()->user()->hasPermission('manage_attendance');
        $status = $data['status'] ?? ($canReview ? 'pending' : 'all');
        $query = AttendanceCorrection::with(['employee', 'attendance', 'attempt', 'reviewer'])->latest('id');
        if (! $canReview) {
            $query->where('employee_id', auth()->user()->employee_id ?? 0);
        }
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        $requests = $query->paginate(15)->withQueryString();
        $previews = $canReview ? $requests->where('status', 'pending')->mapWithKeys(fn ($row) => [$row->id => $service->preview($row)])->all() : [];
        $attempt = isset($data['attempt']) ? AttendanceVerificationAttempt::where('employee_id', auth()->user()->employee_id ?? 0)->findOrFail($data['attempt']) : null;

        return view('tenant.attendance.corrections', compact('requests', 'status', 'canReview', 'previews', 'attempt'));
    }

    public function store(Request $request, AttendanceCorrectionService $service): RedirectResponse
    {
        abort_unless(auth()->user()->employee, 403);

        return $this->save($request, $service);
    }

    public function update(Request $request, AttendanceCorrection $correction, AttendanceCorrectionService $service): RedirectResponse
    {
        abort_unless(auth()->user()->employee_id === $correction->employee_id, 403);

        return $this->save($request, $service, $correction);
    }

    public function cancel(AttendanceCorrection $correction, AttendanceCorrectionService $service): RedirectResponse
    {
        try {
            $service->cancel($correction);

            return back()->with('success', 'Attendance correction cancelled.');
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    public function review(Request $request, AttendanceCorrection $correction, AttendanceCorrectionService $service): RedirectResponse
    {
        abort_unless(auth()->id() !== $correction->requested_by && auth()->user()->employee_id !== $correction->employee_id, 403);
        $data = $request->validate(['decision' => 'required|in:approved,rejected', 'review_notes' => 'nullable|string|max:500|required_if:decision,rejected', 'review_token' => 'required|string|size:64']);
        try {
            $service->review($correction, $data['decision'], $data['review_notes'] ?? null, $data['review_token']);

            return back()->with('success', $data['decision'] === 'approved' ? 'Attendance correction approved. Recalculate affected payroll drafts and reconfirm any changed OT.' : 'Attendance correction rejected.');
        } catch (InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }

    private function save(Request $request, AttendanceCorrectionService $service, ?AttendanceCorrection $correction = null): RedirectResponse
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d', 'clock_in' => 'nullable|date_format:H:i', 'clock_out' => 'nullable|date_format:H:i',
            'clock_out_date' => 'nullable|date_format:Y-m-d|after_or_equal:date', 'reason' => 'required|string|max:500', 'verification_attempt_id' => 'nullable|integer',
        ]);
        try {
            $service->submit(auth()->user()->employee, $data, $correction);

            return redirect()->route('tenant.attendance.corrections.index')->with('success', 'Correction requested. Attendance stays unchanged until HR approves it.');
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }
}
