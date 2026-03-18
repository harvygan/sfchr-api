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

$(document).ready(function(){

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
                escapeHtml(r.status ?? 'PENDING'),
                `<div class="d-flex justify-content-end gap-1">
                    <button class="btn btn-sm btn-success" onclick="approveLeave('${escapeHtml(r.id ?? '')}')">Approve</button>
                    <button class="btn btn-sm btn-danger" onclick="disapproveLeave('${escapeHtml(r.id ?? '')}')">Disapprove</button>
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
                escapeHtml(r.status ?? 'APPROVED'),
                `<div class="d-flex justify-content-end">
                    <span class="badge bg-success">Approved</span>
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
                escapeHtml(r.status ?? 'DISAPPROVED'),
                `<div class="d-flex justify-content-end">
                    <span class="badge bg-danger">Dis-Approved</span>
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

function approveLeave(id){
    if(!id){
        return;
    }

    ajaxRequest({
        method:'POST',
        url:"{{ route('transaction.dtr_filling.leave.approve') }}",
        data:{
            _token:"{{ csrf_token() }}",
            id:id
        },
        successCallback:function(){
            Swal.fire('Approved','Leave has been approved.','success');
            loadActiveLeaveTab();
        },
        errorCallback:function(){
            Swal.fire('Error','Approve failed.','error');
        }
    });
}

function disapproveLeave(id){
    if(!id){
        return;
    }

    ajaxRequest({
        method:'POST',
        url:"{{ route('transaction.dtr_filling.leave.disapprove') }}",
        data:{
            _token:"{{ csrf_token() }}",
            id:id
        },
        successCallback:function(){
            Swal.fire('Done','Leave has been dis-approved.','success');
            loadActiveLeaveTab();
        },
        errorCallback:function(){
            Swal.fire('Error','Disapprove failed.','error');
        }
    });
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
@endsection