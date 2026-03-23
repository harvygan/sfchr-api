@extends('layouts.app')

@section('title', 'Overtime Claim')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimeclaim.css') }}">
@endpush

@section('content')
<div class="page-section" id="employeeOTClaim" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Claim</h5>
                <small class="text-muted">Claim existing overtime records.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="ocSearch" class="form-control form-control-sm table-search" placeholder="Search overtime claim...">
            </div>
        </div>

        <div class="card-body p-3">
            <div class="page-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1">Filing Date From</label>
                        <input type="date" class="form-control" id="dateFrom" value="{{ now()->format('Y-m-d') }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1">To</label>
                        <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100" id="ocTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="140">Filing Date</th>
                                <th width="220">Inclusive Date</th>
                                <th width="140">Inclusive Hours</th>
                                <th>Target</th>
                                <th>Accomplishment</th>
                                <th width="140">Status</th>
                                <th width="170" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="ocModal" tabindex="-1" aria-labelledby="ocModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="ocForm" class="modal-content">
            @csrf

            <div class="modal-header">
                <div class="oc-modal-title">
                    <div class="oc-modal-title-icon">
                        <i class="bi bi-receipt-cutoff"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="ocModalLabel">Overtime Claim</h4>
                        <small>Review the overtime details and submit your accomplishment.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="claim_id">

                <div class="oc-layout">
                    <div class="oc-stack">
                        <div class="oc-card">
                            <div class="oc-card-head">
                                <div class="oc-card-head-icon">
                                    <i class="bi bi-person-badge"></i>
                                </div>
                                <div>
                                    <h6>Basic Information</h6>
                                    <small>Filing and employee details</small>
                                </div>
                            </div>

                            <div class="oc-card-body">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Filing Date</label>
                                        <input type="date" class="form-control" id="filing_date" name="filing_date" required>
                                    </div>

                                    <div class="col-md-8">
                                        <label class="form-label">Name</label>
                                        <input type="text" class="form-control" id="employee_name" readonly>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">Inclusive Date</label>
                                        <input type="text" class="form-control" id="inclusive_date" readonly>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">Inclusive Hours</label>
                                        <input type="text" class="form-control" id="inclusive_hours" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="oc-card">
                            <div class="oc-card-head">
                                <div class="oc-card-head-icon">
                                    <i class="bi bi-diagram-3"></i>
                                </div>
                                <div>
                                    <h6>Approval Routing</h6>
                                    <small>Employees involved in this overtime claim</small>
                                </div>
                            </div>

                            <div class="oc-card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Filed By</label>
                                        <input type="text" class="form-control" id="filed_by" readonly>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">Immediate Superior</label>
                                        <input type="text" class="form-control" id="immediate_superior" readonly>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">HRAD</label>
                                        <input type="text" class="form-control" id="hrad" readonly>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label">Approved By</label>
                                        <input type="text" class="form-control" id="approved_by" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="oc-stack">
                        <div class="oc-card">
                            <div class="oc-card-head">
                                <div class="oc-card-head-icon">
                                    <i class="bi bi-file-earmark-text"></i>
                                </div>
                                <div>
                                    <h6>Claim Details</h6>
                                    <small>Target and submitted accomplishment</small>
                                </div>
                            </div>

                            <div class="oc-card-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label">Accomplishment</label>
                                        <textarea class="form-control" id="accomplishment" name="accomplishment" rows="5" required></textarea>
                                    </div>
                                </div>

                                <div class="alert alert-danger mt-3 d-none" id="ocErrorBox"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="submit" class="btn btn-primary modal-btn" id="btnSubmitClaim">
                    <i class="bi bi-send"></i> Claim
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
let ocTable = null;
let ocModalInstance = null;

