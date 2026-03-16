@extends('layouts.app')

@section('title', 'Leave Credit Monthly')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
#lcmSearch{
    width:280px;
}

.lcm-num{
    text-align:right;
    font-variant-numeric:tabular-nums;
}
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit_monthly" role="tabpanel">

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Leave Credit Monthly</h5>
                <small class="text-muted">Monthly leave credits • Vacation Leave / Sick Leave</small>
            </div>

            <div class="d-flex align-items-center gap-2">
                <input
                    type="text"
                    id="lcmSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search..."
                >

                <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnRefresh" type="button">
                    <i class="bi bi-arrow-clockwise"></i> Refresh
                </button>

                <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
                    <i class="bi bi-download"></i> Download
                </button>
            </div>
        </div>

        <div class="card-body p-3">

            <div class="page-filters">
                <div class="row g-3 align-items-end">

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Department</label>

                        <select class="form-select" id="filterDepartment">
                            <option value="">All Department</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">
                                    {{ $department->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold mb-1">Monthly Period</label>

                        <div class="d-flex gap-2">
                            <select class="form-select" id="filterMonth" style="min-width:160px;">
                                <option value="">All Month</option>
                                <option value="1">January</option>
                                <option value="2">February</option>
                                <option value="3">March</option>
                                <option value="4">April</option>
                                <option value="5">May</option>
                                <option value="6">June</option>
                                <option value="7">July</option>
                                <option value="8">August</option>
                                <option value="9">September</option>
                                <option value="10">October</option>
                                <option value="11">November</option>
                                <option value="12">December</option>
                            </select>

                            @php
                                $currentYear = now()->year;
                            @endphp

                            <select class="form-select" id="filterYear" style="min-width:120px;">
                                <option value="">All Year</option>
                                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                                    <option value="{{ $year }}">
                                        {{ $year }}
                                    </option>
                                @endfor
                            </select>
                        </div>
                    </div>

                    <div class="col-lg-2 col-md-12">
                        <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="d-flex justify-content-lg-end"></div>
                    </div>

                </div>
            </div>

            <div class="table-responsive">
                <div class="table-scroll">
                    <table class="table table-hover align-middle mb-0 w-100" id="leaveCreditMonthlyTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="90">No.</th>
                                <th>Name</th>
                                <th width="220" class="text-end">Vacation Leave</th>
                                <th width="220" class="text-end">Sick Leave</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

    const toNum = (v) => {
        const n = Number(String(v ?? 0).replace(/,/g, ''));
        return isNaN(n) ? 0 : n;
    };

    const numFmt = (v) => {

    const n = toNum(v);

    if (n === 0) {
        return '0';
    }

    return n.toLocaleString(undefined, {
        minimumFractionDigits: 3,
        maximumFractionDigits: 3
    });

};

    const table = $('#leaveCreditMonthlyTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom:
            "<'dt-top row mb-2'l>" +
            "<'dt-scroll'rt>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
        columnDefs: [
            {
                targets: [2, 3],
                className: 'text-end lcm-num',
                render: d => numFmt(d)
            }
        ]
    });

    $('#lcmSearch').on('keyup', function () {
        table.search(this.value).draw();
    });

    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if ($.fn.select2) {
        $('#filterDepartment').select2({
            ...select2Config,
            placeholder: 'All Department',
            allowClear: true
        });

        $('#filterMonth').select2({
            ...select2Config,
            placeholder: 'All Month',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });

        $('#filterYear').select2({
            ...select2Config,
            placeholder: 'All Year',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });
    }

    loadMonthly();

    $('#filterDepartment, #filterMonth, #filterYear').on('change', loadMonthly);
    $('#btnRefresh').on('click', loadMonthly);

    $('#btnDownload').on('click', function () {
        window.location = "{{ route('report.LeaveCredit.monthly.download') }}?" + buildParams();
    });

    function buildParams() {
        return $.param({
            department_id: $('#filterDepartment').val(),
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
        });
    }

    function loadMonthly() {
        ajaxRequest({
            method: 'GET',
            url: "{{ route('report.LeaveCredit.monthly.list') }}",
            data: {
                department_id: $('#filterDepartment').val(),
                month: $('#filterMonth').val(),
                year: $('#filterYear').val(),
            },
            successCallback: function (res) {
                render(res.data || []);
            },
            errorCallback: function () {
                render([]);
            }
        });
    }

    function render(rows) {
        table.clear();

        rows.forEach((r, i) => {
            table.row.add([
                i + 1,
                r.employee_name ?? '',
                toNum(r.vacation_leave ?? 0),
                toNum(r.sick_leave ?? 0),
            ]);
        });

        table.draw();
    }

});
</script>
@endpush