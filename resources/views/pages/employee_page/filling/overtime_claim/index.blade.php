@extends('layouts.app')

@section('title', 'Overtime Claim')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimeclaim.css') }}">

@endpush

@section('content')
<div class="page-section" id="employeeOTClaim" role="tabpanel">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Overtime Claim</h5>
        <small class="text-muted">Manage employee overtime claims.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="ocSearch" class="form-control form-control-sm table-search" placeholder="Search overtime claim...">

        <button type="button" class="btn btn-primary btn-sm px-3" onclick="openOTClaimModal()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Filing Date</label>
            <input type="date" class="form-control" id="dateFrom" value="{{ now()->format('Y-m-d') }}">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="ocTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="130">Filing Date</th>
                <th width="220">Inclusive Date</th>
                <th>Target</th>
                <th>Accomplishment</th>
                <th width="160" class="text-end">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

</div>

{{-- OVERTIME CLAIM MODAL --}}
<div class="modal fade" id="ocModal" tabindex="-1" aria-labelledby="ocModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <form id="ocForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="oc_id">

      <div class="modal-header">
        <div class="oc-modal-title">
          <div class="oc-modal-title-icon">
            <i class="bi bi-receipt"></i>
          </div>
          <div>
            <h4 class="modal-title fw-semibold mb-0" id="ocModalLabel">Overtime Claim</h4>
            <small>Create or update an overtime claim.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="oc-layout">

          {{-- LEFT SIDE --}}
          <div class="oc-stack">
            <div class="oc-card">
              <div class="oc-card-head">
                <div class="oc-card-head-icon">
                  <i class="bi bi-person-badge"></i>
                </div>
                <div>
                  <h6>Basic Information</h6>
                  <small>Employee and filing details</small>
                </div>
              </div>

              <div class="oc-card-body">
                <div class="row g-3">
                  <div class="col-lg-5">
                    <label class="form-label">Filing Date</label>
                    <div class="input-group">
                      <input type="date" class="form-control" name="filing_date" id="filing_date" value="{{ now()->format('Y-m-d') }}" required>
                      <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                    </div>
                  </div>

                  <div class="col-lg-7">
                    <label class="form-label">Name</label>
                    <input type="text"
                           class="form-control"
                           name="employee_name"
                           id="employee_name"
                           value="{{ auth()->user()->name ?? '' }}"
                           readonly>
                  </div>
                </div>
              </div>
            </div>

            <div class="oc-card">
              <div class="oc-card-head">
                <div class="oc-card-head-icon">
                  <i class="bi bi-calendar-range"></i>
                </div>
                <div>
                  <h6>Covered Dates</h6>
                  <small>Date range included in the overtime claim</small>
                </div>
              </div>

              <div class="oc-card-body">
                <div class="oc-inline-note">
                  <span class="oc-pill">Inclusive period</span>
                  <span class="oc-note">Set the exact date range being claimed</span>
                </div>

                <div class="oc-date-grid">
                  <div>
                    <label class="form-label">Date From</label>
                    <div class="input-group">
                      <input type="date" class="form-control" name="inclusive_from" id="inclusive_from" value="{{ now()->format('Y-m-d') }}" required>
                      <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                    </div>
                  </div>

                  <div>
                    <label class="form-label">Date To</label>
                    <div class="input-group">
                      <input type="date" class="form-control" name="inclusive_to" id="inclusive_to" value="{{ now()->format('Y-m-d') }}" required>
                      <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          {{-- RIGHT SIDE --}}
          <div class="oc-stack">
            <div class="oc-card">
              <div class="oc-card-head">
                <div class="oc-card-head-icon">
                  <i class="bi bi-bullseye"></i>
                </div>
                <div>
                  <h6>Claim Details</h6>
                  <small>Target output and actual accomplishment</small>
                </div>
              </div>

              <div class="oc-card-body">
                <div class="oc-info-box">
                  <label class="form-label">Target</label>
                  <textarea class="form-control" rows="4" name="target" id="target" placeholder="Enter target" required></textarea>
                </div>

                <div class="oc-info-box">
                  <label class="form-label">Accomplishment</label>
                  <textarea class="form-control" rows="5" name="accomplishment" id="accomplishment" placeholder="Enter accomplishment"></textarea>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Cancel
        </button>

        <button type="button" class="btn btn-light border modal-btn" id="btnNewOC">
          <i class="bi bi-arrow-clockwise"></i> Reset
        </button>

        <button type="submit" class="btn btn-primary modal-btn">
          <i class="bi bi-check2-circle"></i> Save Overtime Claim
        </button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
