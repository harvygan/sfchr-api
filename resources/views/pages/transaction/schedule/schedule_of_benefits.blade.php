@extends('layouts.app')

@section('title', 'Schedule of Benefits')

@push('styles')
<style>
    #schedbenefits .card-header .btn{
        height:38px; padding:0 14px; white-space:nowrap;
        display:inline-flex; align-items:center; gap:6px;
    }
    #sobSearch{ height:38px; }
    .action-btn{ height:34px; padding:0 12px; display:inline-flex; align-items:center; gap:6px; }
    .sob-filters{
        background:#f8fafc; border:1px solid rgba(15,23,42,.08);
        border-radius:12px; padding:14px; margin-bottom:14px;
    }
    #schedbenefits .table-scroll{
        height:55vh; overflow-y:auto; overflow-x:auto; width:100%; border-radius:12px;
    }
    #sobTable{ width:100% !important; margin:0 !important; }
    #sobTable th, #sobTable td{ white-space:nowrap; vertical-align:middle; }
    .rate-select{ height:34px; border-radius:8px; padding:0 10px; min-width:140px; }
    #sobModal .modal-content{ border-radius:16px; }
    #sobModal .table-responsive{ max-height:65vh; overflow:auto; }
    .pick-btn{ height:30px; padding:0 12px; display:inline-flex; align-items:center; gap:6px; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="schedbenefits" role="tabpanel">

    <div class="card border-0 shadow-sm">

        <!-- Header -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Schedule of Benefits</h5>
                <small class="text-muted">Manage monthly scheduled benefits and contribution rate.</small>
            </div>

            <div class="d-flex align-items-center gap-2">
                <input type="text" id="sobSearch" class="form-control form-control-sm"
                       placeholder="Search..." style="width:260px;">

                @can('Benefit Schedule Create')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openSobModal()">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
                @endCan
            </div>
        </div>

        <div class="card-body p-3">

            <!-- Filters -->
            <div class="sob-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Monthly Period</label>
                        <select class="form-select" id="monthlyPeriod">
                            <option value="1" selected>15th of the Month</option>
                            <option value="2">30th of the Month</option>
                            <option value="3">1st of the Month</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="table-responsive">
                <div class="table-scroll">
                    <table class="table table-hover align-middle mb-0 w-100" id="sobTable">
                        <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="80">No.</th>
                            <th>Benefits</th>
                            <th width="220">Rate</th>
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

<!-- Add New Modal -->
<div class="modal fade" id="sobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="sobAddForm" class="modal-content border-0 shadow-lg">
            @csrf
            <input type="hidden" name="period" id="sob_period_hidden">

            <div class="modal-header px-4 py-3">
                <div>
                    <h5 class="modal-title fw-semibold mb-0">Add New</h5>
                    <small class="text-muted">Select benefit to add into schedule</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body px-4 py-3 bg-light">
                <div class="table-responsive bg-white rounded-3 shadow-sm p-2">
                    <table class="table table-hover align-middle mb-0 w-100" id="sobPickTable">
                        <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">No.</th>
                            <th width="160">Code</th>
                            <th>Benefits</th>
                            <th width="140" class="text-end">Action</th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer px-4 py-3 border-top">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>

        </form>
    </div>
</div>

<script>
    const sobTable = $('#sobTable').DataTable({
        deferRender:true,
        processing:true,
        paging:true,
        searching:true,
        ordering:false,
        lengthChange:true,
        autoWidth:false,
        responsive:false,
        scrollX:false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10,
        columnDefs: [{ targets:[2,3], orderable:false }]
    });

    const sobPickTable = $('#sobPickTable').DataTable({
        deferRender:true,
        processing:true,
        paging:true,
        searching:true,
        ordering:false,
        lengthChange:true,
        autoWidth:false,
        responsive:false,
        scrollX:false,
        pageLength: 10,
        columnDefs: [{ targets:[3], orderable:false }]
    });

    $(document).ready(function(){
        $('#sobSearch').on('keyup', function(){ sobTable.search(this.value).draw(); });
        $('#monthlyPeriod').on('change', function(){ loadScheduleBenefits(); });

        loadScheduleBenefits();

        $('#sobTable tbody').on('change', '.rate-select', function(){
            const schedId = $(this).data('id');
            const rate = $(this).val();
            saveBenefitRate(schedId, rate);
        });
    });

    function getPeriod(){ return $('#monthlyPeriod').val(); }

    function loadScheduleBenefits(){
        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.schedule.schedule_of_benefits.load') }}",
            data:{ period: getPeriod() },
            successCallback:function(res){
                const list = Array.isArray(res.data) ? res.data : (res.data?.list || []);

                const rows = list.map((r, idx) => {
                    const rateVal = (r.rate ?? '100');
                    const schedId = (r.id ?? '');

                    const rateSelect = `
                        <select class="form-select form-select-sm rate-select" data-id="${schedId}"
                        @cannot('Benefit Schedule Update') disabled @endCan>
                            <option value="50"  ${String(rateVal)===''?'selected':''}></option>
                            <option value="75"  ${String(rateVal)==='50'?'selected':''}>50%</option>
                            <option value="100" ${String(rateVal)==='100'?'selected':''}>100%</option>
                        </select>
                    `;

                    const actions = `
                        @can('Benefit Schedule Delete')
                        <div class="d-flex justify-content-end">
                            <button type="button" class="btn btn-danger btn-sm action-btn"
                                    onclick="deleteScheduleBenefit('${schedId}')">
                                <i class="bi bi-trash"></i> 
                            </button>
                        </div>
                        @else
                            No Access
                        @endCan
                    `;

                    return [(idx+1), escapeHtml(r.name ?? ''), rateSelect, actions];
                });

                sobTable.clear().rows.add(rows).draw();
            },
            errorCallback:function(){
                Swal.fire('Error','Unable to load schedule of benefits.','error');
            }
        });
    }

    function openSobModal(){
        const period = getPeriod();
        $('#sob_period_hidden').val(period);
        $('#sobModal').modal('show');

        ajaxRequest({
            method:'GET',
            url: "{{ route('transaction.schedule.schedule_of_benefits.options') }}",
            data:{ period: period },
            successCallback:function(res){
                const opts = res.data?.benefits || [];

                const rows = opts.map((b, idx) => {
                    const id = b.id ?? '';
                    const code = b.code ?? '';
                    const name = b.name ?? '';

                    const btn = `
                        <button type="button" class="btn btn-success btn-sm pick-btn"
                                onclick="selectBenefit('${id}')">
                            <i class="bi bi-check2"></i> Select
                        </button>
                    `;

                    return [(idx+1), escapeHtml(code), escapeHtml(name), `<div class="text-end">${btn}</div>`];
                });

                sobPickTable.clear().rows.add(rows).draw();
            },
            errorCallback:function(){
                sobPickTable.clear().rows.add([['-','-','Unable to load benefits list.','']]).draw();
            }
        });
    }

    function selectBenefit(benefitId){
        ajaxRequest({
            method:'POST',
            url: "{{ route('transaction.schedule.schedule_of_benefits.add') }}",
            data:{
                _token: "{{ csrf_token() }}",
                period: getPeriod(),
                benefit_id: benefitId
            },
            successCallback:function(res){
                if(res.status){
                    Swal.fire({icon:'success', title:'Added!', timer:1000, showConfirmButton:false});
                    $('#sobModal').modal('hide');
                    loadScheduleBenefits();
                }else{
                    Swal.fire('Error', res.message || 'Failed to add benefit.', 'error');
                }
            },
            errorCallback:function(xhr){
                Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to add benefit.', 'error');
            }
        });
    }

    function saveBenefitRate(schedId, rate){
        ajaxRequest({
            method:'POST',
            url: "{{ route('transaction.schedule.schedule_of_benefits.save-rate') }}",
            data:{
                _token: "{{ csrf_token() }}",
                id: schedId,
                rate: rate
            },
            successCallback:function(res){
                if(!res.status){
                    Swal.fire('Error', res.message || 'Failed to save rate.', 'error');
                    loadScheduleBenefits();
                }
            },
            errorCallback:function(){
                Swal.fire('Error','Failed to save rate.','error');
                loadScheduleBenefits();
            }
        });
    }

    function deleteScheduleBenefit(id){
        Swal.fire({
            icon:'warning',
            title:'Delete this benefit?',
            text:'This will remove it from the schedule.',
            showCancelButton:true,
            confirmButtonText:'Yes, delete',
            cancelButtonText:'Cancel'
        }).then((r) => {
            if(!r.isConfirmed) return;

            ajaxRequest({
                method:'DELETE',
                url: `{{ route('transaction.schedule.schedule_of_benefits.delete', ':id') }}`.replace(':id', id),
                data:{ _token: "{{ csrf_token() }}" },
                successCallback:function(res){
                    if(res.status){
                        Swal.fire({icon:'success', title:'Deleted!', timer:900, showConfirmButton:false});
                        loadScheduleBenefits();
                    }else{
                        Swal.fire('Error', res.message || 'Delete failed.', 'error');
                    }
                },
                errorCallback:function(){
                    Swal.fire('Error','Delete failed.','error');
                }
            });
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