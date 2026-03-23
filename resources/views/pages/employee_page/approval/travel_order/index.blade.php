@extends('layouts.app')

@section('title', 'Travel Order Approval')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travelorderapproval.css') }}">

<style>
    #approvalSearch {
        width: 260px;
    }
</style>
@endpush

@section('content')
<div class="page-section" id="travelOrderApproval" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Travel Order Approval</h5>
                <small class="text-muted">Review and approve employee travel orders.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="approvalSearch" class="form-control form-control-sm table-search" placeholder="Search travel order...">
            </div>
        </div>

        <div class="card-body p-3">
            <div class="page-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="dateFrom">Filing Date From</label>
                        <input type="date" class="form-control" id="dateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="dateTo">To</label>
                        <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold mb-1" for="filterStatus">Status</label>
                        <select id="filterStatus" class="form-select">
                            <option value="pending" selected>Pending</option>
                            <option value="approved">Approved</option>
                            <option value="disapproved">Disapproved</option>
                            <option value="all">All</option>
                        </select>
                    </div>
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
                                <th width="220">Status</th>
                                <th width="220" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="approvalViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header">
                <div class="toa-modal-title">
                    <div class="toa-modal-title-icon">
                        <i class="bi bi-airplane"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0">Travel Order Details</h4>
                        <small class="text-muted">Review the travel order and itinerary before taking action.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="toa-layout">
                    <div class="toa-card toa-card-full">
                        <div class="toa-card-head">
                            <div class="toa-card-head-icon">
                                <i class="bi bi-person-badge"></i>
                            </div>
                            <div>
                                <h6>Employee Information</h6>
                                <small>Basic employee and filing details</small>
                            </div>
                        </div>

                        <div class="toa-card-body">
                            <div class="toa-info-grid">
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Employee</span>
                                    <div class="toa-info-value" id="view_employee_name"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Code</span>
                                    <div class="toa-info-value" id="view_employee_code"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Status</span>
                                    <div class="toa-info-value" id="view_status"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Position</span>
                                    <div class="toa-info-value" id="view_position"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Department</span>
                                    <div class="toa-info-value" id="view_department"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Branch</span>
                                    <div class="toa-info-value" id="view_branch"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Filing Date</span>
                                    <div class="toa-info-value" id="view_filing_date"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Travel From</span>
                                    <div class="toa-info-value" id="view_travel_from"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Travel To</span>
                                    <div class="toa-info-value" id="view_travel_to"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="toa-card toa-details-card">
                        <div class="toa-card-head">
                            <div class="toa-card-head-icon">
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div>
                                <h6>Travel Order Details</h6>
                                <small>Approvers, time schedule and purpose</small>
                            </div>
                        </div>

                        <div class="toa-card-body">
                            <div class="toa-info-grid toa-info-grid-2">
                                <div class="toa-info-item">
                                    <span class="toa-info-label">Checked By</span>
                                    <div class="toa-info-value" id="view_checked_by"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">Approved By</span>
                                    <div class="toa-info-value" id="view_approved_by"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">AM In</span>
                                    <div class="toa-info-value" id="view_am_in"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">AM Out</span>
                                    <div class="toa-info-value" id="view_am_out"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">PM In</span>
                                    <div class="toa-info-value" id="view_pm_in"></div>
                                </div>

                                <div class="toa-info-item">
                                    <span class="toa-info-label">PM Out</span>
                                    <div class="toa-info-value" id="view_pm_out"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="form-label">Purpose</label>
                                <div id="view_purpose" class="toa-content-box"></div>
                            </div>
                        </div>
                    </div>

                    <div class="toa-card toa-itinerary-card">
                        <div class="toa-card-head">
                            <div class="toa-card-head-icon">
                                <i class="bi bi-map"></i>
                            </div>
                            <div>
                                <h6>Travel Itinerary</h6>
                                <small>Reviewed itinerary entries for this travel order</small>
                            </div>
                        </div>

                        <div class="toa-card-body">
                            <div class="table-responsive toa-itinerary-table-wrap">
                                <table class="table table-bordered align-middle mb-0 toa-itinerary-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Travel Date</th>
                                            <th>Place Visited</th>
                                            <th>Departure</th>
                                            <th>Arrival</th>
                                            <th>Means of Transportation</th>
                                            <th>Transportation</th>
                                            <th>Allowance</th>
                                            <th>Total Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody id="view_itinerary_rows"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <input type="hidden" id="view_travel_id">

                <button type="button" class="btn btn-danger modal-btn" id="btnDisapproveTravel">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success modal-btn" id="btnApproveTravel">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let approvalTable = null;
