const LEAVE_CREDIT_INDIVIDUAL_CFG = window.pageConfig || {};
const LEAVE_CREDIT_INDIVIDUAL_ROUTES = LEAVE_CREDIT_INDIVIDUAL_CFG.routes || {};
const LEAVE_CREDIT_INDIVIDUAL_PERMISSIONS = LEAVE_CREDIT_INDIVIDUAL_CFG.permissions || {};
const LEAVE_CREDIT_INDIVIDUAL_CSRF = LEAVE_CREDIT_INDIVIDUAL_CFG.csrfToken || '';

let summaryTable = null;
let sickTable = null;
let vacationTable = null;
let silTable = null;
let employeeTable = null;
let employeeModalInstance = null;

$(document).ready(function () {
    const toNum = (value) => {
        const number = Number(String(value ?? 0).replace(/,/g, ''));
        return Number.isNaN(number) ? 0 : number;
    };

    const numFmt = (value) => {
        return toNum(value).toLocaleString(undefined, {
            minimumFractionDigits: 3,
            maximumFractionDigits: 3
        });
    };

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function applyPermissions() {
        if (!LEAVE_CREDIT_INDIVIDUAL_PERMISSIONS.view) {
            $('#lciSearch').prop('disabled', true);
            $('#btnPickEmployee').prop('disabled', true);
            $('#filterYear').prop('disabled', true);
        }

        if (!LEAVE_CREDIT_INDIVIDUAL_PERMISSIONS.download) {
            $('#btnDownload').prop('disabled', true).hide();
        }

        if (!LEAVE_CREDIT_INDIVIDUAL_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function initTables() {
        summaryTable = $('#summaryTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: 't',
            columnDefs: [
                {
                    targets: [3, 4, 5, 6, 7, 8, 9, 10],
                    className: 'text-end'
                }
            ]
        });

        sickTable = $('#sickTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: 't',
            columnDefs: [
                {
                    targets: [2],
                    className: 'text-end',
                    render: function (data) {
                        return numFmt(data);
                    }
                }
            ]
        });

        vacationTable = $('#vacationTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: 't',
            columnDefs: [
                {
                    targets: [2],
                    className: 'text-end',
                    render: function (data) {
                        return numFmt(data);
                    }
                }
            ]
        });

        silTable = $('#silTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: 't',
            columnDefs: [
                {
                    targets: [2],
                    className: 'text-end',
                    render: function (data) {
                        return numFmt(data);
                    }
                }
            ]
        });

        employeeTable = $('#employeeTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: true,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: 't',
            columnDefs: [
                {
                    targets: -1,
                    orderable: false,
                    searchable: false,
                    className: 'text-center'
                }
            ]
        });

        [summaryTable, sickTable, vacationTable, silTable, employeeTable]
            .forEach(table => window.LeaveCreditDataTableFooter?.bind(table));

    }

    function initSelect2() {
        const s2 = {
            width: 'resolve',
            dropdownAutoWidth: false
        };

        if (!$.fn.select2) return;

        $('#filterYear').select2({
            ...s2,
            minimumResultsForSearch: Infinity
        });

        $('#empFilterBranch').select2({
            ...s2,
            placeholder: 'All Branch',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });

        $('#empFilterDepartment').select2({
            ...s2,
            placeholder: 'All Department',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });
    }

    function initModal() {
        const modalEl = document.getElementById('employeeModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            employeeModalInstance = new bootstrap.Modal(modalEl);

            $(modalEl).on('shown.bs.modal', function () {
                employeeTable.columns.adjust().draw(false);
            });
        }
    }

    function ajaxSend(options) {
        if (typeof ajaxRequest === 'function') {
            ajaxRequest({
                method: options.method,
                url: options.url,
                data: options.data,
                successCallback: options.success,
                errorCallback: options.error
            });
            return;
        }

        $.ajax({
            method: options.method,
            url: options.url,
            data: options.data,
            headers: {
                'X-CSRF-TOKEN': LEAVE_CREDIT_INDIVIDUAL_CSRF
            },
            success: options.success,
            error: options.error
        });
    }

    function getActiveTabKey() {
        const id = document.querySelector('#lciTabs .nav-link.active')?.id;

        if (id === 'tab-sl') return 'sl';
        if (id === 'tab-vl') return 'vl';
        if (id === 'tab-sil') return 'sil';
        return 'summary';
    }

    function getActiveTable() {
        const activeTab = getActiveTabKey();

        if (activeTab === 'sl') return sickTable;
        if (activeTab === 'vl') return vacationTable;
        if (activeTab === 'sil') return silTable;
        return summaryTable;
    }

    function renderSummary(rows) {
        summaryTable.clear();

        renderCanonicalSummary(rows[0] || null);

        rows.forEach((row, index) => {
            summaryTable.row.add([
                index + 1,
                escapeHtml(row.employee_name ?? ''),
                `<div class="fw-semibold">${escapeHtml(row.status ?? 'Not Initialized')}</div>
                 <small class="text-muted">${escapeHtml(row.source_display ?? row.source_label ?? row.policy_name_snapshot ?? '—')}</small>`,
                bucketCell(row.opening_vl, row.opening_sl, row.opening_sil, row.is_sil_aware),
                bucketCell(row.accrued_vl, row.accrued_sl, row.accrued_sil, row.is_sil_aware),
                bucketCell(row.adjustment_vl, row.adjustment_sl, row.adjustment_sil, row.is_sil_aware),
                bucketCell(row.earned_vl, row.earned_sl, row.earned_sil, row.is_sil_aware),
                bucketCell(row.consumed_vl, row.consumed_sl, row.consumed_sil, row.is_sil_aware),
                bucketCell(row.monetized_vl, row.monetized_sl, row.monetized_sil, row.is_sil_aware),
                bucketCell(row.remaining_vl, row.remaining_sl, row.remaining_sil, row.is_sil_aware),
                bucketCell(row.available_vl, row.available_sl, row.available_sil, row.is_sil_aware),
                `PHP ${toNum(row.remaining_leave_value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`,
                escapeHtml(row.as_of_date ?? '—')
            ]);
        });

        summaryTable.draw();
    }

    function renderCanonicalSummary(row) {
        const panel = $('#lciCanonicalSummary');
        if (!row) {
            panel.addClass('d-none');
            return;
        }

        const setText = (selector, value) => $(selector).text(value === null || value === undefined || value === '' ? '—' : value);
        const number = (value) => value === null || value === undefined ? '—' : numFmt(value);

        $('#lciSummaryEmployee').text(row.employee_name || '');
        setText('#lciAuthorityState', row.authority_state || row.status || 'Not Initialized');
        setText('#lciPolicy', row.policy_name_snapshot || 'Not Initialized');
        setText('#lciPolicyRevision', row.policy_revision_id);
        setText('#lciAuthorityRevision', row.authority_revision);
        setText('#lciEntitlement', number(row.entitlement));
        setText('#lciConsumed', number(row.consumed));
        setText('#lciFunded', number(row.funded));
        setText('#lciUnfunded', number(row.unfunded));
        setText('#lciReserved', number(row.reserved));
        setText('#lciAvailable', number(row.available));
        setText('#lciAsOf', row.as_of_date);
        panel.removeClass('d-none');
    }

    function displayNum(value) {
        return value === null || value === undefined || value === '' ? '—' : numFmt(value);
    }

    function pairCell(vl, sl) {
        return `<div>VL: ${displayNum(vl)}</div><div>SL: ${displayNum(sl)}</div>`;
    }

    function bucketCell(vl, sl, sil, isSilAware) {
        const legacy = pairCell(vl, sl);
        return isSilAware ? `${legacy}<div>SIL: ${displayNum(sil)}</div>` : legacy;
    }

    function renderSick(rows) {
        sickTable.clear();

        rows.forEach((row, index) => {
            sickTable.row.add([
                index + 1,
                row.employee_name ?? '',
                toNum(row.sick_leave ?? 0)
            ]);
        });

        sickTable.draw();
    }

    function renderVacation(rows) {
        vacationTable.clear();

        rows.forEach((row, index) => {
            vacationTable.row.add([
                index + 1,
                row.employee_name ?? '',
                toNum(row.vacation_leave ?? 0)
            ]);
        });

        vacationTable.draw();
    }

    function renderSil(rows) {
        silTable.clear();

        rows.forEach((row, index) => {
            silTable.row.add([
                index + 1,
                row.employee_name ?? '',
                toNum(row.sil_leave ?? 0)
            ]);
        });

        silTable.draw();
    }

    function renderEmployees(rows) {
        employeeTable.clear();

        rows.forEach((row, index) => {
            const id = row.id ?? row.employee_id ?? '';
            const name = row.employee_name ?? row.name ?? '';

            employeeTable.row.add([
                index + 1,
                row.code ?? row.emp_code ?? row.employee_code ?? row.id_number ?? '',
                name,
                row.designation ?? row.position ?? '',
                row.department_name ?? row.department ?? '',
                row.branch_name ?? row.branch ?? '',
                `<button
                    type="button"
                    class="btn btn-sm btn-outline-primary fw-semibold"
                    data-pick-emp="1"
                    data-id="${id}"
                    data-name="${escapeHtml(name)}"
                >
                    Select
                </button>`
            ]);
        });

        employeeTable.draw(false);
        employeeTable.columns.adjust().draw(false);
    }

    function loadSummary() {
        ajaxSend({
            method: 'GET',
            url: LEAVE_CREDIT_INDIVIDUAL_ROUTES.summary,
            data: {
                employee_id: $('#employeeId').val(),
                year: $('#filterYear').val()
            },
            success: function (res) {
                renderSummary((res && res.data) ? res.data : []);
            },
            error: function () {
                renderSummary([]);
            }
        });
    }

    function loadSick() {
        ajaxSend({
            method: 'GET',
            url: LEAVE_CREDIT_INDIVIDUAL_ROUTES.sick,
            data: {
                employee_id: $('#employeeId').val(),
                year: $('#filterYear').val()
            },
            success: function (res) {
                renderSick((res && res.data) ? res.data : []);
            },
            error: function () {
                renderSick([]);
            }
        });
    }

    function loadVacation() {
        ajaxSend({
            method: 'GET',
            url: LEAVE_CREDIT_INDIVIDUAL_ROUTES.vacation,
            data: {
                employee_id: $('#employeeId').val(),
                year: $('#filterYear').val()
            },
            success: function (res) {
                renderVacation((res && res.data) ? res.data : []);
            },
            error: function () {
                renderVacation([]);
            }
        });
    }

    function loadSil() {
        ajaxSend({
            method: 'GET',
            url: LEAVE_CREDIT_INDIVIDUAL_ROUTES.sil,
            data: {
                employee_id: $('#employeeId').val(),
                year: $('#filterYear').val()
            },
            success: function (res) {
                renderSil((res && res.data) ? res.data : []);
            },
            error: function () {
                renderSil([]);
            }
        });
    }

    function loadEmployees() {
        ajaxSend({
            method: 'GET',
            url: LEAVE_CREDIT_INDIVIDUAL_ROUTES.employeeList,
            data: {
                branch_id: $('#empFilterBranch').val(),
                department_id: $('#empFilterDepartment').val()
            },
            success: function (res) {
                renderEmployees((res && res.data) ? res.data : []);
            },
            error: function () {
                renderEmployees([]);
            }
        });
    }

    function loadActiveTab() {
        const activeTab = getActiveTabKey();

        if (activeTab === 'summary') {
            loadSummary();
            return;
        }

        if (activeTab === 'sl') {
            loadSick();
            return;
        }

        if (activeTab === 'sil') {
            loadSil();
            return;
        }

        loadVacation();
    }

    function handlePrint() {
        if (!LEAVE_CREDIT_INDIVIDUAL_PERMISSIONS.print) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to print this report.'
                });
            } else {
                alert('You do not have permission to print this report.');
            }
            return;
        }

        window.print();
    }

    function handleDownload() {
        if (!LEAVE_CREDIT_INDIVIDUAL_PERMISSIONS.download) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to download this report.'
                });
            } else {
                alert('You do not have permission to download this report.');
            }
            return;
        }

        if (!$('#employeeId').val()) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Employee Required',
                    text: 'Please select an employee first.'
                });
            } else {
                alert('Please select an employee first.');
            }
            return;
        }

        const params = $.param({
            employee_id: $('#employeeId').val(),
            year: $('#filterYear').val(),
            tab: getActiveTabKey()
        });

        window.location.href = `${LEAVE_CREDIT_INDIVIDUAL_ROUTES.download}?${params}`;
    }

    function bindEvents() {
        $('#lciSearch').on('keyup', function () {
            getActiveTable().search(this.value).draw();
        });

        $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function () {
            if ($('#employeeId').val()) {
                loadActiveTab();
            }

            const table = getActiveTable();
            table.search($('#lciSearch').val()).columns.adjust().draw(false);
        });

        $('#btnPrint').on('click', function () {
            handlePrint();
        });

        $('#btnDownload').on('click', function () {
            handleDownload();
        });

        $('#filterYear').on('change', function () {
            if ($('#employeeId').val()) {
                loadActiveTab();
            }
        });

        $('#btnPickEmployee').on('click', function () {
            if (!LEAVE_CREDIT_INDIVIDUAL_PERMISSIONS.view) {
                return;
            }

            $('#employeeModalSearch').val('');
            $('#empFilterBranch').val('').trigger('change.select2');
            $('#empFilterDepartment').val('').trigger('change.select2');
            loadEmployees();

            if (employeeModalInstance) {
                employeeModalInstance.show();
            }
        });

        $('#empFilterBranch, #empFilterDepartment').on('change', function () {
            loadEmployees();
        });

        $('#employeeModalSearch').on('keyup', function () {
            employeeTable.search(this.value).draw();
        });

        $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function (event) {
            event.preventDefault();

            const id = $(this).attr('data-id');
            const name = $(this).attr('data-name');

            $('#employeeId').val(id);
            $('#employeeName').val($('<div>').html(name).text());

            if (employeeModalInstance) {
                employeeModalInstance.hide();
            }

            loadActiveTab();
            getActiveTable().search($('#lciSearch').val()).draw();
        });
    }

    applyPermissions();
    initTables();
    initSelect2();
    initModal();
    bindEvents();
});
