const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let lateTable = null;
let latePostedTable = null;
let latePostModal = null;
let latePostedListModal = null;
let lateLeavePreviewTimer = null;
let lateLeavePreviewRequest = null;
let lateLeavePreviewSequence = 0;
const LATE_TABLE_DOM = "<'dt-scroll'tr>";
const LATE_MODAL_TABLE_DOM = "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

let latePostState = {
    dtrid: '',
    dtrRecordId: '',
    employeeName: '',
    allocationToken: '',
    payload: null
};

let lateLeaveCreditState = {
    configured: false,
    enabled: false,
    bucket: '',
    eligibleBuckets: [],
    scheduledMinutes: null,
    sourceMinutes: 0,
    totalEligibleMinutes: 0,
    salaryRemainingMinutes: 0,
    breakdown: [],
    available: { vl: 0, sl: 0, sil: 0 },
    availableTotal: 0,
    remaining: { vl: 0, sl: 0, sil: 0 }
};

let lateListState = {
    dtrid: '',
    employeeName: ''
};

$(document).ready(function () {
    initLateModals();
    initLateTable();
    initLatePostedTable();
    initLateSelect2();
    bindLateEvents();
    applyLatePermissionUI();

    if (PERMISSIONS.view) {
        loadLateRecord();
    }
});

function initLateModals() {
    const postModalEl = document.getElementById('latePostModal');
    const postedListModalEl = document.getElementById('latePostedListModal');

    if (postModalEl) {
        latePostModal = new bootstrap.Modal(postModalEl);
    }

    if (postedListModalEl) {
        latePostedListModal = new bootstrap.Modal(postedListModalEl);
    }
}

function initLateTable() {
    lateTable = $('#lateTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: LATE_TABLE_DOM,
        pageLength: 10,
        language: {
            emptyTable: 'No evaluated late records found.'
        },
        columnDefs: [
            { targets: [3, 4, 5], className: 'late-num' },
            { targets: [6], className: 'text-center', orderable: false, searchable: false }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(lateTable);
}

function initLatePostedTable() {
    latePostedTable = $('#latePostedTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: LATE_MODAL_TABLE_DOM,
        pageLength: 10,
        language: {
            emptyTable: 'No posted late records found.'
        },
        columnDefs: [
            { targets: [7], className: 'text-center', orderable: false, searchable: false }
        ]
    });
}

function initLateSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#lateBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#lateDepartment').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#lateMonth').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#lateYear').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#lateCutoff').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryPostMonth').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryPostYear').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryPostCutoff').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        minimumResultsForSearch: Infinity
    });

    $('#lateLeavePostMonth, #lateLeavePostYear, #lateLeavePostCutoff').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryDeductionType').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal'),
        placeholder: 'Select deduction',
        allowClear: true
    });
}

function bindLateEvents() {
    $('#lateSearch').on('keyup', function () {
        if (lateTable) {
            lateTable.search(this.value).draw();
        }
    });

    $('#lateBranch, #lateDepartment, #lateMonth, #lateYear, #lateCutoff').on('change', function () {
        loadLateRecord();
    });

    $('#lateSalaryPostDays, #lateSalaryPostHours, #lateSalaryPostMinutes, #lateSalaryRateDays, #lateSalaryRateHours, #lateSalaryRateMinutes').on('input', function () {
        computeLateSalaryTotals();
    });

    $('#lateLeaveBucket').on('change', function () {
        updateLateLeaveCreditPreview();
    });

    $('#lateLeaveMinutesToPost').on('input', function () {
        updateLateLeaveCreditPreview();
    });

    $('#lateLeaveSourceBreakdownToggle').on('click', function () {
        $('#lateLeaveSourceBreakdownWrap').toggleClass('d-none');
    });

    $('#btnLateSalaryPost').on('click', function () {
        submitLateSalaryPost();
    });

    $('#btnLateLeavePost').on('click', function () {
        submitLateLeavePost();
    });

    $(document).on('click', '.btn-open-late-post', function () {
        if (!PERMISSIONS.post) {
            return;
        }

        const dtrid = $(this).data('dtrid') || '';
        const name = $(this).data('name') || '';
        openLatePostModal(dtrid, name, '');
    });

    $(document).on('click', '.btn-open-late-posted-list', function () {
        const dtrid = $(this).data('dtrid') || '';
        const name = $(this).data('name') || '';
        openLatePostedList(dtrid, name);
    });

    $(document).on('click', '.btn-delete-late-posted', function () {
        if (!PERMISSIONS.delete) {
            return;
        }

        const row = $(this).data('row') || {};
        deleteLatePostedItem(row);
    });
}

