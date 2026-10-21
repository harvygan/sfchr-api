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
        grid-template-columns:.9fr .9fr 1fr 1.5fr 1fr;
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
        position:relative;
        isolation:isolate;
        min-height:122px;
        overflow:hidden;
        border:0;
        border-radius:18px;
        color:#fff;
        background-color:transparent !important;
        background-image:linear-gradient(135deg, #3730a3 0%, #9333ea 100%) !important;
        box-shadow:0 12px 24px rgba(55,48,163,.2);
        transition:transform .2s ease, box-shadow .2s ease;
        height:100%;
    }

    .employee-payslip-summary-card::before,
    .employee-payslip-summary-card::after{
        position:absolute;
        z-index:0;
        content:'';
        pointer-events:none;
    }

    .employee-payslip-summary-card::before{
        right:-32px;
        bottom:-66px;
        width:190px;
        height:190px;
        border:28px solid rgba(255,255,255,.1);
        border-radius:50%;
    }

    .employee-payslip-summary-card::after{
        top:-62px;
        right:24px;
        width:112px;
        height:112px;
        border-radius:34px;
        background:rgba(255,255,255,.08);
        transform:rotate(30deg);
    }

    .employee-payslip-summary-card:hover{
        transform:translateY(-2px);
        box-shadow:0 16px 30px rgba(15,23,42,.2);
    }

    .employee-payslip-summary-card .card-body{
        position:relative;
        z-index:1;
        display:flex;
        justify-content:space-between;
        align-items:flex-start;
        min-height:122px;
        padding:18px;
    }

    .employee-payslip-summary-label{
        display:block;
        max-width:78%;
        margin-bottom:8px;
        color:rgba(255,255,255,.78);
        font-size:.72rem;
        font-weight:700;
        letter-spacing:.06em;
        text-transform:uppercase;
    }

    .employee-payslip-summary-value{
        margin:0;
        color:#fff;
        font-size:1.45rem;
        font-weight:800;
    }

    .employee-payslip-summary-icon{
        position:absolute;
        right:16px;
        bottom:14px;
        display:grid;
        place-items:center;
        width:66px;
        height:66px;
        color:rgba(255,255,255,.45);
        background:rgba(255,255,255,.14);
        border:1px solid rgba(255,255,255,.16);
        border-radius:22px;
        font-size:2rem;
        transform:rotate(-10deg);
    }

    .employee-payslip-summary-card.is-gross{
        background-color:transparent !important;
        background-image:linear-gradient(135deg, #0f766e 0%, #0ea5e9 100%) !important;
        box-shadow:0 12px 24px rgba(14,116,144,.2);
    }

    .employee-payslip-summary-card.is-deductions{
        background-color:transparent !important;
        background-image:linear-gradient(135deg, #c2410c 0%, #f97316 100%) !important;
        box-shadow:0 12px 24px rgba(194,65,12,.2);
    }

    .employee-payslip-summary-card.is-net{
        background-color:transparent !important;
        background-image:linear-gradient(135deg, #047857 0%, #22c55e 100%) !important;
        box-shadow:0 12px 24px rgba(21,128,61,.2);
    }

    #employeePayslipPage .employee-payslip-summary-card,
    #employeePayslipPage .employee-payslip-summary-card.is-gross,
    #employeePayslipPage .employee-payslip-summary-card.is-deductions,
    #employeePayslipPage .employee-payslip-summary-card.is-net{
        background-clip:border-box;
    }

    /* The global theme stylesheet applies an opaque surface to every card body.
       Keep these summary cards' gradients and white text visible above it. */
    #employeePayslipPage .employee-payslip-summary-card{
        color:#fff !important;
        background:linear-gradient(135deg, #3730a3 0%, #9333ea 100%) !important;
    }

    #employeePayslipPage .employee-payslip-summary-card.is-gross{
        background:linear-gradient(135deg, #047857 0%, #14b8a6 100%) !important;
        box-shadow:0 12px 24px rgba(4,120,87,.2);
    }

    #employeePayslipPage .employee-payslip-summary-card.is-deductions{
        background:linear-gradient(135deg, #c2410c 0%, #f97316 100%) !important;
        box-shadow:0 12px 24px rgba(194,65,12,.2);
    }

    #employeePayslipPage .employee-payslip-summary-card.is-net{
        background:linear-gradient(135deg, #047857 0%, #22c55e 100%) !important;
        box-shadow:0 12px 24px rgba(21,128,61,.2);
    }

    #employeePayslipPage .employee-payslip-summary-card > .card-body{
        background:transparent !important;
        color:inherit !important;
    }

    #employeePayslipPage .employee-payslip-summary-card .employee-payslip-summary-label,
    #employeePayslipPage .employee-payslip-summary-card .employee-payslip-summary-value,
    #employeePayslipPage .employee-payslip-summary-card .employee-payslip-summary-icon,
    #employeePayslipPage .employee-payslip-summary-card .employee-payslip-summary-icon i{
        color:#fff !important;
    }

    #employeePayslipPage .employee-payslip-summary-card .employee-payslip-summary-label{
        color:rgba(255,255,255,.82) !important;
    }

    #employeePayslipPage .employee-payslip-summary-card .employee-payslip-summary-icon{
        color:rgba(255,255,255,.58) !important;
    }

    #employeePayslipPage .employee-payslip-filter-card .select2-container{
        width:100% !important;
    }

    #employeePayslipPage .employee-payslip-filter-card .select2-container--default .select2-selection--single{
        height:38px;
        border:1px solid #dee2e6;
        border-radius:8px;
        background:#fff;
    }

    #employeePayslipPage .employee-payslip-filter-card .select2-container--default .select2-selection--single .select2-selection__rendered{
        overflow:hidden;
        padding-right:30px;
        padding-left:12px;
        color:#334155;
        line-height:36px;
        text-overflow:ellipsis;
        white-space:nowrap;
    }

    #employeePayslipPage .employee-payslip-filter-card .select2-container--default .select2-selection--single .select2-selection__arrow{
        height:36px;
        right:7px;
    }

    #employeePayslipPage .employee-payslip-filter-card .select2-container--default.select2-container--focus .select2-selection--single,
    #employeePayslipPage .employee-payslip-filter-card .select2-container--default.select2-container--open .select2-selection--single{
        border-color:#86b7fe;
        box-shadow:0 0 0 .2rem rgba(13,110,253,.15);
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

    #employeePayslipPage .employee-payslip-detail-row > [class*="col-"]{
        display:flex;
    }

    #employeePayslipPage .employee-payslip-detail-row .employee-payslip-detail-card{
        width:100%;
        height:auto !important;
        flex:1 1 auto;
    }

    #employeePayslipPage .employee-payslip-detail-row .employee-payslip-detail-card > .card-body{
        flex:1 1 auto;
        overflow:visible;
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

    .employee-payslip-breakdown-header{
        display:flex;
        justify-content:space-between;
        align-items:flex-start;
        gap:1rem;
        flex-wrap:wrap;
        margin-bottom:1rem;
    }

    .employee-payslip-period-badge{
        display:inline-flex;
        align-items:center;
        gap:.45rem;
        padding:.45rem .7rem;
        border:1px solid #dbeafe;
        border-radius:999px;
        color:#1d4ed8;
        background:#eff6ff;
        font-size:.8rem;
        font-weight:700;
    }

    .employee-payslip-calculation{
        display:grid;
        gap:.15rem;
    }

    .employee-payslip-calculation-row{
        display:flex;
        justify-content:space-between;
        align-items:center;
        gap:1rem;
        padding:.72rem .85rem;
        border-radius:10px;
        color:#475569;
        background:#f8fafc;
    }

    .employee-payslip-calculation-row strong{
        color:#0f172a;
        white-space:nowrap;
    }

    .employee-payslip-calculation-row.is-subtotal{
        color:#0f172a;
        background:#eff6ff;
        font-weight:700;
    }

    .employee-payslip-calculation-row.is-net{
        margin-top:.45rem;
        color:#047857;
        background:#ecfdf5;
        font-weight:800;
    }

    .employee-payslip-period-details{
        display:grid;
        grid-template-columns:1fr 1fr;
        gap:.75rem;
    }

    .employee-payslip-employer-contributions{
        display:flex;
        align-items:center;
        gap:.9rem;
        margin-top:1rem;
        padding:1rem 1.1rem;
        border:1px solid #bbf7d0;
        border-radius:14px;
        background:linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
    }

    .employee-payslip-employer-contributions-icon{
        display:grid;
        flex:0 0 42px;
        place-items:center;
        width:42px;
        height:42px;
        border-radius:12px;
        color:#047857;
        background:#d1fae5;
        font-size:1.2rem;
    }

    .employee-payslip-employer-contributions-copy{
        flex:1 1 auto;
        min-width:0;
    }

    .employee-payslip-employer-contributions-copy small{
        display:block;
        color:#047857;
        font-size:.7rem;
        font-weight:800;
        letter-spacing:.06em;
        text-transform:uppercase;
    }

    .employee-payslip-employer-contributions-copy strong{
        display:block;
        margin-top:.12rem;
        color:#065f46;
        font-size:1.15rem;
        line-height:1.3;
    }

    .employee-payslip-employer-contributions-copy > span{
        display:block;
        margin-top:.2rem;
        color:#64748b;
        font-size:.78rem;
        line-height:1.4;
    }

    .employee-payslip-period-detail{
        min-width:0;
        padding:.75rem;
        border:1px solid #e2e8f0;
        border-radius:10px;
        background:#fff;
    }

    .employee-payslip-period-detail small{
        display:block;
        margin-bottom:.3rem;
        color:#64748b;
        font-size:.72rem;
        font-weight:700;
        letter-spacing:.04em;
        text-transform:uppercase;
    }

    .employee-payslip-period-detail strong{
        display:block;
        overflow-wrap:anywhere;
        color:#0f172a;
        font-size:.9rem;
    }

    .employee-payslip-table-wrap{
        overflow-x:auto;
    }

    .employee-payslip-table{
        min-width:460px;
    }

    .employee-payslip-deduction-table{
        min-width:620px;
    }

    .employee-payslip-table thead th{
        color:#475569;
        background:#f1f5f9;
        font-size:.76rem;
        letter-spacing:.04em;
        text-transform:uppercase;
        white-space:nowrap;
    }

    .employee-payslip-table tfoot th,
    .employee-payslip-table tfoot td{
        border-top:2px solid #dbe3ee;
        color:#0f172a;
        background:#f8fafc;
        font-weight:800;
        white-space:nowrap;
    }

    .employee-payslip-item-category{
        display:inline-block;
        padding:.28rem .5rem;
        border-radius:999px;
        color:#475569;
        background:#f1f5f9;
        font-size:.75rem;
        font-weight:600;
        white-space:nowrap;
    }

    .employee-payslip-table-note{
        padding:.7rem 1rem;
        border-top:1px solid #e2e8f0;
        color:#64748b;
        background:#fff;
        font-size:.8rem;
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

        .employee-payslip-period-details{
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
                        <select id="month" class="form-select" data-current-month="{{ $defaultMonth }}">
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
                        <label for="coverage-type" class="form-label fw-semibold mb-1">Coverage Type</label>
                        <select id="coverage-type" class="form-select">
                            <option value="cutoff">Regular Cut-Off</option>
                            <option value="weekly">Weekly</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>

                    <div>
                        <label for="payroll-period" class="form-label fw-semibold mb-1">Payroll Period</label>
                        <select id="payroll-period" class="form-select" disabled>
                            <option value="">Select month, year, and coverage type first</option>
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

                <div class="row g-3 mb-4 employee-payslip-detail-row">
                    <div class="col-lg-7">
                        <div class="card employee-payslip-detail-card h-100">
                            <div class="card-header bg-white">
                                <h5 class="mb-0 fw-semibold">Pay calculation</h5>
                            </div>
                            <div class="card-body">
                                <div class="employee-payslip-breakdown-header">
                                    <p class="text-muted mb-0">Gross pay = basic salary + additional earnings. Net pay = gross pay - employee deductions.</p>
                                    <span class="employee-payslip-period-badge"><i class="bi bi-calendar3"></i><span id="payslip-period-badge">Selected payroll period</span></span>
                                </div>
                                <div class="employee-payslip-calculation">
                                    <div class="employee-payslip-calculation-row">
                                        <span>Basic salary</span>
                                        <strong id="basic-salary-side">0.00</strong>
                                    </div>
                                    <div class="employee-payslip-calculation-row">
                                        <span>Additional earnings</span>
                                        <strong id="other-earnings-side">0.00</strong>
                                    </div>
                                    <div class="employee-payslip-calculation-row is-subtotal">
                                        <span>Gross pay</span>
                                        <strong id="gross-pay-side">0.00</strong>
                                    </div>
                                    <div class="employee-payslip-calculation-row">
                                        <span>Employee deductions</span>
                                        <strong id="total-deductions-side">0.00</strong>
                                    </div>
                                    <div class="employee-payslip-calculation-row is-net">
                                        <span>Net pay</span>
                                        <strong id="net-pay-side">0.00</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="card employee-payslip-detail-card h-100">
                            <div class="card-header bg-white">
                                <h5 class="mb-0 fw-semibold">Payroll period details</h5>
                            </div>
                            <div class="card-body">
                                <div class="employee-payslip-period-details">
                                    <div class="employee-payslip-period-detail">
                                        <small>Pay period</small>
                                        <strong id="payslip-period-title">—</strong>
                                    </div>
                                    <div class="employee-payslip-period-detail">
                                        <small>Payroll run reference</small>
                                        <strong id="payslip-run-label">—</strong>
                                    </div>
                                    <div class="employee-payslip-period-detail">
                                        <small>Coverage type</small>
                                        <strong id="payslip-coverage-type">—</strong>
                                    </div>
                                    <div class="employee-payslip-period-detail">
                                        <small>Coverage dates</small>
                                        <strong id="payslip-coverage-dates">—</strong>
                                    </div>
                                </div>
                                <div class="employee-payslip-employer-contributions">
                                    <div class="employee-payslip-employer-contributions-icon"><i class="bi bi-bank"></i></div>
                                    <div class="employee-payslip-employer-contributions-copy">
                                        <small>Employer contributions</small>
                                        <strong>PHP <span id="employer-contributions-summary">0.00</span></strong>
                                        <span>Paid by your employer; this amount is not deducted from your net pay.</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="card employee-payslip-detail-card">
                            <div class="card-header bg-white">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <h5 class="mb-0 fw-semibold">Earnings</h5>
                                    <span class="badge text-bg-light" id="earnings-count">0 items</span>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="employee-payslip-table-wrap">
                                    <table class="table table-striped employee-payslip-table mb-0">
                                        <thead>
                                            <tr>
                                                <th>Pay item</th>
                                                <th>Category</th>
                                                <th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody id="earnings-body"></tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="2">Total earnings / gross pay</th>
                                                <th class="text-end" id="earnings-total">0.00</th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card employee-payslip-detail-card">
                            <div class="card-header bg-white">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <h5 class="mb-0 fw-semibold">Deductions</h5>
                                    <span class="badge text-bg-light" id="deductions-count">0 items</span>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="employee-payslip-table-wrap">
                                    <table class="table table-striped employee-payslip-table employee-payslip-deduction-table mb-0">
                                        <thead>
                                            <tr>
                                                <th>Pay item</th>
                                                <th>Category</th>
                                                <th class="text-end">Employee share</th>
                                                <th class="text-end">Employer share</th>
                                            </tr>
                                        </thead>
                                        <tbody id="deductions-body"></tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="2">Totals</th>
                                                <th class="text-end" id="deductions-total">0.00</th>
                                                <th class="text-end" id="employer-contributions-total">0.00</th>
                                            </tr>
                                        </tfoot>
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
        runs: "{{ route('employee_page.employee_pay_slip.runs') }}",
        show: "{{ route('employee_page.employee_pay_slip.show') }}"
    };
</script>
<script src="{{ asset('js/employee_page/employee_pay_slip/employee_pay_slip.js') }}?v={{ filemtime(public_path('js/employee_page/employee_pay_slip/employee_pay_slip.js')) }}"></script>
@endpush
