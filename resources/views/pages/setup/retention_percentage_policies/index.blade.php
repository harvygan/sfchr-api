@extends('layouts.app')

@section('title', 'Retention Minimum Percentage Policies')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-1">Retention Minimum Percentage Policies</h4>
            <div class="text-muted">Configure the global fallback first; Branch + Department overrides take precedence.</div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <h5>Default / Fallback Minimum Percentage</h5>
                    <p class="small text-muted">Used when no active exact Branch + Department Override exists.</p>
                    <form id="fallbackPolicyForm">
                        @csrf
                        <label class="form-label">Fallback Minimum Percentage</label>
                        <div class="input-group mb-3">
                            <input class="form-control" type="number" name="minimum_percentage" min="0.0001" max="100" step="0.0001" value="{{ $fallback ? number_format((float) $fallback->minimum_percentage, 4, '.', '') : '' }}" required>
                            <span class="input-group-text">%</span>
                        </div>
                        <button class="btn btn-primary">Save Fallback</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h5>Branch + Department Overrides</h5>
                    <form id="overridePolicyForm" class="row g-2 align-items-end mb-3">
                        @csrf
                        <div class="col-md-4"><label class="form-label">Branch</label><select class="form-select" name="branch_id" required><option value="">Select branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label">Department</label><select class="form-select" name="department_id" required><option value="">Select department</option>@foreach($departments as $department)<option value="{{ $department->id }}" data-branch="{{ $department->combranch }}">{{ $department->name }}</option>@endforeach</select></div>
                        <div class="col-md-2"><label class="form-label">Minimum %</label><input class="form-control" type="number" name="minimum_percentage" min="0.0001" max="100" step="0.0001" required></div>
                        <div class="col-md-2"><button class="btn btn-outline-primary w-100">Save Override</button></div>
                    </form>
                    <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Branch</th><th>Department</th><th>Minimum Percentage</th><th>Status</th><th></th></tr></thead><tbody>
                    @forelse($overrides as $override)
                        <tr><td>{{ $branches->firstWhere('id', $override->branch_id)?->name }}</td><td>{{ $departments->firstWhere('id', $override->department_id)?->name }}</td><td>{{ number_format((float) $override->minimum_percentage, 4) }}%</td><td>{{ $override->enabled ? 'Active' : 'Disabled' }}</td><td class="text-end"><button class="btn btn-sm btn-outline-danger js-delete-override" data-id="{{ $override->id }}">Remove</button></td></tr>
                    @empty
                        <tr><td colspan="5" class="text-muted">No Branch + Department overrides configured.</td></tr>
                    @endforelse
                    </tbody></table></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const token = document.querySelector('#fallbackPolicyForm input[name="_token"]')?.value || '';
    const post = (url, form) => fetch(url, {method: 'POST', headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}, body: new FormData(form)}).then(async response => { if (!response.ok) throw await response.json(); return response.json(); });
    const reload = () => window.location.reload();
    document.getElementById('fallbackPolicyForm')?.addEventListener('submit', event => { event.preventDefault(); post(@json(route('setup.retention-percentage-policies.fallback')), event.currentTarget).then(reload).catch(error => alert(Object.values(error.errors || {}).flat()[0] || error.message || 'Unable to save fallback policy.')); });
    document.getElementById('overridePolicyForm')?.addEventListener('submit', event => { event.preventDefault(); post(@json(route('setup.retention-percentage-policies.override')), event.currentTarget).then(reload).catch(error => alert(Object.values(error.errors || {}).flat()[0] || error.message || 'Unable to save override.')); });
    document.querySelectorAll('.js-delete-override').forEach(button => button.addEventListener('click', () => fetch(@json(url('setup/retention-percentage-policies/overrides')) + '/' + button.dataset.id, {method: 'DELETE', headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}}).then(reload)));
})();
</script>
@endpush
