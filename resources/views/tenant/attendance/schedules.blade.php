@extends('tenant.layouts.app')

@section('title', 'Work Schedules')

@section('content')
@php
    $dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $activeSchedules = $schedules->where('is_active', true);
    $createOpen = old('schedule_form') === 'create';
    $assignmentInput = old('schedule_form') === 'assign';
    $editingAssignment = $assignments->first(fn ($assignment) => old('schedule_form') === 'assignment-edit-'.$assignment->id);
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Work Schedules</h3>
        <p class="text-secondary mb-0">Set regular hours and assign a different schedule when an employee needs one.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('tenant.attendance.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Attendance
        </a>
        <button type="button" class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#create-schedule" aria-controls="create-schedule" aria-expanded="{{ $createOpen ? 'true' : 'false' }}">
            <i class="bi bi-plus-lg me-1"></i> New schedule
        </button>
    </div>
</div>

<div id="create-schedule" class="collapse mb-4 {{ $createOpen ? 'show' : '' }}">
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h5 class="fw-bold mb-1">New schedule</h5>
                <p class="text-secondary small mb-0">Choose the working days and times, then save.</p>
            </div>
            <button type="button" class="btn-close" data-bs-toggle="collapse" data-bs-target="#create-schedule" aria-label="Close new schedule form"></button>
        </div>
        <form method="POST" action="{{ route('tenant.attendance.schedules.store') }}" class="work-schedule-form">
            @csrf
            @include('tenant.attendance.partials.schedule-fields', ['model' => null, 'dayNames' => $dayNames])
            <div class="d-flex justify-content-end mt-4">
                <button class="btn btn-primary px-4">Create schedule</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-7 col-xxl-8">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="fw-bold mb-1">Saved schedules</h5>
                <p class="text-secondary small mb-0">Employees without an assignment use the default schedule.</p>
            </div>
            <span class="badge text-bg-light border text-secondary">{{ $schedules->count() }}</span>
        </div>

        @forelse($schedules as $schedule)
            @php
                $formKey = 'edit-'.$schedule->id;
                $formOpen = old('schedule_form') === $formKey;
                $workingDayLabels = collect($schedule->working_days ?? [])
                    ->map(fn ($day) => $dayNames[$day] ?? null)
                    ->filter()
                    ->implode(', ');
            @endphp
            <div class="card-custom schedule-record mb-3 p-0 overflow-hidden">
                <div class="d-flex flex-wrap align-items-center gap-3 p-3 p-md-4">
                    <div class="schedule-summary-icon d-flex align-items-center justify-content-center rounded-3 bg-primary bg-opacity-10 text-primary flex-shrink-0">
                        <i class="bi bi-calendar-week fs-5"></i>
                    </div>
                    <div class="flex-grow-1">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <h6 class="fw-bold mb-0">{{ $schedule->name }}</h6>
                            @if($schedule->is_default)<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Default</span>@endif
                            @unless($schedule->is_active)<span class="badge bg-secondary bg-opacity-10 text-secondary border">Inactive</span>@endunless
                        </div>
                        <div class="text-secondary small">
                            {{ \Carbon\Carbon::parse($schedule->shift_start)->format(\App\Support\CompanyTime::pattern()) }}–{{ \Carbon\Carbon::parse($schedule->shift_end)->format(\App\Support\CompanyTime::pattern()) }} @if($schedule->ends_next_day)<span class="badge text-bg-light border">Next day</span>@endif
                            <span class="mx-1">·</span>
                            {{ $workingDayLabels ?: 'No working days' }}
                        </div>
                        <div class="text-muted small mt-1">{{ $schedule->standard_day_minutes }} working minutes per day</div>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm px-3" data-bs-toggle="collapse" data-bs-target="#edit-schedule-{{ $schedule->id }}" aria-controls="edit-schedule-{{ $schedule->id }}" aria-expanded="{{ $formOpen ? 'true' : 'false' }}">
                        <i class="bi bi-pencil-square me-1"></i> Edit
                    </button>
                </div>
                <div id="edit-schedule-{{ $schedule->id }}" class="collapse border-top {{ $formOpen ? 'show' : '' }}">
                    <form method="POST" action="{{ route('tenant.attendance.schedules.update', $schedule) }}" class="work-schedule-form p-3 p-md-4">
                        @csrf
                        @method('PUT')
                        @include('tenant.attendance.partials.schedule-fields', ['model' => $schedule, 'dayNames' => $dayNames])
                        <div class="d-flex justify-content-end mt-4">
                            <button class="btn btn-primary px-4">Save changes</button>
                        </div>
                    </form>
                </div>
            </div>
        @empty
            <div class="card-custom text-center p-5">
                <i class="bi bi-calendar-plus fs-2 text-secondary"></i>
                <h6 class="fw-bold mt-3">No schedules yet</h6>
                <p class="text-secondary mb-0">Create a schedule to define regular working hours.</p>
            </div>
        @endforelse
    </div>

    <div class="col-xl-5 col-xxl-4">
        <div class="card-custom p-3 p-md-4">
            <h5 class="fw-bold mb-1">Assign a schedule</h5>
            <p class="text-secondary small mb-3">Use this when an employee works different hours from the default.</p>

            @if($employees->isEmpty() || $activeSchedules->isEmpty())
                <div class="alert alert-light border small mb-3">Add an active employee and an active schedule before assigning one.</div>
            @endif

            <form method="POST" action="{{ route('tenant.attendance.schedules.assign') }}" class="row g-3">
                @csrf
                <input type="hidden" name="schedule_form" value="assign">
                <div class="col-12">
                    <label class="form-label fw-semibold" for="assignment-employee">Employee</label>
                    <select id="assignment-employee" name="employee_id" class="form-select" required>
                        <option value="">Select employee</option>
                        @foreach($employees as $employee)
                            <option value="{{ $employee->id }}" @selected($assignmentInput && old('employee_id') == $employee->id)>{{ $employee->full_name }} ({{ $employee->employee_code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold" for="assignment-schedule">Schedule</label>
                    <select id="assignment-schedule" name="work_schedule_id" class="form-select" required>
                        <option value="">Select schedule</option>
                        @foreach($activeSchedules as $schedule)
                            <option value="{{ $schedule->id }}" @selected($assignmentInput && old('work_schedule_id') == $schedule->id)>{{ $schedule->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6">
                    <label class="form-label fw-semibold" for="assignment-from">Effective from</label>
                    <input id="assignment-from" type="date" name="effective_from" class="form-control" value="{{ $assignmentInput ? old('effective_from', now()->toDateString()) : now()->toDateString() }}" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label fw-semibold" for="assignment-to">Effective to</label>
                    <input id="assignment-to" type="date" name="effective_to" class="form-control" value="{{ $assignmentInput ? old('effective_to') : '' }}">
                    <div class="form-text">Leave blank for an ongoing assignment.</div>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary w-100" @disabled($employees->isEmpty() || $activeSchedules->isEmpty())>Assign schedule</button>
                </div>
            </form>
        </div>

    </div>
</div>

<div class="card-custom mt-4 p-0 overflow-hidden">
    <div class="d-flex justify-content-between align-items-center gap-3 p-3 p-md-4 border-bottom">
        <div>
            <h5 id="recent-assignments-title" class="fw-bold mb-1">Recent assignments</h5>
            <p class="text-secondary small mb-0">Edit assignments or remove unused future assignments.</p>
        </div>
        <span class="badge text-bg-light border text-secondary">{{ $assignments->count() }}</span>
    </div>
    <div class="table-responsive schedule-assignments-list" tabindex="0" aria-labelledby="recent-assignments-title">
        <table class="table align-middle mb-0 schedule-assignments-table">
            <thead>
                <tr>
                    <th scope="col" class="ps-3 ps-md-4">Employee</th>
                    <th scope="col">Schedule</th>
                    <th scope="col" class="text-nowrap">Effective from</th>
                    <th scope="col" class="text-nowrap">Effective to</th>
                    <th scope="col" class="text-end pe-3 pe-md-4">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($assignments as $assignment)
                    <tr>
                        <td class="ps-3 ps-md-4 py-3">
                            <div class="fw-semibold">{{ $assignment->employee->full_name }}</div>
                            <div class="text-secondary small">{{ $assignment->employee->employee_code }}</div>
                        </td>
                        <td>{{ $assignment->workSchedule->name }}</td>
                        <td class="text-nowrap">{{ $assignment->effective_from->format('d M Y') }}</td>
                        <td class="text-nowrap">{{ $assignment->effective_to?->format('d M Y') ?? 'Ongoing' }}</td>
                        <td class="text-end pe-3 pe-md-4">
                            <div class="d-flex flex-wrap justify-content-end gap-2">
                            <button type="button" class="btn btn-outline-primary btn-sm text-nowrap"
                                data-bs-toggle="modal" data-bs-target="#edit-assignment-modal"
                                data-assignment-id="{{ $assignment->id }}"
                                data-assignment-employee="{{ $assignment->employee->full_name }} ({{ $assignment->employee->employee_code }})"
                                data-assignment-schedule="{{ $assignment->work_schedule_id }}"
                                data-assignment-from="{{ $assignment->effective_from->format('Y-m-d') }}"
                                data-assignment-to="{{ $assignment->effective_to?->format('Y-m-d') }}"
                                data-assignment-url="{{ route('tenant.attendance.schedules.assignments.update', $assignment) }}"
                                aria-label="Edit schedule assignment for {{ $assignment->employee->full_name }}">
                                <i class="bi bi-pencil-square me-1"></i> Edit
                            </button>
                            @if($assignment->effective_from->toDateString() > now()->toDateString())
                                <form method="POST" action="{{ route('tenant.attendance.schedules.assignments.remove', $assignment) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button" class="btn btn-outline-danger btn-sm text-nowrap confirm-action"
                                        data-confirm-title="Remove assignment?"
                                        data-confirm-text="Remove {{ $assignment->employee->full_name }}'s assignment to {{ $assignment->workSchedule->name }} starting {{ $assignment->effective_from->format('d M Y') }}? The saved schedule will remain available."
                                        data-confirm-icon="warning" data-confirm-btn="Yes, remove assignment" data-confirm-color="#dc3545"
                                        aria-label="Remove future schedule assignment for {{ $assignment->employee->full_name }}">
                                        <i class="bi bi-trash me-1"></i> Remove
                                    </button>
                                </form>
                            @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-secondary text-center p-4">No individual assignments yet. Employees use the default schedule.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="edit-assignment-modal" tabindex="-1" aria-labelledby="edit-assignment-title" aria-hidden="true" data-reopen="{{ $editingAssignment ? '1' : '0' }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="edit-assignment-title">Edit schedule assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="edit-assignment-form" class="d-flex flex-column overflow-hidden" method="POST" action="{{ $editingAssignment ? route('tenant.attendance.schedules.assignments.update', $editingAssignment) : '' }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="schedule_form" id="edit-assignment-form-key" value="{{ $editingAssignment ? 'assignment-edit-'.$editingAssignment->id : '' }}">
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="form-label fw-semibold">Employee</div>
                        <div id="edit-assignment-employee" class="form-control bg-light">{{ $editingAssignment ? $editingAssignment->employee->full_name.' ('.$editingAssignment->employee->employee_code.')' : '' }}</div>
                    </div>
                    <div class="mb-3">
                        <label for="edit-assignment-schedule" class="form-label fw-semibold">Schedule <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="edit-assignment-schedule" name="work_schedule_id" class="form-select" required>
                            @foreach($schedules as $schedule)
                                <option value="{{ $schedule->id }}" data-schedule-active="{{ $schedule->is_active ? '1' : '0' }}"
                                    @selected($editingAssignment && old('work_schedule_id', $editingAssignment->work_schedule_id) == $schedule->id)
                                    @disabled(!$schedule->is_active && $editingAssignment?->work_schedule_id != $schedule->id)>
                                    {{ $schedule->name }}{{ $schedule->is_active ? '' : ' (Inactive)' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="edit-assignment-from" class="form-label fw-semibold">Effective from <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="edit-assignment-from" type="date" name="effective_from" class="form-control" required value="{{ $editingAssignment ? old('effective_from', $editingAssignment->effective_from->format('Y-m-d')) : '' }}">
                        </div>
                        <div class="col-sm-6">
                            <label for="edit-assignment-to" class="form-label fw-semibold">Effective to</label>
                            <input id="edit-assignment-to" type="date" name="effective_to" class="form-control" value="{{ $editingAssignment ? old('effective_to', $editingAssignment->effective_to?->format('Y-m-d')) : '' }}">
                            <div class="form-text">Leave blank for an ongoing assignment.</div>
                        </div>
                    </div>
                    <p class="text-secondary small mb-0">Changes cannot overlap another assignment or affect finalized attendance or approved payroll. Recorded attendance is kept unchanged.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .schedule-record { border: 1px solid #e2e8f0; }
    .schedule-summary-icon { width: 44px; height: 44px; }
    .schedule-assignments-list { max-height: 360px; overflow: auto; }
    .schedule-assignments-table thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: var(--bs-tertiary-bg, #f8f9fa);
    }
    .schedule-assignments-table tbody tr:last-child td { border-bottom: 0; }
</style>
@endpush

@push('scripts')
<script>
    $(function () {
        $('#edit-assignment-modal').on('show.bs.modal', function (event) {
            if (!event.relatedTarget) return;
            const $button = $(event.relatedTarget);
            const scheduleId = $button.attr('data-assignment-schedule');
            $('#edit-assignment-form').attr('action', $button.attr('data-assignment-url'));
            $('#edit-assignment-form-key').val('assignment-edit-' + $button.attr('data-assignment-id'));
            $('#edit-assignment-employee').text($button.attr('data-assignment-employee'));
            $('#edit-assignment-schedule option').each(function () {
                const $option = $(this);
                $option.prop('disabled', $option.attr('data-schedule-active') !== '1' && $option.val() !== scheduleId);
            });
            $('#edit-assignment-schedule').val(scheduleId);
            $('#edit-assignment-from').val($button.attr('data-assignment-from'));
            $('#edit-assignment-to').val($button.attr('data-assignment-to'));
        });
        if ($('#edit-assignment-modal').attr('data-reopen') === '1') {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('edit-assignment-modal')).show();
        }

        $('.work-schedule-form').each(function () {
            const $form = $(this);
            const $start = $form.find('[name="shift_start"]');
            const $end = $form.find('[name="shift_end"]');
            const $nextDay = $form.find('[data-ends-next-day]');
            const $break = $form.find('[name="unpaid_break_minutes"]');
            const $standardDay = $form.find('[data-standard-day-minutes]');
            const $halfDay = $form.find('[name="half_day_minutes"]');
            const $customHalfDay = $form.find('[data-custom-half-day]');
            const $overtime = $form.find('[name="overtime_after_minutes"]');
            const $customOvertime = $form.find('[data-custom-overtime]');

            function updateStandardDay() {
                const start = $start.val();
                const end = $end.val();
                const breakMinutes = Number($break.val());
                const customHalfDay = $customHalfDay.prop('checked');
                const customOvertime = $customOvertime.prop('checked');
                $halfDay.prop('readOnly', !customHalfDay);
                $overtime.prop('readOnly', !customOvertime);

                if (!start || !end || $break.val() === '' || !Number.isInteger(breakMinutes) || breakMinutes < 0) {
                    $standardDay.val('');
                    if (!customHalfDay) {
                        $halfDay.val('');
                    }
                    if (!customOvertime) {
                        $overtime.val('');
                    }
                    return;
                }

                const [startHour, startMinute] = start.split(':').map(Number);
                const [endHour, endMinute] = end.split(':').map(Number);
                const shiftMinutes = (endHour * 60 + endMinute) - (startHour * 60 + startMinute) + ($nextDay.prop('checked') ? 1440 : 0);
                const standardMinutes = shiftMinutes > 0 && shiftMinutes <= 1440 ? shiftMinutes - breakMinutes : 0;

                $standardDay.val(standardMinutes > 0 ? standardMinutes : '');
                if (!customHalfDay) {
                    $halfDay.val(standardMinutes > 0 ? Math.ceil(standardMinutes / 2) : '');
                }
                if (!customOvertime) {
                    $overtime.val(standardMinutes > 0 ? standardMinutes : '');
                }
            }

            $start.add($end).add($break).add($nextDay).on('input change', updateStandardDay);
            $customHalfDay.on('change', updateStandardDay);
            $customOvertime.on('change', updateStandardDay);
            updateStandardDay();
        });
    });
</script>
@endpush