let approvalViewModal = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.approval.travel_order.list'));
    const showUrl = @json(route('employee_page.approval.travel_order.show', ['id' => '__ID__']));
    const approveUrl = @json(route('employee_page.approval.travel_order.approve', ['id' => '__ID__']));
    const disapproveUrl = @json(route('employee_page.approval.travel_order.disapprove', ['id' => '__ID__']));

    approvalViewModal = new bootstrap.Modal(document.getElementById('approvalViewModal'));

    function routeWithId(template, id) {
        return template.replace('__ID__', id);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function formatDisplayTime(value) {
        if (!value) return '';
        const text = String(value).trim();
        const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);

        if (!match) return text;

        let hour = parseInt(match[1], 10);
        const minute = match[2];
        const suffix = hour >= 12 ? 'pm' : 'am';

        hour = hour % 12;
        if (hour === 0) hour = 12;

        return `${String(hour).padStart(2, '0')}:${minute} ${suffix}`;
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

    if ($.fn.select2) {
        $('#filterStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    $('#approvalSearch').on('keyup', function () {
        approvalTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo, #filterStatus').on('change', function () {
        loadApprovalList();
    });

    $('#approvalTable tbody').on('click', '.btn-view-travel', function () {
        viewTravel($(this).data('id'));
    });

    $('#btnApproveTravel').on('click', function () {
        const id = $('#view_travel_id').val();

        Swal.fire({
            icon: 'question',
            title: 'Approve this travel order?',
            showCancelButton: true,
            confirmButtonText: 'Approve',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) return;

            $.ajax({
                url: routeWithId(approveUrl, id),
                type: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (res.status || res.success) {
                        Swal.fire('Success', res.message || 'Approved successfully.', 'success');
                        approvalViewModal.hide();
                        loadApprovalList();
                        return;
                    }

                    Swal.fire('Error', res.message || 'Approval failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Approval failed.', 'error');
                }
            });
        });
    });

    $('#btnDisapproveTravel').on('click', function () {
        const id = $('#view_travel_id').val();

        Swal.fire({
            icon: 'warning',
            title: 'Disapprove this travel order?',
            showCancelButton: true,
            confirmButtonText: 'Disapprove',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) return;

            $.ajax({
                url: routeWithId(disapproveUrl, id),
                type: 'POST',
                data: { _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (res.status || res.success) {
                        Swal.fire('Success', res.message || 'Disapproved successfully.', 'success');
                        approvalViewModal.hide();
                        loadApprovalList();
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

    loadApprovalList();

    function loadApprovalList() {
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
                        renderActions(row)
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

    function renderStatus(status) {
        const value = String(status ?? '').toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value.includes('disapproved')) {
            return '<span class="badge bg-danger">' + escapeHtml(status) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(status) + '</span>';
    }

    function renderActions(row) {
        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm btn-outline-primary toa-action-btn btn-view-travel"
                        data-id="${row.id}">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
        `;
    }

    function viewTravel(id) {
        $.ajax({
            url: routeWithId(showUrl, id),
            type: 'GET',
            success: function (res) {
                const row = res?.data;
                if (!row) {
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                $('#view_travel_id').val(row.id ?? '');
                $('#view_employee_name').text(row.employee_name ?? '');
                $('#view_employee_code').text(row.employee_code ?? '');
                $('#view_position').text(row.position ?? '');
                $('#view_department').text(row.department ?? '');
                $('#view_branch').text(row.branch ?? '');
                $('#view_filing_date').text(row.filing_date ?? '');
                $('#view_travel_from').text(row.travel_from ?? '');
                $('#view_travel_to').text(row.travel_to ?? '');
                $('#view_checked_by').text(row.checked_by ?? '');
                $('#view_approved_by').text(row.approved_by ?? '');
                $('#view_am_in').text(formatDisplayTime(row.am_in ?? ''));
                $('#view_am_out').text(formatDisplayTime(row.am_out ?? ''));
                $('#view_pm_in').text(formatDisplayTime(row.pm_in ?? ''));
                $('#view_pm_out').text(formatDisplayTime(row.pm_out ?? ''));
                $('#view_status').text(row.status ?? '');
                $('#view_purpose').text(row.purpose ?? '');

                let html = '';

                (row.itineraries || []).forEach(function (item) {
                    html += `
                        <tr>
                            <td>${escapeHtml(item.datetravel ?? '')}</td>
                            <td>${escapeHtml(item.placevisit ?? '')}</td>
                            <td>${escapeHtml(formatDisplayTime(item.departime ?? ''))}</td>
                            <td>${escapeHtml(formatDisplayTime(item.arrivaltime ?? ''))}</td>
                            <td>${escapeHtml(item.meanstransport ?? '')}</td>
                            <td>${escapeHtml(item.transportation ?? '')}</td>
                            <td>${escapeHtml(item.allowance ?? '')}</td>
                            <td>${escapeHtml(item.totalamnt ?? '')}</td>
                        </tr>
                    `;
                });

                if (!html) {
                    html = '<tr><td colspan="8" class="text-center text-muted">No itinerary records found.</td></tr>';
                }

                $('#view_itinerary_rows').html(html);

                $('#btnApproveTravel').toggle(!!row.can_approve);
                $('#btnDisapproveTravel').toggle(!!row.can_disapprove);

                approvalViewModal.show();
            },
            error: function () {
                Swal.fire('Error', 'Unable to load travel order details.', 'error');
            }
        });
    }
});
</script>
@endpush