$(function () {
    const config = window.retentionWithdrawalFilingConfig;
    const route = (url, id) => String(url || '').replace('__ID__', id);
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    let availableBalance = 0;
    let retentionSettings = [];
    const badge = status => {
        const value = String(status || '-');
        const color = value === 'approved' || value === 'released' ? 'success' : value === 'rejected' ? 'danger' : 'warning';
        return `<span class="badge bg-${color}">${escapeHtml(value === 'rejected' ? 'Disapproved' : value)}</span>`;
    };

    const table = $('#retentionWithdrawalFilingTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        language: { emptyTable: 'No retention withdrawal requests found.' },
        columnDefs: [
            { targets: [2], className: 'text-end' },
            { targets: [6], orderable: false, searchable: false, className: 'text-end' }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(table);

    function load() {
        $.get(config.routes.list).done(response => {
            table.clear();
            (response.data || []).forEach((row, index) => table.row.add([
                index + 1,
                escapeHtml(row.created_at),
                money(row.requested_amount),
                escapeHtml(row.department_approver),
                badge(row.department_approver_status),
                badge(row.status),
                `<div class="text-end"><a class="btn btn-sm btn-outline-primary" target="_blank" href="${route(config.routes.print, row.id)}"><i class="bi bi-printer me-1"></i> Print</a></div>`
            ]));
            table.draw();
        }).fail(() => Swal.fire('Error', 'Unable to load retention withdrawal requests.', 'error'));
    }

    function loadBalance() {
        $.get(config.routes.activeSetting).done(response => {
            const data = response.data || {};
            availableBalance = Math.max(0, Number(data.available_balance || 0));
            retentionSettings = Array.isArray(data.settings) ? data.settings : [];

            const $select = $('#withdrawalRetentionSetting');
            $select.empty();
            if (!retentionSettings.length) {
                $select.append(new Option('No withdrawable retention balance is available', ''));
                $select.prop('disabled', true);
            } else {
               retentionSettings.forEach(setting => {
                    const status = setting.status_label ? ' | ' + setting.status_label : '';
                    const text = setting.label + ' | Balance: ' + money(setting.balance) + ' | ' + setting.coverage_label + status;
                   $select.append(new Option(text, setting.id));
               });
                $select.prop('disabled', false);
                const defaultId = data.default_setting_id || retentionSettings[0].id;
                $select.val(String(defaultId));
            }

            syncRetentionSelection();
            syncWithdrawalPreview();
        }).fail(() => {
            retentionSettings = [];
            $('#withdrawalRetentionSetting').empty().append(new Option('Unable to load retention sources', '')).prop('disabled', true);
            syncRetentionSelection();
            syncWithdrawalPreview();
        });
    }

    function selectedRetention() {
        const id = Number($('#withdrawalRetentionSetting').val() || 0);
        return retentionSettings.find(setting => Number(setting.id) === id) || null;
    }

    function syncEndPeriodOptions(setting) {
        const $select = $('#retentionEffectiveEndDate');
        const currentValue = $select.val();
        const coverageType = String(setting?.coverage_type || 'cutoff').toLowerCase();
        const options = !setting?.can_choose_outcome
            ? []
            : (Array.isArray(setting?.end_period_options) ? setting.end_period_options : []);
        const isWeekly = coverageType === 'weekly';
        const isWholeMonth = coverageType === 'whole_month';

        $('#retentionEffectiveEndDateLabel').text(
            isWeekly ? 'Effective Retention End Week' : isWholeMonth ? 'Effective Retention End Period' : 'Effective Retention End Cut-off'
        );
        $('#retentionEffectiveEndDateHelp').text(
            isWeekly
                ? 'Choose the payroll week when deductions should stop.'
                : isWholeMonth
                    ? 'Choose the payroll month when deductions should stop.'
                    : 'Choose the 15th or 30th payroll cut-off when deductions should stop.'
        );

        $select.empty();
        $select.append(new Option(
            isWeekly ? 'Select an end week' : isWholeMonth ? 'Select an end period' : 'Select an end cut-off',
            ''
        ));

        options.forEach(option => {
            $select.append(new Option(option.label, option.value));
        });

        $select.prop('disabled', !setting || !options.length);
        if (currentValue && options.some(option => String(option.value) === String(currentValue))) {
            $select.val(currentValue);
        }
    }

    function syncRetentionSelection() {
        const setting = selectedRetention();
        const selectedBalance = setting ? Math.max(0, Number(setting.balance || 0)) : availableBalance;
       const periods = setting?.deduction_period_label || setting?.selected_periods?.join(', ') || '-';
        const effectiveEnd = setting?.explicitly_ended && setting.effective_end_label
            ? setting.effective_end_label
            : setting?.deduction_end_label;
       const schedule = setting
            ? (setting.coverage_label || 'Payroll coverage') + ': ' + (setting.deduction_start_label || '-') + (effectiveEnd ? ' to ' + effectiveEnd : '')
           : 'Select a retention to view its cutoff schedule.';

        syncEndPeriodOptions(setting);
        $('#withdrawalRetentionSourceSummary').prop('hidden', !setting);
        $('#withdrawalAvailableBalance, #withdrawalPreviewBalance').text(money(selectedBalance));
        $('#withdrawalSelectedBalance').text(money(selectedBalance));
        $('#withdrawalSelectedCoverage').text(setting?.coverage_label || '-');
       $('#withdrawalSelectedPeriods').text(periods);
       $('#withdrawalSelectedSchedule').text(schedule);
        $('#withdrawalPreviewStatus').text(setting?.status_label || '-');
        $('#withdrawalRequestedAmount').attr('max', selectedBalance.toFixed(2));
        $('#withdrawalPreviewRetention').text(setting?.label || 'Select a retention');
        $('#withdrawalPreviewCutoff').text(schedule);
    }

    function syncWithdrawalType() {
        const setting = selectedRetention();
        const locked = Boolean(setting && !setting.can_choose_outcome);
        const $radios = $('#retentionWithdrawalFilingModal input[type="radio"][name="withdrawal_type"]');
        const $neutral = $('#retentionWithdrawalNeutralType');
        $radios.prop('disabled', !setting || locked);
        $neutral.prop('disabled', !locked);

        if (locked) {
            $radios.prop('checked', false);
            const status = String(setting.status || '').toLowerCase();
            const message = status === 'completed'
                ? 'This retention has completed. You may withdraw its remaining savings, but no new retention outcome or effective end period can be selected.'
                : status === 'stopped'
                    ? 'This retention has stopped. You may withdraw its remaining savings, but it cannot be reactivated.'
                    : 'This retention has already ended. You may withdraw its remaining savings, but no new retention outcome or effective end period can be selected.';
            $('#retentionOutcomeHelp')
                .text(message)
                .prop('hidden', false);
        } else {
            if (!$radios.is(':checked')) {
                $('#retentionWithdrawalFilingModal input[name="withdrawal_type"][value="continue_retention"]').prop('checked', true);
            }
            $('#retentionOutcomeHelp').prop('hidden', true).text('');
        }

        const type = locked
            ? 'balance_only'
            : ($('#retentionWithdrawalFilingModal input[type="radio"][name="withdrawal_type"]:checked').val() || 'continue_retention');
        const ending = type === 'end_retention';
        const selectedEndLabel = $('#retentionEffectiveEndDate option:selected').text();
        const hasSelectedEndPeriod = Boolean($('#retentionEffectiveEndDate').val());
        $('#retentionEndDateField').prop('hidden', !ending);
        $('#retentionEffectiveEndDate').prop('required', ending);
        $('#withdrawalPreviewType').text(type === 'balance_only' ? 'Remaining Balance Withdrawal' : ending ? 'End Retention' : 'Continue Retention');
        if (ending && hasSelectedEndPeriod) {
            $('#withdrawalPreviewCutoff').text(selectedEndLabel);
        }
    }

    function syncWithdrawalPreview() {
        const approver = $('#retentionWithdrawalFilingModal [data-approver-display]').text().trim();
        syncRetentionSelection();
        syncWithdrawalType();
        $('#withdrawalPreviewAmount').text(money($('#withdrawalRequestedAmount').val()));
        $('#withdrawalPreviewApprover').text(approver || 'Resolving...');
    }

    if ($.fn.select2) {
        $('#retentionWithdrawalStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    $('#retentionWithdrawalFilingModal').on('input change', '#withdrawalRequestedAmount, #withdrawalRetentionSetting, input[name="withdrawal_type"], #retentionEffectiveEndDate', syncWithdrawalPreview);
    $('#retentionWithdrawalFilingModal').on('show.bs.modal', loadBalance);
    $('#retentionWithdrawalFilingModal').on('shown.bs.modal', function () {
        const body = this.querySelector('.modal-body');
        if (body) body.scrollTop = 0;
    });
    $('#retentionWithdrawalSearch').on('input', function () { table.search(this.value).draw(); });
    $('#retentionWithdrawalStatus').on('change', function () {
        table.column(5).search(this.value === 'all' ? '' : this.value).draw();
    });

    const approverDisplay = document.querySelector('#retentionWithdrawalFilingModal [data-approver-display]');
    if (approverDisplay && window.MutationObserver) {
        new MutationObserver(syncWithdrawalPreview).observe(approverDisplay, { childList: true, characterData: true, subtree: true });
    }

    $('#retentionWithdrawalFilingForm').on('submit', function (event) {
        event.preventDefault();
        const form = this;
        if (!employeeSubmitGuardBegin(form)) return;

        $.post(config.routes.store, $(this).serialize())
            .done(response => {
                employeeSubmitGuardEnd(form);
                Swal.fire('Submitted', response.message || 'Retention withdrawal request submitted.', 'success');
                $('#retentionWithdrawalFilingModal').modal('hide');
                this.reset();
                syncWithdrawalPreview();
                load();
            })
            .fail(xhr => { employeeSubmitGuardEnd(form); Swal.fire('Error', xhr.responseJSON?.message || Object.values(xhr.responseJSON?.errors || {}).flat().join('<br>') || 'Unable to submit request.', 'error'); });
    });

    syncWithdrawalPreview();
    load();
});
