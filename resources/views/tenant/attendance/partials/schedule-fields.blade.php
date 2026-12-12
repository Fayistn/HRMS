@php
    $formKey = $model ? 'edit-'.$model->id : 'create';
    $useOldInput = old('schedule_form') === $formKey;
    $fieldValue = fn ($name, $default) => $useOldInput ? old($name, $default) : $default;
    $timeValue = function (string $name, string $default) use ($fieldValue): string {
        $value = $fieldValue($name, $default);
        if (!is_string($value)) {
            return '';
        }
        return preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d:00\z/', $value) === 1
            ? substr($value, 0, 5)
            : $value;
    };
    $selectedDays = $fieldValue('working_days', $model?->working_days ?? [1, 2, 3, 4, 5]);
    $suggestedHalfDay = intdiv(($model?->standard_day_minutes ?? 480) + 1, 2);
    $storedHalfDay = $model?->half_day_minutes ?? $suggestedHalfDay;
    $validCustomHalfDay = $model && $storedHalfDay > 0 && $storedHalfDay < $model->standard_day_minutes && $storedHalfDay !== $suggestedHalfDay;
    $halfDayMode = $fieldValue('half_day_mode', $validCustomHalfDay ? 'custom' : 'auto');
    $storedOvertime = $model?->overtime_after_minutes ?? $model?->standard_day_minutes ?? 480;
    $customOvertime = $model && $storedOvertime !== $model->standard_day_minutes;
    $overtimeMode = $fieldValue('overtime_mode', $customOvertime ? 'custom' : 'auto');
@endphp

<input type="hidden" name="schedule_form" value="{{ $formKey }}">

