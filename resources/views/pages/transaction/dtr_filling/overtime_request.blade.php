@extends('layouts.app')

@section('title', 'Approved Overtime Requested')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    #otrequest .card-header .btn{
        height:38px; padding:0 14px;
        white-space:nowrap;
        display:inline-flex; align-items:center; gap:6px;
    }
    #otReqSearch{ height:38px; }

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

    .otreq-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:12px;
        margin:12px 0 14px;
    }
    .otreq-filters .form-control{ height:38px; }
    .otreq-filters .form-label{
        margin:0;
        font-size:.85rem;
        font-weight:600;
        color:#475569;
    }
    .otreq-row{
        display:flex; align-items:flex-end; gap:12px;
        flex-wrap:nowrap; overflow-x:auto; padding-bottom:2px;
    }
    .otreq-row::-webkit-scrollbar{ height:6px; }
    .otreq-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }
    .otreq-row .filter-item{ flex:0 0 auto; min-width:240px; }
    .otreq-row .filter-item.w-220{ min-width:220px; }

    #otrequest .table-scroll{
        height:55vh;
        overflow-y:auto;
        overflow-x:auto;
        width:100%;
        border-radius:12px;
    }
    .otReqTable{ width:100% !important; margin:0 !important; }
    .otReqTable th, .otReqTable td{ white-space:nowrap; vertical-align:middle; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="otrequest" role="tabpanel">

    <div class="card border-0 shadow-sm">

        <!-- HEADER -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Approved Overtime Requested</h5>
                <small class="text-muted">Auto-loads when you change the date range.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <input type="text" id="otReqSearch" class="form-control form-control-sm"
                       placeholder="Search name..." style="width:260px;">
            </div>
        </div>

        <div class="card-body p-3">

            <!-- TABS -->
            <ul class="nav nav-tabs" id="otReqTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tab-otr-req"
                            data-bs-toggle="tab" data-bs-target="#pane-otr-req"
                            type="button" role="tab">
                        Approved Overtime Requested
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-otr-approved"
                            data-bs-toggle="tab" data-bs-target="#pane-otr-approved"
                            type="button" role="tab">
                        List of Approved
                    </button>
                </li>
            </ul>

            <!-- FILTERS (NO VIEW BUTTON) -->
            @php $today = date('Y-m-d'); @endphp
            <div class="otreq-filters">
                <div class="otreq-row">
                    <div class="filter-item">
                        <label class="form-label mb-1">Filing Date (From)</label>
                        <input type="date" id="otrFrom" class="form-control" value="{{ $today }}">
                    </div>
                    <div class="filter-item">
                        <label class="form-label mb-1">Filing Date (To)</label>
                        <input type="date" id="otrTo" class="form-control" value="{{ $today }}">
                    </div>
                    <div class="filter-item w-220">
                        <label class="form-label mb-1">&nbsp;</label>
                        <div class="small text-muted" style="line-height:1.15;">
                            Auto-loads on date change.
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB CONTENT -->
            <div class="tab-content pt-2">

                <!-- TAB 1 -->
                <div class="tab-pane fade show active" id="pane-otr-req" role="tabpanel">
                    <div class="table-responsive">
                        <div class="table-scroll">
                            <table class="table table-hover align-middle mb-0 otReqTable" id="otrTableReq">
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

                <!-- TAB 2 -->
                <div class="tab-pane fade" id="pane-otr-approved" role="tabpanel">
                    <div class="table-responsive">
                        <div class="table-scroll">
                            <table class="table table-hover align-middle mb-0 otReqTable" id="otrTableApproved">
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

            </div><!-- /tab-content -->

        </div>
    </div>
</div>

<script>
    const dtOtrReq = $('#otrTableReq').DataTable({
        deferRender:true,
        processing:true,
        paging:true,
        searching:true, ordering:false,
        lengthChange:true, autoWidth:false, responsive:false, scrollX:false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10
    });

    const dtOtrApproved = $('#otrTableApproved').DataTable({
        deferRender:true, processing:true, paging:true, searching:true, ordering:false,
        lengthChange:true, autoWidth:false, responsive:false, scrollX:false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10
    });

    $(document).ready(function(){

        // header search applies to active tab table
        $('#otReqSearch').on('keyup', function(){
            getActiveOtrDT().search(this.value).draw();
        });

        // ✅ auto-load on date change
        $('#otrFrom, #otrTo').on('change', loadActiveOtrTab);

        // load when tab changes
        document.getElementById('otReqTabs').addEventListener('shown.bs.tab', function(){
            const v = $('#otReqSearch').val();
            getActiveOtrDT().search(v).draw();
            loadActiveOtrTab();
        });

        // first load
        loadActiveOtrTab();
    });

    function otrFilters(){
        return { from: $('#otrFrom').val(), to: $('#otrTo').val() };
    }

    function activeOtrKey(){
        const active = document.querySelector('#otReqTabs .nav-link.active');
        return (active && active.id === 'tab-otr-approved') ? 'approved' : 'req';
    }

    function getActiveOtrDT(){
        return activeOtrKey() === 'approved' ? dtOtrApproved : dtOtrReq;
    }

    function loadActiveOtrTab(){
        if(activeOtrKey() === 'approved') return loadOtrApproved();
        return loadOtrReq();
    }

    function loadOtrReq(){
        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.dtr_filling.overtime_request.load') }}",
            data: otrFilters(),
            successCallback:function(res){
                const list = res.data?.list || [];
                const rows = list.map((r,i) => ([
                    (i+1),
                    escapeHtml(r.name ?? r.emp_name ?? ''),
                    escapeHtml(r.filing_date ?? ''),
                    escapeHtml(r.inclusive_date ?? ''),
                    escapeHtml(r.purpose ?? ''),
                    escapeHtml(r.target ?? '')
                ]));
                dtOtrReq.clear().rows.add(rows).draw(false);
            },
            errorCallback:function(){ Swal.fire('Error','Unable to load overtime requests.','error'); }
        });
    }

    function loadOtrApproved(){
        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.dtr_filling.overtime_request.approved') }}",
            data: otrFilters(),
            successCallback:function(res){
                const list = res.data?.list || [];
                const rows = list.map((r,i) => ([
                    (i+1),
                    escapeHtml(r.name ?? r.emp_name ?? ''),
                    escapeHtml(r.filing_date ?? ''),
                    escapeHtml(r.inclusive_date ?? ''),
                    escapeHtml(r.purpose ?? ''),
                    escapeHtml(r.target ?? '')
                ]));
                dtOtrApproved.clear().rows.add(rows).draw(false);
            },
            errorCallback:function(){ Swal.fire('Error','Unable to load approved overtime requests.','error'); }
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