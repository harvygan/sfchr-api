@extends('layouts.app')

@section('title', 'Branch Management')

@section('content')

<div id="kt_app_main">

    <div class="container-fluid d-flex justify-content-between align-items-center mb-5">
        <h1>Branches</h1>
        <button type="button" onclick="openCreateModal()">
            Create Branch
        </button>
    </div>

    <div class="container-fluid">
        <h2>Branch List</h2>

        <table id="branchTable" class="table table-striped table-bordered">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Code</th>
                    <th>Branch Name</th>
                    <th>Branch Manager</th>
                    <th>Address</th>
                    <th>Tel No.</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>

</div>

<script>
let branchTable;

document.addEventListener('DOMContentLoaded', function () {
    branchTable = $('#branchTable').DataTable();
    loadBranchList();
});

function loadBranchList() {
    get("{{ route('api.branches.index') }}", function (res) {
        console.log(res);
        parseBranch(res.data);
        Swal.close();
    });
}

function parseBranch(res) {
    branchTable.clear();

    if (res.length > 0) {
        const dataToAdd = res.map((row, index) => [
            index + 1,
            `<b>${row.code ?? ''}</b>`,
            row.name ?? '',
            row.headid ?? '',
            row.manager ?? '',
            row.address ?? '',
            row.telno ?? '',
            `
            <button class="btn btn-primary btn-sm" onclick="openUpdateModal('${row.id}')">
                <span class="fas fa-pencil"></span>
            </button>
            `
        ]);

        branchTable.rows.add(dataToAdd).draw();
    } else {
        branchTable.draw();
    }
}
</script>

@endsection
