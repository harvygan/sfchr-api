<?php
include '../config/connection.php';

// --- 1. Get total quantity loaned per category per month ---
$query = $conn->query("
    SELECT 
        s.category,
        YEAR(l.loan_date) AS yr,
        MONTH(l.loan_date) AS mo,
        SUM(li.quantity) AS total
    FROM loan_items li
    JOIN loans l ON li.loan_id = l.id
    JOIN supplies s ON li.supply_id = s.id
    WHERE s.category IS NOT NULL
    GROUP BY s.category, YEAR(l.loan_date), MONTH(l.loan_date)
    ORDER BY s.category, yr, mo ASC
");

$categoryData = [];
while ($row = $query->fetch_assoc()) {
    $category = $row['category'];
    $categoryData[$category][] = (float)$row['total'];
}

// --- 2. Predict next 6 months demand per category ---
$forecastResults = [];
$months = [];
$now = new DateTime();

for ($i = 0; $i < 6; $i++) {
    $months[] = $now->format('M Y');
    $now->modify('+1 month');
}

foreach ($categoryData as $category => $totals) {
    $growthRates = [];
    for ($i = 1; $i < count($totals); $i++) {
        if ($totals[$i - 1] > 0) {
            $growthRates[] = ($totals[$i] - $totals[$i - 1]) / $totals[$i - 1];
        }
    }

    $avgGrowth = count($growthRates) > 0 ? array_sum($growthRates) / count($growthRates) : 0.05; // default 5% growth
    $lastTotal = end($totals) ?: 100; // fallback if no data

    $predicted = [];
    for ($i = 0; $i < 6; $i++) {
        $lastTotal = $lastTotal * (1 + $avgGrowth);
        $predicted[] = round($lastTotal, 2);
    }
    $forecastResults[$category] = $predicted;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Future Category Demand Forecast</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.2.1/dist/chart.min.js"></script>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-200 h-screen flex items-center justify-center">

<div class="shadow-2xl p-6 bg-white rounded-xl" style="height: 30rem; width: 65rem;">
    <canvas id="lineGraph"></canvas>
</div>

<script>
const monthLabels = <?= json_encode($months) ?>;
const forecastData = <?= json_encode($forecastResults) ?>;

// --- Chart color palette ---
const colors = [
    'rgb(59,130,246)',   // Blue
    'rgb(234,88,12)',    // Orange
    'rgb(220,38,38)',    // Red
    'rgb(168,85,247)',   // Purple
    'rgb(10,207,131)',   // Teal
    'rgb(245,158,11)',   // Yellow
    'rgb(16,185,129)',   // Green
];

const datasets = Object.keys(forecastData).map((category, i) => ({
    label: category,
    data: forecastData[category],
    borderColor: colors[i % colors.length],
    borderWidth: 2,
    tension: 0.4,
    fill: false,
    pointRadius: 4,
}));

const ctx = document.getElementById('lineGraph');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: monthLabels,
        datasets: datasets
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                title: { display: true, text: 'Demand (pcs)' }
            }
        },
        plugins: {
            legend: { display: true, position: 'bottom' },
            tooltip: {
                mode: 'index',
                intersect: false,
                callbacks: {
                    label: (context) => `${context.dataset.label}: ${context.parsed.y} pcs`
                }
            }
        }
    }
});
</script>

</body>
</html>
