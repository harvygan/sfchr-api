const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
let adminCashAdvanceTable = null;
let selectedRequest = null;
let additionalRequestTable = null;
let selectedAdditional = null;
let activeCashAdvanceView = 'cash_advances';
let cashAdvanceScheduleRequestSequence = 0;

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
        return '<span class="badge bg-secondary">Held until filing reopens</span>';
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

    if (!$('#additionalRequestStatus').hasClass('select2-hidden-accessible')) {
        $('#additionalRequestStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    if (!$('#cashAdvanceDeductionId').hasClass('select2-hidden-accessible')) {
        $('#cashAdvanceDeductionId').select2({
            width: '100%',
            placeholder: 'Select deduction type',
            allowClear: true,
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

    let currentFilingStatus = CFG.cashAdvanceSetup?.filingStatus || 'open';

    const showSetupModal = function () {
        const modalElement = document.getElementById('cashAdvanceSetupModal');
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

    $(document)
        .off('submit.cashAdvanceSetup', '#cashAdvanceFilingSettingsForm')
        .on('submit.cashAdvanceSetup', '#cashAdvanceFilingSettingsForm', function (event) {
        event.preventDefault();

        const form = this;
        const nextStatus = $(form).find('[name="filing_status"]').val();
        const save = function () {
            return fetch(CFG.routes.setupFilingStatus, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
                body: new FormData(form)
            })
                .then(response => response.json())
                .then(data => {
                    if (!data.status) {
                        throw new Error(data.message || 'Unable to save filing setting.');
                    }

                    currentFilingStatus = nextStatus;
                    Swal.fire('Saved', data.message, 'success');
                })
                .catch(error => Swal.fire('Error', error.message || 'Unable to save filing setting.', 'error'));
        };

        if (currentFilingStatus === 'closed' && nextStatus === 'open') {
            Swal.fire({
                title: 'Reopen Cash Advance filing?',
                text: 'Reopening releases currently held non-priority Cash Advance requests to their configured approvers.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Reopen Filing'
            }).then(result => {
                if (result.isConfirmed) save();
            });
            return;
        }

        save();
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
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No cash advance requests found.' }
    });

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
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No additional deduction requests found.' }
    });
    $('#additionalRequestSearch').on('keyup', function () {
        additionalRequestTable.search(this.value).draw();
    });
}

function adjustVisibleTable() {
    window.setTimeout(function () {
        if (activeCashAdvanceView === 'cash_advances' && adminCashAdvanceTable) {
            adminCashAdvanceTable.columns.adjust();
            if (adminCashAdvanceTable.responsive) adminCashAdvanceTable.responsive.recalc();
        }
        if (activeCashAdvanceView === 'additional_deductions' && additionalRequestTable) {
            additionalRequestTable.columns.adjust();
            if (additionalRequestTable.responsive) additionalRequestTable.responsive.recalc();
        }
    }, 0);
}

function setCashAdvanceView(viewName) {
    activeCashAdvanceView = viewName === 'additional_deductions' ? 'additional_deductions' : 'cash_advances';
    const additional = activeCashAdvanceView === 'additional_deductions';
    $('#cashAdvanceManagementView').toggleClass('d-none', additional).attr('aria-hidden', String(additional));
    $('#additionalDeductionRequestsView').toggleClass('d-none', !additional).attr('aria-hidden', String(!additional));
    $('#cashAdvanceMainOnlyControls, #cashAdvanceMainFilters').toggleClass('d-none', additional);
    $('#cashAdvanceAdditionalOnlyControls').toggleClass('d-none', !additional);
    $('#cashAdvancePageTitle').text(additional ? 'Additional Deduction Requests' : 'Cash Advance Management');
    $('#cashAdvancePageSubtitle').text(additional
        ? 'Review and process employee requests for increased recurring deductions.'
        : 'Review employee requests and configure amortization before approval.');
    $('#cashAdvanceViewToggleLabel').text(additional ? 'Back to Cash Advances' : 'Additional Deduction Requests');
    $('#cashAdvanceViewToggle i').attr('class', additional ? 'fas fa-arrow-left me-1' : 'fas fa-list me-1');
    $('#cashAdvanceViewToggle').attr({
        'aria-expanded': String(additional),
        'aria-pressed': String(additional),
        'aria-label': additional ? 'Return to cash advance management' : 'Show additional deduction requests'
    });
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

function filters() {
    return {
        status: $('#adminCashAdvanceStatus').val() || 'all',
        date_from: $('#adminCashAdvanceDateFrom').val(),
        date_to: $('#adminCashAdvanceDateTo').val()
    };
}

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
    $.get(ROUTES.additionalRequests, { status: $('#additionalRequestStatus').val() || 'pending' }, function (response) {
        const rows = response.data || [];
        initAdditionalRequestTable();
        const status = $('#additionalRequestStatus').val() || 'pending';
        additionalRequestTable.settings()[0].oLanguage.sEmptyTable = status === 'pending' ? 'No pending additional deduction requests.' : 'No additional deduction requests found.';
        additionalRequestTable.clear();
        rows.forEach((row, index) => additionalRequestTable.row.add([index + 1, `#${row.id}`, escapeHtml(row.employee_name || `Employee #${row.employee_id}`), `#${row.cash_advance_id || '-'}`, `#${row.charge_id || '-'}`, money(row.approved_cash_advance_amount), money(row.remaining_balance), money(row.base_deduction), money(row.current_additional_recurring_deduction), money(row.requested_amount), escapeHtml(row.requested_effective_cutoff_label || row.requested_effective_date || ''), badge(row.status), escapeHtml(row.requested_at || ''), row.status === 'pending' ? `<button type="button" class="btn btn-sm btn-outline-primary btn-review-additional" data-id="${row.id}" data-amount="${row.requested_amount}" data-cutoff-label="${escapeHtml(row.requested_effective_cutoff_label || row.requested_effective_date || '')}" data-name="${escapeHtml(row.employee_name || '')}">Review</button>` : '']));
        additionalRequestTable.draw();
        const pendingCount = Number(response.pending_count ?? (status === 'pending' ? rows.length : 0));
        $('#cashAdvancePendingBadge').text(pendingCount);
    }).fail(xhr => validationError(xhr, 'Failed to load additional deduction requests.'));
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
        $('#reviewAdditionalCutoff').html('<option value="">Select an available Cut-off</option>' + cutoffs.map(cutoff => `<option value="${escapeHtml(cutoff.key)}">${escapeHtml(cutoff.label)}</option>`).join(''));
        const requestedIsAvailable = cutoffs.some(cutoff => cutoff.key === response.requested_cutoff);
        $('#reviewAdditionalCutoff').val(requestedIsAvailable ? response.requested_cutoff : '');
        $('#reviewAdditionalRemarks').val('');
        $('#reviewAdditionalInfo').text(`${selectedAdditional.name || 'Employee'} requested ${money(selectedAdditional.amount)} effective ${response.requested_cutoff_label || selectedAdditional.cutoffLabel || 'Cut-off not provided'}.${requestedIsAvailable ? '' : ' That Cut-off is no longer available; explicitly select a later valid Cut-off or disapprove the request.'}`);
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
    calculateCashAdvanceSchedule();
}

function calculateCashAdvanceSchedule() {
    const id = $('#approveCashAdvanceId').val();
    if (!id || !$('#cashAdvancePayableTerm').val()) {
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
        $('#cashAdvanceCoverageType').val(coverageType);
        $('#cashAdvancePayableTerm').val(String(selectedRequest.payable_term_months || 4));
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
        $('#approveCashAdvanceInfo').html(`
            <strong>${escapeHtml(selectedRequest.employee_name)}</strong><br>
            Requested: ${money(selectedRequest.requested_amount)}<br>
            Purpose: ${escapeHtml(selectedRequest.purpose_name_snapshot || selectedRequest.purpose || '')}${selectedRequest.purpose_specify ? ` — ${escapeHtml(selectedRequest.purpose_specify)}` : ''}<br>
            Purpose Priority: ${selectedRequest.purpose_is_priority_snapshot ? 'Yes' : 'No'}<br>
            Requested Payable Term: ${escapeHtml(selectedRequest.payable_term_months ? `${selectedRequest.payable_term_months} months` : selectedRequest.preferred_terms || 'Legacy')}<br>
            Authorization: ${selectedRequest.authorized_for_deduction ? 'Confirmed' : 'Not authorized'}
            <br>Existing unpaid Vale balance: ${money(selectedRequest.existing_balance_amount)}
        `);
        syncCashAdvanceCoverageInputs();
        calculateCashAdvanceSchedule();
        $('#approveCashAdvanceModal').modal('show');
    });
}