$(document).ready(function () {
    const listUrl   = @json(route('employee_page.filling.overtime_claim.list'));
    const modalUrl  = @json(route('employee_page.filling.overtime_claim.modal', ['id' => '__ID__']));
    const claimUrl  = @json(route('employee_page.filling.overtime_claim.claim', ['id' => '__ID__']));
    const deleteUrl = @json(route('employee_page.filling.overtime_claim.destroy', ['id' => '__ID__']));

    const ocModalEl = document.getElementById('ocModal');
    ocModalInstance = new bootstrap.Modal(ocModalEl);

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function showError(message) {
        $('#ocErrorBox').removeClass('d-none').html(escapeHtml(message));
    }

    function clearError() {
        $('#ocErrorBox').addClass('d-none').html('');
    }

    ocTable = $('#ocTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No overtime claim found.'
        },
        columnDefs: [
            { targets: [7], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    $('#ocSearch').on('keyup', function () {
        ocTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo').on('change', function () {
        loadOTClaims();
    });

    $('#ocTable tbody').on('click', '.btn-claim-oc', function () {
        openClaimModal($(this).data('id'));
    });

    $('#ocTable tbody').on('click', '.btn-delete-oc', function () {
        deleteOC($(this).data('id'));
    });

    $('#ocForm').on('submit', function (e) {
        e.preventDefault();

        const id = $('#claim_id').val();

        clearError();

        $.ajax({
            url: claimUrl.replace('__ID__', id),
            type: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                filing_date: $('#filing_date').val(),
                accomplishment: $('#accomplishment').val()
            },
            success: function (res) {
                if (res.status || res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Overtime claim submitted successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    ocModalInstance.hide();
                    loadOTClaims();
                } else {
                    showError(res.message || 'Failed to submit overtime claim.');
                }
            },
            error: function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    showError(errors[firstKey][0]);
                    return;
                }

                showError(xhr.responseJSON?.message || 'Failed to submit overtime claim.');
            }
        });
    });

    loadOTClaims();

    function loadOTClaims() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                ocTable.clear();

                rows.forEach((row, index) => {
                    ocTable.row.add([
                        index + 1,
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(row.inclusive_date ?? ''),
                        escapeHtml(row.inclusive_hours ?? ''),
                        escapeHtml(row.target ?? ''),
                        escapeHtml(row.accomplishment ?? ''),
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                ocTable.draw();
            },
            error: function () {
                ocTable.clear().draw();
                Swal.fire('Error', 'An error occurred while loading overtime claims.', 'error');
            }
        });
    }

    function renderStatus(status) {
        const raw = String(status ?? '').toLowerCase();

        if (raw === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (raw === 'for approval') {
            return '<span class="badge bg-warning text-dark">For Approval</span>';
        }

        if (raw === 'for claim') {
            return '<span class="badge bg-primary">For Claim</span>';
        }

        if (raw === 'deleted') {
            return '<span class="badge bg-danger">Deleted</span>';
        }

        return '<span class="badge bg-secondary">' + escapeHtml(status ?? 'Unknown') + '</span>';
    }

    function renderActions(row) {
        let buttons = '<div class="d-flex justify-content-end gap-1">';

        if (row.is_claim_editable) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-success oc-action-btn btn-claim-oc"
                        data-id="${row.id}"
                        title="Claim">
                    <i class="bi bi-send"></i>
                </button>
            `;
        } else {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-secondary oc-action-btn"
                        disabled
                        title="Not editable">
                    <i class="bi bi-check2-circle"></i>
                </button>
            `;
        }

        if (row.can_delete) {
            buttons += `
                <button type="button"
                        class="btn btn-sm btn-outline-danger oc-action-btn btn-delete-oc"
                        data-id="${row.id}"
                        title="Delete">
                    <i class="fas fa-trash"></i>
                </button>
            `;
        }

        buttons += '</div>';

        return buttons;
    }

    function openClaimModal(id) {
        clearError();

        $.ajax({
            url: modalUrl.replace('__ID__', id),
            type: 'GET',
            success: function (res) {
                const row = res?.data;

                if (!row) {
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                $('#claim_id').val(row.id ?? '');
                $('#filing_date').val(row.filing_date ?? '');
                $('#employee_name').val(row.employee_name ?? '');
                $('#accomplishment').val(row.accomplishment ?? '');
                $('#inclusive_date').val(row.inclusive_date ?? '');
                $('#inclusive_hours').val(row.inclusive_hours ?? '');
                $('#filed_by').val(row.filed_by ?? '');
                $('#immediate_superior').val(row.immediate_superior ?? '');
                $('#hrad').val(row.hrad ?? '');
                $('#approved_by').val(row.approved_by ?? '');

                if (!row.is_claim_editable) {
                    $('#btnSubmitClaim').prop('disabled', true);
                    $('#accomplishment').prop('readonly', true);
                    $('#filing_date').prop('readonly', true);
                    showError('This overtime claim can no longer be edited.');
                } else {
                    $('#btnSubmitClaim').prop('disabled', false);
                    $('#accomplishment').prop('readonly', false);
                    $('#filing_date').prop('readonly', false);
                }

                ocModalInstance.show();
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load record.', 'error');
            }
        });
    }

    function deleteOC(id) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete record?',
            text: 'This action cannot be undone.',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) return;

            $.ajax({
                url: deleteUrl.replace('__ID__', id),
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (res.status || res.success) {
                        Swal.fire({
                            icon: 'success',
                            title: res.message || 'Deleted successfully.',
                            timer: 1200,
                            showConfirmButton: false
                        });

                        loadOTClaims();
                    } else {
                        Swal.fire('Error', res.message || 'Delete failed.', 'error');
                    }
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }
});
</script>
@endpush