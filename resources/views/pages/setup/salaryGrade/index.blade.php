@extends('layouts.app')

@section('title', 'Attendance')

@section('content')
<div class="tab-pane fade show active" id="salary" role="tabpanel">
    <!-- Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
        <div>
            <h5 class="fw-semibold mb-0">Salary Grade</h5>
            <small class="text-muted">Manage salary grades and computed rates</small>
        </div>
        <button class="btn btn-primary btn-sm" onclick="openSalaryGradeModal()">
            <i class="fas fa-plus me-1"></i> Add Salary Grade
        </button>
    </div>

    <!-- Table Card -->
    <div class="card shadow-sm border-0">
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="salaryGradeTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:5%">#</th>
                            <th>Code</th>
                            <th>Monthly Salary</th>
                            <th>Semi-Monthly Salary</th>
                            <th>Per Day</th>
                            <th>Per Hour</th>
                            <th>Per Minute</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Dynamic rows go here -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Salary Grade Modal -->
<div class="modal fade" id="salaryGradeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="salaryGradeForm" class="modal-content shadow rounded-4 border-0">
            <input type="hidden" name="id" value="">

            <!-- Header -->
            <div class="modal-header bg-primary text-white rounded-top-4">
                <h5 class="modal-title">
                    <i class="fas fa-money-check-alt me-2"></i> 
                    <span id="salaryGradeModalTitle">Add Salary Grade</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <!-- Body -->
            <div class="modal-body">
                <div class="row g-3">
                    <!-- Code -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="text" class="form-control" name="code" placeholder="Enter code" required>
                            <label>Code</label>
                        </div>
                    </div>

                    <!-- Monthly Salary -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="number" step="0.01" class="form-control"
                                   name="sgamount" id="txtmonthly"
                                   placeholder="Enter monthly salary"
                                   onblur="computeSalaryRates(this)"
                                   onkeydown="validateNumber(event)" required>
                            <label>Monthly Salary</label>
                        </div>
                    </div>

                    <!-- Semi-Monthly -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="text" class="form-control" name="sghalf" id="txthmon" readonly>
                            <label>Semi-Monthly</label>
                        </div>
                    </div>

                    <!-- Per Day -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="text" class="form-control" name="dayamt" id="txtpday" readonly>
                            <label>Per Day</label>
                        </div>
                    </div>

                    <!-- Per Hour -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="text" class="form-control" name="hramt" id="txtphr" readonly>
                            <label>Per Hour</label>
                        </div>
                    </div>

                    <!-- Per Minute -->
                    <div class="col-md-6">
                        <div class="form-floating">
                            <input type="text" class="form-control" name="mnamt" id="txtpmn" readonly>
                            <label>Per Minute</label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="modal-footer d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i> Cancel
                </button>
                <button type="submit" class="btn btn-success" id="salaryGradeModalSubmit">
                    <i class="fas fa-save me-1"></i> Save Salary Grade
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Benefits Modal -->
<div class="modal fade" id="salaryGradeBenefitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="salaryGradeBenefitForm" class="modal-content shadow rounded-4 border-0">
            <input type="hidden" id="sgid" value="">

            <div class="modal-header bg-primary text-white rounded-top-4">
                <h5 class="modal-title">
                    <i class="fas fa-money-check-alt me-2"></i> Benefits - <span id="sgname"></span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="benefitTable">
                        <thead class="table-light">
                        <tr>
                            <th>No.</th>
                            <th>Benefit</th>
                            <th>Amount</th>
                        </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
    </div>
</div>


<script>

    function fillSalaryGradeAmounts(salaryGradeBenefits) {
        salaryGradeBenefits.forEach(item => {
            let input = $(`#benefitTable input[data-beneid="${item.benid}"]`);
            if (input.length) {
                input.val(item.sgamnt); // set the amount
            }
        });
    }

    function openSalaryGradeModal(sg = null) {
        $('#salaryGradeForm')[0].reset(); // reset form

        if(sg) {
            // Update mode
            $('#salaryGradeModalTitle').text('Update Salary Grade');
            $('#salaryGradeModalSubmit').text('Update');

            $('#salaryGradeForm input[name="id"]').val(sg.id);
            $('#salaryGradeForm input[name="code"]').val(sg.code);
            $('#salaryGradeForm input[name="sgamount"]').val(sg.sgamount);
            $('#salaryGradeForm input[name="sghalf"]').val(sg.sghalf);
            $('#salaryGradeForm input[name="dayamt"]').val(sg.dayamt);
            $('#salaryGradeForm input[name="hramt"]').val(sg.hramt);
            $('#salaryGradeForm input[name="mnamt"]').val(sg.mnamt);
        } else {
            // Create mode
            $('#salaryGradeModalTitle').text('Add Salary Grade');
            $('#salaryGradeModalSubmit').text('Saved');
            $('#salaryGradeForm input[name="id"]').val('');
        }

        $('#salaryGradeModal').modal('show');
    }
    function checkIt(event) {
        let charCode = event.which ? event.which : event.keyCode;
        if (
            (charCode >= 48 && charCode <= 57) || // numbers
            charCode === 46 ||
            charCode === 8 ||
            charCode === 9 ||
            charCode === 37 || charCode === 39 || // arrows
            charCode === 46
        ) {
            return true;
        }
        event.preventDefault();
        return false;
    }

    function formatNumber(num, decimals) {
        return Number(num).toLocaleString(undefined, {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });
    }

    function computerate(inval) {
        let vamt = parseFloat(inval.value);
        if (isNaN(vamt) || vamt <= 0) {
            document.getElementById('txthmon').value = '';
            document.getElementById('txtpday').value = '';
            document.getElementById('txtphr').value = '';
            document.getElementById('txtpmn').value = '';
            return;
        }

        let vhamt = vamt / 2;              // Semi-monthly
        let vpday = vamt / 22;             // Per day
        let vphr  = vpday / 8;             // Per hour
        let vpmn  = vphr / 60;             // Per minute

        document.getElementById('txthmon').value = formatNumber(vhamt, 2);
        document.getElementById('txtpday').value = formatNumber(vpday, 2);
        document.getElementById('txtphr').value  = vphr.toFixed(2);
        document.getElementById('txtpmn').value  = vpmn.toFixed(2);
    }

</script>
@endsection