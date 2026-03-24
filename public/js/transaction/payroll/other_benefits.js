const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let obDT = null;
let obGenerateModal = null;
let obColumns = [];
let obRows = [];
let obLoadTimer = null;

$(document).ready(function () {
    obGenerateModal = document.getElementById('otherBenefitsGenerateModal')
        ? new bootstrap.Modal(document.getElementById('otherBenefitsGenerateModal'))
        : null;

    bindOtherBenefitsEvents();
    initOtherBenefitsSelect2();

    if (!PERMISSIONS.view) {
        renderOtherBenefitsTable([], []);
        return;
    }

    Promise.all([loadObBranches(), loadObDepartments()]).finally(function () {
        initOtherBenefitsSelect2();
        syncOtherBenefitsGenerateFilters();
        bindFilterChangeEvents();
        loadOtherBenefits();
    });
});

function bindOtherBenefitsEvents() {
    $('#obSearch').on('keyup', function () {
        if (obDT) {
            obDT.search(this.value).draw();
        }
    });

    $('#obBonusEnabled').on('change', function () {
        $('#obBonusAmount').prop('disabled', !this.checked);
        if (!this.checked) {
            $('#obBonusAmount').val('0.00');
        }
    });

    $('#btnOpenOtherBenefitsGenerate').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        openOtherBenefitsGenerateModal();
    });

    $('#btnStoreOtherBenefits').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        storeOtherBenefits();
    });

    $(document).on('click', '.btnObDownload', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        const type = $(this).data('type') || '';
        if (!type) {
            return;
        }

        obDownload(type);
    });

    $('#btnObPrint').on('click', function () {
        obPrint();
    });

    $(document).on('click', '.btnOpenSingleGenerate', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        const employeeId = $(this).data('employee-id') || '';
        const employeeName = $(this).data('employee-name') || '';
        openOtherBenefitsGenerateModal(employeeId, employeeName);
    });
}

function bindFilterChangeEvents() {
    $('#obBranch, #obDept, #obMonth, #obYear, #obType, #obOnHold').on('change', autoLoadOtherBenefits);
}

function initOtherBenefitsSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = { width: 'resolve', dropdownAutoWidth: false };

    $('#obBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#obDept').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#obMonth, #obYear, #obType').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#obGenBranch').select2({
        ...s2Base,
        dropdownParent: $('#otherBenefitsGenerateModal'),
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#obGenDept').select2({
        ...s2Base,
        dropdownParent: $('#otherBenefitsGenerateModal'),
        placeholder: 'All Department',
        allowClear: true
    });

    $('#obGenMonth, #obGenYear, #obGenType').select2({
        ...s2Base,
        dropdownParent: $('#otherBenefitsGenerateModal'),
        minimumResultsForSearch: Infinity
    });
}

function ajaxRequestSafe(options) {
    if (typeof ajaxRequest === 'function') {
        ajaxRequest(options);
        return;
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'Accept': 'application/json'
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
        }
    });
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function showSwal(icon, title, text) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({ icon, title, text });
        return;
    }

    alert(text || title);
}

function loadObBranches() {
    return new Promise(function (resolve) {
        ajaxRequestSafe({
            method: 'GET',
            url: ROUTES.branches,
            data: {},
            successCallback: function (res) {
                const rows = res?.data || [];
                const $branch = $('#obBranch');
                const $genBranch = $('#obGenBranch');

                $branch.empty().append('<option value="">All Branch</option>');
                $genBranch.empty().append('<option value="">All Branch</option>');

                rows.forEach(function (row) {
                    const option = `<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`;
                    $branch.append(option);
                    $genBranch.append(option);
                });

                if ($.fn.select2) {
                    $branch.trigger('change.select2');
                    $genBranch.trigger('change.select2');
                }

                resolve();
            },
            errorCallback: function () {
                resolve();
            }
        });
    });
}

function loadObDepartments() {
    return new Promise(function (resolve) {
        ajaxRequestSafe({
            method: 'GET',
            url: ROUTES.departments,
            data: {},
            successCallback: function (res) {
                const rows = res?.data || [];
                const $dept = $('#obDept');
                const $genDept = $('#obGenDept');

                $dept.empty().append('<option value="">All Department</option>');
                $genDept.empty().append('<option value="">All Department</option>');

                rows.forEach(function (row) {
                    const option = `<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`;
                    $dept.append(option);
                    $genDept.append(option);
                });

                if ($.fn.select2) {
                    $dept.trigger('change.select2');
                    $genDept.trigger('change.select2');
                }

                resolve();
            },
            errorCallback: function () {
                resolve();
            }
        });
    });
}

function getOtherBenefitsFilters() {
    return {
        branch: $('#obBranch').val() || '',
        department: $('#obDept').val() || '',
        month: $('#obMonth').val() || '',
        year: $('#obYear').val() || '',
        type: $('#obType').val() || '',
        on_hold: $('#obOnHold').is(':checked') ? 1 : 0
    };
}

function syncOtherBenefitsGenerateFilters() {
    $('#obGenBranch').val($('#obBranch').val()).trigger('change');
    $('#obGenDept').val($('#obDept').val()).trigger('change');
    $('#obGenMonth').val($('#obMonth').val()).trigger('change');
    $('#obGenYear').val($('#obYear').val()).trigger('change');
    $('#obGenType').val($('#obType').val()).trigger('change');
}

function autoLoadOtherBenefits() {
    clearTimeout(obLoadTimer);

    obLoadTimer = setTimeout(function () {
        loadOtherBenefits();
    }, 180);
}

