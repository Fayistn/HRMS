@extends('tenant.layouts.app')
@section('title', 'Attendance settings')
@section('content')
<div class="d-flex justify-content-between align-items-start gap-3 mb-4">
    <div><h2 class="fw-bold">Attendance settings</h2><p class="text-secondary mb-0">Choose where employees can clock in and out.</p></div>
    <a href="{{ route('tenant.attendance.index') }}" class="btn btn-outline-secondary">Attendance records</a>
</div>
<div class="alert {{ $policy['enabled'] ? 'alert-success' : 'alert-warning' }}">
    <i class="bi {{ $policy['enabled'] ? 'bi-shield-check' : 'bi-shield-exclamation' }} me-2"></i>
    <strong>{{ $policy['enabled'] ? 'Attendance protection enabled' : 'Unrestricted—setup required' }}</strong>
    @unless($policy['enabled'])<div class="small mt-1">Save your policy, configure an office, pass Test verification at the office, then enable protection.</div>@endunless
</div>
<div id="verification-test-result" class="alert d-none" role="status" aria-live="polite"></div>
<div class="card-custom">
    <h5>Verification policy</h5>
    <form method="POST" action="{{ route('tenant.attendance.settings.update') }}" class="row g-3 mt-1">@csrf @method('PUT')
        <div class="col-md-6"><label class="form-label" for="policy-method">Office verification</label><select id="policy-method" name="method" class="form-select" required>
            @foreach(['location' => 'Office location', 'network' => 'Office network', 'both' => 'Location and network'] as $key => $label)<option value="{{ $key }}" @selected(old('method', $policy['method']) === $key)>{{ $label }}</option>@endforeach
        </select><div class="form-text">Both means location and network must match the same office.</div></div>
        <div class="col-md-3"><label for="policy-accuracy" class="form-label">Maximum location uncertainty</label><div class="input-group"><input id="policy-accuracy" name="max_accuracy" type="number" class="form-control" min="1" max="1000" required value="{{ old('max_accuracy', $policy['max_accuracy']) }}"><span class="input-group-text">metres</span></div></div>
        <div class="col-md-3 d-flex align-items-center"><div class="form-check form-switch"><input type="hidden" name="enabled" value="0"><input id="policy-enabled" name="enabled" value="1" type="checkbox" class="form-check-input" @checked($policy['enabled'])><label for="policy-enabled" class="form-check-label">Enable protection</label></div></div>
        <div class="col-12"><button class="btn btn-primary">Save policy</button></div>
    </form>
</div>
<div class="card-custom">
    <h5>Approved offices</h5><p class="small text-secondary">Use the office coordinates and public internet IP addresses. Location is checked only when a punch is attempted. Save office changes before testing; saving resets the previous test.</p>
    @forelse($branches as $branch)
        @php($office = $branch->attendance_verification ?? [])
        <div class="border rounded-3 p-3 mb-3">
            <div class="d-flex justify-content-between gap-2 mb-3"><strong>{{ $branch->name }}</strong><span class="badge {{ app(\App\Services\Tenant\AttendancePolicyService::class)->tested($office, $policy) ? 'bg-success' : 'bg-secondary' }}">{{ app(\App\Services\Tenant\AttendancePolicyService::class)->tested($office, $policy) ? 'Test passed' : 'Test required' }}</span></div>
            <form action="{{ route('tenant.attendance.settings.branch', $branch) }}" method="POST" class="row g-3">@csrf @method('PUT')
                <div class="col-sm-4"><label class="form-label" for="office-lat-{{ $branch->id }}">Latitude</label><input id="office-lat-{{ $branch->id }}" name="latitude" type="number" step="any" min="-90" max="90" class="form-control" value="{{ $office['latitude'] ?? '' }}"></div>
                <div class="col-sm-4"><label class="form-label" for="office-lon-{{ $branch->id }}">Longitude</label><input id="office-lon-{{ $branch->id }}" name="longitude" type="number" step="any" min="-180" max="180" class="form-control" value="{{ $office['longitude'] ?? '' }}"></div>
                <div class="col-sm-4"><label class="form-label" for="office-radius-{{ $branch->id }}">Allowed radius (metres)</label><input id="office-radius-{{ $branch->id }}" name="radius" type="number" min="10" max="5000" required class="form-control" value="{{ $office['radius'] ?? 150 }}"></div>
                <div class="col-12"><label class="form-label" for="office-networks-{{ $branch->id }}">Office public IP addresses / ranges</label><textarea id="office-networks-{{ $branch->id }}" name="networks" rows="2" class="form-control" maxlength="5000">{{ implode("\n", $office['networks'] ?? []) }}</textarea><div class="form-text">One address, CIDR block or start-end range per line. A stable public IP is recommended.</div></div>
                <div class="col-12 d-flex flex-wrap gap-2"><button class="btn btn-outline-primary">Save office</button><button type="button" class="btn btn-primary" data-test-verification="{{ route('tenant.attendance.settings.test', $branch) }}" data-requires-location="{{ $policy['method'] !== 'network' ? '1' : '0' }}">Test verification</button><button type="button" class="btn btn-outline-secondary" data-office-position="{{ $branch->id }}">Use my current location</button></div>
            </form>
        </div>
    @empty
        <p class="text-secondary mb-0">Create a branch before configuring an approved office.</p>
    @endforelse
