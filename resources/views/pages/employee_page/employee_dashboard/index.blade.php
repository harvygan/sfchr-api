@extends('layouts.app')

@section('title', 'Employee Dashboard')

@php
    $salaryAssigned = $salaryAmount > 0;
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee_dashboard.css') }}">
@endpush

@hasrole('employee')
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
                    <span class="empdash-salary-card__label">Current Salary</span>
                    <strong class="empdash-salary">
                        {{ $salaryAssigned ? 'PHP ' . number_format($salaryAmount, 2) : 'Not assigned' }}
                    </strong>
                    <span class="empdash-salary-card__meta">
                        {{ $salaryGradeCode ? 'Salary Grade ' . $salaryGradeCode : 'No active salary grade linked yet' }}
                    </span>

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
@endhasrole

@push('scripts')
<script src="{{ asset('js/employee_page/employee_dashboard/employee_dashboard.js') }}"></script>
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
