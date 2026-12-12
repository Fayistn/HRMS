@php($interval = $correction?->requested_interval ?? [])
<div class="row g-3">
    <div class="col-sm-6"><label for="correction-date-{{ $formId }}" class="form-label">Clock-in date</label><input id="correction-date-{{ $formId }}" type="date" class="form-control" name="date" required value="{{ $correction?->date->toDateString() ?? old('date') }}" @readonly($correction !== null)></div>
    <div class="col-sm-6"><label class="form-label" for="correction-in-{{ $formId }}-display">Clock in</label>@include('tenant.partials.time-input', ['name' => 'clock_in', 'id' => 'correction-in-'.$formId, 'label' => 'Clock in', 'value' => $interval['clock_in'] ?? old('clock_in')])</div>
    <div class="col-sm-6"><label for="correction-outdate-{{ $formId }}" class="form-label">Clock-out date</label><input id="correction-outdate-{{ $formId }}" name="clock_out_date" type="date" class="form-control" value="{{ $interval['clock_out_date'] ?? old('clock_out_date') }}"></div>
    <div class="col-sm-6"><label class="form-label" for="correction-out-{{ $formId }}-display">Clock out</label>@include('tenant.partials.time-input', ['name' => 'clock_out', 'id' => 'correction-out-'.$formId, 'label' => 'Clock out', 'value' => $interval['clock_out'] ?? old('clock_out'), 'defaultPeriod' => 'PM'])</div>
    <div class="col-12 small text-secondary">Enter the missing punch, or both times. Attendance belongs to its starting date. Choose the next date if work continued past midnight.</div>
    <div class="col-12"><label class="form-label" for="correction-reason-{{ $formId }}">Reason</label><textarea id="correction-reason-{{ $formId }}" name="reason" class="form-control" rows="2" maxlength="500" required>{{ $correction?->reason ?? old('reason') }}</textarea></div>
    <input type="hidden" name="verification_attempt_id" value="{{ $correction?->verification_attempt_id ?? $attempt?->id }}">
</div>
