@extends('tenant.layouts.app')

@section('title', 'Leave Management & Approvals')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">Leave Management & Approvals</h3>
        <p class="text-secondary mb-0">Apply for time off, monitor annual leave quotas, and manage team requests.</p>
    </div>
    <div class="d-flex gap-2">
        @if($loggedInEmployee && (auth()->user()->hasPermission('apply_leaves') || auth()->user()->hasRole('Company Admin')))
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#applyLeaveModal">
            <i class="bi bi-calendar-plus me-1"></i> Apply for Leave
        </button>
        @endif
    </div>
</div>

<!-- Employee Leave Balance Cards -->
@if($balances->isNotEmpty())
<div class="row g-3 mb-4">
    @foreach($balances as $bal)
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase tracking-wide">{{ $bal->leaveType->name }}</span>
                    <h3 class="fw-bold text-dark mb-0 mt-1">{{ $bal->remaining_days }} <span class="fs-6 text-muted fw-normal">days left</span></h3>
                </div>
                <span class="badge {{ $bal->leaveType->is_paid ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-secondary bg-opacity-10 text-secondary border' }} small">
                    {{ $bal->leaveType->is_paid ? 'Paid' : 'Unpaid' }}
                </span>
            </div>

            <div class="d-flex justify-content-between align-items-center small text-muted mb-2">
                <span>Used: <strong>{{ $bal->used_days }}</strong> days</span>
                @if($bal->pending_days > 0)
                    <span class="text-warning">Pending: <strong>{{ $bal->pending_days }}</strong></span>
                @endif
                <span>Quota: <strong>{{ $bal->allocated_days }}</strong></span>
            </div>

            <div class="progress" style="height: 6px;">
                <div class="progress-bar bg-primary" role="progressbar" style="width: {{ $bal->used_percentage }}%;" aria-valuenow="{{ $bal->used_percentage }}" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
        </div>
    </div>
    @endforeach
</div>
@endif

