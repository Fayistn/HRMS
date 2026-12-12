@if($changeValue === null)
    <span class="text-secondary">Not recorded</span>
@elseif($changeKind === 'money')
    {{ request()->attributes->get('tenant')?->currency }} {{ number_format((float) $changeValue, 2) }}
@elseif(!($changeValue['enabled'] ?? false))
    Disabled
@elseif(($changeValue['rate_method'] ?? 'fixed') === 'fixed')
    {{ $changeValue['hourly_rate'] === null ? 'Rate unavailable' : request()->attributes->get('tenant')?->currency.' '.number_format((float) $changeValue['hourly_rate'], 2).'/hour' }}
@else
    {{ $changeValue['percentage'] ?? 'Unknown' }}% of basic hourly pay
    @if(($changeValue['rate_basis'] ?? null) === 'calendar_schedule')
        <small class="d-block text-secondary">Calendar days × scheduled working hours</small>
    @else
        <small class="d-block text-secondary">Saved basis: {{ $changeValue['base_monthly_hours'] ?? 'Unknown' }} hours/month · Basic salary {{ request()->attributes->get('tenant')?->currency }} {{ $changeValue['basic_monthly_salary'] ?? 'Unknown' }}</small>
        <small class="d-block text-secondary">Saved hourly rates: basic {{ $changeValue['basic_hourly_rate'] ?? 'Unknown' }} · OT {{ $changeValue['hourly_rate'] ?? 'Unknown' }} {{ request()->attributes->get('tenant')?->currency }}</small>
    @endif
@endif
