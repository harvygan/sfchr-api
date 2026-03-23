@extends('layouts.app')

@section('title', 'Leave Filling')

@php
    $today = now()->format('Y-m-d');
    $monthStart = now()->startOfMonth()->format('Y-m-d');
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/leavefilling.css') }}">
@endpush

@section('content')
<div class="page-section" id="leavepage" role="tabpanel">
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Leave Filling</h5>
                <small class="text-muted">Manage leave filings, approvals, and dis-approvals.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <input
                    type="text"
                    id="leaveSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search name..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <ul class="nav nav-tabs leave-tab-nav" id="leaveTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link active"
                        id="tab-pending"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-pending"
                        type="button"
                        role="tab"
                    >
                        Leave Filling
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-approved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-approved"
                        type="button"
                        role="tab"
                    >
                        List of Approved
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-disapproved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-disapproved"
                        type="button"
                        role="tab"
                    >
                        List of Dis-Approved
                    </button>
                </li>
            </ul>

            <div class="page-filters leave-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="leaveFrom">Filing Date From</label>
                        <input type="date" id="leaveFrom" class="form-control" value="{{ $monthStart }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="leaveTo">Filing Date To</label>
                        <input type="date" id="leaveTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="col-lg-6">
                        <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="text-muted small leave-filter-note">
                            Tip: Changing the date range automatically reloads the active tab.
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-content pt-2">
                <div class="tab-pane fade show active" id="pane-pending" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 leaveTable" id="leavePendingTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th width="70">No.</th>
                                        <th width="140">Filing Date</th>
                                        <th width="180">Inclusive Date</th>
                                        <th>Name</th>
                                        <th width="90">NWD</th>
                                        <th width="120">Leave Day</th>
                                        <th width="120">Status</th>
                                        <th width="160" class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-approved" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 leaveTable" id="leaveApprovedTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th width="70">No.</th>
                                        <th width="140">Filing Date</th>
                                        <th width="180">Inclusive Date</th>
                                        <th>Name</th>
                                        <th width="90">NWD</th>
                                        <th width="120">Leave Day</th>
                                        <th width="120">Status</th>
                                        <th width="160" class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-disapproved" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 leaveTable" id="leaveDisapprovedTable">
                                <thead class="table-light text-uppercase small">
                                    <tr>
                                        <th width="70">No.</th>
                                        <th width="140">Filing Date</th>
                                        <th width="180">Inclusive Date</th>
                                        <th>Name</th>
                                        <th width="90">NWD</th>
                                        <th width="120">Leave Day</th>
                                        <th width="120">Status</th>
                                        <th width="160" class="text-end">Action</th>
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

