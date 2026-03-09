@extends('layouts.app')

@section('title', 'Position')


@push('styles')
<style>
  /* Header buttons same height like Deduction/Branch */
  #position .card-header .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #positionSearch{ height: 38px; }
</style>
@endpush
@section('content')
<!-- =========================
     POSITION SECTION
========================== -->
<div id="position" class="page-section">

    <div class="card border-0 shadow-sm">
        <!-- Header (same style as Branch) -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Positions</h5>
                <small class="text-muted">Manage employee positions and roles</small>
            </div>

            <div class="d-flex align-items-center">
                <!-- Custom Search Input -->
                <input type="text" id="positionSearch" class="form-control form-control-sm me-2 table-search"
                       placeholder="Search positions..." style="width: 250px;">

                @can('create position')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openPositionModal()">
                    <i class="fas fa-plus me-1"></i> New Position
                </button>
                @endcan
            </div>
        </div>

        <!-- Table -->
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="PositionTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">#</th>
                            <th>Title</th>
                            <th width="140" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Data populated dynamically --}}
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>


<!-- =========================
     POSITION MODAL (same style as Branch)
========================== -->
<div class="modal fade" id="positionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
        <form id="positionForm" class="modal-content border-0 shadow-lg rounded-3">
            <input type="hidden" name="id">

            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-semibold">
                        <i class="fas fa-user-tie me-2 text-primary"></i>
                        <span id="positionModalTitle">Add Position</span>
                    </h5>
                    <small class="text-muted">Fill in the position details below</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body pt-4">
                <div class="mb-3">
                    <label class="form-label">Position Name</label>
                    <input type="text" class="form-control" name="title" placeholder="Enter position name" required>
                </div>
            </div>

            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>

                @can('create position')
                <button type="submit" class="btn btn-primary px-4" id="positionModalSubmit">
                    <i class="fas fa-save me-1"></i> Save Position
                </button>
                @endcan
            </div>
        </form>
    </div>
</div>


<script>
let PositionTable;

$(document).ready(function () {

    // init datatable (same vibe as Branch)
    PositionTable = $('#PositionTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
           dom:
  "<'dt-top row mb-2'l>" +
  "<'dt-scroll'rt>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
        columnDefs: [
            { targets: 2, orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    load_Position();

    // custom search input
    $('#positionSearch').on('keyup', function () {
        PositionTable.search(this.value).draw();
    });

    $('#positionForm').submit(function(e) {
        e.preventDefault();

        const formArray = $(this).serializeArray();
        const formData = {};
        $.each(formArray, function(_, field) {
            formData[field.name] = field.value;
        });

        const isUpdate = formData.id && formData.id !== '';
        const url = isUpdate
            ? '{{ route("setup.positions.update-position") }}'
            : '{{ route("setup.positions.create-position") }}';
        const method = isUpdate ? 'PUT' : 'POST';

        ajaxRequest({
            method: method,
            url: url,
            data: formData,
            successCallback: function(res) {
                if (res.success) {

                    $('#positionModal').modal('hide');

                    $('#positionModal').one('hidden.bs.modal', function () {
                        Swal.fire({
                            icon: 'success',
                            title: isUpdate ? 'Position Updated!' : 'Position Saved!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false
                        });

                        load_Position();
                    });

                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Failed to save Position'
                    });
                }
            },
            errorCallback: function(err) {
                if(err.status === 422 && err.responseJSON && err.responseJSON.errors){
                    let errors = '';
                    $.each(err.responseJSON.errors, function(key, messages){
                        errors += messages.join(', ') + '\n';
                    });
                    Swal.fire({
                        icon: 'error',
                        title: 'Validation Error',
                        text: errors
                    });
                } else if(err.status === 409 && err.responseJSON && err.responseJSON.message){
                    Swal.fire({
                        icon: 'error',
                        title: 'Duplicate Position',
                        text: err.responseJSON.message
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Server Error',
                        text: 'Something went wrong. Please try again later.'
                    });
                }
                console.error('Error saving Position:', err);
            }
        });
    });

});

function load_Position(){
    ajaxRequest({
        method: 'GET',
        url: '{{ route('setup.employee.load-position' )}}',
        data: null,
        successCallback: function(response) {
            parsePosition(response.data.position);
        }
    });
}

function parsePosition(res){
    PositionTable.clear().draw();

    if (res && res.length > 0) {
        const dataToAdd = res.map(row => {
            return [
                `${row.id}`,
                `${row.title}`,
                `
                @can('update position')
                  <button class="btn btn-sm btn-outline-success me-1"
                          onclick='openPositionModal(${JSON.stringify(row)})' title="Edit">
                    <i class="fas fa-edit"></i>
                  </button>
                @endcan

                @can('delete position')
                  <button class="btn btn-sm btn-outline-danger"
                          onclick="deletePosition(${row.id}, '${String(row.title).replace(/'/g, "\\'")}')" 
                          title="Delete">
                    <i class="fas fa-trash"></i>
                  </button>
                @endcan
                `
            ];
        });

        PositionTable.rows.add(dataToAdd).draw();
    } else {
        PositionTable.draw();
    }
}


function openPositionModal(position = null) {
    $('#positionForm')[0].reset();

    if(position){
        $('#positionModalTitle').text('Update Position');
        $('#positionModalSubmit').html('<i class="fas fa-save me-1"></i> Update Position');

        $('#positionForm input[name="id"]').val(position.id);
        $('#positionForm input[name="title"]').val(position.title);
    } else {
        $('#positionModalTitle').text('Add Position');
        $('#positionModalSubmit').html('<i class="fas fa-save me-1"></i> Save Position');

        $('#positionForm input[name="id"]').val('');
    }

    $('#positionModal').modal('show');
}

function deletePosition(id, title) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete Position?',
        html: `<b>${title}</b>`,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel',
        showCancelButton: true,
        reverseButtons: true   // ✅ Yes button on right
    }).then(result => {

        if (!result.isConfirmed) return;

        ajaxRequest({
            method: 'POST',
            url: '{{ route("setup.positions.delete-position") }}',
            data: { id: id },
            successCallback: function(res){
                if(res.success){
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: res.message,
                        timer: 2000,
                        showConfirmButton: false
                    });

                    load_Position();
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Delete failed'
                    });
                }
            },
            errorCallback: function(err){
                Swal.fire({
                    icon: 'error',
                    title: 'Server Error',
                    text: err?.responseJSON?.error || 'Something went wrong.'
                });
                console.error(err);
            }
        });

    });
}

window.deletePosition = deletePosition;

</script>

@endsection