function applyLatePermissionUI() {
    if (!PERMISSIONS.view) {
        $('#lateTable tbody').html('');
    }

    if (!PERMISSIONS.post) {
        $('#btnLateSalaryPost, #btnLateLeavePost').prop('disabled', true);
    }
}

function getLateFilters() {
    return {
        branch: $('#lateBranch').val() || '',
        department: $('#lateDepartment').val() || '',
        month: $('#lateMonth').val() || '',
        year: $('#lateYear').val() || '',
        cutoff: $('#lateCutoff').val() || ''
    };
}

function loadLateRecord() {
    if (!PERMISSIONS.view) {
        if (lateTable) {
            lateTable.clear().draw(false);
        }
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: getLateFilters(),
        successCallback: function (res) {
            const list = res?.data?.list || [];
            const rows = list.map(function (r, idx) {
                const remainingMinutes = Number(r.remaining_unallocated_minutes ?? r.acc_minutes ?? 0);
                const postedMinutes = Number(r.posted_minutes ?? 0);
                const hasAcc = remainingMinutes > 0;
                const hasPosted = postedMinutes > 0;

                const postDisabled = (!PERMISSIONS.post || !hasAcc) ? 'disabled' : '';
                const viewDisabled = !hasPosted ? 'disabled' : '';

                const actionHtml = `
                    <div class="d-flex justify-content-center gap-1">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-success btn-open-late-post"
                            data-dtrid="${escapeAttr(r.dtrid || '')}"
                            data-name="${escapeAttr(r.name || '')}"
                            title="Post"
                            ${postDisabled}>
                            <i class="bi bi-pencil-square"></i>
                        </button>
                        <button
                            type="button"
                            class="btn btn-outline-primary mini-btn btn-open-late-posted-list"
                            data-dtrid="${escapeAttr(r.dtrid || '')}"
                            data-name="${escapeAttr(r.name || '')}"
                            title="View List"
                            ${viewDisabled}>
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                `;

                return [
                    idx + 1,
                    escapeHtml(r.emp_id ?? ''),
                    escapeHtml(r.name ?? ''),
                    escapeHtml(r.no_late ?? '0'),
                    `<span class="allocation-posted ${r.allocation_status === 'fully_allocated' ? 'allocation-posted-full' : r.allocation_status === 'partially_posted' ? 'allocation-posted-partial' : ''}">${escapeHtml(r.post_late ?? '0')}</span>`,
                    `<span class="allocation-remaining">${escapeHtml(r.acc_late ?? '0')}</span><small class="d-block text-muted">${escapeHtml(String(r.allocation_status || 'unposted').replace('_', ' '))}</small>`,
                    actionHtml
                ];
            });

            lateTable.clear().rows.add(rows).draw(false);
            lateTable.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            lateTable.clear().draw(false);
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to load late record.'), 'error');
        }
    });
}

function openLateSourcePicker(dtrid, name) {
    if (!PERMISSIONS.post) {
        return;
    }

    const filters = getLateFilters();
    requestAjax({
        method: 'GET',
        url: ROUTES.leaveCreditSourceOptions,
        data: { ...filters, dtrid: dtrid },
        successCallback: function (res) {
            const sources = res?.data?.list || [];
            if (sources.length === 1) {
                openLatePostModal(dtrid, name, sources[0].dtr_record_id);
                return;
            }
            if (sources.length === 0) {
                Swal.fire('Unavailable', 'No positive late/undertime DTR incident is available in this period.', 'info');
                return;
            }

            const buttons = sources.map(function (source) {
                const schedule = source.scheduled_workday_minutes
                    ? `${source.scheduled_workday_minutes} scheduled minutes`
                    : 'No scheduled workday';
                return `<button type="button" class="btn btn-outline-primary w-100 text-start mb-2 late-source-choice"
                    data-source-id="${escapeHtml(source.dtr_record_id)}">
                    ${escapeHtml(source.source_date)} — ${escapeHtml(source.late_minutes)} minutes (${escapeHtml(schedule)})
                </button>`;
            }).join('');

            Swal.fire({
                title: 'Select DTR source incident',
                html: `<div class="text-start">${buttons}</div>`,
                showConfirmButton: false,
                showCancelButton: true,
                cancelButtonText: 'Cancel'
            });

            $(document).off('click.lateSourceChoice').on('click.lateSourceChoice', '.late-source-choice', function () {
                const sourceId = $(this).data('source-id');
                Swal.close();
                openLatePostModal(dtrid, name, sourceId);
            });
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to load DTR source incidents.'), 'error');
        }
    });
}

