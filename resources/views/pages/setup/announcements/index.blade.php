@extends('layouts.app')

@section('title', 'Announcements')

@push('styles')
<style>
  .announcement-thumb-grid{display:flex;gap:6px;flex-wrap:wrap}
  .announcement-thumb-grid img{width:46px;height:46px;object-fit:cover;border-radius:10px;border:1px solid rgba(15,23,42,.1)}
  .announcement-file-chip{display:inline-flex;align-items:center;gap:6px;padding:8px 10px;border-radius:10px;border:1px solid rgba(15,23,42,.1);background:#f8fafc;font-size:.85rem;color:#334155;text-decoration:none}
</style>
@endpush

@section('content')
<div id="announcementManagementPage" class="page-section">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Announcements</h5>
        <small class="text-muted">Manage employee announcements and upload images or supporting files.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="announcementSearch" class="form-control form-control-sm table-search" placeholder="Search announcements..." style="width:260px;">
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnCreateAnnouncement">
          <i class="bi bi-megaphone me-1"></i> New Announcement
        </button>
      </div>
    </div>
    <div class="card-body p-3">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="announcementTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="230">Title</th>
              <th>Description</th>
              <th width="160" class="text-center">Attachments</th>
              <th width="140" class="text-center">Status</th>
              <th width="170">Posted</th>
              <th width="160" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="announcementModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="announcementForm" class="modal-content border-0 shadow-lg" enctype="multipart/form-data">
      @csrf
      <input type="hidden" name="id">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold"><i class="bi bi-megaphone-fill me-2 text-primary"></i><span id="announcementModalTitle">New Announcement</span></h5>
          <small class="text-muted">Post an update for employees with one or many images or files.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Title</label>
            <input type="text" class="form-control" name="title" required>
          </div>
          <div class="col-md-3">
            <label class="form-label">Date Posted</label>
            <input type="date" class="form-control" name="posted_at">
          </div>
          <div class="col-md-3">
            <label class="form-label">Status</label>
            <select class="form-select" name="is_active" required>
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Description</label>
            <textarea class="form-control" name="description" rows="7" required></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Attachments</label>
            <input type="file" class="form-control" name="attachments[]" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt" multiple>
            <small class="text-muted">You can upload one or multiple images or files. Uploading new attachments while editing replaces the old set.</small>
          </div>
          <div class="col-12 d-none" id="announcementExistingImagesWrap">
            <label class="form-label">Current Attachments</label>
            <div id="announcementExistingImages" class="announcement-thumb-grid"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> Save Announcement</button>
      </div>
    </form>
  </div>
</div>
@endsection

@section('scripts')
<script>
window.announcementRoutes = {
  load: @json(route('setup.announcements.load')),
  store: @json(route('setup.announcements.store')),
  update: @json(route('setup.announcements.update')),
  delete: @json(route('setup.announcements.delete')),
};
</script>
<script src="{{ asset('js/setup/announcements.js') }}"></script>
@endsection
