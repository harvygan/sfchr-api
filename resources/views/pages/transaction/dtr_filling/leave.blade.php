@extends('layouts.app')

@section('title', 'Leave Filling')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    #leavepage .card-header .btn{
        height:38px;
        padding:0 14px;
        white-space:nowrap;
        display:inline-flex;
        align-items:center;
        gap:6px;
    }

    #leaveSearch{
        height:38px;
        width:260px;
    }

    #leavepage .dataTables_wrapper,
    #leavepage .dataTables_scroll,
    #leavepage .dataTables_scrollBody{
        width:100% !important;
    }

    #leavepage .dataTables_scrollBody{
        overflow:visible !important;
    }

    .leave-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:12px;
        margin:12px 0 14px;
    }

    .leave-filters .form-control{
        height:38px;
    }

    .leave-filters .form-label{
        margin:0;
        font-size:.85rem;
        font-weight:600;
        color:#475569;
    }

    .leave-filters-row{
        display:flex;
        align-items:flex-end;
        gap:12px;
        flex-wrap:nowrap;
        overflow-x:auto;
        padding-bottom:2px;
    }

    .leave-filters-row::-webkit-scrollbar{
        height:6px;
    }

    .leave-filters-row::-webkit-scrollbar-thumb{
        background:rgba(15,23,42,.18);
        border-radius:999px;
    }

    .leave-filters-row .filter-item{
        flex:0 0 auto;
        min-width:220px;
    }

    .leave-filters-row .filter-item.w-180{
        min-width:180px;
    }

    .leave-filters-row .filter-item.w-260{
        min-width:260px;
    }

    .leaveTable{
        width:100% !important;
        margin:0 !important;
    }

    .leaveTable th,
    .leaveTable td{
        vertical-align:middle;
    }

    .leaveTable thead th{
        white-space:nowrap;
    }

    .leaveTable tbody td{
        white-space:nowrap;
    }

    .nav-tabs .nav-link{
        border:0;
        border-bottom:2px solid transparent;
        color:#64748b;
        font-weight:600;
        padding:.8rem 1rem;
    }

    .nav-tabs .nav-link.active{
        color:#0f172a;
        border-bottom-color:#0d6efd;
        background:transparent;
    }

    .leave-view-box{
        border:1px solid #e5e7eb;
        border-radius:10px;
        background:#f8fafc;
        padding:10px 12px;
        min-height:44px;
        white-space:pre-wrap;
    }

    .leave-section-title{
        font-size:.92rem;
        font-weight:700;
        color:#334155;
        margin-bottom:.75rem;
    }
</style>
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

            <ul class="nav nav-tabs" id="leaveTabs" role="tablist">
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

            @php $today = date('Y-m-d'); @endphp
            <div class="leave-filters">
                <div class="leave-filters-row">

                    <div class="filter-item">
                        <label class="form-label mb-1">Filling Date From</label>
                        <input type="date" id="leaveFrom" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1">Filling Date To</label>
                        <input type="date" id="leaveTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item w-260">
                        <label class="form-label mb-1">&nbsp;</label>
                        <div class="text-muted small">
                            Tip: Changing the date range automatically reloads the active tab.
                        </div>
                    </div>

                </div>
            </div>

            <div class="tab-content pt-2">

                <div class="tab-pane fade show active" id="pane-pending" role="tabpanel">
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

                <div class="tab-pane fade" id="pane-approved" role="tabpanel">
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

                <div class="tab-pane fade" id="pane-disapproved" role="tabpanel">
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

