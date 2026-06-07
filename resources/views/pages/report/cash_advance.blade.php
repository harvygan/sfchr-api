@extends('layouts.app')
@section('title','Vale Request Report')
@section('content')
<div class="page-section"><div class="card shadow-sm"><div class="card-header bg-white d-flex justify-content-between"><div><h5 class="mb-0">Vale Request Report</h5><small class="text-muted">Review and print Vale request forms.</small></div>@can('cash advance print settings manage')<button class="btn btn-outline-primary btn-sm" id="btnValePrintSettings">Print Settings</button>@endcan</div><div class="card-body">
<div class="row g-2 mb-3"><div class="col-md-3"><select class="form-select" id="valeReportStatus"><option value="all">All Statuses</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="ongoing">Ongoing</option><option value="fully_paid">Fully Paid</option><option value="rejected">Rejected</option></select></div><div class="col-md-3"><input type="date" class="form-control" id="valeReportFrom"></div><div class="col-md-3"><input type="date" class="form-control" id="valeReportTo"></div></div>
<div class="table-responsive"><table class="table table-hover" id="valeReportTable"><thead><tr><th>Employee</th><th>Requested</th><th>Approved</th><th>Operations Manager</th><th>Manager Status</th><th>Status</th><th>Requested At</th><th>Action</th></tr></thead><tbody></tbody></table></div>
</div></div></div>
@include('pages.partials.cash_advance.print_settings_modal')
@endsection
@push('scripts')
<script>window.cashAdvancePrintConfig={routes:{list:@json(route('report.cash_advance.list')),print:@json(route('report.cash_advance.print',['id'=>'__ID__'])),printSettings:@json(route('report.cash_advance.print_settings')),savePrintSettings:@json(route('report.cash_advance.print_settings.save'))},permissions:{print:@json(auth()->user()?->can('cash advance print')??false),managePrintSettings:@json(auth()->user()?->can('cash advance print settings manage')??false)},csrfToken:@json(csrf_token())};</script>
<script src="{{ asset('js/report/cash_advance.js') }}"></script><script src="{{ asset('js/cash_advance/cash_advance_print.js') }}"></script>
@endpush
