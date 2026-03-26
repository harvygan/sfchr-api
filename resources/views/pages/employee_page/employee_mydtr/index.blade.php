@extends('layouts.app')

@section('title', $pageTitle ?? 'My Daily Time Record')

@section('content')
<div class="container-fluid py-3">
    <div class="dtr-hero card border-0 shadow-sm mb-3">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <div class="dtr-eyebrow">Employee Self-Service</div>
                    <h3 class="mb-1">My Daily Time Record</h3>
                    <p class="mb-0 text-muted">Preview, print, and download your DTR in legacy payroll format.</p>
                </div>
                <div class="d-flex gap-2">
                    <span class="dtr-pill">C.S. Form 48</span>
                    <span class="dtr-pill dtr-pill-muted">PDF Ready</span>
                </div>
            </div>
        </div>
    </div>

    @can('employee_page.mydtr.view')
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body p-4">
            <form id="employee-mydtr-filter-form" class="row g-3 align-items-end">
                <div class="col-lg-3 col-md-4">
                    <label for="month" class="form-label fw-semibold">Month</label>
                    <select id="month" name="month" class="form-select" required>
                        @foreach (range(1, 12) as $month)
                            <option value="{{ $month }}" @selected($month === now()->month)>
                                {{ \Carbon\Carbon::create(now()->year, $month, 1)->format('F') }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-3 col-md-4">
                    <label for="year" class="form-label fw-semibold">Year</label>
                    <select id="year" name="year" class="form-select" required>
                        @foreach (range(now()->year, 2015) as $year)
                            <option value="{{ $year }}" @selected($year === now()->year)>{{ $year }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-3 col-md-4">
                    <label for="type" class="form-label fw-semibold">Period</label>
                    <select id="type" name="type" class="form-select">
                        <option value="1">15th</option>
                        <option value="2">30th</option>
                        <option value="3" selected>1 Month</option>
                    </select>
                </div>

                <div class="col-lg-3 col-md-12">
                    <div class="d-grid gap-2 d-md-flex">
                        <button type="submit" id="view-dtr-btn" class="btn btn-primary flex-fill">
                            <i class="bi bi-eye me-1"></i> View
                        </button>
                        <button type="button" id="print-dtr-btn" class="btn btn-outline-dark flex-fill" disabled>
                            <i class="bi bi-printer me-1"></i> Print
                        </button>
                        <button type="button" id="download-dtr-btn" class="btn btn-success flex-fill" disabled>
                            <i class="bi bi-download me-1"></i> PDF
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <div id="employee-mydtr-alert" class="alert alert-danger d-none"></div>

            <div id="employee-mydtr-preview" class="d-none">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="dtr-stat-card">
                            <div class="dtr-stat-label">Employee</div>
                            <div class="dtr-stat-value" id="employee-name"></div>
                            <div class="dtr-stat-meta" id="employee-meta"></div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="dtr-stat-card">
                            <div class="dtr-stat-label">Covered Period</div>
                            <div class="dtr-stat-value" id="period-label"></div>
                            <div class="dtr-stat-meta">Legacy payroll-aligned cutoff</div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="dtr-stat-card">
                            <div class="dtr-stat-label">Late / UT</div>
                            <div class="dtr-stat-value" id="summary-late">0 min</div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="dtr-stat-card">
                            <div class="dtr-stat-label">Overtime</div>
                            <div class="dtr-stat-value" id="summary-overtime">0 min</div>
                        </div>
                    </div>
                </div>

                <div class="dtr-form-shell">
                    <div class="dtr-form-preview">
                        <div class="text-center small">C.S. Form 48</div>
                        <div class="text-center fw-bold mb-2" style="font-size: 1rem;">DAILY TIME RECORD</div>

                        <div class="row mb-1">
                            <div class="col-md-12">
                                <div class="dtr-line-wrap">
                                    <span class="dtr-label">Name:</span>
                                    <span class="dtr-line-value" id="employee-name-form"></span>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-1">
                            <div class="col-md-12">
                                <div class="dtr-line-wrap">
                                    <span class="dtr-label">For the Month of:</span>
                                    <span class="dtr-line-value" id="period-label-form"></span>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-2">
                            <div class="col-md-12">
                                <div class="dtr-meta text-muted" id="employee-meta-form"></div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-2" id="employee-mydtr-table">
                                <thead class="table-light">
                                    <tr>
                                        <th rowspan="2" style="width: 55px;">Day</th>
                                        <th colspan="2">AM</th>
                                        <th colspan="2">PM</th>
                                        <th colspan="2">LATE/UNDERTIME</th>
                                        <th rowspan="2" style="width: 115px;">UNDERTIME HRS./MIN</th>
                                    </tr>
                                    <tr>
                                        <th style="width: 80px;">IN</th>
                                        <th style="width: 80px;">OUT</th>
                                        <th style="width: 80px;">IN</th>
                                        <th style="width: 80px;">OUT</th>
                                        <th style="width: 80px;">AM</th>
                                        <th style="width: 80px;">OUT</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted">No data loaded.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="dtr-certification mt-3">
                            <p class="mb-3 text-center">
                                I CERTIFY on my honor that the above is true and correct report of the hours of work performed,
                                record of which was made daily at the time of arrival and departure from office.
                            </p>

                            <div class="row mt-4">
                                <div class="col-md-6 text-center">
                                    <div class="border-top pt-1 mx-4">Employee Signature</div>
                                </div>
                                <div class="col-md-6 text-center">
                                    <div class="border-top pt-1 mx-4">Immediate Supervisor</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        .dtr-hero {
            background:
                radial-gradient(circle at top right, rgba(13, 110, 253, 0.10), transparent 30%),
                linear-gradient(135deg, #ffffff 0%, #f7fbff 100%);
        }

        .dtr-eyebrow {
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #0d6efd;
            margin-bottom: 0.35rem;
        }

        .dtr-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.45rem 0.8rem;
            border-radius: 999px;
            background: #0d6efd;
            color: #fff;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .dtr-pill-muted {
            background: #e9f2ff;
            color: #0d6efd;
        }

        .dtr-stat-card {
            height: 100%;
            padding: 1rem;
            border: 1px solid #e7eef8;
            border-radius: 14px;
            background: linear-gradient(180deg, #ffffff 0%, #fafcff 100%);
        }

        .dtr-stat-label {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #6c757d;
            margin-bottom: 0.35rem;
            font-weight: 700;
        }

        .dtr-stat-value {
            font-size: 0.95rem;
            font-weight: 700;
            color: #1f2937;
            line-height: 1.2;
        }

        .dtr-stat-meta {
            font-size: 0.72rem;
            color: #6c757d;
            margin-top: 0.3rem;
            line-height: 1.25;
        }

        .dtr-form-shell {
            padding: 1rem;
            border-radius: 18px;
            background:
                linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
            border: 1px solid #e7eef8;
        }

        .dtr-form-preview {
            max-width: 900px;
            margin: 0 auto;
            color: #111;
            font-size: 0.78rem;
        }

        .dtr-line-wrap {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .dtr-label {
            min-width: 120px;
            font-weight: 600;
            font-size: 0.78rem;
        }

        .dtr-line-value {
            flex: 1;
            border-bottom: 1px solid #111;
            min-height: 20px;
            padding: 1px 4px;
            font-size: 0.78rem;
        }

        .dtr-meta {
            font-size: 0.72rem;
        }

        .dtr-certification {
            font-size: 0.7rem;
            line-height: 1.35;
        }

        #employee-mydtr-table {
            border-collapse: collapse;
            background: #fff;
        }

        #employee-mydtr-table th,
        #employee-mydtr-table td {
            font-size: 0.74rem;
            text-align: center;
            vertical-align: middle;
            border: 1px solid #7a7a7a;
            padding: 3px 4px;
            font-weight: 400;
            line-height: 1.1;
        }

        #employee-mydtr-table thead th {
            background: #fff;
            font-weight: 600;
            padding: 4px 3px;
        }
    </style>
    @else
    <div class="alert alert-danger">You do not have permission to access this page.</div>
    @endcan
</div>
@endsection

@push('scripts')
<script>
    window.employeeMyDtrConfig = {
        previewUrl: "{{ route('employee_page.employee_mydtr.preview') }}",
        downloadUrl: "{{ route('employee_page.employee_mydtr.download') }}",
        csrfToken: "{{ csrf_token() }}"
    };
</script>
<script src="{{ asset('js/employee_page/employee_mydtr/employee_mydtr.js') }}"></script>
@endpush
