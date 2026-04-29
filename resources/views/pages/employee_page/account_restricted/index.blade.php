@extends('layouts.app')

@section('title', 'Account Restricted')

@push('styles')
<style>
  .restriction-shell{
    min-height:calc(100vh - var(--rb-fixed-h, 64px));
    display:grid;
    place-items:center;
    padding:24px;
    background:
      radial-gradient(circle at top right, rgba(239,68,68,.18), transparent 34%),
      radial-gradient(circle at bottom left, rgba(59,130,246,.14), transparent 28%),
      linear-gradient(180deg,#f8fbff,#eef5ff);
  }
  .restriction-card{
    width:min(920px,100%);
    background:#fff;
    border-radius:28px;
    padding:32px;
    box-shadow:0 24px 64px rgba(15,23,42,.12);
  }
</style>
@endpush

@section('content')
<div class="restriction-shell">
  <div class="restriction-card">
    <span class="badge text-bg-danger mb-3 px-3 py-2">Access Restricted</span>
    <h1 class="h2 fw-bold mb-2">Your account is currently suspended.</h1>
    <p class="text-muted mb-4">
      You can review the memo details below and use the memo page for reference, but the rest of the payroll system is temporarily blocked.
    </p>

    <div class="row g-4">
      <div class="col-lg-6">
        <div class="border rounded-4 p-4 h-100">
          <div class="small text-muted mb-1">Memo Title</div>
          <div class="fw-semibold mb-3">{{ $memo?->title ?? 'N/A' }}</div>
          <div class="small text-muted mb-1">Reason / Memo Details</div>
          <div>{{ $memo?->description ?? 'No memo details available.' }}</div>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="border rounded-4 p-4 h-100">
          <div class="small text-muted mb-1">Admin Decision</div>
          <div class="fw-semibold mb-3 text-danger">{{ ucfirst(str_replace('_', ' ', $decision->decision_type)) }}</div>
          <div class="small text-muted mb-1">Remarks</div>
          <div class="mb-3">{{ $decision->remarks ?: 'No remarks provided.' }}</div>
          <div class="small text-muted mb-1">Date Decided</div>
          <div>{{ optional($decision->decided_at)->format('M d, Y h:i A') ?: 'N/A' }}</div>
        </div>
      </div>
    </div>

    <div class="mt-4 d-flex gap-2 flex-wrap">
      <a href="{{ route('employee_page.memos.index') }}" class="btn btn-primary">
        <i class="bi bi-file-earmark-text me-1"></i> View My Memos
      </a>
      <form action="{{ route('api-get-logout') }}" method="POST" class="m-0">
        @csrf
        <button type="submit" class="btn btn-outline-secondary">
          <i class="bi bi-box-arrow-right me-1"></i> Logout
        </button>
      </form>
    </div>
  </div>
</div>
@endsection
