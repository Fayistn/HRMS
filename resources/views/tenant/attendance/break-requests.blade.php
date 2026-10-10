@extends('tenant.layouts.app')
@section('title', $canReview ? 'Break Time Corrections' : 'My Break Time Corrections')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h3 class="fw-bold mb-1">{{ $canReview ? 'Break Time Corrections' : 'My Break Time Corrections' }}</h3>
        <p class="text-secondary mb-0">{{ $canReview ? 'Approve or reject employee requests to reduce an unpaid break.' : 'Your attendance changes only after HR approves your request.' }}</p>
    </div>
    <a href="{{ route('tenant.attendance.index') }}" class="btn btn-outline-secondary">Back to attendance</a>
</div>
<form method="GET" class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <label for="break-request-status" class="form-label mb-0">Status</label>
    <select id="break-request-status" name="status" class="form-select w-auto">
        @foreach(['all' => 'All requests', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <button type="submit" class="btn btn-primary">Filter</button>
</form>
<div class="row g-3">
    @forelse($requests as $breakRequest)
        <div class="col-12">
            <div class="card-custom p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                    <div>
                        @if($canReview)<strong>{{ $breakRequest->employee?->full_name ?? 'Archived employee' }}</strong> · @endif
                        {{ $breakRequest->attendance?->date->format('d M Y') ?? 'Removed attendance' }}
                    </div>
                    <span class="badge {{ $breakRequest->status === 'pending' ? 'bg-warning-subtle text-dark' : ($breakRequest->status === 'approved' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-dark') }} align-self-start">{{ ucfirst($breakRequest->status) }}</span>
                </div>
                <p class="mb-1">Original break: <strong>{{ $breakRequest->original_break_minutes ?? '—' }} min</strong> → Requested break: <strong>{{ $breakRequest->requested_break_minutes }} min</strong></p>
                @if($breakRequest->attendance?->recorded_minutes !== null)
                    <p class="small text-secondary mb-2">Recorded attendance: {{ $breakRequest->attendance->recorded_minutes }} min · Working time with requested break: {{ max(0, $breakRequest->attendance->recorded_minutes - $breakRequest->requested_break_minutes) }} min</p>
                @endif
                <p class="mb-2" style="white-space: pre-wrap">{{ $breakRequest->reason }}</p>
                @if($breakRequest->review_notes)<p class="text-secondary mb-0">HR response: {{ $breakRequest->review_notes }}</p>@endif
                @if($canReview && $breakRequest->status === 'pending')
                    <form method="POST" action="{{ route('tenant.attendance.breakRequests.review', $breakRequest) }}" class="border-top pt-3 mt-3">
                        @csrf
                        <label class="form-label" for="break-response-{{ $breakRequest->id }}">HR response <span class="required-field-marker rejection-required d-none">*</span> <span class="small text-secondary">(required for rejection)</span></label>
                        <textarea id="break-response-{{ $breakRequest->id }}" name="review_notes" class="form-control mb-2" rows="2" maxlength="500">{{ old('review_request_id') == $breakRequest->id ? old('review_notes') : '' }}</textarea>
                        <input type="hidden" name="review_request_id" value="{{ $breakRequest->id }}">
                        <p class="form-text mb-2">Approval recalculates working time, overtime and attendance status. Changed entries and locked payroll periods cannot be approved.</p>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" name="decision" value="approved" class="btn btn-success">Approve &amp; update attendance</button>
                            <button type="submit" name="decision" value="rejected" class="btn btn-outline-danger">Reject request</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="col-12"><div class="card-custom p-4 text-center text-secondary">No break time correction requests found.</div></div>
    @endforelse
</div>
@if($requests->hasPages())<div class="mt-3">{{ $requests->links() }}</div>@endif
@endsection
@push('scripts')
<script>
$(function () {
    $('[name="decision"]').on('click', function () {
        const rejecting = $(this).val() === 'rejected';
        const $form = $(this).closest('form');
        $form.find('[name="review_notes"]').prop('required', rejecting);
        $form.find('.rejection-required').toggleClass('d-none', !rejecting);
    });
});
</script>
@endpush
