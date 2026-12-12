@if(auth()->user()->hasPermission('manage_attendance'))
@php($retryCreate = old('attendance_form') === 'create')
<div class="modal fade" id="manualAttendanceModal" tabindex="-1" aria-labelledby="manualAttendanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
            <form method="POST" action="{{ route('tenant.attendance.store') }}" class="modal-content manual-attendance-form" data-review-url="{{ route('tenant.attendance.manualReview') }}">
                @csrf
                <input type="hidden" name="attendance_form" value="create">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="manualAttendanceModalLabel">Log Attendance (Manual)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-12">
                        <label for="manual_employee_id" class="form-label fw-semibold">Employee <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <select name="employee_id" id="manual_employee_id" class="form-select" required>
                            <option value="">Select employee</option>
                            @foreach($manualEmployees as $employee)
                                <option value="{{ $employee->id }}" @selected(($retryCreate ? old('employee_id', $selectedEmployeeId) : $selectedEmployeeId) == $employee->id)>{{ $employee->full_name }} ({{ $employee->employee_code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6">
                        <label for="manual_date" class="form-label fw-semibold">Clock-in date <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <input type="date" name="date" id="manual_date" class="form-control" value="{{ ($retryCreate ? old('date', $date) : $date) }}" required>
                    </div>
                    <div class="col-6 align-self-end">
                        <label for="manual_clock_in-display" class="form-label fw-semibold">{{ \App\Support\CompanyTime::inputLabel('Clock in') }}</label>
                        @include('tenant.partials.time-input', ['id' => 'manual_clock_in', 'name' => 'clock_in', 'label' => 'Clock in', 'value' => $retryCreate ? old('clock_in', '09:00') : '09:00', 'retainInput' => $retryCreate])
                    </div>
                    <div class="col-6">
                        <label for="manual_clock_out_date" class="form-label fw-semibold">Clock-out date</label>
                        <input type="date" name="clock_out_date" id="manual_clock_out_date" class="form-control" value="{{ $retryCreate ? old('clock_out_date', old('date', $date)) : $date }}">
                    </div>
                    <div class="col-6 align-self-end">
                        <label for="manual_clock_out-display" class="form-label fw-semibold">{{ \App\Support\CompanyTime::inputLabel('Clock out') }}</label>
                        @include('tenant.partials.time-input', ['id' => 'manual_clock_out', 'name' => 'clock_out', 'label' => 'Clock out', 'value' => $retryCreate ? old('clock_out', '18:00') : '18:00', 'retainInput' => $retryCreate])
                    </div>
                    <div class="col-12">
                        <div class="form-text mt-0">Choose the next date when work continues past midnight. The entry stays under its starting date.</div>
                    </div>
                    <div class="col-12">
                        <label for="manual_status" class="form-label fw-semibold">Attendance status <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <select name="status" id="manual_status" class="form-select" required>
                            @foreach(['present' => 'Present', 'late' => 'Late Arrival', 'half_day' => 'Half Day', 'on_leave' => 'On Leave', 'absent' => 'Absent', 'holiday' => 'Holiday'] as $status => $label)
                                <option value="{{ $status }}" @selected(($retryCreate ? old('status', 'present') : 'present') === $status)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="manual_notes" class="form-label fw-semibold">Notes</label>
                        <textarea name="notes" id="manual_notes" class="form-control" rows="2" maxlength="500">{{ $retryCreate ? old('notes') : '' }}</textarea>
                    </div>
                </div>
                @include('tenant.attendance.partials.break-fields', ['breakKey' => 'create', 'retainBreakInput' => $retryCreate])
                @include('tenant.attendance.partials.manual-review', ['reviewKey' => 'create', 'retainInput' => $retryCreate, 'savedReason' => ''])
                </div>
                <div class="modal-footer">
                    @include('tenant.attendance.partials.manual-time-summary')
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Attendance</button>
                </div>
            </form>
    </div>
</div>
@endif
