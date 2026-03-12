@extends('layouts.app')

@section('title', 'Schedule of Benefits')

@push('styles')
<style>
    #schedbenefits .card{
        border:0;
        border-radius:18px;
        overflow:hidden;
    }

    #schedbenefits .card-header .btn{
        height:38px;
        padding:0 14px;
        white-space:nowrap;
        display:inline-flex;
        align-items:center;
        gap:6px;
        border-radius:10px;
    }

    #sobSearch{
        height:38px;
        border-radius:10px;
    }

    .action-btn,
    .pick-btn{
        height:34px;
        padding:0 12px;
        display:inline-flex;
        align-items:center;
        justify-content:center;
        gap:6px;
        border-radius:10px;
    }

    .sob-filters{
        background:linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
        border:1px solid rgba(15,23,42,.06);
        border-radius:14px;
        padding:16px;
        margin-bottom:16px;
    }

    .sob-filter-label{
        font-size:.78rem;
        font-weight:700;
        color:#475569;
        text-transform:uppercase;
        letter-spacing:.04em;
        margin-bottom:6px;
    }

    #schedbenefits .table-scroll{
        height:58vh;
        overflow-y:auto;
        overflow-x:auto;
        width:100%;
        border:1px solid #eef2f7;
        border-radius:14px;
        background:#fff;
    }

    #sobTable,
    #sobPickTable{
        width:100% !important;
        margin:0 !important;
    }

    #sobTable th, #sobTable td,
    #sobPickTable th, #sobPickTable td{
        white-space:nowrap;
        vertical-align:middle;
    }

    #sobTable thead th,
    #sobPickTable thead th{
        position:sticky;
        top:0;
        z-index:2;
        background:#f8fafc !important;
    }

    .rate-select,
    .schedtype-select{
        height:36px;
        border-radius:10px;
        min-width:160px;
        padding:0 10px;
    }

    .benefit-pill{
        display:inline-flex;
        align-items:center;
        gap:8px;
        padding:6px 12px;
        border-radius:999px;
        background:#eff6ff;
        color:#1d4ed8;
        font-weight:600;
        font-size:.85rem;
    }

    .empty-state{
        padding:24px;
        text-align:center;
        color:#64748b;
    }

    #sobModal .modal-content{
        border:0;
        border-radius:18px;
        overflow:hidden;
    }

    #sobModal .modal-header{
        background:#fff;
        border-bottom:1px solid #eef2f7;
    }

    #sobModal .modal-body{
        background:#f8fafc;
    }

    #sobModal .inner-card{
        background:#fff;
        border-radius:14px;
        border:1px solid #eef2f7;
        padding:14px;
    }

    #sobModal .table-responsive{
        max-height:52vh;
        overflow:auto;
        border-radius:12px;
    }

    .modal-section-title{
        font-size:.82rem;
        font-weight:700;
        color:#475569;
        text-transform:uppercase;
        letter-spacing:.04em;
        margin-bottom:6px;
    }

    .summary-chip{
        display:inline-flex;
        align-items:center;
        gap:6px;
        background:#f1f5f9;
        color:#334155;
        border-radius:999px;
        padding:6px 12px;
        font-size:.82rem;
        font-weight:600;
    }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="schedbenefits" role="tabpanel">
    <div class="card shadow-sm">

        <!-- Header -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-3 px-3 py-3">
            <div>
                <h5 class="mb-1 fw-semibold">Schedule of Benefits</h5>
                <small class="text-muted">Manage scheduled benefits and employee benefit share per payroll period.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input
                    type="text"
                    id="sobSearch"
                    class="form-control form-control-sm"
                    placeholder="Search benefit..."
                    style="width:260px;"
                >

                @can('Benefit Schedule Create')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openSobModal()">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
                @endcan
            </div>
        </div>

        <div class="card-body p-3">

            <!-- Filters -->
            <div class="sob-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5 col-md-6">
                        <label class="sob-filter-label">View Schedule Type</label>
                        <select class="form-select" id="monthlyPeriod">
                            <option value="1" selected>15th of the Month</option>
                            <option value="2">30th of the Month</option>
                            <option value="3">15th and 30th of the Month</option>
                        </select>
                    </div>

                    <div class="col-lg-7 col-md-6">
                        <div class="d-flex align-items-center h-100">
                            <span class="summary-chip">
                                <i class="bi bi-info-circle"></i>
                                Filter affects the table view only. Schedule type is selected when adding a benefit.
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="table-responsive">
                <div class="table-scroll">
                    <table class="table table-hover align-middle mb-0 w-100" id="sobTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="80">No.</th>
                                <th>Benefit Name</th>
                                <th width="220">Employee Share</th>
                                <th width="180" class="text-center">Schedule Type</th>
                                <th width="140" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Add New Modal -->