function openLatePostModal(dtrid, name, dtrRecordId) {
    if (!PERMISSIONS.post) {
        return;
    }

    const filters = getLateFilters();

    latePostState = {
        dtrid: dtrid,
        dtrRecordId: dtrRecordId || '',
        employeeName: name,
        allocationToken: window.crypto?.randomUUID?.() || `dtr-${Date.now()}-${Math.random().toString(16).slice(2)}`,
        payload: null
    };

    $('#latePostEmployeeName').text(name);
    $('#lateSalaryPostMonth').val(filters.month).trigger('change');
    $('#lateSalaryPostYear').val(filters.year).trigger('change');
    $('#lateSalaryPostCutoff').val(filters.cutoff).trigger('change');
    $('#lateLeavePostMonth').val(filters.month).trigger('change');
    $('#lateLeavePostYear').val(filters.year).trigger('change');
    $('#lateLeavePostCutoff').val(filters.cutoff).trigger('change');
    $('#lateLeaveSourceDate').text('Loading source…');

    resetLatePostModal();
    loadLateDeductions();

    if (latePostModal) {
        latePostModal.show();
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.postForm,
        data: {
            ...filters,
            dtrid: dtrid,
            dtr_record_id: dtrRecordId || ''
        },
        successCallback: function (res) {
            latePostState.payload = res?.data || {};
            fillLatePostModal(latePostState.payload);
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to load post form.'), 'error');
        }
    });
}

function loadLateDeductions() {
    requestAjax({
        method: 'GET',
        url: ROUTES.deductions,
        data: {},
        successCallback: function (res) {
            const items = res?.data || [];
            let html = '<option value=""></option>';

            items.forEach(function (item) {
                html += `<option value="${escapeAttr(item.value || '')}">${escapeHtml(item.text || '')}</option>`;
            });

            $('#lateSalaryDeductionType').html(html);

            const lateDeduction = items.find(function (item) {
                const text = String(item.text || '').trim().toLowerCase();
                return text === 'late' || text.startsWith('late -');
            });

            if (lateDeduction) {
                $('#lateSalaryDeductionType').val(String(lateDeduction.value || '')).trigger('change');
            } else {
                $('#lateSalaryDeductionType').trigger('change');
            }
        },
        errorCallback: function () {
            $('#lateSalaryDeductionType').html('<option value=""></option>').trigger('change');
        }
    });
}

function openLatePostedList(dtrid, name) {
    if (!PERMISSIONS.view) {
        return;
    }

    lateListState = {
        dtrid: dtrid,
        employeeName: name
    };

    $('#latePostedEmployeeName').text(name);

    if (latePostedListModal) {
        latePostedListModal.show();
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.postedList,
        data: {
            dtrid: dtrid,
            year: $('#lateYear').val() || ''
        },
        successCallback: function (res) {
            const list = res?.data?.list || [];
            const rows = list.map(function (r, idx) {
                const deleteDisabled = PERMISSIONS.delete ? '' : 'disabled';
                const rowData = encodeRowData(r);

                const breakdown = Array.isArray(r.source_breakdown) && r.source_breakdown.length > 0;
                const allocationMode = String(r.allocation_mode || r.remark || '').toLowerCase() === 'salary'
                    ? 'Salary'
                    : 'Leave Credit';
                const bucket = r.bucket ? String(r.bucket).toUpperCase() : '—';
                const leaveUnits = allocationMode === 'Salary'
                    ? '—'
                    : (r.leave_units !== undefined ? Number(r.leave_units).toFixed(3) : '0.000');
                return [
                    idx + 1,
                    escapeHtml(r.period ?? ''),
                    escapeHtml(allocationMode),
                    escapeHtml(r.allocated_minutes ?? r.no_late ?? '0'),
                    escapeHtml(bucket),
                    escapeHtml(leaveUnits),
                    escapeHtml(r.status ?? 'active'),
                    `
                        ${breakdown ? `<button type="button" class="btn btn-outline-secondary posted-delete-btn btn-view-late-breakdown me-1" data-breakdown="${encodeURIComponent(JSON.stringify(r.source_breakdown || []))}" title="View source breakdown"><i class="bi bi-list-ul"></i></button>` : ''}
                        <button
                            type="button"
                            class="btn btn-danger posted-delete-btn btn-delete-late-posted"
                            data-row="${rowData}"
                            title="Delete"
                            ${deleteDisabled}>
                            <i class="bi bi-x-lg"></i>
                        </button>
                    `
                ];
            });

            latePostedTable.clear().rows.add(rows).draw(false);
            latePostedTable.columns.adjust().draw(false);

            $('.btn-delete-late-posted').each(function () {
                const rowString = $(this).attr('data-row') || '{}';
                try {
                    $(this).data('row', JSON.parse(decodeURIComponent(rowString)));
                } catch (e) {
                    $(this).data('row', {});
                }
            });

            $('.btn-view-late-breakdown').off('click').on('click', function () {
                viewLateAllocationBreakdown($(this).data('breakdown') || '');
            });
        },
        errorCallback: function (xhr) {
            latePostedTable.clear().draw(false);
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to load posted list.'), 'error');
        }
    });
}

