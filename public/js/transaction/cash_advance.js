const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const CASH_ADVANCE_FILTER_STATE = window.HrmisFilterState?.create(CFG.filterState || {});
let adminCashAdvanceTable = null;
let selectedRequest = null;
let additionalRequestTable = null;
let selectedAdditional = null;
let activeCashAdvanceView = 'cash_advances';
let cashAdvanceScheduleRequestSequence = 0;
let cashAdvanceTermOptionsRequestSequence = 0;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { pending: 'warning', approved: 'info', ongoing: 'primary', fully_paid: 'success', rejected: 'danger', cancelled: 'secondary' };
    const label = status === 'rejected' ? 'Disapproved' : String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label)}</span>`;
}

function filingGateBadge(row) {
    if (row && row.filing_gate_status === 'held') {
        return '<span class="badge bg-secondary">Held until approval queue reopens</span>';
    }

    return badge(row ? row.status : '');
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if (!$('#adminCashAdvanceStatus').hasClass('select2-hidden-accessible')) {
        $('#adminCashAdvanceStatus').select2({
            ...base,
            placeholder: 'All',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });
    }

    $('#adminCashAdvanceBranch, #adminCashAdvanceDepartment').each(function () {
        if (!$(this).hasClass('select2-hidden-accessible')) {
            $(this).select2({
                ...base,
                placeholder: $(this).find('option:first').text(),
                allowClear: true
            });
        }
    });

    if (!$('#cashAdvanceDeductionId').hasClass('select2-hidden-accessible')) {
        $('#cashAdvanceDeductionId').select2({
            width: '100%',
            placeholder: 'Select deduction type',
            allowClear: true,
            dropdownParent: $('#approveCashAdvanceModal')
        });
    }

    if (!$('#reviewAdditionalCutoff').hasClass('select2-hidden-accessible')) {
        $('#reviewAdditionalCutoff').select2({
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#reviewAdditionalDeductionModal')
        });
    }

    if (!$('#cashAdvanceFilingStatus').hasClass('select2-hidden-accessible')) {
        $('#cashAdvanceFilingStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#cashAdvanceSetupModal')
        });
    }

    if (!$('#cashAdvanceApprovalGateStatus').hasClass('select2-hidden-accessible')) {
        $('#cashAdvanceApprovalGateStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#cashAdvanceSetupModal')
        });
    }

    if (!$('#cashAdvanceCoverageType').hasClass('select2-hidden-accessible')) {
        $('#cashAdvanceCoverageType').select2({
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#approveCashAdvanceModal')
        });
    }

    if (!$('#cashAdvancePayableTerm').hasClass('select2-hidden-accessible')) {
        $('#cashAdvancePayableTerm').select2({
            width: '100%',
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#approveCashAdvanceModal')
        });
    }
}

function resetCashAdvancePurposeForm() {
    const form = document.getElementById('cashAdvancePurposeForm');
    if (!form) return;

    form.reset();
    $('#cashAdvancePurposeId').val('');
    $('#cashAdvancePurposeActive').prop('checked', true);
    $('#cashAdvancePurposeCode').trigger('focus');
}

function initCashAdvanceSetup() {
    if (!$('#cashAdvanceSetupModal').length) return;

    let currentEmployeeFilingStatus = CFG.cashAdvanceSetup?.employeeFilingStatus || 'open';
    let currentApprovalGateStatus = CFG.cashAdvanceSetup?.approvalGateStatus || 'open';
    const setupModal = document.getElementById('cashAdvanceSetupModal');

    setupModal?.addEventListener('show.bs.modal', function () {
        $('#cashAdvanceFilingStatus').val(currentEmployeeFilingStatus).trigger('change');
        $('#cashAdvanceApprovalGateStatus').val(currentApprovalGateStatus).trigger('change');
    });

    const showSetupModal = function () {
        const modalElement = setupModal;
        if (!modalElement) return;

        if (window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalElement).show();
            return;
        }

        $('#cashAdvanceSetupModal').modal('show');
    };

    $(document)
        .off('click.cashAdvanceSetup', '#btnCashAdvanceSetup')
        .on('click.cashAdvanceSetup', '#btnCashAdvanceSetup', showSetupModal);

    $(document)
        .off('click.cashAdvanceSetup', '#cashAdvancePurposeReset')
        .on('click.cashAdvanceSetup', '#cashAdvancePurposeReset', resetCashAdvancePurposeForm);

    const saveSetting = (form, route, currentStatus, setCurrentStatus, confirmationForChange = null) => {
        const nextStatus = $(form).find('select').val();
        const save = function () {
            return fetch(route, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
                body: new FormData(form)
            })
                .then(response => response.json())
                .then(data => {
                    if (!data.status) {
                        throw new Error(data.message || 'Unable to save Cash Advance setting.');
                    }

                    setCurrentStatus(nextStatus);
                    Swal.fire('Saved', data.message, 'success');
                })
                .catch(error => Swal.fire('Error', error.message || 'Unable to save Cash Advance setting.', 'error'));
        };

        const confirmation = confirmationForChange?.(currentStatus, nextStatus);
        if (confirmation) {
            Swal.fire({ ...confirmation, showCancelButton: true, cancelButtonText: 'No' }).then(result => {
                if (result.isConfirmed) save();
            });
            return;
        }

        save();
    };

    $(document)
        .off('submit.cashAdvanceSetup', '#cashAdvanceFilingSettingsForm')
        .on('submit.cashAdvanceSetup', '#cashAdvanceFilingSettingsForm', function (event) {
            event.preventDefault();
            saveSetting(this, CFG.routes.setupFilingStatus, currentEmployeeFilingStatus, status => { currentEmployeeFilingStatus = status; }, (current, next) => {
                if (current === next) return null;
                const closing = next === 'closed';
                return {
                    title: closing ? 'Close employee filing?' : 'Open employee filing?',
                    text: closing
                        ? 'Employees will not be able to open or submit any new Cash Advance request, including priority purposes. Existing requests and repayments will not be affected.'
                        : 'Employees will be able to open the form and submit new Cash Advance requests. The approval queue gate remains a separate setting.',
                    icon: 'warning',
                    confirmButtonText: closing ? 'Yes, Close Filing' : 'Yes, Open Filing'
                };
            });
        });

    $(document)
        .off('submit.cashAdvanceSetup', '#cashAdvanceApprovalGateSettingsForm')
        .on('submit.cashAdvanceSetup', '#cashAdvanceApprovalGateSettingsForm', function (event) {
            event.preventDefault();
            saveSetting(this, CFG.routes.setupApprovalGateStatus, currentApprovalGateStatus, status => { currentApprovalGateStatus = status; }, (current, next) => {
                if (current === 'closed' && next === 'open') {
                    return {
                        title: 'Reopen the approval queue?',
                        text: 'Held pending non-priority requests will be released to their configured approvers. They will still need approval.',
                        icon: 'warning',
                        confirmButtonText: 'Yes, Reopen Queue'
                    };
                }
                return null;
            });
        });

    $(document)
        .off('submit.cashAdvanceSetup', '#cashAdvancePurposeForm')
        .on('submit.cashAdvanceSetup', '#cashAdvancePurposeForm', function (event) {
        event.preventDefault();

        const form = this;
        const submitButton = $(form).find('button[type="submit"]');
        submitButton.prop('disabled', true);

        fetch(CFG.routes.setupPurpose, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
            body: new FormData(form)
        })
            .then(async response => {
                const data = await response.json();
                if (!response.ok) {
                    const validationMessage = data.errors
                        ? Object.values(data.errors).flat().join('<br>')
                        : data.message;
                    throw new Error(validationMessage || 'Unable to save purpose.');
                }
                return data;
            })
            .then(data => {
                if (!data.status) {
                    throw new Error(data.message || 'Unable to save purpose.');
                }

                window.location.reload();
            })
            .catch(error => Swal.fire('Error', error.message || 'Unable to save purpose.', 'error'))
            .finally(() => submitButton.prop('disabled', false));
    });

    $(document)
        .off('click.cashAdvanceSetup', '.btn-edit-cash-advance-purpose')
        .on('click.cashAdvanceSetup', '.btn-edit-cash-advance-purpose', function () {
            const button = this;

            $('#cashAdvancePurposeId').val(button.dataset.purposeId || '');
            $('#cashAdvancePurposeCode').val(button.dataset.purposeCode || '');
            $('#cashAdvancePurposeName').val(button.dataset.purposeName || '');
            $('#cashAdvancePurposeActive').prop('checked', button.dataset.purposeActive === '1');
            $('#cashAdvancePurposePriority').prop('checked', button.dataset.purposePriority === '1');
            $('#cashAdvancePurposeSpecify').prop('checked', button.dataset.purposeSpecify === '1');
            $('#cashAdvancePurposeCode').trigger('focus');
        });

    $(document)
        .off('click.cashAdvanceSetup', '.btn-delete-cash-advance-purpose')
        .on('click.cashAdvanceSetup', '.btn-delete-cash-advance-purpose', function () {
            const purposeId = this.dataset.purposeId;
            const deleteUrl = (CFG.routes.setupPurposeDelete || '').replace('__ID__', purposeId);

            if (!purposeId || !deleteUrl) return;

            Swal.fire({
                title: 'Delete this purpose?',
                text: 'It will no longer be available for new Cash Advance requests.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete',
                confirmButtonColor: '#dc3545'
            }).then(result => {
                if (!result.isConfirmed) return;

                fetch(deleteUrl, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' }
                })
                    .then(async response => {
                        const data = await response.json();
                        if (!response.ok) {
                            throw new Error(data.message || 'Unable to delete purpose.');
                        }
                        return data;
                    })
                    .then(data => {
                        if (!data.status) {
                            throw new Error(data.message || 'Unable to delete purpose.');
                        }

                        window.location.reload();
                    })
                    .catch(error => Swal.fire('Error', error.message || 'Unable to delete purpose.', 'error'));
            });
        });

    if (CFG.cashAdvanceSetup?.open) {
        window.setTimeout(showSetupModal, 0);
    }
}

function validationError(xhr, fallback) {
    if (xhr?.status === 422) {
        const errors = xhr.responseJSON?.errors || {};
        const message = Object.values(errors).map(item => item?.[0]).filter(Boolean).join('<br>');
        Swal.fire('Validation Error', message || fallback, 'error');
        return;
    }
    Swal.fire('Error', xhr?.responseJSON?.message || fallback, 'error');
}

function initTable() {
    adminCashAdvanceTable = $('#adminCashAdvanceTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
        dom: "<'dt-scroll'tr>",
        language: { emptyTable: 'No cash advance requests found.' }
    });
    window.LeaveCreditDataTableFooter?.bind(adminCashAdvanceTable);

    $('#adminCashAdvanceSearch').on('keyup', function () {
        adminCashAdvanceTable.search(this.value).draw();
    });
}

function initAdditionalRequestTable() {
    if (additionalRequestTable || !$('#additionalDeductionRequestTable').length) return;
    additionalRequestTable = $('#additionalDeductionRequestTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
        dom: "<'dt-scroll'tr>",
        language: { emptyTable: 'No additional deduction requests found.' }
    });
    window.LeaveCreditDataTableFooter?.bind(additionalRequestTable);
    $('#additionalRequestSearch').on('keyup', function () {
        additionalRequestTable.search(this.value).draw();
    });
}

function adjustVisibleTable() {
    window.setTimeout(function () {
        if (activeCashAdvanceView === 'cash_advances' && adminCashAdvanceTable) {
            adminCashAdvanceTable.columns.adjust().draw(false);
            if (adminCashAdvanceTable.responsive) adminCashAdvanceTable.responsive.recalc();
        }
        if (activeCashAdvanceView === 'additional_deductions' && additionalRequestTable) {
            additionalRequestTable.columns.adjust().draw(false);
            if (additionalRequestTable.responsive) additionalRequestTable.responsive.recalc();
        }
    }, 0);
}

function setCashAdvanceView(viewName, options = {}) {
    const nextView = viewName === 'additional_deductions' ? 'additional_deductions' : 'cash_advances';
    if (options.captureCurrent !== false && cashAdvanceFilterState && nextView !== activeCashAdvanceView) {
        saveCashAdvanceFilterState();
    }

    activeCashAdvanceView = nextView;
    const additional = activeCashAdvanceView === 'additional_deductions';
    $('#cashAdvanceManagementView').toggleClass('d-none', additional).attr('aria-hidden', String(additional));
    $('#additionalDeductionRequestsView').toggleClass('d-none', !additional).attr('aria-hidden', String(!additional));
    $('#cashAdvanceMainOnlyControls').toggleClass('d-none', additional);
    $('#cashAdvanceAdditionalOnlyControls').toggleClass('d-none', !additional);
    $('#cashAdvanceManagementTab')
        .toggleClass('active', !additional)
        .attr('aria-selected', String(!additional));
    $('#additionalDeductionTab')
        .toggleClass('active', additional)
        .attr('aria-selected', String(additional));
    const tabState = cashAdvanceFilterState?.[activeCashAdvanceView] || { status: defaultStatusFor(activeCashAdvanceView) };
    renderStatusOptions(activeCashAdvanceView, tabState.status);
    $('#cashAdvancePageSubtitle').text(additional
        ? 'Review and process employee requests for increased recurring deductions.'
        : 'Review employee requests and configure amortization before approval.');
    adjustVisibleTable();
    $('#cashAdvancePageTitle').trigger('focus');

    if (additional && ROUTES.additionalRead) {
        $.ajax({
            type: 'POST',
            url: ROUTES.additionalRead,
            headers: { 'X-CSRF-TOKEN': CSRF }
        }).always(function () {
            if (typeof window.refreshNotifications === 'function') {
                window.refreshNotifications();
            }
        });
    }
}

function actionButtons(row) {
    const buttons = [`
        <button
            type="button"
            class="btn btn-sm btn-outline-primary btn-view-admin-ca"
            data-id="${row.id}"
            title="View"
        >
            <i class="fas fa-eye"></i>
        </button>
    `];
    if (PERMISSIONS.print) {
        buttons.push(`<a target="_blank" class="btn btn-sm btn-outline-secondary" href="${ROUTES.print.replace('__ID__', row.id)}" title="Print"><i class="fas fa-print"></i></a>`);
    }
    if (row.status === 'pending' && row.filing_gate_status !== 'held' && row.authorized_for_deduction && (!row.operations_manager_status || row.operations_manager_status === 'approved') && PERMISSIONS.approve) {
        buttons.push(`
            <button
                type="button"
                class="btn btn-sm btn-outline-success btn-approve-ca"
                data-id="${row.id}"
                title="Approve"
            >
                <i class="fas fa-check"></i>
            </button>
        `);
    }
    if (row.status === 'pending' && row.filing_gate_status !== 'held' && (!row.operations_manager_status || row.operations_manager_status === 'approved') && PERMISSIONS.reject) {
        buttons.push(`
            <button
                type="button"
                class="btn btn-sm btn-outline-danger btn-reject-ca"
                data-id="${row.id}"
                title="Disapprove"
            >
                <i class="fas fa-trash"></i>
            </button>
        `);
    }
    return `<div class="text-end d-flex justify-content-end gap-1">${buttons.join('')}</div>`;
}

const CASH_ADVANCE_STATUS_OPTIONS = {
    cash_advances: [
        { value: '', label: 'All' },
        { value: 'pending', label: 'Pending' },
        { value: 'approved', label: 'Approved' },
        { value: 'ongoing', label: 'Ongoing' },
        { value: 'fully_paid', label: 'Fully Paid' },
        { value: 'rejected', label: 'Disapproved' }
    ],
    additional_deductions: [
        { value: 'pending', label: 'Pending' },
        { value: 'approved', label: 'Approved' },
        { value: 'rejected', label: 'Disapproved' },
        { value: 'all', label: 'All' }
    ]
};

const CASH_ADVANCE_DEFAULT_STATUS = {
    cash_advances: '',
    additional_deductions: 'pending'
};

let cashAdvanceFilterState = null;

function statusOptionsFor(viewName) {
    return CASH_ADVANCE_STATUS_OPTIONS[viewName] || CASH_ADVANCE_STATUS_OPTIONS.cash_advances;
}

function defaultStatusFor(viewName) {
    return CASH_ADVANCE_DEFAULT_STATUS[viewName] ?? '';
}

function normalizeStatusFor(viewName, value) {
    const candidate = value === null || value === undefined ? '' : String(value);
    return statusOptionsFor(viewName).some(option => option.value === candidate)
        ? candidate
        : defaultStatusFor(viewName);
}

function defaultCashAdvanceFilterState(activeTab = 'cash_advances') {
    return {
        active_tab: activeTab === 'additional_deductions' ? 'additional_deductions' : 'cash_advances',
        shared: { date_from: '', date_to: '', branch_id: '', department_id: '' },
        cash_advances: { status: defaultStatusFor('cash_advances') },
        additional_deductions: { status: defaultStatusFor('additional_deductions') }
    };
}

function normalizeCashAdvanceFilterState(saved) {
    const raw = saved && typeof saved === 'object' ? saved : {};
    const shared = raw.shared && typeof raw.shared === 'object' ? raw.shared : raw;
    const main = raw.cash_advances && typeof raw.cash_advances === 'object' ? raw.cash_advances : {};
    const additional = raw.additional_deductions && typeof raw.additional_deductions === 'object' ? raw.additional_deductions : {};
    const state = defaultCashAdvanceFilterState(raw.active_tab);

    state.shared = {
        date_from: shared.date_from || '',
        date_to: shared.date_to || '',
        branch_id: shared.branch_id || '',
        department_id: shared.department_id || ''
    };
    state.cash_advances.status = normalizeStatusFor('cash_advances', main.status ?? raw.status);
    state.additional_deductions.status = normalizeStatusFor('additional_deductions', additional.status ?? raw.additional_status);

    return state;
}

function renderStatusOptions(viewName, value) {
    const selected = normalizeStatusFor(viewName, value);
    const $status = $('#adminCashAdvanceStatus');

    $status.html(statusOptionsFor(viewName).map(option =>
        `<option value="${escapeHtml(option.value)}">${escapeHtml(option.label)}</option>`
    ).join(''));
    $status.val(selected);
    if ($status.hasClass('select2-hidden-accessible')) {
        $status.trigger('change.select2');
    }

    return selected;
}

function rememberVisibleCashAdvanceFilters() {
    if (!cashAdvanceFilterState) return;

    cashAdvanceFilterState.shared = {
        date_from: $('#adminCashAdvanceDateFrom').val() || '',
        date_to: $('#adminCashAdvanceDateTo').val() || '',
        branch_id: $('#adminCashAdvanceBranch').val() || '',
        department_id: $('#adminCashAdvanceDepartment').val() || ''
    };

    const tabState = activeCashAdvanceView === 'additional_deductions'
        ? cashAdvanceFilterState.additional_deductions
        : cashAdvanceFilterState.cash_advances;
    tabState.status = normalizeStatusFor(activeCashAdvanceView, $('#adminCashAdvanceStatus').val());
    cashAdvanceFilterState.active_tab = activeCashAdvanceView;
}

function saveCashAdvanceFilterState() {
    rememberVisibleCashAdvanceFilters();
    CASH_ADVANCE_FILTER_STATE?.save(cashAdvanceFilterState || defaultCashAdvanceFilterState(activeCashAdvanceView));
}

function restoreCashAdvanceFilterState() {
    cashAdvanceFilterState = normalizeCashAdvanceFilterState(CASH_ADVANCE_FILTER_STATE?.load());
    const shared = cashAdvanceFilterState.shared;

    $('#adminCashAdvanceDateFrom').val(shared.date_from);
    $('#adminCashAdvanceDateTo').val(shared.date_to);
    window.HrmisFilterState?.restoreSelectValue('#adminCashAdvanceBranch', shared.branch_id);
    window.HrmisFilterState?.restoreSelectValue('#adminCashAdvanceDepartment', shared.department_id);

    return cashAdvanceFilterState.active_tab;
}

function filters() {
    return {
        status: $('#adminCashAdvanceStatus').val() || 'all',
        date_from: $('#adminCashAdvanceDateFrom').val() || '',
        date_to: $('#adminCashAdvanceDateTo').val() || '',
        branch_id: $('#adminCashAdvanceBranch').val() || '',
        department_id: $('#adminCashAdvanceDepartment').val() || ''
    };
}

const scheduleCashAdvanceFilterReload = window.HrmisFilterState?.createReloadScheduler
    ? window.HrmisFilterState.createReloadScheduler(() => { saveCashAdvanceFilterState(); loadActiveCashAdvanceView(); })
    : () => { saveCashAdvanceFilterState(); loadActiveCashAdvanceView(); };

function loadRows() {
    $.get(ROUTES.list, filters(), function (response) {
        adminCashAdvanceTable.clear();
        (response.data || []).forEach(function (row, index) {
            adminCashAdvanceTable.row.add([
                index + 1,
                `${escapeHtml(row.employee_code)} ${escapeHtml(row.employee_name)}`,
                money(row.requested_amount),
                money(row.approved_amount),
                money(row.remaining_balance),
                row.authorized_for_deduction ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>',
                escapeHtml(row.requested_at || ''),
                filingGateBadge(row),
                actionButtons(row)
            ]);
        });
        adminCashAdvanceTable.draw();
    });
}

function loadDeductions() {
    $.get(ROUTES.deductions, function (response) {
        const options = (response.data || []).map(row => `<option value="${row.id}">${escapeHtml(row.name)}</option>`).join('');
        $('#cashAdvanceDeductionId').html(options).val(response.default_id || '');
        if ($.fn.select2 && $('#cashAdvanceDeductionId').hasClass('select2-hidden-accessible')) {
            $('#cashAdvanceDeductionId').trigger('change.select2');
        }
    });
}

function loadAdditionalRequests() {
    const activeFilters = filters();
    $.get(ROUTES.additionalRequests, activeFilters, function (response) {
        const rows = response.data || [];
        initAdditionalRequestTable();
        const status = activeFilters.status || 'pending';
        additionalRequestTable.settings()[0].oLanguage.sEmptyTable = status === 'pending' ? 'No pending additional deduction requests.' : 'No additional deduction requests found.';
        additionalRequestTable.clear();
        rows.forEach((row, index) => additionalRequestTable.row.add([index + 1, `#${row.id}`, escapeHtml(row.employee_name || `Employee #${row.employee_id}`), `#${row.cash_advance_id || '-'}`, `#${row.charge_id || '-'}`, money(row.approved_cash_advance_amount), money(row.remaining_balance), money(row.base_deduction), money(row.current_additional_recurring_deduction), money(row.requested_amount), escapeHtml(row.requested_effective_cutoff_label || row.requested_effective_date || ''), badge(row.status), escapeHtml(row.requested_at || ''), row.status === 'pending' ? `<button type="button" class="btn btn-sm btn-outline-primary btn-review-additional" data-id="${row.id}" data-amount="${row.requested_amount}" data-cutoff-label="${escapeHtml(row.requested_effective_cutoff_label || row.requested_effective_date || '')}" data-name="${escapeHtml(row.employee_name || '')}" data-reason="${escapeHtml(row.employee_reason || '')}">Review</button>` : '']));
        additionalRequestTable.draw();
    }).fail(xhr => validationError(xhr, 'Failed to load additional deduction requests.'));
}

