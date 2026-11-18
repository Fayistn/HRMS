<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Attendance;
use App\Services\Tenant\OvertimeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class AttendanceOvertimeController extends Controller
{
    public function update(Request $request, Attendance $attendance): RedirectResponse
    {
        $data = $request->validate(['minutes' => ['required', 'integer', 'min:0'], 'reason' => ['nullable', 'string', 'max:500'], 'context_token' => ['required', 'string', 'size:64']]);

        return $this->save([[...$data, 'attendance_id' => $attendance->id]]);
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate(['entries' => ['required', 'array', 'min:1', 'max:200'],
            'entries.*.attendance_id' => ['required', 'integer', 'distinct', 'min:1'],
            'entries.*.minutes' => ['required', 'integer', 'min:0'], 'entries.*.reason' => ['nullable', 'string', 'max:500'],
            'entries.*.context_token' => ['required', 'string', 'size:64']]);

        return $this->save($data['entries']);
    }

    private function save(array $entries): RedirectResponse
    {
        try {
            $recalculated = resolve(OvertimeService::class)->confirm($entries, auth()->user());

            return back()->with('success', $recalculated
                ? 'Payable OT confirmed and the affected payroll draft(s) recalculated. Review the updated salary before approval.'
                : 'Payable OT confirmed. No existing payroll draft needed recalculation.');
        } catch (InvalidArgumentException $error) {
            return back()->withInput()->with('error', $error->getMessage());
        }
    }
}
