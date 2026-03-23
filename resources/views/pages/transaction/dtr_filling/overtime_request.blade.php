@extends('layouts.app')

@section('title', 'Approved Overtime Requested')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/approvedovertimerequest.css') }}">
@endpush

@section('content')
<div class="page-section" id="otrequest" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Approved Overtime Requested</h5>
                <small class="text-muted">Process approved overtime requests and mark them ready for claim.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <input
                    type="text"
                    id="otReqSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search name..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <ul class="nav nav-tabs" id="otReqTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link active"
                        id="tab-otr-req"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-otr-req"
                        type="button"
                        role="tab"
                    >
                        Approved Overtime Requested
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-otr-approved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-otr-approved"
                        type="button"
                        role="tab"
                    >
                        List of Approved
                    </button>
                </li>
            </ul>

            @php $today = date('Y-m-d'); @endphp
            <div class="otreq-filters">
                <div class="otreq-row">
                    <div class="filter-item">
                        <label class="form-label mb-1" for="otrFrom">Filing Date (From)</label>
                        <input type="date" id="otrFrom" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="otrTo">Filing Date (To)</label>
                        <input type="date" id="otrTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="small text-muted otreq-filter-note">
                            Auto-loads on date change.
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-content pt-2">
                <div class="tab-pane fade show active" id="pane-otr-req" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otReqTable" id="otrTableReq">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th width="70">No.</th>
                                            <th style="min-width:240px;">Name</th>
                                            <th width="140">Filing Date</th>
                                            <th width="180">Inclusive Date</th>
                                            <th width="120">Inclusive Hrs</th>
                                            <th style="min-width:240px;">Purpose</th>
                                            <th width="180">Target</th>
                                            <th width="150" class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-otr-approved" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otReqTable" id="otrTableApproved">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th width="70">No.</th>
                                            <th style="min-width:240px;">Name</th>
                                            <th width="140">Filing Date</th>
                                            <th width="180">Inclusive Date</th>
                                            <th width="120">Inclusive Hrs</th>
                                            <th style="min-width:240px;">Purpose</th>
                                            <th width="180">Target</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="processModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="processForm" class="modal-content process-modal-content">
            @csrf
            <input type="hidden" id="process_id">

            <div class="modal-header process-modal-header">
                <div>
                    <h5 class="modal-title fw-semibold mb-1">Process Overtime Request</h5>
                    <small class="text-muted">Set benefit, rate, date coverage, and overtime hours.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body process-modal-body">
                <div class="process-panel">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Name</label>
                            <input type="text" class="form-control" id="process_employee_name" readonly>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Purpose</label>
                            <textarea class="form-control" id="process_purpose" rows="2" readonly></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Date From</label>
                            <input type="date" class="form-control" id="process_date_from" name="date_from" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Date To</label>
                            <input type="date" class="form-control" id="process_date_to" name="date_to" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Type of Benefit</label>
                            <select class="form-select" id="benefit_id" name="benefit_id" required>
                                <option value="">Select benefit...</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Rate per Hour</label>
                            <input type="number" step="0.001" min="0" class="form-control" id="rate_per_hour" name="rate_per_hour" required>
                        </div>

                        <div class="col-12">
                            <hr class="my-2">
                            <label class="form-label fw-semibold">Hour (24-Hour Format)</label>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">AM In</label>
                            <input type="time" class="form-control" id="process_am_in" name="am_in">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">AM Out</label>
                            <input type="time" class="form-control" id="process_am_out" name="am_out">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">PM In</label>
                            <input type="time" class="form-control" id="process_pm_in" name="pm_in">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">PM Out</label>
                            <input type="time" class="form-control" id="process_pm_out" name="pm_out">
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer process-modal-footer">
                <button type="submit" class="btn btn-success modal-btn">
                    <i class="bi bi-check2-square"></i> Save
                </button>
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    Close
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
let dtOtrReq = null;
let dtOtrApproved = null;
let processModalInstance = null;

