@extends('layouts.app')

@section('title', 'Late Record')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lateSearch{ width:260px; }
  #laterecord .card-header .btn{ height:38px; padding:0 14px; white-space:nowrap; display:inline-flex; align-items:center; gap:6px; }
  #laterecord .dataTables_wrapper,
  #laterecord .dataTables_scroll,
  #laterecord .dataTables_scrollBody{ width:100% !important; }
  #laterecord .dataTables_scrollBody{ overflow:visible !important; }
  #lateTable, #latePostedTable{ width:100% !important; margin:0 !important; }
  #lateTable th, #lateTable td, #latePostedTable th, #latePostedTable td{ white-space:nowrap; vertical-align:middle; }
  .late-filters{ background:#f8fafc; border:1px solid rgba(15,23,42,.08); border-radius:12px; padding:14px; margin-bottom:14px; }
  .late-filters .form-select, .late-filters .form-control{ height:38px; }
  .late-filters .form-label{ margin:0; font-size:.85rem; font-weight:600; color:#475569; }
  .late-num{ text-align:center; font-variant-numeric:tabular-nums; }
  .mini-btn{ width:30px; height:28px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:6px; font-size:12px; }
  #latePostModal .modal-content, #latePostedListModal .modal-content{ border:0; border-radius:16px; overflow:hidden; }
  #latePostModal .modal-header, #latePostedListModal .modal-header{ background:#f8fafc; border-bottom:1px solid #e9eef5; }
  #latePostModal .modal-footer, #latePostedListModal .modal-footer{ background:#f8fafc; border-top:1px solid #e9eef5; }
  #latePostEmployeeName, #latePostedEmployeeName{ word-break:break-word; }
  .post-mini-input{ width:100%; max-width:110px; height:32px; text-align:right; margin:0 auto; }
  .late-post-wrap table, .late-post-wrap td, .late-post-wrap th{ font-size:.95rem; }
  .late-post-wrap .nav-tabs .nav-link{ border-radius:8px 8px 0 0; }
  .late-post-wrap .summary-table td, .late-post-wrap .summary-table th{ padding:.45rem .6rem; text-align:center; }
  .late-post-wrap .summary-table td.label-cell, .late-post-wrap .summary-table th.label-cell{ text-align:left; width:110px; }
  .late-post-total{ font-weight:700; }
  .post-form-actions .form-select, .post-form-actions .form-control{ height:38px; }
  .post-value-cell{ background:#fff; }
  .posted-delete-btn{ width:28px; height:28px; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:6px; }
</style>
@endpush

@section('content')
<div class="page-section" id="laterecord" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Evaluated Late Record</h5>
        <small class="text-muted">Monitor late counts from Evaluated DTR after schedule and grace period rules.</small>
      </div>
      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lateSearch" class="form-control form-control-sm table-search" placeholder="Search...">
      </div>
    </div>

    <div class="card-body p-3">
      <div class="late-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="lateBranch">
              <option value="">All Branch</option>
              @foreach($branches as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="lateDepartment">
              <option value="">All Department</option>
              @foreach($departments as $r)
                <option value="{{ $r->id }}">{{ $r->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="lateMonth">
              @php
                $months = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
                $curM = (int) date('n');
                $curY = (int) date('Y');
              @endphp
              @foreach($months as $k => $v)
                <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="lateYear">
              @for($y = $curY; $y >= 2015; $y--)
                <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="lateCutoff">
              <option value="1" selected>15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th and 30th of the Month</option>
            </select>
          </div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="lateTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th width="120">Em ID</th>
              <th>Name</th>
              <th width="140" class="text-center">Evaluated Late</th>
              <th width="140" class="text-center"># post Late</th>
              <th width="160" class="text-center"># of Acc Late</th>
              <th width="110" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="latePostModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg late-post-wrap">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">Post Form</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-2" id="latePostEmployeeName">Employee</div>
        <ul class="nav nav-tabs mb-3" id="latePostTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active" id="late-salary-tab" data-bs-toggle="tab" data-bs-target="#lateSalaryPane" type="button" role="tab">Salary</button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="late-leave-tab" data-bs-toggle="tab" data-bs-target="#lateLeavePane" type="button" role="tab">Leave Credit</button>
          </li>
        </ul>

        <div class="tab-content">
          <div class="tab-pane fade show active" id="lateSalaryPane" role="tabpanel">
            <div class="table-responsive">
              <table class="table table-bordered summary-table mb-3">
                <thead>
                  <tr>
                    <th class="label-cell"></th>
                    <th>Late</th>
                    <th>Post</th>
                    <th>Salary</th>
                    <th>Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="label-cell">Day(s)</td>
                    <td id="lateSalaryLateDays">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryPostDays"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateDays"></td>
                    <td id="lateSalaryTotalDays">0.00</td>
                  </tr>
                  <tr>
                    <td class="label-cell">Hour(s)</td>
                    <td id="lateSalaryLateHours">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryPostHours"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateHours"></td>
                    <td id="lateSalaryTotalHours">0.00</td>
                  </tr>
                  <tr>
                    <td class="label-cell">Minute(s)</td>
                    <td id="lateSalaryLateMinutes">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryPostMinutes"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateSalaryRateMinutes"></td>
                    <td id="lateSalaryTotalMinutes">0.00</td>
                  </tr>
                  <tr>
                    <td colspan="4" class="text-end late-post-total">Total</td>
                    <td class="late-post-total" id="lateSalaryGrandTotal">0.00</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="row g-2 align-items-end post-form-actions">
              <div class="col-md-3">
                <label class="form-label">Post Period</label>
                <select class="form-select" id="lateSalaryPostMonth">
                  @foreach($months as $k => $v)
                    <option value="{{ $k }}" {{ $k === $curM ? 'selected' : '' }}>{{ $v }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">&nbsp;</label>
                <select class="form-select" id="lateSalaryPostYear">
                  @for($y = $curY; $y >= 2015; $y--)
                    <option value="{{ $y }}" {{ $y === $curY ? 'selected' : '' }}>{{ $y }}</option>
                  @endfor
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label">&nbsp;</label>
                <select class="form-select" id="lateSalaryPostCutoff">
                  <optgroup label="Regular Cut-Off">
                    <option value="1">15th of the Month</option>
                    <option value="2">30th of the Month</option>
                    <option value="3">15th and 30th of the Month</option>
                  </optgroup>
                  <optgroup label="Weekly">
                    <option value="4">1st Week</option>
                    <option value="5">2nd Week</option>
                    <option value="6">3rd Week</option>
                    <option value="7">4th Week</option>
                    <option value="8">5th Week</option>
                  </optgroup>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Deduction</label>
                <select class="form-select" id="lateSalaryDeductionType"></select>
              </div>
              <div class="col-md-2 d-grid">
                <button type="button" class="btn btn-success" id="btnLateSalaryPost">Post</button>
              </div>
            </div>
          </div>

          <div class="tab-pane fade" id="lateLeavePane" role="tabpanel">
            <div class="table-responsive">
              <table class="table table-bordered summary-table mb-3">
                <thead>
                  <tr>
                    <th>SL Rem: <span id="lateLeaveSlRem">0</span></th>
                    <th>VL Rem: <span id="lateLeaveVlRem">0</span></th>
                    <th colspan="2">Total Leave Remaining: <span id="lateLeaveTotalRem">0</span></th>
                  </tr>
                  <tr>
                    <th class="label-cell"></th>
                    <th>Late</th>
                    <th>SL Post</th>
                    <th>VL Post</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="label-cell">Day(s)</td>
                    <td id="lateLeaveLateDays">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveSlDays"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveVlDays"></td>
                  </tr>
                  <tr>
                    <td class="label-cell">Hour(s)</td>
                    <td id="lateLeaveLateHours">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveSlHours"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveVlHours"></td>
                  </tr>
                  <tr>
                    <td class="label-cell">Minute(s)</td>
                    <td id="lateLeaveLateMinutes">0</td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveSlMinutes"></td>
                    <td class="post-value-cell"><input type="number" min="0" step="any" class="form-control form-control-sm post-mini-input" id="lateLeaveVlMinutes"></td>
                  </tr>
                  <tr>
                    <td colspan="2" class="text-end late-post-total">Total</td>
                    <td class="late-post-total" id="lateLeaveSlTotal">0.000</td>
                    <td class="late-post-total" id="lateLeaveVlTotal">0.000</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="row g-2 align-items-end post-form-actions">
              <div class="col-md-4">
                <label class="form-label">Post Date</label>
                <input type="date" class="form-control" id="lateLeavePostDate">
              </div>
              <div class="col-md-2 d-grid">
                <button type="button" class="btn btn-success" id="btnLateLeavePost">Post</button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="latePostedListModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header px-4 py-3">
        <h5 class="modal-title fw-semibold mb-0">List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body px-4 py-3">
        <div class="fw-semibold mb-3" id="latePostedEmployeeName">Employee</div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 w-100" id="latePostedTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Period</th>
                <th width="150">No of Late</th>
                <th width="150">Remark</th>
                <th width="70" class="text-center"></th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.daily_time_record.late_record.index')),
        load: @json(route('transaction.daily_time_record.late_record.load')),
        deductions: @json(route('transaction.daily_time_record.late_record.deductions')),
        postForm: @json(route('transaction.daily_time_record.late_record.post_form')),
        postSalary: @json(route('transaction.daily_time_record.late_record.post_salary')),
        postLeave: @json(route('transaction.daily_time_record.late_record.post_leave')),
        postedList: @json(route('transaction.daily_time_record.late_record.posted_list')),
        postedDelete: @json(route('transaction.daily_time_record.late_record.posted_delete'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('transact late record view') ?? false),
        download: false,
        post: @json(auth()->user()?->can('transact late record post') ?? false),
        delete: @json(auth()->user()?->can('transact late record delete') ?? false)
    }
};
</script>
<script src="{{ asset('js/transaction/daily_time_record/late_record.js') }}"></script>
@endpush
