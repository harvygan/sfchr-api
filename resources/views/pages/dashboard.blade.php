@extends('layouts.app')

@section('title', 'Dashboard')

@php
    $totalEmployees = (int) ($totalEmployees ?? 0);
    $totalBranches = (int) ($totalBranches ?? 0);
    $totalDepartments = (int) ($totalDepartments ?? 0);
    $totalMaleEmployees = (int) ($totalMaleEmployees ?? 0);
    $totalFemaleEmployees = (int) ($totalFemaleEmployees ?? 0);
    $totalActiveEmployees = (int) ($totalActiveEmployees ?? 0);
    $totalInactiveEmployees = (int) ($totalInactiveEmployees ?? 0);

    $activeRate = $totalEmployees > 0 ? round(($totalActiveEmployees / $totalEmployees) * 100, 1) : 0;
    $inactiveRate = $totalEmployees > 0 ? round(($totalInactiveEmployees / $totalEmployees) * 100, 1) : 0;
    $maleRate = $totalEmployees > 0 ? round(($totalMaleEmployees / $totalEmployees) * 100, 1) : 0;
    $femaleRate = $totalEmployees > 0 ? round(($totalFemaleEmployees / $totalEmployees) * 100, 1) : 0;

    $employeesPerBranch = $totalBranches > 0 ? round($totalEmployees / $totalBranches, 1) : 0;
    $employeesPerDepartment = $totalDepartments > 0 ? round($totalEmployees / $totalDepartments, 1) : 0;
    $orgMax = max($totalBranches, $totalDepartments, 1);
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
@endpush

