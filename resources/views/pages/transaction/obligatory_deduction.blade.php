@extends('layouts.app')

@section('title', 'Transactions')

@section('content')

<!-- Tailwind CDN -->
<script src="https://cdn.tailwindcss.com"></script>

<!-- Bootstrap -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<div class="w-full h-full p-1 gap-2 flex flex-col items-center">

    <!-- HEADER -->
    <div class="w-full shrink-0">
        <div class="w-full p-3 rounded-md grid grid-cols-2 items-center
            bg-gray-100 border border-gray-400 shadow-md">
            <h3 class="text-xl font-medium">Member Obligatory Deduction</h3>
        </div>
    </div>

    <!-- BODY -->
    <div class="w-full flex-1 overflow-y-auto gap-2 p-2 flex flex-col">

        <div class="w-full gap-3 flex flex-col">

            <!-- TOOLS -->
            <div class="w-full p-2 grid grid-cols-2 gap-4 items-center">

                <div>
                    <select class="form-select w-full" id="deductionsSelect">
                        <option value="">Deductions</option>
                    </select>
                </div>

                <div class="flex gap-2 items-center">
                    <label>Search:</label>
                    <input type="text"
                           id="deductionsSearch"
                           placeholder="Enter here.."
                           class="form-control">
                </div>

            </div>

            <!-- TABLE -->
            <div class="w-full border border-gray-200 rounded-lg shadow-md">

                <table id="deductionsTable" class="table table-bordered table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th width="5%">No</th>
                            <th>Name</th>
                            <th width="25%">Dependent</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>

            </div>

        </div>

    </div>

</div>

<script>
$(document).ready(function(){

    // ===============================
    // DATATABLE INIT
    // ===============================
    const deductionsTable = $('#deductionsTable').DataTable({
        processing: true,
        paging: true,
        searching: false, // ❗ disable frontend search
        ordering: false,
        lengthChange: true,
        pageLength: 10,
        autoWidth: false
    });

    // ===============================
    // LOAD DEDUCTION OPTIONS
    // ===============================
    function loadDeductionsOptions(){
        ajaxRequest({
            method: 'GET',
            url: "{{ route('transaction.member_obligatory_deduction.deductions') }}",
            successCallback: function(res){
                const select = $('#deductionsSelect');
                select.empty().append('<option value="">Deductions</option>');

                const list = Array.isArray(res.data) ? res.data : [];

                if(list.length === 0){
                    select.append('<option disabled>No deductions found</option>');
                }

                list.forEach(d => {
                    select.append(
                        `<option value="${d.id}">
                            ${escapeHtml(d.name)}
                        </option>`
                    );
                });
            },
            errorCallback: function(){
                Swal.fire('Error','Failed to load deductions.','error');
            }
        });
    }

    // ===============================
    // LOAD TABLE DATA (BACKEND FILTERED)
    // ===============================
    function loadDeductionsTable(){

        const deductionId = $('#deductionsSelect').val();
        const search = $('#deductionsSearch').val();

        ajaxRequest({
            method: 'GET',
            url: "{{ route('transaction.member_obligatory_deduction.load') }}",
            data: {
                deduction_id: deductionId,
                search: search
            },
            successCallback: function(res){
                const list = Array.isArray(res.data) ? res.data : [];

                const rows = list.map((r, index) => {

                    // Render dependent (tax) select and include deducmember id
                    const dependentSelect = `
                        <select class="form-select form-select-sm dependent-select"
                        @cannot('transother oblideduc upd') disabled @endCan
                                data-id="${r.id}"
                                data-dmid="${r.deducmember_id || ''}">
                            <option value=""></option>
                            ${
                                r.dependents?.map(d =>
                                    `<option value="${d.id}" ${d.selected ? 'selected' : ''}>
                                        ${escapeHtml(d.name)}
                                    </option>`
                                ).join('') ?? ''
                            }
                        </select>
                    `;

                    return [
                        index + 1,
                        escapeHtml(r.name),
                        dependentSelect
                    ];
                });

                deductionsTable.clear().rows.add(rows).draw();
            },
            errorCallback: function(){
                Swal.fire('Error','Failed to load table data.','error');
            }
        });
    }

    // ===============================
    // SAVE DEPENDENT (CREATE OR UPDATE)
    // ===============================
    $('#deductionsTable tbody').on('change','.dependent-select', function(){

        const memberId = $(this).data('id');
        const deductionId = $('#deductionsSelect').val(); // send the selected deduction
        const dependentId = $(this).val();

        if(!deductionId) {
            Swal.fire('Error','Please select a deduction first','error');
            return;
        }

        ajaxRequest({
            method: 'POST',
            url: "{{ route('transaction.member_obligatory_deduction.save') }}",
            data: {
                _token: "{{ csrf_token() }}",
                member_id: memberId,
                deduction_id: deductionId,
                dependent_id: dependentId
            },
            successCallback: function(res){
                if(res.status){
                    Swal.fire('Success', res.message,'success');
                } else {
                    Swal.fire('Error', res.message || 'Save failed.','error');
                }
            },
            errorCallback: function(){
                Swal.fire('Error','Save failed.','error');
            }
        });
    });

// ===============================
    // SEARCH (DEBOUNCED)
    // ===============================
    let searchTimer;
    $('#deductionsSearch').on('keyup', function(){
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function(){
            loadDeductionsTable();
        }, 400);
    });

    // ===============================
    // FILTER BY DEDUCTION
    // ===============================
    $('#deductionsSelect').on('change', function(){
        loadDeductionsTable();
    });

    // ===============================
    // HELPER FUNCTION
    // ===============================
    function escapeHtml(str){
        return String(str ?? '')
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'","&#039;");
    }

    // INITIAL LOAD
    loadDeductionsOptions();
    loadDeductionsTable();

});
</script>

@endsection