<div class="modal fade" id="leaveActionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="leaveActionForm" class="modal-content">
            @csrf
            <input type="hidden" id="leave_action_id">

            <div class="modal-header">
                <div class="lf-modal-title">
                    <div class="lf-modal-title-icon">
                        <i class="bi bi-calendar2-check"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Leave Approval Details</h4>
                        <small class="text-muted">Review leave details and process final HR / Admin action.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="lf-modal-layout">

                    <div class="lf-card">
                        <div class="lf-card-head">
                            <div class="lf-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Employee and filing summary</small>
                            </div>
                        </div>

                        <div class="lf-card-body">
                            <div class="lf-info-grid lf-info-grid-4">
                                <div class="lf-info-item">
                                    <span class="lf-info-label">Employee</span>
                                    <div class="lf-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Code</span>
                                    <div class="lf-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Status</span>
                                    <div class="lf-info-value" id="view_status"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Designation</span>
                                    <div class="lf-info-value" id="view_designation"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Department</span>
                                    <div class="lf-info-value" id="view_department"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Branch</span>
                                    <div class="lf-info-value" id="view_branch"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Filing Date</span>
                                    <div class="lf-info-value" id="view_filing_date"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Inclusive From</span>
                                    <div class="lf-info-value" id="view_inclusive_from"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Inclusive To</span>
                                    <div class="lf-info-value" id="view_inclusive_to"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Leave Type</span>
                                    <div class="lf-info-value" id="view_leave_type"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">NWD</span>
                                    <div class="lf-info-value" id="view_nwd"></div>
                                </div>

                                <div class="lf-info-item">
                                    <span class="lf-info-label">Commutation</span>
                                    <div class="lf-info-value" id="view_commutation"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="lf-card">
                        <div class="lf-card-head">
                            <div class="lf-card-head-icon">
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div>
                                <h6>Leave Application Details</h6>
                                <small>Leave allocation and submitted remarks</small>
                            </div>
                        </div>

                        <div class="lf-card-body">
                            <div class="lf-bottom-grid">
                                <div class="lf-stack">
                                    <div class="lf-info-grid lf-info-grid-3">
                                        <div class="lf-info-item">
                                            <span class="lf-info-label">SL</span>
                                            <div class="lf-info-value" id="view_apply_sl"></div>
                                        </div>

                                        <div class="lf-info-item">
                                            <span class="lf-info-label">VL</span>
                                            <div class="lf-info-value" id="view_apply_vl"></div>
                                        </div>

                                        <div class="lf-info-item">
                                            <span class="lf-info-label">Total</span>
                                            <div class="lf-info-value" id="view_apply_total"></div>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="form-label">Spent Leave / Note</label>
                                        <div id="view_spentname" class="leave-view-box"></div>
                                    </div>

                                    <div>
                                        <label class="form-label">Purpose</label>
                                        <div id="view_purpose" class="leave-view-box"></div>
                                    </div>

                                    <div>
                                        <label class="form-label">Recommended By</label>
                                        <div id="view_recommended_by" class="leave-view-box"></div>
                                    </div>

                                    <div>
                                        <label class="form-label">Immediate Superior Remark</label>
                                        <div id="view_superior_remark" class="leave-view-box"></div>
                                    </div>
                                </div>

                                <div class="lf-stack">
                                    <div class="lf-section-title">Final HR / Admin Action</div>

                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <label class="form-label" for="approved_with_pay">Approved With Pay</label>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                class="form-control"
                                                id="approved_with_pay"
                                                name="approved_with_pay"
                                            >
                                        </div>

                                        <div class="col-md-4">
                                            <label class="form-label" for="approved_without_pay">Approved Without Pay</label>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                class="form-control"
                                                id="approved_without_pay"
                                                name="approved_without_pay"
                                            >
                                        </div>

                                        <div class="col-md-4">
                                            <label class="form-label" for="approved_others">Approved Others</label>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                class="form-control"
                                                id="approved_others"
                                                name="approved_others"
                                            >
                                        </div>

                                        <div class="col-12">
                                            <label class="form-label" for="approved_others_text">Others Text</label>
                                            <input
                                                type="text"
                                                class="form-control"
                                                id="approved_others_text"
                                                name="approved_others_text"
                                            >
                                        </div>

                                        <div class="col-12">
                                            <label class="form-label" for="hr_remark">HR Remark</label>
                                            <textarea
                                                class="form-control"
                                                rows="6"
                                                id="hr_remark"
                                                name="hr_remark"
                                            ></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger modal-btn" id="btnDisapproveLeave">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn" id="btnApproveLeave">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Close
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
let dtPending = null;
let dtApproved = null;
let dtDisapproved = null;
let leaveActionModalInstance = null;

