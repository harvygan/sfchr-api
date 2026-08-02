@extends('layouts.app')
@section('title','Travel Pass Approval')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travelorderapproval.css') }}">
<style>
#tpApprovalTable_wrapper { width: 100% !important; }
#tpApprovalTable { width: 100% !important; margin: 0 !important; }
#tpApprovalTable th, #tpApprovalTable td { white-space: nowrap; vertical-align: middle; }
#tpApprovalTable .purpose-cell { max-width: 250px; white-space: normal; word-break: break-word; }
</style>
@endpush
@section('content')
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-0 fw-semibold">Travel Pass Approval</h5>
            <small class="text-muted">Review Travel Pass requests assigned to you.</small>
        </div>
    </div>
    <div class="card-body p-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 w-100" id="tpApprovalTable">
                <thead class="table-light">
                    <tr>
                        <th>Employee</th>
                        <th>Date</th>
                        <th>Driver</th>
                        <th>Vehicle</th>
                        <th>Purpose</th>
                        <th>Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="tpApprovalReviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-semibold">
                        <i class="bi bi-clipboard-check me-2 text-primary"></i>
                        Review Travel Pass
                    </h5>
                    <small class="text-muted">Review the request details before approving or disapproving.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="tpApprovalReviewBody" class="small text-muted">Loading...</div>
            </div>
            <div class="modal-footer" id="tpApprovalReviewFooter">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
window.travelPassApprovalConfig = {
    list: @json(route('employee_page.approval.travel_pass.list')),
    show: @json(route('employee_page.approval.travel_pass.show', ['id' => '__ID__'])),
    approve: @json(route('employee_page.approval.travel_pass.approve', ['id' => '__ID__'])),
    reject: @json(route('employee_page.approval.travel_pass.reject', ['id' => '__ID__'])),
    csrf: @json(csrf_token())
};
</script>
<script src="{{ asset('js/employee_page/approval/travel_pass/travel_pass.js') }}"></script>
@endpush
