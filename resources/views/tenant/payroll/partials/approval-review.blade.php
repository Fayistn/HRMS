@php($reviewGroups = \App\Support\PayrollReviewSummary::groups($payroll))
<section class="card-custom p-3 p-md-4 mb-4" id="payrollApprovalReview">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h5 class="mb-0">Review before approval</h5>
        <span class="badge {{ $reviewGroups ? 'bg-warning-subtle text-warning-emphasis' : 'bg-success-subtle text-success' }}">{{ $reviewGroups ? count($payroll->review_issues).' checks pending' : 'Ready for final review' }}</span>
    </div>
    @if($reviewGroups)
        <p class="small text-secondary">Resolve these checks before approving payroll.</p>
        <div class="d-grid gap-2 mb-3">
        @foreach($reviewGroups as $group)
            <div class="border rounded-3 p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div><strong>{{ $group['name'] }}</strong>@if($group['name'] !== $group['code'])<small class="d-block text-secondary">{{ $group['code'] }}</small>@endif</div>
                    <button class="btn btn-sm btn-light border" type="button" data-bs-toggle="collapse" data-bs-target="#payroll-review-details-{{ $loop->index }}" aria-expanded="false" aria-controls="payroll-review-details-{{ $loop->index }}">View details <i class="bi bi-chevron-down ms-1" aria-hidden="true"></i></button>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    @if($group['ot'])<span class="badge bg-warning-subtle text-warning-emphasis fw-normal">OT confirmation · {{ $group['ot'] }} {{ $group['ot'] === 1 ? 'entry' : 'entries' }}</span>@endif
                    @if($group['attendance'])<span class="badge bg-warning-subtle text-warning-emphasis fw-normal">Unmarked attendance · {{ $group['attendance'] }} {{ $group['attendance'] === 1 ? 'day' : 'days' }}</span>@endif
                    @if($group['salary'])<span class="badge bg-warning-subtle text-warning-emphasis fw-normal">Salary setup · {{ $group['salary'] }} {{ $group['salary'] === 1 ? 'check' : 'checks' }}</span>@endif
                    @if($group['other'])<span class="badge bg-light text-secondary border fw-normal">Other checks · {{ $group['other'] }}</span>@endif
                </div>
                <div class="collapse" id="payroll-review-details-{{ $loop->index }}"><ul class="small text-secondary mt-3 mb-0 ps-3">@foreach($group['issues'] as $message)<li class="mb-1">{{ $message }}</li>@endforeach</ul></div>
            </div>
        @endforeach
        </div>
        @if(collect($reviewGroups)->sum('ot'))<button class="btn btn-sm btn-outline-primary mb-3" type="button" data-review-overtime aria-controls="overtimeReview">Review overtime <i class="bi bi-arrow-down ms-1" aria-hidden="true"></i></button>@endif
    @else
        <p class="text-success small">Recorded inputs passed the completeness checks. Review each salary and deduction below.</p>
    @endif
    <div class="border-top pt-3">
        @if(!$payroll->input_fingerprint)<div class="alert alert-warning py-2 small">Attendance inputs or correction requests changed. Recalculate this draft before approval.</div>@endif
        <p class="small text-secondary">OT confirmations refresh drafts automatically. Recalculate after other changes and review company settings before approval.</p>
        <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('process_payroll'))<form method="POST" action="{{ route('tenant.payroll.generate') }}">@csrf<input type="hidden" name="month" value="{{ $payroll->month }}"><input type="hidden" name="year" value="{{ $payroll->year }}"><button class="btn btn-outline-primary">Recalculate draft</button></form>@endif
            @if(auth()->user()->hasPermission('approve_payroll') || auth()->user()->hasPermission('process_payroll'))<form method="POST" action="{{ route('tenant.payroll.approve',$payroll) }}">@csrf<button type="button" class="btn btn-primary confirm-action" data-confirm-title="Approve payroll?" data-confirm-text="Confirm that you reviewed all salaries and applicable deductions. Approved results will be locked and payslips published." @disabled(!empty($payroll->review_issues) || !$payroll->input_fingerprint)>Approve and publish payslips</button></form>@endif
            @if(auth()->user()->hasPermission('manage_attendance'))<a class="btn btn-light border" href="{{ route('tenant.attendance.corrections.index') }}">Attendance Corrections</a>@endif
            @if(auth()->user()->hasPermission('manage_settings'))<a class="btn btn-light border" href="{{ route('tenant.settings.index') }}">Company settings</a>@endif
        </div>
    </div>
</section>
