@extends('tenant.layouts.app')
@section('title', 'Company settings')
@section('content')
<h3 class="fw-bold">Company settings</h3>
<div class="d-flex flex-wrap gap-2 mb-4">
    @if(auth()->user()->hasPermission('manage_administration_accounts'))<a class="btn btn-outline-primary" href="{{ route('tenant.accounts.index') }}"><i class="bi bi-person-gear me-1"></i>Administration accounts</a>@endif
    @if(auth()->user()->hasPermission('manage_billing'))<a class="btn btn-outline-secondary" href="{{ route('tenant.billing.index') }}"><i class="bi bi-receipt me-1"></i>Subscription & Billing</a>@endif
</div>
<form method="POST" action="{{ route('tenant.settings.display.update') }}" class="card-custom p-4 mb-4">
    @csrf @method('PUT')
    <h5>Display preferences</h5>
    <div class="row g-3 align-items-end">
        <div class="col-sm-8 col-lg-5">
            <label for="time-format" class="form-label">Time format <span class="required-field-marker" aria-hidden="true">*</span></label>
            <select id="time-format" name="time_format" class="form-select" required>
                <option value="12" @selected(old('time_format', $settings->time_format ?? '12') === '12')>12-hour (AM/PM)</option>
                <option value="24" @selected(old('time_format', $settings->time_format) === '24')>24-hour</option>
            </select>
        </div>
        <div class="col-sm-4"><button class="btn btn-primary">Save time format</button></div>
    </div>
    <p class="form-text mb-0">Applies to company screens, time entry and employee self-service. It does not change working hours or salary calculations.</p>
