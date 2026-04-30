document.addEventListener('DOMContentLoaded', () => {
    const monthSelect = document.getElementById('month');
    const yearSelect = document.getElementById('year');
    const periodSelect = document.getElementById('period');
    const loadButton = document.getElementById('load-payslip');
    const alertBox = document.getElementById('payslip-alert');
    const contentWrapper = document.getElementById('payslip-content');

    const employeeName = document.getElementById('employee-name');
    const employeeCode = document.getElementById('employee-code');
    const employeePosition = document.getElementById('employee-position');
    const employeeBranch = document.getElementById('employee-branch');
    const employeeDepartment = document.getElementById('employee-department');
    const periodTitle = document.getElementById('period-title');

    const basicSalary = document.getElementById('basic-salary');
    const grossPay = document.getElementById('gross-pay');
    const totalDeductions = document.getElementById('total-deductions');
    const netPay = document.getElementById('net-pay');
    const basicSalarySide = document.getElementById('basic-salary-side');
    const grossPaySide = document.getElementById('gross-pay-side');
    const totalDeductionsSide = document.getElementById('total-deductions-side');
    const netPaySide = document.getElementById('net-pay-side');

    const earningsBody = document.getElementById('earnings-body');
    const deductionsBody = document.getElementById('deductions-body');

    const routes = window.employeePayslipRoutes || {};

    function formatAmount(value) {
        return Number(value || 0).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function showAlert(message, type = 'danger') {
        alertBox.className = `alert alert-${type}`;
        alertBox.textContent = message;
        alertBox.classList.remove('d-none');
    }

    function hideAlert() {
        alertBox.classList.add('d-none');
        alertBox.textContent = '';
    }

    function resetPayslip() {
        contentWrapper.classList.add('d-none');
        earningsBody.innerHTML = '';
        deductionsBody.innerHTML = '';
        employeeName.textContent = '-';
        employeeCode.textContent = '-';
        employeePosition.textContent = '-';
        employeeBranch.textContent = '-';
        employeeDepartment.textContent = '-';
        periodTitle.textContent = '-';
        basicSalary.textContent = '0.00';
        grossPay.textContent = '0.00';
        totalDeductions.textContent = '0.00';
        netPay.textContent = '0.00';
        if (basicSalarySide) basicSalarySide.textContent = '0.00';
        if (grossPaySide) grossPaySide.textContent = '0.00';
        if (totalDeductionsSide) totalDeductionsSide.textContent = '0.00';
        if (netPaySide) netPaySide.textContent = '0.00';
    }

    async function loadPeriods() {
        resetPayslip();
        hideAlert();

        const month = monthSelect.value;
        const year = yearSelect.value;

        periodSelect.innerHTML = '<option value="">Loading...</option>';
        periodSelect.disabled = true;

        if (!month || !year) {
            periodSelect.innerHTML = '<option value="">Select month and year first</option>';
            return;
        }

        try {
            const url = `${routes.periods}?month=${encodeURIComponent(month)}&year=${encodeURIComponent(year)}`;
            const response = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Failed to load periods.');
            }

            periodSelect.innerHTML = '<option value="">Select payroll period</option>';

            if (!data.periods.length) {
                periodSelect.innerHTML = '<option value="">No released periods found</option>';
                return;
            }

            data.periods.forEach((period) => {
                const option = document.createElement('option');
                option.value = period.id;
                option.textContent = period.title;
                periodSelect.appendChild(option);
            });

            periodSelect.disabled = false;
        } catch (error) {
            periodSelect.innerHTML = '<option value="">Unable to load periods</option>';
            showAlert(error.message);
        }
    }

    async function loadPayslip() {
        hideAlert();
        resetPayslip();

        const month = monthSelect.value;
        const year = yearSelect.value;
        const period = periodSelect.value;

        if (!month || !year || !period) {
            showAlert('Please select month, year, and payroll period.');
            return;
        }

        loadButton.disabled = true;
        loadButton.textContent = 'Loading...';

        try {
            const url = `${routes.show}?month=${encodeURIComponent(month)}&year=${encodeURIComponent(year)}&period=${encodeURIComponent(period)}`;
            const response = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Failed to load payslip.');
            }

            employeeName.textContent = data.employee.name || '-';
            employeeCode.textContent = data.employee.code || '-';
            employeePosition.textContent = data.employee.position || '-';
            employeeBranch.textContent = data.employee.branch || '-';
            employeeDepartment.textContent = data.employee.department || '-';
            periodTitle.textContent = `${data.period.title} - ${data.period.month_label} ${data.period.year}`;

            basicSalary.textContent = formatAmount(data.summary.basic_salary);
            grossPay.textContent = formatAmount(data.summary.gross_pay);
            totalDeductions.textContent = formatAmount(data.summary.total_deductions);
            netPay.textContent = formatAmount(data.summary.net_pay);
            if (basicSalarySide) basicSalarySide.textContent = formatAmount(data.summary.basic_salary);
            if (grossPaySide) grossPaySide.textContent = formatAmount(data.summary.gross_pay);
            if (totalDeductionsSide) totalDeductionsSide.textContent = formatAmount(data.summary.total_deductions);
            if (netPaySide) netPaySide.textContent = formatAmount(data.summary.net_pay);

            earningsBody.innerHTML = '';
            deductionsBody.innerHTML = '';

            if (data.earnings.length === 0) {
                earningsBody.innerHTML = '<tr><td colspan="2" class="text-center text-muted">No additional earnings found.</td></tr>';
            } else {
                data.earnings.forEach((item) => {
                    earningsBody.innerHTML += `
                        <tr>
                            <td>${item.label}</td>
                            <td class="text-end">${formatAmount(item.amount)}</td>
                        </tr>
                    `;
                });
            }

            if (data.deductions.length === 0) {
                deductionsBody.innerHTML = '<tr><td colspan="2" class="text-center text-muted">No deductions found.</td></tr>';
            } else {
                data.deductions.forEach((item) => {
                    deductionsBody.innerHTML += `
                        <tr>
                            <td>${item.label}</td>
                            <td class="text-end">${formatAmount(item.amount)}</td>
                        </tr>
                    `;
                });
            }

            contentWrapper.classList.remove('d-none');
        } catch (error) {
            showAlert(error.message);
        } finally {
            loadButton.disabled = false;
            loadButton.textContent = 'View Payslip';
        }
    }

    monthSelect.addEventListener('change', loadPeriods);
    yearSelect.addEventListener('change', loadPeriods);
    loadButton.addEventListener('click', loadPayslip);

    loadPeriods();
});