function deleteLatePostedItem(row) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete posted item?',
        text: 'This posted late entry will be removed.',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        requestAjax({
            method: 'DELETE',
            url: ROUTES.postedDelete,
            data: {
                _token: CSRF,
                id: row.id || '',
                dtrid: lateListState.dtrid || '',
                month: row.recmon || '',
                year: row.recyr || '',
                type: row.rtype || '',
                crtype: row.crtype || '',
                nolate: row.nolate || '',
                base_from: row.base_from || '',
                base_to: row.base_to || '',
                batch_fingerprint: row.batch_fingerprint || ''
            },
            successCallback: function (res) {
                if (res?.status) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        timer: 1000,
                        showConfirmButton: false
                    });

                    openLatePostedList(lateListState.dtrid, lateListState.employeeName);
                    loadLateRecord();
                    return;
                }

                Swal.fire('Warning', res?.message || 'Unable to delete.', 'warning');
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', getErrorMessage(xhr, 'Unable to delete posted item.'), 'error');
            }
        });
    });
}

function viewLateAllocationBreakdown(encoded) {
    let rows = [];
    try {
        rows = JSON.parse(decodeURIComponent(encoded || '')) || [];
    } catch (e) {
        rows = [];
    }

    const body = rows.map(function (row) {
        return `<tr><td>${escapeHtml(row.source_date || '')}</td><td>${Number(row.allocated_minutes || 0)}</td><td>${Number(row.leave_units || 0).toFixed(3)}</td><td>${escapeHtml(row.status || '')}</td></tr>`;
    }).join('');
    Swal.fire({
        title: 'Source Breakdown',
        html: `<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Source Date</th><th>Minutes</th><th>Units</th><th>Status</th></tr></thead><tbody>${body || '<tr><td colspan="4">No source rows.</td></tr>'}</tbody></table></div>`,
        width: 700
    });
}

function renderLateLeaveSourceBreakdown(rows) {
    const html = (Array.isArray(rows) ? rows : []).map(function (row) {
        return `<tr>
            <td>${escapeHtml(row.source_date || '')}</td>
            <td>${Number(row.source_minutes || 0)}</td>
            <td>${Number(row.scheduled_workday_minutes || 0) || '—'}</td>
            <td>${Number(row.leave_allocated_minutes || 0)}</td>
            <td>${Number(row.salary_allocated_minutes || 0)}</td>
            <td>${Number(row.remaining_unallocated_minutes || 0)}</td>
        </tr>`;
    }).join('');
    $('#lateLeaveSourceBreakdown').html(html || '<tr><td colspan="6" class="text-muted">No eligible source incidents in this frame.</td></tr>');
}

