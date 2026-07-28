@extends('layouts.app')

@section('title', 'Account Restricted')

@push('styles')
<style>
  .restriction-shell {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    z-index: 10000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: 
      radial-gradient(circle at top right, rgba(239, 68, 68, 0.12), transparent 40%),
      radial-gradient(circle at bottom left, rgba(59, 130, 246, 0.1), transparent 35%),
      linear-gradient(135deg, #f8faff 0%, #eff6ff 100%);
    overflow-y: auto;
  }

  .restriction-card {
    width: 100%;
    max-width: 880px;
    background: rgba(255, 255, 255, 0.98);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.8);
    border-radius: 32px;
    padding: 48px;
    box-shadow: 
      0 20px 50px rgba(0, 0, 0, 0.05),
      0 10px 20px rgba(0, 0, 0, 0.02);
    margin: auto;
  }

  .memo-box {
    background: rgba(248, 250, 252, 0.6);
    border: 1px solid #edf2f7;
    transition: all 0.3s ease;
  }

  .memo-box:hover {
    background: #fff;
    border-color: #e2e8f0;
    box-shadow: 0 10px 25px rgba(0,0,0,0.03);
  }

  @media (max-width: 768px) {
    .restriction-shell {
      padding: 12px;
      align-items: flex-start; /* Start from top if content overflows */
    }
    .restriction-card {
      padding: 24px 20px;
      border-radius: 24px;
      margin: 12px auto;
    }
    .display-6 {
      font-size: 1.5rem !important;
    }
    .fs-5 {
      font-size: 1rem !important;
    }
    .memo-box {
      padding: 1.25rem !important;
    }
    .memo-box .fs-5 {
      font-size: 1.1rem !important;
    }
  }

  @media (max-width: 480px) {
    .restriction-shell {
      padding: 8px;
    }
    .restriction-card {
      padding: 20px 16px;
      border-radius: 20px;
    }
    .btn-lg-mobile {
      width: 100% !important;
    }
  }
</style>
@endpush

@section('content')
<div class="restriction-shell">
  <div class="restriction-card">
    <div class="mb-4">
      <span class="badge rounded-pill text-bg-danger bg-opacity-10 text-danger px-3 py-2 border border-danger border-opacity-25 mb-3">
        <i class="bi bi-shield-lock-fill me-1"></i> Access Restricted
      </span>
      <h1 class="display-6 fw-bold text-dark mb-3">Your account is currently suspended.</h1>
      <p class="text-muted fs-5 mb-0" style="max-width: 600px;">
        You can review the memo details below for reference, but access to HR Management is temporarily restricted.
      </p>
    </div>

    <div class="row g-4 mb-5">
      <div class="col-md-6">
        <div class="memo-box rounded-4 p-4 h-100">
          <div class="d-flex align-items-center mb-3">
            <div class="bg-primary bg-opacity-10 text-primary rounded-3 p-2 me-3">
              <i class="bi bi-file-text-fill fs-5"></i>
            </div>
            <div class="small text-muted text-uppercase tracking-wider fw-bold">Memo Title</div>
          </div>
          <div class="fw-bold fs-5 mb-3 text-dark">{{ $memo?->title ?? 'Untitled Memo' }}</div>
          <div class="small text-muted mb-2">Reason / Memo Details:</div>
          <div class="text-secondary leading-relaxed">{{ $memo?->description ?? 'No detailed information provided.' }}</div>
        </div>
      </div>
      <div class="col-md-6">
        <div class="memo-box rounded-4 p-4 h-100">
          <div class="d-flex align-items-center mb-3">
            <div class="bg-danger bg-opacity-10 text-danger rounded-3 p-2 me-3">
              <i class="bi bi-gavel fs-5"></i>
            </div>
            <div class="small text-muted text-uppercase tracking-wider fw-bold">Admin Decision</div>
          </div>
          <div class="fw-bold fs-5 mb-3 text-danger">{{ ucfirst(str_replace('_', ' ', $decision->decision_type)) }}</div>
          
          <div class="row g-3">
            <div class="col-12">
              <div class="small text-muted mb-1">Remarks:</div>
              <div class="text-secondary">{{ $decision->remarks ?: 'No additional remarks provided.' }}</div>
            </div>
            <div class="col-12">
              <div class="small text-muted mb-1">Date Decided:</div>
              <div class="text-dark fw-medium">
                <i class="bi bi-calendar3 me-1 small"></i>
                {{ optional($decision->decided_at)->format('M d, Y h:i A') ?: 'N/A' }}
              </div>
            </div>
            @if($decision->decision_type === 'suspended')
              <div class="col-12">
                <div class="small text-muted mb-1">Suspension Period:</div>
                <div class="text-dark fw-medium">
                  <i class="bi bi-calendar-range me-1 small"></i>
                  @if($decision->suspension_start_date || $decision->suspension_end_date)
                    {{ optional($decision->suspension_start_date)->format('M d, Y') ?: 'N/A' }}
                    to
                    {{ optional($decision->suspension_end_date)->format('M d, Y') ?: 'N/A' }}
                  @else
                    Ongoing until manually changed
                  @endif
                </div>
                @if($decision->suspension_end_date)
                  <div class="small text-muted mt-1">
                    Access will automatically be available again after this period ends.
                  </div>
                @endif
              </div>
            @endif
          </div>
        </div>
      </div>
    </div>

    <div class="d-flex gap-3 flex-wrap align-items-center">
      <a href="{{ route('employee_page.memos.index') }}" class="btn btn-primary btn-lg px-4 rounded-3 btn-lg-mobile d-flex align-items-center justify-content-center">
        <i class="bi bi-file-earmark-text me-2"></i> View My Memos
      </a>
      <form action="{{ route('api-get-logout') }}" method="POST" class="m-0 p-0 d-inline btn-lg-mobile">
        @csrf
        <button type="submit" class="btn btn-outline-secondary btn-lg px-4 rounded-3 w-100 d-flex align-items-center justify-content-center">
          <i class="bi bi-box-arrow-right me-2"></i> Logout
        </button>
      </form>
    </div>
  </div>
</div>
@endsection