let ocTable = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.filling.overtime_claim.list'));
    const storeUrl = @json(route('employee_page.filling.overtime_claim.store'));
    const showUrl = @json(route('employee_page.filling.overtime_claim.show', ['id' => '__ID__']));
    const deleteUrl = @json(route('employee_page.filling.overtime_claim.delete', ['id' => '__ID__']));

    function escapeHtml(str){
        return String(str ?? '')
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'","&#039;");
    }

    ocTable = $('#ocTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom:
          "<'dt-scroll'tr>" +
          "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No overtime claim found.'
        },
        columnDefs: [
            { targets: [5], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    $('#ocSearch').on('keyup', function () {
        ocTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo').on('change', function () {
        loadOTClaims();
    });

    $('#btnNewOC').on('click', function(){
        resetOCForm();
        $('#target').focus();
    });

    $('#ocTable tbody').on('click', '.btn-edit-oc', function(){
        editOC($(this).data('id'));
    });

    $('#ocTable tbody').on('click', '.btn-delete-oc', function(){
        deleteOC($(this).data('id'));
    });

    $('#ocForm').on('submit', function(e){
        e.preventDefault();

        $.ajax({
            url: storeUrl,
            type: 'POST',
            data: $(this).serialize(),
            success: function(res){
                if(res.status || res.success){
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Overtime claim saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadOTClaims();
                    $('#ocModal').modal('hide');
                    resetOCForm();
                }else{
                    Swal.fire('Error', res.message || 'Failed to save overtime claim.', 'error');
                }
            },
            error: function(xhr){
                if(xhr.status === 422 && xhr.responseJSON?.errors){
                    const errs = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errs)[0];
                    Swal.fire('Validation Error', errs[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save overtime claim.', 'error');
            }
        });
    });

    loadOTClaims();

    function loadOTClaims() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                ocTable.clear();

                rows.forEach((row, index) => {
                    ocTable.row.add([
                        index + 1,
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml((row.inclusive_from ?? '') + (row.inclusive_to ? ' - ' + row.inclusive_to : '')),
                        escapeHtml(row.target ?? ''),
                        escapeHtml(row.accomplishment ?? ''),
                        renderActions(row)
                    ]);
                });

                ocTable.draw();
            },
            error: function () {
                ocTable.clear().draw();
                Swal.fire('Error', 'An error occurred while loading overtime claims.', 'error');
            }
        });
    }

    function renderActions(row){
        return `
          <div class="d-flex justify-content-end gap-1">
            <button type="button"
                    class="btn btn-sm btn-outline-warning oc-action-btn btn-edit-oc"
                    data-id="${row.id}"
                    title="Edit">
              <i class="bi bi-pencil-square"></i>
            </button>

            <button type="button"
                    class="btn btn-sm btn-outline-danger oc-action-btn btn-delete-oc"
                    data-id="${row.id}"
                    title="Delete">
              <i class="bi bi-x-lg"></i>
            </button>
          </div>
        `;
    }

    function editOC(id){
        $.ajax({
            url: showUrl.replace('__ID__', id),
            type: 'GET',
            success: function(res){
                const row = res?.data;
                if(!row){
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                $('#oc_id').val(row.id ?? '');
                $('#filing_date').val(row.filing_date ?? '');
                $('#inclusive_from').val(row.inclusive_from ?? '');
                $('#inclusive_to').val(row.inclusive_to ?? '');
                $('#target').val(row.target ?? '');
                $('#accomplishment').val(row.accomplishment ?? '');

                $('#ocModal').modal('show');
            },
            error: function(){
                Swal.fire('Error', 'Unable to load record.', 'error');
            }
        });
    }

    function deleteOC(id){
        Swal.fire({
            icon:'warning',
            title:'Delete record?',
            text:'This action cannot be undone.',
            showCancelButton:true,
            confirmButtonText:'Delete',
            cancelButtonText:'Cancel'
        }).then((result) => {
            if(!result.isConfirmed) return;

            $.ajax({
                url: deleteUrl.replace('__ID__', id),
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function(res){
                    if(res.status || res.success){
                        Swal.fire({
                            icon:'success',
                            title:res.message || 'Deleted successfully.',
                            timer:1200,
                            showConfirmButton:false
                        });
                        loadOTClaims();
                    }else{
                        Swal.fire('Error', res.message || 'Delete failed.', 'error');
                    }
                },
                error: function(xhr){
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    function resetOCForm(){
        $('#ocForm')[0].reset();
        $('#oc_id').val('');
        $('#filing_date').val(@json(now()->format('Y-m-d')));
        $('#inclusive_from').val(@json(now()->format('Y-m-d')));
        $('#inclusive_to').val(@json(now()->format('Y-m-d')));
    }

    window.openOTClaimModal = function(){
        resetOCForm();
        $('#ocModal').modal('show');
    };
});
</script>
@endpush