</form>
<p class="text-secondary">Confirm your company’s payroll settings with the person responsible for payroll.</p>
<div class="alert alert-info">Ask your accountant to calculate tax, PF and other required amounts, then enter them in payroll. This system does not calculate these amounts or file government reports.</div>
<form method="POST" action="{{ route('tenant.settings.update') }}" class="card-custom p-4 mb-4">
@csrf @method('PUT')
<div class="row g-3">
<div class="col-md-6"><label class="form-label" for="unpaid_basis">Salary used for unpaid leave deduction</label><select id="unpaid_basis" name="unpaid_basis" class="form-select" aria-describedby="unpaid-basis-help"><option value="basic" @selected(old('unpaid_basis',$settings->payroll_policy['unpaid_basis'])==='basic')>Basic salary</option><option value="gross" @selected(old('unpaid_basis',$settings->payroll_policy['unpaid_basis'])==='gross')>Basic salary and allowances</option></select><p id="unpaid-basis-help" class="small text-secondary mt-2">Choose which salary amount to use for unpaid leave and absence deductions.</p></div>
<div class="col-md-6"><label class="form-label" for="unpaid_divisor">Days used to calculate one day's deduction</label><select id="unpaid_divisor" name="unpaid_divisor" class="form-select" aria-describedby="unpaid-divisor-help"><option value="calendar" @selected(old('unpaid_divisor',$settings->payroll_policy['unpaid_divisor'])==='calendar')>Actual calendar days in month</option><option value="fixed_30" @selected(old('unpaid_divisor',$settings->payroll_policy['unpaid_divisor'])==='fixed_30')>Fixed 30 (only if your policy requires it)</option></select><p id="unpaid-divisor-help" class="small text-secondary mt-2">The selected salary amount is divided by these days to calculate the deduction for one unpaid day.</p></div>
<div class="col-md-6"><label class="form-label" for="leave_counting">Leave day counting</label><select id="leave_counting" name="leave_counting" class="form-select"><option value="calendar" @selected($settings->leave_counting==='calendar')>Calendar days</option><option value="working" @selected($settings->leave_counting==='working')>Working days, excluding company holidays</option></select><p class="small text-secondary mt-2">For Working days, choose the days your team normally works in <a href="{{ route('tenant.attendance.schedules.index') }}">Work Schedules</a> (for example, Monday to Friday). Days off and company holidays will not use leave. Existing leave requests stay the same.</p></div>
@include('tenant.settings._holiday_calendar')
</div>
<p class="small mt-3">If an employee joins, leaves, or has a salary change during the month, their pay is calculated based on the calendar days each salary applies. Regular deductions are adjusted in the same way. Please check the amounts before approving payroll.</p>
<div class="form-check my-3"><input class="form-check-input" type="checkbox" value="1" id="reviewed" name="reviewed" required><label for="reviewed" class="form-check-label">I have reviewed these settings and the leave policies for this company.</label></div>
<button class="btn btn-primary">Save reviewed settings</button>
<span class="small text-secondary ms-2">{{ $settings->reviewed_at ? 'Last reviewed '.$settings->reviewed_at->format('d M Y, '.\App\Support\CompanyTime::pattern()) : 'Review required before payroll approval' }}</span>
</form>
<h5>Leave policies</h5><p class="small text-secondary">Review the starter values before use. Changing annual allocation affects newly created balances; existing employee balances stay unchanged.</p>
@foreach($leaveTypes as $type)
<form action="{{ route('tenant.settings.leave-policy',$type) }}" method="POST" class="card-custom p-3 mb-2"><div class="row g-2 align-items-end">@csrf @method('PUT')
<div class="col-md-3 fw-semibold">{{ $type->name }}</div><div class="col-md-2"><label class="form-label" for="days-{{ $type->id }}">Days/year</label><input id="days-{{ $type->id }}" class="form-control" name="days_per_year" type="number" min="0" max="366" value="{{ $type->days_per_year }}" required></div>
<div class="col-md-2"><label class="form-label" for="paid-{{ $type->id }}">Pay</label><select id="paid-{{ $type->id }}" name="is_paid" class="form-select"><option value="1" @selected($type->is_paid)>Paid</option><option value="0" @selected(!$type->is_paid)>Unpaid</option></select></div>
<div class="col-md-3"><label class="form-label" for="proof-{{ $type->id }}">Supporting document</label><select id="proof-{{ $type->id }}" name="requires_proof" class="form-select"><option value="0" @selected(!$type->requires_proof)>Optional (no reminder)</option><option value="1" @selected($type->requires_proof)>Recommended (show reminder)</option></select></div><div class="col-md-2"><button class="btn btn-outline-primary">Save policy</button></div>
</div></form>
@endforeach
<div class="card-custom p-4 mt-4"><h5>Opening leave balances</h5><p class="small text-secondary">Enter annual allocation including approved carry-forward, and days used before moving into this application. Leave approved here remains additional; it is not overwritten.</p>
<form action="{{ route('tenant.settings.leave-balances') }}" method="POST" class="row g-3">@csrf
<div class="col-md-4"><label for="balance-employee" class="form-label">Employee</label><select id="balance-employee" name="employee_id" class="form-select">@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }}</option>@endforeach</select></div>
<div class="col-md-4"><label for="balance-type" class="form-label">Leave category</label><select id="balance-type" name="leave_type_id" class="form-select">@foreach($leaveTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select></div>
<div class="col-md-4"><label for="balance-year" class="form-label">Year</label><input id="balance-year" name="year" type="number" min="2020" max="2100" class="form-control" value="{{ now()->year }}" required></div>
<div class="col-md-6"><label for="balance-allocation" class="form-label">Allocated days</label><input id="balance-allocation" name="allocated_days" type="number" min="0" max="730" class="form-control" required></div>
<div class="col-md-6"><label for="balance-used" class="form-label">Days used before onboarding</label><input id="balance-used" name="opening_used_days" type="number" min="0" max="730" class="form-control" required></div>
<div class="col-12"><label for="balance-reason" class="form-label">Source / reason</label><input id="balance-reason" name="reason" minlength="10" maxlength="500" class="form-control" required></div><div><button class="btn btn-outline-primary">Save opening balance</button></div></form></div>
@endsection