function openReject(id) {
    $('#rejectCashAdvanceId').val(id);
    $('#rejectedReason').val('');
    $('#rejectCashAdvanceModal').modal('show');
}

function detailTable(title, rows, columns) {
    return `
        <h6 class="fw-semibold mt-3">${title}</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered">
                <thead><tr>${columns.map(col => `<th>${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${(rows || []).map(row => `<tr>${columns.map(col => `<td>${escapeHtml(row[col.key] ?? '')}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="text-muted">No records found.</td></tr>`}
                </tbody>
            </table>
        </div>`;
}

function showDetails(id) {
    $.get(ROUTES.show.replace('__ID__', id), function (response) {
        const row = response.data || {};
        $('#adminCashAdvanceDetailsBody').html(`
            <div class="row g-3">
                <div class="col-md-4"><small class="text-muted">Employee</small><div class="fw-semibold">${escapeHtml(row.employee_name)}</div></div>
                <div class="col-md-4"><small class="text-muted">Requested</small><div class="fw-semibold">${money(row.requested_amount)}</div></div>
                <div class="col-md-4"><small class="text-muted">Status</small><div>${badge(row.status)}</div></div>
                <div class="col-md-4"><small class="text-muted">Effective Recurring Deduction</small><div class="fw-semibold">${money(row.effective_recurring_deduction)}</div></div>
                <div class="col-md-4"><small class="text-muted">Additional Effective Cut-off</small><div class="fw-semibold">${escapeHtml(row.additional_deduction_effective_cutoff_label || '')}</div></div>
                <div class="col-md-4"><small class="text-muted">Projected Remaining Payments</small><div class="fw-semibold">${escapeHtml(row.projected_remaining_payment_count || 0)}</div></div>
                <div class="col-md-4"><small class="text-muted">Projected Completion</small><div class="fw-semibold">${escapeHtml(row.projected_completion_date || '')}</div></div>
                <div class="col-md-12"><small class="text-muted">Purpose</small><div>${escapeHtml(row.purpose)}</div></div>
                <div class="col-md-12"><small class="text-muted">Payable Term</small><div>${escapeHtml(row.payable_term_months ? row.payable_term_months + ' months' : row.preferred_terms || '')}</div></div>
                <div class="col-md-4"><small class="text-muted">Operations Manager</small><div>${escapeHtml(row.operations_manager_name || '')}</div></div>
                <div class="col-md-4"><small class="text-muted">Manager Status</small><div>${badge(row.operations_manager_status || 'legacy')}</div></div>
            </div>
            <div class="small text-muted mt-3">Deduction frequency: ${escapeHtml(row.coverage_type === 'whole_month' ? '15th & 30th of the Month' : (row.deduction_frequency_label || 'Legacy'))}. Schedule: ${escapeHtml(row.start_cutoff_label || row.start_deduction_date || '')} through ${escapeHtml(row.end_cutoff_label || '')}.</div>
            ${detailTable('Projected Amortization Plan', row.schedules, [
                { key: 'installment_sequence', label: 'No.' },
                { key: 'payroll_cutoff_label', label: 'Payroll Period' },
                { key: 'base_amount', label: 'Base Amount' },
                { key: 'additional_amount', label: 'Additional Amount' },
                { key: 'projected_total', label: 'Projected Total' },
                { key: 'remaining_after', label: 'Projected Remaining' },
                { key: 'status', label: 'Status' }
            ])}
            ${detailTable('Audit History', row.histories, [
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
    loadRows();
    loadAdditionalRequests();
    setCashAdvanceView('cash_advances');

    $('#adminCashAdvanceStatus, #adminCashAdvanceDateFrom, #adminCashAdvanceDateTo').on('change', loadRows);
    $('#additionalRequestStatus').on('change', loadAdditionalRequests);
    $('#cashAdvanceViewToggle').on('click', function () {
        setCashAdvanceView(activeCashAdvanceView === 'cash_advances' ? 'additional_deductions' : 'cash_advances');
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
    $('#cashAdvancePayableTerm, #approvedAmount, input[name="regular_periods[]"], .cash-advance-week').on('change', calculateCashAdvanceSchedule);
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