function fillLatePostModal(payload) {
    const salary = payload.salary || {};
    const leave = payload.leave || {};
    const leaveCredit = payload.leave_credit || {};
    latePostState.dtrRecordId = leaveCredit.source_record_id || latePostState.dtrRecordId || '';
    $('#lateLeaveSourceDate').text(leaveCredit.source_date || 'No source incident selected');

    setText('#lateSalaryLateDays', salary?.days?.late ?? 0);
    setText('#lateSalaryLateHours', salary?.hours?.late ?? 0);
    setText('#lateSalaryLateMinutes', salary?.minutes?.late ?? 0);

    $('#lateSalaryPostDays').val(salary?.days?.late ?? 0);
    $('#lateSalaryPostHours').val(salary?.hours?.late ?? 0);
    $('#lateSalaryPostMinutes').val(salary?.minutes?.late ?? 0);

    $('#lateSalaryRateDays').val(salary?.days?.rate ?? 0);
    $('#lateSalaryRateHours').val(salary?.hours?.rate ?? 0);
    $('#lateSalaryRateMinutes').val(Number(salary?.minutes?.rate ?? 0).toFixed(4));

    const silAware = Boolean(leaveCredit?.is_sil_aware);
    const sourceMinutes = Math.max(0, Math.floor(num(leaveCredit?.source_late_minutes ?? payload?.raw_acc_minutes)));
    const breakdown = Array.isArray(leaveCredit?.source_breakdown) ? leaveCredit.source_breakdown : [];
    const totalEligibleMinutes = Number(leaveCredit?.total_eligible_minutes ?? sourceMinutes);
    const salaryRemainingMinutes = Number(leaveCredit?.remaining_unallocated_minutes ?? sourceMinutes);
    $('#lateLeaveTotalEligibleMinutes').text(totalEligibleMinutes);
    $('#lateLeaveMinutesToPost').val(salaryRemainingMinutes > 0 ? salaryRemainingMinutes : '');
    $('#lateLeaveRemainingSalaryMinutes').text(salaryRemainingMinutes);
    $('#lateLeaveBaseDateFrame').text(`${leaveCredit?.base_date_from || '—'} – ${leaveCredit?.base_date_to || '—'}`);
    renderLateLeaveSourceBreakdown(breakdown);

    lateLeaveCreditState = {
        configured: Boolean(leaveCredit?.dtr_leave_credit_conversion_configured),
        enabled: Boolean(leaveCredit?.dtr_leave_credit_conversion_enabled),
        bucket: String(leaveCredit?.dtr_leave_credit_conversion_bucket || '').toLowerCase(),
        eligibleBuckets: Array.isArray(leaveCredit?.dtr_leave_credit_conversion_eligible_buckets)
            ? leaveCredit.dtr_leave_credit_conversion_eligible_buckets.map(bucket => String(bucket).toLowerCase())
            : [],
        scheduledMinutes: leaveCredit?.scheduled_workday_minutes ?? null,
        sourceMinutes,
        totalEligibleMinutes,
        salaryRemainingMinutes,
        breakdown,
        available: {
            vl: Number(leaveCredit?.available_vl ?? 0),
            sl: Number(leaveCredit?.available_sl ?? 0),
            sil: Number(leaveCredit?.available_sil ?? 0)
        },
        availableTotal: Number(leaveCredit?.available_total ?? leaveCredit?.dtr_available_total ?? 0),
        remaining: {
            vl: Number(leaveCredit?.remaining_vl ?? 0),
            sl: Number(leaveCredit?.remaining_sl ?? 0),
            sil: Number(leaveCredit?.remaining_sil ?? 0)
        },
        serverPreview: leaveCredit?.preview || null
    };
    if (lateLeaveCreditState.eligibleBuckets.length === 0 && lateLeaveCreditState.bucket) {
        lateLeaveCreditState.eligibleBuckets = [lateLeaveCreditState.bucket];
    }
    $('#lateLeaveBucket option').each(function () {
        const optionBucket = String($(this).val()).toLowerCase();
        $(this).prop('disabled', !silAware && optionBucket === 'sil'
            || (lateLeaveCreditState.enabled && !lateLeaveCreditState.eligibleBuckets.includes(optionBucket)));
    });
    if (lateLeaveCreditState.enabled && lateLeaveCreditState.eligibleBuckets.length > 0
        && !lateLeaveCreditState.eligibleBuckets.includes(String($('#lateLeaveBucket').val()).toLowerCase())) {
        $('#lateLeaveBucket').val(lateLeaveCreditState.eligibleBuckets[0]);
    }
    if (lateLeaveCreditState.configured && lateLeaveCreditState.enabled && lateLeaveCreditState.eligibleBuckets.length > 0) {
        $('#lateLeaveBucket').prop('disabled', false);
        setText('#lateLeaveAllowedBucket', lateLeaveCreditState.eligibleBuckets.map(bucket => bucket.toUpperCase()).join(', '));
    } else {
        $('#lateLeaveBucket').prop('disabled', false);
        setText('#lateLeaveAllowedBucket', lateLeaveCreditState.configured ? 'Salary mode only' : 'Legacy configuration');
    }
    setText('#lateLeaveScheduledMinutes', lateLeaveCreditState.scheduledMinutes ?? '—');
    setText('#lateLeaveUnitsPreview', leaveCredit?.preview_leave_units ?? 0);

    computeLateSalaryTotals();
    updateLateLeaveCreditPreview();
}

function resetLatePostModal() {
    $('#lateSalaryLateDays, #lateSalaryLateHours, #lateSalaryLateMinutes').text('0');
    $('#lateSalaryPostDays, #lateSalaryPostHours, #lateSalaryPostMinutes').val(0);
    $('#lateSalaryRateDays, #lateSalaryRateHours, #lateSalaryRateMinutes').val(0);
    $('#lateSalaryTotalDays, #lateSalaryTotalHours, #lateSalaryTotalMinutes, #lateSalaryGrandTotal').text('0.00');

    $('#lateLeaveBucket').val('');
    $('#lateLeaveBucket option[value="sil"]').prop('disabled', true);
    $('#lateLeaveTotalEligibleMinutes').text('0');
    $('#lateLeaveMinutesToPost').val('0');
    $('#lateLeaveRemainingSalaryMinutes').text('0');
    $('#lateLeaveBaseDateFrame').text('—');
    $('#lateLeaveSourceBreakdown').html('');
    $('#lateLeavePolicySummary').addClass('d-none');
    setText('#lateLeaveAllowedBucket', 'Not configured');
    setText('#lateLeaveScheduledMinutes', '—');
    setText('#lateLeaveUnitsPreview', '0.000');
    setText('#lateLeaveSelectedAvailable', '0.000');
    setText('#lateLeaveSelectedRemaining', '0.000');
    setText('#lateLeaveSelectedAvailableAfter', '0.000');
    lateLeaveCreditState = { configured: false, enabled: false, bucket: '', eligibleBuckets: [], scheduledMinutes: null, sourceMinutes: 0, totalEligibleMinutes: 0, salaryRemainingMinutes: 0, breakdown: [], available: { vl: 0, sl: 0, sil: 0 }, availableTotal: 0, remaining: { vl: 0, sl: 0, sil: 0 } };
    toggleLateLeavePostingMode();
}

