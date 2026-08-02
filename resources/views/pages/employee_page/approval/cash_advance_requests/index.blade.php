@extends('layouts.app')
@section('title', 'Vale Requests')
@section('content')
<div class="page-section"><div class="card shadow-sm"><div class="card-header bg-white"><h5 class="mb-0">Employee Vale Requests</h5><small class="text-muted">Review Vale requests assigned to you before HR/Payroll processing.</small></div><div class="card-body">
<select class="form-select mb-3" id="valeManagerStatus" style="max-width:220px"><option value="pending">Pending</option><option value="all">All</option><option value="approved">Approved</option><option value="rejected">Disapproved</option></select>
<div class="table-responsive"><table class="table table-hover" id="valeManagerTable"><thead><tr><th>Employee</th><th>Requested Amount</th><th>Purpose</th><th>Requested At</th><th>Status</th><th>Actions</th></tr></thead><tbody></tbody></table></div>
</div></div></div>
<div class="modal fade" id="valeManagerDetailsModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Vale Request Details</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="valeManagerDetailsBody"></div><div class="modal-footer" id="valeManagerDetailsFooter"></div></div></div></div>
<div class="modal fade" id="valeManagerRejectModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" id="valeManagerRejectForm"><div class="modal-header"><h5 class="modal-title">Disapprove Vale Request</h5><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" id="valeManagerRejectId"><label class="form-label">Disapproval Reason</label><textarea class="form-control" id="valeManagerRejectReason" rows="4" required></textarea></div><div class="modal-footer"><button class="btn btn-danger">Disapprove</button></div></form></div></div>
@endsection
@push('scripts')
<script>window.valeManagerConfig={routes:{list:@json(route('employee_page.approval.cash_advance_requests.list')),show:@json(route('employee_page.approval.cash_advance_requests.show',['id'=>'__ID__'])),approve:@json(route('employee_page.approval.cash_advance_requests.approve',['id'=>'__ID__'])),reject:@json(route('employee_page.approval.cash_advance_requests.reject',['id'=>'__ID__']))},permissions:{approve:@json(auth()->user()?->can('operations manager cash advance approvals approve')??false),reject:@json(auth()->user()?->can('operations manager cash advance approvals reject')??false)},csrfToken:@json(csrf_token())};</script>
<script src="{{ asset('js/employee_page/approval/cash_advance_requests/cash_advance_requests.js') }}"></script>
@endpush
