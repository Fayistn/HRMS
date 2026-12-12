@extends('tenant.layouts.app')

@section('title', 'Security Audit Trail')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">Security Audit Trail</h3>
        <p class="text-secondary mb-0">Forensic, tamper-evident record of administrative and system activities across your company portal.</p>
    </div>
</div>

<!-- Filters -->
<div class="card-custom p-3 mb-4 shadow-sm">
    <form method="GET" action="{{ route('tenant.audit_logs.index') }}" class="row g-2 align-items-center">
        <div class="col-12 col-md-3">
            <input type="text" name="action" value="{{ request('action') }}" class="form-control" placeholder="Filter action (e.g. asset, salary)...">
        </div>
        <div class="col-12 col-md-3">
            <select name="user_id" class="form-select">
                <option value="">All Actors / Users</option>
                @foreach($users as $u)
                    <option value="{{ $u->id }}" {{ request('user_id') == $u->id ? 'selected' : '' }}>
                        {{ $u->name }} ({{ $u->email }})
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-2">
            <input type="date" name="start_date" value="{{ request('start_date') }}" class="form-control" placeholder="From Date">
        </div>
        <div class="col-12 col-md-2">
            <input type="date" name="end_date" value="{{ request('end_date') }}" class="form-control" placeholder="To Date">
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100">Filter</button>
            @if(request()->anyFilled(['action', 'user_id', 'start_date', 'end_date']))
                <a href="{{ route('tenant.audit_logs.index') }}" class="btn btn-light border" title="Reset Filters"><i class="bi bi-x-lg"></i></a>
            @endif
        </div>
    </form>
</div>

<!-- Audit Log Table -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Actor (User)</th>
                    <th>Action</th>
                    <th>IP Address & Client</th>
                    <th class="text-end">Changes Snapshot</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                <tr>
                    <td>
                        <span class="fw-semibold text-dark d-block">{{ $log->created_at?->format('d M Y, '.\App\Support\CompanyTime::pattern(true)) }}</span>
                        <small class="text-muted">{{ $log->created_at?->diffForHumans() }}</small>
                    </td>
                    <td>
                        @if($log->user)
                            <div class="d-flex align-items-center gap-2">
                                <div class="avatar-placeholder avatar-sm" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                    {{ strtoupper(substr($log->user->name, 0, 1)) }}
                                </div>
                                <div>
                                    <strong class="text-dark d-block small">{{ $log->user->name }}</strong>
                                    <small class="text-muted" style="font-size: 0.75rem;">{{ $log->user->email }}</small>
                                </div>
                            </div>
                        @else
                            <span class="badge bg-light text-muted border">System Automated</span>
                        @endif
                    </td>
                    <td>
                        <span class="badge {{ $log->action_badge_class }} font-monospace">
                            {{ $log->action }}
                        </span>
                    </td>
                    <td>
                        <div class="small">
                            <span class="font-monospace text-dark d-block">{{ $log->ip_address ?? '127.0.0.1' }}</span>
                            <small class="text-muted text-truncate d-inline-block" style="max-width: 250px;" title="{{ $log->user_agent }}">
                                {{ $log->user_agent ?? '—' }}
                            </small>
                        </div>
                    </td>
                    <td class="text-end">
                        @if(!empty($log->old_values) || !empty($log->new_values))
                            <button type="button" class="btn btn-sm btn-light border text-primary view-diff-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#diffModal"
                                data-action="{{ $log->action }}"
                                data-timestamp="{{ $log->created_at?->format('d M Y, '.\App\Support\CompanyTime::pattern(true)) }}"
                                data-actor="{{ $log->user?->name ?? 'System' }}"
                                data-old-values='@json($log->old_values)'
                                data-new-values='@json($log->new_values)'>
                                <i class="bi bi-code-square me-1"></i> View Changes
                            </button>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-center py-5 text-secondary">
                        <i class="bi bi-shield-check fs-1 text-muted d-block mb-3"></i>
                        No audit log records found.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($logs->hasPages())
    <div class="p-3 d-flex justify-content-center border-top">
        {{ $logs->links() }}
    </div>
    @endif
</div>

<!-- Modal: View Data Diff Snapshot -->
<div class="modal fade" id="diffModal" tabindex="-1" aria-labelledby="diffModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="diffModalLabel">Audit Log Snapshot</h5>
                    <small class="text-muted" id="modalMeta">—</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-6">
                        <h6 class="fw-bold text-danger border-bottom pb-2 mb-2">Previous State (Before)</h6>
                        <pre id="oldJsonView" class="p-3 bg-light rounded border small font-monospace" style="max-height: 350px; overflow-y: auto;"></pre>
                    </div>
                    <div class="col-6">
                        <h6 class="fw-bold text-success border-bottom pb-2 mb-2">Updated State (After)</h6>
                        <pre id="newJsonView" class="p-3 bg-light rounded border small font-monospace" style="max-height: 350px; overflow-y: auto;"></pre>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('.view-diff-btn').on('click', function() {
            const action = $(this).data('action');
            const actor = $(this).data('actor');
            const timestamp = $(this).data('timestamp');
            const oldValues = $(this).data('old-values');
            const newValues = $(this).data('new-values');

            $('#modalMeta').text(`Action: ${action} • Performed by: ${actor} on ${timestamp}`);
            $('#oldJsonView').text(oldValues ? JSON.stringify(oldValues, null, 2) : '(None - New Record)');
            $('#newJsonView').text(newValues ? JSON.stringify(newValues, null, 2) : '(None - Deleted Record)');
        });
    });
</script>
@endpush
