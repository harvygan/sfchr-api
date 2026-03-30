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
@endphp

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">
@endpush

@section('content')
<div class="page-section" id="dashboard_page" role="tabpanel">
    <div class="dbx-dashboard" id="dbxDashboard">
        <div class="dbx-shell">

            <section class="dbx-hero dbx-hover-card">
                <div class="dbx-hero__glow dbx-hero__glow--one"></div>
                <div class="dbx-hero__glow dbx-hero__glow--two"></div>

                <div class="dbx-hero__top">
                    <div class="dbx-hero__intro">
                        <span class="dbx-hero__eyebrow">Human Resources Analytics Dashboard</span>
                        <h1 class="dbx-hero__title">Dashboard Overview</h1>
                        <p class="dbx-hero__desc">
                            Monitor employees, status, and gender distribution in one interactive view.
                        </p>
                    </div>

                </div>

                <div class="dbx-kpi-grid">
                    <article class="dbx-kpi dbx-kpi--employees dbx-hover-card">
                        <div class="dbx-kpi__icon"><i class="bi bi-people-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Total Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalEmployees }}">{{ number_format($totalEmployees) }}</strong>
                            <small class="dbx-kpi__meta">Overall workforce population</small>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--branches dbx-hover-card">
                        <div class="dbx-kpi__icon"><i class="bi bi-diagram-3-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Total Branches</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalBranches }}">{{ number_format($totalBranches) }}</strong>
                            <small class="dbx-kpi__meta">Organizational locations</small>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--departments dbx-hover-card">
                        <div class="dbx-kpi__icon"><i class="bi bi-building-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Total Departments</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalDepartments }}">{{ number_format($totalDepartments) }}</strong>
                            <small class="dbx-kpi__meta">Functional divisions</small>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--male dbx-hover-card">
                        <div class="dbx-kpi__icon"><i class="bi bi-person-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Male Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalMaleEmployees }}">{{ number_format($totalMaleEmployees) }}</strong>
                            <small class="dbx-kpi__meta">{{ $maleRate }}% of total workforce</small>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--female dbx-hover-card">
                        <div class="dbx-kpi__icon"><i class="bi bi-person-heart"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Female Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalFemaleEmployees }}">{{ number_format($totalFemaleEmployees) }}</strong>
                            <small class="dbx-kpi__meta">{{ $femaleRate }}% of total workforce</small>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--active dbx-hover-card">
                        <div class="dbx-kpi__icon"><i class="bi bi-check-circle-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Active Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalActiveEmployees }}">{{ number_format($totalActiveEmployees) }}</strong>
                            <small class="dbx-kpi__meta">{{ $activeRate }}% currently active</small>
                        </div>
                    </article>

                    <article class="dbx-kpi dbx-kpi--inactive dbx-hover-card">
                        <div class="dbx-kpi__icon"><i class="bi bi-x-circle-fill"></i></div>
                        <div class="dbx-kpi__body">
                            <span class="dbx-kpi__label">Inactive Employees</span>
                            <strong class="dbx-kpi__value dbx-counter" data-target="{{ $totalInactiveEmployees }}">{{ number_format($totalInactiveEmployees) }}</strong>
                            <small class="dbx-kpi__meta">{{ $inactiveRate }}% currently inactive</small>
                        </div>
                    </article>
                </div>
            </section>

            <section class="dbx-analytics-grid">
                <article class="dbx-panel dbx-hover-card">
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
                                <strong class="dbx-ring__value" data-value="{{ $activeRate }}">0%</strong>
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

                <article class="dbx-panel dbx-hover-card">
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
                                <strong class="dbx-ring__value" data-value="{{ $femaleRate }}">0%</strong>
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

                <article class="dbx-panel dbx-panel--insights dbx-hover-card">
                    <div class="dbx-panel__header">
                        <div>
                            <h3 class="dbx-panel__title">Quick Insights</h3>
                            <p class="dbx-panel__subtitle">Summary of current values.</p>
                        </div>
                    </div>

                    <div class="dbx-insight-list">
                        <div class="dbx-insight">
                            <div class="dbx-insight__top">
                                <span>Active Workforce</span>
                                <strong>{{ $activeRate }}%</strong>
                            </div>
                            <div class="dbx-progress">
                                <span class="dbx-progress__bar dbx-progress__bar--success" data-progress="{{ $activeRate }}"></span>
                            </div>
                        </div>

                        <div class="dbx-insight">
                            <div class="dbx-insight__top">
                                <span>Inactive Workforce</span>
                                <strong>{{ $inactiveRate }}%</strong>
                            </div>
                            <div class="dbx-progress">
                                <span class="dbx-progress__bar dbx-progress__bar--danger" data-progress="{{ $inactiveRate }}"></span>
                            </div>
                        </div>

                        <div class="dbx-insight">
                            <div class="dbx-insight__top">
                                <span>Male Representation</span>
                                <strong>{{ $maleRate }}%</strong>
                            </div>
                            <div class="dbx-progress">
                                <span class="dbx-progress__bar dbx-progress__bar--male" data-progress="{{ $maleRate }}"></span>
                            </div>
                        </div>

                        <div class="dbx-insight">
                            <div class="dbx-insight__top">
                                <span>Female Representation</span>
                                <strong>{{ $femaleRate }}%</strong>
                            </div>
                            <div class="dbx-progress">
                                <span class="dbx-progress__bar dbx-progress__bar--female" data-progress="{{ $femaleRate }}"></span>
                            </div>
                        </div>
                    </div>

                    <div class="dbx-mini-stats">
                        <div class="dbx-mini-stats__item">
                            <span>Branches</span>
                            <strong class="dbx-counter" data-target="{{ $totalBranches }}">{{ number_format($totalBranches) }}</strong>
                        </div>
                        <div class="dbx-mini-stats__item">
                            <span>Departments</span>
                            <strong class="dbx-counter" data-target="{{ $totalDepartments }}">{{ number_format($totalDepartments) }}</strong>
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