const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let benefitsDT = null;

function ajaxRequestCompat(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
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

function toNumber(value) {
    const cleaned = String(value ?? '').replace(/,/g, '').trim();
    const num = parseFloat(cleaned);
    return Number.isNaN(num) ? 0 : num;
}

function formatMoney(value) {
    return toNumber(value).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const options = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if (!$('#filterBranch').hasClass('select2-hidden-accessible')) {
        $('#filterBranch').select2({
            ...options,
            placeholder: 'All Branch',
            allowClear: true
        });
    }

    if (!$('#filterDepartment').hasClass('select2-hidden-accessible')) {
        $('#filterDepartment').select2({
            ...options,
            placeholder: 'All Department',
            allowClear: true
        });
    }

    if (!$('#filterPeriod').hasClass('select2-hidden-accessible')) {
        $('#filterPeriod').select2({
            ...options,
            minimumResultsForSearch: Infinity
        });
    }
}

function loadBranches() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.branches,
        data: {},
        successCallback: function (res) {
            const rows = res.data || [];
            const $branch = $('#filterBranch');
            const current = $branch.val();

            $branch.empty().append('<option value="">All Branch</option>');

            rows.forEach(function (row) {
                $branch.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            if (current && $branch.find(`option[value="${current}"]`).length) {
                $branch.val(current);
            } else {
                $branch.val('');
            }

            if ($.fn.select2) {
                if (!$branch.hasClass('select2-hidden-accessible')) {
                    $branch.select2({
                        width: 'resolve',
                        dropdownAutoWidth: false,
                        placeholder: 'All Branch',
                        allowClear: true
                    });
                } else {
                    $branch.trigger('change.select2');
                }
            }
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load branches.', 'error');
        }
    });
}

function loadDepartments() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.departments,
        data: {
            branch_id: $('#filterBranch').val()
        },
        successCallback: function (res) {
            const rows = res.data || [];
            const $department = $('#filterDepartment');
            const current = $department.val();

            $department.empty().append('<option value="">All Department</option>');

            rows.forEach(function (row) {
                $department.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            if (current && $department.find(`option[value="${current}"]`).length) {
                $department.val(current);
            } else {
                $department.val('');
            }

            if ($.fn.select2) {
                if (!$department.hasClass('select2-hidden-accessible')) {
                    $department.select2({
                        width: 'resolve',
                        dropdownAutoWidth: false,
                        placeholder: 'All Department',
                        allowClear: true
                    });
                } else {
                    $department.trigger('change.select2');
                }
            }
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load departments.', 'error');
        }
    });
}

function loadBenefits() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            period: $('#filterPeriod').val()
        },
        successCallback: function (res) {
            renderBenefits(res.data || { headers: [], rows: [] });
        },
        errorCallback: function (xhr) {
            renderBenefits({ headers: [], rows: [] });
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load employee benefits.', 'error');
        }
    });
}

