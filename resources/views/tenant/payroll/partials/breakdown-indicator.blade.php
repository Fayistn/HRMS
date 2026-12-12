<span class="salary-indicator {{ $indicatorClass ?? '' }}" tabindex="0" role="button"
    data-bs-toggle="tooltip" data-bs-title="{{ $hint }}" aria-label="{{ $hint }}">
    <i class="bi {{ $icon }}" aria-hidden="true"></i>
    <span>{{ $value }}</span>
    @if($pending ?? false)<i class="bi bi-exclamation-circle salary-review-icon text-warning-emphasis" aria-hidden="true"></i>@endif
</span>