<div class="modal fade" id="leaveActionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="leaveActionForm" class="modal-content">
            @csrf
            <input type="hidden" id="leave_action_id">

            <div class="modal-header">
                <h5 class="modal-title fw-bold">Leave Approval Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 mb-4">
                    <div class="col-md-6"><strong>Employee:</strong> <span id="view_employee_name"></span></div>
                    <div class="col-md-3"><strong>Code:</strong> <span id="view_employee_code"></span></div>
                    <div class="col-md-3"><strong>Status:</strong> <span id="view_status"></span></div>

                    <div class="col-md-4"><strong>Designation:</strong> <span id="view_designation"></span></div>
                    <div class="col-md-4"><strong>Department:</strong> <span id="view_department"></span></div>
                    <div class="col-md-4"><strong>Branch:</strong> <span id="view_branch"></span></div>

                    <div class="col-md-3"><strong>Filing Date:</strong> <span id="view_filing_date"></span></div>
                    <div class="col-md-3"><strong>Inclusive From:</strong> <span id="view_inclusive_from"></span></div>
                    <div class="col-md-3"><strong>Inclusive To:</strong> <span id="view_inclusive_to"></span></div>
                    <div class="col-md-3"><strong>Leave Type:</strong> <span id="view_leave_type"></span></div>

                    <div class="col-md-3"><strong>NWD:</strong> <span id="view_nwd"></span></div>
                    <div class="col-md-3"><strong>SL:</strong> <span id="view_apply_sl"></span></div>
                    <div class="col-md-3"><strong>VL:</strong> <span id="view_apply_vl"></span></div>
                    <div class="col-md-3"><strong>Total:</strong> <span id="view_apply_total"></span></div>

                    <div class="col-md-3"><strong>Commutation:</strong> <span id="view_commutation"></span></div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Spent Leave / Note</label>
                        <div id="view_spentname" class="leave-view-box"></div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Purpose</label>
                        <div id="view_purpose" class="leave-view-box"></div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Recommended By</label>
                        <div id="view_recommended_by" class="leave-view-box"></div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Immediate Superior Remark</label>
                        <div id="view_superior_remark" class="leave-view-box"></div>
                    </div>
                </div>

                <hr>

                <div class="leave-section-title">Final HR / Admin Action</div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Approved With Pay</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="approved_with_pay" name="approved_with_pay">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Approved Without Pay</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="approved_without_pay" name="approved_without_pay">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Approved Others</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="approved_others" name="approved_others">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Others Text</label>
                        <input type="text" class="form-control" id="approved_others_text" name="approved_others_text">
                    </div>

                    <div class="col-12">
                        <label class="form-label">HR Remark</label>
                        <textarea class="form-control" rows="4" id="hr_remark" name="hr_remark"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger" id="btnDisapproveLeave">
                    <i class="bi bi-x-circle"></i> Disapprove
                </button>

                <button type="button" class="btn btn-success" id="btnApproveLeave">
                    <i class="bi bi-check-circle"></i> Approve
                </button>

                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Close
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
const dtDom =
  "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

const dtPending = $('#leavePendingTable').DataTable({
    deferRender:true,
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom: dtDom,
    pageLength:10,
    language:{
        emptyTable:'No leave filing records found.'
    },
    columnDefs:[
        { targets:[7], orderable:false, searchable:false, className:'text-end' }
    ]
});

const dtApproved = $('#leaveApprovedTable').DataTable({
    deferRender:true,
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom: dtDom,
    pageLength:10,
    language:{
        emptyTable:'No approved leave records found.'
    },
    columnDefs:[
        { targets:[7], orderable:false, searchable:false, className:'text-end' }
    ]
});

const dtDisapproved = $('#leaveDisapprovedTable').DataTable({
    deferRender:true,
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom: dtDom,
    pageLength:10,
    language:{
        emptyTable:'No dis-approved leave records found.'
    },
    columnDefs:[
        { targets:[7], orderable:false, searchable:false, className:'text-end' }
    ]
});

let leaveActionModalInstance = null;