function toggleLateLeavePostingMode() {
    const leaveCredit = Boolean(lateLeaveCreditState.enabled && lateLeaveCreditState.eligibleBuckets.length > 0);
    $('#lateLeaveBucketWrap').addClass('d-none');
    $('#lateLeaveMinutesWrap, #lateLeaveModeHelp').toggleClass('d-none', !leaveCredit);
    $('#lateLeavePolicySummary').toggleClass('d-none', !leaveCredit);
    updateLateLeaveCreditPreview();
}

function updateLegacyLateLeaveCreditPreview() {
    setText('#lateLeaveModeHelp .form-text', 'Unable to load the server-authoritative Leave Credit preview. Posting is disabled until it is available.');
    setText('#lateLeaveUnitsPreview', '0.000');
    setText('#lateLeaveSelectedAvailable', Number(lateLeaveCreditState.availableTotal || 0).toFixed(3));
    setText('#lateLeaveSelectedAvailableAfter', Number(lateLeaveCreditState.availableTotal || 0).toFixed(3));
    $('#btnLateLeavePost').prop('disabled', true);
    return;
    const scheduled = Number(lateLeaveCreditState.scheduledMinutes || 0);
    const minutes = Math.max(0, Math.floor(Number(lateLeaveCreditState.sourceMinutes || 0)));
    const units = scheduled > 0 && minutes > 0 ? Math.floor(((minutes * 1000) / scheduled) + 0.5) / 1000 : 0;
    const available = Number(lateLeaveCreditState.availableTotal || 0);
    const remaining = Object.values(lateLeaveCreditState.remaining || {}).reduce((sum, value) => sum + Number(value || 0), 0);
    setText('#lateLeaveModeHelp .form-text', scheduled > 0
        ? 'Uses the authoritative schedule and automatically allocates pooled leave credit from the frozen eligible sources. The server derives the source minutes and validates Available.'
        : 'Leave Credit conversion unavailable: no authoritative scheduled workday exists for this DTR source date.');
    setText('#lateLeaveScheduledMinutes', scheduled > 0 ? scheduled : '—');
    setText('#lateLeaveUnitsPreview', units.toFixed(3));
    setText('#lateLeaveSelectedRemaining', remaining.toFixed(3));
    setText('#lateLeaveSelectedAvailable', available.toFixed(3));
    setText('#lateLeaveSelectedAvailableAfter', Math.max(0, available - units).toFixed(3));
    $('#btnLateLeavePost').prop('disabled', scheduled <= 0 || units <= 0 || !lateLeaveCreditState.enabled);
}

