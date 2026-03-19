@extends('layouts.app')

@section('title', 'Travel Order')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employeetable.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/travel.css') }}">
@endpush

@section('content')
<div class="page-section" id="employeeTravel" role="tabpanel">

  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Travel Order</h5>
        <small class="text-muted">Manage employee travel orders and work schedule entries.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="travelSearch" class="form-control form-control-sm table-search" placeholder="Search travel order...">

        <button type="button" class="btn btn-primary btn-sm px-3" onclick="openTravelModal()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="page-filters mb-3">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Filing Date From</label>
            <input type="date" class="form-control" id="dateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
          </div>
        </div>
      </div>

      <div class="table-wrap">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="travelTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Name</th>
                <th width="130">Filing Date</th>
                <th width="100" class="text-center">AM In</th>
                <th width="100" class="text-center">AM Out</th>
                <th width="100" class="text-center">PM In</th>
                <th width="100" class="text-center">PM Out</th>
                <th>Status</th>
                <th width="190" class="text-end">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

</div>

<div class="modal fade" id="travelModal" tabindex="-1" aria-labelledby="travelModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <form id="travelForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="travel_id">

      <div class="modal-header">
        <div class="travel-modal-title">
          <div class="travel-modal-title-icon">
            <i class="bi bi-airplane"></i>
          </div>
          <div>
            <h4 class="modal-title fw-semibold mb-0" id="travelModalLabel">Travel Order</h4>
            <small>Create or update a travel order record.</small>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="travel-layout">
          <div class="travel-stack">
            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-clock-history"></i>
                </div>
                <div>
                  <h6>Time Schedule</h6>
                  <small>Daily time entries reflected to DTR</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="travel-inline-note">
                  <span class="travel-pill">24-hour format</span>
                  <span class="travel-note">Entered time will reflect to your DTR</span>
                </div>

                <div class="travel-time-box">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">AM In</label>
                      <input type="time" class="form-control" name="am_in" id="am_in" value="08:00" required>
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">AM Out</label>
                      <input type="time" class="form-control" name="am_out" id="am_out" value="12:00" required>
                    </div>
                  </div>
                </div>

                <div class="travel-time-box">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">PM In</label>
                      <input type="time" class="form-control" name="pm_in" id="pm_in" value="13:00" required>
                    </div>

                    <div class="col-md-6">
                      <label class="form-label">PM Out</label>
                      <input type="time" class="form-control" name="pm_out" id="pm_out" value="17:00" required>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-person-check"></i>
                </div>
                <div>
                  <h6>Approval Routing</h6>
                  <small>Assign checkers and approvers</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="travel-approver-grid">
                  <div class="travel-input-block">
                    <label class="form-label">Checked By</label>
                    <div class="input-group">
                      <input type="hidden" name="checked_by_id" id="checked_by_id">
                      <input type="text" class="form-control" name="checked_by" id="checked_by" placeholder="Select employee..." readonly>
                      <button class="btn btn-outline-secondary" type="button" id="btnPickCheckedBy">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearCheckedBy">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                  </div>

                  <div class="travel-input-block">
                    <label class="form-label">Approved By</label>
                    <div class="input-group">
                      <input type="hidden" name="approved_by_id" id="approved_by_id">
                      <input type="text" class="form-control" name="approved_by" id="approved_by" placeholder="Select employee..." readonly>
                      <button class="btn btn-outline-secondary" type="button" id="btnPickApprovedBy">
                        <i class="bi bi-search"></i>
                      </button>
                      <button class="btn btn-outline-danger" type="button" id="btnClearApprovedBy">
                        <i class="bi bi-x-lg"></i>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="travel-stack">
            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-person-badge"></i>
                </div>
                <div>
                  <h6>Basic Information</h6>
                  <small>Employee and filing details</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="row g-3">
                  <div class="col-lg-4">
                    <label class="form-label">Date</label>
                    <input type="date" class="form-control" name="filing_date" id="filing_date" value="{{ now()->format('Y-m-d') }}" required>
                  </div>

                  <div class="col-lg-8">
                    <label class="form-label">Name</label>
                    <input type="text" class="form-control" name="employee_name" id="employee_name" value="{{ $employeeName }}" readonly>
                  </div>
                </div>
              </div>
            </div>

            <div class="travel-card">
              <div class="travel-card-head">
                <div class="travel-card-head-icon">
                  <i class="bi bi-file-earmark-text"></i>
                </div>
                <div>
                  <h6>Travel Details</h6>
                  <small>Purpose and travel date range</small>
                </div>
              </div>

              <div class="travel-card-body">
                <div class="row g-3">
                  <div class="col-12">
                    <label class="form-label">Purpose</label>
                    <textarea class="form-control" rows="3" name="purpose" id="purpose" placeholder="Enter purpose of travel" required></textarea>
                  </div>

                  <div class="col-12">
                    <div class="travel-date-grid">
                      <div>
                        <label class="form-label">Date From</label>
                        <input type="date" class="form-control" name="travel_from" id="travel_from" value="{{ now()->format('Y-m-d') }}" required>
                      </div>

                      <div>
                        <label class="form-label">Date To</label>
                        <input type="date" class="form-control" name="travel_to" id="travel_to" value="{{ now()->format('Y-m-d') }}" required>
                      </div>
                    </div>
                  </div>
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

        <button type="button" class="btn btn-light border modal-btn" id="btnNewTravel">
          <i class="bi bi-arrow-clockwise"></i> Reset
        </button>

        <button type="submit" class="btn btn-primary modal-btn" id="btnSaveTravel">
          <i class="bi bi-check2-circle"></i> Save Travel Order
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1" aria-labelledby="employeeModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0">
      <div class="modal-header">
        <div class="leave-modal-title">
          <div class="leave-modal-title-icon">
            <i class="bi bi-people"></i>
          </div>
          <div>
            <h5 class="modal-title fw-bold mb-0" id="employeeModalLabel">Select Employee</h5>
            <small class="text-muted">Choose employee for checked by / approved by</small>
          </div>
        </div>

        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div class="employee-modal-top">
          <div class="meta">
            <div class="fw-semibold">Employee List</div>
            <small>Search by code, name, designation, department, or branch.</small>
          </div>

          <div>
            <input type="text" id="employeeModalSearch" class="form-control form-control-sm table-search" placeholder="Search employee...">
          </div>
        </div>

        <div class="employee-table-wrap">
          <div class="table-responsive">
            <table class="table table-hover align-middle w-100 mb-0" id="employeeModalTable">
              <thead class="table-light">
                <tr>
                  <th width="70">No.</th>
                  <th width="140">Code</th>
                  <th>Name</th>
                  <th width="200">Designation</th>
                  <th width="240">Department</th>
                  <th width="200">Branch</th>
                  <th width="120" class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="itineraryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Travel Itinerary</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="itinerary_travel_order_id">

        <div class="d-flex justify-content-end mb-3">
          <button type="button" class="btn btn-success btn-sm" id="btnAddItineraryRow">
            <i class="bi bi-plus-lg"></i> Add
          </button>
        </div>

        <div class="table-responsive">
          <table class="table table-bordered align-middle text-center" id="itineraryTable">
            <thead>
              <tr>
                <th>Travel Date</th>
                <th>Place Visited</th>
                <th>Departure</th>
                <th>Arrival</th>
                <th>Means of Transportation</th>
                <th>Transportation</th>
                <th>Daily Allowance</th>
                <th>Total Amount</th>
                <th width="120">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="itineraryEntryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form id="itineraryEntryForm" class="modal-content">
      @csrf
      <input type="hidden" id="itinerary_id" name="itinerary_id">

      <div class="modal-header">
        <h5 class="modal-title">Travel Itinerary</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="mb-2">
          <label class="form-label">Travel Date</label>
          <input type="date" class="form-control" name="datetravel" id="datetravel" required>
        </div>

        <div class="mb-2">
          <label class="form-label">Place Visited</label>
          <input type="text" class="form-control" name="placevisit" id="placevisit" required>
        </div>

        <div class="mb-2">
          <label class="form-label">Departure</label>
          <input type="time" class="form-control" name="departime" id="departime">
        </div>

        <div class="mb-2">
          <label class="form-label">Arrival</label>
          <input type="time" class="form-control" name="arrivaltime" id="arrivaltime">
        </div>
 
        <div class="mb-2">
          <label class="form-label">Means of Transportation</label>
          <input type="text" class="form-control" name="meanstransport" id="meanstransport">
        </div>

        <div class="mb-2">
          <label class="form-label">Transportation</label>
          <input type="number" step="0.01" min="0" class="form-control" name="transportation" id="transportation">
        </div>

        <div class="mb-2">
          <label class="form-label">Daily Allowance</label>
          <input type="number" step="0.01" min="0" class="form-control" name="allowance" id="allowance">
        </div>

        <div class="mb-2">
          <label class="form-label">Total Amount</label>
          <input type="number" step="0.01" min="0" class="form-control" name="totalamnt" id="totalamnt">
        </div>
      </div>

      <div class="modal-footer">
        <button type="submit" class="btn btn-info">
          <i class="bi bi-save"></i> Save
        </button>
        <button type="button" class="btn btn-warning" data-bs-dismiss="modal">
          <i class="bi bi-x-circle"></i> Close
        </button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