function openOtherBenefitsGenerateModal(employeeId = '', employeeName = '') {
    syncOtherBenefitsGenerateFilters();

    $('#obGenerateEmployeeId').val(employeeId || '');
    $('#obBonusEnabled').prop('checked', false).trigger('change');
    $('#obWithTax').prop('checked', false);
    $('#obForRegular').prop('checked', true);
    $('#obForProbationary').prop('checked', false);
    $('#obBaseFull').prop('checked', true);

    if (employeeId) {
        $('#otherBenefitsGenerateModalTitle').text('Generate Benefits');
        $('#obSingleEmployeeWrap').show();
        $('#obSingleEmployeeName').text(employeeName || 'Employee');
        $('#obBatchScopeWrap').hide();
        $('#obStatusScopeWrap').hide();
    } else {
        $('#otherBenefitsGenerateModalTitle').text('Generate Other Benefits');
        $('#obSingleEmployeeWrap').hide();
        $('#obSingleEmployeeName').text('');
        $('#obBatchScopeWrap').show();
        $('#obStatusScopeWrap').show();
    }

    obGenerateModal?.show();
}

function otherBenefitsGeneratePayload() {
    const singleEmployeeId = $('#obGenerateEmployeeId').val() || '';

    return {
        employee_id: singleEmployeeId,
        branch: singleEmployeeId ? '' : ($('#obGenBranch').val() || ''),
        department: singleEmployeeId ? '' : ($('#obGenDept').val() || ''),
        month: $('#obGenMonth').val(),
        year: $('#obGenYear').val(),
        type: $('#obGenType').val(),
        on_hold: $('#obOnHold').is(':checked') ? 1 : 0,
        generate_employee_id: singleEmployeeId,
        for_regular: singleEmployeeId ? 1 : ($('#obForRegular').is(':checked') ? 1 : 0),
        for_probationary: singleEmployeeId ? 0 : ($('#obForProbationary').is(':checked') ? 1 : 0),
        base_on: $('input[name="obBaseOn"]:checked').val() || 'full',
        bonus_enabled: $('#obBonusEnabled').is(':checked') ? 1 : 0,
        bonus_amount: $('#obBonusEnabled').is(':checked') ? ($('#obBonusAmount').val() || 0) : 0,
        with_tax: $('#obWithTax').is(':checked') ? 1 : 0
    };
}

function loadOtherBenefits() {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.load,
        data: getOtherBenefitsFilters(),
        successCallback: function (res) {
            const payload = res?.data || {};
            obColumns = payload.columns || [];
            obRows = payload.rows || [];
            renderOtherBenefitsTable(obColumns, obRows);
        },
        errorCallback: function (xhr) {
            renderOtherBenefitsTable([], []);
            showSwal('error', 'Error', xhr?.responseJSON?.message || 'Unable to load other benefits.');
        }
    });
}

function renderOtherBenefitsTable(columns, rows) {
    const $thead = $('#obTable thead');
    const $tbody = $('#obTable tbody');

    let header = '<tr><th style="width:70px;">No.</th><th style="min-width:280px;">Name</th>';

    columns.forEach(function (column) {
        header += `<th style="width:160px; text-align:right;">${escapeHtml(column.label || '')}</th>`;
    });

    header += '<th style="width:160px; text-align:right;">Total</th></tr>';
    $thead.html(header);

    let body = '';

    rows.forEach(function (row, index) {
        body += '<tr>';
        body += `<td>${index + 1}</td>`;
        body += `
            <td>
                <button
                    type="button"
                    class="employee-pill btnOpenSingleGenerate"
                    data-employee-id="${escapeHtml(row.employee_id || '')}"
                    data-employee-name="${escapeHtml(row.employee_name || '')}"
                    ${!PERMISSIONS.create ? 'disabled' : ''}
                >
                    ${escapeHtml(row.employee_name || '')}
                </button>
            </td>
        `;

        columns.forEach(function (column) {
            const cell = row.cells?.[column.key];
            body += `<td class="text-end"><span class="value-pill">${escapeHtml(cell?.text || '0.00')}</span></td>`;
        });

        body += `<td class="text-end"><span class="value-pill">${escapeHtml(row.total_text || '0.00')}</span></td>`;
        body += '</tr>';
    });

    if (!rows.length) {
        body = `<tr><td colspan="${columns.length + 3}" class="text-center text-muted py-4">No employee rows found.</td></tr>`;
    }

    $tbody.html(body);

    if (obDT) {
        obDT.destroy();
    }

    obDT = $('#obTable').DataTable({
        destroy: true,
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        pageLength: 25,
        dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No employees found.' }
    });

    if ($('#obSearch').val()) {
        obDT.search($('#obSearch').val()).draw();
    }
}

function storeOtherBenefits() {
    ajaxRequestSafe({
        method: 'POST',
        url: ROUTES.store,
        data: otherBenefitsGeneratePayload(),
        successCallback: function (res) {
            showSwal('success', 'Generated', res?.message || 'Other benefits generated.');
            obGenerateModal?.hide();

            $('#obMonth').val($('#obGenMonth').val()).trigger('change');
            $('#obYear').val($('#obGenYear').val()).trigger('change');
            $('#obType').val($('#obGenType').val()).trigger('change');

            loadOtherBenefits();
        },
        errorCallback: function (xhr) {
            showSwal('error', 'Error', xhr?.responseJSON?.error || xhr?.responseJSON?.message || 'Generate failed.');
        }
    });
}

function obDownload(type) {
    const qs = new URLSearchParams(getOtherBenefitsFilters()).toString();
    const url = String(ROUTES.downloadBase || '').replace('TYPE', type) + '?' + qs;
    window.location.href = url;
}

function obPrint() {
    const qs = new URLSearchParams(getOtherBenefitsFilters()).toString();
    window.open(`${ROUTES.print}?${qs}`, '_blank');
}