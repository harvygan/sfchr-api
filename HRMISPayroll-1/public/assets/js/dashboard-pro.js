// This file contains the JavaScript for initializing and rendering the charts using Chart.js.
// It safely passes PHP data to JavaScript using JSON encoding and ensures that the charts are responsive and cleanly integrated into the dashboard.

document.addEventListener('DOMContentLoaded', function () {
    // Get data from Blade
    const totalEmployees = @json($totalEmployees ?? 0);
    const totalBranches = @json($totalBranches ?? 0);
    const totalDepartments = @json($totalDepartments ?? 0);
    const totalMaleEmployees = @json($totalMaleEmployees ?? 0);
    const totalFemaleEmployees = @json($totalFemaleEmployees ?? 0);
    const totalActiveEmployees = @json($totalActiveEmployees ?? 0);
    const totalInactiveEmployees = @json($totalInactiveEmployees ?? 0);

    // Employee Status Chart (Active vs Inactive)
    const ctxStatus = document.getElementById('employeeStatusChart').getContext('2d');
    const employeeStatusChart = new Chart(ctxStatus, {
        type: 'doughnut',
        data: {
            labels: ['Active', 'Inactive'],
            datasets: [{
                data: [totalActiveEmployees, totalInactiveEmployees],
                backgroundColor: ['#4CAF50', '#F44336'],
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                },
                tooltip: {
                    callbacks: {
                        label: function(tooltipItem) {
                            return tooltipItem.label + ': ' + tooltipItem.raw;
                        }
                    }
                }
            }
        }
    });

    // Gender Distribution Chart
    const ctxGender = document.getElementById('genderDistributionChart').getContext('2d');
    const genderDistributionChart = new Chart(ctxGender, {
        type: 'doughnut',
        data: {
            labels: ['Male', 'Female'],
            datasets: [{
                data: [totalMaleEmployees, totalFemaleEmployees],
                backgroundColor: ['#2196F3', '#FF4081'],
                hoverOffset: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                },
                tooltip: {
                    callbacks: {
                        label: function(tooltipItem) {
                            return tooltipItem.label + ': ' + tooltipItem.raw;
                        }
                    }
                }
            }
        }
    });

    // Organizational Overview Chart (Branches vs Departments)
    const ctxOrg = document.getElementById('organizationalOverviewChart').getContext('2d');
    const organizationalOverviewChart = new Chart(ctxOrg, {
        type: 'bar',
        data: {
            labels: ['Branches', 'Departments'],
            datasets: [{
                label: 'Count',
                data: [totalBranches, totalDepartments],
                backgroundColor: '#FFC107',
                borderColor: '#FF9800',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true
                }
            },
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(tooltipItem) {
                            return tooltipItem.dataset.label + ': ' + tooltipItem.raw;
                        }
                    }
                }
            }
        }
    });
});