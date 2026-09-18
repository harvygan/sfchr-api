const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const PAYSLIP_FILTER_STATE_KEY = 'hrmis.payslip.filter-state.v1';
const SALARY_FILTER_STATE_KEY = 'hrmis.payroll-salary.filter-state.v1';

let payslipTable = null;
let restoredPayslipFilterState = null;

$(document).ready(function () {
    initPayslipPage();
});

function initPayslipPage() {
    initPayslipTable();
    initPayslipSelect2();
    restorePayslipFilterState();
    bindPayslipEvents();
    applyPayslipPermissions();
    syncPayslipCoverageDates();

    if (!PERMISSIONS.view) {
        renderPayslipTable([]);
        return;
    }

    loadPayslipPeriods();
}

function initPayslipTable() {
    payslipTable = $('#payslipTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        columnDefs: [
            {
                targets: [3, 4, 5, 6, 7],
                className: 'text-end',
                render: function (data) {
                    return formatPayslipMoney(data);
                }
            },
            {
                targets: 8,
                orderable: false,
                searchable: false,
                className: 'text-center'
            }
        ],
        drawCallback: function () {
            const api = this.api();
            const sum = api.column(7, { page: 'current' }).data().reduce(function (a, b) {
                return toPayslipNumber(a) + toPayslipNumber(b);
            }, 0);

            const $tfoot = $(api.table().footer());
            const $cells = $tfoot.find('tr.total-row td');
            $cells.eq(7).html(formatPayslipMoney(sum));
        }
    });
}

function initPayslipSelect2() {
    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterBranch').select2({
        ...select2Config,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#filterDepartment').select2({
        ...select2Config,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#filterMonth').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterPeriod').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });

    $('#filterCoverageType').select2({
        ...select2Config,
        minimumResultsForSearch: Infinity
    });
}

function bindPayslipEvents() {
    $('#payslipSearch').on('keyup', function () {
        if (payslipTable) {
            payslipTable.search(this.value).draw();
        }
    });

    $('#btnPrintPage').on('click', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        const periodId = $('#filterPeriod').val();
        if (!periodId) {
            alert('Please select a payroll period first.');
            return;
        }

        window.open(ROUTES.printAll + '?' + buildPayslipParams(), '_blank');
    });

    $(document).on('click', '.btn-download-payslip', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        const periodId = $('#filterPeriod').val();
        if (!periodId) {
            alert('Please select a payroll period first.');
            return;
        }

        const format = String($(this).data('format') || 'csv');
        const downloadRoutes = {
            csv: ROUTES.download,
            excel: ROUTES.downloadExcel,
            word: ROUTES.downloadWord
        };
        const route = downloadRoutes[format] || ROUTES.download;

        if (!route) {
            alert('Download route is not available.');
            return;
        }

        window.location.href = route + '?' + buildPayslipParams();
    });

    $('#btnPayslipPrintSettings').on('click', function () {
        if (!PERMISSIONS.managePrintSettings) {
            return;
        }

        openPayslipPrintSettings();
    });

    $('#btnSavePayslipPrintSettings').on('click', function () {
        if (!PERMISSIONS.managePrintSettings) {
            return;
        }

        savePayslipPrintSettings();
    });

    $('#payslipLogoFile').on('change', function () {
        previewPayslipLogo(this.files && this.files[0] ? this.files[0] : null);
    });

    $('#filterBranch, #filterDepartment, #filterOnHold, #filterCoverageFrom, #filterCoverageTo').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        savePayslipFilterState();
        loadPayslips();
    });

    $('#filterMonth, #filterYear').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        syncPayslipCoverageDates();
        savePayslipFilterState();
        loadPayslipPeriods();
    });

    $('#filterPeriod').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        syncPayslipCoverageDates();
        savePayslipFilterState();
        loadPayslips();
    });

    $('#filterCoverageType').on('change', function () {
        if (!PERMISSIONS.view) {
            return;
        }
        syncPayslipCoverageDates();
        savePayslipFilterState();
        loadPayslipPeriods();
    });

    $(document).on('click', '.btn-print-payslip', function () {
        if (!PERMISSIONS.view) {
            return;
        }

        const employeeId = $(this).data('id') || 0;
        printPayslip(employeeId);
    });
}