</div>
<div class="card-custom">
    <h5>Employee attendance arrangements</h5><p class="small text-secondary">Office is the default. Only an administrator can authorise remote work, field work or additional offices.</p>
    <form method="POST" action="{{ route('tenant.attendance.arrangements.store') }}" class="row g-3">@csrf
        <div class="col-md-6"><label class="form-label" for="arrangement-employee">Employee</label><select id="arrangement-employee" name="employee_id" required class="form-select"><option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }} · {{ $employee->employee_code }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label" for="arrangement-mode">Arrangement</label><select id="arrangement-mode" name="mode" class="form-select" required><option value="office">Office</option><option value="remote">Remote—approved offsite work</option><option value="field">Field—capture punch location</option></select></div>
        <div class="col-md-6"><label class="form-label" for="arrangement-start">From</label><input id="arrangement-start" type="date" name="starts_on" required class="form-control"></div>
        <div class="col-md-6"><label class="form-label" for="arrangement-end">Until</label><input id="arrangement-end" type="date" name="ends_on" class="form-control"><div class="form-text">Leave blank for ongoing permission.</div></div>
        <div class="col-md-6"><label for="arrangement-branches" class="form-label">Additional approved offices</label><select id="arrangement-branches" name="branch_ids[]" multiple class="form-select" size="3">@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select><div class="form-text">The assigned branch is always included for office attendance.</div></div>
        <div class="col-md-6"><label class="form-label" for="arrangement-reason">Reason</label><textarea id="arrangement-reason" name="reason" rows="3" required maxlength="500" class="form-control"></textarea></div>
        <div class="col-12"><button class="btn btn-primary">Save arrangement</button></div>
    </form>
    <div class="table-responsive mt-4"><table class="table mb-0"><thead><tr><th>Employee</th><th>Arrangement</th><th>Dates</th><th>Reason</th><th></th></tr></thead><tbody>
        @forelse($arrangements as $arrangement)<tr><td>{{ $arrangement->employee?->full_name ?? 'Archived employee' }}</td><td>{{ ucfirst($arrangement->mode) }}</td><td>{{ $arrangement->starts_on->format('d M Y') }} – {{ $arrangement->ends_on?->format('d M Y') ?? 'Ongoing' }}</td><td>{{ $arrangement->reason }}</td><td><form method="POST" action="{{ route('tenant.attendance.arrangements.destroy', $arrangement) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger confirm-action" data-confirm-title="Remove arrangement?" data-confirm-text="The employee returns to the default office policy. Open sessions retain their saved policy.">Remove</button></form></td></tr>@empty<tr><td colspan="5" class="text-secondary">No additional arrangements.</td></tr>@endforelse
    </tbody></table></div><div class="mt-3">{{ $arrangements->links() }}</div>
</div>
@endsection
