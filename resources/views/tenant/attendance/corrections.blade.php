@extends('tenant.layouts.app')
@section('title', 'Attendance Corrections')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4"><div><h2 class="fw-bold">Attendance Corrections</h2><p class="text-secondary mb-0">{{ $canReview ? 'Review missing or unverified punches before they affect attendance.' : 'Request a missing punch or correct a punch that could not be verified.' }}</p></div><a class="btn btn-outline-secondary" href="{{ route('tenant.attendance.index') }}">Attendance records</a></div>
@if(auth()->user()->employee_id && auth()->user()->hasPermission('view_own_attendance'))
<div class="card-custom"><h5>Request a correction</h5><p class="text-secondary small">Attendance changes only after HR approves your request. Requested times and submission times are recorded separately.</p>
    @if($attempt)<div class="alert alert-warning">{{ $attempt->message }}</div>@endif
    <form action="{{ route('tenant.attendance.corrections.store') }}" method="POST">@csrf
        @include('tenant.attendance.partials.correction-fields', ['correction' => null, 'formId' => 'new'])
        <button class="btn btn-primary mt-3">Submit request</button>
    </form>
</div>
@endif
<div class="d-flex align-items-center gap-3 mb-3"><h5 class="mb-0">{{ $canReview ? 'Review requests' : 'My requests' }}</h5><form method="GET"><label for="correction-status" class="visually-hidden">Request status</label><select id="correction-status" name="status" class="form-select" onchange="this.form.submit()">@foreach(['all' => 'All statuses', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'] as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select></form></div>
@forelse($requests as $correction)
@php($interval = $correction->requested_interval)
<article class="card-custom">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2"><h5>{{ $correction->employee?->full_name ?? 'Archived employee' }} <small class="text-secondary">{{ $correction->employee?->employee_code }}</small></h5><span><span class="badge {{ match ($correction->status) {
        'approved' => 'bg-success',
        'pending' => 'bg-warning text-dark',
        'rejected' => 'bg-danger',
        default => 'bg-secondary',
    } }}">{{ ucfirst($correction->status) }}</span></span></div>
    <p class="mb-1"><strong>{{ $correction->date->format('d M Y · D') }}</strong> · In {{ isset($interval['clock_in']) ? \Carbon\Carbon::parse($interval['clock_in'])->format(\App\Support\CompanyTime::pattern()) : 'Unchanged' }} · Out {{ isset($interval['clock_out']) ? \Carbon\Carbon::parse($interval['clock_out'])->format(\App\Support\CompanyTime::pattern()) : 'Unchanged' }} {{ $interval['clock_out_date'] ?? '' }}</p>
    <p class="mb-1">{{ $correction->reason }}</p><p class="small text-secondary">Submitted {{ $correction->created_at->format('d M Y '.\App\Support\CompanyTime::pattern()) }} · Request #{{ $correction->id }}</p>
    @if($correction->attempt)<p class="small text-warning-emphasis"><i class="bi bi-shield-exclamation"></i> {{ $correction->attempt->message }}</p>@endif
    @if($correction->attempt && ($canReview || auth()->user()->employee_id === $correction->employee_id))
        <button type="button" class="btn btn-sm btn-link px-0 mb-2" data-bs-toggle="collapse" data-bs-target="#correction-evidence-{{ $correction->id }}">Verification details</button>
        <div class="collapse small text-secondary mb-3" id="correction-evidence-{{ $correction->id }}">
            IP: {{ $correction->attempt->evidence['ip'] ?? 'Unavailable' }}
            @if(isset($correction->attempt->evidence['location']))
                @php($failedLocation = $correction->attempt->evidence['location'])
                <div>Reported location: {{ $failedLocation[0] }}, {{ $failedLocation[1] }} · uncertainty {{ $failedLocation[2] }} m</div>
            @endif
        </div>
    @endif
    @if($correction->attendance)<p class="small text-secondary">Existing: {{ ucfirst(str_replace('_', ' ', $correction->attendance->status)) }} · In {{ $correction->attendance->clock_in ? \Carbon\Carbon::parse($correction->attendance->clock_in)->format(\App\Support\CompanyTime::pattern()) : '—' }} · Out {{ $correction->attendance->clock_out ? \Carbon\Carbon::parse($correction->attendance->clock_out)->format(\App\Support\CompanyTime::pattern()) : '—' }}</p>@endif
    @if($correction->review_notes)<p class="mb-2"><strong>HR:</strong> {{ $correction->review_notes }}</p>@endif
    @if($correction->reviewed_at)<p class="small text-secondary">Reviewed by {{ $correction->reviewer?->name ?? 'HR' }} · {{ $correction->reviewed_at->format('d M Y '.\App\Support\CompanyTime::pattern()) }}</p>@endif
    @if($correction->status === 'pending' && $canReview && auth()->user()->employee_id !== $correction->employee_id && auth()->id() !== $correction->requested_by)
        @php($preview = $previews[$correction->id])
        @foreach($preview['errors'] as $error)<div class="alert alert-danger py-2">{{ $error }}</div>@endforeach
        @foreach($preview['warnings'] as $warning)<div class="alert alert-warning py-2">{{ $warning }}</div>@endforeach
        @if(isset($preview['duration']['worked_minutes']))<p class="small">Proposed working time: <strong>{{ \App\Support\DurationFormatter::compact($preview['duration']['worked_minutes']) }}</strong> · Unpaid break: <strong>{{ \App\Support\DurationFormatter::compact($preview['duration']['break_minutes']) }}</strong></p>@endif
        <form method="POST" action="{{ route('tenant.attendance.corrections.review', $correction) }}">@csrf
            <input type="hidden" name="review_token" value="{{ app(\App\Services\Tenant\AttendanceCorrectionService::class)->reviewToken($correction, $preview) }}">
            <label class="form-label" for="correction-review-{{ $correction->id }}">HR notes (required when rejecting)</label><textarea id="correction-review-{{ $correction->id }}" name="review_notes" class="form-control mb-3" maxlength="500" rows="2"></textarea>
            <button name="decision" value="approved" class="btn btn-success" @disabled(count($preview['errors']) > 0)>Approve correction{{ $preview['warnings'] ? ' and listed exceptions' : '' }}</button><button name="decision" value="rejected" class="btn btn-outline-danger ms-2">Reject</button>
        </form>
    @elseif($correction->status === 'pending' && auth()->user()->employee_id === $correction->employee_id)
        <button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#edit-correction-{{ $correction->id }}">Edit request</button>
        <form class="d-inline" method="POST" action="{{ route('tenant.attendance.corrections.cancel', $correction) }}">@csrf @method('DELETE')<button class="btn btn-outline-danger confirm-action" data-confirm-title="Cancel request?" data-confirm-text="Attendance will stay unchanged.">Cancel request</button></form>
        <div class="collapse mt-3" id="edit-correction-{{ $correction->id }}"><form method="POST" action="{{ route('tenant.attendance.corrections.update', $correction) }}">@csrf @method('PUT')@include('tenant.attendance.partials.correction-fields', ['formId' => $correction->id])<button class="btn btn-primary mt-3">Update request</button></form></div>
    @endif
</article>
@empty<div class="card-custom text-secondary text-center">No attendance correction requests found.</div>@endforelse
{{ $requests->links() }}
@endsection
