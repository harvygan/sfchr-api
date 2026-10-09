@if($canManageCompanyLoanSetup)
    <div class="modal fade" id="companyLoanSetupModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg" style="border-radius:18px;overflow:hidden">
                <div class="modal-header px-4 py-3">
                    <div class="d-flex align-items-center gap-3">
                        <span class="d-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary" style="width:44px;height:44px"><i class="fas fa-sliders-h" aria-hidden="true"></i></span>
                        <div><h5 class="modal-title fw-bold mb-1">Company Loan Setup</h5><small class="text-muted">Control employee filing, the approval queue, and available purposes.</small></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3 p-lg-4" style="background:#f8fafc">
                    <div class="row g-3">
                        <div class="col-lg-5">
                            <section class="card border-0 shadow-sm h-100">
                                <div class="card-header bg-white py-3">
                                    <h6 class="fw-semibold mb-1"><i class="fas fa-door-open text-primary me-2" aria-hidden="true"></i>Employee Filing Availability</h6>
                                    <small class="text-muted">Control whether employees can start and submit Company Loan requests.</small>
                                </div>
                                <div class="card-body">
                                    <form id="companyLoanFilingSettingsForm">
                                        @csrf
                                        <label class="form-label fw-semibold" for="companyLoanFilingStatus">Employee filing</label>
                                        <select class="form-select" name="filing_status" id="companyLoanFilingStatus">
                                            <option value="open" @selected($companyLoanEmployeeFilingStatus === 'open')>Open</option>
                                            <option value="closed" @selected($companyLoanEmployeeFilingStatus === 'closed')>Closed</option>
                                        </select>
                                        <div class="alert alert-light border mt-3 mb-3 small">Closed prevents employees from opening or submitting new requests. Existing requests and payroll repayments are not affected.</div>
                                        <div class="text-end"><button class="btn btn-primary" type="submit"><i class="fas fa-save me-1" aria-hidden="true"></i>Save Employee Filing</button></div>
                                    </form>
                                    <hr>
                                    <form id="companyLoanApprovalGateSettingsForm">
                                        @csrf
                                        <h6 class="fw-semibold mb-1">Approval Queue Gate</h6>
                                        <small class="text-muted">Control whether submitted requests can reach department approvers.</small>
                                        <label class="form-label fw-semibold mt-3" for="companyLoanApprovalGateStatus">Approval queue</label>
                                        <select class="form-select" name="approval_gate_status" id="companyLoanApprovalGateStatus">
                                            <option value="open" @selected($companyLoanApprovalGateStatus === 'open')>Open</option>
                                            <option value="closed" @selected($companyLoanApprovalGateStatus === 'closed')>Closed</option>
                                        </select>
                                        <div class="alert alert-light border mt-3 mb-3 small">Closed holds new non-priority requests. Priority requests can still reach department approvers. Reopening releases held requests; it does not approve them.</div>
                                        <div class="text-end"><button class="btn btn-primary" type="submit"><i class="fas fa-save me-1" aria-hidden="true"></i>Save Approval Queue Gate</button></div>
                                    </form>
                                </div>
                            </section>
                        </div>
                        <div class="col-lg-7">
                            <section class="card border-0 shadow-sm h-100">
                                <div class="card-header bg-white py-3">
                                    <h6 class="fw-semibold mb-1"><i class="fas fa-list-alt text-primary me-2" aria-hidden="true"></i>Company Loan Purposes</h6>
                                    <small class="text-muted">Maintain the choices available when employees file.</small>
                                </div>
                                <div class="card-body">
                                    <form id="companyLoanPurposeForm">
                                        @csrf
                                        <input type="hidden" name="id" id="companyLoanPurposeId">
                                        <div class="row g-2">
                                            <div class="col-md-4"><label class="form-label fw-semibold" for="companyLoanPurposeCode">Code</label><input class="form-control" name="code" id="companyLoanPurposeCode" pattern="[a-z0-9_-]+" maxlength="80" required></div>
                                            <div class="col-md-8"><label class="form-label fw-semibold" for="companyLoanPurposeName">Label / Name</label><input class="form-control" name="name" id="companyLoanPurposeName" maxlength="160" required></div>
                                            <div class="col-12"><div class="row g-2">
                                                <div class="col-md-4"><label class="form-check border rounded-3 p-2 ps-5 bg-light"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="companyLoanPurposeActive" checked> Active</label></div>
                                                <div class="col-md-4"><label class="form-check border rounded-3 p-2 ps-5 bg-light"><input class="form-check-input" type="checkbox" name="is_priority" value="1" id="companyLoanPurposePriority"> Priority</label></div>
                                                <div class="col-md-4"><label class="form-check border rounded-3 p-2 ps-5 bg-light"><input class="form-check-input" type="checkbox" name="requires_specify" value="1" id="companyLoanPurposeSpecify"> Requires Specify</label></div>
                                            </div></div>
                                            <div class="col-12 d-flex justify-content-end gap-2 mt-2"><button class="btn btn-primary" type="submit"><i class="fas fa-save me-1" aria-hidden="true"></i>Save Purpose</button><button class="btn btn-outline-secondary" type="button" id="companyLoanPurposeReset">New</button></div>
                                        </div>
                                    </form>
                                    <div class="table-responsive mt-4" style="max-height:340px">
                                        <table class="table table-hover align-middle mb-0">
                                            <thead class="table-light text-uppercase small position-sticky top-0"><tr><th>Purpose</th><th>Code</th><th>Active</th><th>Priority</th><th>Specify</th><th>Action</th></tr></thead>
                                            <tbody>
                                            @forelse($companyLoanPurposes as $purpose)
                                                <tr>
                                                    <td class="fw-semibold">{{ $purpose->name }}</td><td>{{ $purpose->code }}</td>
                                                    <td>{{ $purpose->is_active ? 'Yes' : 'No' }}</td><td>{{ $purpose->is_priority ? 'Yes' : 'No' }}</td><td>{{ $purpose->requires_specify ? 'Yes' : 'No' }}</td>
                                                    <td class="text-nowrap"><button type="button" class="btn btn-sm btn-outline-primary company-loan-purpose-edit" data-id="{{ $purpose->id }}">Edit</button> @if($purpose->is_active)<button type="button" class="btn btn-sm btn-outline-danger company-loan-purpose-delete" data-id="{{ $purpose->id }}">Deactivate</button>@endif</td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="6" class="text-center text-muted py-4">No purposes configured.</td></tr>
                                            @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-white px-4"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button></div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    window.companyLoanSetupConfig = {
        routes: {
            filing: @json(route('transaction.company_loans.setup.filing_status.save')),
            gate: @json(route('transaction.company_loans.setup.approval_gate_status.save')),
            purpose: @json(route('transaction.company_loans.setup.purposes.save')),
            purposeDelete: @json(route('transaction.company_loans.setup.purposes.delete', ['id' => '__ID__']))
        },
        csrfToken: @json(csrf_token()),
        purposes: @json($companyLoanPurposes->values())
    };
    </script>
    <script src="{{ asset('js/transaction/company_loan_setup.js') }}?v={{ filemtime(public_path('js/transaction/company_loan_setup.js')) }}"></script>
    @endpush
@endif
