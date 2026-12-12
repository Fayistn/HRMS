@php
    $clockMode = \App\Support\CompanyTime::mode();
    $clockValue = is_string($value ?? null) ? substr($value, 0, 5) : '';
    $clockHour = $clockValue !== '' ? (int) substr($clockValue, 0, 2) : 0;
    $clockPeriod = $clockValue === '' ? ($defaultPeriod ?? 'AM') : ($clockHour >= 12 ? 'PM' : 'AM');
    $clockText = $clockValue === '' ? '' : ($clockMode === '12' ? sprintf('%02d:%s', ($clockHour % 12) ?: 12, substr($clockValue, 3, 2)) : $clockValue);
    $clockRequired = $required ?? false;
    if (($retainInput ?? false) && old($name.'_format') === $clockMode && is_string(old($name.'_display'))) {
        $clockText = old($name.'_display');
        $clockPeriod = is_string(old($name.'_period')) ? old($name.'_period') : $clockPeriod;
    }
@endphp
<div data-clock-input data-clock-format="{{ $clockMode }}" data-clock-retain="{{ ($retainInput ?? false) ? '1' : '0' }}" data-clock-label="{{ $label }}">
    <input type="hidden" id="{{ $id }}" name="{{ $name }}" value="{{ $clockValue }}" data-clock-value>
    <input type="hidden" name="{{ $name }}_format" value="{{ $clockMode }}">
    <div class="input-group flex-nowrap">
        <input type="text" id="{{ $id }}-display" name="{{ $name }}_display" value="{{ $clockText }}" class="form-control" data-clock-text autocomplete="off" placeholder="{{ $clockMode === '12' ? 'hh:mm' : 'HH:mm' }}" maxlength="5" aria-label="{{ $label }}{{ $clockMode === '24' ? ' (24-hour)' : '' }}" @required($clockRequired)>
        @if($clockMode === '12')
            <select name="{{ $name }}_period" class="form-select flex-grow-0" style="width: 4.5rem; padding-left: .5rem; padding-right: 1.5rem;" data-clock-period aria-label="{{ $label }} AM or PM">
                <option value="AM" @selected($clockPeriod === 'AM')>AM</option>
                <option value="PM" @selected($clockPeriod === 'PM')>PM</option>
            </select>
        @endif
    </div>
</div>