function applyPayslipPermissions() {
    if (!PERMISSIONS.managePrintSettings) {
        $('#btnPayslipPrintSettings').hide();
    }

    if (!PERMISSIONS.download) {
        $('#payslipDownloadGroup').hide();
    }

    if (!PERMISSIONS.view) {
        $('#btnPrintPage').hide();
        $('#payslipSearch').prop('disabled', true);
        $('#filterBranch').prop('disabled', true).trigger('change.select2');
        $('#filterDepartment').prop('disabled', true).trigger('change.select2');
        $('#filterMonth').prop('disabled', true).trigger('change.select2');
        $('#filterYear').prop('disabled', true).trigger('change.select2');
        $('#filterPeriod').prop('disabled', true).trigger('change.select2');
        $('#filterCoverageType').prop('disabled', true).trigger('change.select2');
        $('#filterCoverageFrom').prop('disabled', true);
        $('#filterCoverageTo').prop('disabled', true);
        $('#filterOnHold').prop('disabled', true);
    }
}

function buildPayslipParams() {
    return $.param({
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        period_id: $('#filterPeriod').val(),
        payroll_coverage_type: $('#filterCoverageType').val() || 'cutoff',
        base_date_from: $('#filterCoverageFrom').val() || '',
        base_date_to: $('#filterCoverageTo').val() || '',
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    });
}

function setPayslipSelectValue(selector, value) {
    if (value === undefined || value === null) {
        return;
    }

    const $select = $(selector);
    const hasOption = $select.find('option').filter(function () {
        return String(this.value) === String(value);
    }).length > 0;

    if (!hasOption) {
        return;
    }

    $select.val(value).trigger('change.select2');
}

function restorePayslipFilterState() {
    let saved = null;

    try {
        saved = JSON.parse(window.localStorage.getItem(PAYSLIP_FILTER_STATE_KEY) || 'null');

        if (!saved || typeof saved !== 'object') {
            const payrollState = JSON.parse(window.localStorage.getItem(SALARY_FILTER_STATE_KEY) || 'null');
            if (payrollState && typeof payrollState === 'object') {
                saved = {
                    branch: payrollState.branch,
                    department: payrollState.department,
                    month: payrollState.month,
                    year: payrollState.year,
                    period: payrollState.cutoff,
                    coverageType: payrollState.coverageType,
                    coverageFrom: payrollState.coverageFrom,
                    coverageTo: payrollState.coverageTo,
                    onHold: payrollState.onHold
                };
            }
        }
    } catch (error) {
        return false;
    }

    if (!saved || typeof saved !== 'object') {
        return false;
    }

    restoredPayslipFilterState = saved;

    setPayslipSelectValue('#filterBranch', saved.branch);
    setPayslipSelectValue('#filterDepartment', saved.department);
    setPayslipSelectValue('#filterMonth', saved.month);
    setPayslipSelectValue('#filterYear', saved.year);
    setPayslipSelectValue('#filterCoverageType', saved.coverageType);

    if (typeof saved.coverageFrom === 'string') {
        $('#filterCoverageFrom').val(saved.coverageFrom);
    }

    if (typeof saved.coverageTo === 'string') {
        $('#filterCoverageTo').val(saved.coverageTo);
    }

    if (saved.onHold !== undefined) {
        $('#filterOnHold').prop('checked', saved.onHold === true || saved.onHold === 1 || saved.onHold === '1');
    }

    return true;
}

function savePayslipFilterState() {
    const state = {
        branch: String($('#filterBranch').val() || ''),
        department: String($('#filterDepartment').val() || ''),
        month: String($('#filterMonth').val() || ''),
        year: String($('#filterYear').val() || ''),
        period: String($('#filterPeriod').val() || ''),
        coverageType: String($('#filterCoverageType').val() || 'cutoff'),
        coverageFrom: String($('#filterCoverageFrom').val() || ''),
        coverageTo: String($('#filterCoverageTo').val() || ''),
        onHold: $('#filterOnHold').is(':checked')
    };

    restoredPayslipFilterState = state;

    try {
        window.localStorage.setItem(PAYSLIP_FILTER_STATE_KEY, JSON.stringify(state));
    } catch (error) {
        // Payslip remains usable when browser storage is unavailable.
    }
}