// The server-authoritative preview is requested for every input change. The
// legacy calculation below remains unreachable for compatibility with older
// cached bundles but is not used by the operational screen.
function updateLateLeaveCreditPreview() {
    if (lateLeavePreviewTimer) {
        clearTimeout(lateLeavePreviewTimer);
    }
    lateLeavePreviewTimer = setTimeout(requestLateLeaveCreditPreview, 150);
    return;
    const requested = Math.max(0, Math.floor(Number($('#lateLeaveMinutesToPost').val() || 0)));
    const rows = Array.isArray(lateLeaveCreditState.breakdown) ? lateLeaveCreditState.breakdown : [];
    let remaining = requested;
    let allocated = 0;
    let unitsThousandths = 0;

    rows.forEach(function (row) {
        if (remaining <= 0) return;
        const availableMinutes = Math.max(0, Number(row.remaining_unallocated_minutes || 0));
        const scheduled = Math.max(0, Number(row.scheduled_workday_minutes || 0));
        if (availableMinutes <= 0 || scheduled <= 0) return;
        const portion = Math.min(remaining, availableMinutes);
        allocated += portion;
        remaining -= portion;
        unitsThousandths += Math.floor(((portion * 1000) / scheduled) + 0.5);
    });

    if (rows.length === 0) {
        const scheduled = Number(lateLeaveCreditState.scheduledMinutes || 0);
        const sourceMinutes = Math.max(0, Math.floor(Number(lateLeaveCreditState.sourceMinutes || 0)));
        const portion = Math.min(requested, sourceMinutes);
        allocated = portion;
        remaining = requested - portion;
        unitsThousandths = scheduled > 0 && portion > 0
            ? Math.floor(((portion * 1000) / scheduled) + 0.5)
            : 0;
    }

    const units = unitsThousandths / 1000;
    const available = Number(lateLeaveCreditState.availableTotal || 0);
    const remainingBalance = Object.values(lateLeaveCreditState.remaining || {}).reduce((sum, value) => sum + Number(value || 0), 0);
    const hasSchedule = allocated > 0 && units > 0;
    setText('#lateLeaveModeHelp .form-text', hasSchedule
        ? 'Uses the authoritative schedule for each source date and automatically allocates pooled leave credit from the frozen eligible sources. The server derives the source minutes and validates Available.'
        : 'Leave Credit conversion unavailable: no authoritative scheduled workday exists for an eligible source in this frame.');
    setText('#lateLeaveScheduledMinutes', rows.length > 1
        ? 'Per source date'
        : (Number(lateLeaveCreditState.scheduledMinutes || 0) || '—'));
    setText('#lateLeaveUnitsPreview', units.toFixed(3));
    setText('#lateLeaveSelectedRemaining', remainingBalance.toFixed(3));
    setText('#lateLeaveSelectedAvailable', available.toFixed(3));
    setText('#lateLeaveSelectedAvailableAfter', Math.max(0, available - units).toFixed(3));
    setText('#lateLeaveRemainingSalaryMinutes', Math.max(0, Number(lateLeaveCreditState.salaryRemainingMinutes || 0) - allocated));
    $('#btnLateLeavePost').prop('disabled', !lateLeaveCreditState.enabled || requested < 1 || remaining > 0 || units <= 0 || available < units);
}

function renderServerLateLeavePreview(preview) {
    const data = preview || {};
    const available = Number(data.total_available_leave_credit ?? data.available_units ?? lateLeaveCreditState.availableTotal ?? 0);
    const requested = Math.max(0, Number(data.requested_minutes || 0));
    const units = Number(data.leave_credit_to_use ?? data.credit_units_to_use ?? 0);
    const remaining = Number(data.remaining_after_posting ?? data.remaining_units_after_posting ?? available);
    const allocated = Math.max(0, Number(data.coverable_minutes || 0));
    const warning = String(data.message || (Number(data.uncovered_minutes || 0) > 0
        ? 'Available Leave Credit is insufficient. Posting the whole conversion is not allowed.'
        : '')).trim();

    setText('#lateLeaveUnitsPreview', units.toFixed(3));
    setText('#lateLeaveSelectedAvailable', available.toFixed(3));
    setText('#lateLeaveSelectedAvailableAfter', Math.max(0, remaining).toFixed(3));
    setText('#lateLeaveRemainingSalaryMinutes', Math.max(0, Number(lateLeaveCreditState.salaryRemainingMinutes || 0) - allocated));
    setText('#lateLeaveModeHelp .form-text', warning || 'The preview uses server-verified balances. Posting checks the balance again before saving.');
    $('#btnLateLeavePost').prop('disabled', !lateLeaveCreditState.enabled || requested < 1 || !Boolean(data.can_post));
}

function requestLateLeaveCreditPreview() {
    const sequence = ++lateLeavePreviewSequence;
    const requested = Math.max(0, Math.floor(Number($('#lateLeaveMinutesToPost').val() || 0)));
    const frame = latePostState.payload?.leave_credit || {};
    if (lateLeavePreviewRequest && typeof lateLeavePreviewRequest.abort === 'function') {
        lateLeavePreviewRequest.abort();
    }

    lateLeavePreviewRequest = requestAjax({
        method: 'GET',
        url: ROUTES.postForm,
        data: {
            ...getLateFilters(),
            dtrid: latePostState.dtrid,
            dtr_record_id: latePostState.dtrRecordId || '',
            preview_minutes: requested,
            post_month: $('#lateLeavePostMonth').val() || '',
            post_year: $('#lateLeavePostYear').val() || '',
            post_cutoff: $('#lateLeavePostCutoff').val() || '',
            base_from: frame.base_date_from || '',
            base_to: frame.base_date_to || ''
        },
        successCallback: function (res) {
            if (sequence !== lateLeavePreviewSequence) {
                return;
            }
            const preview = res?.data?.leave_credit?.preview || null;
            if (preview) {
                lateLeaveCreditState.serverPreview = preview;
                renderServerLateLeavePreview(preview);
                return;
            }
            updateLegacyLateLeaveCreditPreview();
        },
        errorCallback: function () {
            if (sequence !== lateLeavePreviewSequence) {
                return;
            }
            updateLegacyLateLeaveCreditPreview();
        }
    });
}

