@extends('layouts.app')

@section('title', 'Cash Advance Setup')

@section('content')
<div class="page-section">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Cash Advance Setup</h5>
                <small class="text-muted">Control filing availability and configure purposes.</small>
            </div>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('transaction.cash_advance.index') }}">Back to Cash Advances</a>
        </div>
        <div class="card-body">
            <form id="cashAdvanceFilingSettingsForm" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Cash Advance Filing</label>
                    <select class="form-select" name="filing_status" required>
                        <option value="open" @selected($cashAdvanceFilingStatus === 'open')>Open</option>
                        <option value="closed" @selected($cashAdvanceFilingStatus === 'closed')>Closed</option>
                    </select>
                </div>
                <div class="col-md-8">
                    <div class="small text-muted">Closed filing holds non-priority submissions out of approver queues. Reopening releases held requests and recalculates their payroll-dependent schedule at HR approval.</div>
                </div>
                <div class="col-12"><button class="btn btn-primary" type="submit">Save Filing Setting</button></div>
            </form>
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
    let currentFilingStatus = @json($cashAdvanceFilingStatus);
    const filingForm = document.getElementById('cashAdvanceFilingSettingsForm');
    const purposeForm = document.getElementById('cashAdvancePurposeForm');
    const reset = () => { purposeForm.reset(); document.getElementById('cashAdvancePurposeId').value = ''; document.getElementById('cashAdvancePurposeActive').checked = true; };
    filingForm.addEventListener('submit', event => {
        event.preventDefault();
        const nextStatus = filingForm.querySelector('[name="filing_status"]').value;
        const save = () => fetch(@json(route('transaction.cash_advance.setup.filing_status.save')), { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: new FormData(filingForm) }).then(response => response.json()).then(data => { if (data.status) { currentFilingStatus = nextStatus; Swal.fire('Saved', data.message, 'success'); } else { Swal.fire('Error', data.message || 'Unable to save filing setting.', 'error'); } });
        if (currentFilingStatus === 'closed' && nextStatus === 'open') {
            Swal.fire({ title: 'Reopen Cash Advance filing?', text: 'Reopening releases currently held non-priority Cash Advance requests to their configured approvers.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Reopen Filing' }).then(result => { if (result.isConfirmed) save(); });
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
