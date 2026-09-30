@extends('layouts.app')

@section('title', 'Employee Payslip')

@push('styles')
<style>
    #employeePayslipPage{
        padding:0;
    }

    .employee-payslip-shell{
        border:0;
        border-radius:18px;
        box-shadow:0 16px 40px rgba(15,23,42,.08);
        overflow:visible;
    }

    /* Let the payslip details grow with the document instead of being clipped
       by the shared fixed-height page shell. */
    body:has(#employeePayslipPage) .content{
        overflow-x:hidden;
        overflow-y:auto;
    }

    body:has(#employeePayslipPage) #employeePayslipPage,
    body:has(#employeePayslipPage) #employeePayslipPage > .employee-payslip-shell,
    body:has(#employeePayslipPage) #employeePayslipPage > .employee-payslip-shell > .card-body{
        flex:0 0 auto;
        min-height:auto;
    }

    body:has(#employeePayslipPage) #employeePayslipPage > .employee-payslip-shell > .card-body{
        overflow:visible;
    }

    .employee-payslip-header{
        display:flex;
        justify-content:space-between;
        align-items:flex-start;
        gap:16px;
        padding:18px 20px 0;
    }

    .employee-payslip-header h4{
        font-size:1.25rem;
        font-weight:700;
        color:#0f172a;
    }

    .employee-payslip-filter-card{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:14px;
        padding:.85rem 1rem;
        margin-bottom:.85rem;
    }

    .employee-payslip-filter-row{
        display:grid;
        grid-template-columns:repeat(2,minmax(0,260px)) minmax(0,320px) minmax(170px,1fr);
        gap:.85rem 1rem;
        align-items:end;
    }

    .employee-payslip-filter-card .form-label{
        display:block;
        margin-bottom:5px !important;
        color:#64748b;
        font-size:.82rem;
    }

    .employee-payslip-filter-card .form-select{
        height:38px;
        border-radius:8px;
    }

    .employee-payslip-filter-card .btn{
        height:38px;
        border-radius:8px;
        font-weight:700;
    }

    .employee-payslip-summary-card{
        border:1px solid rgba(15,23,42,.08);
        border-radius:16px;
        background:linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
        box-shadow:0 10px 26px rgba(15,23,42,.06);
        height:100%;
    }

    .employee-payslip-summary-card .card-body{
        display:flex;
        justify-content:space-between;
        align-items:flex-start;
        gap:14px;
        padding:16px 18px;
    }

    .employee-payslip-summary-label{
        display:block;
        color:#64748b;
        font-size:.76rem;
        font-weight:700;
        letter-spacing:.04em;
        text-transform:uppercase;
        margin-bottom:6px;
    }

    .employee-payslip-summary-value{
        margin:0;
        font-size:1.35rem;
        font-weight:800;
        color:#0f172a;
    }

    .employee-payslip-summary-icon{
        width:42px;
        height:42px;
        border-radius:12px;
        display:grid;
        place-items:center;
        font-size:1rem;
        flex:0 0 auto;
        background:rgba(37,99,235,.12);
        color:#2563eb;
    }

    .employee-payslip-summary-card.is-gross .employee-payslip-summary-icon{
        color:#7c3aed;
        background:rgba(124,58,237,.12);
    }

    .employee-payslip-summary-card.is-deductions .employee-payslip-summary-icon{
        color:#c2410c;
        background:rgba(249,115,22,.12);
    }

    .employee-payslip-summary-card.is-net .employee-payslip-summary-icon{
        color:#15803d;
        background:rgba(34,197,94,.12);
    }

    .employee-payslip-detail-card{
        border:1px solid rgba(15,23,42,.08);
        border-radius:16px;
        box-shadow:0 8px 24px rgba(15,23,42,.05);
        overflow:hidden;
        height:100%;
    }

    .employee-payslip-detail-card .card-header{
        border-bottom:1px solid rgba(15,23,42,.08);
        padding:14px 18px;
    }

    .employee-payslip-kv{
        border:1px solid rgba(15,23,42,.06);
        border-radius:12px;
        background:#f8fafc;
        padding:12px 14px;
        height:100%;
    }

    .employee-payslip-kv small{
        display:block;
        color:#64748b;
        margin-bottom:4px;
        font-weight:600;
    }

    .employee-payslip-kv strong{
        color:#0f172a;
        font-size:.96rem;
    }

    .employee-payslip-table{
        width:100%;
        margin:0;
    }

    .employee-payslip-table th,
    .employee-payslip-table td{
        vertical-align:middle;
        font-size:.93rem;
    }

    .employee-payslip-table tbody tr:last-child td{
        border-bottom:0;
    }

    @media (max-width: 991.98px){
        .employee-payslip-filter-row{
            grid-template-columns:1fr 1fr;
        }
    }

    @media (max-width: 575.98px){
        .employee-payslip-header{
            padding:16px 16px 0;
        }

        .employee-payslip-header h4{
            font-size:1.2rem;
        }

        .employee-payslip-filter-row{
            grid-template-columns:1fr;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="employeePayslipPage">
    <div class="card employee-payslip-shell">
        <div class="employee-payslip-header">
            <div>
                <h4 class="mb-1">Employee Payslip</h4>
                <p class="text-muted mb-0">View your released payroll payslip by month and period.</p>
            </div>
        </div>

        <div class="card-body p-3 p-lg-4">
            <div id="payslip-alert" class="alert d-none" role="alert"></div>

            <div class="employee-payslip-filter-card">
                <div class="employee-payslip-filter-row">
                    <div>
                        <label for="month" class="form-label fw-semibold mb-1">Month</label>
                        <select id="month" class="form-select">
                            @php
                                $months = [
                                    '01' => 'January',
                                    '02' => 'February',
                                    '03' => 'March',
                                    '04' => 'April',
                                    '05' => 'May',
                                    '06' => 'June',
                                    '07' => 'July',
                                    '08' => 'August',
                                    '09' => 'September',
                                    '10' => 'October',
                                    '11' => 'November',
                                    '12' => 'December',
                                ];
                            @endphp

                            @foreach ($months as $value => $label)
                                <option value="{{ $value }}" @selected($defaultMonth === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="year" class="form-label fw-semibold mb-1">Year</label>
                        <select id="year" class="form-select">
                            @forelse ($years as $year)
                                <option value="{{ $year }}" @selected((int) $defaultYear === (int) $year)>{{ $year }}</option>
                            @empty
                                <option value="{{ now()->year }}">{{ now()->year }}</option>
                            @endforelse
                        </select>
                    </div>

                    <div>
                        <label for="period" class="form-label fw-semibold mb-1">Payroll Period</label>
                        <select id="period" class="form-select" disabled>
                            <option value="">Select month and year first</option>
                        </select>
                    </div>

                    <div>
                        <button type="button" id="load-payslip" class="btn btn-primary w-100">
                            View Payslip
                        </button>
                    </div>
                </div>
            </div>

            <div id="payslip-content" class="d-none">
                <div class="row g-3 mb-4">
                    <div class="col-md-6 col-xl-3">
                        <div class="card employee-payslip-summary-card">
                            <div class="card-body">
                                <div>
                                    <small class="employee-payslip-summary-label">Basic Salary</small>
                                    <h5 class="employee-payslip-summary-value" id="basic-salary">0.00</h5>
                                </div>
                                <div class="employee-payslip-summary-icon"><i class="bi bi-wallet2"></i></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <div class="card employee-payslip-summary-card is-gross">
                            <div class="card-body">
                                <div>
                                    <small class="employee-payslip-summary-label">Gross Pay</small>
                                    <h5 class="employee-payslip-summary-value" id="gross-pay">0.00</h5>
                                </div>
                                <div class="employee-payslip-summary-icon"><i class="bi bi-graph-up-arrow"></i></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <div class="card employee-payslip-summary-card is-deductions">
                            <div class="card-body">
                                <div>
                                    <small class="employee-payslip-summary-label">Total Deductions</small>
                                    <h5 class="employee-payslip-summary-value" id="total-deductions">0.00</h5>
                                </div>
                                <div class="employee-payslip-summary-icon"><i class="bi bi-dash-circle"></i></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-xl-3">
                        <div class="card employee-payslip-summary-card is-net">
                            <div class="card-body">
                                <div>
                                    <small class="employee-payslip-summary-label">Net Pay</small>
                                    <h5 class="employee-payslip-summary-value" id="net-pay">0.00</h5>
                                </div>
                                <div class="employee-payslip-summary-icon"><i class="bi bi-cash-coin"></i></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-lg-8">
                        <div class="card employee-payslip-detail-card">
                            <div class="card-header bg-white">
                                <h5 class="mb-0 fw-semibold">Employee Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <div class="employee-payslip-kv">
                                            <small>Employee Name</small>
                                            <strong id="employee-name">-</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="employee-payslip-kv">
                                            <small>Employee Code</small>
                                            <strong id="employee-code">-</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="employee-payslip-kv">
                                            <small>Position</small>
                                            <strong id="employee-position">-</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="employee-payslip-kv">
                                            <small>Period</small>
                                            <strong id="period-title">-</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="employee-payslip-kv">
                                            <small>Branch</small>
                                            <strong id="employee-branch">-</strong>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="employee-payslip-kv">
                                            <small>Department</small>
                                            <strong id="employee-department">-</strong>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card employee-payslip-detail-card h-100">
                            <div class="card-header bg-white">
                                <h5 class="mb-0 fw-semibold">Payroll Snapshot</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="text-muted">Basic Salary</span>
                                    <strong id="basic-salary-side">0.00</strong>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="text-muted">Gross Pay</span>
                                    <strong id="gross-pay-side">0.00</strong>
                                </div>

                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="text-muted">Total Deductions</span>
                                    <strong id="total-deductions-side">0.00</strong>
                                </div>

                                <hr>

                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fw-bold">Net Pay</span>
                                    <strong id="net-pay-side" class="text-success">0.00</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="card employee-payslip-detail-card">
                            <div class="card-header bg-white">
                                <h5 class="mb-0 fw-semibold">Earnings</h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-striped employee-payslip-table mb-0">
                                        <thead>
                                            <tr>
                                                <th>Description</th>
                                                <th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody id="earnings-body"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card employee-payslip-detail-card">
                            <div class="card-header bg-white">
                                <h5 class="mb-0 fw-semibold">Deductions</h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-striped employee-payslip-table mb-0">
                                        <thead>
                                            <tr>
                                                <th>Description</th>
                                                <th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody id="deductions-body"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    window.employeePayslipRoutes = {
        periods: "{{ route('employee_page.employee_pay_slip.periods') }}",
        show: "{{ route('employee_page.employee_pay_slip.show') }}"
    };
</script>
<script src="{{ asset('js/employee_page/employee_pay_slip/employee_pay_slip.js') }}"></script>
@endpush
