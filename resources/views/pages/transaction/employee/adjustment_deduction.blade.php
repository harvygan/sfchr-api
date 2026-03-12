@extends('layouts.app')

@section('title', 'Adjustment Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
    #adjustment_deduction {
        padding-bottom: 10px;
    }

    #adjustment_deduction .page-header {
        background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
        border: 1px solid #e9eef5;
        border-radius: 18px;
        padding: 18px 20px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
    }

    #adjustment_deduction .page-title {
        font-size: 1.35rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 4px;
    }

    #adjustment_deduction .page-subtitle {
        color: #64748b;
        font-size: 0.92rem;
        margin-bottom: 0;
    }

    #adjustment_deduction .btn {
        height: 40px;
        border-radius: 10px;
        padding: 0 16px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-weight: 600;
    }

    #adjustment_deduction .btn i {
        font-size: 0.95rem;
    }

    #adjustment_deduction .btn-soft-primary {
        background: #eff6ff;
        color: #0d6efd;
        border: 1px solid #cfe2ff;
    }

    #adjustment_deduction .btn-soft-primary:hover {
        background: #dbeafe;
        color: #0b5ed7;
    }

    #adjustment_deduction .custom-card {
        border: 1px solid #e9eef5;
        border-radius: 18px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        overflow: hidden;
    }

    #adjustment_deduction .custom-card .card-body {
        padding: 18px;
    }

    #adjustment_deduction .filter-label {
        font-size: 0.90rem;
        font-weight: 600;
        color: #334155;
        margin-bottom: 6px;
    }

    #adjustment_deduction .form-select,
    #adjustment_deduction .form-control {
        height: 42px;
        border-radius: 10px;
        border: 1px solid #dbe2ea;
        box-shadow: none !important;
    }

    #adjustment_deduction .form-select:focus,
    #adjustment_deduction .form-control:focus {
        border-color: #86b7fe;
    }

    #adjustment_deduction .filter-note {
        font-size: 0.83rem;
        color: #64748b;
    }

    #adjustment_deduction .summary-strip {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    #adjustment_deduction .summary-box {
        background: #ffffff;
        border: 1px solid #e9eef5;
        border-radius: 14px;
        padding: 14px 16px;
    }

    #adjustment_deduction .summary-label {
        font-size: 0.82rem;
        color: #64748b;
        margin-bottom: 4px;
    }

    #adjustment_deduction .summary-value {
        font-size: 1.10rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.2;
    }

    #adjustment_deduction .table-wrap {
        overflow-x: auto;
    }

    #deductionTable {
        width: 100% !important;
        margin: 0 !important;
    }

    #deductionTable thead th {
        background: #f8fafc;
        color: #334155;
        font-size: 0.88rem;
        font-weight: 700;
        white-space: nowrap;
        border-bottom: 1px solid #e5e7eb !important;
    }

    #deductionTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
        color: #334155;
    }

    #deductionTable tbody tr:hover {
        background: #fafcff;
    }

    #adjustment_deduction .table-action {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #dbe2ea;
        background: #fff;
        color: #475569;
        transition: 0.2s ease;
    }

    #adjustment_deduction .table-action:hover {
        background: #f8fafc;
        color: #0f172a;
        border-color: #cbd5e1;
    }

    /* Edit button (green) */
    #adjustment_deduction .table-action-edit{
        border-color:#bbf7d0;
        background:#f0fdf4;
        color:#16a34a;
    }

    #adjustment_deduction .table-action-edit:hover{
        background:#dcfce7;
        border-color:#86efac;
        color:#15803d;
    }

    /* Delete button (red) */
    #adjustment_deduction .table-action-delete{
        border-color:#fecaca;
        background:#fef2f2;
        color:#dc2626;
    }

    #adjustment_deduction .table-action-delete:hover{
        background:#fee2e2;
        border-color:#fca5a5;
        color:#b91c1c;
    }

    #adjustment_deduction .period-badge {
        display: inline-flex;
        align-items: center;
        padding: 6px 10px;
        border-radius: 999px;
        font-size: 0.78rem;
        font-weight: 600;
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
    }

    #adjustment_deduction .empty-state {
        text-align: center;
        padding: 40px 20px;
        color: #64748b;
    }

    #adjustment_deduction .empty-state i {
        font-size: 2rem;
        color: #cbd5e1;
        margin-bottom: 10px;
        display: block;
    }

    #adjustment_deduction .dataTables_wrapper .dataTables_filter input {
        border: 1px solid #dbe2ea;
        border-radius: 10px;
        padding: 6px 10px;
        margin-left: 6px;
    }

    #adjustment_deduction .dataTables_wrapper .dataTables_length select {
        border: 1px solid #dbe2ea;
        border-radius: 10px;
        padding: 4px 28px 4px 8px;
    }

    #adjustment_deduction .dataTables_wrapper .dataTables_info,
    #adjustment_deduction .dataTables_wrapper .dataTables_paginate {
        margin-top: 12px;
    }

    #addDeductionModal .modal-header,
    #editDeductionModal .modal-header {
        background: #f8fafc;
        border-bottom: 1px solid #e9ecef;
    }

    #addDeductionModal .modal-footer,
    #editDeductionModal .modal-footer {
        background: #f8fafc;
        border-top: 1px solid #e9ecef;
    }

    #addDeductionModal .form-select,
    #addDeductionModal .form-control,
    #editDeductionModal .form-select,
    #editDeductionModal .form-control {
        height: 40px;
        border-radius: 8px;
        border: 1px solid #ced4da;
        box-shadow: none !important;
    }

    #addDeductionModal .form-select:focus,
    #addDeductionModal .form-control:focus,
    #editDeductionModal .form-select:focus,
    #editDeductionModal .form-control:focus {
        border-color: #86b7fe;
    }

    #addDeductionModal .col-form-label,
    #editDeductionModal .col-form-label {
        color: #374151;
    }

    #addDeductionModal #adAmount,
    #editDeductionModal #edAmount {
        text-align: right;
    }

    @media (max-width: 991.98px) {
        #adjustment_deduction .summary-strip {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="adjustment_deduction" role="tabpanel">

    <div class="page-header mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <div class="page-title">Adjustment Deduction</div>
                <p class="page-subtitle">
                    Manage and review employee deduction adjustments by payroll period.
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-soft-primary" id="btnView" type="button">
                    <i class="bi bi-search"></i>
                    <span>View Records</span>
                </button>

                @can('create adjustment deduction')
                <button type="button" class="btn btn-success" id="btnAddNew">
                    <i class="bi bi-plus-circle"></i>
                    <span>Add New</span>
                </button>
                @endcan
            </div>
        </div>
    </div>

    <div class="card custom-card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-6 col-lg-3">
                    <label class="filter-label">Month</label>
                    <select class="form-select" id="filterMonth">
                        @foreach(range(1,12) as $m)
                            <option value="{{ $m }}" {{ $m == date('n') ? 'selected' : '' }}>
                                {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-2">
                    <label class="filter-label">Year</label>
                    <select class="form-select" id="filterYear">
                        @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                            <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>
                                {{ $y }}
                            </option>
                        @endfor
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <label class="filter-label">Payroll Period</label>
                    <select class="form-select" id="filterPeriod">
                        <option value="1" selected>15th of the Month</option>
                        <option value="2">30th of the Month</option>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-4">
                    <div class="filter-note">
                        Select a payroll period to display the list of deduction adjustments for that cycle.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="summary-strip mb-3">
        <div class="summary-box">
            <div class="summary-label">Selected Period</div>
            <div class="summary-value" id="summaryPeriod">—</div>
        </div>

        <div class="summary-box">
            <div class="summary-label">Total Records</div>
            <div class="summary-value" id="summaryCount">0</div>
        </div>

        <div class="summary-box">
            <div class="summary-label">Total Amount</div>
            <div class="summary-value" id="summaryAmount">0.00</div>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h6 class="mb-1 fw-bold text-dark">Adjustment Deduction List</h6>
                    <small class="text-muted">Displayed records based on the selected month, year, and payroll period.</small>
                </div>
            </div>

            <div class="table-wrap">
                <table class="table table-hover align-middle" id="deductionTable">
                    <thead>
                        <tr>
                            <th style="width: 70px;">No.</th>
                            <th>Employee Name</th>
                            <th class="text-end">Amount</th>
                            <th>Deduction Type</th>
                            <th>Month</th>
                            <th>Year</th>
                            <th>Period</th>
                            <th style="width: 120px;" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>

            <div id="deductionEmptyState" class="empty-state d-none">
                <i class="bi bi-inbox"></i>
                <div class="fw-semibold mb-1">No adjustment deductions found</div>
                <div class="small">Try changing the selected payroll period or add a new record.</div>
            </div>
        </div>
    </div>
</div>

{{-- ADD MODAL --}}
<div class="modal fade" id="addDeductionModal" tabindex="-1" aria-labelledby="addDeductionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 14px; overflow: hidden;">
            <div class="modal-header px-4 py-3">
                <h5 class="modal-title fw-semibold" id="addDeductionModalLabel">Add Record</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body px-4 py-4">
                <form id="addDeductionForm">
                    @csrf
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="row align-items-center">
                                <label for="adDeduction" class="col-md-2 col-form-label fw-semibold">Deduction</label>
                                <div class="col-md-10">
                                    <select class="form-select" id="adDeduction" name="deducid">
                                        <option value="">Select deduction</option>
                                        @foreach($deductions as $deduction)
                                            <option value="{{ $deduction->id }}">
                                                {{ $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Deduction '.$deduction->id }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="row align-items-center">
                                <label for="adName" class="col-md-2 col-form-label fw-semibold">Name</label>
                                <div class="col-md-10">
                                    <select class="form-select" id="adName" name="emid">
                                        <option value="">Select employee</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="row align-items-center">
                                <label for="adAmount" class="col-md-2 col-form-label fw-semibold">Amount</label>
                                <div class="col-md-4">
                                    <input type="text" class="form-control" id="adAmount" name="amt" placeholder="0.00" autocomplete="off">
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="row align-items-center">
                                <label class="col-md-2 col-form-label fw-semibold">Post Period</label>
                                <div class="col-md-10">
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <select class="form-select" id="adMonth" name="mnth">
                                                <option value="">Month</option>
                                                @for($m = 1; $m <= 12; $m++)
                                                    <option value="{{ $m }}">
                                                        {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                                                    </option>
                                                @endfor
                                            </select>
                                        </div>

                                        <div class="col-md-3">
                                            <select class="form-select" id="adYear" name="yr">
                                                <option value="">Year</option>
                                                @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                                                    <option value="{{ $y }}">{{ $y }}</option>
                                                @endfor
                                            </select>
                                        </div>

                                        <div class="col-md-5">
                                            <select class="form-select" id="adPeriod" name="period">
                                                <option value="">Select period</option>
                                                <option value="1">15th of the Month</option>
                                                <option value="2">30th of the Month</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer px-4 py-3">
                <button type="button" class="btn btn-info text-white fw-semibold" id="btnSaveDeduction">
                    <i class="bi bi-save me-1"></i> Save
                </button>
                <button type="button" class="btn btn-danger fw-semibold" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-1"></i> Cancel
                </button>
            </div>
        </div>
    </div>
</div>

{{-- EDIT MODAL --}}
<div class="modal fade" id="editDeductionModal" tabindex="-1" aria-labelledby="editDeductionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 14px; overflow: hidden;">
            <div class="modal-header px-4 py-3">
                <h5 class="modal-title fw-semibold" id="editDeductionModalLabel">Edit Record</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body px-4 py-4">
                <form id="editDeductionForm">
                    @csrf
                    <input type="hidden" id="edId" name="id">

                    <div class="row g-3">
                        <div class="col-12">
                            <div class="row align-items-center">
                                <label for="edDeduction" class="col-md-2 col-form-label fw-semibold">Deduction</label>
                                <div class="col-md-10">
                                    <select class="form-select" id="edDeduction" name="deducid">
                                        <option value="">Select deduction</option>
                                        @foreach($deductions as $deduction)
                                            <option value="{{ $deduction->id }}">
                                                {{ $deduction->deduction ?? $deduction->name ?? $deduction->deducname ?? 'Deduction '.$deduction->id }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="row align-items-center">
                                <label for="edName" class="col-md-2 col-form-label fw-semibold">Name</label>
                                <div class="col-md-10">
                                    <select class="form-select" id="edName" name="emid">
                                        <option value="">Select employee</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="row align-items-center">
                                <label for="edAmount" class="col-md-2 col-form-label fw-semibold">Amount</label>
                                <div class="col-md-4">
                                    <input type="text" class="form-control" id="edAmount" name="amt" placeholder="0.00" autocomplete="off">
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="row align-items-center">
                                <label class="col-md-2 col-form-label fw-semibold">Post Period</label>
                                <div class="col-md-10">
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <select class="form-select" id="edMonth" name="mnth">
                                                <option value="">Month</option>
                                                @for($m = 1; $m <= 12; $m++)
                                                    <option value="{{ $m }}">
                                                        {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                                                    </option>
                                                @endfor
                                            </select>
                                        </div>

                                        <div class="col-md-3">
                                            <select class="form-select" id="edYear" name="yr">
                                                <option value="">Year</option>
                                                @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                                                    <option value="{{ $y }}">{{ $y }}</option>
                                                @endfor
                                            </select>
                                        </div>

                                        <div class="col-md-5">
                                            <select class="form-select" id="edPeriod" name="period">
                                                <option value="">Select period</option>
                                                <option value="1">15th of the Month</option>
                                                <option value="2">30th of the Month</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer px-4 py-3">
                <button type="button" class="btn btn-info text-white fw-semibold" id="btnUpdateDeduction">
                    <i class="bi bi-save me-1"></i> Update
                </button>
                <button type="button" class="btn btn-danger fw-semibold" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-1"></i> Cancel
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    const canUpdate = @json(auth()->user()?->can('update adjustment deduction'));
    const canDelete = @json(auth()->user()?->can('delete adjustment deduction'));

    const $filterMonth   = $('#filterMonth');
    const $filterYear    = $('#filterYear');
    const $filterPeriod  = $('#filterPeriod');
    const $summaryPeriod = $('#summaryPeriod');
    const $summaryCount  = $('#summaryCount');
    const $summaryAmount = $('#summaryAmount');
    const $emptyState    = $('#deductionEmptyState');

    const addDeductionModal = new bootstrap.Modal(document.getElementById('addDeductionModal'));
    const editDeductionModal = new bootstrap.Modal(document.getElementById('editDeductionModal'));

    const monthNames = {
        '01': 'January',
        '02': 'February',
        '03': 'March',
        '04': 'April',
        '05': 'May',
        '06': 'June',
        '07': 'July',
        '08': 'August',
        '09': 'September',
        '10': 'October',
        '11': 'November',
        '12': 'December'
    };

    function toastSuccess(message) {
        Swal.fire({
            icon: 'success',
            title: 'Success',
            text: message,
            timer: 1600,
            showConfirmButton: false
        });
    }

    function toastError(message) {
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: message
        });
    }

    function money(value) {
        const num = Number(String(value ?? 0).replace(/,/g, ''));
        return isNaN(num) ? '0.00' : num.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function monthLabel(month) {
        const m = String(month).padStart(2, '0');
        return monthNames[m] ?? month ?? '';
    }

    function periodLabel(period) {
        if (String(period) === '1') return '15th of the Month';
        if (String(period) === '2') return '30th of the Month';
        return period ?? '';
    }

    function updateSummary(rows = []) {
        const totalAmount = rows.reduce((sum, row) => {
            return sum + Number(String(row.amt ?? 0).replace(/,/g, ''));
        }, 0);

        $summaryPeriod.text(`${monthLabel($filterMonth.val())} ${$filterYear.val()} • ${periodLabel($filterPeriod.val())}`);
        $summaryCount.text(rows.length);
        $summaryAmount.text(money(totalAmount));
    }

    function restrictMoneyInput(selector) {
        $(document).on('input', selector, function () {
            let value = $(this).val().replace(/[^0-9.]/g, '');
            const parts = value.split('.');

            if (parts.length > 2) {
                value = parts[0] + '.' + parts.slice(1).join('');
            }

            const parts2 = value.split('.');
            if (parts2[1]) {
                parts2[1] = parts2[1].substring(0, 2);
                value = parts2[0] + '.' + parts2[1];
            }

            $(this).val(value);
        });

        $(document).on('blur', selector, function () {
            let value = $(this).val().replace(/,/g, '').trim();

            if (value === '' || isNaN(value)) {
                $(this).val('');
                return;
            }

            $(this).val(parseFloat(value).toLocaleString(undefined, {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }));
        });
    }

    restrictMoneyInput('#adAmount');
    restrictMoneyInput('#edAmount');

    const deductionTable = $('#deductionTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        info: true,
        autoWidth: false,
        scrollX: true,
        language: {
            emptyTable: 'No records available for the selected period.'
        },
        columnDefs: [
            { targets: 0, className: 'text-center' },
            { targets: 2, className: 'text-end' },
            { targets: 7, className: 'text-center' }
        ]
    });

    function renderActionButtons(row) {
        let html = `<div class="d-inline-flex gap-1">`;

        if (canUpdate) {
            html += `
                <button type="button" class="table-action table-action-edit btn-edit" data-id="${row.id}" title="Edit">
                    <i class="bi bi-pencil-square"></i>
                </button>
            `;
        }

        if (canDelete) {
            html += `
                <button type="button" class="table-action table-action-delete btn-delete" data-id="${row.id}" title="Delete">
                    <i class="bi bi-trash"></i>
                </button>
            `;
        }

        html += `</div>`;
        return html;
    }

    function renderDeductions(rows = []) {
        deductionTable.clear();

        rows.forEach((row, index) => {
            deductionTable.row.add([
                index + 1,
                row.employee_name ?? '',
                money(row.amt ?? 0),
                row.deduction_name ?? '',
                monthLabel(row.mnth),
                row.yr ?? '',
                `<span class="period-badge">${periodLabel(row.period)}</span>`,
                renderActionButtons(row)
            ]);
        });

        deductionTable.draw(false);
        updateSummary(rows);

        if (rows.length === 0) {
            $emptyState.removeClass('d-none');
        } else {
            $emptyState.addClass('d-none');
        }
    }

    function loadDeductions() {
        $.ajax({
            url: '{{ route('transaction.employee.adjustment_deductions.list') }}',
            method: 'GET',
            data: {
                month: $filterMonth.val(),
                year: $filterYear.val(),
                period: $filterPeriod.val()
            },
            beforeSend: function () {
                renderDeductions([]);
            },
            success: function (res) {
                renderDeductions(res.data ?? []);
            },
            error: function (xhr) {
                console.error(xhr);
                renderDeductions([]);
                toastError(xhr.responseJSON?.message ?? 'Failed to load adjustment deduction records.');
            }
        });
    }

    function loadEmployeeOptions(targetSelector, selectedId = '') {
        $.ajax({
            url: '{{ route('transaction.employee.adjustment_deductions.employee-list') }}',
            type: 'GET',
            success: function (response) {
                let options = '<option value="">Select employee</option>';

                (response.data || []).forEach(function (row) {
                    options += `<option value="${row.id}" ${String(selectedId) === String(row.id) ? 'selected' : ''}>${row.fullname}</option>`;
                });

                $(targetSelector).html(options);
            },
            error: function (xhr) {
                console.error(xhr);
                $(targetSelector).html('<option value="">No employee found</option>');
                toastError(xhr.responseJSON?.message ?? 'Failed to load employee options.');
            }
        });
    }

    function resetAddForm() {
        $('#addDeductionForm')[0].reset();
        $('#adName').html('<option value="">Select employee</option>');
    }

    $('#btnView').on('click', function () {
        loadDeductions();
    });

    $('#filterMonth, #filterYear, #filterPeriod').on('change', function () {
        loadDeductions();
    });

    $('#btnAddNew').on('click', function () {
        resetAddForm();
        loadEmployeeOptions('#adName');
        addDeductionModal.show();
    });

    $('#btnSaveDeduction').on('click', function () {
        const formData = {
            deducid: $('#adDeduction').val(),
            emid: $('#adName').val(),
            amt: $('#adAmount').val().replace(/,/g, ''),
            mnth: $('#adMonth').val(),
            yr: $('#adYear').val(),
            period: $('#adPeriod').val(),
            _token: '{{ csrf_token() }}'
        };

        $.ajax({
            url: '{{ route('transaction.employee.adjustment_deductions.store') }}',
            method: 'POST',
            data: formData,
            success: function (res) {
                addDeductionModal.hide();
                loadDeductions();
                toastSuccess(res.message ?? 'Record added successfully.');
            },
            error: function (xhr) {
                console.error(xhr);
                toastError(xhr.responseJSON?.message ?? 'Failed to save record.');
            }
        });
    });

    $(document).on('click', '.btn-edit', function () {
        const id = $(this).data('id');

        $.ajax({
            url: '{{ url("transaction/employee/adjustment_deductions") }}/' + id,
            method: 'GET',
            success: function (res) {
                const row = res.data;

                $('#edId').val(row.id);
                $('#edDeduction').val(row.deducid);
                $('#edAmount').val(money(row.amt));
                $('#edMonth').val(row.mnth);
                $('#edYear').val(row.yr);
                $('#edPeriod').val(row.period);

                loadEmployeeOptions('#edName', row.emid);
                editDeductionModal.show();
            },
            error: function (xhr) {
                console.error(xhr);
                toastError(xhr.responseJSON?.message ?? 'Failed to fetch record.');
            }
        });
    });

    $('#btnUpdateDeduction').on('click', function () {
        const id = $('#edId').val();

        const formData = {
            deducid: $('#edDeduction').val(),
            emid: $('#edName').val(),
            amt: $('#edAmount').val().replace(/,/g, ''),
            mnth: $('#edMonth').val(),
            yr: $('#edYear').val(),
            period: $('#edPeriod').val(),
            _token: '{{ csrf_token() }}',
            _method: 'PUT'
        };

        $.ajax({
            url: '{{ url("transaction/employee/adjustment_deductions/update") }}/' + id,
            method: 'POST',
            data: formData,
            success: function (res) {
                editDeductionModal.hide();
                loadDeductions();
                toastSuccess(res.message ?? 'Record updated successfully.');
            },
            error: function (xhr) {
                console.error(xhr);
                toastError(xhr.responseJSON?.message ?? 'Failed to update record.');
            }
        });
    });

    $(document).on('click', '.btn-delete', function () {
        const id = $(this).data('id');

        Swal.fire({
            icon: 'warning',
            title: 'Delete this record?',
            text: 'This action cannot be undone.',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then((result) => {
            if (!result.isConfirmed) return;

            $.ajax({
                url: '{{ url("transaction/employee/adjustment_deductions/delete") }}/' + id,
                method: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    _method: 'DELETE'
                },
                success: function (res) {
                    loadDeductions();
                    toastSuccess(res.message ?? 'Record deleted successfully.');
                },
                error: function (xhr) {
                    console.error(xhr);
                    toastError(xhr.responseJSON?.message ?? 'Failed to delete record.');
                }
            });
        });
    });

    updateSummary([]);
    loadDeductions();
});
</script>
@endpush