@if(($overtimePolicy['enabled'] ?? false) && ($overtimePolicy['rate_method'] ?? null) === 'percentage')
    <small class="text-secondary d-block">{{ $overtimePolicy['percentage'] }}% of basic hourly pay</small>
    @if(($overtimePolicy['rate_basis'] ?? null) === 'calendar_schedule')
        <small class="text-secondary d-block">Calendar days × scheduled working hours</small>
    @elseif(isset($overtimePolicy['basic_monthly_salary'], $overtimePolicy['base_monthly_hours']))
        <small class="text-secondary d-block">Saved basis: {{ $overtimePolicy['basic_monthly_salary'] }} ÷ {{ $overtimePolicy['base_monthly_hours'] }} hours</small>
    @endif
@endif
