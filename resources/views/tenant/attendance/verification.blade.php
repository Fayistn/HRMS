@extends('tenant.layouts.app')
@section('title', 'Attendance verification')
@section('content')
<div class="d-flex flex-wrap justify-content-between gap-3 mb-4"><div><h2>Attendance verification</h2><p class="text-secondary">{{ $attendance->employee?->full_name }} · {{ $attendance->date->format('d M Y') }}</p></div><a class="btn btn-outline-secondary align-self-start" href="{{ route('tenant.attendance.index', ['date' => $attendance->date->toDateString()]) }}">Attendance records</a></div>
@forelse($attendance->punches as $punch)
@php($proof = $punch->verification ?? [])
<div class="card-custom"><h5>{{ ucfirst(str_replace('_', ' ', $punch->event_type)) }}</h5><dl class="row mb-0">
    <dt class="col-sm-4">{{ ($proof['result'] ?? '') === 'approved_correction' ? 'Approved punch time' : 'Recorded at' }}</dt><dd class="col-sm-8">{{ \Carbon\Carbon::parse($punch->getRawOriginal('occurred_at_utc'), 'UTC')->setTimezone($punch->timezone)->format('d M Y '.\App\Support\CompanyTime::pattern()) }} · {{ $punch->timezone }}</dd>
    <dt class="col-sm-4">Verification</dt><dd class="col-sm-8">{{ ucfirst(str_replace('_', ' ', $proof['result'] ?? 'Historical verification unavailable')) }}</dd>
    @if(isset($proof['policy']['method']))<dt class="col-sm-4">Policy</dt><dd class="col-sm-8">{{ ucfirst($proof['policy']['arrangement']) }} · {{ ucfirst($proof['policy']['method']) }}</dd>@endif
    @if(isset($proof['branch_name']))
        <dt class="col-sm-4">Office</dt>
        <dd class="col-sm-8">{{ $proof['branch_name'] }}
            @if(isset($proof['distance_metres']))
                · {{ round($proof['distance_metres']) }} metres from office centre
            @endif
        </dd>
    @endif
    @if(isset($proof['location']))<dt class="col-sm-4">Punch location</dt><dd class="col-sm-8">{{ $proof['location'][0] }}, {{ $proof['location'][1] }} · uncertainty {{ $proof['location'][2] }} m</dd>@endif
    @if($punch->ip_address)<dt class="col-sm-4">IP address</dt><dd class="col-sm-8">{{ $punch->ip_address }}</dd>@endif
    <dt class="col-sm-4">Source</dt><dd class="col-sm-8">{{ ucfirst(str_replace('_', ' ', $punch->source)) }}</dd>
    @if(isset($proof['reviewed_at_utc']))
        <dt class="col-sm-4">Approved at</dt><dd class="col-sm-8">{{ \Carbon\Carbon::parse($proof['reviewed_at_utc'])->setTimezone($punch->timezone)->format('d M Y '.\App\Support\CompanyTime::pattern()) }} · Request #{{ $proof['request_id'] }}</dd>
    @endif
</dl></div>
@empty<div class="card-custom text-secondary">Historical verification details unavailable. This attendance has no saved punch evidence.</div>@endforelse
@endsection
