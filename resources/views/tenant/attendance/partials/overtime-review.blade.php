@php
    $canReviewOt = auth()->user()->hasAnyPermission(['manage_attendance', 'process_payroll']);
    $otCurrency = request()->attributes->get('tenant')?->currency;
    $otTimezone = request()->attributes->get('tenant')?->timezone ?: config('app.timezone');
    $otPending = collect($overtimeRows)->where('needs_review', true)->count();
    $otEmployees = collect($overtimeRows)->map(fn ($row) => ['id' => $row['context']['employee_id'], 'name' => $row['employee']])->unique('id')->sortBy('name')->values();
@endphp
@if($canReviewOt || count($overtimeRows))
<section class="card-custom p-0 overflow-hidden mb-4" style="scroll-margin-top: 90px">
    <h2 class="h6 mb-0"><button type="button" class="btn w-100 p-3 text-start fw-semibold d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#overtimeReview" aria-expanded="false" aria-controls="overtimeReview">{{ $canReviewOt ? 'Overtime confirmation' : 'My overtime' }}<span>{{ $otPending ? $otPending.' to review' : count($overtimeRows).' '.(count($overtimeRows) === 1 ? 'entry' : 'entries') }} <i class="bi bi-chevron-down ms-2"></i></span></button></h2>
    <div class="collapse p-3" id="overtimeReview">
        <p class="small text-secondary">Working-day OT starts after the schedule’s threshold. All working minutes on company holidays and scheduled days off qualify. HR confirms payable minutes before payroll approval.</p>
        @if(!count($overtimeRows))
            <p class="mb-0 text-secondary">No OT entries to review in this selection. OT pay is configured through effective-dated hourly rates in Employees → Salary &amp; Benefits.</p>
        @else
            <div class="row g-3 mb-3">
                <div class="col-sm-5 col-lg-4">
                    <label class="form-label small" for="ot-review-filter">Confirmation</label>
                    <select id="ot-review-filter" class="form-select form-select-sm ot-review-filter">
                        <option value="all">All entries</option><option value="pending">Not confirmed</option><option value="confirmed">Confirmed</option>
                    </select>
                </div>
                <div class="col-sm-7 col-lg-5">
                    <label class="form-label small" for="ot-review-employee">Employee</label>
                    <select id="ot-review-employee" class="form-select form-select-sm ot-review-employee">
                        <option value="">All employees</option>
                        @foreach($otEmployees as $otEmployee)
                            <option value="{{ $otEmployee['id'] }}">{{ $otEmployee['name'] }}@if($otEmployees->where('name', $otEmployee['name'])->count() > 1) (ID {{ $otEmployee['id'] }})@endif</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="small text-secondary mb-2"><span class="ot-visible-count">{{ count($overtimeRows) }}</span> entries shown · Filtering clears selections hidden by the filter.</p>
            @if($canReviewOt)
                <form method="POST" action="{{ route('tenant.attendance.overtime.bulk') }}" class="ot-review-form">
                    @csrf
            @endif
            <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr>
                @if($canReviewOt)<th><input type="checkbox" class="form-check-input ot-select-all" aria-label="Select all reviewable overtime entries"></th>@endif
                <th>Employee / date</th><th>Day type</th><th>Eligible OT</th><th>Rate / hour</th><th>Estimated pay</th><th>Payable OT / review</th>
            </tr></thead><tbody>
            @foreach($overtimeRows as $ot)
                <tr class="ot-review-row" data-employee="{{ $ot['employee'] }}" data-employee-id="{{ $ot['context']['employee_id'] }}" data-date="{{ $ot['date'] }}" data-id="{{ $ot['attendance_id'] }}" data-confirmed="{{ $ot['review_valid'] ? 1 : 0 }}">
                    @if($canReviewOt)<td><input type="checkbox" class="form-check-input ot-select" aria-label="Select overtime for {{ $ot['employee'] }} on {{ $ot['date'] }}" @disabled($ot['error'] || $ot['locked'])></td>@endif
                    <td>{{ $ot['employee'] }}<small class="d-block text-secondary text-nowrap">{{ \Carbon\Carbon::parse($ot['date'])->format('d M · D') }}</small></td>
                    <td>{{ $ot['day_type'] }}</td><td class="text-nowrap">{{ $ot['error'] ? '—' : \App\Support\DurationFormatter::compact($ot['eligible_minutes']) }}</td>
                    <td>{{ $otCurrency }} {{ $ot['hourly_rate'] }}@include('tenant.employees._overtime_rate_details', ['overtimePolicy' => $ot['context']['salary']['policy'] ?? []])</td><td class="text-nowrap">{{ $otCurrency }} {{ $ot['estimated_pay'] }}</td>
                    <td style="min-width:220px">
                        @if($ot['error'])<span class="text-danger small">{{ $ot['error'] }}</span>
                        @else
                            <span class="small d-block {{ $ot['review_valid'] ? 'text-success' : 'text-secondary' }}">{{ $ot['review_valid'] ? 'Confirmed: '.\App\Support\DurationFormatter::compact($ot['payable_minutes']) : ($ot['eligible_minutes'] > 0 ? 'Not confirmed / requires review' : 'No payable OT') }}</span>
                            @if($ot['reason'])<small class="text-secondary d-block text-break">{{ $ot['reason'] }}</small>@endif
                            @if($ot['reviewed_at'])<small class="text-secondary d-block">Reviewed {{ \Carbon\Carbon::parse($ot['reviewed_at'])->timezone($otTimezone)->format('d M Y, '.\App\Support\CompanyTime::pattern()) }}</small>@endif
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
                <tr class="ot-empty-row d-none"><td colspan="{{ $canReviewOt ? 7 : 6 }}" class="text-center text-secondary py-4">No entries match these filters.</td></tr>
            </tbody></table></div>
            <p class="small text-secondary">Estimates are shown per entry. Payroll adds all contributions before rounding the final OT amount. Confirm up to 200 selected entries at a time.</p>
            @if($canReviewOt)<button type="submit" class="btn btn-primary ot-submit" disabled>Confirm selected OT</button><span class="small text-secondary ms-2">Existing payroll drafts recalculate automatically after confirmation.</span></form>@endif
        @endif
    </div>
</section>
@push('scripts')
<script src="{{ asset('js/overtime-review.js') }}"></script>
@endpush
@endif
