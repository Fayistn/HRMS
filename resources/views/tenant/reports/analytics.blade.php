@extends('tenant.layouts.app')

@section('title', 'Executive HR Analytics')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <h3 class="fw-bold mb-1">Executive HR Analytics</h3>
        <p class="text-secondary mb-0">High-level workforce distribution, payroll expenditure trends, and attendance reliability metrics.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('tenant.reports.attendance') }}" class="btn btn-light border">
            <i class="bi bi-calendar3 me-1"></i> Attendance Report
        </a>
        <a href="{{ route('tenant.reports.payroll') }}" class="btn btn-light border">
            <i class="bi bi-cash-stack me-1"></i> Payroll Report
        </a>
    </div>
</div>

<!-- Top Stats Counters -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border">
            <span class="text-secondary small fw-semibold text-uppercase tracking-wide">Total Headcount</span>
            <h3 class="fw-bold text-dark mb-0 mt-2">{{ $data['totalEmployees'] }}</h3>
            <span class="text-muted small">Registered staff members</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border bg-success bg-opacity-10 border-success border-opacity-25">
            <span class="text-success small fw-semibold text-uppercase tracking-wide">Active Workforce</span>
            <h3 class="fw-bold text-success mb-0 mt-2">{{ $data['activeEmployees'] }}</h3>
            <span class="text-success small opacity-75">Active regular employees</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border bg-primary bg-opacity-10 border-primary border-opacity-25">
            <span class="text-primary small fw-semibold text-uppercase tracking-wide">Allocated Assets</span>
            <h3 class="fw-bold text-primary mb-0 mt-2">{{ $data['assetStats']['assigned'] }} / {{ $data['assetStats']['total'] }}</h3>
            <span class="text-primary small opacity-75">Hardware in active custody</span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-custom h-100 p-3 shadow-sm border bg-info bg-opacity-10 border-info border-opacity-25">
            <span class="text-info small fw-semibold text-uppercase tracking-wide">Attendance Logs (30D)</span>
            <h3 class="fw-bold text-info mb-0 mt-2">{{ $data['attendanceStats']['present'] }}</h3>
            <span class="text-info small opacity-75">Recorded active workdays</span>
        </div>
    </div>
</div>

<!-- Charts Grid -->
<div class="row g-4 mb-4">
    <!-- Chart 1: 6-Month Payroll Expense Trend -->
    <div class="col-12 col-lg-8">
        <div class="card-custom h-100 p-4 shadow-sm border">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-dark mb-0"><i class="bi bi-graph-up text-primary me-2"></i> Monthly Payroll Expenditure Trend</h5>
                <span class="text-muted small">Last 6 Months</span>
            </div>
            <div style="height: 300px;">
                <canvas id="payrollTrendChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart 2: Headcount by Department -->
    <div class="col-12 col-lg-4">
        <div class="card-custom h-100 p-4 shadow-sm border">
            <h5 class="fw-bold text-dark mb-3"><i class="bi bi-pie-chart text-success me-2"></i> Staff by Department</h5>
            <div style="height: 300px;" class="d-flex align-items-center justify-content-center">
                <canvas id="departmentChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart 3: 30-Day Attendance Reliability -->
    <div class="col-12 col-lg-6">
        <div class="card-custom h-100 p-4 shadow-sm border">
            <h5 class="fw-bold text-dark mb-3"><i class="bi bi-calendar2-check text-info me-2"></i> 30-Day Attendance Reliability</h5>
            <div style="height: 280px;" class="d-flex align-items-center justify-content-center">
                <canvas id="attendanceChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart 4: Asset Inventory Utilization -->
    <div class="col-12 col-lg-6">
        <div class="card-custom h-100 p-4 shadow-sm border">
            <h5 class="fw-bold text-dark mb-3"><i class="bi bi-laptop text-warning me-2"></i> Company Hardware Allocation</h5>
            <div style="height: 280px;" class="d-flex align-items-center justify-content-center">
                <canvas id="assetChart"></canvas>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    $(document).ready(function() {
        // 1. Payroll Expense Trend Bar Chart
        const payrollCtx = document.getElementById('payrollTrendChart').getContext('2d');
        new Chart(payrollCtx, {
            type: 'bar',
            data: {
                labels: @json($data['payrollMonths']),
                datasets: [{
                    label: 'Net Salaries Disbursed',
                    data: @json($data['payrollAmounts']),
                    backgroundColor: 'rgba(99, 102, 241, 0.7)',
                    borderColor: 'rgb(99, 102, 241)',
                    borderWidth: 1,
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(0, 0, 0, 0.05)' }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });

        // 2. Department Distribution Donut Chart
        const deptCtx = document.getElementById('departmentChart').getContext('2d');
        new Chart(deptCtx, {
            type: 'doughnut',
            data: {
                labels: @json($data['deptLabels']),
                datasets: [{
                    data: @json($data['deptCounts']),
                    backgroundColor: [
                        '#6366f1', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

        // 3. Attendance Reliability Pie Chart
        const attCtx = document.getElementById('attendanceChart').getContext('2d');
        new Chart(attCtx, {
            type: 'doughnut',
            data: {
                labels: ['Present / On-Time', 'Approved Leave', 'Half-Days', 'Unexcused Absences'],
                datasets: [{
                    data: [
                        {{ $data['attendanceStats']['present'] }},
                        {{ $data['attendanceStats']['leave'] }},
                        {{ $data['attendanceStats']['half_day'] }},
                        {{ $data['attendanceStats']['absent'] }}
                    ],
                    backgroundColor: ['#10b981', '#6366f1', '#f59e0b', '#ef4444']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });

        // 4. Asset Allocation Pie Chart
        const assetCtx = document.getElementById('assetChart').getContext('2d');
        new Chart(assetCtx, {
            type: 'pie',
            data: {
                labels: ['Assigned to Staff', 'Available in Stock', 'In Maintenance'],
                datasets: [{
                    data: [
                        {{ $data['assetStats']['assigned'] }},
                        {{ $data['assetStats']['available'] }},
                        {{ $data['assetStats']['maintenance'] }}
                    ],
                    backgroundColor: ['#6366f1', '#10b981', '#f59e0b']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    });
</script>
@endpush