function renderBenefits(payload) {
    const headers = payload.headers || [];
    const rows = payload.rows || [];

    const $theadRow = $('#headerRow');
    const $tbody = $('#benefitsTable tbody');

    $theadRow.find('th.dynamic-col, th.total-col').remove();

    headers.forEach(function (header) {
        $theadRow.append(`
            <th class="dynamic-col text-end">
                <div class="head-benefit">
                    <span class="title">${escapeHtml(header.name)}</span>
                    <span class="meta">${escapeHtml(header.code || '')}</span>
                </div>
            </th>
        `);
    });

    $theadRow.append(`
        <th class="total-col text-end">
            <div class="head-benefit">
                <span class="title">Total</span>
                <span class="meta">Scheduled Benefits</span>
            </div>
        </th>
    `);

    if (benefitsDT) {
        benefitsDT.destroy();
        benefitsDT = null;
    }

    $tbody.empty();

    if (!rows.length) {
        $tbody.html(`
            <tr>
                <td colspan="${headers.length + 3}" class="table-empty">
                    No employees found for the selected filter.
                </td>
            </tr>
        `);

        $('#benefitsSummary').text(`0 employee(s), ${headers.length} scheduled benefit(s).`);
        return;
    }

    rows.forEach(function (emp) {
        let rowHtml = `
            <tr>
                <td class="sticky-col-1 text-center fw-semibold">${escapeHtml(emp.ecode ?? emp.id)}</td>
                <td class="sticky-col-2">
                    <div class="name-cell">${escapeHtml(emp.name)}</div>
                </td>
        `;

        headers.forEach(function (header) {
            const amount = emp.benefits && emp.benefits[header.id] !== undefined
                ? emp.benefits[header.id]
                : 0;

            const disabled = PERMISSIONS.edit ? '' : 'disabled';

            rowHtml += `
                <td class="text-end">
                    <input
                        type="number"
                        class="form-control form-control-sm benefit-input"
                        step="0.01"
                        min="0"
                        value="${toNumber(amount)}"
                        data-employee-id="${emp.id}"
                        data-benefit-id="${header.id}"
                        data-original="${toNumber(amount)}"
                        ${disabled}
                    >
                </td>
            `;
        });

        rowHtml += `
                <td class="text-end text-total">${formatMoney(emp.total || 0)}</td>
            </tr>
        `;

        $tbody.append(rowHtml);
    });

    benefitsDT = $('#benefitsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        pageLength: 25,
        autoWidth: false,
        info: true,
        scrollX: false,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: {
            emptyTable: 'No employee records found.'
        },
        columnDefs: [
            { targets: '_all', defaultContent: '' }
        ]
    });

    $('#benefitsSearch').trigger('keyup');
    $('#benefitsSummary').text(`${rows.length} employee(s), ${headers.length} scheduled benefit(s).`);
}

function saveBenefitCell($input) {
    if (!PERMISSIONS.edit) {
        return;
    }

    const employeeId = $input.data('employee-id');
    const benefitId = $input.data('benefit-id');
    const value = toNumber($input.val());
    const original = toNumber($input.attr('data-original'));

    if (!employeeId || !benefitId) return;
    if (value === original) return;

    $input.removeClass('is-saved is-error').addClass('is-saving');

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.saveCell,
        data: {
            _token: CSRF,
            employee_id: employeeId,
            benefit_id: benefitId,
            amount: value,
            period: $('#filterPeriod').val()
        },
        successCallback: function (res) {
            $input.removeClass('is-saving is-error').addClass('is-saved');
            $input.attr('data-original', value);

            const $row = $input.closest('tr');
            $row.find('.text-total').text(formatMoney(res.data?.row_total ?? 0));

            setTimeout(function () {
                $input.removeClass('is-saved');
            }, 1200);
        },
        errorCallback: function (xhr) {
            $input.removeClass('is-saving is-saved').addClass('is-error');

            const msg = xhr?.responseJSON?.message || 'Failed to save benefit amount.';
            Swal.fire('Error', msg, 'error');

            setTimeout(function () {
                $input.removeClass('is-error');
                $input.val(original);
            }, 1800);
        }
    });
}

function bindEvents() {
    $('#benefitsSearch').on('keyup', function () {
        if (benefitsDT) {
            benefitsDT.search(this.value).draw();
        }
    });

    $('#filterBranch').on('change', function () {
        loadDepartments();
        loadBenefits();
    });

    $('#filterDepartment, #filterPeriod').on('change', function () {
        loadBenefits();
    });

    $(document).on('input', '.benefit-input', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const $input = $(this);
        clearTimeout($input.data('timer'));

        const timer = setTimeout(function () {
            saveBenefitCell($input);
        }, 700);

        $input.data('timer', timer);
    });

    $(document).on('blur', '.benefit-input', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const $input = $(this);
        clearTimeout($input.data('timer'));
        saveBenefitCell($input);
    });
}

$(document).ready(function () {
    initSelect2();
    bindEvents();

    if (PERMISSIONS.view) {
        loadBranches();
        loadDepartments();
        loadBenefits();
    }
});