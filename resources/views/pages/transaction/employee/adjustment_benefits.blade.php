@extends('layouts.app')

@section('title', 'Adjustment Benefit')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

    <style>
        #adjustment_benefit {
            padding-bottom: 10px;
        }

        #adjustment_benefit .page-header {
            background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
            border: 1px solid #e9eef5;
            border-radius: 18px;
            padding: 18px 20px;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        }

        #adjustment_benefit .page-title {
            font-size: 1.35rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 4px;
        }

        #adjustment_benefit .page-subtitle {
            color: #64748b;
            font-size: 0.92rem;
            margin-bottom: 0;
        }

        #adjustment_benefit .btn {
            height: 40px;
            border-radius: 10px;
            padding: 0 16px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
        }

        #adjustment_benefit .btn i {
            font-size: 0.95rem;
        }

        #adjustment_benefit .btn-soft-primary {
            background: #eff6ff;
            color: #0d6efd;
            border: 1px solid #cfe2ff;
        }

        #adjustment_benefit .btn-soft-primary:hover {
            background: #dbeafe;
            color: #0b5ed7;
        }

        #adjustment_benefit .custom-card {
            border: 1px solid #e9eef5;
            border-radius: 18px;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
            overflow: hidden;
        }

        #adjustment_benefit .custom-card .card-body {
            padding: 18px;
        }

        #adjustment_benefit .filter-label {
            font-size: 0.90rem;
            font-weight: 600;
            color: #334155;
            margin-bottom: 6px;
        }

        #adjustment_benefit .form-select,
        #adjustment_benefit .form-control {
            height: 42px;
            border-radius: 10px;
            border: 1px solid #dbe2ea;
            box-shadow: none !important;
        }

        #adjustment_benefit .form-select:focus,
        #adjustment_benefit .form-control:focus {
            border-color: #86b7fe;
        }

        #adjustment_benefit .filter-note {
            font-size: 0.83rem;
            color: #64748b;
        }

        #adjustment_benefit .summary-strip {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        #adjustment_benefit .summary-box {
            background: #ffffff;
            border: 1px solid #e9eef5;
            border-radius: 14px;
            padding: 14px 16px;
        }

        #adjustment_benefit .summary-label {
            font-size: 0.82rem;
            color: #64748b;
            margin-bottom: 4px;
        }

        #adjustment_benefit .summary-value {
            font-size: 1.10rem;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.2;
        }

        #adjustment_benefit .table-wrap {
            overflow-x: auto;
        }

        #benefitTable {
            width: 100% !important;
            margin: 0 !important;
        }

        #benefitTable thead th {
            background: #f8fafc;
            color: #334155;
            font-size: 0.88rem;
            font-weight: 700;
            white-space: nowrap;
            border-bottom: 1px solid #e5e7eb !important;
        }

        #benefitTable tbody td {
            vertical-align: middle;
            white-space: nowrap;
            color: #334155;
        }

        #benefitTable tbody tr:hover {
            background: #fafcff;
        }

        #adjustment_benefit .table-action {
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

        #adjustment_benefit .table-action:hover {
            background: #f8fafc;
            color: #0f172a;
            border-color: #cbd5e1;
        }

        /* Edit button (green) */
        #adjustment_benefit .table-action-edit{
            border-color:#bbf7d0;
            background:#f0fdf4;
            color:#16a34a;
        }

        #adjustment_benefit .table-action-edit:hover{
            background:#dcfce7;
            border-color:#86efac;
            color:#15803d;
        }

        /* Delete button (red) */
        #adjustment_benefit .table-action-delete{
            border-color:#fecaca;
            background:#fef2f2;
            color:#dc2626;
        }

        #adjustment_benefit .table-action-delete:hover{
            background:#fee2e2;
            border-color:#fca5a5;
            color:#b91c1c;
        }

        #adjustment_benefit .period-badge {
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

        #adjustment_benefit .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #64748b;
        }

        #adjustment_benefit .empty-state i {
            font-size: 2rem;
            color: #cbd5e1;
            margin-bottom: 10px;
            display: block;
        }

        #adjustment_benefit .dataTables_wrapper .dataTables_filter input {
            border: 1px solid #dbe2ea;
            border-radius: 10px;
            padding: 6px 10px;
            margin-left: 6px;
        }

        #adjustment_benefit .dataTables_wrapper .dataTables_length select {
            border: 1px solid #dbe2ea;
            border-radius: 10px;
            padding: 4px 28px 4px 8px;
        }

        #adjustment_benefit .dataTables_wrapper .dataTables_info,
        #adjustment_benefit .dataTables_wrapper .dataTables_paginate {
            margin-top: 12px;
        }

        #addBenefitModal .modal-header,
        #editBenefitModal .modal-header {
            background: #f8fafc;
            border-bottom: 1px solid #e9ecef;
        }

        #addBenefitModal .modal-footer,
        #editBenefitModal .modal-footer {
            background: #f8fafc;
            border-top: 1px solid #e9ecef;
        }

        #addBenefitModal .form-select,
        #addBenefitModal .form-control,
        #editBenefitModal .form-select,
        #editBenefitModal .form-control {
            height: 40px;
            border-radius: 8px;
            border: 1px solid #ced4da;
            box-shadow: none !important;
        }

        #addBenefitModal .form-select:focus,
        #addBenefitModal .form-control:focus,
        #editBenefitModal .form-select:focus,
        #editBenefitModal .form-control:focus {
            border-color: #86b7fe;
        }

        #addBenefitModal .col-form-label,
        #editBenefitModal .col-form-label {
            color: #374151;
        }

        #addBenefitModal #abAmount,
        #editBenefitModal #ebAmount {
            text-align: right;
        }

        @media (max-width: 991.98px) {
            #adjustment_benefit .summary-strip {
                grid-template-columns: 1fr;
            }
        }
    </style>
