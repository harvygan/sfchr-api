// Sample data for demonstration
const sampleSalesData = [
    {
        date: '2024-03-20',
        product: 'Paracetamol',
        strength: '500',
        quantity: 100,
        unitPrice: 50,
        totalAmount: 5000,
        customer: 'Mercury Drug'
    },
    {
        date: '2024-03-20',
        product: 'Amoxicillin',
        strength: '250',
        quantity: 50,
        unitPrice: 150,
        totalAmount: 7500,
        customer: 'Watsons'
    },
    {
        date: '2024-03-19',
        product: 'Vitamin C',
        strength: '500',
        quantity: 200,
        unitPrice: 16,
        totalAmount: 3200,
        customer: 'South Star Drug'
    }
];

// Initialize the report
document.addEventListener('DOMContentLoaded', function() {
    initializeDateRangeFilter();
    updateReport();
});

// Initialize date range filter
function initializeDateRangeFilter() {
    const dateRange = document.getElementById('dateRange');
    dateRange.addEventListener('change', function() {
        if (this.value === 'custom') {
            // TODO: Show custom date range picker
            alert('Custom date range picker will be implemented here');
        } else {
            updateReport();
        }
    });
}

// Update report based on filters
function updateReport() {
    const dateRange = document.getElementById('dateRange').value;
    const productFilter = document.getElementById('productFilter').value;
    
    // Filter data based on selected criteria
    let filteredData = filterSalesData(sampleSalesData, dateRange, productFilter);
    
    // Update summary cards
    updateSummaryCards(filteredData);
    
    // Update detailed table
    updateDetailedTable(filteredData);
}

// Filter sales data based on criteria
function filterSalesData(data, dateRange, product) {
    let filteredData = [...data];
    
    // Filter by date range
    const today = new Date();
    const startDate = getStartDate(dateRange, today);
    
    if (startDate) {
        filteredData = filteredData.filter(sale => {
            const saleDate = new Date(sale.date);
            return saleDate >= startDate && saleDate <= today;
        });
    }
    
    // Filter by product
    if (product !== 'all') {
        filteredData = filteredData.filter(sale => 
            sale.product.toLowerCase() === product.toLowerCase()
        );
    }
    
    return filteredData;
}

// Get start date based on selected range
function getStartDate(range, today) {
    const dates = {
        today: new Date(today.setHours(0, 0, 0, 0)),
        week: new Date(today.setDate(today.getDate() - 7)),
        month: new Date(today.setMonth(today.getMonth() - 1)),
        year: new Date(today.setFullYear(today.getFullYear() - 1))
    };
    
    return dates[range] || null;
}

// Update summary cards with filtered data
function updateSummaryCards(data) {
    const totalRevenue = data.reduce((sum, sale) => sum + sale.totalAmount, 0);
    const totalUnits = data.reduce((sum, sale) => sum + sale.quantity, 0);
    const totalTransactions = data.length;
    
    // Update revenue card
    document.querySelector('.card:nth-child(1) h3').innerHTML = 
        `₱${totalRevenue.toLocaleString()} <span class="up">↑</span>`;
    
    // Update units sold card
    document.querySelector('.card:nth-child(2) h3').innerHTML = 
        `${totalUnits.toLocaleString()} <span class="up">↑</span>`;
    
    // Update transactions card
    document.querySelector('.card:nth-child(3) h3').innerHTML = 
        `${totalTransactions.toLocaleString()} <span class="up">↑</span>`;
}

// Update detailed table with filtered data
function updateDetailedTable(data) {
    const tableBody = document.querySelector('.sales-table tbody');
    tableBody.innerHTML = '';
    
    data.forEach(sale => {
        const row = document.createElement('tr');
        row.innerHTML = `
            <td>${sale.date}</td>
            <td>${sale.product}</td>
            <td>${sale.strength}</td>
            <td>${sale.quantity}</td>
            <td>₱${sale.unitPrice.toLocaleString()}</td>
            <td>₱${sale.totalAmount.toLocaleString()}</td>
            <td>${sale.customer}</td>
        `;
        tableBody.appendChild(row);
    });
}

// Event listeners for filters
document.getElementById('productFilter').addEventListener('change', updateReport);

// Generate report button click handler
document.querySelector('.generate-btn').addEventListener('click', function() {
    updateReport();
    // TODO: Add export functionality
    alert('Report generated successfully! Export functionality will be added soon.');
}); 