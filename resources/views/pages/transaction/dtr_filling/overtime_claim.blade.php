@extends('layouts.app')

@section('title', 'Overtime Claim Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    /* ===== Header sizing ===== */
    #otclaim .card-header .btn{
        height:38px;
        padding:0 14px;
        white-space:nowrap;
        display:inline-flex;
        align-items:center;
        gap:6px;
    }
    #otClaimSearch{ height:38px; }

    /* ===== Tabs ===== */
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

    /* ===== Filters one-line ===== */
    .otclaim-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:12px;
        margin:12px 0 14px;
    }
    .otclaim-filters .form-control{ height:38px; }
    .otclaim-filters .form-label{
        margin:0;
        font-size:.85rem;
        font-weight:600;
        color:#475569;
    }
    .otclaim-filters-row{
        display:flex;
        align-items:flex-end;
        gap:12px;
        flex-wrap:nowrap;
        overflow-x:auto;
        padding-bottom:2px;
    }
    .otclaim-filters-row::-webkit-scrollbar{ height:6px; }
    .otclaim-filters-row::-webkit-scrollbar-thumb{ background:rgba(15,23,42,.18); border-radius:999px; }
    .otclaim-filters-row .filter-item{
        flex:0 0 auto;
        min-width:240px;
    }
    .otclaim-filters-row .filter-item.w-220{ min-width:220px; }

    /* ===== Table scroll ===== */
    #otclaim .table-scroll{
        height:55vh;
        overflow-y:auto;
        overflow-x:auto;
        width:100%;
        border-radius:12px;
    }
    .otTable{
        width:100% !important;
        margin:0 !important;
    }
    .otTable th, .otTable td{
        white-space:nowrap;
        vertical-align:middle;
    }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="otclaim" role="tabpanel">

    <div class="card border-0 shadow-sm">

        <!-- HEADER -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Claim Request</h5>
                <small class="text-muted">Track overtime claims by filing date range.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <input type="text" id="otClaimSearch" class="form-control form-control-sm"
                       placeholder="Search name..." style="width:260px;">
            </div>
        </div>

        <div class="card-body p-3">

            <!-- TABS -->
            <ul class="nav nav-tabs" id="otClaimTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="tab-ot-pending"
                            data-bs-toggle="tab" data-bs-target="#pane-ot-pending"
                            type="button" role="tab">
                        Overtime Claim Request
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-ot-approved"
                            data-bs-toggle="tab" data-bs-target="#pane-ot-approved"
                            type="button" role="tab">
                        List of Approved
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-ot-disapproved"
                            data-bs-toggle="tab" data-bs-target="#pane-ot-disapproved"
                            type="button" role="tab">
                        List of Dis-Approved
                    </button>
                </li>
            </ul>

            <!-- FILTERS (NO VIEW BUTTON; AUTO LOAD ON CHANGE) -->
            @php $today = date('Y-m-d'); @endphp
            <div class="otclaim-filters">
                <div class="otclaim-filters-row">
                    <div class="filter-item">
                        <label class="form-label mb-1">Filing Date (From)</label>
                        <input type="date" id="otFrom" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1">Filing Date (To)</label>
                        <input type="date" id="otTo" class="form-control" value="{{ $today }}">
                    </div>

                    <div class="filter-item w-220">
                        <label class="form-label mb-1">&nbsp;</label>
                        <div class="small text-muted" style="line-height:1.15;">
                            Auto-loads when you change dates.
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB CONTENT -->
            <div class="tab-content pt-2">

                <!-- PENDING TAB -->
                <div class="tab-pane fade show active" id="pane-ot-pending" role="tabpanel">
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

                <!-- APPROVED TAB -->
                <div class="tab-pane fade" id="pane-ot-approved" role="tabpanel">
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

                <!-- DISAPPROVED TAB -->
                <div class="tab-pane fade" id="pane-ot-disapproved" role="tabpanel">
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

            </div><!-- /tab-content -->

        </div>
    </div>
</div>

