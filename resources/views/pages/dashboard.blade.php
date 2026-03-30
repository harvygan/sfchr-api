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
    $barMax = max($totalBranches, $totalDepartments, 1);

    $branchesBarRate = round(($totalBranches / $barMax) * 100, 1);
    $departmentsBarRate = round(($totalDepartments / $barMax) * 100, 1);
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
@endpush

@section('content')
<div class="page-section" id="dashboard_page" role="tabpanel">
    <div class="dbx-dashboard" id="dbxDashboard">
        <div class="dbx-shell">

            <section class="dbx-hero">
                <div class="dbx-hero__glow dbx-hero__glow--one"></div>
                <div class="dbx-hero__glow dbx-hero__glow--two"></div>

                <div class="dbx-hero__head">
                    <div class="dbx-hero__intro">
                        <span class="dbx-hero__eyebrow">HR Analytics Dashboard</span>
                        <h1 class="dbx-hero__title">Dashboard Overview</h1>
                        <p class="dbx-hero__desc">
                            Monitor employees, status, gender distribution, branches, and departments in one view.
                        </p>
                    </div>

                    <div class="dbx-hero__highlight">
                        <span class="dbx-hero__highlight-label">Total Employees</span>
                        <strong class="dbx-hero__highlight-value dbx-counter" data-target="{{ $totalEmployees }}">{{ number_format($totalEmployees) }}</strong>
                        <small class="dbx-hero__highlight-meta">{{ $activeRate }}% active employees</small>
                    </div>
                </div>

                <div class="dbx-kpi-grid">
                    <article class="dbx-kpi dbx-kpi--employees">
                        <div class="dbx-kpi__icon"><i class="bi bi-people-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Total Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalEmployees }}">{{ number_format($totalEmployees) }}</strong>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--branches">
                        <div class="dbx-kpi__icon"><i class="bi bi-diagram-3-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Branches</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalBranches }}">{{ number_format($totalBranches) }}</strong>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--departments">
                        <div class="dbx-kpi__icon"><i class="bi bi-building-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Departments</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalDepartments }}">{{ number_format($totalDepartments) }}</strong>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--male">
                        <div class="dbx-kpi__icon"><i class="bi bi-person-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Male Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalMaleEmployees }}">{{ number_format($totalMaleEmployees) }}</strong>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--female">
                        <div class="dbx-kpi__icon"><i class="bi bi-person-heart"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Female Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalFemaleEmployees }}">{{ number_format($totalFemaleEmployees) }}</strong>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--active">
                        <div class="dbx-kpi__icon"><i class="bi bi-check-circle-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Active Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalActiveEmployees }}">{{ number_format($totalActiveEmployees) }}</strong>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--inactive">
                        <div class="dbx-kpi__icon"><i class="bi bi-x-circle-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Inactive Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalInactiveEmployees }}">{{ number_format($totalInactiveEmployees) }}</strong>
                        </div>
                    </article>
                </div>
            </section>

            <section class="dbx-chart-grid">
                <article class="dbx-panel">
                    <div class="dbx-panel__header">
                        <div>
                            <h3 class="dbx-panel__title">Employee Status</h3>
                            <p class="dbx-panel__subtitle">Active and inactive employees.</p>
                        </div>
                    </div>

                    <div class="dbx-ring-wrap">
                        <div
                            class="dbx-ring"
                            data-percent="{{ $activeRate }}"
                            data-color-start="var(--dbx-success)"
                            data-color-end="var(--dbx-success-2)"
                        >
                            <div class="dbx-ring__inner">
                                <span class="dbx-ring__label">Active Rate</span>
                                <strong class="dbx-ring__value">{{ $activeRate }}%</strong>
                            </div>
                        </div>
                    </div>

                    <div class="dbx-legend">
                        <div class="dbx-legend__item">
                            <span class="dbx-dot dbx-dot--success"></span>
                            <span>Active</span>
                            <strong>{{ number_format($totalActiveEmployees) }}</strong>
                        </div>
                        <div class="dbx-legend__item">
                            <span class="dbx-dot dbx-dot--danger"></span>
                            <span>Inactive</span>
                            <strong>{{ number_format($totalInactiveEmployees) }}</strong>
                        </div>
                    </div>
                </article>

                <article class="dbx-panel">
                    <div class="dbx-panel__header">
                        <div>
                            <h3 class="dbx-panel__title">Gender Distribution</h3>
                            <p class="dbx-panel__subtitle">Male and female employees.</p>
                        </div>
                    </div>

                    <div class="dbx-ring-wrap">
                        <div
                            class="dbx-ring"
                            data-percent="{{ $femaleRate }}"
                            data-color-start="var(--dbx-female)"
                            data-color-end="var(--dbx-female-2)"
                        >
                            <div class="dbx-ring__inner">
                                <span class="dbx-ring__label">Female Rate</span>
                                <strong class="dbx-ring__value">{{ $femaleRate }}%</strong>
                            </div>
                        </div>
                    </div>

                    <div class="dbx-legend">
                        <div class="dbx-legend__item">
                            <span class="dbx-dot dbx-dot--male"></span>
                            <span>Male</span>
                            <strong>{{ number_format($totalMaleEmployees) }}</strong>
                        </div>
                        <div class="dbx-legend__item">
                            <span class="dbx-dot dbx-dot--female"></span>
                            <span>Female</span>
                            <strong>{{ number_format($totalFemaleEmployees) }}</strong>
                        </div>
                    </div>
                </article>

                <article class="dbx-panel">
                    <div class="dbx-panel__header">
                        <div>
                            <h3 class="dbx-panel__title">Organization Overview</h3>
                            <p class="dbx-panel__subtitle">Departments and branches comparison.</p>
                        </div>
                    </div>

                    <div class="dbx-bars">
                        <div class="dbx-bar-card">
                            <div class="dbx-bar-card__top">
                                <span>Branches</span>
                                <strong>{{ number_format($totalBranches) }}</strong>
                            </div>
                            <div class="dbx-bar">
                                <span class="dbx-bar__fill dbx-bar__fill--branches" data-width="{{ $branchesBarRate }}"></span>
                            </div>
                        </div>

                        <div class="dbx-bar-card">
                            <div class="dbx-bar-card__top">
                                <span>Departments</span>
                                <strong>{{ number_format($totalDepartments) }}</strong>
                            </div>
                            <div class="dbx-bar">
                                <span class="dbx-bar__fill dbx-bar__fill--departments" data-width="{{ $departmentsBarRate }}"></span>
                            </div>
                        </div>
                    </div>

                    <div class="dbx-org-summary">
                        <div class="dbx-org-summary__item">
                            <span>Branches</span>
                            <strong>{{ number_format($totalBranches) }}</strong>
                        </div>
                        <div class="dbx-org-summary__item">
                            <span>Departments</span>
                            <strong>{{ number_format($totalDepartments) }}</strong>
                        </div>
                    </div>
                </article>
            </section>

        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/dashboard.js') }}"></script>
@endpush