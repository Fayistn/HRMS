<div class="attendance-review border rounded-3 p-3 mb-3" aria-live="polite" data-saved-reason="{{ $savedReason }}">
    <div class="small text-secondary review-context">Select an employee and date to check this entry.</div>
    <div class="review-suggestion d-none mt-2">
        <span class="small fw-semibold"></span>
        <button type="button" class="btn btn-sm btn-outline-primary ms-2 apply-suggestion">Use suggested status</button>
    </div>
    <ul class="review-errors text-danger small ps-3 mt-2 mb-0 d-none"></ul>
    <ul class="review-warnings text-dark small ps-3 mt-2 mb-0 d-none"></ul>
    <button type="button" class="btn btn-sm btn-outline-secondary mt-2 review-retry d-none">Check again</button>
    <div class="saved-exception mt-2 small @if($savedReason === '') d-none @endif">
        <div class="fw-semibold">Previously saved reason for exception</div>
        <p class="saved-exception-text mb-0" style="white-space: pre-wrap">{{ $savedReason }}</p>
    </div>
    <div class="review-override d-none mt-3">
        <input type="hidden" name="override_confirmed" value="0">
        <label class="form-check mb-2">
            <input type="checkbox" name="override_confirmed" value="1" class="form-check-input" @checked($retainInput && old('override_confirmed'))>
            <span class="form-check-label small">I have checked this warning and confirm the HR exception.</span>
        </label>
        <label class="form-label fw-semibold small" for="{{ $reviewKey }}-override-reason">Reason for exception</label>
        <textarea id="{{ $reviewKey }}-override-reason" name="override_reason" class="form-control" rows="2" maxlength="500" placeholder="Explain why this status is correct." disabled>{{ $retainInput ? old('override_reason', $savedReason) : $savedReason }}</textarea>
    </div>
</div>
