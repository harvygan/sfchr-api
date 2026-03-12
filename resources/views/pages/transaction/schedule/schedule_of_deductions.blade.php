@extends('layouts.app')

@section('title', 'Schedule of Deductions')

@push('styles')
<style>
    #schedductions .card{
        border: 0;
        border-radius: 18px;
        overflow: hidden;
    }

    #schedductions .card-header .btn{
        height: 38px;
        padding: 0 14px;
        white-space: nowrap;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border-radius: 10px;
    }

    #sodSearch{
        height: 38px;
        border-radius: 10px;
    }

    .action-btn{
        height: 34px;
        padding: 0 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        border-radius: 10px;
    }

    .sod-filters{
        background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
        border: 1px solid rgba(15,23,42,.06);
        border-radius: 14px;
        padding: 16px;
        margin-bottom: 16px;
    }

    .sod-filter-label{
        font-size: .78rem;
        font-weight: 700;
        color: #475569;
        text-transform: uppercase;
        letter-spacing: .04em;
        margin-bottom: 6px;
    }

    #schedductions .table-scroll{
        height: 58vh;
        overflow-y: auto;
        overflow-x: auto;
        width: 100%;
        border: 1px solid #eef2f7;
        border-radius: 14px;
        background: #fff;
    }

    #schedductions .dataTables_wrapper,
    #schedductions .dataTables_scroll,
    #schedductions .dataTables_scrollBody{
        width: 100% !important;
    }

    #schedductions .dataTables_scrollBody{
        overflow: visible !important;
    }

    #sodTable,
    #sodPickTable{
        width: 100% !important;
        margin: 0 !important;
    }

    #sodTable th, #sodTable td,
    #sodPickTable th, #sodPickTable td{
        white-space: nowrap;
        vertical-align: middle;
    }

    #sodTable thead th,
    #sodPickTable thead th{
        position: sticky;
        top: 0;
        z-index: 2;
        background: #f8fafc !important;
    }

    .contri-select,
    .schedtype-select{
        height: 36px;
        border-radius: 10px;
        min-width: 150px;
        padding: 0 10px;
        text-align-last: center;
    }

    .summary-chip{
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #f1f5f9;
        color: #334155;
        border-radius: 999px;
        padding: 6px 12px;
        font-size: .82rem;
        font-weight: 600;
    }

    .deduction-pill{
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 6px 12px;
        border-radius: 999px;
        background: #eff6ff;
        color: #1d4ed8;
        font-weight: 600;
        font-size: .85rem;
    }

    #sodModal .modal-content{
        border: 0;
        border-radius: 18px;
        overflow: hidden;
    }

    #sodModal .modal-header{
        background: #fff;
        border-bottom: 1px solid #eef2f7;
    }

    #sodModal .modal-body{
        background: #f8fafc;
    }

    #sodModal .inner-card{
        background: #fff;
        border-radius: 14px;
        border: 1px solid #eef2f7;
        padding: 14px;
    }

    #sodModal .table-responsive{
        max-height: 52vh;
        overflow: auto;
        border-radius: 12px;
    }

    .modal-section-title{
        font-size: .82rem;
        font-weight: 700;
        color: #475569;
        text-transform: uppercase;
        letter-spacing: .04em;
        margin-bottom: 6px;
    }

    .pick-btn{
        height: 34px;
        padding: 0 12px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border-radius: 10px;
    }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="schedductions" role="tabpanel">

    <div class="card shadow-sm">

        <!-- Header -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-3 px-3 py-3">
            <div>
                <h5 class="mb-1 fw-semibold">Schedule of Deductions</h5>
                <small class="text-muted">Manage scheduled deductions and employee/employer contribution shares.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input
                    type="text"
                    id="sodSearch"
                    class="form-control form-control-sm"
                    placeholder="Search deduction..."
                    style="width:260px;"
                >

                @can('transched deducsched add')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openSodModal()">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
                @endcan
            </div>
        </div>

        <div class="card-body p-3">

            <!-- Filters -->
            <div class="sod-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-5 col-md-6">
                        <label class="sod-filter-label">View Schedule Type</label>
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
                                Filter affects the table view only. Schedule type is selected when adding a deduction.
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="table-responsive">
                <div class="table-scroll">
                    <table class="table table-hover align-middle mb-0 w-100" id="sodTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="80">No.</th>
                                <th>Deduction Name</th>
                                <th width="220" class="text-center">Employee Share</th>
                                <th width="220" class="text-center">Employer Share</th>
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
<div class="modal fade" id="sodModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="sodAddForm" class="modal-content shadow-lg">
            @csrf

            <div class="modal-header px-4 py-3">
                <div>
                    <h5 class="modal-title fw-semibold mb-1">Add Deduction Schedule</h5>
                    <small class="text-muted">Select the schedule type first, then choose the deduction to include.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body px-4 py-3">
                <div class="inner-card mb-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-6">
                            <label class="modal-section-title">Schedule Type</label>
                            <select class="form-select schedtype-select" id="sod_modal_period">
                                <option value="1">15th of the Month</option>
                                <option value="2">30th of the Month</option>
                                <option value="3">15th and 30th of the Month</option>
                            </select>
                        </div>

                        <div class="col-lg-6">
                            <label class="modal-section-title">Quick Info</label>
                            <div class="deduction-pill">
                                <i class="bi bi-calendar2-check"></i>
                                Only deductions not yet assigned to the selected schedule will appear below.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="inner-card">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100" id="sodPickTable">
                            <thead class="table-light text-uppercase small">
                                <tr>
                                    <th width="70">No.</th>
                                    <th width="180">Code</th>
                                    <th>Deduction Name</th>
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
    const sodTable = $('#sodTable').DataTable({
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
            emptyTable: "No scheduled deductions found for the selected period."
        },
        columnDefs: [
            { targets: [2, 3, 4, 5], orderable: false }
        ]
    });

    const sodPickTable = $('#sodPickTable').DataTable({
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
            emptyTable: "No available deductions for the selected schedule type."
        },
        columnDefs: [
            { targets: [3], orderable: false }
        ]
    });

    $(document).ready(function () {
        $('#sodSearch').on('keyup', function () {
            sodTable.search(this.value).draw();
        });

        $('#monthlyPeriod').on('change', function () {
            loadScheduleDeductions();
        });

        $('#sod_modal_period').on('change', function () {
            loadDeductionOptions();
        });

        $('#sodTable tbody').on('change', '.eme-select, .emr-select', function () {
            const schedId = $(this).data('id');
            saveDeductionRate(schedId);
        });

        loadScheduleDeductions();
    });

    function getPeriod() {
        return $('#monthlyPeriod').val();
    }

    function getModalPeriod() {
        return $('#sod_modal_period').val();
    }

    function periodLabel(period) {
        switch (String(period)) {
            case '1': return '15th of the Month';
            case '2': return '30th of the Month';
            case '3': return '15th and 30th of the Month';
            default: return '-';
        }
    }

    function loadScheduleDeductions() {
        ajaxRequest({
            method: 'GET',
            url: "{{ route('transaction.schedule.schedule_of_deductions.load') }}",
            data: { period: getPeriod() },
            successCallback: function (res) {
                const list = Array.isArray(res.data?.list) ? res.data.list : [];

                const rows = list.map((r, idx) => {
                    const schedId = r.id ?? '';
                    const name = r.name ?? '';
                    const schedType = r.schedtype ?? getPeriod();

                    const emeVal = String(r.eme ?? '0');
                    const emrVal = String(r.emr ?? '0');

                    const emeSelect = `
                        <select class="form-select form-select-sm contri-select eme-select" data-id="${schedId}" @cannot('transched deducsched upd') disabled @endcannot>
                            <option value="0" ${emeVal === '0' ? 'selected' : ''}>0%</option>
                            <option value="50" ${emeVal === '50' ? 'selected' : ''}>50%</option>
                            <option value="100" ${emeVal === '100' ? 'selected' : ''}>100%</option>
                        </select>
                    `;

                    const emrSelect = `
                        <select class="form-select form-select-sm contri-select emr-select" data-id="${schedId}" @cannot('transched deducsched upd') disabled @endcannot>
                            <option value="0" ${emrVal === '0' ? 'selected' : ''}>0%</option>
                            <option value="50" ${emrVal === '50' ? 'selected' : ''}>50%</option>
                            <option value="100" ${emrVal === '100' ? 'selected' : ''}>100%</option>
                        </select>
                    `;

                    const scheduleBadge = `
                        <span class="badge rounded-pill text-bg-light border text-dark fw-semibold px-3 py-2">
                            ${escapeHtml(periodLabel(schedType))}
                        </span>
                    `;

                    const actions = `
                        @can('transched deducsched del')
                        <div class="d-flex justify-content-end">
                            <button type="button" class="btn btn-danger btn-sm action-btn"
                                    onclick="deleteScheduleDeduction('${schedId}')">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                        @else
                        <div class="text-end text-muted small">No Access</div>
                        @endcan
                    `;

                    return [
                        (idx + 1),
                        escapeHtml(name),
                        `<div class="text-center">${emeSelect}</div>`,
                        `<div class="text-center">${emrSelect}</div>`,
                        `<div class="text-center">${scheduleBadge}</div>`,
                        actions
                    ];
                });

                sodTable.clear().rows.add(rows).draw();
            },
            errorCallback: function () {
                Swal.fire('Error', 'Unable to load schedule of deductions.', 'error');
            }
        });
    }

    function openSodModal() {
        $('#sod_modal_period').val(getPeriod());
        $('#sodModal').modal('show');
        loadDeductionOptions();
    }

    function loadDeductionOptions() {
        ajaxRequest({
            method: 'GET',
            url: "{{ route('transaction.schedule.schedule_of_deductions.options') }}",
            data: { period: getModalPeriod() },
            successCallback: function (res) {
                const opts = Array.isArray(res.data?.list)
                    ? res.data.list
                    : (Array.isArray(res.data?.deductions) ? res.data.deductions : []);

                const rows = opts.map((d, idx) => {
                    const id = d.id ?? '';
                    const code = d.code ?? '';
                    const name = d.name ?? '';

                    const btn = `
                        <button type="button" class="btn btn-success btn-sm pick-btn"
                                onclick="selectDeduction('${id}')">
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

                sodPickTable.clear().rows.add(rows).draw();
            },
            errorCallback: function () {
                sodPickTable.clear().draw();
                Swal.fire('Error', 'Unable to load available deductions.', 'error');
            }
        });
    }

    function selectDeduction(deductionId) {
        ajaxRequest({
            method: 'POST',
            url: "{{ route('transaction.schedule.schedule_of_deductions.add') }}",
            data: {
                _token: "{{ csrf_token() }}",
                period: getModalPeriod(),
                deduction_id: deductionId
            },
            successCallback: function (res) {
                if (res.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Added!',
                        text: res.message || 'Deduction has been added to schedule.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadDeductionOptions();
                    loadScheduleDeductions();
                } else {
                    Swal.fire('Error', res.message || 'Failed to add deduction.', 'error');
                }
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to add deduction.', 'error');
            }
        });
    }

    function saveDeductionRate(schedId) {
        const $eme = $('.eme-select[data-id="' + schedId + '"]');
        const $emr = $('.emr-select[data-id="' + schedId + '"]');

        ajaxRequest({
            method: 'POST',
            url: "{{ route('transaction.schedule.schedule_of_deductions.save-rate') }}",
            data: {
                _token: "{{ csrf_token() }}",
                id: schedId,
                period: getPeriod(),
                eme: $eme.val(),
                emr: $emr.val()
            },
            successCallback: function (res) {
                if (!res.status) {
                    Swal.fire('Error', res.message || 'Failed to save rate.', 'error');
                    loadScheduleDeductions();
                }
            },
            errorCallback: function () {
                Swal.fire('Error', 'Failed to save rate.', 'error');
                loadScheduleDeductions();
            }
        });
    }

    function deleteScheduleDeduction(id) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete this deduction?',
            text: 'This will remove it from the selected schedule.',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete',
            cancelButtonText: 'Cancel'
        }).then((r) => {
            if (!r.isConfirmed) return;

            ajaxRequest({
                method: 'DELETE',
                url: `{{ route('transaction.schedule.schedule_of_deductions.delete', ':id') }}`.replace(':id', id),
                data: { _token: "{{ csrf_token() }}" },
                successCallback: function (res) {
                    if (res.status) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted!',
                            timer: 1000,
                            showConfirmButton: false
                        });
                        loadScheduleDeductions();
                        loadDeductionOptions();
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