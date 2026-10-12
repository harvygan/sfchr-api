(function ($) {
    'use strict';
    const CFG = window.pageConfig || {};
    const R = CFG.routes || {};
    const CSRF = CFG.csrfToken || '';
    let managementTable;
    let previewTimer;
    let lastFrequency = null;
    let categoryRowsById = {};
    let employeeOptionsById = {};
    if (!$) {
        const dependencyError = new Error('Account Charge initialization requires jQuery.');
        throw dependencyError;
    }
    const esc = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const route = (template, id) => String(template || '').replace('__ID__', encodeURIComponent(id));
    function modalInstance(id) {
        const element = document.getElementById(id);
        const Modal = window.bootstrap?.Modal;
        if (!element || !Modal) return null;
        return typeof Modal.getOrCreateInstance === 'function'
            ? Modal.getOrCreateInstance(element)
            : (Modal.getInstance?.(element) || new Modal(element));
    }
    function showModal(id) {
        const instance = modalInstance(id);
        if (!instance) {
            notifyError('The Account Charge dialog could not be opened. Refresh the page and try again.');
            return false;
        }
        instance.show();
        return true;
    }
    function hideModal(id) {
        modalInstance(id)?.hide();
    }
    function notifyError(message, title = 'Unable to complete request') {
        if (window.Swal?.fire) window.Swal.fire(title, message, 'error');
        else if (typeof window.swal === 'function') window.swal(title, message, 'error');
        else window.alert(message);
    }
    const status = value => {
        const normalized = String(value || '').toLowerCase();
        const text = normalized ? normalized.replaceAll('_', ' ') : '—';
        const color = ['approved', 'authorized', 'completed', 'fully_paid', 'active'].includes(normalized)
            ? 'success'
            : ['rejected', 'declined'].includes(normalized) || normalized.endsWith('_rejected')
                ? 'danger'
                : normalized === 'pending' || normalized.startsWith('pending_')
                    ? 'warning text-dark'
                    : 'secondary';
        return `<span class="badge bg-${color}">${esc(text.replace(/\b\w/g, c => c.toUpperCase()))}</span>`;
    };    function error(xhr, fallback) {
        const messages = Object.values(xhr?.responseJSON?.errors || {}).flat().filter(Boolean);
        notifyError(messages.join('\n') || xhr?.responseJSON?.message || fallback, xhr?.status === 422 ? 'Validation Error' : 'Unable to complete request');
    }
    function previewMessage(message, className = 'text-muted') {
        $('#gcSchedulePreview').html(`<tr><td colspan="3" class="${className}">${esc(message)}</td></tr>`);
    }
    function selectedRegularPeriods() {
        return $('.gc-regular-frequency:checked').map(function () { return Number(this.value); }).get().sort((a, b) => a - b);
    }
    function selectedWeeklyPeriods() {
        return $('.gc-weekly-period:checked').map(function () { return Number(this.value); }).get().sort((a, b) => a - b);
    }
    function syncWeeklySelectAll() {
        const $weeks = $('.gc-weekly-period');
        const selected = $weeks.filter(':checked').length;
        $('#gcSelectAllWeeklyPeriods').prop('checked', $weeks.length > 0 && selected === $weeks.length).prop('indeterminate', selected > 0 && selected < $weeks.length);
    }
    function syncManualStartFields() {
        const weekly = $('#gcFrequency').val() === 'weekly';
        const manual = !$('#gcAutoStartPeriod').prop('checked');
        const $period = $('#gcStartPayPeriod');
        const current = String($period.val() || '');
        const options = weekly ? [[1, '1st Week'], [2, '2nd Week'], [3, '3rd Week'], [4, '4th Week']] : [[1, '15th Cut-off'], [2, '30th Cut-off']];
        $period.empty();
        options.forEach(option => $period.append(new Option(option[1], option[0])));
        $period.val(options.some(option => String(option[0]) === current) ? current : '');
        $('#gcStartPayPeriodLabel').text(weekly ? 'Start Week' : 'Start Cut-off');
        $('#gcManualStartFields').toggleClass('d-none', !manual);
        $('#gcStartMonth, #gcStartPayPeriod').prop('disabled', !manual).prop('required', manual);
        if (!manual) $('#gcStartMonth, #gcStartPayPeriod').val('');
    }
    function syncFrequencyControls(clearOppositeSelection = false) {
        const weekly = $('#gcFrequency').val() === 'weekly';
        if (clearOppositeSelection) {
            if (weekly) $('.gc-regular-frequency').prop('checked', false);
            else $('.gc-weekly-period').prop('checked', false);
            $('#gcSelectAllWeeklyPeriods').prop('checked', false).prop('indeterminate', false);
            $('#gcStartPayPeriod').val('');
            previewMessage('Enter the charge and deduction schedule details to preview.');
        }
        $('#gcCoverageType').val(weekly ? 'weekly' : 'cutoff');
        $('#gcRegularFrequencyControls').toggleClass('d-none', weekly);
        $('#gcWeeklyFrequencyControls').toggleClass('d-none', !weekly);
        $('.gc-regular-frequency').prop('disabled', weekly);
        $('.gc-weekly-period').prop('disabled', !weekly);
        $('#gcSelectAllWeeklyPeriods').prop('disabled', !weekly);
        syncWeeklySelectAll();
        syncManualStartFields();
    }
    function formData() {
        const weekly = $('#gcFrequency').val() === 'weekly';
        const automatic = $('#gcAutoStartPeriod').prop('checked');
        const data = {
            employee_id: $('#gcEmployee').val(), category: $('#gcCategory').val(), description: $('#gcDescription').val(),
            incident_date: $('#gcIncidentDate').val(), total_amount: $('#gcTotalAmount').val(),
            number_of_installments: $('#gcInstallmentCount').val(), frequency: weekly ? 'weekly' : 'regular_cutoff',
            payroll_coverage_type: weekly ? 'weekly' : 'cutoff', auto_start_period: automatic ? 1 : 0,
            _token: CSRF
        };
        if (automatic) {
            if (weekly) data.weekly_periods = selectedWeeklyPeriods();
            else data.regular_periods = selectedRegularPeriods();
        } else {
            data.start_month = $('#gcStartMonth').val();
            data.start_pay_period = $('#gcStartPayPeriod').val();
            if (weekly) data.weekly_periods = selectedWeeklyPeriods();
            else data.regular_periods = selectedRegularPeriods();
        }
        return data;
    }
    function storeData() {
        const data = new FormData($('#gcAccountChargeForm')[0]);
        data.append('_token', CSRF);
        return data;
    }
    function updateChargeSummary() {
        const categoryValue = $('#gcCategory').val();
        const categoryLabel = categoryValue ? ($('#gcCategory option:selected').text() || categoryValue) : 'Unselected';
        const frequency = $('#gcFrequency').val() === 'weekly' ? 'Weekly' : 'Regular Cut-off';
        const amount = Number($('#gcTotalAmount').val() || 0);
        $('#gcSummaryCategory').text(categoryLabel);
        $('#gcSummaryAmount').text(`PHP ${money(amount)}`);
        $('#gcSummaryInstallments').text($('#gcInstallmentCount').val() || '1');
        $('#gcSummaryFrequency').text(frequency);
        $('#gcSummaryStartPeriod').text($('#gcCalculatedStartPeriod').text() || 'Calculated from employee payroll state');
        $('#gcSummaryEndPeriod').text($('#gcCalculatedEndPeriod').text() || 'Calculated from installment count');
    }
    function refreshPreview() {
        updateChargeSummary();
        const data = formData();
        const selectedPeriods = data.frequency === 'weekly' ? selectedWeeklyPeriods() : selectedRegularPeriods();
        const manualReady = Number(data.auto_start_period) === 1 || (Boolean(data.start_month) && Boolean(data.start_pay_period));
        if (!data.employee_id || !data.total_amount || !data.number_of_installments || !data.frequency || selectedPeriods.length === 0 || !manualReady) {
            previewMessage('Enter the charge and deduction schedule details to preview.');
            return;
        }
        previewMessage('Calculating schedule…');
        $.post(R.preview, data).done(response => {
            const rows = response.data || [];
            if (rows.length) {
                $('#gcCalculatedStartPeriod').text(rows[0].label);
                $('#gcCalculatedEndPeriod').text(rows[rows.length - 1].label);
            }
            updateChargeSummary();
            $('#gcSchedulePreview').html(rows.map((row, index) => `<tr><td>${index + 1}</td><td>${esc(row.label)}</td><td class="text-end">${money(row.amount)}</td></tr>`).join('') || '<tr><td colspan="3" class="text-muted">No schedule periods.</td></tr>');
        }).fail(xhr => {
            $('#gcCalculatedStartPeriod').text('Calculated from employee payroll state');
            $('#gcCalculatedEndPeriod').text('Calculated from installment count');
            updateChargeSummary();
            const messages = Object.values(xhr?.responseJSON?.errors || {}).flat().filter(Boolean);
            previewMessage(messages.join(' ') || xhr?.responseJSON?.message || 'Could not calculate the schedule preview.', 'text-danger');
        });
    }
    function debouncePreview() { clearTimeout(previewTimer); previewTimer = setTimeout(refreshPreview, 250); }
    function frequencyChanged() {
        const frequency = $('#gcFrequency').val() === 'weekly' ? 'weekly' : 'regular_cutoff';
        const changed = lastFrequency !== null && lastFrequency !== frequency;
        lastFrequency = frequency;
        syncFrequencyControls(changed);
        debouncePreview();
    }
    function loadWeeklyPeriods(preserveSelection) {
        const startPeriod = $('#gcStartPeriod').val();
        const $select = $('#gcStartWeek');
        const selected = preserveSelection ? $select.val() : '';
        if (!startPeriod) {
            $select.html('<option value="">Select a month first</option>').val('').prop('disabled', true).trigger('change.select2');
            return;
        }
        $select.html('<option value="">Loading weekly periods…</option>').prop('disabled', true).trigger('change.select2');
        $.getJSON(R.weeklyPeriods, { start_period: startPeriod }).done(response => {
            const rows = Array.isArray(response?.data) ? response.data : [];
            if (!rows.length) {
                $select.html('<option value="">No canonical weekly periods for this month</option>').val('').prop('disabled', true).trigger('change.select2');
                previewMessage('No canonical weekly periods are available for the selected month.', 'text-danger');
                return;
            }
            $select.html('<option value="">Select a weekly payroll period</option>' + rows.map(row => `<option value="${Number(row.week)}" data-payroll-period="${Number(row.payroll_period)}" data-period-key="${esc(row.key)}">${esc(row.label)}</option>`).join(''));
            if (rows.some(row => String(row.week) === String(selected))) $select.val(String(selected));
            $select.prop('disabled', false).trigger('change.select2');
            debouncePreview();
        }).fail(xhr => {
            $select.html('<option value="">Weekly periods could not be loaded</option>').val('').prop('disabled', true).trigger('change.select2');
            const messages = Object.values(xhr?.responseJSON?.errors || {}).flat().filter(Boolean);
            previewMessage(messages.join(' ') || 'Weekly payroll periods could not be loaded. Please choose the month again.', 'text-danger');
        });
    }
    function updateEmployeePreview(employee) {
        const selected = employee || {};
        $('#gcEmployeeCodePreview').text(selected.employee_code || '-');
        $('#gcEmployeeNamePreview').text(selected.employee_name || selected.text || '-');
        $('#gcEmployeeDepartmentPreview').text(selected.department || '-');
        $('#gcEmployeePositionPreview').text(selected.position || '-');
        $('#gcEmployeeDateHiredPreview').text(selected.date_hired || '-');
        $('#gcSummaryEmployeeName').text(selected.employee_name || selected.text || '-');
        $('#gcSummaryEmployeeCode').text(selected.employee_code ? `Employee code: ${selected.employee_code}` : 'Select an employee to view details');
    }
    function setupEmployeeSearch() {
        if (!$.fn.select2 || !document.getElementById('gcEmployee') || $('#gcEmployee').hasClass('select2-hidden-accessible')) return;
        $('#gcEmployee').select2({
            width: '100%', dropdownParent: $('#accountChargeFilingModal'), placeholder: 'Search employee name or code', allowClear: true,
            minimumInputLength: 0,
            ajax: {
                url: R.employees, dataType: 'json', delay: 250, cache: true,
                data: params => ({ q: params.term || '' }),
                processResults: response => {
                    const results = Array.isArray(response?.results) ? response.results : [];
                    results.forEach(employee => { employeeOptionsById[String(employee.id)] = employee; });
                    return { results };
                },
                transport: function (params, success, failure) {
                    const request = $.ajax(params);
                    request.done(response => {
                        $('#gcEmployeeLoadError').text('');
                        success(response);
                    });
                    request.fail(xhr => {
                        $('#gcEmployeeLoadError').text('Unable to load employees.');
                        failure(xhr);
                    });
                    return request;
                }
            }
        }).on('select2:select', event => updateEmployeePreview(event.params?.data || null))
            .on('change', function () {
                const employeeId = $(this).val();
                updateEmployeePreview(employeeId ? (employeeOptionsById[String(employeeId)] || $('#gcEmployee').select2('data')[0] || null) : null);
            })
            .on('select2:clear', () => updateEmployeePreview(null));
    }
    function loadManagementRows() {
        if (!managementTable) return;
        $.get(R.list, { search: $('#gcManagementSearch').val(), status: $('#gcManagementStatus').val(), date_from: $('#gcManagementFrom').val(), date_to: $('#gcManagementTo').val() })
            .done(response => {
                managementTable.clear();
                (response.data || []).forEach(row => {
                    const cancel = CFG.permissions?.cancel && row.can_cancel ? `<button class="btn btn-sm btn-outline-danger gc-cancel" data-id="${row.id}" title="Cancel pending request" aria-label="Cancel pending request"><i class="fas fa-ban" aria-hidden="true"></i></button>` : '';
                    const print = CFG.permissions?.print ? `<button class="btn btn-sm btn-outline-secondary gc-print" data-id="${row.id}" title="Print ATD" aria-label="Print Account Charge authorization"><i class="fas fa-print" aria-hidden="true"></i></button>` : '';
                    managementTable.row.add([
                        esc(row.reference_no), `${esc(row.employee_code)} ${esc(row.employee_name)}`.trim(), esc(row.category_label), `PHP ${money(row.total_amount)}`,
                        esc(row.number_of_installments || '—'), esc(row.frequency_label), status(row.department_approval_status), status(row.employee_authorization_status),
                        esc(row.filed_at), status(row.status), `<div class="gc-table-actions"><button class="btn btn-sm btn-outline-primary gc-view" data-id="${row.id}" title="View request" aria-label="View Account Charge request"><i class="fas fa-eye" aria-hidden="true"></i></button>${print}${cancel}</div>`
                    ]);
                });
                managementTable.draw();
            }).fail(xhr => error(xhr, 'Could not load Account Charge requests.'));
    }
    function initializeManagementTable() {
        if (!$.fn.DataTable || !$('#gcManagementTable').length) return;

        // The application-wide Responsive 2.5.0 asset is built for the
        // DataTables 1.x internal API, while the bundled core is DataTables
        // 2.3.0.  This management table follows the working Retention
        // tables and deliberately does not opt into that incompatible
        // extension. The table remains horizontally scrollable inside its
        // own viewport, and pagination uses the shared Retention footer.
        managementTable = $('#gcManagementTable').DataTable({
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            responsive: false,
            autoWidth: false,
            ordering: false,
            searching: false,
            columnDefs: [{ targets: [3, 4], className: 'text-end' }, { targets: [10], className: 'text-end' }],
            layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
            dom: '<"gc-management-table-scroll"t>',
            language: {
                emptyTable: 'No Account Charge requests found.',
                zeroRecords: 'No Account Charge requests found.',
                lengthMenu: '_MENU_ entries per page',
                info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                infoEmpty: 'Showing 0 to 0 of 0 entries',
                paginate: { first: '«', last: '»', previous: '‹', next: '›' }
            }
        });
        window.LeaveCreditDataTableFooter?.bind(managementTable);
    }
    function categoryOptions(rows) {
        const active = rows.filter(row => row.is_active);
        const current = $('#gcCategory').val();
        const placeholder = active.length ? 'Select category' : 'No active categories configured';
        $('#gcCategory').html(`<option value="">${placeholder}</option>` + active.map(row => `<option value="${esc(row.code)}">${esc(row.label)}</option>`).join(''));
        if (active.some(row => row.code === current)) $('#gcCategory').val(current);
        $('#gcCategory').trigger('change.select2');
    }
    function loadCategories() {
        if ($('#gcCategorySetupTable').length) $('#gcCategorySetupTable tbody').html('<tr><td colspan="4" class="text-muted">Loading categories…</td></tr>');
        return $.getJSON(R.categories).done(response => {
            $('#gcCategoryLoadError').text('');
            if (!Array.isArray(response?.data)) {
                categoryOptions([]);
                $('#gcCategoryLoadError').text('The category list response was invalid. Refresh and try again.');
                if ($('#gcCategorySetupTable').length) $('#gcCategorySetupTable tbody').html('<tr><td colspan="4" class="text-danger text-center py-4">The category list response was invalid. Refresh and try again.</td></tr>');
                return;
            }
            const rows = response.data;
            categoryOptions(rows);
            categoryRowsById = Object.fromEntries(rows.map(row => [String(row.id), row]));
            if ($('#gcCategorySetupTable').length) {
                const body = rows.map(row => `<tr><td>${esc(row.label)}</td><td><code>${esc(row.code)}</code></td><td>${status(row.is_active ? 'active' : 'inactive')}</td><td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary gc-category-edit" data-id="${Number(row.id)}" title="Edit category" aria-label="Edit charge category"><i class="fas fa-edit" aria-hidden="true"></i><span class="visually-hidden">Edit</span></button> ${row.is_active ? `<button type="button" class="btn btn-sm btn-outline-danger gc-category-deactivate" data-id="${Number(row.id)}" title="Disable category" aria-label="Disable charge category"><i class="fas fa-ban" aria-hidden="true"></i><span class="visually-hidden">Disable</span></button>` : ''}</td></tr>`).join('');
                $('#gcCategorySetupTable tbody').html(body || '<tr><td colspan="4" class="text-muted text-center py-4">No categories are configured.</td></tr>');
            }
        }).fail(xhr => {
            categoryOptions([]);
            const message = xhr?.status === 403
                ? 'You are not permitted to load Account Charge categories.'
                : 'Account Charge categories could not be loaded. Close and reopen the dialog to retry.';
            $('#gcCategoryLoadError').text(message);
            if ($('#gcCategorySetupTable').length) $('#gcCategorySetupTable tbody').html(`<tr><td colspan="4" class="text-danger text-center py-4">${esc(message)}</td></tr>`);
        });
    }
    function showDetail(row) {
        const field = ([label, value]) => {
            const wide = ['Reason / description', 'Filing remarks', 'Approver remarks', 'Employee remarks'].includes(label) ? ' gc-detail-field--wide' : '';
            return `<div class="gc-detail-field${wide}"><span>${esc(label)}</span><strong>${value || '—'}</strong></div>`;
        };
        const fields = items => `<div class="gc-detail-grid">${items.map(field).join('')}</div>`;
        const schedule = Array.isArray(row.schedule) ? row.schedule : [];
        const rows = schedule.map(item => `<tr><td>${esc(item.installment)}</td><td>${esc(item.period)}</td><td class="text-end">PHP ${money(item.amount)}</td><td>${status(item.status)}</td></tr>`).join('');
        const employee = esc(row.employee_name || 'Employee not available');
        const employeeCode = esc(row.employee_code || '');
        const category = esc(row.category_label || 'Uncategorized');
        const amount = `PHP ${money(row.total_amount)}`;
        const document = row.supporting_document;
        const documentPanel = document?.download_url
            ? `<section class="gc-detail-panel"><header><i class="fas fa-paperclip" aria-hidden="true"></i><div><h6>Supporting Document</h6><p>Document filed with this Account Charge</p></div></header><a href="${esc(document.download_url)}" target="_blank" rel="noopener">View / Download Document</a><div class="small text-muted mt-1">${esc(document.original_filename || 'Supporting document')}</div></section>`
            : '<section class="gc-detail-panel"><header><i class="fas fa-paperclip" aria-hidden="true"></i><div><h6>Supporting Document</h6><p>Document filed with this Account Charge</p></div></header><span class="text-muted">No supporting document</span></section>';
        $('#gcManagementDetailBody').html(`
            <section class="gc-detail-hero">
                <span class="gc-detail-hero__avatar" aria-hidden="true"><i class="fas fa-user"></i></span>
                <div class="gc-detail-hero__identity"><span class="gc-detail-eyebrow">Account Charge request</span><h6>${employee}</h6><p>${employeeCode ? `${employeeCode} <span aria-hidden="true">·</span> ` : ''}${category}</p><span class="gc-detail-reference">${esc(row.reference_no || 'Reference unavailable')}</span></div>
                <div class="gc-detail-hero__amount"><span>Requested charge</span><strong>${amount}</strong></div>
                <div class="gc-detail-hero__status">${status(row.status)}</div>
            </section>
            <div class="gc-detail-panels">
                <section class="gc-detail-panel"><header><i class="fas fa-file-alt" aria-hidden="true"></i><div><h6>Request details</h6><p>Submitted charge information</p></div></header>${fields([['Installments', esc(row.number_of_installments || '—')], ['Deduction frequency', esc(row.frequency_label || '—')], ['First deduction period', esc(row.start_period || '—')], ['Incident date', esc(row.incident_date || '—')], ['Filed by', esc(row.filed_by || '—')], ['Filed at', esc(row.filed_at || '—')], ['Reason / description', esc(row.description || '—')], ['Filing remarks', esc(row.filing_remarks || '—')]])}</section>
                <section class="gc-detail-panel"><header><i class="fas fa-route" aria-hidden="true"></i><div><h6>Approval progress</h6><p>Department review and employee authorization</p></div></header>${fields([['Department approval', status(row.department_approval_status)], ['Department approver', esc(row.department_approver || '—')], ['Department decision', esc(row.department_decided_at || '—')], ['Approver remarks', esc(row.department_approval_remarks || '—')], ['Employee authorization', status(row.employee_authorization_status || row.status)], ['Employee decision', esc(row.employee_decided_at || '—')], ['Employee remarks', esc(row.employee_remarks || '—')]])}</section>
                <section class="gc-detail-panel gc-detail-panel--financial"><header><i class="fas fa-coins" aria-hidden="true"></i><div><h6>Charge balance</h6><p>Current financial progress</p></div></header>${fields([['Paid', row.paid_amount == null ? '—' : `PHP ${money(row.paid_amount)}`], ['Remaining', row.remaining_balance == null ? '—' : `PHP ${money(row.remaining_balance)}`], ['Financial status', status(row.financial_status)]])}</section>
                ${documentPanel}<section class="gc-detail-panel gc-detail-panel--schedule"><header><i class="fas fa-calendar-alt" aria-hidden="true"></i><div><h6>Installment schedule</h6><p>Payroll periods assigned to this charge</p></div></header><div class="table-responsive gc-detail-table-wrap"><table class="table table-sm align-middle mb-0"><thead><tr><th>No.</th><th>Payroll period</th><th class="text-end">Amount</th><th>Status</th></tr></thead><tbody>${rows || '<tr><td colspan="4" class="gc-detail-empty">No installment schedule has been created yet.</td></tr>'}</tbody></table></div></section>
            </div>`);
        showModal('gcManagementDetailModal');
    }
    function resetCategoryForm() {
        const form = $('#gcCategoryForm')[0];
        if (!form) return;
        form.reset();
        $('#gcCategoryId').val('');
        $('#gcCategoryActive').prop('checked', true);
    }
    function resetFilingForm(today) {
        const form = $('#gcAccountChargeForm')[0];
        if (!form) return;
        form.reset();
        $('#gcEmployee').val(null).trigger('change');
        updateEmployeePreview(null);
        $('#gcCategory').val('').trigger('change.select2');
        $('#gcInstallmentCount').val('1');
        $('#gcAutoStartPeriod').prop('checked', true);
        $('.gc-regular-frequency,.gc-weekly-period').prop('checked', false);
        $('#gcSelectAllWeeklyPeriods').prop('checked', false).prop('indeterminate', false);
        $('#gcCalculatedStartPeriod').text('Calculated from employee payroll state');
        $('#gcCalculatedEndPeriod').text('Calculated from installment count');
        lastFrequency = null;
        frequencyChanged();
        previewMessage('Enter the charge and deduction schedule details to preview.');
    }
    function initializeAccountCharge() {
        if ($.fn.select2) {
            $('#gcCategory,#gcFrequency,#gcStartPayPeriod').select2({ width: '100%', dropdownParent: $('#accountChargeFilingModal'), minimumResultsForSearch: Infinity });
            $('#gcManagementStatus').select2({ width: '100%', minimumResultsForSearch: Infinity });
        }
        setupEmployeeSearch();
        const today = new Date();
        lastFrequency = null;
        frequencyChanged();
        // Consume Bootstrap 5's native lifecycle events directly instead of
        // depending on its optional jQuery event bridge.
        const filingModal = document.getElementById('accountChargeFilingModal');
        filingModal?.addEventListener('shown.bs.modal', function () {
            setupEmployeeSearch();
            loadCategories();
        });
        filingModal?.addEventListener('hidden.bs.modal', function () {
            resetFilingForm(today);
        });
        const setupModal = document.getElementById('accountChargeSetupModal');
        setupModal?.addEventListener('shown.bs.modal', function () {
            resetCategoryForm();
            $('#gcCategorySetupTable tbody').html('<tr><td colspan="4" class="text-muted text-center py-4">Loading categories...</td></tr>');
            $('#gcCategoryFeedback').text('').removeClass('text-success text-danger');
            loadCategories().fail(() => $('#gcCategorySetupTable tbody').html('<tr><td colspan="4" class="text-danger text-center py-4">Categories could not be loaded. Close and reopen to retry.</td></tr>'));
        });
        $('#gcCategoryNew').off('click.gcAccountCharge').on('click.gcAccountCharge', resetCategoryForm);
        const frequency = $('#gcFrequency');
        frequency.off('change.gcAccountCharge').on('change.gcAccountCharge', frequencyChanged);
        $('#gcAutoStartPeriod').off('change.gcAccountCharge').on('change.gcAccountCharge', function () {
            syncManualStartFields();
            previewMessage('Enter the charge and deduction schedule details to preview.');
            debouncePreview();
        });
        $('#gcStartMonth,#gcStartPayPeriod').off('change.gcAccountCharge').on('change.gcAccountCharge', function () {
            previewMessage('Enter the charge and deduction schedule details to preview.');
            debouncePreview();
        });
        $('.gc-regular-frequency,.gc-weekly-period').off('change.gcAccountCharge').on('change.gcAccountCharge', function () {
            syncWeeklySelectAll();
            previewMessage('Enter the charge and deduction schedule details to preview.');
            debouncePreview();
        });
        $('#gcSelectAllWeeklyPeriods').off('change.gcAccountCharge').on('change.gcAccountCharge', function () {
            $('.gc-weekly-period').prop('checked', this.checked);
            syncWeeklySelectAll();
            previewMessage('Enter the charge and deduction schedule details to preview.');
            debouncePreview();
        });
        $('#gcAccountChargeForm').on('input.gcAccountCharge change.gcAccountCharge', 'input,select,textarea', debouncePreview);
        $('#gcAccountChargeForm').on('submit', function (event) {
            event.preventDefault();
            if (!this.reportValidity()) return;
            const $button = $('#gcSubmitButton').prop('disabled', true).text('Filing...');
            $.ajax({ method: 'POST', url: R.store, data: storeData(), processData: false, contentType: false }).done(response => {
                hideModal('accountChargeFilingModal');
                window.Swal?.fire('Filed', `Account Charge ${response.data?.reference_no || ''} is awaiting Department Approval.`, 'success');
                loadManagementRows();
            }).fail(xhr => error(xhr, 'Account Charge could not be filed.')).always(() => $button.prop('disabled', false).text('File Account Charge'));
        });
        $('#gcManagementSearch').on('input', function () { clearTimeout(this.timer); this.timer = setTimeout(loadManagementRows, 250); });
        $('#gcManagementStatus,#gcManagementFrom,#gcManagementTo').on('change', loadManagementRows);
        $(document).on('click', '.gc-view', function () { $.get(route(R.show, $(this).data('id'))).done(response => showDetail(response.data || {})).fail(xhr => error(xhr, 'Could not load request.')); });
        $(document).on('click', '.gc-print', function () {
            const url = route(R.reportPrint, $(this).data('id'));
            if (typeof window.openPrintPreview === 'function') {
                window.openPrintPreview(url, 'Account Charge Print Preview');
            } else {
                window.open(url, '_blank', 'noopener');
            }
        });
        $(document).on('click', '.gc-cancel', function () {
            const id = $(this).data('id');
            window.Swal?.fire({ title: 'Cancel Account Charge?', input: 'textarea', inputLabel: 'Cancellation reason', inputValidator: value => !value || value.trim().length < 3 ? 'Enter a reason (at least 3 characters).' : undefined, showCancelButton: true, confirmButtonText: 'Cancel request' }).then(result => {
                if (!result.isConfirmed) return;
                $.post(route(R.cancel, id), { _token: CSRF, reason: result.value }).done(() => { window.Swal?.fire('Cancelled', 'The pending request was cancelled.', 'success'); loadManagementRows(); }).fail(xhr => error(xhr, 'Could not cancel request.'));
            });
        });
        const categoryForm = $('#gcCategoryForm');
        categoryForm.off('submit.gcAccountCharge').on('submit.gcAccountCharge', function (event) {
            event.preventDefault();
            const id = $('#gcCategoryId').val();
            const payload = { _token: CSRF, code: $('#gcCategoryCode').val().trim().toLowerCase(), label: $('#gcCategoryLabel').val().trim(), is_active: $('#gcCategoryActive').is(':checked') ? 1 : 0 };
            $('#gcCategorySave').prop('disabled', true);
            $.ajax({ method: id ? 'PUT' : 'POST', url: id ? route(R.categoryUpdate, id) : R.categoryStore, data: payload })
                .done(() => {
                    $('#gcCategoryFeedback').text(id ? 'Category updated.' : 'Category saved.').removeClass('text-danger').addClass('text-success');
                    resetCategoryForm();
                    loadCategories().fail(xhr => error(xhr, 'Category saved, but the list could not be refreshed.'));
                })
                .fail(xhr => {
                    const messages = Object.values(xhr?.responseJSON?.errors || {}).flat().filter(Boolean);
                    $('#gcCategoryFeedback').text(messages.join(' ') || xhr?.responseJSON?.message || 'Could not save category.').removeClass('text-success').addClass('text-danger');
                    error(xhr, 'Could not save category.');
                })
                .always(() => $('#gcCategorySave').prop('disabled', false));
        });
        $(document).on('click', '.gc-category-edit', function () {
            const row = categoryRowsById[String($(this).data('id'))];
            if (!row) return;
            $('#gcCategoryId').val(row.id); $('#gcCategoryCode').val(row.code);
            $('#gcCategoryLabel').val(row.label);
            $('#gcCategoryActive').prop('checked', Boolean(row.is_active));
        });
        $(document).on('click', '.gc-category-deactivate', function () {
            const id = $(this).data('id');
            window.Swal?.fire({ title: 'Deactivate category?', text: 'Historical request labels will be preserved. New filings will no longer offer this category.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Deactivate' }).then(result => {
                if (!result.isConfirmed) return;
                $.post(route(R.categoryDeactivate, id), { _token: CSRF }).done(() => loadCategories()).fail(xhr => error(xhr, 'Could not deactivate category.'));
            });
        });
        // The management table is optional enhancement.  Critical filing,
        // employee, category, and frequency handlers above must remain usable
        // even if a third-party table extension fails at runtime.
        try {
            initializeManagementTable();
            if (CFG.permissions?.file || CFG.permissions?.cancel) loadManagementRows();
        } catch (tableError) {
            // The management table is an enhancement; filing controls remain
            // usable if a third-party table plugin is unavailable.
            notifyError('The Account Charge management table could not be loaded. Filing controls remain available.');
        }
    }

    $(function () {
        try {
            initializeAccountCharge();
        } catch (error) {
            throw error;
        }
    });
})(jQuery);
