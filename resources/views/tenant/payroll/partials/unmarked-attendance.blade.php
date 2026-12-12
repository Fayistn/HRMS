@if($breakdown['unmarked_days'])
<section class="card-custom salary-unmarked mb-4" id="unmarkedAttendanceSection" aria-labelledby="unmarkedAttendanceHeading">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h2 class="h6 fw-semibold mb-0" id="unmarkedAttendanceHeading">Unmarked attendance <span class="badge bg-warning-subtle text-warning-emphasis ms-2"><span data-count="pending_days">{{ count($breakdown['unmarked_days']) }}</span> day(s)</span></h2>
        <span class="small {{ $isDraft ? 'text-warning-emphasis' : 'text-secondary' }}">{{ $isDraft ? 'Needs review' : 'Saved calculation' }}</span>
    </div>
    <p class="small text-secondary mb-3">These working days have no attendance record or approved leave in this saved calculation.{{ $isDraft ? ' Review them before approving this salary.' : '' }}</p>
    <div class="table-responsive">
        <table class="table align-middle mb-0 salary-unmarked-table" aria-label="Unmarked working days">
            <thead class="table-light"><tr><th scope="col">Date</th><th scope="col" class="unmarked-kind">Day type</th><th scope="col">Status</th>@if($canLogUnmarkedAttendance)<th scope="col" class="text-end">Action</th>@endif</tr></thead>
            <tbody>
                @foreach($breakdown['unmarked_days'] as $day)
                    <tr data-unmarked-date="{{ $day['date'] }}">
                        <td class="unmarked-date"><strong>{{ \Carbon\Carbon::parse($day['date'])->format('d M Y') }}</strong><span class="unmarked-weekday small text-secondary ms-sm-2">{{ \Carbon\Carbon::parse($day['date'])->format('l') }}</span></td>
                        <td class="unmarked-kind small text-secondary">{{ $day['day_type'] }}</td>
                        <td class="unmarked-status"><span class="badge bg-warning-subtle text-warning-emphasis">Unmarked</span></td>
                        @if($canLogUnmarkedAttendance)
                            <td class="unmarked-action text-end"><a class="btn btn-sm btn-outline-primary text-nowrap" href="{{ route('tenant.attendance.index', ['date' => $day['date'], 'employee_id' => $slip->employee_id, 'log' => 1]) }}" aria-label="Log attendance for {{ \Carbon\Carbon::parse($day['date'])->format('d M Y') }}">Log attendance</a></td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="salary-unmarked-note d-flex gap-2 mt-3 small">
        <i class="bi bi-info-circle mt-1" aria-hidden="true"></i>
        <p class="mb-0">
            @if($isDraft)
                Unmarked does not mean absent. Record attendance or approve leave, then recalculate the draft. Approval stays blocked until the records are resolved. Attendance changed after this calculation will appear after recalculation.
            @else
                These missing entries are preserved from the saved calculation. Published salary amounts remain unchanged.
            @endif
        </p>
    </div>
</section>
@endif
