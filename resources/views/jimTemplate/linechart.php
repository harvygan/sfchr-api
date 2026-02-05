<?php
    include '../config/connection.php';

    // --- 1. Get past cash loan totals grouped by month ---
    $query = $conn->query("
        SELECT 
            SUM(total_amount) AS total
        FROM loans
        WHERE loan_type = 'cash'
        GROUP BY YEAR(due_date), MONTH(due_date)
        ORDER BY due_date ASC
        LIMIT 6
    ");

    $totals = [];
    while ($row = $query->fetch_assoc()) {
        $totals[] = (float)$row['total'];
    }

    // --- 2. Calculate average growth rate from historical totals ---
    $growthRates = [];
    for ($i = 1; $i < count($totals); $i++) {
        if ($totals[$i-1] > 0) {
            $growthRates[] = ($totals[$i] - $totals[$i-1]) / $totals[$i-1];
        }
    }
    $avgGrowth = count($growthRates) > 0 ? array_sum($growthRates)/count($growthRates) : 0;

    // --- 3. Predict next 6 months from now ---
    $months = [];
    $predictedTotals = [];

    $lastTotal = end($totals) ?: 10000; // fallback if no history
    $now = new DateTime();

    for ($i = 0; $i < 6; $i++) {
        $monthLabel = $now->format('M Y');
        $months[] = $monthLabel;

        $lastTotal = $lastTotal * (1 + $avgGrowth); // predict
        $predictedTotals[] = round($lastTotal, 2);

        $now->modify('+1 month');
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Predicted Cash Loan Demands</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.2.1/dist/chart.min.js"></script>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-200 h-screen flex items-center justify-center">

<div class="shadow-xl p-4 bg-white rounded-lg" style="height: 30rem; width: 60rem;">
    <canvas id="lineGraph"></canvas>
</div>

<script>
const monthLabels = <?= json_encode($months) ?>;
const loanData = <?= json_encode($predictedTotals) ?>;

const ctx = document.getElementById('lineGraph');
const myChart = new Chart(ctx, {
    type: 'line',
    data: {
        labels: monthLabels,
        datasets: [{
            label: 'Future Demands ₱',
            data: loanData,
            borderColor: 'rgb(37, 99, 235)',
            borderWidth: 3,
            tension: 0.4,
            fill: false
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: value => '₱' + (value / 1000) + 'K'
                }
            }
        },
        plugins: {
            legend: { display: true, position: 'bottom' }
        }
    }
});
</script>

</body>
</html>
