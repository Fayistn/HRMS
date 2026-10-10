@php
    $canReviewOt = auth()->user()->hasAnyPermission(['manage_attendance', 'process_payroll']);
    $otCurrency = request()->attributes->get('tenant')?->currency;
    $otTimezone = request()->attributes->get('tenant')?->timezone ?: config('app.timezone');
    $otPending = collect($overtimeRows)->where('needs_review', true)->count();
@endphp
@if($canReviewOt || count($overtimeRows))
<section class="card-custom p-0 overflow-hidden mb-4">
    <h2 class="h6 mb-0"><button type="button" class="btn w-100 p-3 text-start fw-semibold d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#overtimeReview" aria-expanded="false" aria-controls="overtimeReview">{{ $canReviewOt ? 'Overtime confirmation' : 'My overtime' }}<span>{{ $otPending ? $otPending.' to review' : count($overtimeRows).' '.(count($overtimeRows) === 1 ? 'entry' : 'entries') }} <i class="bi bi-chevron-down ms-2"></i></span></button></h2>
    <div class="collapse p-3" id="overtimeReview">
        <p class="small text-secondary">Working-day OT starts after the schedule’s threshold. All working minutes on company holidays and scheduled days off qualify. HR confirms payable minutes before payroll approval.</p>
        @if(!count($overtimeRows))
            <p class="mb-0 text-secondary">No OT entries to review in this selection. OT pay is configured through effective-dated hourly rates in Employees → Salary &amp; Benefits.</p>
        @else
            @if($canReviewOt)
                <form method="POST" action="{{ route('tenant.attendance.overtime.bulk') }}" class="ot-review-form">
                    @csrf
            @endif
            <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr>
                @if($canReviewOt)<th><input type="checkbox" class="form-check-input ot-select-all" aria-label="Select all reviewable overtime entries"></th>@endif
                <th>Employee / date</th><th>Day type</th><th>Eligible OT</th><th>Rate / hour</th><th>Estimated pay</th><th>Payable OT / review</th>
            </tr></thead><tbody>
            @foreach($overtimeRows as $ot)
                <tr class="ot-review-row">
                    @if($canReviewOt)<td><input type="checkbox" class="form-check-input ot-select" aria-label="Select overtime for {{ $ot['employee'] }} on {{ $ot['date'] }}" @disabled($ot['error'] || $ot['locked'])></td>@endif
                    <td>{{ $ot['employee'] }}<small class="d-block text-secondary text-nowrap">{{ \Carbon\Carbon::parse($ot['date'])->format('d M · D') }}</small></td>
                    <td>{{ $ot['day_type'] }}</td><td class="text-nowrap">{{ $ot['error'] ? '—' : \App\Support\DurationFormatter::compact($ot['eligible_minutes']) }}</td>
                    <td class="text-nowrap">{{ $otCurrency }} {{ $ot['hourly_rate'] }}</td><td class="text-nowrap">{{ $otCurrency }} {{ $ot['estimated_pay'] }}</td>
                    <td style="min-width:220px">
                        @if($ot['error'])<span class="text-danger small">{{ $ot['error'] }}</span>
                        @else
                            <span class="small d-block {{ $ot['review_valid'] ? 'text-success' : 'text-secondary' }}">{{ $ot['review_valid'] ? 'Confirmed: '.\App\Support\DurationFormatter::compact($ot['payable_minutes']) : ($ot['eligible_minutes'] > 0 ? 'Not confirmed / requires review' : 'No payable OT') }}</span>
                            @if($ot['reason'])<small class="text-secondary d-block text-break">{{ $ot['reason'] }}</small>@endif
                            @if($ot['reviewed_at'])<small class="text-secondary d-block">Reviewed {{ \Carbon\Carbon::parse($ot['reviewed_at'])->timezone($otTimezone)->format('d M Y H:i') }}</small>@endif
                            @if($canReviewOt && !$ot['locked'])
                                <input type="hidden" name="entries[{{ $ot['attendance_id'] }}][attendance_id]" value="{{ $ot['attendance_id'] }}" class="ot-entry" disabled>
                                <input type="hidden" name="entries[{{ $ot['attendance_id'] }}][context_token]" value="{{ hash('sha256', json_encode($ot['context'], JSON_THROW_ON_ERROR)) }}" class="ot-entry" disabled>
                                <label class="form-label small mt-1 mb-1" for="ot-minutes-{{ $ot['attendance_id'] }}">Payable minutes <span class="required-field-marker">*</span></label>
                                <input id="ot-minutes-{{ $ot['attendance_id'] }}" type="number" name="entries[{{ $ot['attendance_id'] }}][minutes]" value="{{ $ot['review_valid'] ? $ot['payable_minutes'] : $ot['eligible_minutes'] }}" min="0" max="{{ $ot['eligible_minutes'] }}" step="1" required class="form-control form-control-sm ot-entry ot-minutes" disabled>
                                <label class="form-label small mt-1 mb-1" for="ot-reason-{{ $ot['attendance_id'] }}">Reason <span class="required-field-marker ot-reason-marker d-none">*</span> <span class="small text-secondary">(required when reduced)</span></label>
                                <input id="ot-reason-{{ $ot['attendance_id'] }}" name="entries[{{ $ot['attendance_id'] }}][reason]" value="{{ $ot['reason'] }}" maxlength="500" class="form-control form-control-sm ot-entry ot-reason" disabled>
                            @endif
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody></table></div>
            <p class="small text-secondary">Estimates are shown per entry. Payroll adds all contributions before rounding the final OT amount. Confirm up to 200 selected entries at a time.</p>
            @if($canReviewOt)<button type="submit" class="btn btn-primary ot-submit" disabled>Confirm selected OT</button><span class="small text-secondary ms-2">Recalculate the draft after confirming.</span></form>@endif
        @endif
    </div>
</section>
@push('scripts')
<script>
$(function () {
    function updateReason(row) {
        const minutes = row.find('.ot-minutes');
        const reduced = Number(minutes.val()) < Number(minutes.attr('max'));
        row.find('.ot-reason').prop('required', reduced);
        row.find('.ot-reason-marker').toggleClass('d-none', !reduced);
    }
    $('.ot-minutes').on('input change', function () { updateReason($(this).closest('.ot-review-row')); });
    $('.ot-review-row').each(function () { updateReason($(this)); });
    $('.ot-select').on('change', function () {
        $(this).closest('.ot-review-row').find('.ot-entry').prop('disabled', !this.checked);
        const form = $(this).closest('.ot-review-form');
        form.find('.ot-submit').prop('disabled', !form.find('.ot-select:checked').length);
    });
    $('.ot-select-all').on('change', function () {
        const choices = $(this).closest('.ot-review-form').find('.ot-select:not(:disabled)');
        choices.prop('checked', false).trigger('change');
        if (this.checked) choices.slice(0, 200).prop('checked', true).trigger('change');
    });
});
</script>
@endpush
@endif
