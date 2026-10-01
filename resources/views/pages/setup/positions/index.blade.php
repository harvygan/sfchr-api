@extends('layouts.app')

@section('title', 'Position')


@push('styles')
<style>
  /* Header buttons same height like Deduction/Branch */
  #position .card-header .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #positionSearch{ height: 38px; }
</style>
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush
@section('content')
<!-- =========================
     POSITION SECTION
========================== -->
<div id="position" class="page-section setup-core-pagination-page">

    <div class="card border-0 shadow-sm">
        <!-- Header (same style as Branch) -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Positions</h5>
                <small class="text-muted">Manage employee positions and roles</small>
            </div>

            <div class="d-flex align-items-center">
                <!-- Custom Search Input -->
                <input type="text" id="positionSearch" class="form-control form-control-sm me-2 table-search"
                       placeholder="Search positions..." style="width: 250px;">

                @can('create position')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openPositionModal()">
                    <i class="fas fa-plus me-1"></i> New Position
                </button>
                @endcan
            </div>
        </div>

        <!-- Table -->
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="PositionTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">#</th>
                            <th>Title</th>
                            <th width="140" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Data populated dynamically --}}
                    </tbody>
                </table>
            </div>
            <div class="dt-bottom-host" data-table-host="PositionTable" data-page-window="adjacent"></div>
        </div>
    </div>

</div>


<!-- =========================
     POSITION MODAL (same style as Branch)
========================== -->
<div class="modal fade" id="positionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
        <form id="positionForm" class="modal-content border-0 shadow-lg rounded-3">
            <input type="hidden" name="id">

            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-semibold">
                        <i class="fas fa-user-tie me-2 text-primary"></i>
                        <span id="positionModalTitle">Add Position</span>
                    </h5>
                    <small class="text-muted">Fill in the position details below</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body pt-4">
                <div class="mb-3">
                    <label class="form-label">Position Name</label>
                    <input type="text" class="form-control" name="title" placeholder="Enter position name" required>
                </div>
            </div>

            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>

                @can('create position')
                <button type="submit" class="btn btn-primary px-4" id="positionModalSubmit">
                    <i class="fas fa-save me-1"></i> Save Position
                </button>
                @endcan
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    window.positionRoutes = {
        load: "{{ route('setup.employee.load-position') }}",
        create: "{{ route('setup.positions.create-position') }}",
        update: "{{ route('setup.positions.update-position') }}",
        delete: "{{ route('setup.positions.delete-position') }}"
    };

    window.positionPermissions = {
        update: @can('update position') true @else false @endcan,
        delete: @can('delete position') true @else false @endcan
    };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/position.js') }}"></script>
@endsection
