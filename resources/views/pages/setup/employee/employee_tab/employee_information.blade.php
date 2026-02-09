<div class="tab-pane fade show active" id="emp_info" role="tabpanel">
    <div class="container-fluid py-3">

        <!-- Employee Information -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-light fw-semibold text-primary">
                <i class="fa-solid fa-id-card me-2"></i>Employee Information
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Immediate Superior</label>
                        <div class="input-group">
                            <input
                                type="text"
                                class="form-control"
                                name="superid"
                                placeholder="Immediate Superior"
                                required
                            />
                            <button class="btn btn-outline-secondary" type="button" title="Search Superior">
                                <i class="fa-solid fa-magnifying-glass"></i>
                            </button>
                            <button class="btn btn-outline-danger" type="button" title="Clear">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">DTR ID</label>
                        <input type="text" class="form-control" name="dtrid" placeholder="DTR ID" />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Employee ID</label>
                        <input type="text" class="form-control" name="empid" placeholder="Employee ID" />
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Bank Account #</label>
                        <input type="text" class="form-control" name="bankacc" placeholder="Bank Account #" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Personal Details -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-light fw-semibold text-primary">
                <i class="fa-solid fa-user me-2"></i>Personal Details
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Last Name</label>
                        <input type="text" class="form-control" name="lname" placeholder="Last Name" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">First Name</label>
                        <input type="text" class="form-control" name="fname" placeholder="First Name" />
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Middle Name</label>
                        <input type="text" class="form-control" name="mname" placeholder="Middle Name" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Government & Tax Details -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-light fw-semibold text-primary">
                <i class="fa-solid fa-file-invoice me-2"></i>Government & Tax Details
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Tax Exemption</label>
                        <select class="form-select" name="taxexempt">
                            <option selected disabled>Select</option>
                            <option>Z</option>
                            <option>S</option>
                            <option>ME</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">SSS Number</label>
                        <input type="text" class="form-control" name="sss" placeholder="SSS Number" />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">TIN Number</label>
                        <input type="text" class="form-control" name="tin" placeholder="TIN Number" />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">PhilHealth Number</label>
                        <input type="text" class="form-control" name="philhealth" placeholder="PhilHealth Number" />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Pag-IBIG MID Number</label>
                        <input type="text" class="form-control" name="pagibig_mid" placeholder="Pag-IBIG MID" />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Pag-IBIG Tracking No</label>
                        <input type="text" class="form-control" name="pagibig_tracking" placeholder="Tracking No" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Employment Details -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-light fw-semibold text-primary">
                <i class="fa-solid fa-briefcase me-2"></i>Employment Details
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Date Hired</label>
                        <input type="date" class="form-control" name="date_hired" />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Date of Permanency</label>
                        <input type="date" class="form-control" name="date_permanency" />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Effective Date</label>
                        <input type="date" class="form-control" name="effective_date" />
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Branch</label>
                        <select class="form-select" name="branch">
                            <option selected disabled>Select Branch</option>
                            <option>Head Office</option>
                            <option>Branch 1</option>
                            <option>Branch 2</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Department</label>
                        <select class="form-select" name="department">
                            <option selected disabled>Select Department</option>
                            <option>HR</option>
                            <option>Accounting</option>
                            <option>Sales</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Designation</label>
                        <select class="form-select" name="designation">
                            <option selected disabled>Select Designation</option>
                            <option>Manager</option>
                            <option>Supervisor</option>
                            <option>Staff</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Remark</label>
                        <input type="text" class="form-control" name="remark" placeholder="Remark" />
                    </div>

                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="active" id="active" />
                            <label class="form-check-label fw-semibold" for="active">
                                Active
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Footer -->
        <div class="d-flex justify-content-end pt-2 border-top">
            <button type="submit" class="btn btn-primary px-4">
                <i class="fa-solid fa-floppy-disk me-2"></i>Save
            </button>
        </div>

    </div>
</div>