@section('content')
<div class="page-section" id="dashboard_page" role="tabpanel">
    <div
        class="dbx-dashboard"
        id="dbxDashboard"
        data-total-employees="{{ $totalEmployees }}"
        data-total-branches="{{ $totalBranches }}"
        data-total-departments="{{ $totalDepartments }}"
        data-total-male="{{ $totalMaleEmployees }}"
        data-total-female="{{ $totalFemaleEmployees }}"
        data-total-active="{{ $totalActiveEmployees }}"
        data-total-inactive="{{ $totalInactiveEmployees }}"
        data-rate-active="{{ $activeRate }}"
        data-rate-inactive="{{ $inactiveRate }}"
        data-rate-male="{{ $maleRate }}"
        data-rate-female="{{ $femaleRate }}"
    >
        <div class="dbx-shell">

            <section class="dbx-hero">
                <div class="dbx-glow dbx-glow--one"></div>
                <div class="dbx-glow dbx-glow--two"></div>

                <div class="dbx-hero__content">
                    <div class="dbx-hero__eyebrow">HR Analytics Dashboard</div>

                    <div class="dbx-hero__main">
                        <div class="dbx-hero__left">
                            <h1 class="dbx-hero__title">Dashboard Overview</h1>
                            <p class="dbx-hero__desc">
                                Monitor employees, status, gender distribution, branches, and departments in one view.
                            </p>

                            <div class="dbx-hero__stats">
                                <div class="dbx-hero-stat">
                                    <span class="dbx-hero-stat__label">Total Employees</span>
                                    <strong class="dbx-hero-stat__value dbx-counter" data-target="{{ $totalEmployees }}">{{ number_format($totalEmployees) }}</strong>
                                </div>

                                <div class="dbx-hero-stat">
                                    <span class="dbx-hero-stat__label">Active Rate</span>
                                    <strong class="dbx-hero-stat__value">{{ $activeRate }}%</strong>
                                </div>

                                <div class="dbx-hero-stat">
                                    <span class="dbx-hero-stat__label">Employees / Branch</span>
                                    <strong class="dbx-hero-stat__value">{{ $employeesPerBranch }}</strong>
                                </div>
                            </div>
                        </div>

                        <div class="dbx-hero__right">
                            <div class="dbx-spotlight">
                                <div class="dbx-spotlight__header">
                                    <span class="dbx-badge dbx-badge--light">Snapshot</span>
                                </div>

                                <div class="dbx-spotlight__grid">
                                    <div class="dbx-mini-card">
                                        <span class="dbx-mini-card__label">Branches</span>
                                        <strong class="dbx-counter" data-target="{{ $totalBranches }}">{{ number_format($totalBranches) }}</strong>
                                    </div>

                                    <div class="dbx-mini-card">
                                        <span class="dbx-mini-card__label">Departments</span>
                                        <strong class="dbx-counter" data-target="{{ $totalDepartments }}">{{ number_format($totalDepartments) }}</strong>
                                    </div>

                                    <div class="dbx-mini-card">
                                        <span class="dbx-mini-card__label">Male</span>
                                        <strong class="dbx-counter" data-target="{{ $totalMaleEmployees }}">{{ number_format($totalMaleEmployees) }}</strong>
                                    </div>

                                    <div class="dbx-mini-card">
                                        <span class="dbx-mini-card__label">Female</span>
                                        <strong class="dbx-counter" data-target="{{ $totalFemaleEmployees }}">{{ number_format($totalFemaleEmployees) }}</strong>
                                    </div>
                                </div>

                                <div class="dbx-meter">
                                    <div class="dbx-meter__top">
                                        <span>Workforce Activity</span>
                                        <strong>{{ $activeRate }}%</strong>
                                    </div>
                                    <div class="dbx-progress dbx-progress--hero">
                                        <span class="dbx-progress__bar" data-progress="{{ $activeRate }}"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="dbx-kpi-grid">
                <article class="dbx-kpi dbx-kpi--employees">
                    <div class="dbx-kpi__icon"><i class="bi bi-people-fill"></i></div>
                    <div class="dbx-kpi__body">
                        <span class="dbx-kpi__label">Total Employees</span>
                        <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalEmployees }}">{{ number_format($totalEmployees) }}</strong>
                        <small class="dbx-kpi__meta">Overall workforce population</small>
                    </div>
                </article>

                <article class="dbx-kpi dbx-kpi--branches">
                    <div class="dbx-kpi__icon"><i class="bi bi-diagram-3-fill"></i></div>
                    <div class="dbx-kpi__body">
                        <span class="dbx-kpi__label">Total Branches</span>
                        <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalBranches }}">{{ number_format($totalBranches) }}</strong>
                        <small class="dbx-kpi__meta">Organizational locations</small>
                    </div>
                </article>

                <article class="dbx-kpi dbx-kpi--departments">
                    <div class="dbx-kpi__icon"><i class="bi bi-building-fill"></i></div>
                    <div class="dbx-kpi__body">
                        <span class="dbx-kpi__label">Total Departments</span>
                        <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalDepartments }}">{{ number_format($totalDepartments) }}</strong>
                        <small class="dbx-kpi__meta">Functional divisions</small>
                    </div>
                </article>

                <article class="dbx-kpi dbx-kpi--male">
                    <div class="dbx-kpi__icon"><i class="bi bi-person-fill"></i></div>
                    <div class="dbx-kpi__body">
                        <span class="dbx-kpi__label">Male Employees</span>
                        <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalMaleEmployees }}">{{ number_format($totalMaleEmployees) }}</strong>
                        <small class="dbx-kpi__meta">{{ $maleRate }}% of workforce</small>
                    </div>
                </article>

                <article class="dbx-kpi dbx-kpi--female">
                    <div class="dbx-kpi__icon"><i class="bi bi-person-heart"></i></div>
                    <div class="dbx-kpi__body">
                        <span class="dbx-kpi__label">Female Employees</span>
                        <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalFemaleEmployees }}">{{ number_format($totalFemaleEmployees) }}</strong>
                        <small class="dbx-kpi__meta">{{ $femaleRate }}% of workforce</small>
                    </div>
                </article>

                <article class="dbx-kpi dbx-kpi--active">
                    <div class="dbx-kpi__icon"><i class="bi bi-check-circle-fill"></i></div>
                    <div class="dbx-kpi__body">
                        <span class="dbx-kpi__label">Active Employees</span>
                        <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalActiveEmployees }}">{{ number_format($totalActiveEmployees) }}</strong>
                        <small class="dbx-kpi__meta">{{ $activeRate }}% currently active</small>
                    </div>
                </article>

                <article class="dbx-kpi dbx-kpi--inactive">
                    <div class="dbx-kpi__icon"><i class="bi bi-x-circle-fill"></i></div>
                    <div class="dbx-kpi__body">
                        <span class="dbx-kpi__label">Inactive Employees</span>
                        <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalInactiveEmployees }}">{{ number_format($totalInactiveEmployees) }}</strong>
                        <small class="dbx-kpi__meta">{{ $inactiveRate }}% currently inactive</small>
                    </div>
                </article>
            </section>

            <section class="dbx-analytics-grid">
                <div class="dbx-analytics-main">
                    <article class="dbx-panel">
                        <div class="dbx-panel__header">
                            <div>
                                <h3 class="dbx-panel__title">Workforce Breakdown</h3>
                                <p class="dbx-panel__subtitle">Employee status and gender overview.</p>
                            </div>
                        </div>

                        <div class="dbx-ring-grid">
                            <div class="dbx-ring-card">
                                <div class="dbx-ring-card__top">
                                    <span class="dbx-ring-card__title">Employee Status</span>
                                    <strong>{{ $activeRate }}%</strong>
                                </div>

                                <div
                                    class="dbx-ring"
                                    data-percent="{{ $activeRate }}"
                                    data-color-start="var(--dbx-success)"
                                    data-color-end="var(--dbx-success-2)"
                                >
                                    <div class="dbx-ring__inner">
                                        <span class="dbx-ring__label">Active</span>
                                        <strong class="dbx-ring__value">{{ $activeRate }}%</strong>
                                    </div>
                                </div>

                                <div class="dbx-legend">
                                    <div class="dbx-legend__item">
                                        <span class="dbx-dot dbx-dot--success"></span>
                                        <span>Active: {{ number_format($totalActiveEmployees) }}</span>
                                    </div>
                                    <div class="dbx-legend__item">
                                        <span class="dbx-dot dbx-dot--danger"></span>
                                        <span>Inactive: {{ number_format($totalInactiveEmployees) }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="dbx-ring-card">
                                <div class="dbx-ring-card__top">
                                    <span class="dbx-ring-card__title">Gender Distribution</span>
                                    <strong>{{ $femaleRate }}%</strong>
                                </div>

                                <div
                                    class="dbx-ring"
                                    data-percent="{{ $femaleRate }}"
                                    data-color-start="var(--dbx-female)"
                                    data-color-end="var(--dbx-female-2)"
                                >
                                    <div class="dbx-ring__inner">
                                        <span class="dbx-ring__label">Female</span>
                                        <strong class="dbx-ring__value">{{ $femaleRate }}%</strong>
                                    </div>
                                </div>

                                <div class="dbx-legend">
                                    <div class="dbx-legend__item">
                                        <span class="dbx-dot dbx-dot--male"></span>
                                        <span>Male: {{ number_format($totalMaleEmployees) }}</span>
                                    </div>
                                    <div class="dbx-legend__item">
                                        <span class="dbx-dot dbx-dot--female"></span>
                                        <span>Female: {{ number_format($totalFemaleEmployees) }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>

                </div>

             
            </section>

        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/dashboard.js') }}"></script>
@endpush