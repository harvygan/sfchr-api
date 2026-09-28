@extends('layouts.app')

@section('title', 'Cash Advance Setup')

@section('content')
<div class="page-section">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Cash Advance Setup</h5>
                <small class="text-muted">Control employee filing availability, approval routing, and purposes.</small>
            </div>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('transaction.cash_advance.index') }}">Back to Cash Advances</a>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-lg-6">
                    <form id="cashAdvanceFilingSettingsForm" class="row g-3 align-items-end">
                        @csrf
                        <div class="col-md-5">
                            <label class="form-label fw-semibold" for="cashAdvanceFilingStatus">Employee Filing Availability</label>
                            <select class="form-select" name="filing_status" id="cashAdvanceFilingStatus" required>
                                <option value="open" @selected($cashAdvanceEmployeeFilingStatus === 'open')>Open</option>
                                <option value="closed" @selected($cashAdvanceEmployeeFilingStatus === 'closed')>Closed</option>
                            </select>
                        </div>
                        <div class="col-md-7 small text-muted">Closed prevents employees from opening or submitting any new request, including priority purposes. Existing requests and repayments are unaffected.</div>
                        <div class="col-12"><button class="btn btn-primary" type="submit">Save Employee Filing</button></div>
                    </form>
                </div>
                <div class="col-lg-6">
                    <form id="cashAdvanceApprovalGateSettingsForm" class="row g-3 align-items-end">
                        @csrf
                        <div class="col-md-5">
                            <label class="form-label fw-semibold" for="cashAdvanceApprovalGateStatus">Approval Queue Gate</label>
                            <select class="form-select" name="approval_gate_status" id="cashAdvanceApprovalGateStatus" required>
                                <option value="open" @selected($cashAdvanceApprovalGateStatus === 'open')>Open</option>
                                <option value="closed" @selected($cashAdvanceApprovalGateStatus === 'closed')>Closed</option>
                            </select>
                        </div>
                        <div class="col-md-7 small text-muted">Closed holds new non-priority requests; priority purposes may proceed when employee filing is open. Reopening releases held requests to approvers but does not approve them.</div>
                        <div class="col-12"><button class="btn btn-primary" type="submit">Save Approval Queue Gate</button></div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><h5 class="mb-0 fw-semibold">Cash Advance Purposes</h5></div>
        <div class="card-body">
            <form id="cashAdvancePurposeForm" class="row g-3 mb-4">
                @csrf
                <input type="hidden" name="id" id="cashAdvancePurposeId">
                <div class="col-md-3"><label class="form-label fw-semibold">Code</label><input class="form-control" name="code" id="cashAdvancePurposeCode" pattern="[a-z0-9_-]+" required></div>
                <div class="col-md-3"><label class="form-label fw-semibold">Label / Name</label><input class="form-control" name="name" id="cashAdvancePurposeName" required></div>
                <div class="col-md-2 form-check mt-5"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="cashAdvancePurposeActive" checked><label class="form-check-label" for="cashAdvancePurposeActive">Active</label></div>
                <div class="col-md-2 form-check mt-5"><input class="form-check-input" type="checkbox" name="is_priority" value="1" id="cashAdvancePurposePriority"><label class="form-check-label" for="cashAdvancePurposePriority">Priority</label></div>
                <div class="col-md-2 form-check mt-5"><input class="form-check-input" type="checkbox" name="requires_specify" value="1" id="cashAdvancePurposeSpecify"><label class="form-check-label" for="cashAdvancePurposeSpecify">Requires Specify</label></div>
                <div class="col-12"><button class="btn btn-primary" type="submit">Save Purpose</button> <button class="btn btn-outline-secondary" type="button" id="cashAdvancePurposeReset">New</button></div>
            </form>
            <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Purpose</th><th>Code</th><th>Active</th><th>Priority</th><th>Specify</th><th>Action</th></tr></thead><tbody>
                @foreach($cashAdvancePurposes as $purpose)
                    <tr>
                        <td>{{ $purpose->name }}</td><td>{{ $purpose->code }}</td><td>{{ $purpose->is_active ? 'Yes' : 'No' }}</td><td>{{ $purpose->is_priority ? 'Yes' : 'No' }}</td><td>{{ $purpose->requires_specify ? 'Yes' : 'No' }}</td>
                        <td><button type="button" class="btn btn-sm btn-outline-primary btn-edit-cash-advance-purpose" data-purpose="@json($purpose)">Edit</button></td>
                    </tr>
                @endforeach
            </tbody></table></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const csrf = @json(csrf_token());
    let currentEmployeeFilingStatus = @json($cashAdvanceEmployeeFilingStatus);
    let currentApprovalGateStatus = @json($cashAdvanceApprovalGateStatus);
    const filingForm = document.getElementById('cashAdvanceFilingSettingsForm');
    const approvalGateForm = document.getElementById('cashAdvanceApprovalGateSettingsForm');
    const purposeForm = document.getElementById('cashAdvancePurposeForm');
    const reset = () => { purposeForm.reset(); document.getElementById('cashAdvancePurposeId').value = ''; document.getElementById('cashAdvancePurposeActive').checked = true; };
    filingForm.addEventListener('submit', event => {
        event.preventDefault();
        const nextStatus = filingForm.querySelector('[name="filing_status"]').value;
        const save = () => fetch(@json(route('transaction.cash_advance.setup.filing_status.save')), { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: new FormData(filingForm) }).then(response => response.json()).then(data => { if (data.status) { currentEmployeeFilingStatus = nextStatus; Swal.fire('Saved', data.message, 'success'); } else { Swal.fire('Error', data.message || 'Unable to save filing setting.', 'error'); } });
        if (currentEmployeeFilingStatus !== nextStatus) {
            const closing = nextStatus === 'closed';
            Swal.fire({
                title: closing ? 'Close employee filing?' : 'Open employee filing?',
                text: closing
                    ? 'Employees will not be able to open or submit any new Cash Advance request, including priority purposes. Existing requests and repayments will not be affected.'
                    : 'Employees will be able to open the form and submit new Cash Advance requests. The approval queue gate remains a separate setting.',
                icon: 'warning',
                showCancelButton: true,
                cancelButtonText: 'No',
                confirmButtonText: closing ? 'Yes, Close Filing' : 'Yes, Open Filing'
            }).then(result => { if (result.isConfirmed) save(); });
            return;
        }
        save();
    });
    approvalGateForm.addEventListener('submit', event => {
        event.preventDefault();
        const nextStatus = approvalGateForm.querySelector('[name="approval_gate_status"]').value;
        const save = () => fetch(@json(route('transaction.cash_advance.setup.approval_gate_status.save')), { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: new FormData(approvalGateForm) }).then(response => response.json()).then(data => { if (data.status) { currentApprovalGateStatus = nextStatus; Swal.fire('Saved', data.message, 'success'); } else { Swal.fire('Error', data.message || 'Unable to save approval queue gate.', 'error'); } });
        if (currentApprovalGateStatus === 'closed' && nextStatus === 'open') {
            Swal.fire({ title: 'Reopen the approval queue?', text: 'Held pending non-priority requests will be released to their configured approvers. They will still need approval.', icon: 'warning', showCancelButton: true, cancelButtonText: 'No', confirmButtonText: 'Yes, Reopen Queue' }).then(result => { if (result.isConfirmed) save(); });
            return;
        }
        save();
    });
    purposeForm.addEventListener('submit', event => { event.preventDefault(); fetch(@json(route('transaction.cash_advance.setup.purposes.save')), { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: new FormData(purposeForm) }).then(response => response.json()).then(data => { if (data.status) { window.location.reload(); } else { Swal.fire('Error', data.message || 'Unable to save purpose.', 'error'); } }); });
    document.getElementById('cashAdvancePurposeReset').addEventListener('click', reset);
    document.querySelectorAll('.btn-edit-cash-advance-purpose').forEach(button => button.addEventListener('click', () => { const purpose = JSON.parse(button.dataset.purpose); document.getElementById('cashAdvancePurposeId').value = purpose.id || ''; document.getElementById('cashAdvancePurposeCode').value = purpose.code || ''; document.getElementById('cashAdvancePurposeName').value = purpose.name || ''; document.getElementById('cashAdvancePurposeActive').checked = Boolean(purpose.is_active); document.getElementById('cashAdvancePurposePriority').checked = Boolean(purpose.is_priority); document.getElementById('cashAdvancePurposeSpecify').checked = Boolean(purpose.requires_specify); }));
})();
</script>
@endpush