$(document).ready(function(){
    leaveActionModalInstance = new bootstrap.Modal(document.getElementById('leaveActionModal'));

    $('#leaveSearch').on('keyup', function(){
        const value = this.value;
        getActiveDT().search(value).draw();
    });

    $('#leaveFrom, #leaveTo').on('change', function(){
        loadActiveLeaveTab();
    });

    document.getElementById('leaveTabs').addEventListener('shown.bs.tab', function(){
        getActiveDT().search($('#leaveSearch').val()).draw();
        loadActiveLeaveTab();
    });

    $('#btnApproveLeave').on('click', function () {
        approveLeave();
    });

    $('#btnDisapproveLeave').on('click', function () {
        disapproveLeave();
    });

    loadActiveLeaveTab();
});

function getLeaveFilters(){
    return {
        from: $('#leaveFrom').val(),
        to: $('#leaveTo').val()
    };
}

function getActiveKey(){
    const active = document.querySelector('#leaveTabs .nav-link.active');

    if(!active){
        return 'pending';
    }

    if(active.id === 'tab-approved'){
        return 'approved';
    }

    if(active.id === 'tab-disapproved'){
        return 'disapproved';
    }

    return 'pending';
}

function getActiveDT(){
    const key = getActiveKey();

    if(key === 'approved'){
        return dtApproved;
    }

    if(key === 'disapproved'){
        return dtDisapproved;
    }

    return dtPending;
}

function loadActiveLeaveTab(){
    const key = getActiveKey();

    if(key === 'approved'){
        loadLeaveApproved();
        return;
    }

    if(key === 'disapproved'){
        loadLeaveDisapproved();
        return;
    }

    loadLeavePending();
}

function loadLeavePending(){
    ajaxRequest({
        method:'GET',
        url:"{{ route('transaction.dtr_filling.leave.load') }}",
        data:getLeaveFilters(),
        successCallback:function(res){
            const list = res.data?.list || [];
            const rows = list.map((r, i) => [
                i + 1,
                escapeHtml(r.filing_date ?? ''),
                escapeHtml(r.inclusive_date ?? ''),
                escapeHtml(r.name ?? ''),
                escapeHtml(r.nwd ?? ''),
                escapeHtml(r.leave_day ?? ''),
                renderStatusBadge(r.status ?? 'PENDING'),
                `<div class="d-flex justify-content-end gap-1">
                    <button class="btn btn-sm btn-primary" onclick="viewLeave('${escapeHtml(r.id ?? '')}')">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>`
            ]);

            dtPending.clear().rows.add(rows).draw(false);
        },
        errorCallback:function(){
            dtPending.clear().draw(false);
            Swal.fire('Error','Unable to load pending leave list.','error');
        }
    });
}

function loadLeaveApproved(){
    ajaxRequest({
        method:'GET',
        url:"{{ route('transaction.dtr_filling.leave.approved') }}",
        data:getLeaveFilters(),
        successCallback:function(res){
            const list = res.data?.list || [];
            const rows = list.map((r, i) => [
                i + 1,
                escapeHtml(r.filing_date ?? ''),
                escapeHtml(r.inclusive_date ?? ''),
                escapeHtml(r.name ?? ''),
                escapeHtml(r.nwd ?? ''),
                escapeHtml(r.leave_day ?? ''),
                renderStatusBadge(r.status ?? 'APPROVED'),
                `<div class="d-flex justify-content-end gap-1">
                    <button class="btn btn-sm btn-outline-primary" onclick="viewLeave('${escapeHtml(r.id ?? '')}')">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>`
            ]);

            dtApproved.clear().rows.add(rows).draw(false);
        },
        errorCallback:function(){
            dtApproved.clear().draw(false);
            Swal.fire('Error','Unable to load approved leave list.','error');
        }
    });
}

