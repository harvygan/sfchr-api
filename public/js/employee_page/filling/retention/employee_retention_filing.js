(function ($) {
    'use strict';

    const config = window.retentionFilingConfig;
    const filingModal = document.getElementById('retentionFilingModal');
    const table = $('#retentionFilingTable').DataTable({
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
        language: { emptyTable: 'No retention filing found.' },
        columnDefs: [{ targets: [8], orderable: false, searchable: false, className: 'text-end' }]
    });
    window.LeaveCreditDataTableFooter?.bind(table);

    function escapeHtml(value) {
        return $('<div>').text(value ?? '').html();
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function badge(status) {
        const colors = { pending: 'warning', approved: 'success', stopped: 'secondary', rejected: 'danger', cancelled: 'secondary', completed: 'info' };
        return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(status === 'rejected' ? 'Disapproved' : status || '')}</span>`;
    }

    function route(url, id) {
        return url.replace('__ID__', id);
    }

    function loadRows() {
        $.get(config.routes.list).done(function (response) {
            table.clear();
            (response.data || []).forEach(function (row) {
                table.row.add([
                    table.rows().count() + 1,
                    escapeHtml(row.reference_no),
                    escapeHtml(row.deduction_display),
                    escapeHtml(row.retention_type),
                    `${escapeHtml(row.start_label)} - ${escapeHtml(row.end_label)}`,
                    escapeHtml(row.department_approver),
                    badge(row.status),
                    escapeHtml(row.created_at),
                    `<div class="text-end"><button class="btn btn-sm btn-outline-primary btn-print-retention" data-id="${row.id}"><i class="bi bi-printer"></i> Print</button></div>`
                ]);
            });
            table.draw();
        });
    }

    function syncEndPeriod() {
        const value = String($('#retentionEndMonth').val() || '');
        const parts = value.split('-');
        $('#end_year').val(parts[0] || '');
        $('#end_month').val(parts[1] ? Number(parts[1]) : '');
    }

    function syncMethod() {
        const percentage = $('#deduction_method').val() === 'percentage';
        $('#retentionFixedAmountGroup').toggleClass('d-none', percentage);
        $('#retentionPercentageGroup').toggleClass('d-none', !percentage);
        $('#deduction_amount').prop('required', !percentage);
        $('#deduction_percentage').prop('required', percentage);
        $('#retentionSchedulePreview').addClass('d-none').empty();
        updateConfirmationPreview();
    }

    function formatMonth(value) {
        const parts = String(value || '').split('-');
        if (parts.length !== 2 || !parts[0] || !parts[1]) return '';
        return new Date(Number(parts[0]), Number(parts[1]) - 1, 1).toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    }

    function retentionFrequencyLabel(weekly) {
        if (weekly) {
            const labels = ['', '1st Week', '2nd Week', '3rd Week', '4th Week'];
            const selected = selectedWeeklyPeriods().map(period => labels[period]).filter(Boolean);
            return selected.length ? selected.join(', ') : 'No weeks selected';
        }

        const selected = $('.retention-regular-frequency:checked').map(function () {
            return Number(this.value);
        }).get().sort((a, b) => a - b);

        if (selected.length === 2) return '15th and 30th Cut-off';
        if (selected[0] === 1) return '15th Cut-off';
        if (selected[0] === 2) return '30th Cut-off';
        return 'No cut-off selected';
    }

    function updateConfirmationPreview() {
        const weekly = $('#payroll_coverage_type').val() === 'weekly';
        const method = $('#deduction_method').val() === 'percentage';
        const methodLabel = $('#deduction_method option:selected').text() || 'Amount per Cut-off';
        const amount = method
            ? `${$('#deduction_percentage').val() || '0.00'}%`
            : money($('#deduction_amount').val());
        const endMonth = formatMonth($('#retentionEndMonth').val());
        const endPeriod = $('#end_pay_period option:selected').text() || '';
        const endLabel = [endMonth, endPeriod].filter(Boolean).join(' — ') || 'Not set';
        const scheduleText = $('#retentionSchedulePreview').text().replace(/\s+/g, ' ').trim();

        $('#retentionPreviewMethod').text(methodLabel);
        $('#retentionPreviewAmount').text(amount);
        $('#retentionPreviewStart').text($('#retentionStartCutoff').val() || 'Calculated from payroll state');
        $('#retentionPreviewCoverage').text($('#payroll_coverage_type option:selected').text() || 'Regular Cut-off');
        $('#retentionPreviewFrequency').text(retentionFrequencyLabel(weekly));
        $('#retentionPreviewEnd').text(endLabel);

        if (scheduleText) {
            $('#retentionPreviewCalculation').removeClass('d-none').text(scheduleText);
        } else {
            $('#retentionPreviewCalculation').addClass('d-none').empty();
        }
    }

    function selectedWeeklyPeriods() {
        return $('#weeklyDeductionWeeksPanel .weekly-period-checkbox:checked').map(function () {
            return Number(this.value);
        }).get().sort((a, b) => a - b);
    }

    function syncWeeklyPeriodSelection(preferHighest = false) {
        const $weeks = $('#weeklyDeductionWeeksPanel .weekly-period-checkbox');
        const selected = selectedWeeklyPeriods();
        const allSelected = $weeks.length > 0 && selected.length === $weeks.length;

        $('#selectAllWeeklyPeriods')
            .prop('checked', allSelected)
            .prop('indeterminate', false);

        const $period = $('#end_pay_period');
        const current = preferHighest ? 0 : Number($period.val() || 0);
        const labels = ['', '1st Week', '2nd Week', '3rd Week', '4th Week', '5th Week'];

        $period.empty();
        selected.forEach(period => $period.append(new Option(labels[period], period)));
        $period.prop('disabled', selected.length === 0).prop('required', selected.length > 0);
        if (selected.includes(current)) {
            $period.val(String(current));
        } else if (selected.length) {
            $period.val(String(selected[selected.length - 1]));
        }
        $period.trigger('change.select2');
    }

    function syncManualStartFields() {
        const manual = !$('#retentionAutoStartPeriod').prop('checked');
        const weekly = $('#payroll_coverage_type').val() === 'weekly';
        const $period = $('#retentionStartPayPeriod');
        const current = String($period.val() || '');
        const options = weekly
            ? [[1, '1st Week'], [2, '2nd Week'], [3, '3rd Week'], [4, '4th Week']]
            : [[1, '15th of the Month'], [2, '30th of the Month']];

        $period.empty();
        options.forEach(option => $period.append(new Option(option[1], option[0])));
        $period.val(options.some(option => String(option[0]) === current) ? current : String(options[0][0]));
        $('#retentionStartPeriodLabel').text(weekly ? 'Start Week' : 'Start Cut-off');
        $('#retentionManualStartFields').toggleClass('d-none', !manual);
        $('#retentionStartMonth, #retentionStartPayPeriod').prop('disabled', !manual).prop('required', manual);
    }

    function syncCoverage(preferHighest = false) {
        const weekly = $('#payroll_coverage_type').val() === 'weekly';
        const $atomicInputs = $('.retention-regular-frequency');
        $('#retentionAtomicFrequencyOptions').toggleClass('d-none', weekly);
        $atomicInputs
            .prop('disabled', weekly)
            .closest('label')
            .toggleClass('d-none', weekly);
        if (!weekly) {
            const selected = $('.retention-regular-frequency:checked').map(function () { return Number(this.value); }).get().sort((a, b) => a - b);
            $('#deduction_frequency').val(selected.length === 2 ? 'semi_monthly' : selected[0] === 1 ? 'monthly_first_cutoff' : selected[0] === 2 ? 'monthly_month_end' : 'semi_monthly');
        }
        $('#deduction_method option[value="fixed_amount"]').text(weekly ? 'Amount per Selected Week' : 'Amount per Cut-off');
        $('#deduction_method option[value="percentage"]').text(weekly ? 'Percentage of Gross Income per Selected Week' : 'Percentage of Gross Income per Cut-off');
        $('#retentionFixedAmountLabel').text(weekly ? 'Amount per Selected Week' : 'Amount per Cut-off');
        $('#retentionPercentageLabel').text(weekly ? 'Percentage of Gross Income per Selected Week' : 'Percentage of Gross Income per Cut-off');
        $('#deduction_frequency').prop('disabled', weekly);
        $('#weekly_deduction_frequency').prop('disabled', !weekly);
        $('#weeklyDeductionWeeksPanel').toggleClass('d-none', !weekly);
        const $period = $('#end_pay_period');
        if (weekly) {
            syncWeeklyPeriodSelection(preferHighest);
            $('#retentionEndPeriodLabel').text('End Week');
        } else {
            const current = $period.val();
            $period.empty();
            $period.append(new Option('15th of the Month', 1)).append(new Option('30th of the Month', 2));
            $period.prop('disabled', false).prop('required', true);
            $('#retentionEndPeriodLabel').text('End Cut-off');
            if (current === '1' || current === '2') $period.val(current);
            $period.trigger('change.select2');
        }
        syncManualStartFields();
        $('#deduction_method').trigger('change.select2');
        updateConfirmationPreview();
    }

    function initRetentionFilingSelect2() {
        if (!$.fn.select2) return;

        const $modal = $('#retentionFilingModal');
        const $status = $('#retentionFilingStatus');
        if (!$status.hasClass('select2-hidden-accessible')) {
            $status.select2({
                width: '100%',
                minimumResultsForSearch: Infinity
            });
        }

        $modal.find('select.form-select').each(function () {
            const $select = $(this);
            if ($select.hasClass('select2-hidden-accessible')) return;

            $select.select2({
                width: '100%',
                dropdownParent: $modal,
                minimumResultsForSearch: Infinity
            });
        });
    }

    let previewTimer = null;

    function previewReady() {
        const coverageType = $('#payroll_coverage_type').val();
        const hasEndMonth = Boolean($('#retentionEndMonth').val());
        const hasPeriods = coverageType === 'weekly'
            ? selectedWeeklyPeriods().length > 0
            : $('.retention-regular-frequency:checked').length > 0;
        const manualStartReady = $('#retentionAutoStartPeriod').prop('checked')
            || (Boolean($('#retentionStartMonth').val()) && Boolean($('#retentionStartPayPeriod').val()));
        return hasEndMonth && hasPeriods && manualStartReady;
    }

    function calculatePreview(showErrors = false) {
        syncEndPeriod();
        syncCoverage();
        if (!previewReady()) {
            return;
        }
        const data = $('#retentionFilingForm').serialize() + '&_token=' + encodeURIComponent(config.csrfToken);
        return $.post(config.routes.preview, data).done(function (response) {
            const preview = response.data || {};
            $('#retentionStartCutoff').val(preview.start?.label || '-');
            const percentage = preview.percentage_preview;
            const coverageType = $('#payroll_coverage_type').val();
            const unit = coverageType === 'weekly' ? 'selected week' : 'Cut-off';
            const summary = percentage
                ? `<strong>Preview only:</strong> ${money(percentage.reference_gross)} reference gross (${escapeHtml(percentage.source)}), estimated ${money(percentage.estimated_deduction)} per ${unit}, ${preview.schedule_count} payroll period(s), estimated total ${money(percentage.estimated_total)}.`
                : `<strong>${preview.schedule_count} payroll period(s)</strong> — calculated total ${money(preview.calculated_total)}.`;
            $('#retentionSchedulePreview').removeClass('d-none').html(summary);
            updateConfirmationPreview();
        }).fail(function (xhr) {
            const errors = xhr.responseJSON?.errors || {};
            if (showErrors) Swal.fire('Unable to calculate', Object.values(errors)[0]?.[0] || xhr.responseJSON?.message || 'Please review the schedule.', 'error');
        });
    }

    function queuePreview(showErrors = false) {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(() => calculatePreview(showErrors), showErrors ? 0 : 250);
    }

    $('#deduction_method').on('change', syncMethod);
    $('#payroll_coverage_type').on('change', function () { syncCoverage(true); queuePreview(); });
    $('#retentionAutoStartPeriod').on('change', function () { syncManualStartFields(); queuePreview(true); });
    $('.retention-regular-frequency').on('change', function () {
        $('#payroll_coverage_type').val('cutoff');
        $('#payroll_coverage_type').trigger('change.select2');
        syncCoverage();
        queuePreview();
    });
    $('#retentionFilingForm')
        .off('change.retentionWeeks', '#selectAllWeeklyPeriods')
        .on('change.retentionWeeks', '#selectAllWeeklyPeriods', function () {
            $('#weeklyDeductionWeeksPanel .weekly-period-checkbox')
                .prop('checked', this.checked)
                .trigger('change');
        })
        .off('change.retentionWeeks', '.weekly-period-checkbox')
        .on('change.retentionWeeks', '.weekly-period-checkbox', function () {
            syncWeeklyPeriodSelection();
            updateConfirmationPreview();
            queuePreview();
        })
        .off('input.retentionFields change.retentionFields')
        .on('input.retentionFields change.retentionFields', 'input:not(.weekly-period-checkbox):not(#selectAllWeeklyPeriods), textarea, select', function () {
            if (this.id === 'retentionEndMonth') {
                syncEndPeriod();
            }
            syncCoverage();
            queuePreview();
        });
    $('#retentionFilingModal').on('shown.bs.modal', function () { syncManualStartFields(); queuePreview(); });
    $('#btnCalculateRetention').on('click', function () { calculatePreview(true); });

    $(document).on('click', '.btn-print-retention', function () {
        window.openPrintPreview(route(config.routes.print, $(this).data('id')), 'Retention Request Form Preview');
    });

    $('#retentionFilingSearch').on('input', function () {
        table.search(this.value).draw();
    });

    $('#retentionFilingStatus').on('change', function () {
        table.column(6).search(this.value === 'all' ? '' : this.value).draw();
    });

    $('#retentionFilingForm').on('submit', function (event) {
        event.preventDefault();
        syncEndPeriod();
        syncCoverage();
        if ($('#payroll_coverage_type').val() === 'weekly' && selectedWeeklyPeriods().length === 0) {
            Swal.fire('Weekly periods required', 'Select at least one weekly deduction period.', 'error');
            return;
        }
        const form = this;
        if (!employeeSubmitGuardBegin(form)) return;

        $.post(config.routes.store, $(this).serialize() + '&_token=' + encodeURIComponent(config.csrfToken))
            .done(function (response) {
                employeeSubmitGuardEnd(form);
                bootstrap.Modal.getInstance(filingModal).hide();
                $('#retentionFilingForm')[0].reset();
                Swal.fire('Submitted', response.message || 'Retention request filed.', 'success');
                loadRows();
            })
            .fail(function (xhr) {
                employeeSubmitGuardEnd(form);
                const errors = xhr.responseJSON?.errors || {};
                Swal.fire('Unable to submit', Object.values(errors)[0]?.[0] || xhr.responseJSON?.message || 'Please review the request details.', 'error');
            });
    });

    loadRows();
    syncMethod();
    syncCoverage();
    initRetentionFilingSelect2();
})(jQuery);
