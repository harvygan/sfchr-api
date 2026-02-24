@extends('layouts.app')

@section('title', 'Attendance')

@section('content')
<div class="tab-pane fade show active" id="position" role="tabpanel">
    <!-- Header with Search and Add Button -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
        <div>
            <h5 class="fw-semibold mb-0">Position</h5>
            <small class="text-muted">Manage employee positions and roles</small>
        </div>

        <div class="d-flex align-items-center gap-2">
            <input type="text" id="positionSearch" class="form-control form-control-sm" 
                   placeholder="Search positions..." style="width: 250px;">
            <button class="btn btn-primary btn-sm" onclick="openPositionModal()">
                <i class="fas fa-plus me-1"></i> Add Position
            </button>
        </div>
    </div>

    <!-- Table Card -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="PositionTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:5%">#</th>
                            <th>Title</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- loop data here --}}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Position Modal -->
<div class="modal fade" id="positionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <form id="positionForm" class="modal-content shadow rounded-3 border-0">
            <input type="hidden" name="id">

            <!-- Modal Header -->
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-user-tie me-2"></i>
                    <span id="positionModalTitle">Add Position</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Position Name</label>
                    <input type="text" class="form-control" name="title" placeholder="Enter position name" required>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i> Cancel
                </button>
                <button type="submit" class="btn btn-success" id="positionModalSubmit">
                    <i class="fas fa-save me-1"></i> Save Position
                </button>
            </div>
        </form>
    </div>
</div>

<script>
$(document).ready(function () {
    // Initialize DataTable
    var table = $('#PositionTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50],
        ordering: true,
        searching: true,
        responsive: true,
        autoWidth: false,
        columnDefs: [
            { orderable: false, targets: -1 }
        ],
        dom: 't<"d-flex justify-content-between mt-2"p>' // hide default search
    });

    // Custom search input
    $('#positionSearch').on('keyup', function () {
        table.search(this.value).draw();
    });
});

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

    const positionModal = new bootstrap.Modal(document.getElementById('positionModal'));
    positionModal.show();
}
</script>
@endsection
