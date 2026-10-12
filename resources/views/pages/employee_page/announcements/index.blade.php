@extends('layouts.app')

@section('title', 'Announcements')

@php
  $announcementMonthStart = now()->startOfMonth()->format('Y-m-d');
  $announcementMonthEnd = now()->endOfMonth()->format('Y-m-d');
@endphp

@push('styles')
<style>
  #employeeAnnouncementSearch{
    width:280px;
  }

  .employee-announcement-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .employee-announcement-filter-row{
    display:grid;
    grid-template-columns:220px 220px auto;
    gap:14px;
    align-items:end;
    justify-content:start;
  }

  .employee-announcement-filters .form-control{
    height:38px;
  }

  .employee-announcement-filter-actions{
    display:flex;
    align-items:end;
    justify-content:flex-start;
    height:100%;
  }

  #employeeAnnouncementTable{
    width:max-content !important;
    min-width:100%;
    margin:0 !important;
  }

  #employeeAnnouncementTable th,
  #employeeAnnouncementTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.92rem;
  }

  #employeeAnnouncementTable tbody td:nth-child(3),
  #employeeAnnouncementTable tbody td:nth-child(5){
    white-space:normal;
  }

  .employee-announcement-dot{
    display:inline-block;
    width:10px;
    height:10px;
    border-radius:999px;
    background:#ef4444;
    box-shadow:0 0 0 3px rgba(239,68,68,.14);
  }

  .employee-announcement-dot--seen{
    background:#cbd5e1;
    box-shadow:none;
  }

  .employee-announcement-modal-title{
    font-size:1.35rem;
    font-weight:700;
    color:#0f172a;
    margin-bottom:6px;
  }

  .employee-announcement-modal-meta{
    color:#64748b;
    font-size:.92rem;
    margin-bottom:16px;
  }

  .employee-announcement-modal-bodytext{
    color:#334155;
    line-height:1.7;
    white-space:pre-line;
  }

  .employee-announcement-modal-gallery{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
    gap:12px;
  }

  .employee-announcement-modal-gallery img{
    width:100%;
    height:180px;
    object-fit:cover;
    border-radius:14px;
    border:1px solid rgba(15,23,42,.08);
    box-shadow:0 8px 18px rgba(15,23,42,.08);
  }

  .employee-announcement-file-list{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
  }

  .employee-announcement-file-link{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:10px 12px;
    border-radius:12px;
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    text-decoration:none;
    color:#334155;
    font-size:.92rem;
    transition:background .18s ease, border-color .18s ease, transform .18s ease;
  }

  .employee-announcement-file-link:hover{
    background:#eff6ff;
    border-color:rgba(43,87,154,.18);
    transform:translateY(-1px);
  }

  @media (max-width: 991.98px){
    .employee-announcement-filter-row{
      grid-template-columns:1fr 1fr;
    }
  }

  @media (max-width: 575.98px){
    #employeeAnnouncementSearch{
      width:100%;
    }

    .employee-announcement-filter-row{
      grid-template-columns:1fr;
    }

    .employee-announcement-modal-gallery{
      grid-template-columns:1fr;
    }
  }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-list-page" id="employee_announcements_page" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Announcements</h5>
        <small class="text-muted">Read company updates, circulars, reminders, and downloadable attachments from the admin team.</small>
      </div>

      <input
        type="text"
        id="employeeAnnouncementSearch"
        class="form-control form-control-sm table-search"
        placeholder="Search announcements..."
      >
    </div>

    <div class="card-body p-3">
      <div class="employee-announcement-filters employee-other-list-filters">
        <div class="employee-announcement-filter-row employee-other-list-filter-row">
          <div>
            <label class="form-label fw-semibold mb-1">Date From</label>
            <input type="date" id="employeeAnnouncementDateFrom" class="form-control" value="{{ $announcementMonthStart }}">
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Date To</label>
            <input type="date" id="employeeAnnouncementDateTo" class="form-control" value="{{ $announcementMonthEnd }}">
          </div>

          <div class="employee-announcement-filter-actions">
            <button type="button" class="btn btn-outline-secondary btn-sm px-3" id="employeeAnnouncementClearFilters">Clear Filters</button>
          </div>
        </div>
      </div>

      <div class="employee-filing-table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="employeeAnnouncementTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th style="width:70px;">No.</th>
                  <th style="width:90px;" class="text-center">Status</th>
                  <th style="min-width:240px;">Title</th>
                  <th style="width:170px;">Posted</th>
                  <th style="min-width:170px;">Posted By</th>
                  <th style="width:120px;" class="text-center">Files</th>
                  <th style="width:140px;" class="text-center">Seen</th>
                  <th style="width:120px;" class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="employeeAnnouncementTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="employeeAnnouncementViewModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header">
        <div>
          <div class="employee-announcement-modal-title" id="employeeAnnouncementModalTitle">Announcement</div>
          <div class="employee-announcement-modal-meta" id="employeeAnnouncementModalMeta">Posted info</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="employee-announcement-modal-bodytext" id="employeeAnnouncementModalDescription"></div>

        <div class="mt-4 d-none" id="employeeAnnouncementModalImagesWrap">
          <h6 class="fw-semibold mb-3">Images</h6>
          <div class="employee-announcement-modal-gallery" id="employeeAnnouncementModalImages"></div>
        </div>

        <div class="mt-4 d-none" id="employeeAnnouncementModalFilesWrap">
          <h6 class="fw-semibold mb-3">Attachments</h6>
          <div class="employee-announcement-file-list" id="employeeAnnouncementModalFiles"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.employeeAnnouncementConfig = {
  defaults: {
    dateFrom: @json($announcementMonthStart),
    dateTo: @json($announcementMonthEnd)
  },
  routes: {
    list: @json(route('employee_page.announcements.list')),
    show: @json(route('employee_page.announcements.show', ['id' => '__ID__']))
  }
};
</script>
<script src="{{ asset('js/employee_page/announcements/announcements.js') }}"></script>
@endpush