function loadActiveCashAdvanceView() {
    if (activeCashAdvanceView === 'additional_deductions') {
        loadAdditionalRequests();
        return;
    }

    loadRows();
}

function openAdditionalReview(button) {
    selectedAdditional = $(button).data();
    $.get(ROUTES.additionalCutoffs.replace('__ID__', selectedAdditional.id)).done(function (response) {
        const cutoffs = response.data || [];
        if (!cutoffs.length) {
            Swal.fire('Cut-off No Longer Available', 'No unposted, unreleased scheduled Cut-off remains. The request cannot be approved retroactively.', 'warning');
            return;
        }
        $('#reviewAdditionalId').val(selectedAdditional.id);
        $('#reviewAdditionalAmount').val(selectedAdditional.amount);
        $('#reviewAdditionalCutoff').html('<option value="">Select an available cut-off</option>' + cutoffs.map(cutoff => `<option value="${escapeHtml(cutoff.key)}">${escapeHtml(cutoff.label)}</option>`).join(''));
        const requestedIsAvailable = cutoffs.some(cutoff => cutoff.key === response.requested_cutoff);
        $('#reviewAdditionalCutoff').val(requestedIsAvailable ? response.requested_cutoff : '').trigger('change');
        $('#reviewAdditionalRemarks').val('');
        const requestedCutoff = response.requested_cutoff_label || selectedAdditional.cutoffLabel || 'Cut-off not provided';
        const employeeReason = String(response.employee_reason || selectedAdditional.reason || '').trim();
        const availabilityMessage = requestedIsAvailable
            ? 'The requested cut-off is still available.'
            : 'The requested cut-off is no longer available. Select a later valid cut-off or disapprove the request.';
        $('#reviewAdditionalInfo').html(`
            <div class="additional-review-summary-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></div>
            <div>
                <div class="additional-review-summary-label">Employee request</div>
                <div class="additional-review-summary-name">${escapeHtml(selectedAdditional.name || 'Employee')}</div>
                <div class="additional-review-summary-meta">Requested additional deduction effective ${escapeHtml(requestedCutoff)}</div>
            </div>
            <div class="additional-review-summary-amount"><small>Requested amount</small>${money(selectedAdditional.amount)}</div>
            <div class="additional-review-note additional-review-employee-reason"><strong>Employee reason:</strong> ${escapeHtml(employeeReason || 'No reason provided.')}</div>
            <div class="additional-review-note ${requestedIsAvailable ? '' : 'is-warning'}">${escapeHtml(availabilityMessage)}</div>
        `);
        $('#reviewAdditionalDeductionModal').modal('show');
    }).fail(xhr => validationError(xhr, 'Failed to load available Cash Advance Cut-offs.'));
}

