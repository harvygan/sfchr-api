@extends('layouts.app')
@section('title','Travel Pass')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/travelorder.css') }}">
<style>
#tpAdminTable_wrapper { width: 100% !important; }
#tpAdminTable { width: 100% !important; margin: 0 !important; }
#tpAdminTable th, #tpAdminTable td { white-space: nowrap; vertical-align: middle; }
.card-header .btn { height: 38px; padding: 0 14px; display: inline-flex; align-items: center; gap: 6px; }
</style>
@endpush
@section('content')
<div class="page-section" id="travelorder" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Travel Pass</h5>
                <small class="text-muted">Manage all travel pass records.</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                @can('travel pass print settings manage')
                <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#tpSettings">
                    <i class="bi bi-gear me-1"></i> Print Settings
                </button>
                @endcan
            </div>
        </div>
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="tpAdminTable">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Employee</th>
                            <th>Branch</th>
                            <th>Driver</th>
                            <th>Vehicle</th>
                            <th>Status</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@include('pages.partials.travel_pass_print_settings_modal')
@endsection
@push('scripts')
<script>
window.travelPassAdminConfig = {
    list: @json(route('transaction.dtr_filling.travel_pass.list')),
    print: @json(route('transaction.dtr_filling.travel_pass.print', ['id' => '__ID__'])),
    settings: @json(route('transaction.dtr_filling.travel_pass.settings')),
    save: @json(route('transaction.dtr_filling.travel_pass.settings.save')),
    csrf: @json(csrf_token())
};
</script>
<script src="{{ asset('js/travel_pass/admin.js') }}"></script>
@endpush
