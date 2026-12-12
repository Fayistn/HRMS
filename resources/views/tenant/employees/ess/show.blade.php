@extends('tenant.layouts.app')

@section('title', 'ESS - ' . $employee->full_name)

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
        <h3 class="fw-bold mb-1">ESS · {{ $employee->full_name }}</h3>
        <p class="text-secondary mb-0">Employee Self-Service · {{ $employee->employee_code }}</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('tenant.employees.show', $employee) }}" class="btn btn-light border">Employee profile</a>
        <a href="{{ route('tenant.employee_ess.index') }}" class="btn btn-light border"><i class="bi bi-arrow-left me-1"></i>All ESS accounts</a>
    </div>
</div>

        <div class="card-custom">
            <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-3 mb-4 gap-3">
                <div>
                    <h5 class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                        <i class="bi bi-shield-lock-fill text-primary"></i> ESS Account
                    </h5>
                    <p class="text-secondary small mb-0">Manage workspace portal login access, role assignments, and password resets for this employee.</p>
                </div>
                @if(auth()->user()->hasPermission('manage_employee_credentials') || auth()->user()->hasPermission('manage_employees'))
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-primary fw-semibold px-3 py-2 shadow-sm rounded-3" data-bs-toggle="modal" data-bs-target="#resetPasswordModal">
                        <i class="bi bi-key-fill me-1"></i> {{ $employee->user ? 'Reset Password' : 'Create ESS Account' }}
                    </button>
                    @if($employee->user)
                    <form method="POST" action="{{ route('tenant.employees.toggle_access', $employee) }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn {{ $employee->user->is_active ? 'btn-outline-danger' : 'btn-outline-success' }} fw-semibold px-3 py-2 rounded-3">
                            <i class="bi {{ $employee->user->is_active ? 'bi-person-x' : 'bi-person-check' }} me-1"></i>
                            {{ $employee->user->is_active ? 'Disable Access' : 'Enable Access' }}
                        </button>
                    </form>
                    @endif
                </div>
                @endif
            </div>

            <div class="row g-4">
                <div class="col-md-6">
                    <div class="p-4 rounded-3 border bg-light h-100">
                        <h6 class="fw-bold text-dark mb-3">Account Information</h6>
                        <div class="row g-3 small">
                            <div class="col-5 text-muted">Login Access:</div>
                            <div class="col-7">
                                @if($employee->user && $employee->user->is_active)
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1 rounded-pill">
                                        <i class="bi bi-check-circle me-1"></i> Active Login Access
                                    </span>
                                @elseif($employee->user && !$employee->user->is_active)
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2 py-1 rounded-pill">
                                        <i class="bi bi-x-circle me-1"></i> Account Disabled
                                    </span>
                                @else
                                    <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2 py-1 rounded-pill">
                                        <i class="bi bi-exclamation-circle me-1"></i> No Account Provisioned
                                    </span>
                                @endif
                            </div>

                            <div class="col-5 text-muted">Login Email:</div>
                        <div class="col-7 fw-semibold text-dark font-monospace text-break">{{ $employee->user?->email ?? $employee->email }}</div>

                            <div class="col-5 text-muted">Assigned System Role:</div>
                            <div class="col-7">
                                @if($employee->user && $employee->user->role)
                                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2 py-1">
                                        <i class="bi bi-person-badge me-1"></i> {{ $employee->user->role->name }}
                                    </span>
                                @else
                                    <span class="text-muted">Standard Employee</span>
                                @endif
                            </div>

                            <div class="col-5 text-muted">Last Portal Login:</div>
                            <div class="col-7 text-dark">{{ $employee->user?->last_login_at ? $employee->user->last_login_at->diffForHumans() : 'Never logged in' }}</div>

                            <div class="col-5 text-muted">Account Created:</div>
                            <div class="col-7 text-dark">{{ $employee->user?->created_at ? $employee->user->created_at->format('d M Y, '.\App\Support\CompanyTime::pattern()) : 'N/A' }}</div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="p-4 rounded-3 border bg-light h-100 d-flex flex-column justify-content-between">
                        <div>
                            <h6 class="fw-bold text-dark mb-2">Employee Self-Service</h6>
                            <p class="text-secondary small mb-3">
                                The employee can access their self-service portal at:
                            </p>
                            <div class="p-2 rounded bg-white border font-monospace text-primary small mb-3 text-truncate">
                                {{ route('tenant.login') }}
                            </div>
                            <ul class="text-muted small ps-3 mb-0">
                                <li class="mb-1">Employees use their <strong>Work Email</strong> as their username.</li>
                                <li class="mb-1">Admins can reset passwords anytime without knowing the old password.</li>
                                <li>Disabling access immediately revokes the employee's active portal sessions.</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