$(document).ready(function () {
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    const tableConfig = (emptyText) => ({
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
            emptyTable: emptyText
        },
        columnDefs: [
            { targets: [7], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    dtPending = $('#leavePendingTable').DataTable(tableConfig('No leave filing records found.'));
    dtApproved = $('#leaveApprovedTable').DataTable(tableConfig('No approved leave records found.'));
    dtDisapproved = $('#leaveDisapprovedTable').DataTable(tableConfig('No dis-approved leave records found.'));

    leaveActionModalInstance = new bootstrap.Modal(document.getElementById('leaveActionModal'));

    $('#leaveSearch').on('keyup', function () {
        getActiveDT().search(this.value).draw();
    });

    $('#leaveFrom, #leaveTo').on('change', function () {
        loadActiveLeaveTab();
    });

    $('#leaveTabs').on('shown.bs.tab', function () {
        getActiveDT().search($('#leaveSearch').val()).draw();
        loadActiveLeaveTab();
    });

    $(document).on('click', '.btn-view-leave', function () {
        viewLeave($(this).data('id'));
    });

    $('#btnApproveLeave').on('click', function () {
        approveLeave();
    });

    $('#btnDisapproveLeave').on('click', function () {
        disapproveLeave();
    });

    loadActiveLeaveTab();
});

function getLeaveFilters() {
    return {
        from: $('#leaveFrom').val(),
        to: $('#leaveTo').val()
    };
}

function getActiveKey() {
    const active = document.querySelector('#leaveTabs .nav-link.active');

    if (!active) {
        return 'pending';
    }

    if (active.id === 'tab-approved') {
        return 'approved';
    }

    if (active.id === 'tab-disapproved') {
        return 'disapproved';
    }

    return 'pending';
}

function getActiveDT() {
    const key = getActiveKey();

    if (key === 'approved') {
        return dtApproved;
    }

    if (key === 'disapproved') {
        return dtDisapproved;
    }

    return dtPending;
}

function loadActiveLeaveTab() {
    const key = getActiveKey();

    if (key === 'approved') {
        loadLeaveApproved();
        return;
    }

    if (key === 'disapproved') {
        loadLeaveDisapproved();
        return;
    }

    loadLeavePending();
}

function loadLeavePending() {
    ajaxRequest({
        method: 'GET',
        url: @json(route('transaction.dtr_filling.leave.load')),
        data: getLeaveFilters(),
        successCallback: function (res) {
            populateTable(dtPending, res.data?.list || [], 'pending');
        },
        errorCallback: function () {
            dtPending.clear().draw(false);
            Swal.fire('Error', 'Unable to load pending leave list.', 'error');
        }
    });
}

function loadLeaveApproved() {
    ajaxRequest({
        method: 'GET',
        url: @json(route('transaction.dtr_filling.leave.approved')),
        data: getLeaveFilters(),
        successCallback: function (res) {
            populateTable(dtApproved, res.data?.list || [], 'approved');
        },
        errorCallback: function () {
            dtApproved.clear().draw(false);
            Swal.fire('Error', 'Unable to load approved leave list.', 'error');
        }
    });
}

function loadLeaveDisapproved() {
    ajaxRequest({
        method: 'GET',
        url: @json(route('transaction.dtr_filling.leave.disapproved')),
        data: getLeaveFilters(),
        successCallback: function (res) {
            populateTable(dtDisapproved, res.data?.list || [], 'disapproved');
        },
        errorCallback: function () {
            dtDisapproved.clear().draw(false);
            Swal.fire('Error', 'Unable to load dis-approved leave list.', 'error');
        }
    });
}

function populateTable(table, list) {
    const rows = list.map((row, index) => ([
        index + 1,
        escapeHtml(row.filing_date ?? ''),
        escapeHtml(row.inclusive_date ?? ''),
        escapeHtml(row.name ?? ''),
        escapeHtml(row.nwd ?? ''),
        escapeHtml(row.leave_day ?? ''),
        renderStatusBadge(row.status ?? 'PENDING'),
        `
            <div class="d-flex justify-content-end gap-1">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary btn-view-leave"
                    data-id="${escapeHtml(row.id ?? '')}"
                    title="View"
                >
                    <i class="bi bi-eye"></i>
                </button>
            </div>
        `
    ]));

    table.clear().rows.add(rows).draw(false);
}

function viewLeave(id) {
    if (!id) {
        return;
    }

    ajaxRequest({
        method: 'GET',
        url: @json(route('transaction.dtr_filling.leave.show', ['leave' => '__ID__'])).replace('__ID__', id),
        successCallback: function (res) {
            const row = res.data || {};
            const pending = String(row.status || '').toUpperCase() === 'PENDING';

            $('#leave_action_id').val(row.id || '');
            $('#view_employee_name').text(row.employee_name || '');
            $('#view_employee_code').text(row.employee_code || '');
            $('#view_designation').text(row.designation || '');
            $('#view_department').text(row.department || '');
            $('#view_branch').text(row.branch || '');
            $('#view_filing_date').text(row.filing_date || '');
            $('#view_inclusive_from').text(row.inclusive_from || '');
            $('#view_inclusive_to').text(row.inclusive_to || '');
            $('#view_leave_type').text(row.leave_type || '');
            $('#view_nwd').text(row.nwd || '');
            $('#view_apply_sl').text(row.apply_sl || '');
            $('#view_apply_vl').text(row.apply_vl || '');
            $('#view_apply_total').text(row.apply_total || '');
            $('#view_commutation').text(row.commutation || '');
            $('#view_spentname').text(row.spentname || '');
            $('#view_purpose').text(row.purpose || '');
            $('#view_recommended_by').text(row.recommended_by || '');
            $('#view_superior_remark').text(row.superior_remark || '');
            $('#view_status').html(renderStatusBadge(row.status || ''));

            $('#approved_with_pay').val(Number(row.approved_with_pay || 0).toFixed(2));
            $('#approved_without_pay').val(Number(row.approved_without_pay || 0).toFixed(2));
            $('#approved_others').val(Number(row.approved_others || 0).toFixed(2));
            $('#approved_others_text').val(row.approved_others_text || '');
            $('#hr_remark').val(row.hr_remark || '');

            toggleModalActionState(pending);

            leaveActionModalInstance.show();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load leave details.', 'error');
        }
    });
}

function toggleModalActionState(isPending) {
    $('#approved_with_pay').prop('readonly', !isPending);
    $('#approved_without_pay').prop('readonly', !isPending);
    $('#approved_others').prop('readonly', !isPending);
    $('#approved_others_text').prop('readonly', !isPending);
    $('#hr_remark').prop('readonly', !isPending);

    $('#btnApproveLeave').toggle(isPending);
    $('#btnDisapproveLeave').toggle(isPending);
}

function approveLeave() {
    const id = $('#leave_action_id').val();

    if (!id) {
        return;
    }

    ajaxRequest({
        method: 'POST',
        url: @json(route('transaction.dtr_filling.leave.approve')),
        data: {
            _token: @json(csrf_token()),
            id: id,
            approved_with_pay: $('#approved_with_pay').val(),
            approved_without_pay: $('#approved_without_pay').val(),
            approved_others: $('#approved_others').val(),
            approved_others_text: $('#approved_others_text').val(),
            hr_remark: $('#hr_remark').val()
        },
        successCallback: function (res) {
            leaveActionModalInstance.hide();
            Swal.fire('Approved', res.message || 'Leave has been approved.', 'success');
            loadActiveLeaveTab();
        },
        errorCallback: function (xhr) {
            const message = xhr?.responseJSON?.message
                || xhr?.responseJSON?.errors?.approved_with_pay?.[0]
                || xhr?.responseJSON?.errors?.approved_without_pay?.[0]
                || xhr?.responseJSON?.errors?.approved_others?.[0]
                || xhr?.responseJSON?.errors?.approved_others_text?.[0]
                || 'Approve failed.';

            Swal.fire('Error', message, 'error');
        }
    });
}

function disapproveLeave() {
    const id = $('#leave_action_id').val();

    if (!id) {
        return;
    }

    ajaxRequest({
        method: 'POST',
        url: @json(route('transaction.dtr_filling.leave.disapprove')),
        data: {
            _token: @json(csrf_token()),
            id: id,
            hr_remark: $('#hr_remark').val()
        },
        successCallback: function (res) {
            leaveActionModalInstance.hide();
            Swal.fire('Done', res.message || 'Leave has been dis-approved.', 'success');
            loadActiveLeaveTab();
        },
        errorCallback: function (xhr) {
            const message = xhr?.responseJSON?.message
                || xhr?.responseJSON?.errors?.hr_remark?.[0]
                || 'Disapprove failed.';

            Swal.fire('Error', message, 'error');
        }
    });
}

function renderStatusBadge(status) {
    const value = String(status ?? '').toUpperCase();

    if (value === 'APPROVED') {
        return '<span class="badge bg-success">Approved</span>';
    }

    if (value === 'DISAPPROVED') {
        return '<span class="badge bg-danger">Disapproved</span>';
    }

    return '<span class="badge bg-warning text-dark">Pending</span>';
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