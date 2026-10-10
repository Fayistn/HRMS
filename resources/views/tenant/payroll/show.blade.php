@extends('tenant.layouts.app')
@section('title', 'Payroll — '.$payroll->formatted_period)
@section('content')
<div class="d-flex flex-wrap justify-content-between gap-3 mb-4"><div><a href="{{ route('tenant.payroll.index') }}">← Payroll</a><h3 class="fw-bold mt-2">{{ $payroll->formatted_period }}</h3><span class="badge {{ $payroll->status_badge_class }}">{{ $payroll->status_label }}</span></div><div>
@if($payroll->status !== 'draft')<a href="{{ route('tenant.payroll.export',$payroll) }}" class="btn btn-outline-primary">Export payroll register</a>@endif
</div></div>
<div class="alert alert-info">Salary preparation · INR · Statutory deductions are reviewed input amounts. Verify applicable deductions before approval. This application does not transfer money.</div>
@if($payroll->status==='draft')
<div class="card-custom p-3 mb-4"><h5>Review before approval</h5>
@if($payroll->review_issues)<ul class="mb-3">@foreach($payroll->review_issues as $issue)<li>{{ $issue }}</li>@endforeach</ul>@else<p class="text-success">Recorded inputs passed the completeness checks. Review each salary and deduction below.</p>@endif
<p class="small text-secondary">Changes to attendance, leave, employee details or salary settings require recalculation. Company settings must be reviewed before approval.</p>
<div class="d-flex flex-wrap gap-2">
@if(auth()->user()->hasPermission('process_payroll'))<form method="POST" action="{{ route('tenant.payroll.generate') }}">@csrf<input type="hidden" name="month" value="{{ $payroll->month }}"><input type="hidden" name="year" value="{{ $payroll->year }}"><button class="btn btn-outline-primary">Recalculate draft</button></form>@endif
@if(auth()->user()->hasPermission('approve_payroll') || auth()->user()->hasPermission('process_payroll'))<form method="POST" action="{{ route('tenant.payroll.approve',$payroll) }}">@csrf<button type="button" class="btn btn-primary confirm-action" data-confirm-title="Approve payroll?" data-confirm-text="Confirm that you reviewed all salaries and applicable deductions. Approved results will be locked and payslips published." @disabled(!empty($payroll->review_issues))>Approve and publish payslips</button></form>@endif
@if(auth()->user()->hasPermission('manage_settings'))<a class="btn btn-light border" href="{{ route('tenant.settings.index') }}">Company settings</a>@endif
</div></div>
@elseif($payroll->status==='approved' && (auth()->user()->hasPermission('mark_paid_payroll') || auth()->user()->hasPermission('process_payroll')))
<div class="card-custom p-3 mb-4"><p>Approved {{ $payroll->approved_at?->format('d M Y H:i') }}. Record payment only after paying employees through your usual process.</p><form method="POST" action="{{ route('tenant.payroll.mark_paid',$payroll) }}">@csrf<button type="button" class="btn btn-success confirm-action" data-confirm-title="Record payment?" data-confirm-text="Confirm that all salaries in this batch have been paid. This action does not send money.">Record as paid</button></form></div>
@endif
<div class="row g-3 mb-4">@foreach(['Employees'=>$payroll->total_employees,'Gross'=>'INR '.number_format((float)$payroll->total_gross,2),'Deductions'=>'INR '.number_format((float)$payroll->total_deductions,2),'Net payable'=>'INR '.number_format((float)$payroll->total_net,2)] as $label=>$value)<div class="col-sm-6 col-xl-3"><div class="card-custom p-3"><span class="text-secondary">{{ $label }}</span><h4 class="mt-2 mb-0">{{ $value }}</h4></div></div>@endforeach</div>
<div class="card-custom p-3 mb-4"><h5>Employee salary review</h5><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Employee</th><th>Gross</th><th>OT pay (included)</th><th>Deductions</th><th>Net payable</th><th>Details</th></tr></thead><tbody>
@foreach($payroll->salarySlips as $slip)<tr><td>{{ $slip->employee_snapshot['name'] ?? $slip->employee?->full_name }}<small class="d-block text-secondary">{{ $slip->employee_snapshot['code'] ?? $slip->employee?->employee_code }}</small></td><td>{{ number_format((float)$slip->gross_salary,2) }}</td><td>{{ $slip->earnings_breakdown['overtime_pay'] ?? '—' }}</td><td>{{ number_format((float)$slip->total_deductions,2) }}</td><td class="fw-bold">{{ number_format((float)$slip->net_salary,2) }}</td><td><div class="d-flex flex-wrap gap-2"><a href="{{ route('tenant.payroll.breakdown',$slip) }}" class="btn btn-sm btn-outline-primary">View calculation</a><a href="{{ route('tenant.payroll.print_slip',$slip) }}" target="_blank" rel="noopener" class="btn btn-sm btn-light border">Payslip</a></div></td></tr>@endforeach
</tbody></table></div></div>
@if($payroll->status === 'draft')@include('tenant.attendance.partials.overtime-review')@endif
@include('tenant.payroll.partials.adjustments')
@endsection
