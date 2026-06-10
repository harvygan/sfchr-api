(function () {
    'use strict';

    const form = document.getElementById('employee-mydtr-filter-form');
    const alertBox = document.getElementById('employee-mydtr-alert');
    const preview = document.getElementById('employee-mydtr-preview');
    const previewScroll = document.getElementById('employee-mydtr-preview-scroll');
    const tableBody = document.querySelector('#employee-mydtr-table tbody');
    const printButton = document.getElementById('print-dtr-btn');
    const downloadButton = document.getElementById('download-dtr-btn');
    const viewButton = document.getElementById('view-dtr-btn');
    const summaryLateInline = document.getElementById('summary-late-inline');
    const summaryOvertimeInline = document.getElementById('summary-overtime-inline');
    const employeeNameForm = document.getElementById('employee-name-form');
    const employeeMetaForm = document.getElementById('employee-meta-form');
    const periodLabelForm = document.getElementById('period-label-form');

    let latestPayload = null;

    if (!form) {
        return;
    }

    initSelect2();

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        loadPreview();
    });

    printButton.addEventListener('click', function () {
        if (!latestPayload) {
            return;
        }

        printDtr(latestPayload);
    });

    downloadButton.addEventListener('click', function () {
        downloadPdf();
    });

    function initSelect2() {
        if (!window.jQuery || !$.fn.select2) {
            return;
        }

        const options = {
            width: '100%',
            dropdownAutoWidth: false,
            minimumResultsForSearch: Infinity
        };

        $('#month').select2(options);
        $('#year').select2(options);
        $('#type').select2(options);
    }

    async function loadPreview() {
        hideError();
        setLoadingState(true);

        try {
            const params = new URLSearchParams(new FormData(form));
            const response = await fetch(`${window.employeeMyDtrConfig.previewUrl}?${params.toString()}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const payload = await response.json();

            if (!response.ok) {
                throw new Error(payload.message || 'Unable to load evaluated DTR preview.');
            }

            latestPayload = payload;
            renderPayload(payload);
            printButton.disabled = false;
            downloadButton.disabled = false;

            if (previewScroll) {
                previewScroll.scrollTop = 0;
                previewScroll.scrollLeft = 0;
            }
        } catch (error) {
            latestPayload = null;
            printButton.disabled = true;
            downloadButton.disabled = true;
            renderEmptyState();
            preview.classList.add('d-none');
            showError(error.message);
        } finally {
            setLoadingState(false);
        }
    }

    function renderPayload(payload) {
        preview.classList.remove('d-none');

        const employeeName = payload.employee.name || '';
        const periodLabel = payload.period.label || '';
        const employeeMeta = [
            payload.employee.position,
            payload.employee.department,
            payload.employee.branch
        ].filter(Boolean).join(' | ');

        if (employeeNameForm) employeeNameForm.textContent = employeeName;
        if (employeeMetaForm) employeeMetaForm.textContent = employeeMeta;
        if (periodLabelForm) periodLabelForm.textContent = periodLabel;

        const lateText = formatMinutes(payload.summary.total_late_minutes);
        const overtimeText = formatMinutes(payload.summary.total_overtime_minutes);

        if (summaryLateInline) summaryLateInline.textContent = lateText;
        if (summaryOvertimeInline) summaryOvertimeInline.textContent = overtimeText;

        if (!payload.rows.length) {
            renderEmptyState();
            return;
        }

        tableBody.innerHTML = payload.rows.map(function (row) {
            return `
                <tr>
                    <td>${escapeHtml(extractDayNumber(row.date))}</td>
                    <td>${formatTimeCell(row.amin, row)}</td>
                    <td>${formatTimeCell(row.amout, row)}</td>
                    <td>${formatTimeCell(row.pmin, row)}</td>
                    <td>${formatTimeCell(row.pmout, row)}</td>
                    <td>${row.late_am ? formatMinutesLabel(row.late_am) : ''}</td>
                    <td>${row.late_pm ? formatMinutesLabel(row.late_pm) : ''}</td>
                    <td>${row.late_total ? formatMinutesLabel(row.late_total) : ''}</td>
                </tr>
            `;
        }).join('');
    }

    function renderEmptyState() {
        tableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center text-muted">No evaluated DTR data found for the selected period.</td>
            </tr>
        `;
    }

    function downloadPdf() {
        const params = new URLSearchParams(new FormData(form));
        window.location = `${window.employeeMyDtrConfig.downloadUrl}?${params.toString()}`;
    }

    function printDtr(payload) {
        const printWindow = window.open('', '_blank', 'width=1000,height=850');

        if (!printWindow) {
            showError('Please allow popups to print your DTR.');
            return;
        }

        const rowsHtml = payload.rows.map(function (row) {
            return `
                <tr>
                    <td>${escapeHtml(extractDayNumber(row.date))}</td>
                    <td>${formatTimeCell(row.amin, row)}</td>
                    <td>${formatTimeCell(row.amout, row)}</td>
                    <td>${formatTimeCell(row.pmin, row)}</td>
                    <td>${formatTimeCell(row.pmout, row)}</td>
                    <td>${row.late_am ? formatMinutesLabel(row.late_am) : ''}</td>
                    <td>${row.late_pm ? formatMinutesLabel(row.late_pm) : ''}</td>
                    <td>${row.late_total ? formatMinutesLabel(row.late_total) : ''}</td>
                </tr>
            `;
        }).join('');

        printWindow.document.write(`
            <html>
            <head>
                <title>Evaluated Daily Time Record</title>
                <style>
                    @page {
                        size: A4 portrait;
                        margin: 8mm;
                    }

                    body {
                        font-family: Arial, Helvetica, sans-serif;
                        color: #111;
                        font-size: 10px;
                        margin: 0;
                    }

                    .sheet {
                        width: 100%;
                    }

                    .center { text-align: center; }
                    .bold { font-weight: 700; }
                    .small { font-size: 9px; }
                    .mt-1 { margin-top: 2px; }
                    .mt-2 { margin-top: 4px; }

                    .line-row {
                        display: flex;
                        align-items: center;
                        margin-top: 4px;
                    }

                    .line-label {
                        width: 120px;
                        font-size: 10px;
                    }

                    .line-fill {
                        flex: 1;
                        border-bottom: 1px solid #000;
                        min-height: 14px;
                        padding: 1px 4px;
                        font-size: 10px;
                    }

                    table {
                        width: 100%;
                        border-collapse: collapse;
                        margin-top: 6px;
                        table-layout: fixed;
                    }

                    th, td {
                        border: 1px solid #7a7a7a;
                        padding: 3px 4px;
                        text-align: center;
                        vertical-align: middle;
                        font-size: 9.5px;
                        line-height: 1.05;
                        font-weight: 400;
                    }

                    th {
                        font-weight: 600;
                        background: #fff;
                    }

                    col.col-day { width: 8%; }
                    col.col-time { width: 11%; }
                    col.col-late { width: 11%; }
                    col.col-undertime { width: 14%; }

                    .summary-row {
                        display: flex;
                        justify-content: space-between;
                        gap: 10px;
                        margin-top: 6px;
                    }

                    .summary-box {
                        flex: 1;
                        border: 1px solid #000;
                        padding: 5px 8px;
                    }

                    .summary-box .label {
                        font-size: 8px;
                        color: #555;
                        line-height: 1.1;
                    }

                    .summary-box .value {
                        font-size: 10px;
                        font-weight: 700;
                        margin-top: 2px;
                    }

                    .certification {
                        margin-top: 14px;
                        text-align: center;
                        line-height: 1.3;
                        font-size: 8.5px;
                    }

                    .signature-row {
                        display: flex;
                        justify-content: space-between;
                        margin-top: 30px;
                        gap: 24px;
                    }

                    .signature-box {
                        flex: 1;
                        text-align: center;
                        font-size: 9px;
                    }

                    .signature-line {
                        border-top: 1px solid #000;
                        padding-top: 4px;
                    }
                </style>
            </head>
            <body>
                <div class="sheet">
                    <div class="center small">C.S. Form 48</div>
                    <div class="center bold mt-1" style="font-size:14px;">EVALUATED DAILY TIME RECORD</div>

                    <div class="line-row mt-2">
                        <div class="line-label">Name:</div>
                        <div class="line-fill">${escapeHtml(payload.employee.name || '')}</div>
                    </div>

                    <div class="line-row">
                        <div class="line-label">For the Month of:</div>
                        <div class="line-fill">${escapeHtml(payload.period.label || '')}</div>
                    </div>

                    <div class="line-row">
                        <div class="line-label">Office / Department:</div>
                        <div class="line-fill">${escapeHtml([payload.employee.department, payload.employee.branch].filter(Boolean).join(' / '))}</div>
                    </div>

                    <div class="line-row">
                        <div class="line-label">Position:</div>
                        <div class="line-fill">${escapeHtml(payload.employee.position || '')}</div>
                    </div>

                    <table>
                        <colgroup>
                            <col class="col-day">
                            <col class="col-time">
                            <col class="col-time">
                            <col class="col-time">
                            <col class="col-time">
                            <col class="col-late">
                            <col class="col-late">
                            <col class="col-undertime">
                        </colgroup>
                        <thead>
                            <tr>
                                <th rowspan="2">Day</th>
                                <th colspan="2">AM</th>
                                <th colspan="2">PM</th>
                                <th colspan="2">LATE/UNDERTIME</th>
                                <th rowspan="2">UNDERTIME HRS./MIN</th>
                            </tr>
                            <tr>
                                <th>IN</th>
                                <th>OUT</th>
                                <th>IN</th>
                                <th>OUT</th>
                                <th>AM</th>
                                <th>OUT</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${rowsHtml}
                        </tbody>
                    </table>

                    <div class="summary-row">
                        <div class="summary-box">
                            <div class="label">Total Late / Undertime</div>
                            <div class="value">${formatMinutes(payload.summary.total_late_minutes)}</div>
                        </div>
                        <div class="summary-box">
                            <div class="label">Total Overtime</div>
                            <div class="value">${formatMinutes(payload.summary.total_overtime_minutes)}</div>
                        </div>
                    </div>

                    <div class="certification">
                        I CERTIFY on my honor that the above is true and correct of the hours of work performed,
                        record of which was made duly at the time of arrival and departure from office.
                    </div>

                    <div class="signature-row">
                        <div class="signature-box">
                            <div class="signature-line">Employee Signature</div>
                        </div>
                        <div class="signature-box">
                            <div class="signature-line">Immediate Supervisor</div>
                        </div>
                    </div>
                </div>
            </body>
            </html>
        `);

        printWindow.document.close();
        printWindow.focus();

        setTimeout(function () {
            printWindow.print();
        }, 300);
    }

    function extractDayNumber(value) {
        if (!value) {
            return '';
        }

        const date = new Date(value + 'T00:00:00');
        return String(date.getDate());
    }

    function formatTimeCell(value, row) {
        if (value) {
            return escapeHtml(value);
        }

        if (isHolidayLike(row)) {
            return 'Holiday';
        }

        return '';
    }

    function isHolidayLike(row) {
        return !row.amin && !row.amout && !row.pmin && !row.pmout && row.late_total > 0;
    }

    function formatMinutes(minutes) {
        const total = Number(minutes || 0);

        if (total <= 0) {
            return '0 min';
        }

        const hours = Math.floor(total / 60);
        const mins = total % 60;

        if (hours > 0 && mins > 0) {
            return `${hours} hr ${mins} min`;
        }

        if (hours > 0) {
            return `${hours} hr`;
        }

        return `${mins} min`;
    }

    function formatMinutesLabel(minutes) {
        const total = Number(minutes || 0);

        if (total <= 0) {
            return '';
        }

        const hours = Math.floor(total / 60);
        const mins = total % 60;

        if (hours > 0 && mins > 0) {
            return `${hours} Hr ${mins} Min`;
        }

        if (hours > 0) {
            return `${hours} Hr`;
        }

        return `${mins} Min`;
    }

    function showError(message) {
        alertBox.textContent = message;
        alertBox.classList.remove('d-none');
    }

    function hideError() {
        alertBox.textContent = '';
        alertBox.classList.add('d-none');
    }

    function setLoadingState(isLoading) {
        viewButton.disabled = isLoading;

        if (isLoading) {
            viewButton.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Loading';
        } else {
            viewButton.innerHTML = '<i class="bi bi-eye me-1"></i> View';
        }
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }
})();