function amortizationPreview() {
    const month = String($('#cashAdvanceEndMonth').val() || '').split('-');
    $('#cashAdvanceEndYearValue').val(month[0] || '');
    $('#cashAdvanceEndMonthValue').val(month[1] ? Number(month[1]) : '');
}

function syncDeductionFrequency() {
    const weekly = $('#cashAdvancePayrollType').val() === 'weekly';
    const frequency = $('#deductionFrequency');
    const endPeriod = $('#cashAdvanceEndCutoff');

    if (weekly) {
        frequency.html('<option value="weekly">Every Weekly Period</option>').val('weekly');
        endPeriod.html([
            '<option value="1">1st Week</option>',
            '<option value="2">2nd Week</option>',
            '<option value="3">3rd Week</option>',
            '<option value="4">4th Week</option>'
        ].join(''));
        $('#cashAdvanceEndPeriodLabel').text('End Week');
    } else {
        frequency.html([
            '<option value="semi_monthly">Every 15th and 30th Cut-Off</option>',
            '<option value="monthly_first_cutoff">Every 15th Cut-Off Only</option>',
            '<option value="monthly_month_end">Every 30th Cut-Off Only</option>'
        ].join(''));
        if (!['1', '2'].includes(String(endPeriod.val()))) endPeriod.val('2');
        $('#cashAdvanceEndPeriodLabel').text('End Cut-Off');
    }
    amortizationPreview();
}

