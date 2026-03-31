@extends('layouts.app')

@section('title', 'Employee Dashboard')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee_dashboard.css') }}">
@endpush

@unlessrole('employee')
@endunlessrole

@hasrole('employee')
@section('content')
<div class="page-section" id="employee_dashboard_page" role="tabpanel">
    <div class="empdash-dashboard">
        <div class="empdash-container">
            <section class="empdash-hero">
                <div class="empdash-hero__content">
                    <span class="empdash-eyebrow">Employee Self-Service Overview</span>
                    <h1 class="empdash-title">Welcome back, {{ $employee->fname ?: $employee->full_name }}.</h1>
                    <p class="empdash-subtitle">
                        Track your current salary profile and late attendance summary in one view.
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

                <aside class="empdash-salary-card">
                    <span class="empdash-salary-card__label">Current Salary</span>
                    <strong class="empdash-salary">
                        {{ $salaryAmount > 0 ? 'PHP ' . number_format($salaryAmount, 2) : 'Not assigned' }}
                    </strong>
                    <span class="empdash-salary-card__meta">
                        {{ $salaryGradeCode ? 'Salary Grade ' . $salaryGradeCode : 'No active salary grade linked yet' }}
                    </span>
                </aside>
            </section>

            <section class="empdash-stats">
                <article class="empdash-card empdash-stat">
                    <div class="empdash-stat__top">
                        <span class="empdash-stat__label">Weekly Late</span>

                        <form method="GET" class="empdash-filter">
                            <input type="hidden" name="monthly_month" value="{{ $selectedMonthlyMonth }}">
                            <input type="hidden" name="yearly_year" value="{{ $selectedYear }}">
                            <label for="weekly_period" class="empdash-filter__label">Week</label>
                            <select
                                name="weekly_period"
                                id="weekly_period"
                                class="empdash-filter__select js-empdash-select2"
                                onchange="this.form.submit()"
                            >
                                @foreach ($availableWeeks as $week)
                                    <option value="{{ $week['value'] }}" @selected($week['value'] === $selectedWeeklyPeriod)>{{ $week['label'] }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <strong class="empdash-stat__value">{{ number_format($weeklyLateCount) }}</strong>
                    <span class="empdash-stat__meta">{{ $weekRangeLabel }}</span>
                    <span class="empdash-stat__submeta">{{ $weeklyLateMinutesLabel }}</span>
                </article>

                <article class="empdash-card empdash-stat">
                    <div class="empdash-stat__top">
                        <span class="empdash-stat__label">Monthly Late</span>

                        <form method="GET" class="empdash-filter">
                            <input type="hidden" name="weekly_period" value="{{ $selectedWeeklyPeriod }}">
                            <input type="hidden" name="yearly_year" value="{{ $selectedYear }}">
                            <label for="monthly_month" class="empdash-filter__label">Month</label>
                            <select
                                name="monthly_month"
                                id="monthly_month"
                                class="empdash-filter__select js-empdash-select2"
                                onchange="this.form.submit()"
                            >
                                @foreach ($availableMonths as $month)
                                    <option value="{{ $month['value'] }}" @selected((int) $month['value'] === (int) $selectedMonthlyMonth)>{{ $month['label'] }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <strong class="empdash-stat__value">{{ number_format($monthlyLateCount) }}</strong>
                    <span class="empdash-stat__meta">{{ $monthLabel }}</span>
                    <span class="empdash-stat__submeta">{{ $monthlyLateMinutesLabel }}</span>
                </article>

                <article class="empdash-card empdash-stat">
                    <div class="empdash-stat__top">
                        <span class="empdash-stat__label">Yearly Late</span>

                        <form method="GET" class="empdash-filter">
                            <input type="hidden" name="weekly_period" value="{{ $selectedWeeklyPeriod }}">
                            <input type="hidden" name="monthly_month" value="{{ $selectedMonthlyMonth }}">
                            <label for="yearly_year" class="empdash-filter__label">Year</label>
                            <select
                                name="yearly_year"
                                id="yearly_year"
                                class="empdash-filter__select js-empdash-select2"
                                onchange="this.form.submit()"
                            >
                                @foreach ($availableYears as $year)
                                    <option value="{{ $year }}" @selected((int) $year === (int) $selectedYear)>{{ $year }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>

                    <strong class="empdash-stat__value">{{ number_format($totalLateCount) }}</strong>
                    <span class="empdash-stat__meta">Filtered for {{ $selectedYear }}</span>
                    <span class="empdash-stat__submeta">{{ $totalLateMinutesLabel }}</span>
                </article>
            </section>

            <section class="empdash-grid">
                <article class="empdash-card">
                    <div class="empdash-card__header">
                        <div>
                            <h2 class="empdash-card__title">7-Day Late Trend</h2>
                            <p class="empdash-card__subtitle">Late attendance records based on evaluated daily attendance.</p>
                        </div>
                    </div>

                    <div class="empdash-chart-scroll">
                        <div class="empdash-chart" aria-label="Late attendance chart">
                            @foreach ($lateTrend as $point)
                                @php
                                    $height = $point['minutes'] > 0 && $maxTrendMinutes > 0
                                        ? max(10, (int) round(($point['minutes'] / $maxTrendMinutes) * 100))
                                        : 0;
                                @endphp
                                <div class="empdash-chart__item">
                                    <span class="empdash-chart__count">
                                        {{ $point['minutes'] > 0 ? $point['minutes_compact'] : '' }}
                                    </span>
                                    <div class="empdash-chart__bar-wrap">
                                        <span
                                            class="empdash-chart__bar{{ $point['minutes'] === 0 ? ' is-empty' : '' }}"
                                            style="height: {{ $height }}%;"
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

                <article class="empdash-card empdash-card--summary">
                    <div class="empdash-card__header">
                        <div>
                            <h2 class="empdash-card__title">Attendance Snapshot</h2>
                            <p class="empdash-card__subtitle">Quick context for your current dashboard totals.</p>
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
                            <strong>{{ $salaryAmount > 0 ? 'Active' : 'Pending setup' }}</strong>
                            <small>{{ $salaryAmount > 0 ? 'Current salary grade is assigned' : 'No salary grade linked yet' }}</small>
                        </div>
                    </div>
                </article>
            </section>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(function () {
        const $yearFilter = $('.js-empdash-select2');

        if ($yearFilter.length && $.fn.select2) {
            $yearFilter.select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                dropdownCssClass: 'empdash-select2-dropdown'
            });
        }
    });
</script>
@endpush
@endhasrole
