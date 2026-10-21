@extends('layouts.app')

@section('title', 'Employee Dashboard')

@php
    $salaryAssigned = $salaryAmount > 0;
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee_dashboard.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee_dashboard.css')) }}">
@endpush

@section('content')
<div class="page-section" id="employee_dashboard_page" role="tabpanel">
    <div class="empdash-dashboard" id="empdashDashboard">
        <div class="empdash-container">

            <section class="empdash-hero empdash-hover-card">
                <div class="empdash-hero__content">
                    <span class="empdash-eyebrow">Employee Self-Service Overview</span>
                    <h1 class="empdash-title">Welcome back, {{ $employee->fname ?: $employee->full_name }}.</h1>
                    <p class="empdash-subtitle">
                        Track your salary profile and late attendance summary in one dashboard.
                    </p>

                    <div class="empdash-meta">
                        @if($employee->position?->title)
                            <span><i class="bi bi-briefcase"></i>{{ $employee->position->title }}</span>
                        @endif
                        @if($employee->department?->name)
                            <span><i class="bi bi-building"></i>{{ $employee->department->name }}</span>
                        @endif
                        @if($employee->branchDetail?->name)
                            <span><i class="bi bi-diagram-3"></i>{{ $employee->branchDetail->name }}</span>
                        @endif
                    </div>
                </div>

                <aside class="empdash-salary-card empdash-hover-card">
                    <div class="empdash-salary-card__heading">
                        <span class="empdash-salary-card__label">Current Salary</span>
                        <button
                            class="empdash-salary-toggle"
                            type="button"
                            id="empdashSalaryToggle"
                            aria-label="Show salary details"
                            aria-pressed="false"
                            title="Show salary details"
                        >
                            <i class="bi bi-eye-slash" aria-hidden="true"></i>
                        </button>
                    </div>
                    <strong
                        class="empdash-salary"
                        id="empdashSalaryAmount"
                        data-visible-value="{{ $salaryAssigned ? 'PHP ' . number_format($salaryAmount, 2) : 'Not assigned' }}"
                        data-hidden-value="{{ $salaryAssigned ? 'PHP ••••••' : 'Not assigned' }}"
                    >{{ $salaryAssigned ? 'PHP ••••••' : 'Not assigned' }}</strong>
                    <span
                        class="empdash-salary-card__meta"
                        id="empdashSalaryGrade"
                        data-visible-value="{{ $salaryGradeCode ? 'Salary Grade ' . $salaryGradeCode : 'No active salary grade linked yet' }}"
                        data-hidden-value="{{ $salaryGradeCode ? 'Salary Grade •••' : 'No active salary grade linked yet' }}"
                    >{{ $salaryGradeCode ? 'Salary Grade •••' : 'No active salary grade linked yet' }}</span>

                    <div class="empdash-salary-card__status">
                        <span class="empdash-status-pill {{ $salaryAssigned ? 'is-active' : 'is-pending' }}">
                            <i class="bi {{ $salaryAssigned ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' }}"></i>
                            {{ $salaryAssigned ? 'Active Salary Setup' : 'Pending Salary Setup' }}
                        </span>
                    </div>
                </aside>
            </section>

            <section class="empdash-stats">
                <article class="empdash-stat empdash-hover-card">
                    <div class="empdash-stat__top">
                        <div>
                            <span class="empdash-stat__label">Weekly Late</span>
                        </div>

                        <form method="GET" class="empdash-filter">
                            <input type="hidden" name="monthly_month" value="{{ $selectedMonthlyMonth }}">
                            <input type="hidden" name="yearly_year" value="{{ $selectedYear }}">
                            <label for="weekly_period" class="empdash-filter__label">Week</label>
                            <select
                                name="weekly_period"
                                id="weekly_period"
                                class="empdash-filter__select js-empdash-select2 js-empdash-submit"
                            >
                                @foreach ($availableWeeks as $week)
                                    <option value="{{ $week['value'] }}" @selected($week['value'] === $selectedWeeklyPeriod)>{{ $week['label'] }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <strong class="empdash-stat__value empdash-counter" data-target="{{ $weeklyLateCount }}">{{ number_format($weeklyLateCount) }}</strong>
                    <span class="empdash-stat__meta">{{ $weekRangeLabel }}</span>
                    <span class="empdash-stat__submeta">{{ $weeklyLateMinutesLabel }}</span>
                </article>

                <article class="empdash-stat empdash-hover-card">
                    <div class="empdash-stat__top">
                        <div>
                            <span class="empdash-stat__label">Monthly Late</span>
                        </div>

                        <form method="GET" class="empdash-filter">
                            <input type="hidden" name="weekly_period" value="{{ $selectedWeeklyPeriod }}">
                            <input type="hidden" name="yearly_year" value="{{ $selectedYear }}">
                            <label for="monthly_month" class="empdash-filter__label">Month</label>
                            <select
                                name="monthly_month"
                                id="monthly_month"
                                class="empdash-filter__select js-empdash-select2 js-empdash-submit"
                            >
                                @foreach ($availableMonths as $month)
                                    <option value="{{ $month['value'] }}" @selected((int) $month['value'] === (int) $selectedMonthlyMonth)>{{ $month['label'] }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <strong class="empdash-stat__value empdash-counter" data-target="{{ $monthlyLateCount }}">{{ number_format($monthlyLateCount) }}</strong>
                    <span class="empdash-stat__meta">{{ $monthLabel }}</span>
                    <span class="empdash-stat__submeta">{{ $monthlyLateMinutesLabel }}</span>
                </article>

                <article class="empdash-stat empdash-hover-card">
                    <div class="empdash-stat__top">
                        <div>
                            <span class="empdash-stat__label">Yearly Late</span>
                        </div>

                        <form method="GET" class="empdash-filter">
                            <input type="hidden" name="weekly_period" value="{{ $selectedWeeklyPeriod }}">
                            <input type="hidden" name="monthly_month" value="{{ $selectedMonthlyMonth }}">
                            <label for="yearly_year" class="empdash-filter__label">Year</label>
                            <select
                                name="yearly_year"
                                id="yearly_year"
                                class="empdash-filter__select js-empdash-select2 js-empdash-submit"
                            >
                                @foreach ($availableYears as $year)
                                    <option value="{{ $year }}" @selected((int) $year === (int) $selectedYear)>{{ $year }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <strong class="empdash-stat__value empdash-counter" data-target="{{ $totalLateCount }}">{{ number_format($totalLateCount) }}</strong>
                    <span class="empdash-stat__meta">Filtered for {{ $selectedYear }}</span>
                    <span class="empdash-stat__submeta">{{ $totalLateMinutesLabel }}</span>
                </article>
            </section>

            <section class="empdash-grid">
                <article class="empdash-card">
                    <div class="empdash-card__header d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="empdash-card__title">Latest Announcement</h2>
                            <p class="empdash-card__subtitle">Important update from the management.</p>
                        </div>
                        <a href="{{ route('employee_page.announcements.index') }}" class="btn btn-sm btn-outline-primary rounded-pill px-3">View History</a>
                    </div>

                    <div class="empdash-announcement-feed mt-3">
                        @if($latestAnnouncement)
                            <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
                                <div class="card-body p-4">
                                    <!-- Header -->
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <h3 class="h4 fw-bold mb-1 text-dark">{{ $latestAnnouncement->title }}</h3>
                                            <div class="text-muted small d-flex align-items-center gap-3">
                                                <span><i class="bi bi-calendar3 me-1"></i>{{ $latestAnnouncement->posted_at ? $latestAnnouncement->posted_at->format('M d, Y h:i A') : $latestAnnouncement->created_at->format('M d, Y h:i A') }}</span>
                                                <span><i class="bi bi-person-circle me-1"></i>{{ $latestAnnouncement->postedBy?->fullname ?? 'Admin' }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Description -->
                                    <div class="announcement-content mb-4 text-dark fs-6" style="line-height: 1.6;">
                                        {!! $latestAnnouncement->description !!}
                                    </div>

                                    <!-- Media (Images & Videos) -->
                                    @php
                                        $attachments = collect($latestAnnouncementAttachments ?? []);
                                        $images = $attachments->where('is_image', true);
                                        $videos = $attachments->filter(fn($item) => in_array($item['extension'], ['mp4', 'webm', 'ogg', 'mkv', 'mov']));
                                        $docs = $attachments->filter(fn($item) => !$images->contains($item) && !$videos->contains($item));
                                    @endphp

                                    @if($images->isNotEmpty() || $videos->isNotEmpty())
                                        <div class="announcement-media-grid mb-4">
                                            <div class="row g-2">
                                                @foreach($videos as $video)
                                                    <div class="col-12">
                                                        <div class="rounded-4 overflow-hidden border bg-black shadow-sm">
                                                            <video controls class="w-100" style="max-height: 450px;">
                                                                <source src="{{ $video['url'] }}" type="video/{{ $video['extension'] === 'mkv' ? 'x-matroska' : $video['extension'] }}">
                                                                Your browser does not support the video tag.
                                                            </video>
                                                            <div class="bg-dark p-2 px-3 text-white small d-flex justify-content-between align-items-center">
                                                                <span><i class="bi bi-play-circle me-2"></i>{{ $video['name'] }}</span>
                                                                <a href="{{ $video['url'] }}" download class="text-white opacity-75"><i class="bi bi-download"></i></a>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach

                                                @foreach($images as $image)
                                                    <div class="col-md-{{ $images->count() === 1 ? '12' : '6' }}">
                                                        <a href="{{ $image['url'] }}" target="_blank" class="d-block rounded-4 overflow-hidden border shadow-sm h-100">
                                                            <img src="{{ $image['url'] }}" class="img-fluid w-100 h-100 object-fit-cover" style="min-height: 200px; max-height: 500px;" alt="Announcement Image">
                                                        </a>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    <!-- Documents & Previews -->
                                    @if($docs->isNotEmpty())
                                        <div class="announcement-docs pt-3 border-top">
                                            <h4 class="fs-6 fw-bold mb-3 text-muted">Attached Documents</h4>
                                            
                                            <div class="announcement-docs-container">
                                                @foreach($docs as $doc)
                                                    @php
                                                        $absoluteUrl = url($doc['url']);
                                                        $isPdf = $doc['extension'] === 'pdf';
                                                        $isOffice = in_array($doc['extension'], ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx']);
                                                        $isLocal = str_contains(request()->getHost(), '127.0.0.1') || str_contains(request()->getHost(), 'localhost');
                                                    @endphp

                                                    @if($isPdf)
                                                        <div class="announcement-doc-preview mb-4">
                                                            <div class="d-flex justify-content-between align-items-center bg-light p-2 px-3 rounded-top border border-bottom-0">
                                                                <span class="small fw-bold text-dark">
                                                                    <i class="bi bi-file-pdf text-danger me-2"></i>
                                                                    {{ $doc['name'] }}
                                                                </span>
                                                                <a href="{{ $absoluteUrl }}" target="_blank" class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold">Open in New Tab</a>
                                                            </div>
                                                            <div class="rounded-bottom overflow-hidden border shadow-sm bg-white" style="height: 600px;">
                                                                <object data="{{ $absoluteUrl }}#toolbar=0&navpanes=0&scrollbar=1" type="application/pdf" width="100%" height="100%">
                                                                    <div class="p-5 text-center">
                                                                        <i class="bi bi-file-pdf text-muted mb-3" style="font-size: 3rem;"></i>
                                                                        <p class="text-muted">Unable to display PDF directly. <a href="{{ $absoluteUrl }}" target="_blank">Click here to view</a>.</p>
                                                                    </div>
                                                                </object>
                                                            </div>
                                                        </div>
                                                    @elseif($isOffice)
                                                        <div class="announcement-doc-preview mb-4">
                                                            <div class="d-flex justify-content-between align-items-center bg-light p-2 px-3 rounded-top border border-bottom-0">
                                                                <span class="small fw-bold text-dark">
                                                                    <i class="bi bi-file-earmark-text text-primary me-2"></i>
                                                                    {{ $doc['name'] }}
                                                                </span>
                                                                <a href="{{ $absoluteUrl }}" target="_blank" class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold">Download</a>
                                                            </div>
                                                            <div class="rounded-bottom overflow-hidden border shadow-sm bg-white d-flex align-items-center justify-content-center" style="height: {{ $isLocal ? '120px' : '600px' }};">
                                                                @if($isLocal)
                                                                    <div class="text-center p-4">
                                                                        <p class="text-muted small mb-0">
                                                                            <i class="bi bi-info-circle me-1"></i>
                                                                            Document previews for <strong>{{ strtoupper($doc['extension']) }}</strong> are only available when the system is online.
                                                                        </p>
                                                                        <a href="{{ $absoluteUrl }}" target="_blank" class="btn btn-sm btn-primary mt-2 rounded-pill px-3">Open Locally</a>
                                                                    </div>
                                                                @else
                                                                    <iframe src="https://docs.google.com/viewer?url={{ urlencode($absoluteUrl) }}&embedded=true" width="100%" height="100%" style="border: none;"></iframe>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    @else
                                                        <div class="mb-2">
                                                            <a href="{{ $absoluteUrl }}" target="_blank" class="btn btn-light border btn-sm d-inline-flex align-items-center rounded-pill px-3 py-2 w-auto">
                                                                <i class="bi bi-file-earmark me-2 text-primary"></i>
                                                                <span class="text-truncate" style="max-width: 250px;">{{ $doc['name'] }}</span>
                                                                <i class="bi bi-download ms-2 text-muted"></i>
                                                            </a>
                                                        </div>
                                                    @endif
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @else
                            <div class="text-center py-5 bg-white shadow-sm rounded-4 border">
                                <div class="mb-3 text-muted opacity-25">
                                    <i class="bi bi-megaphone" style="font-size: 3rem;"></i>
                                </div>
                                <h4 class="text-muted h6">No recent announcements</h4>
                            </div>
                        @endif
                    </div>
                </article>

                <article class="empdash-card empdash-card--summary empdash-hover-card">
                    <div class="empdash-card__header">
                        <div>
                            <h2 class="empdash-card__title">Attendance Snapshot</h2>
                            <p class="empdash-card__subtitle">Quick context for your current totals and setup.</p>
                        </div>
                    </div>

                    <div class="empdash-summary-list">
                        <div class="empdash-summary-item">
                            <span>This week</span>
                            <strong>{{ $weeklyLateCount }} record{{ $weeklyLateCount === 1 ? '' : 's' }}</strong>
                            <small>{{ $weeklyLateMinutesLabel }}</small>
                        </div>

                        <div class="empdash-summary-item">
                            <span>This month</span>
                            <strong>{{ $monthlyLateCount }} record{{ $monthlyLateCount === 1 ? '' : 's' }}</strong>
                            <small>{{ $monthlyLateMinutesLabel }}</small>
                        </div>

                        <div class="empdash-summary-item">
                            <span>{{ $selectedYear }} total</span>
                            <strong>{{ $totalLateCount }} record{{ $totalLateCount === 1 ? '' : 's' }}</strong>
                            <small>{{ $totalLateMinutesLabel }}</small>
                        </div>

                        <div class="empdash-summary-item">
                            <span>Salary status</span>
                            <strong>{{ $salaryAssigned ? 'Active' : 'Pending setup' }}</strong>
                            <small>{{ $salaryAssigned ? 'Current salary grade is assigned' : 'No salary grade linked yet' }}</small>
                        </div>
                    </div>
                </article>
            </section>

            <section class="empdash-trend-section mt-4">
                <article class="empdash-card empdash-hover-card">
                    <div class="empdash-card__header">
                        <div>
                            <h2 class="empdash-card__title">7-Day Late Trend</h2>
                            <p class="empdash-card__subtitle">Late attendance based on evaluated daily records.</p>
                        </div>
                    </div>

                    <div class="empdash-chart-scroll">
                        <div class="empdash-chart" aria-label="Late attendance chart">
                            @php
                                $trendMax = max(1, (int) collect($lateTrend ?? [])->max('minutes'));
                            @endphp

                            @foreach ($lateTrend as $point)
                                @php
                                    $height = $point['minutes'] > 0
                                        ? max(10, (int) round(($point['minutes'] / $trendMax) * 100))
                                        : 0;
                                @endphp
                                <div class="empdash-chart__item">
                                    <span class="empdash-chart__count">
                                        {{ $point['minutes'] > 0 ? $point['minutes_compact'] : '' }}
                                    </span>

                                    <div class="empdash-chart__bar-wrap">
                                        <span
                                            class="empdash-chart__bar{{ $point['minutes'] === 0 ? ' is-empty' : '' }}"
                                            data-height="{{ $height }}"
                                            data-delay="{{ $loop->index * 70 }}"
                                        ></span>
                                    </div>

                                    <span class="empdash-chart__label">{{ $point['label'] }}</span>
                                    <span class="empdash-chart__date">{{ $point['full_label'] }}</span>
                                    <span class="empdash-chart__minutes">{{ $point['status_label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </article>
            </section>
        </div>
    </div>
</div>

@if($popupMemo)
<div class="modal fade" id="employeeMemoPopupModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div>
                    <span class="badge {{ $popupMemo->severity === 'violation' ? 'text-bg-danger' : ($popupMemo->severity === 'warning' ? 'text-bg-warning' : 'text-bg-info') }} mb-2">
                        {{ ucfirst($popupMemo->severity) }} Memo
                    </span>
                    <h5 class="modal-title fw-semibold">{{ $popupMemo->title }}</h5>
                    <small class="text-muted">This memo requires your attention before you continue using the system.</small>
                </div>
            </div>
            <div class="modal-body pt-3">
                <p class="mb-3">{{ $popupMemo->description }}</p>
                <div class="alert alert-primary mb-0">
                    Required action: Please acknowledge this memo, then review it on your memo page and submit your response if needed.
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-primary" id="employeeMemoPopupAction">
                    <i class="bi bi-arrow-right-circle me-1"></i> Open Memo Page
                </button>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script src="{{ asset('js/employee_page/employee_dashboard/employee_dashboard.js') }}?v={{ filemtime(public_path('js/employee_page/employee_dashboard/employee_dashboard.js')) }}"></script>
@if($popupMemo)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalElement = document.getElementById('employeeMemoPopupModal');
    if (!modalElement) return;

    const modal = new bootstrap.Modal(modalElement, {
        backdrop: 'static',
        keyboard: false
    });

    modal.show();

    document.getElementById('employeeMemoPopupAction')?.addEventListener('click', function () {
        ajaxRequest({
            method: 'POST',
            url: @json(route('employee_page.memos.acknowledge')),
            data: { memo_id: @json($popupMemo->id) },
            successCallback: function () {
                window.location = @json(route('employee_page.memos.index'));
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to acknowledge memo.', 'error');
            }
        });
    });
});
</script>
@endif
@endpush