function renderCashAdvanceTermOptions(data) {
    const $select = $('#cashAdvancePayableTerm');
    const options = Array.isArray(data?.options) ? data.options : [];
    const historicalTerm = Number(selectedRequest?.payable_term_months || 0);
    const current = String($select.val() || '');
    const values = new Set(options.map(value => String(value)));
    const displayOptions = options.slice();
    const retainingHistoricalTerm = historicalTerm > 12 && !values.has(String(historicalTerm));

    if (retainingHistoricalTerm) {
        displayOptions.push(historicalTerm);
    }

    $select.empty().append(new Option(displayOptions.length ? 'Select an eligible term' : 'No eligible term available', ''));
    displayOptions.forEach(months => {
        const isHistorical = Number(months) > 12;
        const label = `${months} month${Number(months) === 1 ? '' : 's'}${isHistorical ? ' (historical)' : ''}`;
        $select.append(new Option(label, months));
    });

    const selectedValue = values.has(current) || (retainingHistoricalTerm && current === String(historicalTerm))
        ? current
        : '';
    $select.val(selectedValue);
    $select.prop('disabled', displayOptions.length === 0).trigger('change.select2');
    $('#cashAdvanceTermOptionsMessage').text(
        retainingHistoricalTerm
            ? 'The stored historical term is retained; new term changes are limited to the remaining eligible payroll months of the current year.'
            : (data?.message || 'Maximum term is limited to the remaining eligible payroll months of the current year.')
    );
    $('#approveCashAdvanceForm button[type="submit"]').prop('disabled', displayOptions.length === 0);
}

function refreshCashAdvanceTermOptions() {
    const id = $('#approveCashAdvanceId').val();
    const coverageType = $('#cashAdvanceCoverageType').val();
    if (!id || coverageType === 'whole_month') {
        return;
    }

    const regularSelected = $('#regularPeriodSelection input[name="regular_periods[]"]:checked').length > 0;
    const weeklySelected = $('#weeklyPeriodSelection input[name="weekly_periods[]"]:checked').length > 0;
    if ((coverageType === 'cutoff' && !regularSelected) || (coverageType === 'weekly' && !weeklySelected)) {
        renderCashAdvanceTermOptions({
            options: [],
            message: 'Select at least one payroll period to determine the eligible Payable Term options.'
        });
        return;
    }

    const requestSequence = ++cashAdvanceTermOptionsRequestSequence;
    $('#cashAdvancePayableTerm').prop('disabled', true);
    $.ajax({
        type: 'POST',
        url: ROUTES.termOptions.replace('__ID__', id),
        data: $('#approveCashAdvanceForm').serialize(),
        headers: { 'X-CSRF-TOKEN': CSRF },
        success: response => {
            if (requestSequence !== cashAdvanceTermOptionsRequestSequence) return;
            renderCashAdvanceTermOptions(response.data || {});
            calculateCashAdvanceSchedule();
        },
        error: xhr => {
            if (requestSequence !== cashAdvanceTermOptionsRequestSequence) return;
            renderCashAdvanceTermOptions({
                options: [],
                message: xhr.responseJSON?.message || 'Unable to determine the remaining eligible payroll months for this Cash Advance.'
            });
        }
    });
}