let travelTable = null;
let employeeModalTable = null;
let employeeModalInstance = null;
let travelModalInstance = null;
let itineraryModalInstance = null;
let itineraryEntryModalInstance = null;
let pickerTarget = null;

$(document).ready(function () {
    const listUrl = @json(route('employee_page.filling.travel_order.list'));
    const storeUrl = @json(route('employee_page.filling.travel_order.store'));
    const showUrl = @json(route('employee_page.filling.travel_order.show', ['id' => '__ID__']));
    const deleteUrl = @json(route('employee_page.filling.travel_order.destroy', ['id' => '__ID__']));
    const employeeListUrl = @json(route('employee_page.filling.travel_order.employees'));

    const itineraryListUrl = @json(route('employee_page.filling.travel_order.itineraries', ['id' => '__ID__']));
    const itineraryStoreUrl = @json(route('employee_page.filling.travel_order.itineraries.store', ['id' => '__ID__']));
    const itineraryDeleteUrl = @json(route('employee_page.filling.travel_order.itineraries.destroy', ['id' => '__ID__', 'itineraryId' => '__ITEM__']));
    const printUrl = @json(route('employee_page.filling.travel_order.print', ['id' => '__ID__']));

    employeeModalInstance = new bootstrap.Modal(document.getElementById('employeeModal'));
    travelModalInstance = new bootstrap.Modal(document.getElementById('travelModal'));
    itineraryModalInstance = new bootstrap.Modal(document.getElementById('itineraryModal'));
    itineraryEntryModalInstance = new bootstrap.Modal(document.getElementById('itineraryEntryModal'));

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function formatDisplayTime(value) {
        if (!value) return '';

        const text = String(value).trim();
        const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);

        if (!match) {
            return text;
        }

        let hour = parseInt(match[1], 10);
        const minute = match[2];
        const suffix = hour >= 12 ? 'pm' : 'am';

        hour = hour % 12;
        if (hour === 0) {
            hour = 12;
        }

        return `${String(hour).padStart(2, '0')}:${minute} ${suffix}`;
    }

    function routeWithId(template, id) {
        return template.replace('__ID__', id);
    }

    function routeWithIds(template, id, itineraryId) {
        return template.replace('__ID__', id).replace('__ITEM__', itineraryId);
    }

    travelTable = $('#travelTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No travel order found.'
        },
        columnDefs: [
            { targets: [3, 4, 5, 6], className: 'text-center' },
            { targets: [8], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    employeeModalTable = $('#employeeModalTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ]
    });

    $('#travelSearch').on('keyup', function () {
        travelTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function () {
        employeeModalTable.search(this.value).draw();
    });

    $('#dateFrom, #dateTo').on('change', function () {
        loadTravelOrders();
    });

    $('#btnPickCheckedBy').on('click', function () {
        pickerTarget = 'checked_by';
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnPickApprovedBy').on('click', function () {
        pickerTarget = 'approved_by';
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnClearCheckedBy').on('click', function () {
        $('#checked_by_id').val('');
        $('#checked_by').val('');
    });

    $('#btnClearApprovedBy').on('click', function () {
        $('#approved_by_id').val('');
        $('#approved_by').val('');
    });

    $('#btnNewTravel').on('click', function () {
        resetTravelForm();
        $('#purpose').focus();
    });

    $('#btnAddItineraryRow').on('click', function () {
        resetItineraryEntryForm();
        $('#datetravel').val($('#travel_from').val() || @json(now()->format('Y-m-d')));
        itineraryEntryModalInstance.show();
    });

    $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');

        if (pickerTarget === 'checked_by') {
            $('#checked_by_id').val(id);
            $('#checked_by').val(name);
        }

        if (pickerTarget === 'approved_by') {
            $('#approved_by_id').val(id);
            $('#approved_by').val(name);
        }

        employeeModalInstance.hide();
    });

    $('#travelTable tbody').on('click', '.btn-edit-travel', function () {
        editTravel($(this).data('id'));
    });

    $('#travelTable tbody').on('click', '.btn-delete-travel', function () {
        deleteTravel($(this).data('id'));
    });

    $('#travelTable tbody').on('click', '.btn-itinerary-travel', function () {
        openItineraryModal($(this).data('id'));
    });

    $('#travelTable tbody').on('click', '.btn-print-travel', function () {
        const id = $(this).data('id');
        printTravelOrder(id);
    });

    $('#itineraryTable tbody').on('click', '.btn-delete-itinerary', function () {
        deleteItinerary($(this).data('travel-id'), $(this).data('id'));
    });

    $('#travelForm').on('submit', function (e) {
        e.preventDefault();

        $.ajax({
            url: storeUrl,
            type: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                if (res.status || res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Travel order saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadTravelOrders();
                    travelModalInstance.hide();
                    resetTravelForm();
                    return;
                }

                Swal.fire('Error', res.message || 'Failed to save travel order.', 'error');
            },
            error: function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save travel order.', 'error');
            }
        });
    });

    $('#itineraryEntryForm').on('submit', function (e) {
        e.preventDefault();

        const travelOrderId = $('#itinerary_travel_order_id').val();

        $.ajax({
            url: routeWithId(itineraryStoreUrl, travelOrderId),
            type: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                if (res.status || res.success) {
                    itineraryEntryModalInstance.hide();
                    resetItineraryEntryForm();
                    loadItineraries(travelOrderId);

                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Travel itinerary saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });
                    return;
                }

                Swal.fire('Error', res.message || 'Failed to save itinerary.', 'error');
            },
            error: function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save itinerary.', 'error');
            }
        });
    });

    loadTravelOrders();

    function printTravelOrder(id) {
        const url = routeWithId(printUrl, id);

        let iframe = document.getElementById('travelPrintFrame');

        if (!iframe) {
            iframe = document.createElement('iframe');
            iframe.id = 'travelPrintFrame';
            iframe.style.position = 'fixed';
            iframe.style.right = '0';
            iframe.style.bottom = '0';
            iframe.style.width = '0';
            iframe.style.height = '0';
            iframe.style.border = '0';
            iframe.style.visibility = 'hidden';
            document.body.appendChild(iframe);
        }

        iframe.onload = function () {
            try {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            } catch (e) {
                Swal.fire('Error', 'Unable to open print dialog.', 'error');
            }
        };

        iframe.src = url + '?t=' + new Date().getTime();
    }

    function loadTravelOrders() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                travelTable.clear();

                rows.forEach((row, index) => {
                    travelTable.row.add([
                        index + 1,
                        escapeHtml(row.employee_name ?? ''),
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(formatDisplayTime(row.am_in ?? '')),
                        escapeHtml(formatDisplayTime(row.am_out ?? '')),
                        escapeHtml(formatDisplayTime(row.pm_in ?? '')),
                        escapeHtml(formatDisplayTime(row.pm_out ?? '')),
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                travelTable.draw();
            },
            error: function () {
                travelTable.clear().draw();
                Swal.fire('Error', 'An error occurred while loading travel orders.', 'error');
            }
        });
    }

    function renderStatus(status) {
        const value = String(status ?? '').toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value.includes('disapproved')) {
            return '<span class="badge bg-danger">' + escapeHtml(status) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(status ?? 'Filling') + '</span>';
    }

    function renderActions(row) {
        const editable = !!row.editable;

        return `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm btn-outline-warning travel-action-btn btn-edit-travel ${editable ? '' : 'disabled'}"
                        data-id="${row.id}"
                        title="Edit"
                        ${editable ? '' : 'disabled'}>
                    <i class="bi bi-pencil-square"></i>
                </button>

                <button type="button"
                        class="btn btn-sm btn-outline-primary travel-action-btn btn-itinerary-travel ${editable ? '' : 'disabled'}"
                        data-id="${row.id}"
                        title="Travel Itinerary"
                        ${editable ? '' : 'disabled'}>
                    <i class="bi bi-airplane"></i>
                </button>

                <button type="button"
                        class="btn btn-sm btn-outline-danger travel-action-btn btn-delete-travel ${editable ? '' : 'disabled'}"
                        data-id="${row.id}"
                        title="Delete"
                        ${editable ? '' : 'disabled'}>
                    <i class="bi bi-x-lg"></i>
                </button>

                <button type="button"
                        class="btn btn-sm btn-outline-secondary travel-action-btn btn-print-travel"
                        data-id="${row.id}"
                        title="Print">
                    <i class="bi bi-printer"></i>
                </button>
            </div>
        `;
    }

    function loadEmployees() {
        $.ajax({
            url: employeeListUrl,
            type: 'GET',
            success: function (res) {
                renderEmployees(res.data || []);
            },
            error: function () {
                renderEmployees([]);
            }
        });
    }

    function renderEmployees(rows) {
        employeeModalTable.clear();

        rows.forEach((row, index) => {
            employeeModalTable.row.add([
                index + 1,
                escapeHtml(row.code ?? ''),
                escapeHtml(row.employee_name ?? ''),
                escapeHtml(row.designation ?? ''),
                escapeHtml(row.department_name ?? ''),
                escapeHtml(row.branch_name ?? ''),
                `<button type="button"
                         class="btn btn-primary btn-sm employee-pick-btn"
                         data-pick="1"
                         data-id="${row.id}"
                         data-name="${escapeHtml(row.employee_name ?? '')}">
                    <i class="bi bi-check2"></i> Select
                 </button>`
            ]);
        });

        employeeModalTable.draw();
    }

    function editTravel(id) {
        $.ajax({
            url: routeWithId(showUrl, id),
            type: 'GET',
            success: function (res) {
                const row = res?.data;

                if (!row) {
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                if (!row.editable) {
                    Swal.fire('Warning', 'This travel order can no longer be edited.', 'warning');
                    return;
                }

                $('#travel_id').val(row.id ?? '');
                $('#filing_date').val(row.filing_date ?? '');
                $('#purpose').val(row.purpose ?? '');
                $('#travel_from').val(row.travel_from ?? '');
                $('#travel_to').val(row.travel_to ?? '');
                $('#am_in').val((row.am_in ?? '').slice(0, 5));
                $('#am_out').val((row.am_out ?? '').slice(0, 5));
                $('#pm_in').val((row.pm_in ?? '').slice(0, 5));
                $('#pm_out').val((row.pm_out ?? '').slice(0, 5));
                $('#checked_by_id').val(row.checked_by_id ?? '');
                $('#checked_by').val(row.checked_by ?? '');
                $('#approved_by_id').val(row.approved_by_id ?? '');
                $('#approved_by').val(row.approved_by ?? '');

                travelModalInstance.show();
            },
            error: function () {
                Swal.fire('Error', 'Unable to load record.', 'error');
            }
        });
    }

    function deleteTravel(id) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete record?',
            text: 'This action cannot be undone.',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: routeWithId(deleteUrl, id),
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (res.status || res.success) {
                        Swal.fire({
                            icon: 'success',
                            title: res.message || 'Deleted successfully.',
                            timer: 1200,
                            showConfirmButton: false
                        });

                        loadTravelOrders();
                        return;
                    }

                    Swal.fire('Error', res.message || 'Delete failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    function openItineraryModal(id) {
        $('#itinerary_travel_order_id').val(id);
        loadItineraries(id);
        itineraryModalInstance.show();
    }

    function loadItineraries(id) {
        $.ajax({
            url: routeWithId(itineraryListUrl, id),
            type: 'GET',
            success: function (res) {
                let html = '';

                (res.data || []).forEach(function (row) {
                    html += `
                        <tr>
                            <td>${escapeHtml(row.datetravel ?? '')}</td>
                            <td>${escapeHtml(row.placevisit ?? '')}</td>
                            <td>${escapeHtml(formatDisplayTime(row.departime ?? ''))}</td>
                            <td>${escapeHtml(formatDisplayTime(row.arrivaltime ?? ''))}</td>
                            <td>${escapeHtml(row.meanstransport ?? '')}</td>
                            <td>${escapeHtml(row.transportation ?? '')}</td>
                            <td>${escapeHtml(row.allowance ?? '')}</td>
                            <td>${escapeHtml(row.totalamnt ?? '')}</td>
                            <td>
                                <button type="button"
                                        class="btn btn-sm btn-outline-danger btn-delete-itinerary"
                                        data-travel-id="${id}"
                                        data-id="${row.id}"
                                        title="Delete">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                    `;
                });

                if (!html) {
                    html = `
                        <tr>
                            <td colspan="9" class="text-center text-muted">No itinerary records found.</td>
                        </tr>
                    `;
                }

                $('#itineraryTable tbody').html(html);
            },
            error: function () {
                $('#itineraryTable tbody').html(`
                    <tr>
                        <td colspan="9" class="text-center text-danger">Failed to load itineraries.</td>
                    </tr>
                `);
            }
        });
    }

    function deleteItinerary(travelOrderId, itineraryId) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete itinerary?',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: routeWithIds(itineraryDeleteUrl, travelOrderId, itineraryId),
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (res.status || res.success) {
                        loadItineraries(travelOrderId);

                        Swal.fire({
                            icon: 'success',
                            title: res.message || 'Travel itinerary deleted successfully.',
                            timer: 1200,
                            showConfirmButton: false
                        });
                        return;
                    }

                    Swal.fire('Error', res.message || 'Delete failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    function resetTravelForm() {
        $('#travelForm')[0].reset();
        $('#travel_id').val('');
        $('#filing_date').val(@json(now()->format('Y-m-d')));
        $('#travel_from').val(@json(now()->format('Y-m-d')));
        $('#travel_to').val(@json(now()->format('Y-m-d')));
        $('#am_in').val('08:00');
        $('#am_out').val('12:00');
        $('#pm_in').val('13:00');
        $('#pm_out').val('17:00');
        $('#checked_by_id').val('');
        $('#checked_by').val('');
        $('#approved_by_id').val('');
        $('#approved_by').val('');
        $('#purpose').val('');
    }

    function resetItineraryEntryForm() {
        $('#itineraryEntryForm')[0].reset();
        $('#itinerary_id').val('');
        $('#departime').val('');
        $('#arrivaltime').val('');
    }

    window.openTravelModal = function () {
        resetTravelForm();
        travelModalInstance.show();
    };
});
</script>
@endpush