function loadLeaveDisapproved(){
    ajaxRequest({
        method:'GET',
        url:"{{ route('transaction.dtr_filling.leave.disapproved') }}",
        data:getLeaveFilters(),
        successCallback:function(res){
            const list = res.data?.list || [];
            const rows = list.map((r, i) => [
                i + 1,
                escapeHtml(r.filing_date ?? ''),
                escapeHtml(r.inclusive_date ?? ''),
                escapeHtml(r.name ?? ''),
                escapeHtml(r.nwd ?? ''),
                escapeHtml(r.leave_day ?? ''),
                renderStatusBadge(r.status ?? 'DISAPPROVED'),
                `<div class="d-flex justify-content-end gap-1">
                    <button class="btn btn-sm btn-outline-primary" onclick="viewLeave('${escapeHtml(r.id ?? '')}')">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>`
            ]);

            dtDisapproved.clear().rows.add(rows).draw(false);
        },
        errorCallback:function(){
            dtDisapproved.clear().draw(false);
            Swal.fire('Error','Unable to load dis-approved leave list.','error');
        }
    });
}

function viewLeave(id){
    if(!id){
        return;
    }

    ajaxRequest({
        method:'GET',
        url:"{{ route('transaction.dtr_filling.leave.show', ['leave' => '__ID__']) }}".replace('__ID__', id),
        successCallback:function(res){
            const row = res.data || {};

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

            const pending = String(row.status || '').toUpperCase() === 'PENDING';

            $('#approved_with_pay').prop('readonly', !pending);
            $('#approved_without_pay').prop('readonly', !pending);
            $('#approved_others').prop('readonly', !pending);
            $('#approved_others_text').prop('readonly', !pending);
            $('#hr_remark').prop('readonly', !pending);

            $('#btnApproveLeave').toggle(pending);
            $('#btnDisapproveLeave').toggle(pending);

            leaveActionModalInstance.show();
        },
        errorCallback:function(xhr){
            Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load leave details.', 'error');
        }
    });
}

function approveLeave(){
    const id = $('#leave_action_id').val();

    if(!id){
        return;
    }

    ajaxRequest({
        method:'POST',
        url:"{{ route('transaction.dtr_filling.leave.approve') }}",
        data:{
            _token:"{{ csrf_token() }}",
            id:id,
            approved_with_pay: $('#approved_with_pay').val(),
            approved_without_pay: $('#approved_without_pay').val(),
            approved_others: $('#approved_others').val(),
            approved_others_text: $('#approved_others_text').val(),
            hr_remark: $('#hr_remark').val()
        },
        successCallback:function(res){
            leaveActionModalInstance.hide();
            Swal.fire('Approved', res.message || 'Leave has been approved.', 'success');
            loadActiveLeaveTab();
        },
        errorCallback:function(xhr){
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

function disapproveLeave(){
    const id = $('#leave_action_id').val();

    if(!id){
        return;
    }

    ajaxRequest({
        method:'POST',
        url:"{{ route('transaction.dtr_filling.leave.disapprove') }}",
        data:{
            _token:"{{ csrf_token() }}",
            id:id,
            hr_remark: $('#hr_remark').val()
        },
        successCallback:function(res){
            leaveActionModalInstance.hide();
            Swal.fire('Done', res.message || 'Leave has been dis-approved.', 'success');
            loadActiveLeaveTab();
        },
        errorCallback:function(xhr){
            const message = xhr?.responseJSON?.message
                || xhr?.responseJSON?.errors?.hr_remark?.[0]
                || 'Disapprove failed.';
            Swal.fire('Error', message, 'error');
        }
    });
}

function renderStatusBadge(status){
    const value = String(status ?? '').toUpperCase();

    if(value === 'APPROVED'){
        return '<span class="badge bg-success">Approved</span>';
    }

    if(value === 'DISAPPROVED'){
        return '<span class="badge bg-danger">Disapproved</span>';
    }

    return '<span class="badge bg-warning text-dark">Pending</span>';
}

function escapeHtml(str){
    return String(str ?? '')
        .replaceAll('&','&amp;')
        .replaceAll('<','&lt;')
        .replaceAll('>','&gt;')
        .replaceAll('"','&quot;')
        .replaceAll("'","&#039;");
}
</script>
@endpush