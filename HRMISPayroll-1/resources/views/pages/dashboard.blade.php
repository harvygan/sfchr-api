@extends('layouts.app')

@section('title', 'Dashboard')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/dashboard-pro.css') }}">
@endpush

@section('content')
<div class="dbpro-container">
    <div class="dbpro-header">
        <h1 class="dbpro-title">Dashboard Overview</h1>
        <p class="dbpro-subtitle">Quick snapshot of key HR metrics</p>
    </div>

    <div class="dbpro-grid">
        <div class="dbpro-summary">
            <div class="dbpro-card">
                <div class="dbpro-metric">
                    <small class="text-muted">Total Employees</small>
                    <div class="dbpro-metric-value">{{ number_format($totalEmployees ?? 0) }}</div>
                </div>
                <div class="dbpro-icon"><i class="bi bi-people"></i></div>
            </div>

            <div class="dbpro-card">
                <div class="dbpro-metric">
                    <small class="text-muted">Total Branches</small>
                    <div class="dbpro-metric-value">{{ number_format($totalBranches ?? 0) }}</div>
                </div>
                <div class="dbpro-icon"><i class="bi bi-diagram-3"></i></div>
            </div>

            <div class="dbpro-card">
                <div class="dbpro-metric">
                    <small class="text-muted">Total Departments</small>
                    <div class="dbpro-metric-value">{{ number_format($totalDepartments ?? 0) }}</div>
                </div>
                <div class="dbpro-icon"><i class="bi bi-building"></i></div>
            </div>

            <div class="dbpro-card">
                <div class="dbpro-metric">
                    <small class="text-muted">Male Employees</small>
                    <div class="dbpro-metric-value">{{ number_format($totalMaleEmployees ?? 0) }}</div>
                </div>
                <div class="dbpro-icon"><i class="bi bi-person-check"></i></div>
            </div>

            <div class="dbpro-card">
                <div class="dbpro-metric">
                    <small class="text-muted">Female Employees</small>
                    <div class="dbpro-metric-value">{{ number_format($totalFemaleEmployees ?? 0) }}</div>
                </div>
                <div class="dbpro-icon"><i class="bi bi-person-badge"></i></div>
            </div>

            <div class="dbpro-card">
                <div class="dbpro-metric">
                    <small class="text-muted">Active Employees</small>
                    <div class="dbpro-metric-value">{{ number_format($totalActiveEmployees ?? 0) }}</div>
                </div>
                <div class="dbpro-icon text-success"><i class="bi bi-check-circle"></i></div>
            </div>

            <div class="dbpro-card">
                <div class="dbpro-metric">
                    <small class="text-muted">Inactive Employees</small>
                    <div class="dbpro-metric-value">{{ number_format($totalInactiveEmployees ?? 0) }}</div>
                </div>
                <div class="dbpro-icon"><i class="bi bi-x-circle"></i></div>
            </div>
        </div>

        <div class="dbpro-charts">
            <canvas id="employeeStatusChart" class="dbpro-chart"></canvas>
            <canvas id="genderDistributionChart" class="dbpro-chart"></canvas>
            <canvas id="organizationalOverviewChart" class="dbpro-chart"></canvas>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="{{ asset('assets/js/dashboard-pro.js') }}"></script>
<script>
    const employeeStatusData = {
        active: {{ $totalActiveEmployees ?? 0 }},
        inactive: {{ $totalInactiveEmployees ?? 0 }},
    };

    const genderDistributionData = {
        male: {{ $totalMaleEmployees ?? 0 }},
        female: {{ $totalFemaleEmployees ?? 0 }},
    };

    const organizationalData = {
        branches: {{ $totalBranches ?? 0 }},
        departments: {{ $totalDepartments ?? 0 }},
    };

    // Initialize charts
    initializeCharts(employeeStatusData, genderDistributionData, organizationalData);
</script>
@endpush