function calculateLegacyCashAdvanceSchedule() {
    amortizationPreview();
    const id = $('#approveCashAdvanceId').val();
    if (!id || !$('#cashAdvanceEndMonth').val()) return;
    $.ajax({ type: 'POST', url: ROUTES.preview.replace('__ID__', id), data: $('#approveCashAdvanceForm').serialize(), headers: { 'X-CSRF-TOKEN': CSRF }, success: function(response) {
        const data = response.data || {};
        $('#cashAdvanceStartCutoff').val(data.start?.label || '-');
        $('#cashAdvanceInstallmentCount').val(data.installment_count || 0);
        $('#cashAdvanceRegularAmortization').val(money(data.regular_amortization));
        $('#cashAdvanceFinalAmortization').val(money(data.final_amortization));
        $('#amortizationPreview').text(`${data.installment_count || 0} canonical payroll installment(s). Regular: ${money(data.regular_amortization)}. Final: ${money(data.final_amortization)}.`);
    }, error: xhr => validationError(xhr, 'Unable to calculate the Cash Advance schedule.') });
}

function syncCashAdvanceManualStartFields() {
    const manual = !$('#cashAdvanceAutoStartPeriod').prop('checked');
    const weekly = $('#cashAdvanceCoverageType').val() === 'weekly';
    const $period = $('#cashAdvanceStartPayPeriod');
    const current = String($period.val() || '');
    const options = weekly
        ? [[1, '1st Week'], [2, '2nd Week'], [3, '3rd Week'], [4, '4th Week']]
        : [[1, '15th of the Month'], [2, '30th of the Month']];

    $period.empty();
    options.forEach(option => $period.append(new Option(option[1], option[0])));
    $period.val(options.some(option => String(option[0]) === current) ? current : String(options[0][0]));
    $('#cashAdvanceStartPeriodLabel').text(weekly ? 'Start Week' : 'Start Cut-off');
    $('#cashAdvanceManualStartFields').toggleClass('d-none', !manual);
    $('#cashAdvanceStartMonth, #cashAdvanceStartPayPeriod').prop('disabled', !manual).prop('required', manual);
}

function syncCashAdvanceCoverageInputs() {
    const coverageType = $('#cashAdvanceCoverageType').val();
    const weekly = coverageType === 'weekly';
    const legacyWholeMonth = coverageType === 'whole_month';
    const $regularInputs = $('#regularPeriodSelection input[name="regular_periods[]"]');
    $('#regularPeriodSelection').toggleClass('d-none', weekly || legacyWholeMonth);
    $('#weeklyPeriodSelection').toggleClass('d-none', !weekly);
    $regularInputs.each(function () {
        $(this).closest('label').toggleClass('d-none', weekly || legacyWholeMonth);
        $(this).prop('disabled', weekly || legacyWholeMonth);
    });
    $('#cashAdvanceEndPeriodLabel').text(weekly ? 'End Week' : legacyWholeMonth ? 'End Period' : 'End Cut-Off');
    syncCashAdvanceManualStartFields();
    refreshCashAdvanceTermOptions();
}

function calculateCashAdvanceSchedule() {
    const id = $('#approveCashAdvanceId').val();
    if (!id || !$('#cashAdvancePayableTerm').val()) {
        return;
    }
    if (!$('#cashAdvanceAutoStartPeriod').prop('checked')
        && (!$('#cashAdvanceStartMonth').val() || !$('#cashAdvanceStartPayPeriod').val())) {
        return;
    }

    const coverageType = $('#cashAdvanceCoverageType').val();
    if (coverageType === 'whole_month') {
        // Explicit Whole Month rows are legacy-readable only. Do not send the
        // new approval/preview contract for them.
        return;
    }
    const hasRegularSelection = $('#regularPeriodSelection input[name="regular_periods[]"]:checked').length > 0;
    const hasWeeklySelection = $('.cash-advance-week:checked').length > 0;
    if ((coverageType === 'cutoff' && !hasRegularSelection) || (coverageType === 'weekly' && !hasWeeklySelection)) {
        return;
    }

    const requestSequence = ++cashAdvanceScheduleRequestSequence;

    $.ajax({
        type: 'POST',
        url: ROUTES.preview.replace('__ID__', id),
        data: $('#approveCashAdvanceForm').serialize(),
        headers: { 'X-CSRF-TOKEN': CSRF },
        success: function (response) {
            if (requestSequence !== cashAdvanceScheduleRequestSequence) {
                return;
            }
            const data = response.data || {};
            const start = data.start || {};
            const end = data.end || {};
            $('#cashAdvanceStartCutoff').val(start.label || '-');
            $('#cashAdvanceEndMonth').val(end.year && end.month ? String(end.year) + '-' + String(end.month).padStart(2, '0') : '-');
            $('#cashAdvanceEndCutoff').val(end.label || '-');
            $('#cashAdvanceEndYearValue').val(end.year || '');
            $('#cashAdvanceEndMonthValue').val(end.month || '');
            $('#cashAdvanceEndPayPeriodValue').val(end.display_period || end.payroll_period || '');
            $('#cashAdvanceInstallmentCount').val(data.installment_count || 0);
            $('#cashAdvanceRegularAmortization').val(money(data.regular_amortization));
            $('#cashAdvanceFinalAmortization').val(money(data.final_amortization));
            $('#amortizationPreview').text((data.installment_count || 0) + ' canonical payroll installment(s). Regular: ' + money(data.regular_amortization) + '. Final: ' + money(data.final_amortization) + '.');
        },
        error: xhr => {
            if (requestSequence === cashAdvanceScheduleRequestSequence) {
                validationError(xhr, 'Unable to calculate the Cash Advance schedule.');
            }
        }
    });
}

