@extends('layouts.app')

@section('title', 'Attendance')

@section('content')
<div class="tab-pane fade show active" id="deductions" role="tabpanel">
    <!-- Header with Search and Add Button -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
        <div>
            <h5 class="fw-semibold mb-0">Deductions</h5>
            <small class="text-muted">Manage employee deductions and contributions</small>
        </div>

        <div class="d-flex align-items-center gap-2">
            <input type="text" id="deductionSearch" class="form-control form-control-sm" 
                   placeholder="Search deductions..." style="width: 250px;">
            <button class="btn btn-primary btn-sm" onclick="openDeductionModal()">
                <i class="fas fa-plus me-1"></i> Add Deduction
            </button>
        </div>
    </div>

    <!-- Table Card -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="DeductionsTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:5%">#</th>
                            <th>Code</th>
                            <th>Deductions</th>
                            <th>Contribution</th>
                            <th>Obligatory</th>
                            <th>Taxable</th>
                            <th>SSS Con.</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Dynamic rows --}}
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Deduction Modal -->
<div class="modal fade" id="deductionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="DeductionForm" class="modal-content shadow rounded-4 border-0">
            <input type="hidden" name="id" />

            <!-- Modal Header -->
            <div class="modal-header bg-primary text-white rounded-top-4">
                <h5 class="modal-title">
                    <i class="fas fa-minus-circle me-2"></i>
                    <span id="DeductionModalTitle">Add New Deduction</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body p-4">
                <div class="row g-4">
                    <!-- Code + Name -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="text" class="form-control" name="code" id="codeInput" placeholder="Enter Code" required>
                            <label for="codeInput">Code</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="text" class="form-control" name="name" id="nameInput" placeholder="Enter Name" required>
                            <label for="nameInput">Name</label>
                        </div>
                    </div>

                    <!-- Type + Group To -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <select class="form-select" id="typeSelect" name="deductype" required>
                                <option value="">-- Select Type --</option>
                                <option value="1">Pag-Ibig</option>
                                <option value="2">PhilHealth</option>
                                <option value="3">SSS</option>
                                <option value="4">Tax</option>
                            </select>
                            <label for="typeSelect">Type</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-floating">
                            <select class="form-select" id="groupSelect" name="groupto" required>
                                <option value="">-- Select Group --</option>
                                <option value="1">Pag-Ibig</option>
                                <option value="2">PhilHealth</option>
                                <option value="3">SSS</option>
                                <option value="4">Tax</option>
                            </select>
                            <label for="groupSelect">Group To</label>
                        </div>
                    </div>

                    <!-- Contribution -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <select class="form-select" id="contributionSelect" name="contritype" required>
                                <option value="">-- Select Contribution --</option>
                                <option value="1">Monthly</option>
                                <option value="2">Semi-Monthly</option>
                            </select>
                            <label for="contributionSelect">Contribution</label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer d-flex justify-content-end gap-2 px-4 pb-3">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i> Cancel
                </button>
                <button type="submit" class="btn btn-success" id="DeductionModalSubmit">
                    <i class="fas fa-save me-1"></i> Save Deduction
                </button>
            </div>
        </form>
    </div>
</div>

<script>
$(document).ready(function () {
    // Initialize DataTable
    var table = $('#DeductionsTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50],
        ordering: true,
        searching: true,
        responsive: true,
        autoWidth: false,
        columnDefs: [
            { orderable: false, targets: -1 }
        ],
        dom: 't<"d-flex justify-content-between mt-2"p>'
    });

    // Custom search input
    $('#deductionSearch').on('keyup', function () {
        table.search(this.value).draw();
    });
});

function openDeductionModal(deduction = null) {
    $('#DeductionForm')[0].reset();

    if (deduction) {
        $('#DeductionModalTitle').text('Update Deduction');
        $('#DeductionModalSubmit').html('<i class="fas fa-save me-1"></i> Update Deduction');

        $('input[name="id"]').val(deduction.id);
        $('input[name="code"]').val(deduction.code);
        $('input[name="name"]').val(deduction.name);
        $('select[name="contritype"]').val(deduction.contritype);
        $('select[name="deductype"]').val(deduction.deductype);
        $('select[name="groupto"]').val(deduction.groupto);

    } else {
        $('#DeductionModalTitle').text('Add Deduction');
        $('#DeductionModalSubmit').html('<i class="fas fa-save me-1"></i> Save Deduction');
        $('#DeductionForm input[name="id"]').val('');
    }

    const modal = new bootstrap.Modal(document.getElementById('deductionModal'));
    modal.show();
}
</script>

@endsection
