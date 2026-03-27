@extends('layouts.app')

@section('title', 'Employee Payslip')

@section('content')
<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white border-0 pb-0">
                    <h4 class="mb-1">Employee Payslip</h4>
                    <p class="text-muted mb-0">View your released payroll payslip by month and period.</p>
                </div>

                <div class="card-body">
                    <div id="payslip-alert" class="alert d-none" role="alert"></div>

                    <div class="row g-3 align-items-end mb-4">
                        <div class="col-md-3">
                            <label for="month" class="form-label">Month</label>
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

                        <div class="col-md-3">
                            <label for="year" class="form-label">Year</label>
                            <select id="year" class="form-select">
                                @forelse ($years as $year)
                                    <option value="{{ $year }}" @selected((int) $defaultYear === (int) $year)>{{ $year }}</option>
                                @empty
                                    <option value="{{ now()->year }}">{{ now()->year }}</option>
                                @endforelse
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label for="period" class="form-label">Payroll Period</label>
                            <select id="period" class="form-select" disabled>
                                <option value="">Select month and year first</option>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <button type="button" id="load-payslip" class="btn btn-primary w-100">
                                View Payslip
                            </button>
                        </div>
                    </div>

                    <div id="payslip-content" class="d-none">
                        <div class="row g-3 mb-4">
                            <div class="col-lg-8">
                                <div class="card border">
                                    <div class="card-body">
                                        <h5 class="mb-3">Employee Information</h5>

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <small class="text-muted d-block">Employee Name</small>
                                                <strong id="employee-name">-</strong>
                                            </div>
                                            <div class="col-md-6">
                                                <small class="text-muted d-block">Employee Code</small>
                                                <strong id="employee-code">-</strong>
                                            </div>
                                            <div class="col-md-6">
                                                <small class="text-muted d-block">Position</small>
                                                <strong id="employee-position">-</strong>
                                            </div>
                                            <div class="col-md-6">
                                                <small class="text-muted d-block">Period</small>
                                                <strong id="period-title">-</strong>
                                            </div>
                                            <div class="col-md-6">
                                                <small class="text-muted d-block">Branch</small>
                                                <strong id="employee-branch">-</strong>
                                            </div>
                                            <div class="col-md-6">
                                                <small class="text-muted d-block">Department</small>
                                                <strong id="employee-department">-</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-lg-4">
                                <div class="card border h-100">
                                    <div class="card-body">
                                        <h5 class="mb-3">Summary</h5>

                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Basic Salary</span>
                                            <strong id="basic-salary">0.00</strong>
                                        </div>

                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Gross Pay</span>
                                            <strong id="gross-pay">0.00</strong>
                                        </div>

                                        <div class="d-flex justify-content-between mb-2">
                                            <span>Total Deductions</span>
                                            <strong id="total-deductions">0.00</strong>
                                        </div>

                                        <hr>

                                        <div class="d-flex justify-content-between">
                                            <span class="fw-bold">Net Pay</span>
                                            <strong id="net-pay" class="text-success">0.00</strong>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-lg-6">
                                <div class="card border">
                                    <div class="card-header bg-white">
                                        <h5 class="mb-0">Earnings</h5>
                                    </div>
                                    <div class="card-body p-0">
                                        <div class="table-responsive">
                                            <table class="table table-striped mb-0">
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
                                <div class="card border">
                                    <div class="card-header bg-white">
                                        <h5 class="mb-0">Deductions</h5>
                                    </div>
                                    <div class="card-body p-0">
                                        <div class="table-responsive">
                                            <table class="table table-striped mb-0">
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