<div class="modal fade" id="sobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="sobAddForm" class="modal-content shadow-lg">
            @csrf

            <div class="modal-header px-4 py-3">
                <div>
                    <h5 class="modal-title fw-semibold mb-1">Add Benefit Schedule</h5>
                    <small class="text-muted">Select the schedule type first, then choose the benefit to include.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body px-4 py-3">
                <div class="inner-card mb-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-6">
                            <label class="modal-section-title">Schedule Type</label>
                            <select class="form-select schedtype-select" id="sob_modal_period">
                                <option value="1">15th of the Month</option>
                                <option value="2">30th of the Month</option>
                                <option value="3">15th and 30th of the Month</option>
                            </select>
                        </div>

                        <div class="col-lg-6">
                            <label class="modal-section-title">Quick Info</label>
                            <div class="benefit-pill">
                                <i class="bi bi-calendar2-check"></i>
                                Only benefits not yet assigned to the selected schedule will appear below.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="inner-card">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100" id="sobPickTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th width="70">No.</th>
                                    <th width="180">Code</th>
                                    <th>Benefit Name</th>
                                    <th width="140" class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="modal-footer px-4 py-3 border-top bg-white">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </form>
    </div>
</div>

<script>
    const sobTable = $('#sobTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10,
        language: {
            emptyTable: "No scheduled benefits found for the selected period."
        },
        columnDefs: [
            { targets: [2, 3, 4], orderable: false }
        ]
    });

    const sobPickTable = $('#sobPickTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        pageLength: 10,
        language: {
            emptyTable: "No available benefits for the selected schedule type."
        },
        columnDefs: [
            { targets: [3], orderable: false }
        ]
    });

    $(document).ready(function () {
        $('#sobSearch').on('keyup', function () {
            sobTable.search(this.value).draw();
        });

        $('#monthlyPeriod').on('change', function () {
            loadScheduleBenefits();
        });

        $('#sob_modal_period').on('change', function () {
            loadBenefitOptions();
        });

        $('#sobTable tbody').on('change', '.rate-select', function () {
            const schedId = $(this).data('id');
            const rate = $(this).val();
            saveBenefitRate(schedId, rate);
        });

        loadScheduleBenefits();
    });

    function getPeriod() {
        return $('#monthlyPeriod').val();
    }

    function getModalPeriod() {
        return $('#sob_modal_period').val();
    }

    function periodLabel(period) {
        switch (String(period)) {
            case '1': return '15th of the Month';
            case '2': return '30th of the Month';
            case '3': return '15th and 30th of the Month';
            default: return '-';
        }
    }

    function loadScheduleBenefits() {
        ajaxRequest({
            method: 'GET',
            url: "{{ route('transaction.schedule.schedule_of_benefits.load') }}",
            data: { period: getPeriod() },
            successCallback: function (res) {
                const list = Array.isArray(res.data) ? res.data : (res.data?.list || []);

                const rows = list.map((r, idx) => {
                    const rateVal = String(r.rate ?? '100');
                    const schedId = r.id ?? '';
                    const schedType = r.schedtype ?? '';

                    const rateSelect = `
                        <select class="form-select form-select-sm rate-select" data-id="${schedId}" @cannot('Benefit Schedule Update') disabled @endcannot>
                            <option value="50" ${rateVal === '50' ? 'selected' : ''}>50%</option>
                            <option value="100" ${rateVal === '100' ? 'selected' : ''}>100%</option>
                        </select>
                    `;

                    const scheduleBadge = `
                        <span class="badge rounded-pill text-bg-light border text-dark fw-semibold px-3 py-2">
                            ${escapeHtml(periodLabel(schedType))}
                        </span>
                    `;

                    const actions = `
                        @can('Benefit Schedule Delete')
                        <div class="d-flex justify-content-end">
                            <button type="button" class="btn btn-danger btn-sm action-btn"
                                    onclick="deleteScheduleBenefit('${schedId}')">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                        @else
                        <div class="text-end text-muted small">No Access</div>
                        @endcan
                    `;

                    return [
                        (idx + 1),
                        escapeHtml(r.name ?? ''),
                        rateSelect,
                        `<div class="text-center">${scheduleBadge}</div>`,
                        actions
                    ];
                });

                sobTable.clear().rows.add(rows).draw();
            },
            errorCallback: function () {
                Swal.fire('Error', 'Unable to load schedule of benefits.', 'error');
            }
        });
    }

    function openSobModal() {
        $('#sob_modal_period').val(getPeriod());
        $('#sobModal').modal('show');
        loadBenefitOptions();
    }

    function loadBenefitOptions() {
        ajaxRequest({
            method: 'GET',
            url: "{{ route('transaction.schedule.schedule_of_benefits.options') }}",
            data: { period: getModalPeriod() },
            successCallback: function (res) {
                const opts = res.data?.benefits || [];

                const rows = opts.map((b, idx) => {
                    const id = b.id ?? '';
                    const code = b.code ?? '';
                    const name = b.name ?? '';

                    const btn = `
                        <button type="button" class="btn btn-success btn-sm pick-btn"
                                onclick="selectBenefit('${id}')">
                            <i class="bi bi-check2"></i> Select
                        </button>
                    `;

                    return [
                        (idx + 1),
                        escapeHtml(code),
                        escapeHtml(name),
                        `<div class="text-end">${btn}</div>`
                    ];
                });

                sobPickTable.clear().rows.add(rows).draw();
            },
            errorCallback: function () {
                sobPickTable.clear().draw();
                Swal.fire('Error', 'Unable to load available benefits.', 'error');
            }
        });
    }

    function selectBenefit(benefitId) {
        ajaxRequest({
            method: 'POST',
            url: "{{ route('transaction.schedule.schedule_of_benefits.add') }}",
            data: {
                _token: "{{ csrf_token() }}",
                period: getModalPeriod(),
                benefit_id: benefitId
            },
            successCallback: function (res) {
                if (res.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Added!',
                        text: res.message || 'Benefit has been added to schedule.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadBenefitOptions();
                    loadScheduleBenefits();
                } else {
                    Swal.fire('Error', res.message || 'Failed to add benefit.', 'error');
                }
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to add benefit.', 'error');
            }
        });
    }

    function saveBenefitRate(schedId, rate) {
        ajaxRequest({
            method: 'POST',
            url: "{{ route('transaction.schedule.schedule_of_benefits.save-rate') }}",
            data: {
                _token: "{{ csrf_token() }}",
                id: schedId,
                rate: rate
            },
            successCallback: function (res) {
                if (!res.status) {
                    Swal.fire('Error', res.message || 'Failed to save rate.', 'error');
                    loadScheduleBenefits();
                }
            },
            errorCallback: function () {
                Swal.fire('Error', 'Failed to save rate.', 'error');
                loadScheduleBenefits();
            }
        });
    }

    function deleteScheduleBenefit(id) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete this benefit?',
            text: 'This will remove it from the selected schedule.',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete',
            cancelButtonText: 'Cancel'
        }).then((r) => {
            if (!r.isConfirmed) return;

            ajaxRequest({
                method: 'DELETE',
                url: `{{ route('transaction.schedule.schedule_of_benefits.delete', ':id') }}`.replace(':id', id),
                data: { _token: "{{ csrf_token() }}" },
                successCallback: function (res) {
                    if (res.status) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted!',
                            timer: 1000,
                            showConfirmButton: false
                        });
                        loadScheduleBenefits();
                        loadBenefitOptions();
                    } else {
                        Swal.fire('Error', res.message || 'Delete failed.', 'error');
                    }
                },
                errorCallback: function () {
                    Swal.fire('Error', 'Delete failed.', 'error');
                }
            });
        });
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }
</script>
@endsection