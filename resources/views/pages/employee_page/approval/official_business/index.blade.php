@extends('layouts.app')

@section('title', 'Official Business Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employeetable.css') }}">
@endpush

@section('content')
<div class="page-section" id="officialBusinessApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Official Business Approval</h5>
                <small class="text-muted">Review and approve official business requests.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="approvalSearch" class="form-control form-control-sm table-search" placeholder="Search official business...">
            </div>
        </div>

        <div class="card-body p-3">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Filing Date From</label>
                    <input type="date" class="form-control" id="dateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">To</label>
                    <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold mb-1">Status</label>
                    <select id="filterStatus" class="form-select">
                        <option value="pending" selected>Pending</option>
                        <option value="approved">Approved</option>
                        <option value="disapproved">Disapproved</option>
                        <option value="all">All</option>
                    </select>
                </div>
            </div>

            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100" id="approvalTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th>Employee</th>
                                <th width="130">Filing Date</th>
                                <th width="130">From</th>
                                <th width="130">To</th>
                                <th>Purpose</th>
                                <th>Status</th>
                                <th width="150" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="approvalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Official Business Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><strong>Employee:</strong> <span id="view_employee_name"></span></div>
                    <div class="col-md-3"><strong>Code:</strong> <span id="view_employee_code"></span></div>
                    <div class="col-md-3"><strong>Status:</strong> <span id="view_status"></span></div>
                    <div class="col-md-4"><strong>Designation:</strong> <span id="view_designation"></span></div>
                    <div class="col-md-4"><strong>Department:</strong> <span id="view_department"></span></div>
                    <div class="col-md-4"><strong>Branch:</strong> <span id="view_branch"></span></div>
                    <div class="col-md-3"><strong>Filing Date:</strong> <span id="view_filing_date"></span></div>
                    <div class="col-md-3"><strong>Date From:</strong> <span id="view_travel_from"></span></div>
                    <div class="col-md-3"><strong>Date To:</strong> <span id="view_travel_to"></span></div>
                    <div class="col-md-3"><strong>Noted By:</strong> <span id="view_noted_by"></span></div>
                    <div class="col-md-3"><strong>AM In:</strong> <span id="view_am_in"></span></div>
                    <div class="col-md-3"><strong>AM Out:</strong> <span id="view_am_out"></span></div>
                    <div class="col-md-3"><strong>PM In:</strong> <span id="view_pm_in"></span></div>
                    <div class="col-md-3"><strong>PM Out:</strong> <span id="view_pm_out"></span></div>
                    <div class="col-12"><strong>Destination:</strong> <div id="view_destination" class="border rounded p-2 bg-light"></div></div>
                    <div class="col-12"><strong>Purpose:</strong> <div id="view_purpose" class="border rounded p-2 bg-light"></div></div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Disapproval Reason</label>
                    <textarea class="form-control" rows="4" id="disapprove_reason"></textarea>
                </div>
            </div>

            <div class="modal-footer">
                <input type="hidden" id="approval_ob_id">

                <button type="button" class="btn btn-danger" id="btnDisapproveOB">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success" id="btnNoteOB">
                    <i class="bi bi-check-circle"></i> Noted
                </button>

                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Close
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let approvalTable = null;
let approvalModalInstance = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.approval.official_business.list'));
    const showUrl = @json(route('employee_page.approval.official_business.show', ['id' => '__ID__']));
    const noteUrl = @json(route('employee_page.approval.official_business.note', ['id' => '__ID__']));
    const disapproveUrl = @json(route('employee_page.approval.official_business.disapprove', ['id' => '__ID__']));

    approvalModalInstance = new bootstrap.Modal(document.getElementById('approvalModal'));

    function apiUrl(tpl, id) {
        return tpl.replace('__ID__', id);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function time12(value){
        if(!value) return '';
        const parts = String(value).split(':');
        if(parts.length < 2) return value;
        let h = parseInt(parts[0], 10);
        const m = parts[1];
        const ampm = h >= 12 ? 'pm' : 'am';
        h = h % 12;
        if(h === 0) h = 12;
        return `${String(h).padStart(2,'0')}:${m} ${ampm}`;
    }

    approvalTable = $('#approvalTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10
    });

    $('#approvalSearch').on('keyup', function () {
        approvalTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo, #filterStatus').on('change', function () {
        loadApprovals();
    });

    $('#approvalTable tbody').on('click', '.btn-view-ob', function () {
        viewRecord($(this).data('id'));
    });

    $('#btnNoteOB').on('click', function () {
        const id = $('#approval_ob_id').val();

        Swal.fire({
            icon: 'question',
            title: 'Mark this official business request as noted?',
            showCancelButton: true,
            confirmButtonText: 'Noted',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) return;

            $.ajax({
                url: apiUrl(noteUrl, id),
                type: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (res.status || res.success) {
                        approvalModalInstance.hide();
                        Swal.fire('Success', res.message || 'Official business noted successfully.', 'success');
                        loadApprovals();
                        return;
                    }

                    Swal.fire('Error', res.message || 'Noted action failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Noted action failed.', 'error');
                }
            });
        });
    });

    $('#btnDisapproveOB').on('click', function () {
        const id = $('#approval_ob_id').val();

        Swal.fire({
            icon: 'warning',
            title: 'Disapprove this official business request?',
            showCancelButton: true,
            confirmButtonText: 'Disapprove',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) return;

            $.ajax({
                url: apiUrl(disapproveUrl, id),
                type: 'POST',
                data: {
                    _token: '{{ csrf_token() }}',
                    reason: $('#disapprove_reason').val()
                },
                success: function (res) {
                    if (res.status || res.success) {
                        approvalModalInstance.hide();
                        Swal.fire('Success', res.message || 'Disapproved successfully.', 'success');
                        loadApprovals();
                        return;
                    }

                    Swal.fire('Error', res.message || 'Disapproval failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Disapproval failed.', 'error');
                }
            });
        });
    });

    loadApprovals();

    function loadApprovals() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val(),
                status: $('#filterStatus').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                approvalTable.clear();

                rows.forEach((row, index) => {
                    approvalTable.row.add([
                        index + 1,
                        escapeHtml(row.employee_name ?? ''),
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(row.travel_from ?? ''),
                        escapeHtml(row.travel_to ?? ''),
                        escapeHtml(row.purpose ?? ''),
                        renderStatus(row.status),
                        `<div class="d-flex justify-content-end gap-1">
                            <button type="button" class="btn btn-primary btn-sm btn-view-ob" data-id="${row.id}">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>`
                    ]);
                });

                approvalTable.draw();
            },
            error: function () {
                approvalTable.clear().draw();
                Swal.fire('Error', 'Failed to load approval records.', 'error');
            }
        });
    }

    function renderStatus(status){
        const raw = status ?? 'Pending';
        const value = String(raw).toLowerCase();

        if(value === 'approved'){
            return '<span class="badge bg-success">Approved</span>';
        }

        if(value.includes('disapproved')){
            return '<span class="badge bg-danger">' + escapeHtml(raw) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(raw) + '</span>';
    }

    function viewRecord(id) {
        $.ajax({
            url: apiUrl(showUrl, id),
            type: 'GET',
            success: function (res) {
                const row = res?.data || {};

                $('#approval_ob_id').val(row.id || '');
                $('#view_employee_name').text(row.employee_name || '');
                $('#view_employee_code').text(row.employee_code || '');
                $('#view_designation').text(row.designation || '');
                $('#view_department').text(row.department || '');
                $('#view_branch').text(row.branch || '');
                $('#view_filing_date').text(row.filing_date || '');
                $('#view_travel_from').text(row.travel_from || '');
                $('#view_travel_to').text(row.travel_to || '');
                $('#view_noted_by').text(row.noted_by || '');
                $('#view_am_in').text(time12(row.am_in || ''));
                $('#view_am_out').text(time12(row.am_out || ''));
                $('#view_pm_in').text(time12(row.pm_in || ''));
                $('#view_pm_out').text(time12(row.pm_out || ''));
                $('#view_destination').text(row.destination || '');
                $('#view_purpose').text(row.purpose || '');
                $('#view_status').text(row.status || '');
                $('#disapprove_reason').val('');

                const pending = String(row.status || '').toLowerCase().includes('for approval');
                $('#btnNoteOB').toggle(pending);
                $('#btnDisapproveOB').toggle(pending);

                approvalModalInstance.show();
            }, 
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load official business details.', 'error');
            }
        });
    }
});
</script>
@endpush