function computePayslipCoverageDates() {
    const month = parseInt($('#filterMonth').val(), 10);
    const year = parseInt($('#filterYear').val(), 10);
    const period = String($('#filterPeriod').val() || '1');
    const coverageType = String($('#filterCoverageType').val() || 'cutoff');

    if (!month || !year) {
        return { fromDate: '', toDate: '' };
    }

    const monthPadded = String(month).padStart(2, '0');
    const daysInMonth = new Date(year, month, 0).getDate();

    if (coverageType === 'weekly') {
        const week = Math.min(Math.max(parseInt(period, 10) || 1, 1), 5);
        const startDay = ((week - 1) * 7) + 1;
        const endDay = Math.min(startDay + 6, daysInMonth);

        if (startDay > daysInMonth) {
            return { fromDate: '', toDate: '' };
        }

        return {
            fromDate: `${year}-${monthPadded}-${String(startDay).padStart(2, '0')}`,
            toDate: `${year}-${monthPadded}-${String(endDay).padStart(2, '0')}`
        };
    }

    if (period === '1') {
        return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-15` };
    }

    if (period === '2') {
        return { fromDate: `${year}-${monthPadded}-16`, toDate: `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}` };
    }

    return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}` };
}

function syncPayslipCoverageDates() {
    const dates = computePayslipCoverageDates();

    $('.payslip-coverage-range').show();

    if (!$('#filterCoverageFrom').val()) {
        $('#filterCoverageFrom').val(dates.fromDate);
    }

    if (!$('#filterCoverageTo').val()) {
        $('#filterCoverageTo').val(dates.toDate);
    }
}

function loadPayslipPeriods() {
    requestPayslipAjax({
        method: 'GET',
        url: ROUTES.periods,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            payroll_coverage_type: $('#filterCoverageType').val() || 'cutoff'
        },
        successCallback: function (response) {
            renderPayslipPeriods(response?.data || []);
            loadPayslips();
        },
        errorCallback: function (xhr) {
            renderPayslipPeriods([]);
            renderPayslipTable([]);
            handlePayslipAjaxError(xhr);
        }
    });
}

function renderPayslipPeriods(rows) {
    const select2Config = {
        width: 'resolve',
        dropdownAutoWidth: false,
        minimumResultsForSearch: Infinity
    };

    const $period = $('#filterPeriod');
    const previous = $period.val();

    if ($period.hasClass('select2-hidden-accessible')) {
        $period.select2('destroy');
    }

    $period.empty();

    if (!Array.isArray(rows) || !rows.length) {
        $period.append('<option value="">No period</option>');
    } else {
        rows.forEach(function (row, index) {
            const savedPeriod = restoredPayslipFilterState?.period;
            const selected = savedPeriod
                ? String(savedPeriod) === String(row.id)
                : (previous ? String(previous) === String(row.id) : index === 0);

            $period.append(
                $('<option>', {
                    value: row.id,
                    text: row.title,
                    selected: selected
                })
            );
        });
    }

    $period.select2(select2Config);
    syncPayslipCoverageDates();
    savePayslipFilterState();
}

function loadPayslips() {
    const periodId = $('#filterPeriod').val();

    if (!periodId) {
        renderPayslipTable([]);
        return;
    }

    requestPayslipAjax({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            period_id: periodId,
            payroll_coverage_type: $('#filterCoverageType').val() || 'cutoff',
            base_date_from: $('#filterCoverageFrom').val() || '',
            base_date_to: $('#filterCoverageTo').val() || '',
            on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
        },
        successCallback: function (response) {
            renderPayslipTable(response?.data || []);
        },
        errorCallback: function (xhr) {
            renderPayslipTable([]);
            handlePayslipAjaxError(xhr);
        }
    });
}

function renderPayslipTable(rows) {
    const data = Array.isArray(rows) ? rows : [];

    payslipTable.clear();

    data.forEach(function (row, index) {
        const accountNo = row.acct_no ?? 'N/A';
        const employeeName = row.employee_name ?? 'Unknown';
        const actionHtml = PERMISSIONS.view
            ? `
                <div class="d-flex justify-content-center">
                    <button class="btn btn-sm btn-success ps-action-btn btn-print-payslip" data-id="${row.id ?? 0}">
                        <i class="bi bi-printer"></i> Print
                    </button>
                </div>
            `
            : '';

        payslipTable.row.add([
            index + 1,
            escapePayslipHtml(accountNo),
            escapePayslipHtml(employeeName),
            toPayslipNumber(row.salary),
            toPayslipNumber(row.overtime),
            toPayslipNumber(row.benefits),
            toPayslipNumber(row.deduction),
            toPayslipNumber(row.total),
            actionHtml
        ]);
    });

    payslipTable.draw(false);
}