<!-- Modal: Reset Password -->
@if(auth()->user()->hasPermission('manage_employee_credentials') || auth()->user()->hasPermission('manage_employees'))
<div class="modal fade" id="resetPasswordModal" tabindex="-1" aria-labelledby="resetPasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <form method="POST" action="{{ route('tenant.employees.reset_password', $employee) }}">
                @csrf
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-dark" id="resetPasswordModalLabel">
                        <i class="bi bi-key-fill text-primary me-2"></i>Reset ESS Password
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-4">
                    <div class="alert alert-light border p-3 rounded-3 mb-3 small text-secondary">
                        Setting a new password for <strong>{{ $employee->full_name }}</strong> ({{ $employee->email }}).
                    </div>

                    <div class="mb-3">
                        <label for="ess-role" class="form-label fw-semibold">Assigned System Role</label>
                        <select id="ess-role" name="role_id" class="form-select">
                            @foreach($roles as $r)
                                <option value="{{ $r->id }}" {{ old('role_id', $employee->user?->role_id ?? $roles->firstWhere('name', 'Employee')?->id) == $r->id ? 'selected' : '' }}>
                                    {{ $r->name }} ({{ $r->description ?? 'Standard' }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="adminResetPasswordInput" class="form-label fw-semibold">New Password <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <div class="input-group">
                            <input type="password" name="password" id="adminResetPasswordInput" class="form-control font-monospace" required minlength="8" placeholder="Minimum 8 characters">
                            <button id="essShowPassword" class="btn btn-outline-secondary" type="button" aria-label="Show new password" aria-pressed="false">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <button id="essGeneratePassword" class="btn btn-sm btn-light border mt-2" type="button"><i class="bi bi-arrow-clockwise me-1"></i>Generate password</button>
                    </div>

                    <div class="mb-3">
                        <label for="adminResetPasswordConfirmation" class="form-label fw-semibold">Confirm New Password <span class="required-field-marker" aria-hidden="true">*</span></label>
                        <input type="password" name="password_confirmation" id="adminResetPasswordConfirmation" class="form-control font-monospace" required minlength="8" placeholder="Re-enter password">
                    </div>
                    <p class="small text-secondary mb-0">Saving a password enables this employee's login access.</p>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm">Save New Password</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if($employee->user && !$employee->user->hasRole('Employee') && auth()->user()->hasRole('Company Admin'))
<div class="card-custom"><h5>Administration account</h5><p class="text-secondary small">Convert this login to a separate administration account. The employee record stays in place; an active employee and a separate active login use two licences. Only the Company Admin can convert an account.</p>
<form method="POST" action="{{ route('tenant.accounts.detach', $employee->user) }}">@csrf @method('PUT')<label for="account-conversion-reason" class="form-label">Reason for conversion</label><input id="account-conversion-reason" name="reason" class="form-control mb-3" minlength="5" maxlength="1000" required><button class="btn btn-outline-secondary confirm-action" data-confirm-title="Convert this login?" data-confirm-text="This removes personal ESS access from the login. Employee records and historical approvals remain saved.">Convert to administration account</button></form></div>
@endif
@endsection

@push('scripts')
<script>
    $(function () {
        $('#essShowPassword').on('click', function () {
            const show = $('#adminResetPasswordInput').attr('type') === 'password';
            $('#adminResetPasswordInput').attr('type', show ? 'text' : 'password');
            $(this).attr('aria-pressed', String(show)).attr('aria-label', show ? 'Hide new password' : 'Show new password');
            $(this).find('i').toggleClass('bi-eye', !show).toggleClass('bi-eye-slash', show);
        });
        $('#essGeneratePassword').on('click', function () {
            const bytes = new Uint8Array(16);
            window.crypto.getRandomValues(bytes);
            const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
            const password = 'Emp@' + Array.from(bytes, value => alphabet[value % alphabet.length]).join('');
            $('#adminResetPasswordInput').val(password).attr('type', 'text');
            $('#adminResetPasswordConfirmation').val(password);
            $('#essShowPassword').attr('aria-pressed', 'true').attr('aria-label', 'Hide new password');
            $('#essShowPassword i').removeClass('bi-eye').addClass('bi-eye-slash');
        });
        $('#resetPasswordModal').on('hidden.bs.modal', function () {
            $(this).find('input[type="password"], #adminResetPasswordInput').val('');
            $('#adminResetPasswordInput').attr('type', 'password');
            $('#essShowPassword').attr('aria-pressed', 'false').attr('aria-label', 'Show new password');
            $('#essShowPassword i').removeClass('bi-eye-slash').addClass('bi-eye');
        });
        @if($errors->hasAny(['password', 'password_confirmation', 'role_id']))
            bootstrap.Modal.getOrCreateInstance(document.getElementById('resetPasswordModal')).show();
        @endif
    });
</script>
@endpush