<script>
    // DataTables (no default search bar; we use #otClaimSearch)
    const dtOtPending = $('#otPendingTable').DataTable({
        deferRender:true, processing:true, paging:true, searching:true, ordering:false,
        lengthChange:true, autoWidth:false, responsive:false, scrollX:false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10
    });

    const dtOtApproved = $('#otApprovedTable').DataTable({
        deferRender:true, processing:true, paging:true, searching:true, ordering:false,
        lengthChange:true, autoWidth:false, responsive:false, scrollX:false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10
    });

    const dtOtDisapproved = $('#otDisapprovedTable').DataTable({
        deferRender:true, processing:true, paging:true, searching:true, ordering:false,
        lengthChange:true, autoWidth:false, responsive:false, scrollX:false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10
    });

    $(document).ready(function(){

        // header search applies to active tab only
        $('#otClaimSearch').on('keyup', function(){
            getActiveOtDT().search(this.value).draw();
        });

        // ✅ AUTO LOAD when date changes (NO VIEW BUTTON)
        $('#otFrom, #otTo').on('change', function(){
            loadActiveOtTab();
        });

        // load when switching tabs
        document.getElementById('otClaimTabs').addEventListener('shown.bs.tab', function(){
            // keep search term for new tab
            const v = $('#otClaimSearch').val();
            getActiveOtDT().search(v).draw();
            loadActiveOtTab();
        });

        // initial load
        loadActiveOtTab();
    });

    function getOtFilters(){
        return {
            from: $('#otFrom').val(),
            to: $('#otTo').val(),
        };
    }

    function getActiveOtKey(){
        const active = document.querySelector('#otClaimTabs .nav-link.active');
        if(!active) return 'pending';
        if(active.id === 'tab-ot-approved') return 'approved';
        if(active.id === 'tab-ot-disapproved') return 'disapproved';
        return 'pending';
    }

    function getActiveOtDT(){
        const key = getActiveOtKey();
        if(key === 'approved') return dtOtApproved;
        if(key === 'disapproved') return dtOtDisapproved;
        return dtOtPending;
    }

    function loadActiveOtTab(){
        const key = getActiveOtKey();
        if(key === 'approved') return loadOtApproved();
        if(key === 'disapproved') return loadOtDisapproved();
        return loadOtPending();
    }

    function loadOtPending(){
        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.dtr_filling.overtime_claim.load') }}",
            data: getOtFilters(),
            successCallback:function(res){
                const list = res.data?.list || [];
                const rows = list.map((r, i) => ([
                    (i+1),
                    escapeHtml(r.name ?? r.emp_name ?? ''),
                    escapeHtml(r.filing_date ?? ''),
                    escapeHtml(r.inclusive_date ?? ''),
                    escapeHtml(r.inclusive_hrs ?? ''),
                    escapeHtml(r.accomplishment ?? '')
                ]));
                dtOtPending.clear().rows.add(rows).draw(false);
            },
            errorCallback:function(){ Swal.fire('Error','Unable to load overtime claim list.','error'); }
        });
    }

    function loadOtApproved(){
        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.dtr_filling.overtime_claim.approved') }}",
            data: getOtFilters(),
            successCallback:function(res){
                const list = res.data?.list || [];
                const rows = list.map((r, i) => ([
                    (i+1),
                    escapeHtml(r.name ?? r.emp_name ?? ''),
                    escapeHtml(r.filing_date ?? ''),
                    escapeHtml(r.inclusive_date ?? ''),
                    escapeHtml(r.accomplishment ?? '')
                ]));
                dtOtApproved.clear().rows.add(rows).draw(false);
            },
            errorCallback:function(){ Swal.fire('Error','Unable to load approved overtime claims.','error'); }
        });
    }

    function loadOtDisapproved(){
        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.dtr_filling.overtime_claim.disapproved') }}",
            data: getOtFilters(),
            successCallback:function(res){
                const list = res.data?.list || [];
                const rows = list.map((r, i) => ([
                    (i+1),
                    escapeHtml(r.name ?? r.emp_name ?? ''),
                    escapeHtml(r.filing_date ?? ''),
                    escapeHtml(r.inclusive_date ?? ''),
                    escapeHtml(r.purpose ?? ''),
                    escapeHtml(r.target ?? '')
                ]));
                dtOtDisapproved.clear().rows.add(rows).draw(false);
            },
            errorCallback:function(){ Swal.fire('Error','Unable to load dis-approved overtime claims.','error'); }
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