@extends('layouts.app')

@section('title', 'Benefits')

@section('content')
<div class="tab-pane fade show active" id="benefits" role="tabpanel">
    <!-- Header with Search and Add Button -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
        <div>
            <h5 class="fw-semibold mb-0">Benefits</h5>
            <small class="text-muted">Manage employee benefits and contribution settings</small>
        </div>

        <div class="d-flex align-items-center gap-2">
            <input type="text" id="benefitSearch" class="form-control form-control-sm" 
                   placeholder="Search benefits..." style="width: 250px;">
            <button class="btn btn-primary btn-sm" onclick="openBenefitModal()">
                <i class="fas fa-plus me-1"></i> Add Benefit
            </button>
        </div>
    </div>

    <!-- Table Card -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="BenefitTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:5%">#</th>
                            <th>Code</th>
                            <th>Benefits</th>
                            <th>Contribution Included</th>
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

<!-- Benefit Modal -->
<div class="modal fade" id="benefitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="BenefitForm" class="modal-content shadow rounded-3 border-0">
            <input type="hidden" name="id">

            <!-- Modal Header -->
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="fas fa-gift me-2"></i> <span id="BenefitModalTitle"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body">
                <div class="row g-3">
                    <!-- Benefit Code -->
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Code</label>
                        <input type="text" class="form-control" name="code" placeholder="Enter Code" required>
                    </div>

                    <!-- Benefit Name -->
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Benefits Name</label>
                        <input type="text" class="form-control" name="name" placeholder="Enter Benefits name" required>
                    </div>

                    <!-- Type Of Benefits -->
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Type Of Benefits</label>
                        <select class="form-select" name="typebeni" id="BenefitTypeSelect" required>
                            <option value="1">Regular</option>
                            <option value="2">Over Time</option>
                        </select>
                    </div>

                    <!-- Benefits Rate (conditionally shown) -->
                    <div class="col-md-6" id="BenefitRateWrapper" style="display:none;">
                        <label class="form-label fw-semibold">Benefits Rate</label>
                        <input type="text" class="form-control" name="ratebeni" placeholder="Enter Benefits Rate">
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i> Cancel
                </button>
                <button type="submit" class="btn btn-success" id="BenefitModalSubmit">
                    <i class="fas fa-save me-1"></i> Save Benefit
                </button>
            </div>
        </form>
    </div>
</div>

<script>
$(document).ready(function () {
    // Initialize DataTable
    var table = $('#BenefitTable').DataTable({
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

    // Custom search
    $('#benefitSearch').on('keyup', function () {
        table.search(this.value).draw();
    });

    // Toggle Benefit Rate on type change
    $('#BenefitTypeSelect').on('change', function() {
        toggleBenefitRate();
    });
});

function openBenefitModal(Benefit = null) {
    $('#BenefitForm')[0].reset();

    if (Benefit) {
        $('#BenefitModalTitle').text('Update Benefit');
        $('#BenefitModalSubmit').html('<i class="fas fa-save me-1"></i> Update Benefit');

        $('input[name="id"]').val(Benefit.id);
        $('input[name="code"]').val(Benefit.code);
        $('input[name="name"]').val(Benefit.name);
        $('select[name="typebeni"]').val(Benefit.typebeni);
        $('input[name="ratebeni"]').val(Benefit.ratebeni);

        toggleBenefitRate();
    } else {
        $('#BenefitModalTitle').text('Add Benefit');
        $('#BenefitModalSubmit').html('<i class="fas fa-save me-1"></i> Save Benefit');
        $('#BenefitForm input[name="id"]').val('');
        toggleBenefitRate();
    }

    const modal = new bootstrap.Modal(document.getElementById('benefitModal'));
    modal.show();
}

function toggleBenefitRate() {
    let selected = $('#BenefitTypeSelect').val();
    if (selected == "2") {
        $('#BenefitRateWrapper').show();
    } else {
        $('#BenefitRateWrapper').hide();
    }
}
</script>

@endsection