function renderCashAdvanceApprovalSummary(request) {
    const purpose = escapeHtml(request.purpose_name_snapshot || request.purpose || '-');
    const payableTerm = escapeHtml(request.payable_term_months ? `${request.payable_term_months} months` : request.preferred_terms || 'Legacy');
    const authorization = request.authorized_for_deduction
        ? '<span class="badge rounded-pill bg-success">Confirmed</span>'
        : '<span class="badge rounded-pill bg-secondary">Not confirmed</span>';
    const priority = request.purpose_is_priority_snapshot
        ? '<span class="badge rounded-pill bg-primary">Priority</span>'
        : '<span class="badge rounded-pill bg-light text-dark border">Standard</span>';
    const purposeDetails = request.purpose_specify
        ? `<div class="approval-summary-value approval-summary-value--muted">${escapeHtml(request.purpose_specify)}</div>`
        : '';
    const cashAdvanceLetterViewUrl = request.cash_advance_letter_view_url || request.cash_advance_letter_url;
    const cashAdvanceLetter = request.has_cash_advance_letter && cashAdvanceLetterViewUrl
        ? `<a class="btn btn-sm btn-outline-primary mt-2" href="${escapeHtml(cashAdvanceLetterViewUrl)}" target="_blank" rel="noopener noreferrer"><i class="fas fa-external-link-alt me-1" aria-hidden="true"></i>View / Download Letter</a>`
        : '<div class="approval-summary-value approval-summary-value--muted">No attachment</div>';
    const cashAdvanceLetterName = request.has_cash_advance_letter && request.cash_advance_letter_original_name
        ? `<div class="approval-summary-value approval-summary-value--muted">${escapeHtml(request.cash_advance_letter_original_name)}</div>`
        : '';

    return `
        <div class="approval-summary-top">
            <div class="approval-summary-employee">
                <div class="approval-summary-avatar"><i class="fas fa-user" aria-hidden="true"></i></div>
                <div>
                    <div class="approval-summary-eyebrow">Employee</div>
                    <div class="approval-summary-name">${escapeHtml(request.employee_name || 'Employee')}</div>
                    <div class="approval-summary-request-id">Cash advance request #${escapeHtml(request.id || '')}</div>
                </div>
            </div>
            <div class="approval-summary-amount">
                <div class="approval-summary-eyebrow">Requested amount</div>
                <strong>PHP ${money(request.requested_amount)}</strong>
            </div>
        </div>
        <div class="approval-summary-grid">
            <div><div class="approval-summary-label">Purpose</div><div class="approval-summary-value">${purpose}</div>${purposeDetails}</div>
            <div><div class="approval-summary-label">Requested term</div><div class="approval-summary-value">${payableTerm}</div></div>
            <div><div class="approval-summary-label">Purpose type</div><div class="approval-summary-value">${priority}</div></div>
            <div><div class="approval-summary-label">Salary authorization</div><div class="approval-summary-value">${authorization}</div></div>
            <div><div class="approval-summary-label">Existing unpaid balance</div><div class="approval-summary-value">PHP ${money(request.existing_balance_amount)}</div></div>
            <div><div class="approval-summary-label">Cash Advance Letter</div>${cashAdvanceLetterName}${cashAdvanceLetter}</div>
        </div>
    `;
}

function openApprove(id) {
    $.get(ROUTES.show.replace('__ID__', id), function (response) {
        selectedRequest = response.data || {};
        $('#approveCashAdvanceId').val(id);
        $('#approvedAmount').val(selectedRequest.requested_amount || '');
        const coverageType = selectedRequest.coverage_type || 'cutoff';
        const coverage = $('#cashAdvanceCoverageType')[0];
        const legacyWholeMonthOption = coverage?.querySelector('option[value="whole_month"]');
        if (coverageType === 'whole_month' && !legacyWholeMonthOption) {
            coverage?.add(new Option('15th & 30th of the Month (legacy)', 'whole_month'));
        } else if (coverageType !== 'whole_month' && legacyWholeMonthOption) {
            legacyWholeMonthOption.remove();
        }
        const selectedPeriods = new Set((selectedRequest.selected_periods || []).map(Number));
        const hasPersistedFrequency = Boolean(selectedRequest.coverage_type || selectedPeriods.size);
        $('#cashAdvanceCoverageType').val(coverageType).trigger('change.select2');
        $('#cashAdvancePayableTerm').val(String(selectedRequest.payable_term_months || '')).trigger('change.select2');
        if (selectedRequest.payable_term_months
            && !$('#cashAdvancePayableTerm option[value="' + selectedRequest.payable_term_months + '"]').length) {
            const historicalTerm = Number(selectedRequest.payable_term_months);
            $('#cashAdvancePayableTerm').append(new Option(
                `${historicalTerm} months (historical)`,
                historicalTerm,
                true,
                true,
            ));
        }
        $('#regularPeriodSelection input[name="regular_periods[]"]').each(function () {
            const period = Number(this.value);
            this.checked = coverageType === 'cutoff'
                ? (hasPersistedFrequency ? selectedPeriods.has(period) : false)
                : false;
        });
        $('.cash-advance-week').each(function () {
            const week = Number(this.value);
            this.checked = coverageType === 'weekly'
                && (selectedPeriods.has(week) || selectedPeriods.has(week + 3));
        });
        $('#cashAdvanceSelectAllWeeks').prop('checked', coverageType === 'weekly' && $('.cash-advance-week:checked').length === $('.cash-advance-week').length);
        $('#cashAdvancePayrollType').val(coverageType === 'weekly' ? 'weekly' : 'regular_cutoff');
        $('#deductionFrequency').val('semi_monthly').trigger('change');
        $('#approvalRemarks').val('');
        $('#cashAdvanceAutoStartPeriod').prop('checked', true);
        $('#cashAdvanceStartMonth').val('');
        $('#cashAdvanceStartPayPeriod').empty();
        $('#approveCashAdvanceInfo').html(`
            <strong>${escapeHtml(selectedRequest.employee_name)}</strong><br>
            Requested: ${money(selectedRequest.requested_amount)}<br>
            Purpose: ${escapeHtml(selectedRequest.purpose_name_snapshot || selectedRequest.purpose || '')}${selectedRequest.purpose_specify ? ` — ${escapeHtml(selectedRequest.purpose_specify)}` : ''}<br>
            Purpose Priority: ${selectedRequest.purpose_is_priority_snapshot ? 'Yes' : 'No'}<br>
            Requested Payable Term: ${escapeHtml(selectedRequest.payable_term_months ? `${selectedRequest.payable_term_months} months` : selectedRequest.preferred_terms || 'Legacy')}<br>
            Authorization: ${selectedRequest.authorized_for_deduction ? 'Confirmed' : 'Not authorized'}
            <br>Existing unpaid Vale balance: ${money(selectedRequest.existing_balance_amount)}
        `);
        $('#approveCashAdvanceInfo').html(renderCashAdvanceApprovalSummary(selectedRequest));
        syncCashAdvanceCoverageInputs();
        syncCashAdvanceManualStartFields();
        refreshCashAdvanceTermOptions();
        $('#approveCashAdvanceModal').modal('show');
    });
}

function openReject(id) {
    $('#rejectCashAdvanceId').val(id);
    $('#rejectedReason').val('');
    $('#rejectCashAdvanceModal').modal('show');
}

function detailsCardHeader(title, subtitle, icon) {
    return `
        <div class="details-card-header">
            <div class="details-card-icon"><i class="fas ${icon}" aria-hidden="true"></i></div>
            <div>
                <h6 class="details-card-title">${escapeHtml(title)}</h6>
                <small class="details-card-subtitle">${escapeHtml(subtitle)}</small>
            </div>
        </div>`;
}

function detailCard(title, subtitle, icon, body, className = '') {
    return `
        <section class="details-card ${className}">
            ${detailsCardHeader(title, subtitle, icon)}
            <div class="details-card-body">${body}</div>
        </section>`;
}

