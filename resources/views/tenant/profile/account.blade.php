@extends('tenant.layouts.app')
@section('title', 'My Account & Security')
@section('content')
<div class="mb-4"><h2>My account & security</h2><p class="text-secondary">Your administration account and sign-in details.</p></div>
<div class="row g-4"><div class="col-lg-5"><div class="card-custom"><i class="bi bi-person-circle text-primary fs-1"></i><h4 class="mt-3">{{ $user->name }}</h4><p class="text-break mb-2">{{ $user->email }}</p><span class="badge bg-primary">{{ $user->role?->name }}</span><p class="text-secondary small mt-3 mb-0">Administration account. Access follows your assigned role. Personal attendance, leave and payslips require an employee profile.</p></div></div>
<div class="col-lg-7"><div class="card-custom" id="security"><h5>Change password</h5><form method="POST" action="{{ route('tenant.profile.password.update') }}">@csrf @method('PUT')
<div class="mb-3"><label for="current-password" class="form-label">Current password</label><input type="password" id="current-password" name="current_password" class="form-control" autocomplete="current-password" required></div>
<div class="mb-3"><label for="new-password" class="form-label">New password</label><input type="password" id="new-password" name="password" class="form-control" autocomplete="new-password" minlength="12" required><small class="text-secondary">At least 12 characters, with upper/lowercase letters, numbers and a symbol.</small></div>
<div class="mb-3"><label for="confirm-password" class="form-label">Confirm new password</label><input type="password" id="confirm-password" name="password_confirmation" class="form-control" autocomplete="new-password" minlength="12" required></div>
<button class="btn btn-primary">Update password</button></form></div></div></div>
@endsection
