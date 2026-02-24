@extends('layouts.app')

@section('title', 'Adjustment Benefit')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
    <div class="tab-pane fade show active" id="adjustment_benefit" role="tabpanel">

        {{-- HEADER --}}
        <div class="payslip-header mb-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="fw-bold mb-1">Adjustment Benefit</h4>
                    <small class="text-muted">Filter by month period, then view or add new benefit adjustments.</small>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary fw-semibold" id="btnView" type="button">
                        <i class="bi bi-search"></i> View
                    </button>
                    <button type="button" class="btn btn-success fw-semibold" id="btnAddNew">
                        <i class="bi bi-plus-circle"></i> Add New
                    </button>
                </div>
            </div>
        </div>

        {{-- FILTER BAR --}}
        <div class="card shadow-sm filter-card mb-3">
            <div class="card-body ab-controls">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-2 col-md-3">
                        <label class="form-label fw-semibold mb-1">Month Period</label>
                    </div>
                    <div class="col-lg-2 col-md-3">
                        <select class="form-select" id="filterMonth">
                            @foreach(range(1,12) as $m)
                                <option value="{{ str_pad($m,2,'0',STR_PAD_LEFT) }}" {{ $m == date('n') ? 'selected' : '' }}>
                                    {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-3">
                        <select class="form-select" id="filterYear">
                            @for($y = date('Y'); $y >= date('Y')-10; $y--)
                                <option value="{{ $y }}" {{ $y==date('Y')?'selected':'' }}>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-4">
                        <select class="form-select" id="filterPeriod">
                            <option value="1">1st of the Month</option>
                            <option value="15" selected>15th of the Month</option>
                            <option value="30">End of the Month</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        {{-- TABLE --}}
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100" id="benefitTable">
                        <thead class="table-light">
                        <tr>
                            <th>No.</th>
                            <th>Name</th>
                            <th class="text-end">Amount</th>
                            <th>Benefit</th>
                            <th>Month</th>
                            <th>Year</th>
                            <th>Period</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
@endsection

@push('scripts')
    <script>
        $(document).ready(function () {

            const money = v => {
                const n = Number(String(v ?? 0).replace(/,/g,''));
                return isNaN(n) ? '0.00' : n.toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});
            };

            const benefitTable = $('#benefitTable').DataTable({
                processing: true,
                paging: true,
                searching: true,
                ordering: false,
                scrollX: true,
                columnDefs: [
                    { targets: 2, className: 'text-end', render: d => money(d) }
                ]
            });

            function loadBenefits(){
                $.ajax({
                    url: '{{ route("transaction.employee.adjustment_benefits.list") }}',
                    method: 'GET',
                    data: {
                        month: $('#filterMonth').val(),
                        year: $('#filterYear').val(),
                        period: $('#filterPeriod').val()
                    },
                    success: function(res){
                        renderBenefits(res.data ?? []);
                    },
                    error: function(){
                        renderBenefits([]);
                    }
                });
            }

            function renderBenefits(rows){
                benefitTable.clear();
                rows.forEach((r,i)=>{
                    benefitTable.row.add([
                        i+1,
                        r.employee_name ?? '',
                        r.amount ?? 0,
                        r.benefit ?? '',
                        r.month ?? '',
                        r.year ?? '',
                        r.period ?? '',
                        '' // future action buttons
                    ]);
                });
                benefitTable.draw();
            }

            $('#btnView').click(loadBenefits);

            // initial load
            loadBenefits();

        });
    </script>
@endpush