function detailTable(title, subtitle, rows, columns) {
    return `
        <section class="details-card details-table-card">
            ${detailsCardHeader(title, subtitle, 'fa-table')}
            <div class="details-table-wrap table-responsive">
                <table class="table table-hover details-table">
                    <thead><tr>${columns.map(col => `<th>${escapeHtml(col.label)}</th>`).join('')}</tr></thead>
                    <tbody>
                        ${(rows || []).map(row => `<tr>${columns.map(col => `<td>${col.render ? col.render(row) : escapeHtml(row[col.key] ?? '')}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="details-empty">No records found.</td></tr>`}
                    </tbody>
                </table>
            </div>
        </section>`;
}

function detailInfo(label, value, className = '') {
    const hasValue = value !== null && value !== undefined && String(value).trim() !== '';
    return `
        <div class="details-info-item ${className}">
            <div class="details-info-label">${escapeHtml(label)}</div>
            <div class="details-info-value ${hasValue ? '' : 'details-info-value--muted'}">${hasValue ? value : '-'}</div>
        </div>`;
}

function detailStat(label, value, hint, className = '') {
    return `
        <div class="details-stat ${className}">
            <div class="details-stat-label">${escapeHtml(label)}</div>
            <div class="details-stat-value">${value}</div>
            ${hint ? `<div class="details-stat-hint">${escapeHtml(hint)}</div>` : ''}
        </div>`;
}

function detailsInitials(name) {
    const parts = String(name || 'Employee').trim().split(/\s+/).filter(Boolean);
    return escapeHtml((parts.slice(0, 2).map(part => part.charAt(0)).join('') || 'E').toUpperCase());
}

function showDetails(id) {
    $.get(ROUTES.show.replace('__ID__', id), function (response) {
        const row = response.data || {};
        const requestedAmount = Number(row.requested_amount || 0);
        const approvedAmount = Number(row.approved_amount || 0);
        const paidAmount = Number(row.paid_amount || 0);
        const remainingBalance = Number(row.remaining_balance || 0);
        const balanceTotal = Math.max(approvedAmount, paidAmount + remainingBalance, requestedAmount, 0);
        const paidPercent = balanceTotal > 0 ? Math.min(100, Math.max(0, (paidAmount / balanceTotal) * 100)) : 0;
        const employeeMeta = [row.employee_code, row.department, row.branch].filter(Boolean).join(' • ');
        const selectedPeriods = Array.isArray(row.selected_periods) && row.selected_periods.length
            ? row.selected_periods.map(period => `Period ${period}`).join(', ')
            : '-';
        const purposeNotes = row.purpose_specify || row.remarks || row.rejected_reason || '';

        $('#adminCashAdvanceDetailsBody').html(`
            <div class="details-hero">
                <div class="details-employee">
                    <div class="details-avatar">${detailsInitials(row.employee_name)}</div>
                    <div>
                        <div class="details-eyebrow">Cash Advance Request</div>
                        <h3 class="details-employee-name">${escapeHtml(row.employee_name || 'Employee')}</h3>
                        <div class="details-employee-meta">${escapeHtml(employeeMeta || 'Employee information')}</div>
                    </div>
                </div>
                <div class="details-hero-status">
                    ${badge(row.status)}
                    <small>Current request status</small>
                </div>
            </div>

            <div class="details-stat-grid">
                ${detailStat('Requested amount', money(requestedAmount), 'Original request', 'details-stat--primary')}
                ${detailStat('Approved amount', money(approvedAmount), approvedAmount > 0 ? 'Approved for release' : 'Not approved yet')}
                ${detailStat('Remaining balance', money(remainingBalance), `${Math.round(paidPercent)}% paid`)}
                ${detailStat('Effective deduction', money(row.effective_recurring_deduction), row.deduction_frequency_label || 'Per payroll period')}
            </div>

            <div class="details-content-grid">
                <div class="details-column">
                    ${detailCard('Request information', 'What the employee submitted', 'fa-file-alt', `
                        <div class="details-info-grid">
                            ${detailInfo('Purpose', escapeHtml(row.purpose || '-'))}
                            ${detailInfo('Payable term', escapeHtml(row.payable_term_months ? `${row.payable_term_months} months` : row.preferred_terms || '-'))}
                            ${detailInfo('Requested at', escapeHtml(row.requested_at || '-'))}
                            ${detailInfo('Filing status', escapeHtml(row.filing_gate_label || '-'))}
                            ${detailInfo('Authorization', row.authorized_for_deduction ? '<span class="badge bg-success">Authorized</span>' : '<span class="badge bg-secondary">Not authorized</span>')}
                            ${detailInfo('Authorized at', escapeHtml(row.authorized_at || '-'))}
                            ${detailInfo('Cash Advance Letter', row.has_cash_advance_letter && row.cash_advance_letter_url ? `<a href="${escapeHtml(row.cash_advance_letter_url)}" target="_blank" rel="noopener">View / Download</a>` : '-', 'details-info-item--wide')}
                            ${detailInfo('Purpose details', escapeHtml(row.purpose_specify || '-'), 'details-info-item--wide')}
                        </div>
                    `)}

                    ${detailCard('Repayment setup', 'How the approved amount will be collected', 'fa-calendar-alt', `
                        <div class="details-info-grid">
                            ${detailInfo('Coverage type', escapeHtml(row.coverage_label || row.coverage_type || '-'))}
                            ${detailInfo('Deduction frequency', escapeHtml(row.deduction_frequency_label || '-'))}
                            ${detailInfo('Selected payroll periods', escapeHtml(selectedPeriods))}
                            ${detailInfo('Start deduction', escapeHtml(row.start_cutoff_label || row.start_deduction_date || '-'))}
                            ${detailInfo('Projected completion', escapeHtml(row.projected_completion_date || row.end_cutoff_label || '-'))}
                            ${detailInfo('Payments remaining', escapeHtml(row.projected_remaining_payment_count ?? '0'))}
                            ${detailInfo('Interval', row.deduction_interval_days ? `${escapeHtml(row.deduction_interval_days)} days` : '-')}
                            ${detailInfo('Additional effective cut-off', escapeHtml(row.additional_deduction_effective_cutoff_label || '-'))}
                        </div>
                    `)}
                </div>

                <div class="details-column">
                    <section class="details-card details-balance-card">
                        ${detailsCardHeader('Balance progress', 'Paid versus the approved amount', 'fa-chart-line')}
                        <div class="details-card-body">
                            <div class="details-balance-head">
                                <div>
                                    <div class="details-balance-caption">Paid so far</div>
                                    <div class="details-balance-total">${money(paidAmount)}</div>
                                </div>
                                <div class="text-end">
                                    <div class="details-balance-caption">Total to repay</div>
                                    <div class="fw-bold">${money(balanceTotal)}</div>
                                </div>
                            </div>
                            <div class="details-progress" aria-label="Repayment progress">
                                <div class="details-progress-bar" style="width:${paidPercent.toFixed(2)}%"></div>
                            </div>
                            <div class="details-progress-label"><span>${Math.round(paidPercent)}% paid</span><span>${money(remainingBalance)} remaining</span></div>
                            <div class="details-balance-list">
                                <div class="details-balance-row"><span>Base deduction</span><span>${money(row.base_deduction_per_payroll)}</span></div>
                                <div class="details-balance-row"><span>Additional deduction</span><span>${money(row.additional_recurring_deduction)}</span></div>
                                <div class="details-balance-row"><span>Successful deductions</span><span>${escapeHtml(row.successful_deduction_count ?? 0)}</span></div>
                            </div>
                        </div>
                    </section>

                    ${detailCard('Approval ownership', 'People and organizational context', 'fa-user-check', `
                        <div class="details-info-grid">
                            ${detailInfo(row.approval_owner_label || 'Approval owner', escapeHtml(row.approval_owner_name || row.department_approver_name || row.operations_manager_name || '-'), 'details-info-item--wide')}
                            ${detailInfo('Approval status', badge(row.operations_manager_status || 'legacy'))}
                            ${detailInfo('Approved by', escapeHtml(row.approved_by_name || row.approval_action_user_name || row.approved_by_employee_name || '-'))}
                            ${detailInfo('Department', escapeHtml(row.department || '-'))}
                            ${detailInfo('Branch', escapeHtml(row.branch || '-'))}
                        </div>
                    `)}
                </div>
            </div>

            ${purposeNotes ? detailCard('Notes', 'Additional information attached to this request', 'fa-comment-alt', `<div class="details-note mt-0">${escapeHtml(purposeNotes)}</div>`) : ''}

            ${detailTable('Projected amortization', 'Each scheduled deduction and the balance after it', row.schedules, [
                { key: 'installment_sequence', label: 'No.' },
                { key: 'payroll_cutoff_label', label: 'Payroll period' },
                { key: 'base_amount', label: 'Base amount', render: schedule => money(schedule.base_amount) },
                { key: 'additional_amount', label: 'Additional', render: schedule => money(schedule.additional_amount) },
                { key: 'projected_total', label: 'Total', render: schedule => money(schedule.projected_total) },
                { key: 'remaining_after', label: 'Balance after', render: schedule => money(schedule.remaining_after) },
                { key: 'status', label: 'Status', render: schedule => badge(schedule.status) }
            ])}

            ${detailTable('Activity history', 'Recorded actions related to this repayment account', row.histories, [
                { key: 'created_at', label: 'Date' },
                { key: 'action', label: 'Action' },
                { key: 'description', label: 'Description' },
                { key: 'actor', label: 'Actor' }
            ])}
        `);
        $('#adminCashAdvanceDetailsModal').modal('show');
    });
}

$(function () {
    initCashAdvanceSetup();
    initTable();
    initSelect2();
    initAdditionalRequestTable();
    loadDeductions();
    const initialView = restoreCashAdvanceFilterState();
    setCashAdvanceView(initialView, { captureCurrent: false });
    loadActiveCashAdvanceView();

    $('#adminCashAdvanceStatus, #adminCashAdvanceDateFrom, #adminCashAdvanceDateTo, #adminCashAdvanceBranch, #adminCashAdvanceDepartment').on('change', scheduleCashAdvanceFilterReload);
    $('#adminCashAdvanceStatus, #adminCashAdvanceBranch, #adminCashAdvanceDepartment').on('select2:clear', function () {
        const defaultValue = this.id === 'adminCashAdvanceStatus'
            ? (activeCashAdvanceView === 'additional_deductions' ? 'all' : '')
            : '';
        const $control = $(this);
        $control.val(defaultValue).trigger('change.select2');
        if ($control.hasClass('select2-hidden-accessible')) {
            window.setTimeout(() => $control.select2('close'), 0);
        }
        scheduleCashAdvanceFilterReload();
    });
    $('#adminCashAdvanceResetFilters').on('click', function () {
        $('#adminCashAdvanceStatus, #adminCashAdvanceDateFrom, #adminCashAdvanceDateTo, #adminCashAdvanceBranch, #adminCashAdvanceDepartment').val('');
        cashAdvanceFilterState = defaultCashAdvanceFilterState(activeCashAdvanceView);
        renderStatusOptions(activeCashAdvanceView, defaultStatusFor(activeCashAdvanceView));
        $('#adminCashAdvanceBranch, #adminCashAdvanceDepartment').trigger('change.select2');
        CASH_ADVANCE_FILTER_STATE?.clear();
        saveCashAdvanceFilterState();
        loadActiveCashAdvanceView();
    });
    $('#cashAdvanceManagementTab').on('click', function () {
        setCashAdvanceView('cash_advances');
        saveCashAdvanceFilterState();
        loadActiveCashAdvanceView();
    });
    $('#additionalDeductionTab').on('click', function () {
        setCashAdvanceView('additional_deductions');
        saveCashAdvanceFilterState();
        loadActiveCashAdvanceView();
    });
    $('#approvedAmount, #cashAdvanceEndMonth, #cashAdvanceEndCutoff').on('input change', amortizationPreview);
    $('#cashAdvancePayrollType').on('change', function () {
        syncDeductionFrequency();
        calculateCashAdvanceSchedule();
    });
    $('#deductionFrequency').on('change', syncDeductionFrequency);
    $('#approvedAmount, #cashAdvanceEndMonth, #cashAdvanceEndCutoff, #deductionFrequency').on('change', calculateCashAdvanceSchedule);
    $('#cashAdvanceCoverageType').on('change', syncCashAdvanceCoverageInputs);
    $('#regularPeriodSelection input[name="regular_periods[]"]').on('change', function () {
        $('#cashAdvanceCoverageType').val('cutoff');
        syncCashAdvanceCoverageInputs();
    });
    $('#cashAdvancePayableTerm, #approvedAmount').on('change input', calculateCashAdvanceSchedule);
    $('input[name="regular_periods[]"], .cash-advance-week, #cashAdvanceStartMonth, #cashAdvanceStartPayPeriod').on('change input', refreshCashAdvanceTermOptions);
    $('#cashAdvanceAutoStartPeriod').on('change', function () { syncCashAdvanceManualStartFields(); refreshCashAdvanceTermOptions(); });
    $('#cashAdvanceSelectAllWeeks').on('change', function () {
        $('.cash-advance-week').prop('checked', this.checked).trigger('change');
    });

    $(document).on('click', '.btn-approve-ca', function () { openApprove($(this).data('id')); });
    $(document).on('click', '.btn-reject-ca', function () { openReject($(this).data('id')); });
    $(document).on('click', '.btn-view-admin-ca', function () { showDetails($(this).data('id')); });
    $(document).on('click', '.btn-review-additional', function () { openAdditionalReview(this); });
    $('#reviewAdditionalDeductionForm').on('submit', function (event) { event.preventDefault(); if (!PERMISSIONS.additionalApprove) return; const id = $('#reviewAdditionalId').val(); $.ajax({ type: 'POST', url: ROUTES.additionalApprove.replace('__ID__', id), data: $(this).serialize(), headers: { 'X-CSRF-TOKEN': CSRF }, success: function (response) { $('#reviewAdditionalDeductionModal').modal('hide'); Swal.fire('Approved', response.message || 'Additional deduction approved.', 'success'); loadAdditionalRequests(); loadRows(); }, error: xhr => validationError(xhr, 'Failed to approve additional deduction.') }); });
    $('#btnRejectAdditional').on('click', function () { $('#rejectAdditionalId').val($('#reviewAdditionalId').val()); $('#reviewAdditionalDeductionModal').modal('hide'); $('#rejectAdditionalDeductionModal').modal('show'); });
    $('#rejectAdditionalDeductionForm').on('submit', function (event) { event.preventDefault(); if (!PERMISSIONS.additionalReject) return; const id = $('#rejectAdditionalId').val(); $.ajax({ type: 'POST', url: ROUTES.additionalReject.replace('__ID__', id), data: $(this).serialize(), headers: { 'X-CSRF-TOKEN': CSRF }, success: function (response) { $('#rejectAdditionalDeductionModal').modal('hide'); Swal.fire('Disapproved', response.message || 'Additional deduction disapproved.', 'success'); loadAdditionalRequests(); }, error: xhr => validationError(xhr, 'Failed to disapprove additional deduction.') }); });

    $('#approveCashAdvanceForm').on('submit', function (event) {
        event.preventDefault();
        amortizationPreview();
        const id = $('#approveCashAdvanceId').val();
        $.ajax({
            type: 'POST',
            url: ROUTES.approve.replace('__ID__', id),
            data: $(this).serialize(),
            headers: { 'X-CSRF-TOKEN': CSRF },
            success: function (response) {
                $('#approveCashAdvanceModal').modal('hide');
                Swal.fire('Approved', response.message || 'Cash advance approved.', 'success');
                loadRows();
            },
            error: function (xhr) {
                validationError(xhr, 'Failed to approve cash advance.');
            }
        });
    });

    $('#rejectCashAdvanceForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#rejectCashAdvanceId').val();
        $.ajax({
            type: 'POST',
            url: ROUTES.reject.replace('__ID__', id),
            data: $(this).serialize(),
            headers: { 'X-CSRF-TOKEN': CSRF },
            success: function (response) {
                $('#rejectCashAdvanceModal').modal('hide');
                Swal.fire('Disapproved', response.message || 'Cash advance disapproved.', 'success');
                loadRows();
            },
            error: function (xhr) {
                validationError(xhr, 'Failed to disapprove cash advance.');
            }
        });
    });
});
