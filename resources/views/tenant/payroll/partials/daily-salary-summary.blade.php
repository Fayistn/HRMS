<div class="p-3" id="dailySalarySummary">
    @if($breakdown['daily_salary_summary'] === null)
        <p class="small text-secondary mb-0">The saved inputs cannot provide a reliable basic salary and allowance split. Available saved amounts are shown in the salary summary above.</p>
    @else
        @php
            $dailySummary = $breakdown['daily_salary_summary'];
        @endphp
        <h3 class="h6 fw-semibold mb-2">Add allowances and other amounts</h3>
        <div class="row g-3">
            <div class="col-lg-7">
                <dl class="row small mb-0 g-2">
                    <dt class="col-7 fw-normal">Basic salary after unpaid deductions</dt>
                    <dd class="col-5 text-end mb-0" data-basic-summary="basic">{{ $money($breakdown['daily_basic_total']) }}</dd>
                    <dt class="col-7 fw-normal">Monthly allowances</dt>
                    <dd class="col-5 text-end mb-0" data-basic-summary="allowances">+ {{ $money($dailySummary['monthly_allowances']) }}</dd>
                    @if($dailySummary['allowance_deduction'] !== '0.00')
                        <dt class="col-7 fw-normal text-danger">Less: unpaid deduction from allowances</dt>
                        <dd class="col-5 text-end mb-0 text-danger" data-basic-summary="allowance_deduction">− {{ $money($dailySummary['allowance_deduction']) }}</dd>
                    @endif
                    @if($breakdown['ot_pay'] !== null)
                        <dt class="col-7 fw-normal">Confirmed OT pay</dt>
                        <dd class="col-5 text-end mb-0" data-basic-summary="overtime">+ {{ $money($breakdown['ot_pay']) }}</dd>
                    @endif
                    @if($dailySummary['extra_earnings'] !== null && $dailySummary['extra_earnings'] !== '0.00')
                        <dt class="col-7 fw-normal">One-time extra earnings</dt>
                        <dd class="col-5 text-end mb-0" data-basic-summary="extra_earnings">+ {{ $money($dailySummary['extra_earnings']) }}</dd>
                    @endif
                    @if($dailySummary['can_reconcile_net'])
                        <dt class="col-7 fw-normal">Less: other deductions</dt>
                        <dd class="col-5 text-end mb-0" data-basic-summary="other_deductions">− {{ $money($breakdown['other_deductions']) }}</dd>
                        <dt class="col-7 pt-2 border-top">Net payable{{ $isDraft && $breakdown['pending_days'] > 0 ? ' (provisional)' : '' }}</dt>
                        <dd class="col-5 text-end mb-0 pt-2 border-top fw-semibold text-success" data-basic-summary="net">{{ $money($breakdown['net']) }}</dd>
                    @endif
                </dl>
            </div>
            <div class="col-lg-5">
                <p class="small text-secondary mb-2">Attendance deductions are already included in the basic salary and allowance amounts here. They are not subtracted again.</p>
                @if($breakdown['basis_label'] === 'Gross earnings')
                    <p class="small text-secondary mb-2">This saved policy deducts unpaid days from basic salary and allowances. The allowance deduction is shown separately to preserve the saved total, including rounding.</p>
                @endif
                @if(!$dailySummary['can_reconcile_net'])
                    <p class="small text-secondary mb-0">Some saved earnings or deduction details are unavailable or inconsistent. Use the saved salary summary above for the final payable amount.</p>
                @endif
            </div>
        </div>
    @endif
</div>