$(document).ready(function () {
    const modalUrl = @json(route('transaction.dtr_filling.overtime_request.modal', ['id' => '__ID__']));
    const benefitUrl = @json(route('transaction.dtr_filling.overtime_request.benefits'));
    const processUrl = @json(route('transaction.dtr_filling.overtime_request.process', ['id' => '__ID__']));
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    dtOtrReq = $('#otrTableReq').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        pageLength: 10,
        columnDefs: [
            { targets: [7], orderable: false, searchable: false, className: 'text-end' }
        ],
        language: {
            emptyTable: 'No overtime requests ready for processing.'
        }
    });

    dtOtrApproved = $('#otrTableApproved').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        pageLength: 10,
        language: {
            emptyTable: 'No processed overtime requests found.'
        }
    });

    processModalInstance = new bootstrap.Modal(document.getElementById('processModal'));

    $('#otReqSearch').on('keyup', function () {
        getActiveOtrDT().search(this.value).draw();
    });

    $('#otrFrom, #otrTo').on('change', loadActiveOtrTab);

    document.getElementById('otReqTabs').addEventListener('shown.bs.tab', function () {
        const value = $('#otReqSearch').val();
        getActiveOtrDT().search(value).draw();
        loadActiveOtrTab();
    });

    $('#otrTableReq tbody').on('click', '.btn-process-otr', function () {
        openProcessModal($(this).data('id'));
    });

    $('#benefit_id').on('change', function () {
        const rate = $('#benefit_id option:selected').data('rate');
        if (rate !== undefined && rate !== null && rate !== '') {
            $('#rate_per_hour').val(rate);
        }
    });

    $('#processForm').on('submit', function (e) {
        e.preventDefault();

        const id = $('#process_id').val();

        $.ajax({
            url: processUrl.replace('__ID__', id),
            type: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                benefit_id: $('#benefit_id').val(),
                rate_per_hour: $('#rate_per_hour').val(),
                date_from: $('#process_date_from').val(),
                date_to: $('#process_date_to').val(),
                am_in: $('#process_am_in').val(),
                am_out: $('#process_am_out').val(),
                pm_in: $('#process_pm_in').val(),
                pm_out: $('#process_pm_out').val()
            },
            success: function (res) {
                if (res.status || res.success) {
                    processModalInstance.hide();

                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Processed successfully.',
                        timer: 1400,
                        showConfirmButton: false
                    });

                    loadOtrReq();
                    loadOtrApproved();
                    return;
                }

                Swal.fire('Error', res.message || 'Processing failed.', 'error');
            },
            error: function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Processing failed.', 'error');
            }
        });
    });

    loadActiveOtrTab();

    function openProcessModal(id) {
        $.ajax({
            url: modalUrl.replace('__ID__', id),
            type: 'GET',
            success: function (res) {
                const row = res?.data || {};

                $('#process_id').val(row.id || '');
                $('#process_employee_name').val(row.employee_name || '');
                $('#process_purpose').val(row.purpose || '');
                $('#process_date_from').val(row.date_from || '');
                $('#process_date_to').val(row.date_to || '');
                $('#process_am_in').val((row.am_in || '').slice(0, 5));
                $('#process_am_out').val((row.am_out || '').slice(0, 5));
                $('#process_pm_in').val((row.pm_in || '').slice(0, 5));
                $('#process_pm_out').val((row.pm_out || '').slice(0, 5));

                loadBenefits(benefitUrl);
                processModalInstance.show();
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load process record.', 'error');
            }
        });
    }

    function loadBenefits(url) {
        $.ajax({
            url: url,
            type: 'GET',
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                const $benefit = $('#benefit_id');

                $benefit.empty().append('<option value="">Select benefit...</option>');

                rows.forEach((row) => {
                    $benefit.append(
                        `<option value="${row.id}" data-rate="${escapeHtml(row.ratebeni ?? '')}">
                            ${escapeHtml(row.name ?? '')}
                        </option>`
                    );
                });

                $('#rate_per_hour').val('');
            },
            error: function () {
                $('#benefit_id').empty().append('<option value="">Select benefit...</option>');
                $('#rate_per_hour').val('');
            }
        });
    }
});

function otrFilters() {
    return {
        from: $('#otrFrom').val(),
        to: $('#otrTo').val()
    };
}

function activeOtrKey() {
    const active = document.querySelector('#otReqTabs .nav-link.active');
    return (active && active.id === 'tab-otr-approved') ? 'approved' : 'req';
}

function getActiveOtrDT() {
    return activeOtrKey() === 'approved' ? dtOtrApproved : dtOtrReq;
}

function loadActiveOtrTab() {
    if (activeOtrKey() === 'approved') {
        return loadOtrApproved();
    }

    return loadOtrReq();
}

function loadOtrReq() {
    ajaxRequest({
        method: 'GET',
        url: "{{ route('transaction.dtr_filling.overtime_request.load') }}",
        data: otrFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map((row, index) => ([
                index + 1,
                escapeHtml(row.name ?? ''),
                escapeHtml(row.filing_date ?? ''),
                escapeHtml(row.inclusive_date ?? ''),
                escapeHtml(row.inclusive_hrs ?? ''),
                escapeHtml(row.purpose ?? ''),
                escapeHtml(row.target ?? ''),
                renderReqAction(row)
            ]));

            dtOtrReq.clear().rows.add(rows).draw(false);
        },
        errorCallback: function () {
            dtOtrReq.clear().draw(false);
            Swal.fire('Error', 'Unable to load overtime requests.', 'error');
        }
    });
}

function loadOtrApproved() {
    ajaxRequest({
        method: 'GET',
        url: "{{ route('transaction.dtr_filling.overtime_request.approved') }}",
        data: otrFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map((row, index) => ([
                index + 1,
                escapeHtml(row.name ?? ''),
                escapeHtml(row.filing_date ?? ''),
                escapeHtml(row.inclusive_date ?? ''),
                escapeHtml(row.inclusive_hrs ?? ''),
                escapeHtml(row.purpose ?? ''),
                escapeHtml(row.target ?? '')
            ]));

            dtOtrApproved.clear().rows.add(rows).draw(false);
        },
        errorCallback: function () {
            dtOtrApproved.clear().draw(false);
            Swal.fire('Error', 'Unable to load approved overtime requests.', 'error');
        }
    });
}

function renderReqAction(row) {
    if (!row.can_process) {
        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm btn-outline-secondary"
                        disabled>
                    <i class="bi bi-check2-circle"></i>
                </button>
            </div>
        `;
    }

    return `
        <div class="d-flex justify-content-end gap-1">
            <button type="button"
                    class="btn btn-sm btn-outline-success btn-process-otr"
                    data-id="${row.id}"
                    title="Process">
                <i class="bi bi-check2-square"></i> Process
            </button>
        </div>
    `;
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
@endpush