@endpush

@section('content')
    <div class="tab-pane fade show active" id="adjustment_benefit" role="tabpanel">

        <div class="page-header mb-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <div class="page-title">Adjustment Benefit</div>
                    <p class="page-subtitle">
                        Manage and review employee benefit adjustments by payroll period.
                    </p>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-soft-primary" id="btnView" type="button">
                        <i class="bi bi-search"></i>
                        <span>View Records</span>
                    </button>

                    @can('create adjustment benefit')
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
                            Select a payroll period to display the list of benefit adjustments for that cycle.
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
                        <h6 class="mb-1 fw-bold text-dark">Adjustment Benefit List</h6>
                        <small class="text-muted">Displayed records based on the selected month, year, and payroll period.</small>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="table table-hover align-middle" id="benefitTable">
                        <thead>
                            <tr>
                                <th style="width: 70px;">No.</th>
                                <th>Employee Name</th>
                                <th class="text-end">Amount</th>
                                <th>Benefit Type</th>
                                <th>Month</th>
                                <th>Year</th>
                                <th>Period</th>
                                <th style="width: 120px;" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <div id="benefitEmptyState" class="empty-state d-none">
                    <i class="bi bi-inbox"></i>
                    <div class="fw-semibold mb-1">No adjustment benefits found</div>
                    <div class="small">Try changing the selected payroll period or add a new record.</div>
                </div>
            </div>
        </div>
    </div>

    {{-- ADD MODAL --}}
    <div class="modal fade" id="addBenefitModal" tabindex="-1" aria-labelledby="addBenefitModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow" style="border-radius: 14px; overflow: hidden;">
                <div class="modal-header px-4 py-3">
                    <h5 class="modal-title fw-semibold" id="addBenefitModalLabel">Add Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body px-4 py-4">
                    <form id="addBenefitForm">
                        @csrf
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="row align-items-center">
                                    <label for="abBenefit" class="col-md-2 col-form-label fw-semibold">Benefit</label>
                                    <div class="col-md-10">
                                        <select class="form-select" id="abBenefit" name="benefitid">
                                            <option value="">Select benefit</option>
                                            @foreach($benefits as $benefit)
                                                <option value="{{ $benefit->id }}">
                                                    {{ $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Benefit '.$benefit->id }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="row align-items-center">
                                    <label for="abName" class="col-md-2 col-form-label fw-semibold">Name</label>
                                    <div class="col-md-10">
                                        <select class="form-select" id="abName" name="emid">
                                            <option value="">Select employee</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="row align-items-center">
                                    <label for="abAmount" class="col-md-2 col-form-label fw-semibold">Amount</label>
                                    <div class="col-md-4">
                                        <input type="text" class="form-control" id="abAmount" name="amt" placeholder="0.00" autocomplete="off">
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="row align-items-center">
                                    <label class="col-md-2 col-form-label fw-semibold">Post Period</label>
                                    <div class="col-md-10">
                                        <div class="row g-2">
                                            <div class="col-md-4">
                                                <select class="form-select" id="abMonth" name="mnth">
                                                    <option value="">Month</option>
                                                    @for($m = 1; $m <= 12; $m++)
                                                        <option value="{{ $m }}">
                                                            {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                                                        </option>
                                                    @endfor
                                                </select>
                                            </div>

                                            <div class="col-md-3">
                                                <select class="form-select" id="abYear" name="yr">
                                                    <option value="">Year</option>
                                                    @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                                                        <option value="{{ $y }}">{{ $y }}</option>
                                                    @endfor
                                                </select>
                                            </div>

                                            <div class="col-md-5">
                                                <select class="form-select" id="abPeriod" name="period">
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
                    <button type="button" class="btn btn-info text-white fw-semibold" id="btnSaveBenefit">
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
    <div class="modal fade" id="editBenefitModal" tabindex="-1" aria-labelledby="editBenefitModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow" style="border-radius: 14px; overflow: hidden;">
                <div class="modal-header px-4 py-3">
                    <h5 class="modal-title fw-semibold" id="editBenefitModalLabel">Edit Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body px-4 py-4">
                    <form id="editBenefitForm">
                        @csrf
                        <input type="hidden" id="ebId" name="id">

                        <div class="row g-3">
                            <div class="col-12">
                                <div class="row align-items-center">
                                    <label for="ebBenefit" class="col-md-2 col-form-label fw-semibold">Benefit</label>
                                    <div class="col-md-10">
                                        <select class="form-select" id="ebBenefit" name="benefitid">
                                            <option value="">Select benefit</option>
                                            @foreach($benefits as $benefit)
                                                <option value="{{ $benefit->id }}">
                                                    {{ $benefit->benefit ?? $benefit->name ?? $benefit->bname ?? 'Benefit '.$benefit->id }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="row align-items-center">
                                    <label for="ebName" class="col-md-2 col-form-label fw-semibold">Name</label>
                                    <div class="col-md-10">
                                        <select class="form-select" id="ebName" name="emid">
                                            <option value="">Select employee</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="row align-items-center">
                                    <label for="ebAmount" class="col-md-2 col-form-label fw-semibold">Amount</label>
                                    <div class="col-md-4">
                                        <input type="text" class="form-control" id="ebAmount" name="amt" placeholder="0.00" autocomplete="off">
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="row align-items-center">
                                    <label class="col-md-2 col-form-label fw-semibold">Post Period</label>
                                    <div class="col-md-10">
                                        <div class="row g-2">
                                            <div class="col-md-4">
                                                <select class="form-select" id="ebMonth" name="mnth">
                                                    <option value="">Month</option>
                                                    @for($m = 1; $m <= 12; $m++)
                                                        <option value="{{ $m }}">
                                                            {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                                                        </option>
                                                    @endfor
                                                </select>
                                            </div>

                                            <div class="col-md-3">
                                                <select class="form-select" id="ebYear" name="yr">
                                                    <option value="">Year</option>
                                                    @for($y = date('Y') + 2; $y >= date('Y') - 10; $y--)
                                                        <option value="{{ $y }}">{{ $y }}</option>
                                                    @endfor
                                                </select>
                                            </div>

                                            <div class="col-md-5">
                                                <select class="form-select" id="ebPeriod" name="period">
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
                    <button type="button" class="btn btn-info text-white fw-semibold" id="btnUpdateBenefit">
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
        const canUpdate = @json(auth()->user()?->can('update adjustment benefit'));
        const canDelete = @json(auth()->user()?->can('delete adjustment benefit'));

        const $filterMonth   = $('#filterMonth');
        const $filterYear    = $('#filterYear');
        const $filterPeriod  = $('#filterPeriod');
        const $summaryPeriod = $('#summaryPeriod');
        const $summaryCount  = $('#summaryCount');
        const $summaryAmount = $('#summaryAmount');
        const $emptyState    = $('#benefitEmptyState');

        const addBenefitModal = new bootstrap.Modal(document.getElementById('addBenefitModal'));
        const editBenefitModal = new bootstrap.Modal(document.getElementById('editBenefitModal'));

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

        function periodLabelForTable(period) {
            if (String(period) === '1') return '15th of the Month';
            if (String(period) === '2') return '30th of the Month';
            return period ?? '';
        }

        function filterPeriodLabel(period) {
            if (String(period) === '1') return '15th of the Month';
            if (String(period) === '2') return '30th of the Month';
            return period ?? '';
        }

        function updateSummary(rows = []) {
            const month  = $filterMonth.val();
            const year   = $filterYear.val();
            const period = $filterPeriod.val();

            const totalAmount = rows.reduce((sum, row) => {
                return sum + Number(String(row.amt ?? 0).replace(/,/g, ''));
            }, 0);

            $summaryPeriod.text(`${monthLabel(month)} ${year} • ${filterPeriodLabel(period)}`);
            $summaryCount.text(rows.length);
            $summaryAmount.text(money(totalAmount));
        }

        function restrictMoneyInput(selector) {
            $(document).on('input', selector, function () {
                let value = $(this).val();
                value = value.replace(/[^0-9.]/g, '');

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

        restrictMoneyInput('#abAmount');
        restrictMoneyInput('#ebAmount');

        const benefitTable = $('#benefitTable').DataTable({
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

        function renderBenefits(rows = []) {
            benefitTable.clear();

            rows.forEach((row, index) => {
                benefitTable.row.add([
                    index + 1,
                    row.employee_name ?? '',
                    money(row.amt ?? 0),
                    row.benefit_name ?? '',
                    monthLabel(row.mnth),
                    row.yr ?? '',
                    `<span class="period-badge">${periodLabelForTable(row.period)}</span>`,
                    renderActionButtons(row)
                ]);
            });

            benefitTable.draw(false);
            updateSummary(rows);

            if (rows.length === 0) {
                $emptyState.removeClass('d-none');
            } else {
                $emptyState.addClass('d-none');
            }
        }

        function loadBenefits() {
            $.ajax({
                url: '{{ route('transaction.employee.adjustment_benefits.list') }}',
                method: 'GET',
                data: {
                    month: $filterMonth.val(),
                    year: $filterYear.val(),
                    period: $filterPeriod.val()
                },
                beforeSend: function () {
                    renderBenefits([]);
                },
                success: function (res) {
                    renderBenefits(res.data ?? []);
                },
                error: function (xhr) {
                    console.error('loadBenefits error:', xhr.responseText || xhr);
                    renderBenefits([]);
                    toastError(xhr.responseJSON?.message ?? 'Failed to load adjustment benefit records.');
                }
            });
        }

        function loadEmployeeOptions(targetSelector, selectedId = '') {
            $.ajax({
                url: '{{ route('transaction.employee.adjustment_benefits.employee-list') }}',
                type: 'GET',
                success: function (response) {
                    let options = '<option value="">Select employee</option>';

                    (response.data || []).forEach(function (row) {
                        options += `<option value="${row.id}" ${String(selectedId) === String(row.id) ? 'selected' : ''}>${row.fullname}</option>`;
                    });

                    $(targetSelector).html(options);
                },
                error: function (xhr) {
                    console.error('loadEmployeeOptions error:', xhr.responseText || xhr);
                    $(targetSelector).html('<option value="">No employee found</option>');
                    toastError(xhr.responseJSON?.message ?? 'Failed to load employee options.');
                }
            });
        }

        function resetAddForm() {
            $('#addBenefitForm')[0].reset();
            $('#abName').html('<option value="">Select employee</option>');
        }

        $('#btnView').on('click', function () {
            loadBenefits();
        });

        $('#filterMonth, #filterYear, #filterPeriod').on('change', function () {
            loadBenefits();
        });

        $('#btnAddNew').on('click', function () {
            resetAddForm();
            loadEmployeeOptions('#abName');
            addBenefitModal.show();
        });

        $('#btnSaveBenefit').on('click', function () {
            const formData = {
                benefitid: $('#abBenefit').val(),
                emid: $('#abName').val(),
                amt: $('#abAmount').val().replace(/,/g, ''),
                mnth: $('#abMonth').val(),
                yr: $('#abYear').val(),
                period: $('#abPeriod').val(),
                _token: '{{ csrf_token() }}'
            };

            $.ajax({
                url: '{{ route('transaction.employee.adjustment_benefits.store') }}',
                method: 'POST',
                data: formData,
                success: function (res) {
                    addBenefitModal.hide();
                    loadBenefits();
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
                url: '{{ url("transaction/employee/adjustment_benefits") }}/' + id,
                method: 'GET',
                success: function (res) {
                    const row = res.data;

                    $('#ebId').val(row.id);
                    $('#ebBenefit').val(row.benefitid);
                    $('#ebAmount').val(money(row.amt));
                    $('#ebMonth').val(row.mnth);
                    $('#ebYear').val(row.yr);
                    $('#ebPeriod').val(row.period);

                    loadEmployeeOptions('#ebName', row.emid);
                    editBenefitModal.show();
                },
                error: function (xhr) {
                    console.error(xhr);
                    toastError(xhr.responseJSON?.message ?? 'Failed to fetch record.');
                }
            });
        });

        $('#btnUpdateBenefit').on('click', function () {
            const id = $('#ebId').val();

            const formData = {
                benefitid: $('#ebBenefit').val(),
                emid: $('#ebName').val(),
                amt: $('#ebAmount').val().replace(/,/g, ''),
                mnth: $('#ebMonth').val(),
                yr: $('#ebYear').val(),
                period: $('#ebPeriod').val(),
                _token: '{{ csrf_token() }}',
                _method: 'PUT'
            };

            $.ajax({
                url: '{{ url("transaction/employee/adjustment_benefits/update") }}/' + id,
                method: 'POST',
                data: formData,
                success: function (res) {
                    editBenefitModal.hide();
                    loadBenefits();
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
                    url: '{{ url("transaction/employee/adjustment_benefits/delete") }}/' + id,
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        _method: 'DELETE'
                    },
                    success: function (res) {
                        loadBenefits();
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
        loadBenefits();
    });
</script>
@endpush