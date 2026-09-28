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
        const text = String(value || '—').replaceAll('_', ' ');
        return `<span class="badge bg-${['approved', 'authorized', 'completed', 'fully_paid'].includes(String(value)) ? 'success' : ['rejected', 'declined'].includes(String(value)) ? 'danger' : ['pending', 'pending_employee_authorization'].includes(String(value)) ? 'warning text-dark' : 'secondary'}">${esc(text.replace(/\b\w/g, c => c.toUpperCase()))}</span>`;
    };
    function error(xhr, fallback) {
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
            filing_remarks: $('#gcFilingRemarks').val(), _token: CSRF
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
    function refreshPreview() {
        const data = formData();
        const selectedPeriods = data.frequency === 'weekly' ? selectedWeeklyPeriods() : selectedRegularPeriods();
        const manualReady = Number(data.auto_start_period) === 1 || (Boolean(data.start_month) && Boolean(data.start_pay_period));
        if (!data.employee_id || !data.category || !data.total_amount || !data.number_of_installments || !data.frequency || selectedPeriods.length === 0 || !manualReady) {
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
            $('#gcSchedulePreview').html(rows.map((row, index) => `<tr><td>${index + 1}</td><td>${esc(row.label)}</td><td class="text-end">${money(row.amount)}</td></tr>`).join('') || '<tr><td colspan="3" class="text-muted">No schedule periods.</td></tr>');
        }).fail(xhr => {
            $('#gcCalculatedStartPeriod').text('Calculated from employee payroll state');
            $('#gcCalculatedEndPeriod').text('Calculated from installment count');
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
                    const cancel = CFG.permissions?.cancel && row.can_cancel ? `<button class="btn btn-sm btn-outline-danger gc-cancel" data-id="${row.id}" title="Cancel pending request"><i class="fas fa-ban"></i></button>` : '';
                    const print = CFG.permissions?.print ? `<button class="btn btn-sm btn-outline-secondary gc-print" data-id="${row.id}" title="Print ATD"><i class="fas fa-print"></i></button>` : '';
                    managementTable.row.add([
                        esc(row.reference_no), `${esc(row.employee_code)} ${esc(row.employee_name)}`.trim(), esc(row.category_label), `PHP ${money(row.total_amount)}`,
                        esc(row.number_of_installments || '—'), esc(row.frequency_label), status(row.department_approval_status), status(row.employee_authorization_status),
                        esc(row.filed_at), status(row.status), `<div class="d-inline-flex gap-1"><button class="btn btn-sm btn-outline-primary gc-view" data-id="${row.id}" title="View"><i class="fas fa-eye"></i></button>${print}${cancel}</div>`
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
        // extension.  The table remains horizontally scrollable through its
        // existing Bootstrap wrapper without putting the filing workflow at
        // risk.
        managementTable = $('#gcManagementTable').DataTable({
            pageLength: 10,
            responsive: false,
            autoWidth: false,
            ordering: false,
            language: { emptyTable: 'No Account Charge requests found.' }
        });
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
                if ($('#gcCategorySetupTable').length) $('#gcCategorySetupTable tbody').html('<tr><td colspan="4" class="text-danger">The category list response was invalid. Refresh and try again.</td></tr>');
                return;
            }
            const rows = response.data;
            categoryOptions(rows);
            categoryRowsById = Object.fromEntries(rows.map(row => [String(row.id), row]));
            if ($('#gcCategorySetupTable').length) {
                const body = rows.map(row => `<tr><td>${esc(row.label)}</td><td><code>${esc(row.code)}</code></td><td>${status(row.is_active ? 'active' : 'inactive')}</td><td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary gc-category-edit" data-id="${Number(row.id)}" title="Edit category"><i class="fas fa-edit"></i><span class="visually-hidden">Edit</span></button> ${row.is_active ? `<button type="button" class="btn btn-sm btn-outline-secondary gc-category-deactivate" data-id="${Number(row.id)}" title="Deactivate category"><i class="fas fa-toggle-off"></i><span class="visually-hidden">Deactivate</span></button>` : ''}</td></tr>`).join('');
                $('#gcCategorySetupTable tbody').html(body || '<tr><td colspan="4" class="text-muted">No categories are configured.</td></tr>');
            }
        }).fail(xhr => {
            categoryOptions([]);
            const message = xhr?.status === 403
                ? 'You are not permitted to load Account Charge categories.'
                : 'Account Charge categories could not be loaded. Close and reopen the dialog to retry.';
            $('#gcCategoryLoadError').text(message);
            if ($('#gcCategorySetupTable').length) $('#gcCategorySetupTable tbody').html(`<tr><td colspan="4" class="text-danger">${esc(message)}</td></tr>`);
        });
    }
    function showDetail(row) {
        const fields = (items) => `<div class="row g-2">${items.map(([label, value]) => `<div class="col-md-4"><small class="text-muted d-block">${esc(label)}</small><div>${value ?? '—'}</div></div>`).join('')}</div>`;
        const rows = (row.schedule || []).map(item => `<tr><td>${esc(item.installment)}</td><td>${esc(item.period)}</td><td>${money(item.amount)}</td><td>${esc(item.status)}</td></tr>`).join('');
        $('#gcManagementDetailBody').html(`
            <h6>Request</h6>${fields([['Reference',esc(row.reference_no)],['Employee',esc(`${row.employee_code} ${row.employee_name}`)],['Category',esc(row.category_label)],['Reason',esc(row.description)],['Incident date',esc(row.incident_date || '—')],['Filed by',esc(row.filed_by)],['Filed at',esc(row.filed_at)],['Remarks',esc(row.filing_remarks || '—')]])}
            <hr><h6>Department Approval</h6>${fields([['Status',status(row.department_approval_status)],['Approver',esc(row.department_approver)],['Decision at',esc(row.department_decided_at || '—')],['Remarks',esc(row.department_approval_remarks || '—')]])}
            <hr><h6>Employee Authorization</h6>${fields([['Status',status(row.status)],['Decision at',esc(row.employee_decided_at || '—')],['Remarks',esc(row.employee_remarks || '—')]])}
            <hr><h6>Financial Account Charge</h6>${fields([['Original',`PHP ${money(row.total_amount)}`],['Paid',money(row.paid_amount)],['Remaining',money(row.remaining_balance)],['Status',status(row.financial_status)]])}
            <hr><h6>Installment Schedule</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>No.</th><th>Payroll Period</th><th>Amount</th><th>Status</th></tr></thead><tbody>${rows || '<tr><td colspan="4">No financial schedule before employee authorization.</td></tr>'}</tbody></table></div>`);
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
            $('#gcCategorySetupTable tbody').html('<tr><td colspan="4" class="text-muted">Loading categories...</td></tr>');
            $('#gcCategoryFeedback').text('').removeClass('text-success text-danger');
            loadCategories().fail(() => $('#gcCategorySetupTable tbody').html('<tr><td colspan="5" class="text-danger">Categories could not be loaded. Close and reopen to retry.</td></tr>'));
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
            $.post(R.store, formData()).done(response => {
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