<!-- Main Leave Hub Navigation Tabs -->
<div class="card-custom p-0 overflow-hidden shadow-sm">
    <div class="card-header bg-white border-bottom p-3">
        <ul class="nav nav-pills card-header-pills gap-2" id="leaveTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active fw-semibold" id="my-requests-tab" data-bs-toggle="tab" data-bs-target="#my-requests" type="button" role="tab">
                    <i class="bi bi-person-lines-fill me-1"></i> My Leave Applications
                </button>
            </li>
            @if($canApprove)
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold position-relative" id="approval-queue-tab" data-bs-toggle="tab" data-bs-target="#approval-queue" type="button" role="tab">
                    <i class="bi bi-check2-square me-1"></i> Approval Queue
                    @if($pendingApprovals->count() > 0)
                        <span class="badge bg-danger ms-1 rounded-pill">{{ $pendingApprovals->count() }}</span>
                    @endif
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold" id="company-history-tab" data-bs-toggle="tab" data-bs-target="#company-history" type="button" role="tab">
                    <i class="bi bi-building me-1"></i> Company Leave Log
                </button>
            </li>
            @endif
        </ul>
    </div>

    <div class="tab-content p-3 p-md-4" id="leaveTabsContent">
        <!-- Tab 1: My Leave Applications -->
        <div class="tab-pane fade show active" id="my-requests" role="tabpanel">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Leave Category</th>
                            <th>Dates / Duration</th>
                            <th>Reason</th>
                            <th>Certificate</th>
                            <th>Status</th>
                            <th>Admin Remarks</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($myRequests && $myRequests->isNotEmpty())
                            @foreach($myRequests as $req)
                            <tr>
                                <td>
                                    <span class="fw-bold text-dark d-block">{{ $req->leaveType->name }}</span>
                                    <small class="text-muted">{{ $req->leaveType->is_paid ? 'Paid Time Off' : 'Unpaid' }}</small>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">
                                        {{ $req->start_date->format('d M Y') }} &rarr; {{ $req->end_date->format('d M Y') }}
                                    </div>
                                    <span class="badge bg-light text-dark border font-monospace small">
                                        {{ $req->total_days }} {{ Str::plural('day', $req->total_days) }}
                                    </span>
                                </td>
                                <td class="text-secondary" style="max-width: 250px;">
                                    <span class="text-truncate d-inline-block" style="max-width: 250px;" title="{{ $req->reason }}">
                                        {{ $req->reason }}
                                    </span>
                                </td>
                                <td>
                                    @if($req->document_path)
                                        <a href="{{ route('tenant.leaves.document', $req) }}" class="btn btn-sm btn-outline-primary" target="_blank" title="Download Document">
                                            <i class="bi bi-file-earmark-pdf me-1"></i> View Doc
                                        </a>
                                    @elseif($req->status === 'pending')
                                        <button type="button" class="btn btn-sm btn-outline-secondary" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#uploadDocModal" 
                                            data-id="{{ $req->id }}"
                                            title="Upload supporting document">
                                            <i class="bi bi-upload me-1"></i> Attach Doc
                                        </button>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                    @if($req->leaveType->requires_proof && !$req->document_path && $req->status === 'pending')
                                        <small class="d-block text-warning-emphasis mt-1"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Document recommended</small>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $req->status_badge_class }}">
                                        {{ $req->status_label }}
                                    </span>
                                </td>
                                <td>
                                    @if($req->admin_remarks)
                                        <small class="text-dark d-block">{{ $req->admin_remarks }}</small>
                                        @if($req->reviewer || $req->approver)
                                            <small class="text-muted" style="font-size: 0.75rem;">by {{ $req->reviewer?->name ?? $req->approver?->full_name }}</small>
                                        @endif
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if(in_array($req->status, ['pending', 'approved']))
                                    <form method="POST" action="{{ route('tenant.leaves.cancel', $req) }}" class="d-inline">
                                        @csrf
                                        <button type="button" class="btn btn-sm btn-light border text-danger confirm-action"
                                            data-confirm-title="Cancel Leave Request?"
                                            data-confirm-text="Are you sure you want to cancel this leave application? Your balance days will be restored."
                                            data-confirm-icon="warning"
                                            data-confirm-btn="Yes, Cancel Leave"
                                            data-confirm-color="#ef4444"
                                            title="Cancel Request">
                                            <i class="bi bi-x-circle me-1"></i> Cancel
                                        </button>
                                    </form>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        @else
                            <tr>
                                <td colspan="7" class="text-center py-5 text-secondary">
                                    <i class="bi bi-calendar2-x fs-1 text-muted d-block mb-3"></i>
                                    You have not submitted any leave applications yet.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @if($myRequests && $myRequests->hasPages())
            <div class="mt-4 d-flex justify-content-center">
                {{ $myRequests->links() }}
            </div>
            @endif
        </div>

        @if($canApprove)
        <!-- Tab 2: Approval Queue -->
        <div class="tab-pane fade" id="approval-queue" role="tabpanel">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Applicant Employee</th>
                            <th>Leave Category</th>
                            <th>Dates / Duration</th>
                            <th>Reason</th>
                            <th>Proof Document</th>
                            <th class="text-end">Approval Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pendingApprovals as $pending)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="avatar-placeholder avatar-sm">
                                        {{ strtoupper(substr($pending->employee->first_name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <a href="{{ route('tenant.employees.show', $pending->employee) }}" class="fw-semibold text-dark text-decoration-none">
                                            {{ $pending->employee->full_name }}
                                        </a>
                                        <small class="text-muted d-block font-monospace">{{ $pending->employee->employee_code }} • {{ $pending->employee->department?->name ?? '—' }}</small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="fw-bold text-dark d-block">{{ $pending->leaveType->name }}</span>
                                <small class="text-muted">{{ $pending->leaveType->is_paid ? 'Paid' : 'Unpaid' }}</small>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">
                                    {{ $pending->start_date->format('d M Y') }} &rarr; {{ $pending->end_date->format('d M Y') }}
                                </div>
                                <span class="badge bg-light text-dark border font-monospace small">
                                    {{ $pending->total_days }} {{ Str::plural('day', $pending->total_days) }}
                                </span>
                            </td>
                            <td class="text-secondary" style="max-width: 250px;">
                                <span title="{{ $pending->reason }}">{{ $pending->reason }}</span>
                            </td>
                            <td>
                                @if($pending->document_path)
                                    <a href="{{ route('tenant.leaves.document', $pending) }}" class="btn btn-sm btn-outline-primary" target="_blank">
                                        <i class="bi bi-file-earmark-pdf"></i> Certificate
                                    </a>
                                @else
                                    @if($pending->leaveType->requires_proof)
                                        <span class="small text-warning-emphasis"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Document recommended</span>
                                        <small class="d-block text-muted">Not attached</small>
                                    @else
                                        <span class="text-muted small">None</span>
                                    @endif
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="btn-group">
                                    <button type="button" class="btn btn-sm btn-success" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#approveModal"
                                        data-id="{{ $pending->id }}"
                                        data-employee="{{ $pending->employee->full_name }}"
                                        data-type="{{ $pending->leaveType->name }}"
                                        data-days="{{ $pending->total_days }}"
                                        data-proof-missing="{{ $pending->leaveType->requires_proof && !$pending->document_path ? '1' : '0' }}"
                                        title="Approve Leave">
                                        <i class="bi bi-check-lg me-1"></i> Approve
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#rejectModal"
                                        data-id="{{ $pending->id }}"
                                        data-employee="{{ $pending->employee->full_name }}"
                                        title="Reject Leave">
                                        <i class="bi bi-x-lg me-1"></i> Reject
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">
                                <i class="bi bi-check-circle fs-1 text-success d-block mb-3"></i>
                                All caught up! There are no pending leave requests awaiting approval.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tab 3: Company Leave Log -->
        <div class="tab-pane fade" id="company-history" role="tabpanel">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Category</th>
                            <th>Duration</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th>Approver / Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($allCompanyRequests && $allCompanyRequests->isNotEmpty())
                            @foreach($allCompanyRequests as $compReq)
                            <tr>
                                <td>
                                    <a href="{{ route('tenant.employees.show', $compReq->employee) }}" class="fw-semibold text-dark text-decoration-none">
                                        {{ $compReq->employee->full_name }}
                                    </a>
                                    <small class="text-muted d-block font-monospace">{{ $compReq->employee->employee_code }} • {{ $compReq->employee->department?->name ?? '—' }}</small>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark">{{ $compReq->leaveType->name }}</span>
                                </td>
                                <td>
                                    {{ $compReq->start_date->format('d M Y') }} &rarr; {{ $compReq->end_date->format('d M Y') }}
                                    <span class="badge bg-light text-dark border small ms-1">{{ $compReq->total_days }}d</span>
                                </td>
                                <td class="text-secondary small" style="max-width: 250px;">{{ $compReq->reason }}</td>
                                <td>
                                    <span class="badge {{ $compReq->status_badge_class }}">{{ $compReq->status_label }}</span>
                                </td>
                                <td>
                                    @if($compReq->reviewer || $compReq->approver)
                                        <span class="small fw-semibold text-dark d-block">{{ $compReq->reviewer?->name ?? $compReq->approver?->full_name }}</span>
                                    @endif
                                    @if($compReq->admin_remarks)
                                        <small class="text-muted">{{ $compReq->admin_remarks }}</small>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        @else
                            <tr>
                                <td colspan="6" class="text-center py-5 text-secondary">
                                    No historical leave records found.
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            @if($allCompanyRequests && $allCompanyRequests->hasPages())
            <div class="mt-4 d-flex justify-content-center">
                {{ $allCompanyRequests->links() }}
            </div>
            @endif
        </div>
        @endif
    </div>
</div>

<!-- Modal: Apply for Leave -->
<div class="modal fade" id="applyLeaveModal" tabindex="-1" aria-labelledby="applyLeaveModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('tenant.leaves.store') }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="applyLeaveModalLabel">Apply for Time Off</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Leave Category <span class="text-danger">*</span></label>
                    <select name="leave_type_id" id="apply_leave_type" class="form-select" required>
                        <option value="">Select Leave Type...</option>
                        @foreach($leaveTypes as $type)
                            @php
                                $matchedBal = $balances->firstWhere('leave_type_id', $type->id);
                                $remaining = $matchedBal ? $matchedBal->remaining_days : $type->days_per_year;
                            @endphp
                            <option value="{{ $type->id }}" data-requires-proof="{{ $type->requires_proof ? '1' : '0' }}" data-remaining="{{ $remaining }}">
                                {{ $type->name }} ({{ $remaining }} days available)
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Start Date <span class="text-danger">*</span></label>
                        <input type="date" name="start_date" id="leave_start_date" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">End Date <span class="text-danger">*</span></label>
                        <input type="date" name="end_date" id="leave_end_date" class="form-control" required>
                    </div>
                </div>

                <!-- Dynamic Duration Counter Badge -->
                <div class="alert alert-light border d-flex justify-content-between align-items-center py-2 px-3 mb-3">
                    <span class="small text-muted fw-semibold">Total Duration:</span>
                    <span class="badge bg-primary fs-6" id="leave_duration_badge">0 Days</span>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Reason / Justification <span class="text-danger">*</span></label>
                    <textarea name="reason" class="form-control" rows="3" placeholder="Briefly describe the reason for your leave request..." required></textarea>
                </div>

                <div class="mb-3">
                    <label for="leave_document_file" class="form-label fw-semibold">Supporting Certificate / Document (Optional)</label>
                    <input type="file" name="document_file" id="leave_document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt">
                    <div class="form-text text-muted" id="proof_hint">Attach a supporting document if available (Max: 25MB).</div>
                    <div class="alert alert-warning py-2 mt-2 small d-none" id="leaveProofWarning" role="status">This leave type recommends a supporting document. You can still submit without an attachment.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Leave Application</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Attach Document to Pending Leave -->
<div class="modal fade" id="uploadDocModal" tabindex="-1" aria-labelledby="uploadDocModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="uploadDocForm" action="" enctype="multipart/form-data" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="uploadDocModalLabel"><i class="bi bi-paperclip me-1"></i> Attach Supporting Document</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Select Document / Certificate <span class="text-danger">*</span></label>
                    <input type="file" name="document_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.txt" required>
                    <div class="form-text">Upload PDF, image, or document (Max: 25MB).</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Upload Document</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Approve Leave -->
<div class="modal fade" id="approveModal" tabindex="-1" aria-labelledby="approveModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="approveLeaveForm" action="" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-success" id="approveModalLabel"><i class="bi bi-check-circle me-1"></i> Approve Leave Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Are you sure you want to approve the leave request for <strong id="approveEmpName">—</strong>?</p>
                <div class="alert alert-warning py-2 small d-none" id="approveDocumentWarning" role="status">No supporting document is attached. This leave type recommends one, but you can approve without it.</div>
                <div class="alert alert-info border-0 py-2 small mb-3">
                    <i class="bi bi-info-circle me-1"></i> Approving this request will automatically synchronize attendance and mark the employee as <strong>On Leave</strong> for these dates.
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Approval Remarks (Optional)</label>
                    <textarea name="admin_remarks" class="form-control" rows="2" placeholder="e.g. Approved. Cover duties arranged with team."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success" id="approveLeaveSubmit">Confirm Approval</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Reject Leave -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" id="rejectLeaveForm" action="" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger" id="rejectModalLabel"><i class="bi bi-x-circle me-1"></i> Decline Leave Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Decline the leave request for <strong id="rejectEmpName">—</strong>. Their reserved leave balance will be restored.</p>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Reason for Rejection <span class="text-danger">*</span></label>
                    <textarea name="admin_remarks" class="form-control" rows="3" placeholder="Explain why this request is being declined..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Confirm Rejection</button>
            </div>
        </form>
    </div>
</div>

@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        // 1. Live Duration Calculator in Apply Modal
        function calculateLeaveDays() {
            const startVal = $('#leave_start_date').val();
            const endVal = $('#leave_end_date').val();

            if (startVal && endVal) {
                const start = new Date(startVal);
                const end = new Date(endVal);
                const diffTime = end - start;
                if (diffTime >= 0) {
                    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
                    $('#leave_duration_badge').text(`${diffDays} ${diffDays === 1 ? 'Day' : 'Days'}`);
                } else {
                    $('#leave_duration_badge').text('Invalid Date Range');
                }
            } else {
                $('#leave_duration_badge').text('0 Days');
            }
        }

        $('#leave_start_date, #leave_end_date').on('change', calculateLeaveDays);

        // 2. Document reminder. It never makes the application attachment mandatory.
        function updateProofReminder() {
            const recommendsProof = $('#apply_leave_type').find(':selected').data('requires-proof') == '1';
            const hasDocument = $('#leave_document_file')[0].files.length > 0;
            $('#leaveProofWarning').toggleClass('d-none', !recommendsProof || hasDocument);
        }
        $('#apply_leave_type, #leave_document_file').on('change', updateProofReminder);
        $('#applyLeaveModal').on('show.bs.modal', updateProofReminder);

        // 3. Modal Population for Approval
        $('#approveModal').on('show.bs.modal', function(event) {
            const button = $(event.relatedTarget);
            const id = button.data('id');
            const empName = button.data('employee');
            const modal = $(this);
            modal.find('#approveEmpName').text(empName);
            modal.find('#approveLeaveForm').attr('action', `/leaves/${id}/approve`);
            const missingRecommendedProof = button.data('proof-missing') == '1';
            modal.find('#approveDocumentWarning').toggleClass('d-none', !missingRecommendedProof);
            modal.find('#approveLeaveSubmit').text(missingRecommendedProof ? 'Approve without document' : 'Confirm Approval');
        });

        // 4. Modal Population for Rejection
        $('#rejectModal').on('show.bs.modal', function(event) {
            const button = $(event.relatedTarget);
            const id = button.data('id');
            const empName = button.data('employee');
            const modal = $(this);
            modal.find('#rejectEmpName').text(empName);
            modal.find('#rejectLeaveForm').attr('action', `/leaves/${id}/reject`);
        });

        // 5. Modal Population for Document Upload
        $('#uploadDocModal').on('show.bs.modal', function(event) {
            const button = $(event.relatedTarget);
            const id = button.data('id');
            const modal = $(this);
            modal.find('#uploadDocForm').attr('action', `/leaves/${id}/upload-document`);
        });
    });
</script>
@endpush
