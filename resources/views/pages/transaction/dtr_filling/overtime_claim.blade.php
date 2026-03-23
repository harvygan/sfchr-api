@extends('layouts.app')

@section('title', 'Overtime Claim Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/overtimeclaimrequest.css') }}">
@endpush

@section('content')
<div class="page-section" id="otclaim" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Claim Request</h5>
                <small class="text-muted">Track overtime claims by filing date range.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <input
                    type="text"
                    id="otClaimSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search name..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <ul class="nav nav-tabs" id="otClaimTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link active"
                        id="tab-ot-pending"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-ot-pending"
                        type="button"
                        role="tab"
                    >
                        Overtime Claim Request
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-ot-approved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-ot-approved"
                        type="button"
                        role="tab"
                    >
                        List of Approved
                    </button>
                </li>

                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link"
                        id="tab-ot-disapproved"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-ot-disapproved"
                        type="button"
                        role="tab"
                    >
                        List of Dis-Approved
                    </button>
                </li>
            </ul>

            @php $today = date('Y-m-d'); @endphp
            <div class="otclaim-filters">
                <div class="otclaim-filters-row">
                    <div class="filter-item">
                        <label class="form-label mb-1" for="otFrom">Filing Date (From)</label>
                        <input type="date" id="otFrom" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="otTo">Filing Date (To)</label>
                        <input type="date" id="otTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item w-220">
                        <label class="form-label mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="small text-muted otclaim-filter-note">
                            Auto-loads when you change dates.
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-content pt-2">
                <div class="tab-pane fade show active" id="pane-ot-pending" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otTable" id="otPendingTable">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th width="70">No.</th>
                                            <th style="min-width:260px;">Name</th>
                                            <th width="140">Filing Date</th>
                                            <th width="180">Inclusive Date</th>
                                            <th width="140">Inclusive Hrs</th>
                                            <th style="min-width:260px;">Accomplishment</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-ot-approved" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otTable" id="otApprovedTable">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th width="70">No.</th>
                                            <th style="min-width:260px;">Name</th>
                                            <th width="140">Filing Date</th>
                                            <th width="180">Inclusive Date</th>
                                            <th style="min-width:260px;">Accomplishment</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-ot-disapproved" role="tabpanel">
                    <div class="table-wrap">
                        <div class="table-responsive">
                            <div class="table-scroll">
                                <table class="table table-hover align-middle mb-0 otTable" id="otDisapprovedTable">
                                    <thead class="table-light text-uppercase small">
                                        <tr>
                                            <th width="70">No.</th>
                                            <th style="min-width:260px;">Name</th>
                                            <th width="140">Filing Date</th>
                                            <th width="180">Inclusive Date</th>
                                            <th style="min-width:260px;">Purpose</th>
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
@endsection

@push('scripts')
<script>
let dtOtPending = null;
let dtOtApproved = null;
let dtOtDisapproved = null;

$(document).ready(function () {
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    dtOtPending = $('#otPendingTable').DataTable({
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
            emptyTable: 'No overtime claim request found.'
        }
    });

    dtOtApproved = $('#otApprovedTable').DataTable({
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
            emptyTable: 'No approved overtime claims found.'
        }
    });

    dtOtDisapproved = $('#otDisapprovedTable').DataTable({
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
            emptyTable: 'No disapproved overtime claims yet.'
        }
    });

    $('#otClaimSearch').on('keyup', function () {
        getActiveOtDT().search(this.value).draw();
    });

    $('#otFrom, #otTo').on('change', function () {
        loadActiveOtTab();
    });

    document.getElementById('otClaimTabs').addEventListener('shown.bs.tab', function () {
        const value = $('#otClaimSearch').val();
        getActiveOtDT().search(value).draw();
        loadActiveOtTab();
    });

    loadActiveOtTab();
});

function getOtFilters() {
    return {
        from: $('#otFrom').val(),
        to: $('#otTo').val(),
    };
}

function getActiveOtKey() {
    const active = document.querySelector('#otClaimTabs .nav-link.active');

    if (!active) {
        return 'pending';
    }

    if (active.id === 'tab-ot-approved') {
        return 'approved';
    }

    if (active.id === 'tab-ot-disapproved') {
        return 'disapproved';
    }

    return 'pending';
}

function getActiveOtDT() {
    const key = getActiveOtKey();

    if (key === 'approved') {
        return dtOtApproved;
    }

    if (key === 'disapproved') {
        return dtOtDisapproved;
    }

    return dtOtPending;
}

function loadActiveOtTab() {
    const key = getActiveOtKey();

    if (key === 'approved') {
        return loadOtApproved();
    }

    if (key === 'disapproved') {
        return loadOtDisapproved();
    }

    return loadOtPending();
}

function loadOtPending() {
    ajaxRequest({
        method: 'GET',
        url: "{{ route('transaction.dtr_filling.overtime_claim.load') }}",
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map((row, index) => ([
                index + 1,
                escapeHtml(row.name ?? row.emp_name ?? ''),
                escapeHtml(row.filing_date ?? ''),
                escapeHtml(row.inclusive_date ?? ''),
                escapeHtml(row.inclusive_hrs ?? ''),
                escapeHtml(row.accomplishment ?? '')
            ]));

            dtOtPending.clear().rows.add(rows).draw(false);
        },
        errorCallback: function () {
            dtOtPending.clear().draw(false);
            Swal.fire('Error', 'Unable to load overtime claim list.', 'error');
        }
    });
}

function loadOtApproved() {
    ajaxRequest({
        method: 'GET',
        url: "{{ route('transaction.dtr_filling.overtime_claim.approved') }}",
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map((row, index) => ([
                index + 1,
                escapeHtml(row.name ?? row.emp_name ?? ''),
                escapeHtml(row.filing_date ?? ''),
                escapeHtml(row.inclusive_date ?? ''),
                escapeHtml(row.accomplishment ?? '')
            ]));

            dtOtApproved.clear().rows.add(rows).draw(false);
        },
        errorCallback: function () {
            dtOtApproved.clear().draw(false);
            Swal.fire('Error', 'Unable to load approved overtime claims.', 'error');
        }
    });
}

function loadOtDisapproved() {
    ajaxRequest({
        method: 'GET',
        url: "{{ route('transaction.dtr_filling.overtime_claim.disapproved') }}",
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map((row, index) => ([
                index + 1,
                escapeHtml(row.name ?? row.emp_name ?? ''),
                escapeHtml(row.filing_date ?? ''),
                escapeHtml(row.inclusive_date ?? ''),
                escapeHtml(row.purpose ?? ''),
                escapeHtml(row.target ?? '')
            ]));

            dtOtDisapproved.clear().rows.add(rows).draw(false);
        },
        errorCallback: function () {
            dtOtDisapproved.clear().draw(false);
            Swal.fire('Error', 'Unable to load dis-approved overtime claims.', 'error');
        }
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
@endpush