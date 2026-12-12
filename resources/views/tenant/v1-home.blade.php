@extends('tenant.layouts.app')
@section('title', 'Home')
@section('content')
@php($planAllows = fn (string $feature): bool => \App\Support\PlanFeatures::allows($feature))
<div class="mb-4"><span class="badge bg-primary mb-2">HRMS</span><h3 class="fw-bold">Welcome, {{ auth()->user()->name }}</h3><p class="text-secondary">Your people, attendance and monthly payroll in one place.</p></div>
@if($settingsReviewed===false)<div class="alert alert-warning">Complete the company policy review before approving your first payroll. <a href="{{ route('tenant.settings.index') }}">Review settings</a></div>@endif
<div class="row g-3 mb-4">
@if($allocatedUsers !== null && $usedUsers !== null)<div class="col-md-4"><a class="card-custom p-4 d-block text-decoration-none text-dark" href="{{ route($planAllows('employee_management') ? 'tenant.employees.index' : 'tenant.billing.index') }}"><span class="text-secondary">User allocation</span><h2 class="mt-2 mb-0">{{ $usedUsers }} / {{ $allocatedUsers }}</h2><span class="small text-secondary">{{ max(0, $allocatedUsers - $usedUsers) }} available to create</span></a></div>@endif
@if($employeeCount!==null)<div class="col-md-4"><a class="card-custom p-4 d-block text-decoration-none text-dark" href="{{ route($planAllows('employee_management') ? 'tenant.employees.index' : 'tenant.billing.index') }}"><span class="text-secondary">Employees</span><h2 class="mt-2 mb-0">{{ $employeeCount }}</h2></a></div>@endif
@if($planAllows('leave_management') && auth()->user()->hasPermission('view_leaves'))<div class="col-md-4"><a class="card-custom p-4 d-block text-decoration-none text-dark" href="{{ route('tenant.leaves.index') }}"><span class="text-secondary">Pending leave requests</span><h2 class="mt-2 mb-0">{{ $pendingLeave }}</h2></a></div>@endif
@if($draftCount!==null)<div class="col-md-4"><a class="card-custom p-4 d-block text-decoration-none text-dark" href="{{ route('tenant.payroll.index') }}"><span class="text-secondary">Payroll drafts to review</span><h2 class="mt-2 mb-0">{{ $draftCount }}</h2></a></div>@endif
</div>
<div class="card-custom p-4"><h5 class="mb-3">Quick actions</h5><div class="d-flex flex-wrap gap-2">
@if($planAllows('employee_management') && auth()->user()->hasPermission('create_employees'))<a href="{{ route('tenant.employees.create') }}" class="btn btn-primary">Add employee</a><a href="{{ route('tenant.imports.index','employees') }}" class="btn btn-outline-primary">Import employees</a>@endif
@if($planAllows('attendance_tracking') && auth()->user()->hasPermission('manage_attendance'))<a href="{{ route('tenant.imports.index','attendance') }}" class="btn btn-outline-primary">Import attendance</a>@endif
@if($planAllows('attendance_tracking') && auth()->user()->hasAnyPermission(['view_own_attendance','view_team_attendance','view_attendance']))<a href="{{ route('tenant.attendance.index') }}" class="btn btn-outline-primary">Attendance</a>@endif
@if($planAllows('leave_management') && auth()->user()->hasPermission('view_leaves'))<a href="{{ route('tenant.leaves.index') }}" class="btn btn-outline-primary">Leave</a>@endif
@if($planAllows('payroll_processing') && auth()->user()->hasAnyPermission(['view_own_payslips','view_payroll']))<a href="{{ route('tenant.payroll.my_slips') }}" class="btn btn-outline-primary">My payslips</a>@endif
</div></div>
@if($planAllows('payroll_processing') && auth()->user()->hasPermission('view_payroll'))<div class="card-custom p-4 mt-4"><h5>This month's payroll</h5><p class="text-secondary">Check attendance → resolve leave → calculate → review → approve → record payment.</p><a href="{{ route('tenant.payroll.index') }}" class="btn btn-primary">Open payroll</a><a href="{{ route('tenant.salary_structures.index') }}" class="btn btn-light border ms-2">Salary history</a></div>@endif
@endsection