function computeLateSalaryTotals() {
    const day = num($('#lateSalaryPostDays').val());
    const hour = num($('#lateSalaryPostHours').val());
    const minute = num($('#lateSalaryPostMinutes').val());

    const salDay = num($('#lateSalaryRateDays').val());
    const salHour = num($('#lateSalaryRateHours').val());
    const salMinute = num($('#lateSalaryRateMinutes').val());

    const totalDay = day * salDay;
    const totalHour = hour * salHour;
    const totalMinute = minute * salMinute;
    const grandTotal = totalDay + totalHour + totalMinute;

    setText('#lateSalaryTotalDays', totalDay.toFixed(2));
    setText('#lateSalaryTotalHours', totalHour.toFixed(2));
    setText('#lateSalaryTotalMinutes', totalMinute.toFixed(2));
    setText('#lateSalaryGrandTotal', grandTotal.toFixed(2));
}

function submitLateSalaryPost() {
    if (!PERMISSIONS.post) {
        return;
    }

    const frame = latePostState.payload?.leave_credit || {};
    requestAjax({
        method: 'POST',
        url: ROUTES.postSalary,
        data: {
            _token: CSRF,
            dtrid: latePostState.dtrid,
            month: $('#lateMonth').val() || '',
            year: $('#lateYear').val() || '',
            cutoff: $('#lateCutoff').val() || '',
            post_month: $('#lateSalaryPostMonth').val() || '',
            post_year: $('#lateSalaryPostYear').val() || '',
            post_cutoff: $('#lateSalaryPostCutoff').val() || '',
            base_from: frame.base_date_from || '',
            base_to: frame.base_date_to || '',
            post_days: $('#lateSalaryPostDays').val() || 0,
            post_hours: $('#lateSalaryPostHours').val() || 0,
            post_minutes: $('#lateSalaryPostMinutes').val() || 0,
            allocation_mode: 'aggregate',
            posting_token: latePostState.allocationToken,
            salary_day: $('#lateSalaryRateDays').val() || 0,
            salary_hour: $('#lateSalaryRateHours').val() || 0,
            salary_minute: $('#lateSalaryRateMinutes').val() || 0,
            deduction_type: $('#lateSalaryDeductionType').val() || ''
        },
        successCallback: function (res) {
            Swal.fire('Success', res?.message || 'Record was successfully saved.', 'success');
            if (latePostModal) {
                latePostModal.hide();
            }
            loadLateRecord();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to post salary.'), 'error');
        }
    });
}

function submitLateLeavePost() {
    if (!PERMISSIONS.post) {
        return;
    }

    const frame = latePostState.payload?.leave_credit || {};
    requestAjax({
        method: 'POST',
        url: ROUTES.postLeave,
        data: {
            _token: CSRF,
            dtrid: latePostState.dtrid,
            dtr_record_id: '',
            month: $('#lateMonth').val() || '',
            year: $('#lateYear').val() || '',
            cutoff: $('#lateCutoff').val() || '',
            post_month: $('#lateLeavePostMonth').val() || '',
            post_year: $('#lateLeavePostYear').val() || '',
            post_cutoff: $('#lateLeavePostCutoff').val() || '',
            posting_mode: 'leave_credit',
            allocation_mode: 'aggregate',
            leave_credit_minutes: $('#lateLeaveMinutesToPost').val() || 0,
            posting_token: latePostState.allocationToken,
            base_from: frame.base_date_from || '',
            base_to: frame.base_date_to || '',
            bucket: ''
        },
        successCallback: function (res) {
            Swal.fire('Success', res?.message || 'Record was successfully saved.', 'success');
            if (latePostModal) {
                latePostModal.hide();
            }
            loadLateRecord();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', getErrorMessage(xhr, 'Unable to post leave credit.'), 'error');
        }
    });
}

function requestAjax(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url || '',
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
        }
    });
}

function num(value) {
    const parsed = parseFloat(value);
    return Number.isNaN(parsed) ? 0 : parsed;
}

function setText(selector, value) {
    $(selector).text(value ?? 0);
}

function getTodayDateString() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getErrorMessage(xhr, fallback) {
    return xhr?.responseJSON?.message || fallback;
}

function escapeHtml(value) {
    return $('<div>').text(value ?? '').html();
}

function escapeAttr(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function encodeRowData(row) {
    try {
        return encodeURIComponent(JSON.stringify(row || {}));
    } catch (e) {
        return encodeURIComponent('{}');
    }
}