<div class="row g-3">
    <div class="col-md-7">
        <label class="form-label fw-semibold" for="schedule-name-{{ $formKey }}">Schedule name</label>
        <input id="schedule-name-{{ $formKey }}" name="name" class="form-control" value="{{ $fieldValue('name', $model?->name) }}" placeholder="e.g. Office hours" required maxlength="100">
    </div>
    <div class="col-md-5">
        <label class="form-label fw-semibold" for="schedule-timezone-{{ $formKey }}">Time zone</label>
        <select id="schedule-timezone-{{ $formKey }}" name="timezone" class="form-select">
            <option value="">Use company time zone</option>
            @foreach($timezones as $timezone)
                @if($timezone !== 'UTC' || $model?->timezone === 'UTC')
                    <option value="{{ $timezone }}" @selected($fieldValue('timezone', $model?->timezone) === $timezone)>{{ $timezone === 'UTC' ? 'UTC (current)' : $timezone }}</option>
                @endif
            @endforeach
        </select>
    </div>

    <div class="col-12 pt-2">
        <div class="small fw-bold text-uppercase text-secondary">Shift hours</div>
    </div>
    <div class="col-sm-6 col-xxl-3">
        <label class="form-label fw-semibold" for="schedule-start-{{ $formKey }}-display">{{ \App\Support\CompanyTime::inputLabel('Start time') }}</label>
        @include('tenant.partials.time-input', ['id' => 'schedule-start-'.$formKey, 'name' => 'shift_start', 'label' => 'Start time', 'value' => $timeValue('shift_start', $model?->shift_start ?? '09:00'), 'required' => true, 'retainInput' => $useOldInput])
    </div>
    <div class="col-sm-6 col-xxl-3">
        <label class="form-label fw-semibold" for="schedule-end-{{ $formKey }}-display">{{ \App\Support\CompanyTime::inputLabel('End time') }}</label>
        @include('tenant.partials.time-input', ['id' => 'schedule-end-'.$formKey, 'name' => 'shift_end', 'label' => 'End time', 'value' => $timeValue('shift_end', $model?->shift_end ?? '18:00'), 'required' => true, 'retainInput' => $useOldInput])
    </div>
    <div class="col-sm-6 col-xxl-3">
        <label class="form-label fw-semibold" for="schedule-grace-{{ $formKey }}">Grace period</label>
        <div class="input-group">
            <input id="schedule-grace-{{ $formKey }}" type="number" name="grace_minutes" class="form-control" min="0" max="180" value="{{ $fieldValue('grace_minutes', $model?->grace_minutes ?? 15) }}" required>
            <span class="input-group-text">min</span>
        </div>
    </div>
    <div class="col-sm-6 col-xxl-3">
        <label class="form-label fw-semibold" for="schedule-break-{{ $formKey }}">Unpaid break</label>
        <div class="input-group">
            <input id="schedule-break-{{ $formKey }}" type="number" name="unpaid_break_minutes" class="form-control" min="0" max="480" value="{{ $fieldValue('unpaid_break_minutes', $model?->unpaid_break_minutes ?? 60) }}" required>
            <span class="input-group-text">min</span>
        </div>
        <div class="form-text">Default deduction. HR can record a smaller break for an attendance entry.</div>
    </div>

    <div class="col-12">
        <input type="hidden" name="ends_next_day" value="0">
        <label class="form-check mb-0">
            <input class="form-check-input" type="checkbox" name="ends_next_day" value="1" data-ends-next-day @checked($fieldValue('ends_next_day', $model?->ends_next_day ?? false))>
            <span class="form-check-label">Shift ends the next day</span>
        </label>
    </div>
    <div class="col-12 pt-2">
        <label class="form-label fw-semibold d-block mb-2">Working days <span class="text-danger" aria-hidden="true">*</span></label>
        <div class="d-flex flex-wrap gap-2">
            @foreach($dayNames as $number => $label)
                <input class="btn-check" type="checkbox" name="working_days[]" id="schedule-day-{{ $formKey }}-{{ $number }}" value="{{ $number }}" @checked(in_array($number, $selectedDays))>
                <label class="btn btn-outline-secondary btn-sm px-3" for="schedule-day-{{ $formKey }}-{{ $number }}">{{ $label }}</label>
            @endforeach
        </div>
    </div>

    <div class="col-12 pt-2">
        <div class="small fw-bold text-uppercase text-secondary">Daily thresholds</div>
    </div>
    <div class="col-sm-6 col-xxl-4">
        <label class="form-label fw-semibold" for="schedule-standard-{{ $formKey }}">Standard day</label>
        <div class="input-group">
            <input id="schedule-standard-{{ $formKey }}" type="number" class="form-control bg-light" data-standard-day-minutes value="{{ $model?->standard_day_minutes ?? 480 }}" readonly aria-describedby="schedule-standard-help-{{ $formKey }}">
            <span class="input-group-text">min</span>
        </div>
        <div id="schedule-standard-help-{{ $formKey }}" class="form-text">Shift length minus unpaid break.</div>
    </div>
    <div class="col-sm-6 col-xxl-4">
        <label class="form-label fw-semibold" for="schedule-half-day-{{ $formKey }}">Half-day limit</label>
        <div class="input-group">
            <input id="schedule-half-day-{{ $formKey }}" type="number" name="half_day_minutes" class="form-control" min="1" max="1440" value="{{ $fieldValue('half_day_minutes', $storedHalfDay) }}" @readonly($halfDayMode === 'auto') required aria-describedby="schedule-half-day-help-{{ $formKey }}">
            <span class="input-group-text">min</span>
        </div>
        <div id="schedule-half-day-help-{{ $formKey }}" class="form-text">This duration or less is recorded as Half Day. Defaults to half of the standard day.</div>
        <input type="hidden" name="half_day_mode" value="auto">
        <label class="form-check mt-2 mb-0">
            <input class="form-check-input" type="checkbox" name="half_day_mode" value="custom" data-custom-half-day @checked($halfDayMode === 'custom')>
            <span class="form-check-label small">Set a custom limit</span>
        </label>
    </div>
    <div class="col-sm-6 col-xxl-4">
        <label class="form-label fw-semibold" for="schedule-overtime-{{ $formKey }}">Overtime after</label>
        <div class="input-group">
            <input id="schedule-overtime-{{ $formKey }}" type="number" name="overtime_after_minutes" class="form-control" min="1" max="1440" value="{{ $fieldValue('overtime_after_minutes', $storedOvertime) }}" @readonly($overtimeMode === 'auto') required aria-describedby="schedule-overtime-help-{{ $formKey }}">
            <span class="input-group-text">min</span>
        </div>
        <div id="schedule-overtime-help-{{ $formKey }}" class="form-text">Defaults to the standard day. Unpaid break time is excluded.</div>
        <input type="hidden" name="overtime_mode" value="auto">
        <label class="form-check mt-2 mb-0">
            <input class="form-check-input" type="checkbox" name="overtime_mode" value="custom" data-custom-overtime @checked($overtimeMode === 'custom')>
            <span class="form-check-label small">Set a custom limit</span>
        </label>
    </div>

    <div class="col-12">
        <div class="d-flex flex-wrap gap-4 rounded-3 border bg-light px-3 py-2">
            <div>
                <input type="hidden" name="is_default" value="0">
                <label class="form-check m-0">
                    <input class="form-check-input" type="checkbox" name="is_default" value="1" @checked($fieldValue('is_default', $model?->is_default ?? false))>
                    <span class="form-check-label">Default for employees without an assignment</span>
                </label>
            </div>
            <div>
                <input type="hidden" name="is_active" value="0">
                <label class="form-check m-0">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($fieldValue('is_active', $model?->is_active ?? true))>
                    <span class="form-check-label">Active</span>
                </label>
            </div>
        </div>
    </div>
</div>
