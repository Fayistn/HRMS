@extends('tenant.layouts.app')
@section('title', 'Import '.ucfirst($kind))
@section('content')
<h3 class="fw-bold">Import {{ $kind }}</h3><p class="text-secondary">Upload a CSV, review the preview, then confirm. Nothing is saved until confirmation.</p>
<div class="card-custom p-4 mb-4"><a href="{{ route('tenant.imports.template',$kind) }}" class="btn btn-outline-primary mb-3">Download CSV template</a>
<p class="small">Up to 500 rows. Dates: YYYY-MM-DD. Amounts: plain numbers with at most two decimal places. @if($kind==='attendance')Statuses: present, late, absent, half_day, holiday. Include a short reason in notes. Approved leave must be managed through Leave requests.@else New employees only; this import does not create login accounts. Set portal access after reviewing employee records.@endif</p>
<form action="{{ route('tenant.imports.preview',$kind) }}" method="POST" enctype="multipart/form-data">@csrf<label class="form-label" for="csv">CSV file <span class="required-field-marker" aria-hidden="true">*</span></label><input type="file" name="csv" id="csv" accept=".csv" class="form-control mb-3" required><button class="btn btn-primary">Validate and preview</button></form></div>
@if($preview)
<div class="card-custom p-3"><h5>Review {{ count($preview['rows']) }} rows</h5><div class="table-responsive"><table class="table table-sm"><thead><tr>@foreach($headers as $header)<th>{{ str_replace('_',' ',$header) }}</th>@endforeach</tr></thead><tbody>@foreach($preview['rows'] as $row)<tr>@foreach($headers as $header)<td>{{ $row[$header] }}</td>@endforeach</tr>@endforeach</tbody></table></div>
<form method="POST" action="{{ route('tenant.imports.commit',$kind) }}">@csrf
@if(!empty($preview['reviews']))
<div class="border rounded-3 bg-warning-subtle p-3 mb-3">
    <div class="fw-semibold mb-2">Review attendance exceptions</div>
    <p class="small mb-2">This import has no clock times. Check each warning against your attendance records. Each row's notes will be saved as its exception reason.</p>
    <ul class="small ps-3 mb-3">
        @foreach($preview['reviews'] as $rowIndex => $review)
            @foreach($review['warnings'] as $warning)
                <li>Row {{ $rowIndex + 2 }} ({{ $preview['rows'][$rowIndex]['employee_code'] }}, {{ $preview['rows'][$rowIndex]['date'] }}): {{ $warning }}</li>
            @endforeach
        @endforeach
    </ul>
    <label class="form-check mb-0">
        <input type="checkbox" class="form-check-input" name="override_confirmed" value="1" required>
        <span class="form-check-label small">I have reviewed these warnings and confirm the HR exceptions and reasons.</span>
    </label>
</div>
@endif
<button class="btn btn-success">Confirm import</button><span class="small text-secondary ms-2">Preview expires after 15 minutes. All rows are validated again.</span></form></div>
@endif
@endsection
