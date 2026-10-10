<div class="daily-break-fields mb-3">
    <label class="form-label" for="break-minutes-{{ $breakKey }}">Unpaid break (minutes)</label>
    <input type="number" name="break_minutes" id="break-minutes-{{ $breakKey }}" class="form-control" min="0" max="1440" step="1" placeholder="Scheduled break" value="{{ $retainBreakInput ? old('break_minutes') : '' }}" aria-describedby="break-help-{{ $breakKey }}">
    <div id="break-help-{{ $breakKey }}" class="form-text">Leave blank to use the scheduled break, capped at attendance time. Enter 0 if no break was taken. <span class="break-limit"></span></div>
</div>
