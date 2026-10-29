document.addEventListener('DOMContentLoaded', () => {
    const monthSelect = document.getElementById('month');
    const yearSelect = document.getElementById('year');
    const coverageTypeSelect = document.getElementById('coverage-type');
    const payrollPeriodSelect = document.getElementById('payroll-period');
    const loadButton = document.getElementById('load-payslip');
    const alertBox = document.getElementById('payslip-alert');
    const contentWrapper = document.getElementById('payslip-content');

    const basicSalary = document.getElementById('basic-salary');
    const grossPay = document.getElementById('gross-pay');
    const totalDeductions = document.getElementById('total-deductions');
    const netPay = document.getElementById('net-pay');
    const basicSalarySide = document.getElementById('basic-salary-side');
    const otherEarningsSide = document.getElementById('other-earnings-side');
    const grossPaySide = document.getElementById('gross-pay-side');
    const totalDeductionsSide = document.getElementById('total-deductions-side');
    const netPaySide = document.getElementById('net-pay-side');
    const payslipPeriodBadge = document.getElementById('payslip-period-badge');
    const payslipPeriodTitle = document.getElementById('payslip-period-title');
    const payslipRunLabel = document.getElementById('payslip-run-label');
    const payslipCoverageType = document.getElementById('payslip-coverage-type');
    const payslipCoverageDates = document.getElementById('payslip-coverage-dates');
    const earningsCount = document.getElementById('earnings-count');
    const deductionsCount = document.getElementById('deductions-count');
    const earningsTotal = document.getElementById('earnings-total');
    const deductionsTotal = document.getElementById('deductions-total');
    const employerContributionsTotal = document.getElementById('employer-contributions-total');
    const employerContributionsSummary = document.getElementById('employer-contributions-summary');

    const earningsBody = document.getElementById('earnings-body');
    const deductionsBody = document.getElementById('deductions-body');

    const routes = window.employeePayslipRoutes || {};
    const currentMonth = monthSelect.dataset.currentMonth;

    if (currentMonth && Array.from(monthSelect.options).some((option) => option.value === currentMonth)) {
        monthSelect.value = currentMonth;
    }

    if (window.jQuery && $.fn.select2) {
        $('#month, #year, #coverage-type, #payroll-period').select2({
            width: '100%',
        });
    }

    function updateLoadButton() {
        // Keep the action clickable even when periods are still loading or none
        // are available. loadPayslip() validates the selection and shows the
        // relevant message when clicked.
        loadButton.disabled = false;
    }

    function refreshPayrollPeriodSelect() {
        if (window.jQuery && $.fn.select2) {
            $(payrollPeriodSelect).trigger('change');
        }

        // Options and the selected value are set in code during refresh. Update
        // the button directly instead of relying on Select2 to emit a native
        // change event for the page's event listener.
        updateLoadButton();
    }

    function selectedPayrollPeriod() {
        const [period, run] = String(payrollPeriodSelect.value || '').split('|');
        const coverageType = coverageTypeSelect.value;
        return period && run && coverageType ? { period, run, coverageType } : null;
    }

    function formatAmount(value) {
        return Number(value || 0).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function formatDate(value) {
        if (!value) return '—';
        const datePart = String(value).slice(0, 10);
        const parts = datePart.split('-').map(Number);
        if (parts.length !== 3 || parts.some(Number.isNaN)) return String(value);

        return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString('en-PH', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        });
    }

    function appendCell(row, value, className = '') {
        const cell = document.createElement('td');
        cell.textContent = value == null ? '' : String(value);
        if (className) cell.className = className;
        row.appendChild(cell);
        return cell;
    }

    function appendCategoryCell(row, category) {
        const cell = document.createElement('td');
        const badge = document.createElement('span');
        badge.className = 'employee-payslip-item-category';
        badge.textContent = category || '—';
        cell.appendChild(badge);
        row.appendChild(cell);
    }

    function appendEmptyRow(body, columnCount, message) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = columnCount;
        cell.className = 'text-center text-muted py-4';
        cell.textContent = message;
        row.appendChild(cell);
        body.appendChild(row);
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
        basicSalary.textContent = '0.00';
        grossPay.textContent = '0.00';
        totalDeductions.textContent = '0.00';
        netPay.textContent = '0.00';
        if (basicSalarySide) basicSalarySide.textContent = '0.00';
        if (otherEarningsSide) otherEarningsSide.textContent = '0.00';
        if (grossPaySide) grossPaySide.textContent = '0.00';
        if (totalDeductionsSide) totalDeductionsSide.textContent = '0.00';
        if (netPaySide) netPaySide.textContent = '0.00';
        if (payslipPeriodBadge) payslipPeriodBadge.textContent = 'Selected payroll period';
        if (payslipPeriodTitle) payslipPeriodTitle.textContent = '—';
        if (payslipRunLabel) payslipRunLabel.textContent = '—';
        if (payslipCoverageType) payslipCoverageType.textContent = '—';
        if (payslipCoverageDates) payslipCoverageDates.textContent = '—';
        if (earningsCount) earningsCount.textContent = '0 items';
        if (deductionsCount) deductionsCount.textContent = '0 items';
        if (earningsTotal) earningsTotal.textContent = '0.00';
        if (deductionsTotal) deductionsTotal.textContent = '0.00';
        if (employerContributionsTotal) employerContributionsTotal.textContent = '0.00';
        if (employerContributionsSummary) employerContributionsSummary.textContent = '0.00';
    }

    async function loadPayrollPeriods() {
        resetPayslip();
        hideAlert();
        payrollPeriodSelect.innerHTML = '<option value="">Loading payroll periods...</option>';
        payrollPeriodSelect.disabled = true;
        refreshPayrollPeriodSelect();

        const month = monthSelect.value;
        const year = yearSelect.value;
        const coverageType = coverageTypeSelect.value;

        if (!month || !year) {
            payrollPeriodSelect.innerHTML = '<option value="">Select month and year first</option>';
            refreshPayrollPeriodSelect();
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

            const matchingPeriods = (data.periods || []).filter((period) => period.coverage_type === coverageType);
            if (!matchingPeriods.length) {
                payrollPeriodSelect.innerHTML = '<option value="">No released payroll periods found</option>';
                refreshPayrollPeriodSelect();
                showAlert('No released payroll periods were found for this month, year, and coverage type.', 'info');
                return;
            }

            const periodRuns = await Promise.all(matchingPeriods.map(async (period) => {
                const params = new URLSearchParams({
                    month,
                    year,
                    period: period.id,
                    coverage_type: coverageType,
                });
                const runsResponse = await fetch(`${routes.runs}?${params.toString()}`, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                });
                const runsData = await runsResponse.json();

                if (!runsResponse.ok) {
                    throw new Error(runsData.message || 'Failed to load payroll periods.');
                }

                return (runsData.runs || []).map((run) => ({
                    value: `${period.id}|${run.key}`,
                    label: `${period.title} — ${run.label}`,
                }));
            }));

            const options = periodRuns.flat();
            payrollPeriodSelect.innerHTML = '<option value="">Select payroll period</option>';
            if (!options.length) {
                payrollPeriodSelect.innerHTML = '<option value="">No released payroll periods found</option>';
                refreshPayrollPeriodSelect();
                showAlert('No released payroll periods were found for this month, year, and coverage type.', 'info');
                return;
            }

            options.forEach((period) => {
                const option = document.createElement('option');
                option.value = period.value;
                option.textContent = period.label;
                payrollPeriodSelect.appendChild(option);
            });

            payrollPeriodSelect.disabled = false;
            if (options.length === 1) {
                payrollPeriodSelect.value = options[0].value;
            }
            refreshPayrollPeriodSelect();
        } catch (error) {
            payrollPeriodSelect.innerHTML = '<option value="">Unable to load payroll periods</option>';
            refreshPayrollPeriodSelect();
            showAlert(error.message);
        } finally {
            updateLoadButton();
        }
    }

    async function loadPayslip() {
        hideAlert();
        resetPayslip();

        const month = monthSelect.value;
        const year = yearSelect.value;
        const selected = selectedPayrollPeriod();

        if (!month || !year || !selected) {
            showAlert('Select month, year, coverage type, and payroll period first.', 'info');
            return;
        }

        loadButton.disabled = true;
        loadButton.textContent = 'Loading...';

        try {
            const params = new URLSearchParams({
                month,
                year,
                period: selected.period,
                coverage_type: selected.coverageType,
                run: selected.run,
            });
            const url = `${routes.show}?${params.toString()}`;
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

            basicSalary.textContent = formatAmount(data.summary.basic_salary);
            grossPay.textContent = formatAmount(data.summary.gross_pay);
            totalDeductions.textContent = formatAmount(data.summary.total_deductions);
            netPay.textContent = formatAmount(data.summary.net_pay);
            if (basicSalarySide) basicSalarySide.textContent = formatAmount(data.summary.basic_salary);
            if (otherEarningsSide) otherEarningsSide.textContent = formatAmount(data.summary.other_earnings);
            if (grossPaySide) grossPaySide.textContent = formatAmount(data.summary.gross_pay);
            if (totalDeductionsSide) totalDeductionsSide.textContent = formatAmount(data.summary.total_deductions);
            if (netPaySide) netPaySide.textContent = formatAmount(data.summary.net_pay);

            const periodTitle = data.period?.title || 'Selected payroll period';
            const coverageTypeLabels = {
                cutoff: 'Regular Cut-Off',
                weekly: 'Weekly',
                custom: 'Custom',
            };
            const runReference = String(data.period?.run_label || '').split(' - ').pop();
            if (payslipPeriodBadge) payslipPeriodBadge.textContent = `${data.period?.month_label || ''} ${data.period?.year || ''}`.trim() || periodTitle;
            if (payslipPeriodTitle) payslipPeriodTitle.textContent = periodTitle;
            if (payslipRunLabel) payslipRunLabel.textContent = runReference || '—';
            if (payslipCoverageType) payslipCoverageType.textContent = coverageTypeLabels[data.period?.coverage_type] || data.period?.coverage_type || '—';
            if (payslipCoverageDates) {
                const from = formatDate(data.period?.coverage_from);
                const to = formatDate(data.period?.coverage_to);
                payslipCoverageDates.textContent = from === '—' && to === '—' ? '—' : `${from} – ${to}`;
            }

            earningsBody.innerHTML = '';
            deductionsBody.innerHTML = '';

            if (data.earnings.length === 0) {
                appendEmptyRow(earningsBody, 3, 'No earnings were recorded for this period.');
            } else {
                data.earnings.forEach((item) => {
                    const row = document.createElement('tr');
                    appendCell(row, item.label);
                    appendCategoryCell(row, item.category || 'Earning');
                    appendCell(row, formatAmount(item.amount), 'text-end');
                    earningsBody.appendChild(row);
                });
            }

            if (data.deductions.length === 0) {
                appendEmptyRow(deductionsBody, 4, 'No employee deductions were recorded for this period.');
            } else {
                data.deductions.forEach((item) => {
                    const row = document.createElement('tr');
                    appendCell(row, item.label);
                    appendCategoryCell(row, item.category || 'Employee deduction');
                    appendCell(row, formatAmount(item.amount), 'text-end');
                    appendCell(row, formatAmount(item.employer_amount), 'text-end text-muted');
                    deductionsBody.appendChild(row);
                });
            }

            if (earningsCount) earningsCount.textContent = `${data.earnings.length} ${data.earnings.length === 1 ? 'item' : 'items'}`;
            if (deductionsCount) deductionsCount.textContent = `${data.deductions.length} ${data.deductions.length === 1 ? 'item' : 'items'}`;
            if (earningsTotal) earningsTotal.textContent = formatAmount(data.summary.gross_pay);
            if (deductionsTotal) deductionsTotal.textContent = formatAmount(data.summary.total_deductions);
            if (employerContributionsTotal) employerContributionsTotal.textContent = formatAmount(data.summary.employer_contributions);
            if (employerContributionsSummary) employerContributionsSummary.textContent = formatAmount(data.summary.employer_contributions);

            contentWrapper.classList.remove('d-none');
        } catch (error) {
            showAlert(error.message);
        } finally {
            loadButton.disabled = false;
            loadButton.textContent = 'View Payslip';
        }
    }

    monthSelect.addEventListener('change', loadPayrollPeriods);
    yearSelect.addEventListener('change', loadPayrollPeriods);
    coverageTypeSelect.addEventListener('change', loadPayrollPeriods);
    payrollPeriodSelect.addEventListener('change', updateLoadButton);
    loadButton.addEventListener('click', loadPayslip);

    loadPayrollPeriods();
});