function printPayslip(employeeId) {
    const periodId = $('#filterPeriod').val();

    if (!periodId) {
        alert('Please select a payroll period first.');
        return;
    }

    const printUrl = String(ROUTES.print || '').replace('__EMPLOYEE_ID__', employeeId);
    window.open(printUrl + '?' + buildPayslipParams(), '_blank');
}

function openPayslipPrintSettings() {
    if (!PERMISSIONS.managePrintSettings || !ROUTES.printSettings) {
        return;
    }

    requestPayslipAjax({
        method: 'GET',
        url: ROUTES.printSettings,
        successCallback: function (response) {
            const data = response?.data || {};
            const $form = $('#payslipPrintSettingsForm');

            Object.keys(data).forEach(function (key) {
                const $field = $form.find(`[name="${key}"]`);
                if (!$field.length || key === 'show_logo' || key === 'logo_file') {
                    return;
                }
                $field.val(data[key] ?? '');
            });

            $('#payslipLogoFile').val('');
            $('#payslipLogoPreview').attr('src', data.logo_url || '');
            $('#payslipCurrentLogoName').text(data.logo_file_name ? `Current: ${data.logo_file_name}` : '');
            $('#payslipShowLogo').prop('checked', !!data.show_logo);
            $('#payslipPrintSettingsModal').modal('show');
        },
        errorCallback: handlePayslipAjaxError
    });
}

function savePayslipPrintSettings() {
    if (!PERMISSIONS.managePrintSettings || !ROUTES.savePrintSettings) {
        return;
    }

    const $button = $('#btnSavePayslipPrintSettings');
    const originalHtml = $button.html();
    const formData = new FormData(document.getElementById('payslipPrintSettingsForm'));
    formData.set('show_logo', $('#payslipShowLogo').is(':checked') ? 1 : 0);
    formData.set('_token', CSRF);

    $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');

    $.ajax({
        type: 'POST',
        url: ROUTES.savePrintSettings,
        data: formData,
        processData: false,
        contentType: false,
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
        success: function (response) {
            $('#payslipPrintSettingsModal').modal('hide');
            Swal.fire({
                icon: 'success',
                title: 'Saved',
                text: response?.message || 'Payslip print settings saved.',
                confirmButtonText: 'OK'
            });
            $button.prop('disabled', false).html(originalHtml);
        },
        error: function (xhr) {
            handlePayslipAjaxError(xhr);
            $button.prop('disabled', false).html(originalHtml);
        }
    });
}

function previewPayslipLogo(file) {
    if (!file) {
        return;
    }

    const reader = new FileReader();
    reader.onload = function (event) {
        $('#payslipLogoPreview').attr('src', event.target.result || '');
        $('#payslipCurrentLogoName').text(`Selected: ${file.name}`);
    };
    reader.readAsDataURL(file);
}

function requestPayslipAjax(options) {
    if (typeof ajaxRequest === 'function') {
        ajaxRequest(options);
        return;
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
        success: function (response) {
            if (typeof options.successCallback === 'function') {
                options.successCallback(response);
            }
        },
        error: function (xhr) {
            if (typeof options.errorCallback === 'function') {
                options.errorCallback(xhr);
            }
        },
        complete: function () {
            if (typeof options.completeCallback === 'function') {
                options.completeCallback();
            }
        }
    });
}

function handlePayslipAjaxError(xhr) {
    if (xhr && xhr.status === 401) {
        alert('Your session has expired. Please log in again.');
        window.location.reload();
        return;
    }

    if (xhr && xhr.status === 403) {
        alert('You are not authorized to access this report.');
        return;
    }

    if (xhr && xhr.status === 422) {
        return;
    }

    alert('An error occurred while loading payslip data.');
}

function toPayslipNumber(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(number) ? 0 : number;
}

function formatPayslipMoney(value) {
    return toPayslipNumber(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function escapePayslipHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
