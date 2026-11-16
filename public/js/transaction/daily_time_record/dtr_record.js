const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const DTR_DATE_STATE_KEY = 'hrmis.dtr-record.date-state.v1';
const OT_NORMALIZATION_STATE_KEY = 'hrmis.dtr-record.ot-normalization.v1';
const DTR_EVALUATION_CHUNK_SIZE = 5;

let dtrAutoTimer = null;
let dtrOperationProgressTimer = null;
let dtrOperationProgressValue = 0;
let dtrOperationStartedAt = 0;
let dtrOperationControls = '';
let dtrOperationProgressDeterminate = false;
let importModal = null;
let monthlyModal = null;
let dtrAllModal = null;
let adjustPasswordModal = null;
let adjustModal = null;
let latePostModal = null;
let lateLeavePreviewRequest = null;
let lateLeavePreviewSequence = 0;
let lateLeavePreviewTimer = null;
let otPostModal = null;
let bulkPostModal = null;
let postListModal = null;
let postListMode = 'late';
let dtrLoadedRows = [];
let otBenefitOptions = [];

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

let otPostState = {
    dtrid: '',
    employeeName: '',
    payload: null,
    undertimeGraceMinutes: 0,
    normalizeOvertime: false
};

let bulkPostState = {
    mode: '',
    dtrids: [],
    payload: null,
    normalizeOvertime: false,
    undertimeGraceMinutes: 0,
    previewRequestId: 0,
    loading: false
};

const DTR_POST_PERIOD_OPTIONS = {
    regular: [
        { value: '1', label: '15th of the Month' },
        { value: '2', label: '30th of the Month' },
        { value: '3', label: '15th & 30th of the Month' }
    ],
    weekly: [
        { value: '4', label: '1st Week' },
        { value: '5', label: '2nd Week' },
        { value: '6', label: '3rd Week' },
        { value: '7', label: '4th Week' },
        { value: '8', label: '5th Week' }
    ]
};

function syncDtrPostPeriodOptions(scheduleSelector, periodSelector, selectedValue = null) {
    const scheduleType = $(scheduleSelector).val() === 'weekly' ? 'weekly' : 'regular';
    const options = DTR_POST_PERIOD_OPTIONS[scheduleType];
    const currentValue = String(selectedValue ?? $(periodSelector).val() ?? '');
    const fallbackValue = options.some((option) => option.value === currentValue)
        ? currentValue
        : options[0].value;

    $(periodSelector).empty().append(options.map(function (option) {
        const selected = option.value === fallbackValue ? ' selected' : '';
        return `<option value="${option.value}"${selected}>${option.label}</option>`;
    }).join(''));
    $(periodSelector).val(fallbackValue).trigger('change.select2');
}

function dtrPostScheduleTypeForPeriod(period) {
    return ['4', '5', '6', '7', '8'].includes(String(period)) ? 'weekly' : 'regular';
}

const DT_DOM =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

const DTR_DOM =
    "<'dt-scroll'tr>";

const dtrTable = $('#dtrTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: DTR_DOM,
    layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
    pageLength: 10,
    language: {
        emptyTable: 'No final DTR records found.'
    },
    columnDefs: [
        { targets: [7], orderable: false, searchable: false, className: 'text-end' }
    ]
});
window.LeaveCreditDataTableFooter?.bind(dtrTable);

const monthlyTable = $('#monthlyTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: DT_DOM,
    pageLength: 10,
    language: {
        emptyTable: 'No monthly schedule records found.'
    },
    columnDefs: [
        { targets: [2], orderable: false, className: 'text-center' },
        { targets: [3], orderable: false, searchable: false, className: 'text-end' }
    ]
});

const dtrAllTable = $('#dtrAllTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: DT_DOM,
    pageLength: 10,
    language: {
        emptyTable: 'No evaluated DTR detail records found.'
    }
});

if (window.jQuery && $.fn.dataTable) {
    $.fn.dataTable.ext.errMode = 'none';
}

const adjustTable = $('#adjustTable').DataTable({
    deferRender: true,
    processing: true,
    paging: false,
    searching: false,
    ordering: false,
    lengthChange: false,
    autoWidth: false,
    responsive: false,
    scrollX: true,
    dom: 't',
    columns: [
        { data: 0 },
        { data: 1 },
        { data: 2 },
        { data: 3 },
        { data: 4 },
        { data: 5 },
        { data: 6 },
        { data: 7 },
        { data: 8 }
    ],
    language: {
        emptyTable: 'No adjustment records found.'
    }
});

const otPostTable = $('#otPostTable').DataTable({
    deferRender: true,
    processing: false,
    paging: false,
    searching: false,
    ordering: false,
    lengthChange: false,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    info: false,
    dom: 't',
    language: {
        emptyTable: 'No OT posting rows found.'
    }
});

let postListTable = null;

function buildPostListTable(mode) {
    const headHtml = mode === 'late'
        ? `<tr><th width="60">No.</th><th>Post Period</th><th width="120">Mode</th><th width="150">Allocated Minutes</th><th width="90">Bucket</th><th width="110">Leave Units</th><th width="110"></th></tr>`
        : `<tr><th width="70">No.</th><th>Post Period</th><th width="140">Total</th><th>Benefit</th><th width="90"></th></tr>`;

    $('#postListTableWrap').html(`
        <table class="table table-bordered align-middle mb-0 w-100" id="postListTable">
            <thead class="table-light">${headHtml}</thead>
            <tbody></tbody>
        </table>
    `);

    postListTable = $('#postListTable').DataTable({
        deferRender: true,
        processing: false,
        paging: true,
        searching: false,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: DT_DOM,
        pageLength: 10,
        language: {
            emptyTable: mode === 'late' ? 'No posted late records found.' : 'No posted OT records found.'
        }
    });
}

$(document).ready(function () {
    $('#dtrSearch').val('');
    setTimeout(function () {
        $('#dtrSearch').val('');
        dtrTable.search('').draw();
    }, 150);

    importModal = new bootstrap.Modal(document.getElementById('importModal'));
    monthlyModal = new bootstrap.Modal(document.getElementById('monthlyModal'));
    dtrAllModal = new bootstrap.Modal(document.getElementById('dtrAllModal'));
    adjustPasswordModal = new bootstrap.Modal(document.getElementById('adjustPasswordModal'));
    adjustModal = new bootstrap.Modal(document.getElementById('adjustModal'));
    latePostModal = new bootstrap.Modal(document.getElementById('latePostModal'));
    otPostModal = new bootstrap.Modal(document.getElementById('otPostModal'));
    bulkPostModal = new bootstrap.Modal(document.getElementById('bulkPostModal'));
    postListModal = new bootstrap.Modal(document.getElementById('postListModal'));

    buildPostListTable('late');
    bindEvents();
    applyPermissionUI();

    initPage().then(function () {
        initSelect2();
    });
});

function bindEvents() {
    $('#dtrSearch').on('keyup', function () {
        dtrTable.search(this.value).draw();
    });

    $('#branch, #department').on('change', function () {
        saveDtrDateState();
        autoLoadDtr();
    });

    $('#baseDateFrom, #baseDateTo').on('change', function () {
        saveDtrDateState();
        autoLoadDtr();
    });

    $('#periodMonth, #periodYear, #periodCutoff').on('change', function () {
        syncLegacyBaseDates();
        saveDtrDateState();
        autoLoadDtr();
    });

    $('#importForm').on('submit', function (e) {
        e.preventDefault();
        submitImport();
    });

    $('#lateSalaryPostDays, #lateSalaryPostHours, #lateSalaryPostMinutes, #lateSalaryRateDays, #lateSalaryRateHours, #lateSalaryRateMinutes')
        .on('input', computeLateSalaryTotals);

    $('#lateLeaveBucket').on('change', function () {
        syncLateLeaveBucketCards();
        updateLateLeaveCreditPreview();
    });

    $('.late-leave-bucket-card').on('click', function () {
        if ($(this).prop('disabled')) {
            return;
        }
        $('#lateLeaveBucket').val(String($(this).data('bucket'))).trigger('change');
    });

    $('#lateLeaveMinutesToPost').on('input', function () {
        updateLateLeaveCreditPreview();
    });

    $('#lateLeavePostMonth, #lateLeavePostYear, #lateLeavePostCoverageType, #lateLeavePostCutoff')
        .on('change select2:select select2:clear', syncLateLeavePostCoverageType);

    $('#lateLeavePostCoverageType').on('change select2:select', function () {
        syncDtrPostPeriodOptions('#lateLeavePostCoverageType', '#lateLeavePostCutoff');
        syncLateLeavePostCoverageType();
        updateLateLeaveCreditPreview();
    });

    $('#late-salary-tab').on('shown.bs.tab', function () {
        $('#btnSubmitLateLeavePost').addClass('d-none');
    });

    $('#late-leave-tab').on('shown.bs.tab', function () {
        $('#btnSubmitLateLeavePost').removeClass('d-none');
    });

    $('#lateLeaveSourceBreakdownToggle').on('click', function () {
        $('#lateLeaveSourceBreakdownWrap').toggleClass('d-none');
    });

    $('#btnImportDtr').on('click', function () {
        openImportModal();
    });

    $('#btnMonthlyDtr').on('click', function () {
        openMonthlyModal();
    });

    $('#btnPrintAllDtr').on('click', function () {
        printAllDtr();
    });

    $('#btnDeleteDtrBatch').on('click', function () {
        deleteDtrBatch();
    });

    $('#btnEvaluateDtrAll').on('click', function () {
        evaluateDtrAll();
    });

    $('#btnBulkLatePost').on('click', function () {
        openBulkPost('late');
    });

    $('#btnBulkOtPost').on('click', function () {
        openBulkPost('ot');
    });

    $('#btnEvaluateMonthlyAll').on('click', function () {
        evaluateMonthlyAll();
    });

    $('#monthlyPeriodMonth, #monthlyPeriodYear').on('change', function () {
        loadMonthlyScheduleList();
    });

    $('#btnSubmitAdjustPassword').on('click', function () {
        submitAdjustPassword();
    });

    $('#btnSaveAdjustments').on('click', function () {
        saveAllAdjustments();
    });

    $('#btnAutoFillSchedule').on('click', function () {
        autoFillMissingSchedule();
    });

    $('#btnSubmitLateSalaryPost').on('click', function () {
        submitLateSalaryPost();
    });

    $('#btnSubmitLateLeavePost').on('click', function () {
        submitLateLeavePost();
    });

    $('#btnSubmitOtPost').on('click', function () {
        submitOtPost();
    });

    $('#normalizeOtPosting').on('change', function () {
        setOtPostingNormalization($(this).is(':checked'));
    });

    $('#btnSubmitBulkPost').on('click', function () {
        submitBulkPost();
    });

    $('#bulkNormalizeOtPosting').on('change', function () {
        if (bulkPostState.mode !== 'ot') {
            return;
        }

        bulkPostState.normalizeOvertime = $(this).is(':checked');
        saveOtNormalizationPreference(bulkPostState.normalizeOvertime);
        loadBulkPostPreview();
    });

    $('#lateSalaryPostSchedule').on('change', function () {
        syncDtrPostPeriodOptions('#lateSalaryPostSchedule', '#lateSalaryPostCutoff');
    });

    $('#otPostSchedule').on('change', function () {
        syncDtrPostPeriodOptions('#otPostSchedule', '#otPostCutoff');
    });

    $('#bulkPostSchedule').on('change', function () {
        syncDtrPostPeriodOptions('#bulkPostSchedule', '#bulkPostCutoff');
    });

    $('#btnCancelOtPost').on('click', function () {
        cancelOtPost();
    });

    $('#otPostedTab').on('shown.bs.tab', function () {
        $('#otPostControls').addClass('d-none');
        $('#btnSubmitOtPost, #btnCancelOtPost').addClass('d-none');
        loadOtPostedTab();
    });

    $('#otToPostTab').on('shown.bs.tab', function () {
        $('#otPostControls').removeClass('d-none');
        $('#btnSubmitOtPost, #btnCancelOtPost').removeClass('d-none');
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.import) {
        $('#btnImportDtr').addClass('d-none');
        $('#btnSubmitImport').prop('disabled', true);
    }

    if (!PERMISSIONS.print) {
        $('#btnPrintAllDtr').addClass('d-none');
    }

    if (!PERMISSIONS.delete) {
        $('#btnDeleteDtrBatch').addClass('d-none');
    }

    if (!PERMISSIONS.evaluate) {
        $('#btnEvaluateDtrAll').addClass('d-none');
        $('#btnEvaluateMonthlyAll').addClass('d-none');
    }

    if (!PERMISSIONS.postLate) {
        $('#btnBulkLatePost').addClass('d-none');
    }

    if (!PERMISSIONS.postOt) {
        $('#btnBulkOtPost').addClass('d-none');
    }

    if (!PERMISSIONS.adjust) {
        $('#btnSaveAdjustments').addClass('d-none');
    }

    if (!PERMISSIONS.view) {
        $('#dtrSearch').prop('disabled', true);
        $('#branch').prop('disabled', true);
        $('#department').prop('disabled', true);
        $('#periodMonth').prop('disabled', true);
        $('#periodYear').prop('disabled', true);
        $('#periodCutoff').prop('disabled', true);
        $('#baseDateFrom').prop('disabled', true);
        $('#baseDateTo').prop('disabled', true);
    }
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#branch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#department').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#periodMonth, #periodYear, #periodCutoff').select2({
        ...s2Base
    });

    $('#monthlyPeriodMonth, #monthlyPeriodYear').select2({
        ...s2Base,
        dropdownParent: $('#monthlyModal'),
        minimumResultsForSearch: Infinity
    });

    $('#lateSalaryPostMonth, #lateSalaryPostYear, #lateSalaryPostSchedule, #lateSalaryPostCutoff, #lateSalaryDeductionType').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal')
    });

    $('#lateLeavePostMonth, #lateLeavePostYear, #lateLeavePostCoverageType, #lateLeavePostCutoff').select2({
        ...s2Base,
        dropdownParent: $('#latePostModal')
    });

    $('#otPostMonth, #otPostYear, #otPostSchedule, #otPostCutoff').select2({
        ...s2Base,
        dropdownParent: $('#otPostModal')
    });

    $('#bulkPostMonth, #bulkPostYear, #bulkPostSchedule, #bulkPostCutoff, #bulkLateDeductionType, #bulkOtBenefitType').select2({
        ...s2Base,
        dropdownParent: $('#bulkPostModal')
    });
}

function request(options) {
    if (typeof window.ajaxRequest === 'function') {
        return window.ajaxRequest({
            method: options.method,
            url: options.url,
            data: options.data || {},
            processData: options.processData,
            contentType: options.contentType,
            successCallback: options.success,
            errorCallback: options.error
        });
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        processData: options.processData,
        contentType: options.contentType,
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
        success: options.success,
        error: options.error
    });
}

function startDtrOperationProgress(title, message, controls, options = {}) {
    stopDtrOperationProgressTimer();
    dtrOperationProgressDeterminate = options.determinate === true;
    dtrOperationProgressValue = dtrOperationProgressDeterminate ? 0 : 6;
    dtrOperationStartedAt = Date.now();
    dtrOperationControls = controls || '';

    if (dtrOperationControls) {
        $(dtrOperationControls).prop('disabled', true);
    }

    Swal.fire({
        title: title,
        html: `
            <div class="dtr-operation-progress" role="status" aria-live="polite">
                <div class="dtr-operation-progress__icon" aria-hidden="true">
                    <i class="bi bi-arrow-repeat"></i>
                </div>
                <p class="dtr-operation-progress__message" id="dtrOperationProgressMessage">${escapeHtml(message)}</p>
                <div class="dtr-operation-progress__track"
                     id="dtrOperationProgressTrack"
                     role="progressbar"
                     aria-label="${escapeHtml(title)}"
                     aria-valuemin="0"
                     aria-valuemax="100"
                     aria-valuenow="${dtrOperationProgressValue}">
                    <div class="dtr-operation-progress__bar" id="dtrOperationProgressBar" style="width:${dtrOperationProgressValue}%"></div>
                </div>
                <div class="dtr-operation-progress__meta">
                    <span id="dtrOperationProgressPercent">${dtrOperationProgressValue}%</span>
                    <span id="dtrOperationProgressElapsed">Elapsed: 0s</span>
                </div>
                <small class="dtr-operation-progress__hint">${escapeHtml(options.hint || 'Please keep this page open.')}</small>
            </div>
        `,
        showConfirmButton: false,
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: function () {
            dtrOperationProgressTimer = window.setInterval(function () {
                if (dtrOperationProgressDeterminate) {
                    updateDtrOperationProgress(dtrOperationProgressValue);
                    return;
                }

                const step = dtrOperationProgressValue < 55 ? 3 : (dtrOperationProgressValue < 80 ? 2 : 1);
                updateDtrOperationProgress(Math.min(92, dtrOperationProgressValue + step));
            }, 700);
        }
    });
}

function updateDtrOperationProgress(percent, message) {
    const nextValue = Math.min(100, Math.max(0, Math.round(Number(percent) || 0)));
    dtrOperationProgressValue = dtrOperationProgressDeterminate
        ? nextValue
        : Math.max(dtrOperationProgressValue, nextValue);

    const bar = document.getElementById('dtrOperationProgressBar');
    const track = document.getElementById('dtrOperationProgressTrack');
    const percentLabel = document.getElementById('dtrOperationProgressPercent');
    const messageLabel = document.getElementById('dtrOperationProgressMessage');
    const elapsedLabel = document.getElementById('dtrOperationProgressElapsed');

    if (bar) bar.style.width = `${dtrOperationProgressValue}%`;
    if (track) track.setAttribute('aria-valuenow', String(dtrOperationProgressValue));
    if (percentLabel) percentLabel.textContent = `${dtrOperationProgressValue}%`;
    if (messageLabel && message) messageLabel.textContent = message;
    if (elapsedLabel) elapsedLabel.textContent = `Elapsed: ${Math.max(0, Math.floor((Date.now() - dtrOperationStartedAt) / 1000))}s`;
}

function stopDtrOperationProgressTimer() {
    if (dtrOperationProgressTimer !== null) {
        window.clearInterval(dtrOperationProgressTimer);
        dtrOperationProgressTimer = null;
    }
}

function releaseDtrOperationControls() {
    if (dtrOperationControls) {
        $(dtrOperationControls).prop('disabled', false);
        dtrOperationControls = '';
    }
    dtrOperationProgressDeterminate = false;
}

function finishDtrOperationProgress(title, message) {
    stopDtrOperationProgressTimer();
    updateDtrOperationProgress(100, 'Completed successfully.');
    releaseDtrOperationControls();

    window.setTimeout(function () {
        Swal.fire({
            icon: 'success',
            title: title,
            text: message,
            confirmButtonText: 'OK',
            allowOutsideClick: false
        });
    }, 450);
}

function failDtrOperationProgress(message) {
    stopDtrOperationProgressTimer();
    releaseDtrOperationControls();
    Swal.fire('Error', message, 'error');
}

function autoLoadDtr() {
    clearTimeout(dtrAutoTimer);
    dtrAutoTimer = setTimeout(function () {
        loadDtrRecords();
    }, 250);
}

function initPage() {
    const periodReady = initPeriodDropdowns().then(function () {
        initializeBaseDateState();
        loadDtrRecords();
    }).catch(function () {
        initializeBaseDateState();
        loadDtrRecords();
    });

    // The table does not depend on these dropdowns. Start its request as soon
    // as period filters are ready instead of waiting for all option lists.
    return Promise.all([
        periodReady,
        loadBranches(),
        loadDepartments(),
        loadDeductions(),
        loadBenefits()
    ]);
}

function initializeBaseDateState() {
    if (!restoreDtrDateState()) {
        syncLegacyBaseDates();
        saveDtrDateState();
    }
}

function restoreDtrDateState() {
    let saved;

    try {
        saved = JSON.parse(window.localStorage.getItem(DTR_DATE_STATE_KEY) || 'null');
    } catch (error) {
        return false;
    }

    if (!saved || !isIsoDate(saved.baseFrom) || !isIsoDate(saved.baseTo) || saved.baseFrom > saved.baseTo) {
        return false;
    }

    const month = String(saved.month || '');
    const year = String(saved.year || '');
    const cutoff = String(saved.cutoff || '');

    const branch = String(saved.branch || '');
    const department = String(saved.department || '');

    if (branch && $('#branch option').filter(function () {
        return String(this.value) === branch;
    }).length) {
        $('#branch').val(branch);
    }

    if (department && $('#department option').filter(function () {
        return String(this.value) === department;
    }).length) {
        $('#department').val(department);
    }

    if (month && $('#periodMonth option[value="' + month + '"]').length) {
        $('#periodMonth').val(month);
    }

    if (year && $('#periodYear option[value="' + year + '"]').length) {
        $('#periodYear').val(year);
    }

    if (cutoff && $('#periodCutoff option[value="' + cutoff + '"]').length) {
        $('#periodCutoff').val(cutoff);
    }

    $('#baseDateFrom').val(saved.baseFrom);
    $('#baseDateTo').val(saved.baseTo);

    return true;
}

function saveDtrDateState() {
    const baseFrom = String($('#baseDateFrom').val() || '');
    const baseTo = String($('#baseDateTo').val() || '');

    if (!isIsoDate(baseFrom) || !isIsoDate(baseTo) || baseFrom > baseTo) {
        return;
    }

    try {
        window.localStorage.setItem(DTR_DATE_STATE_KEY, JSON.stringify({
            baseFrom: baseFrom,
            baseTo: baseTo,
            branch: String($('#branch').val() || ''),
            department: String($('#department').val() || ''),
            month: String($('#periodMonth').val() || ''),
            year: String($('#periodYear').val() || ''),
            cutoff: String($('#periodCutoff').val() || '')
        }));
    } catch (error) {
        // The DTR remains usable when browser storage is unavailable.
    }
}

function isIsoDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))) {
        return false;
    }

    const date = new Date(value + 'T00:00:00');

    return !Number.isNaN(date.getTime()) && toIsoDate(date) === value;
}

function initPeriodDropdowns() {
    return new Promise(function (resolve) {
        const months = [
            { v: 1, t: 'January' },
            { v: 2, t: 'February' },
            { v: 3, t: 'March' },
            { v: 4, t: 'April' },
            { v: 5, t: 'May' },
            { v: 6, t: 'June' },
            { v: 7, t: 'July' },
            { v: 8, t: 'August' },
            { v: 9, t: 'September' },
            { v: 10, t: 'October' },
            { v: 11, t: 'November' },
            { v: 12, t: 'December' }
        ];

        const now = new Date();
        const curM = now.getMonth() + 1;
        const curY = now.getFullYear();

        const $m = $('#periodMonth, #lateSalaryPostMonth, #lateLeavePostMonth, #otPostMonth, #bulkPostMonth');
        $m.empty();

        months.forEach(function (x) {
            $m.append(`<option value="${x.v}" ${x.v === curM ? 'selected' : ''}>${x.t}</option>`);
        });

        const $y = $('#periodYear, #lateSalaryPostYear, #lateLeavePostYear, #otPostYear, #bulkPostYear');
        $y.empty();

        for (let yy = curY; yy >= 2005; yy--) {
            $y.append(`<option value="${yy}" ${yy === curY ? 'selected' : ''}>${yy}</option>`);
        }

        const defaultPostCutoff = ['1', '2', '3'].includes(String($('#periodCutoff').val() || '1'))
            ? String($('#periodCutoff').val() || '1')
            : '1';
        const defaultPostSchedule = dtrPostScheduleTypeForPeriod(defaultPostCutoff);

        $('#lateSalaryPostSchedule, #otPostSchedule, #bulkPostSchedule').val(defaultPostSchedule);
        syncDtrPostPeriodOptions('#lateSalaryPostSchedule', '#lateSalaryPostCutoff', defaultPostCutoff);
        syncDtrPostPeriodOptions('#otPostSchedule', '#otPostCutoff', defaultPostCutoff);
        syncDtrPostPeriodOptions('#bulkPostSchedule', '#bulkPostCutoff', defaultPostCutoff);
        $('#lateLeavePostCutoff').val(defaultPostCutoff);

        resolve();
    });
}

function syncLegacyBaseDates() {
    const month = parseInt($('#periodMonth').val(), 10);
    const year = parseInt($('#periodYear').val(), 10);
    const cutoff = String($('#periodCutoff').val() || '1');

    if (!month || !year) {
        return;
    }

    let start;

    if (cutoff === '1') {
        start = new Date(year, month - 2, 26);
        const end = new Date(start);
        end.setDate(end.getDate() + 15);
        $('#baseDateFrom').val(toIsoDate(start));
        $('#baseDateTo').val(toIsoDate(end));
        return;
    }

    if (cutoff === '2') {
        start = new Date(year, month - 1, 11);
        const end = new Date(start);
        end.setDate(end.getDate() + 15);
        $('#baseDateFrom').val(toIsoDate(start));
        $('#baseDateTo').val(toIsoDate(end));
        return;
    }

    const daysInMonth = new Date(year, month, 0).getDate();
    start = new Date(year, month - 1, 1);
    const end = new Date(start);
    end.setDate(end.getDate() + daysInMonth - 1);

    $('#baseDateFrom').val(toIsoDate(start));
    $('#baseDateTo').val(toIsoDate(end));
}

function getFilters() {
    const month = parseInt($('#periodMonth').val(), 10);
    const year = parseInt($('#periodYear').val(), 10);
    const cutoff = parseInt($('#periodCutoff').val(), 10);

    return {
        branch: $('#branch').val() || '',
        department: $('#department').val() || '',
        month: Number.isNaN(month) ? '' : month,
        year: Number.isNaN(year) ? '' : year,
        cutoff: Number.isNaN(cutoff) ? '' : cutoff,
        base_from: $('#baseDateFrom').val() || '',
        base_to: $('#baseDateTo').val() || ''
    };
}

const DTR_MONTH_NAMES = [
    'january', 'february', 'march', 'april', 'may', 'june',
    'july', 'august', 'september', 'october', 'november', 'december'
];

function selectedDtrPostMonth(selector) {
    const option = $(`${selector} option:selected`);
    const label = String(option.text() || '').trim().toLowerCase();
    const namedMonth = DTR_MONTH_NAMES.indexOf(label);

    if (namedMonth >= 0) {
        return namedMonth + 1;
    }

    return Number(option.val() || 0);
}

function defaultDtrPostingPeriod() {
    const now = new Date();

    return {
        month: now.getMonth() + 1,
        year: now.getFullYear()
    };
}

function toIsoDate(dateObj) {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function loadBranches() {
    return new Promise(function (resolve) {
        request({
            method: 'GET',
            url: ROUTES.branches,
            success: function (res) {
                const rows = res.data || [];
                const $branch = $('#branch');
                $branch.empty().append('<option value="">All Branch</option>');

                rows.forEach(function (row) {
                    $branch.append(`<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`);
                });

                if ($branch.hasClass('select2-hidden-accessible')) {
                    $branch.trigger('change.select2');
                }

                resolve();
            },
            error: function () {
                $('#branch').empty().append('<option value="">All Branch</option>');
                if ($('#branch').hasClass('select2-hidden-accessible')) {
                    $('#branch').trigger('change.select2');
                }
                resolve();
            }
        });
    });
}

function loadDepartments() {
    return new Promise(function (resolve) {
        request({
            method: 'GET',
            url: ROUTES.departments,
            success: function (res) {
                const rows = res.data || [];
                const $department = $('#department');
                $department.empty().append('<option value="">All Department</option>');

                rows.forEach(function (row) {
                    $department.append(`<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`);
                });

                if ($department.hasClass('select2-hidden-accessible')) {
                    $department.trigger('change.select2');
                }

                resolve();
            },
            error: function () {
                $('#department').empty().append('<option value="">All Department</option>');
                if ($('#department').hasClass('select2-hidden-accessible')) {
                    $('#department').trigger('change.select2');
                }
                resolve();
            }
        });
    });
}

function loadDeductions() {
    return new Promise(function (resolve) {
        request({
            method: 'GET',
            url: ROUTES.deductions,
            success: function (res) {
                const rows = res.data || [];
                const $el = $('#lateSalaryDeductionType, #bulkLateDeductionType');
                $el.empty().append('<option value="">Select Deduction</option>');

                rows.forEach(function (row) {
                    const label = row.code ? `${row.code} - ${row.name || ''}` : (row.name || '');
                    $el.append(`<option value="${row.id}">${escapeHtml(label)}</option>`);
                });

                const lateDeduction = rows.find(function (row) {
                    return String(row.code || '').trim().toUpperCase() === 'LATE'
                        || String(row.name || '').trim().toLowerCase() === 'late';
                });

                if (lateDeduction) {
                    $el.val(String(lateDeduction.id)).trigger('change');
                }

                resolve();
            },
            error: function () {
                $('#lateSalaryDeductionType, #bulkLateDeductionType').empty().append('<option value="">Select Deduction</option>');
                resolve();
            }
        });
    });
}

function loadBenefits() {
    return new Promise(function (resolve) {
        request({
            method: 'GET',
            url: ROUTES.benefits,
            success: function (res) {
                const rows = res.data || [];
                otBenefitOptions = rows.map(function (row) {
                    return {
                        id: String(row.id),
                        label: row.code ? `${row.code} - ${row.name || ''}` : (row.name || ''),
                        rate_percent: row.ratebeni !== null && row.ratebeni !== '' && !Number.isNaN(Number(row.ratebeni))
                            ? Number(row.ratebeni)
                            : null
                    };
                });

                const $el = $('#bulkOtBenefitType');
                $el.empty().append('<option value="">Select Benefit Type</option>');

                otBenefitOptions.forEach(function (option) {
                    $el.append(`<option value="${escapeHtml(option.id)}">${escapeHtml(option.label)}</option>`);
                });

                const bulkSelectedBenefitId = bulkPostState.payload?.default_benefit_id;
                if (bulkSelectedBenefitId) {
                    $('#bulkOtBenefitType').val(String(bulkSelectedBenefitId)).trigger('change.select2');
                }

                resolve();
            },
            error: function () {
                otBenefitOptions = [];
                $('#bulkOtBenefitType').empty().append('<option value="">Select Benefit Type</option>');
                resolve();
            }
        });
    });
}

function loadDtrRecords() {
    if (!PERMISSIONS.view) {
        dtrLoadedRows = [];
        dtrTable.clear().draw(false);
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year || !f.cutoff) {
        dtrLoadedRows = [];
        return;
    }

    request({
        method: 'GET',
        url: ROUTES.load,
        data: f,
        success: function (res) {
            const list = res.data?.list || [];
            dtrLoadedRows = list;

            const rows = list.map(function (r, idx) {
                const dtrid = r.dtrid || '';
                const empid = r.empid || '';
                const name = r.name || '';
                const status = r.status || '';
                const late = r.late || '0';
                const ot = r.ot || '0';
                const employeeRowId = r.employee_row_id || '';
                const lateMinutes = Number(r.late_minutes || 0);
                const otMinutes = Number(r.ot_minutes || 0);

                const postedLateCount = Number(r.posted_late_count || 0);
                const postedLateLabel = r.posted_late || '0';
                const remainingLateLabel = r.remaining_unallocated_minutes !== undefined
                    ? String(r.remaining_unallocated_minutes)
                    : String(r.late_minutes || 0);
                const remainingLateMinutes = Number(remainingLateLabel || 0);
                const displayedLateHasMinutes = /[1-9]\d*/.test(String(late));
                const postedOtCount = Number(r.posted_ot_count || 0);
                const postedOtLabel = r.posted_ot_label || (ot || 'Posted');
                const latePostShortcut = PERMISSIONS.postLate && (lateMinutes > 0 || remainingLateMinutes > 0 || displayedLateHasMinutes)
                    ? ` <button type="button" class="btn btn-sm btn-outline-primary ms-1 dtr-late-post-shortcut" title="Post late as salary" aria-label="Post late as salary for ${escapeHtml(name)}" onclick="openLatePostModal('${escapeJs(dtrid)}','${escapeJs(name)}','')"><span aria-hidden="true">+</span></button>`
                    : '';

                const lateHtml = postedLateCount > 0
                    ? `<span class="click-pill posted" onclick="openLatePostedList('${escapeJs(dtrid)}','${escapeJs(name)}')">${escapeHtml(postedLateLabel)}</span>${latePostShortcut}`
                    : (remainingLateMinutes > 0
                        ? (PERMISSIONS.postLate
                            ? `<span class="click-pill" onclick="openLatePostModal('${escapeJs(dtrid)}','${escapeJs(name)}','')">${escapeHtml(late)}</span>${latePostShortcut}`
                            : `<span class="click-pill disabled">${escapeHtml(late)}</span>`)
                        : `<span class="click-pill disabled">${escapeHtml(late)}</span>`);

                const otHtml = postedOtCount > 0
                    ? `<span class="click-pill posted" onclick="openOtPostedList('${escapeJs(dtrid)}','${escapeJs(name)}')">${escapeHtml(postedOtLabel)}</span>${PERMISSIONS.postOt && otMinutes > 0 ? ` <button type="button" class="btn btn-sm btn-outline-primary ms-1" title="Post remaining OT rows" aria-label="Post remaining overtime rows for ${escapeHtml(name)}" onclick="openOtPostModal('${escapeJs(dtrid)}','${escapeJs(name)}')"><i class="bi bi-plus"></i></button>` : ''}`
                    : (otMinutes > 0
                        ? (PERMISSIONS.postOt
                            ? `<span class="click-pill" onclick="openOtPostModal('${escapeJs(dtrid)}','${escapeJs(name)}')">${escapeHtml(ot)}</span>`
                            : `<span class="click-pill disabled">${escapeHtml(ot)}</span>`)
                        : `<span class="click-pill disabled">${escapeHtml(ot)}</span>`);

                const printOneUrl = `${ROUTES.printOne}?employee_id=${encodeURIComponent(employeeRowId)}&dtrid=${encodeURIComponent(dtrid)}&month=${encodeURIComponent(f.month)}&year=${encodeURIComponent(f.year)}&cutoff=${encodeURIComponent(f.cutoff)}&base_from=${encodeURIComponent(f.base_from || '')}&base_to=${encodeURIComponent(f.base_to || '')}`;

                const actions = `
                    <div class="d-flex justify-content-end gap-1">
                        <button type="button" class="btn btn-outline-secondary" title="DTR Detail" aria-label="View DTR details for ${escapeHtml(name)}" onclick="openDtrAll('${escapeJs(dtrid)}','${escapeJs(name)}')">
                            <i class="bi bi-list-ul"></i>
                        </button>
                        ${PERMISSIONS.adjust ? `
                            <button type="button" class="btn btn-outline-success" title="Adjust" aria-label="Adjust DTR for ${escapeHtml(name)}" onclick="openAdjustPassword('${escapeJs(dtrid)}','${escapeJs(name)}')">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                        ` : ''}
                        ${PERMISSIONS.evaluate ? `
                            <button type="button" class="btn btn-outline-info" title="Evaluate" aria-label="Evaluate DTR for ${escapeHtml(name)}" onclick="evaluateOneMonthly('${escapeJs(dtrid)}','${escapeJs(name)}')">
                              <i class="bi bi-clipboard-check-fill me-1"></i>
                            </button>
                            <button type="button" class="btn btn-outline-primary" title="OT Evaluate" aria-label="Evaluate overtime for ${escapeHtml(name)}" onclick="evaluateOneOt('${escapeJs(dtrid)}')">
                                 <i class="bi bi-patch-check-fill me-1"></i>
                            </button>
                        ` : ''}
                        ${PERMISSIONS.print ? `
                            <button type="button" class="btn btn-outline-success" title="Print" aria-label="Print DTR for ${escapeHtml(name)}" onclick="window.open('${printOneUrl}', '_blank')">
                                <i class="bi bi-printer-fill"></i>
                            </button>
                        ` : ''}
                        ${PERMISSIONS.delete ? `
                            <button type="button" class="btn btn-outline-danger" title="Delete" aria-label="Delete DTR for ${escapeHtml(name)}" onclick="deleteOneDtr('${escapeJs(dtrid)}','${escapeJs(name)}')">
                                <i class="fas fa-trash" aria-hidden="true"></i>
                            </button>
                        ` : ''}
                    </div>
                `;

                return [
                    r.no ?? (idx + 1),
                    escapeHtml(dtrid),
                    escapeHtml(empid),
                    escapeHtml(name),
                    escapeHtml(status),
                    lateHtml,
                    otHtml,
                    actions
                ];
            });

            dtrTable.clear().rows.add(rows).draw(false);
            dtrTable.columns.adjust().draw(false);
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR records.', 'error');
            dtrLoadedRows = [];
            dtrTable.clear().draw(false);
        }
    });
}

function openBulkPost(mode) {
    const isLate = mode === 'late';

    if (isLate && !PERMISSIONS.postLate) {
        Swal.fire('Denied', 'You do not have permission to post late records.', 'warning');
        return;
    }

    if (!isLate && !PERMISSIONS.postOt) {
        Swal.fire('Denied', 'You do not have permission to post OT records.', 'warning');
        return;
    }

    const selectedRows = dtrLoadedRows
        .filter(function (row) {
            const minutes = Number(isLate ? (row.late_minutes || 0) : (row.ot_minutes || 0));
            const postedCount = Number(isLate ? (row.posted_late_count || 0) : (row.posted_ot_count || 0));

            return minutes > 0 && postedCount <= 0;
        })
        .map(function (row) {
            return {
                dtrid: row.dtrid || '',
                name: row.name || '',
                value: isLate ? (row.late || '0') : (row.ot || '0')
            };
        })
        .filter(function (row) {
            return row.dtrid !== '';
        });

    if (selectedRows.length === 0) {
        Swal.fire('No records', `No unposted ${isLate ? 'late' : 'OT'} rows found for the current filters.`, 'info');
        return;
    }

    const f = getFilters();
    const defaultPostCutoff = ['1', '2', '3'].includes(String(f.cutoff || '1')) ? String(f.cutoff || '1') : '1';
    const defaultPostSchedule = dtrPostScheduleTypeForPeriod(defaultPostCutoff);

    bulkPostState = {
        mode: mode,
        dtrids: selectedRows.map(function (row) {
            return row.dtrid;
        }),
        payload: null,
        normalizeOvertime: isLate ? false : loadOtNormalizationPreference(),
        undertimeGraceMinutes: 0,
        previewRequestId: 0,
        loading: false
    };

    $('#bulkPostTitle').text(`Bulk ${isLate ? 'Late' : 'OT'} Posting`);
    $('#bulkPostSubtitle').text(`${selectedRows.length} selected unposted ${isLate ? 'late' : 'OT'} employee(s)`);
    const defaultPostingPeriod = defaultDtrPostingPeriod();
    $('#bulkPostMonth').val(defaultPostingPeriod.month).trigger('change.select2');
    $('#bulkPostYear').val(defaultPostingPeriod.year).trigger('change.select2');
    $('#bulkPostSchedule').val(defaultPostSchedule).trigger('change.select2');
    syncDtrPostPeriodOptions('#bulkPostSchedule', '#bulkPostCutoff', defaultPostCutoff);
    $('#bulkLateDeductionWrap').toggleClass('d-none', !isLate);
    $('#bulkOtBenefitWrap').toggleClass('d-none', isLate);
    $('#bulkOtNormalizationWrap').toggleClass('d-none', isLate);
    $('#bulkNormalizeOtPosting').prop('checked', bulkPostState.normalizeOvertime);
    $('#bulkOtNormalizationGrace').text('0');
    $('#bulkOtNormalizationExample').text(otNormalizationExample(0));
    $('#bulkPostGrandTotal').text('0.00');
    $('#btnSubmitBulkPost').prop('disabled', true);

    $('#bulkPostTableHead').html(isLate
        ? '<tr><th>No.</th><th>Employee</th><th class="text-end">Late</th><th class="text-end">Days</th><th class="text-end">Hours</th><th class="text-end">Minutes</th><th class="text-end">Total</th></tr>'
        : '<tr><th>No.</th><th>Employee</th><th class="text-end">OT Rows</th><th class="text-end">Hours</th><th class="text-end">Total</th></tr>');
    $('#bulkPostTableBody').html(`<tr><td colspan="${isLate ? 7 : 5}" class="text-center text-muted py-4">Loading...</td></tr>`);
    $('#bulkPostTableFoot').empty();

    bulkPostModal.show();
    loadBulkPostPreview();
}

function loadBulkPostPreview() {
    if (!bulkPostState.mode || bulkPostState.dtrids.length === 0) {
        return;
    }

    const isLate = bulkPostState.mode === 'late';
    const requestId = ++bulkPostState.previewRequestId;
    const f = getFilters();
    bulkPostState.loading = true;
    bulkPostState.payload = null;
    $('#btnSubmitBulkPost').prop('disabled', true);
    $('#bulkPostTableBody').html(`<tr><td colspan="${isLate ? 7 : 5}" class="text-center text-muted py-4">Loading...</td></tr>`);

    request({
        method: 'GET',
        url: isLate ? ROUTES.bulkLatePostForm : ROUTES.bulkOtPostForm,
        data: Object.assign({}, f, {
            dtrids: JSON.stringify(bulkPostState.dtrids),
            normalize_ot_grace: isLate ? undefined : (bulkPostState.normalizeOvertime ? 1 : 0)
        }),
        success: function (res) {
            if (requestId !== bulkPostState.previewRequestId) {
                return;
            }

            bulkPostState.loading = false;
            bulkPostState.payload = res.data || { rows: [] };
            fillBulkPostModal(bulkPostState.payload);
        },
        error: function (xhr) {
            if (requestId !== bulkPostState.previewRequestId) {
                return;
            }

            bulkPostState.loading = false;
            const message = xhr?.responseJSON?.message || xhr?.statusText || `Unable to load bulk ${isLate ? 'late' : 'OT'} posting.`;
            $('#bulkPostTableBody').html(`<tr><td colspan="${isLate ? 7 : 5}" class="text-center text-danger py-4">${escapeHtml(message)}</td></tr>`);
            $('#bulkPostTableFoot').empty();
            $('#bulkPostGrandTotal').text('0.00');
            $('#btnSubmitBulkPost').prop('disabled', true);
            Swal.fire('Error', message, 'error');
        }
    });
}

function fillBulkPostModal(data) {
    const rows = data.rows || [];
    const isLate = bulkPostState.mode === 'late';
    const colCount = isLate ? 7 : 5;

    if (!isLate) {
        bulkPostState.undertimeGraceMinutes = Math.max(0, Math.min(120, Number(data.undertime_grace_minutes ?? bulkPostState.undertimeGraceMinutes) || 0));
        $('#bulkNormalizeOtPosting').prop('checked', bulkPostState.normalizeOvertime);
        $('#bulkOtNormalizationGrace').text(String(bulkPostState.undertimeGraceMinutes));
        $('#bulkOtNormalizationExample').text(otNormalizationExample(bulkPostState.undertimeGraceMinutes));
    }

    if (rows.length === 0) {
        $('#bulkPostTableBody').html(`<tr><td colspan="${colCount}" class="text-center text-muted py-4">No unposted records found.</td></tr>`);
        $('#bulkPostTableFoot').empty();
        $('#bulkPostGrandTotal').text('0.00');
        $('#btnSubmitBulkPost').prop('disabled', true);
        return;
    }

    const bodyHtml = rows.map(function (row, idx) {
        if (isLate) {
            return `<tr>
                <td>${row.no ?? (idx + 1)}</td>
                <td>${escapeHtml(row.employee_name || '')}</td>
                <td class="text-end">${escapeHtml(row.late || '0')}</td>
                <td class="text-end">${escapeHtml(row.days ?? 0)}</td>
                <td class="text-end">${escapeHtml(row.hours ?? 0)}</td>
                <td class="text-end">${escapeHtml(row.minutes ?? 0)}</td>
                <td class="text-end">${escapeHtml(row.total_text || '0.00')}</td>
            </tr>`;
        }

        return `<tr>
            <td>${row.no ?? (idx + 1)}</td>
            <td>${escapeHtml(row.employee_name || '')}</td>
            <td class="text-end">${escapeHtml(row.row_count ?? 0)}</td>
            <td class="text-end">${escapeHtml(row.hours ?? '0.00')}</td>
            <td class="text-end">${escapeHtml(row.total_text || '0.00')}</td>
        </tr>`;
    }).join('');

    $('#bulkPostTableBody').html(bodyHtml);
    $('#bulkPostTableFoot').html(`<tr>
        <th colspan="${colCount - 1}" class="text-end">Total</th>
        <th class="text-end">${escapeHtml(data.grand_total_text || '0.00')}</th>
    </tr>`);
    $('#bulkPostGrandTotal').text(data.grand_total_text || '0.00');
    $('#btnSubmitBulkPost').prop('disabled', false);

    if (!isLate && data.default_benefit_id) {
        $('#bulkOtBenefitType').val(String(data.default_benefit_id)).trigger('change.select2');
    }
}

function submitBulkPost() {
    if (!bulkPostState.mode || bulkPostState.dtrids.length === 0) {
        return;
    }

    const isLate = bulkPostState.mode === 'late';

    if (isLate && !PERMISSIONS.postLate) {
        return;
    }

    if (!isLate && !PERMISSIONS.postOt) {
        return;
    }

    if (isLate && !$('#bulkLateDeductionType').val()) {
        Swal.fire('Validation', 'Please select a deduction type.', 'warning');
        return;
    }

    if (!isLate && !$('#bulkOtBenefitType').val()) {
        Swal.fire('Validation', 'Please select a benefit type.', 'warning');
        return;
    }

    if (bulkPostState.loading || !bulkPostState.payload) {
        Swal.fire('Please wait', 'The bulk posting preview is still loading.', 'info');
        return;
    }

    const f = getFilters();
    $('#btnSubmitBulkPost').prop('disabled', true);

    request({
        method: 'POST',
        url: isLate ? ROUTES.bulkLatePostSalary : ROUTES.bulkOtPostSave,
        data: {
            _token: CSRF,
            dtrids: JSON.stringify(bulkPostState.dtrids),
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to,
            post_month: selectedDtrPostMonth('#bulkPostMonth'),
            post_year: $('#bulkPostYear').val(),
            post_cutoff: $('#bulkPostCutoff').val(),
            deduction_id: $('#bulkLateDeductionType').val(),
            benefit_id: $('#bulkOtBenefitType').val(),
            normalize_ot_grace: isLate ? undefined : (bulkPostState.normalizeOvertime ? 1 : 0)
        },
        success: function (res) {
            if (res.status) {
                bulkPostModal.hide();
                bulkPostState = { mode: '', dtrids: [], payload: null };
                Swal.fire({ icon: 'success', title: 'Posted!', text: res.message || 'Bulk posting complete.', timer: 1500, showConfirmButton: false });
                loadDtrRecords();
            } else {
                $('#btnSubmitBulkPost').prop('disabled', false);
                Swal.fire('Error', res.message || `Bulk ${isLate ? 'late' : 'OT'} post failed.`, 'error');
            }
        },
        error: function (xhr) {
            $('#btnSubmitBulkPost').prop('disabled', false);
            Swal.fire('Error', xhr?.responseJSON?.message || `Bulk ${isLate ? 'late' : 'OT'} post failed.`, 'error');
        }
    });
}

function submitImport() {
    if (!PERMISSIONS.import) {
        return;
    }

    const file = document.getElementById('importFile').files[0];

    if (!file) {
        Swal.fire('Validation', 'Please choose a file.', 'warning');
        return;
    }

    let fd = new FormData();
    fd.append('file', file);
    fd.append('_token', document.querySelector('input[name="_token"]').value);
    $.ajax({
        method: 'POST',
        url: ROUTES.import,
        data: fd,
        processData: false,
        contentType: false,
        xhr: function () {
            const xhr = $.ajaxSettings.xhr();
            if (xhr.upload) {
                xhr.upload.addEventListener('progress', function (event) {
                    if (event.lengthComputable) {
                        const uploadProgress = Math.round((event.loaded / event.total) * 64) + 6;
                        const uploadedPercent = Math.round((event.loaded / event.total) * 100);
                        updateDtrOperationProgress(
                            uploadProgress,
                            uploadedPercent < 100
                                ? `Uploading ${file.name} (${uploadedPercent}%)...`
                                : 'Upload complete. Reading and saving machine logs...'
                        );
                    }
                });
            }
            return xhr;
        },
        beforeSend: function () {
            startDtrOperationProgress(
                'Importing Raw Machine Logs',
                `Preparing ${file.name}...`,
                '#btnSubmitImport, #btnImportDtr, #importModal [data-bs-dismiss="modal"]'
            );
        },
        success: function (res) {
            if (res.status) {
                importModal.hide();
                loadDtrRecords();
                finishDtrOperationProgress('Import successful!', res.message || 'Import complete.');
            } else {
                failDtrOperationProgress(res.message || 'Import failed.');
            }
        },
        error: function (xhr) {
            failDtrOperationProgress(xhr?.responseJSON?.message || 'Import failed.');
        }
    });
}

function openImportModal() {
    if (!PERMISSIONS.import) {
        return;
    }

    document.getElementById('importFile').value = '';
    importModal.show();
}

function openMonthlyModal() {
    if (!PERMISSIONS.view) {
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year) {
        return;
    }

    $('#monthlyPeriodMonth').val(String(f.month)).trigger('change.select2');
    $('#monthlyPeriodYear').val(String(f.year)).trigger('change.select2');
    monthlyModal.show();
    loadMonthlyScheduleList();
}

function getMonthlySchedulePeriod() {
    return {
        month: parseInt($('#monthlyPeriodMonth').val(), 10),
        year: parseInt($('#monthlyPeriodYear').val(), 10)
    };
}

function loadMonthlyScheduleList() {
    if (!PERMISSIONS.view || !$('#monthlyPeriodMonth').val() || !$('#monthlyPeriodYear').val()) {
        return;
    }

    const period = getMonthlySchedulePeriod();

    request({
        method: 'GET',
        url: ROUTES.monthlyList,
        data: period,
        success: function (res) {
            const list = res.data?.list || [];

            const rows = list.map(function (r, idx) {
                const statusClass = r.status === 'Active'
                    ? 'bg-success'
                    : (r.status === 'Weekly Fallback' ? 'bg-secondary' : 'bg-warning text-dark');
                let actions = '<span class="text-muted small">No Access</span>';
                if (PERMISSIONS.evaluate) {
                    if (!r.configured) {
                        actions = '<span class="text-muted small">Save schedule first</span>';
                    } else {
                        actions = `
                            <div class="d-inline-flex gap-2">
                                <button type="button" class="btn btn-warning btn-sm" onclick="evaluateMonthlyOne('${escapeJs(r.employee_id)}', '${escapeJs(r.employee_name)}')">
                                    <i class="bi bi-play-fill"></i> Evaluate
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="revertMonthlyOne('${escapeJs(r.employee_id)}', '${escapeJs(r.employee_name)}')" ${r.is_active ? '' : 'disabled'}>
                                    <i class="bi bi-arrow-counterclockwise"></i> Revert
                                </button>
                            </div>`;
                    }
                }

                return [
                    r.no ?? (idx + 1),
                    escapeHtml(r.employee_name || ''),
                    `<span class="badge ${statusClass}">${escapeHtml(r.status || 'Draft')}</span>`,
                    `<div class="text-end">${actions}</div>`
                ];
            });

            monthlyTable.clear().rows.add(rows).draw(false);
            monthlyTable.columns.adjust().draw(false);
        },
        error: function (xhr) {
            monthlyTable.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load monthly schedule list.', 'error');
        }
    });
}

function hasOtDuration(value) {
    const raw = String(value ?? '').trim().toLowerCase();

    if (!raw || raw === '0' || raw === '0h' || raw === '0h 0m' || raw === '0:00:00') {
        return false;
    }

    const numbers = raw.match(/\d+(?:\.\d+)?/g) || [];
    return numbers.some(function (number) {
        return Number(number) > 0;
    });
}

function displayEvaluatedOtTime(value, row) {
    const text = value == null ? '' : String(value).trim();

    // TIME values use 00:00:00 for midnight. For an overnight OT span,
    // show midnight as 24:00:00 so the boundary is unambiguous to users.
    if (/^00:00(?::00)?$/.test(text) && hasOtDuration(row?.otdtr)) {
        return '24:00:00';
    }

    return value ?? '';
}

function openDtrAll(dtrid, name) {
    if (!PERMISSIONS.view) {
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year || !f.cutoff) {
        return;
    }

    $('#dtrAllTitle').text(`${name} (${dtrid})`);
    dtrAllModal.show();

    request({
        method: 'GET',
        url: ROUTES.dtrAll,
        data: Object.assign({ dtrid: dtrid }, f),
        success: function (res) {
            const list = res.data?.list || [];

            let lastDate = '';
            const rows = list.map(function (r) {
                const currentDate = r.dtrdate ? String(r.dtrdate).trim() : '';
                let displayDate = currentDate;

                if (currentDate !== '' && currentDate === lastDate) {
                    displayDate = '';
                } else if (currentDate !== '') {
                    lastDate = currentDate;
                }

                const lateMinutes = Number(r.late_minutes || 0);
                const leaveAllocated = Number(r.leave_allocated_minutes || 0);
                const salaryAllocated = Number(r.salary_allocated_minutes || 0);
                const remaining = Number(r.remaining_unallocated_minutes || 0);
                const allocationStatus = String(r.allocation_status || (lateMinutes > 0 ? 'unposted' : 'no_late'));
                const isMissingDtr = allocationStatus === 'missing_dtr';
                const leaveBreakdown = Array.isArray(r.leave_allocation_breakdown) ? r.leave_allocation_breakdown : [];
                const bucketSummary = leaveBreakdown.reduce(function (map, item) {
                    const bucket = String(item.bucket || '').toUpperCase();
                    if (bucket) {
                        map[bucket] = (map[bucket] || 0) + Number(item.allocated_minutes || 0);
                    }
                    return map;
                }, {});
                const bucketText = Object.entries(bucketSummary)
                    .map(([bucket, minutes]) => `${bucket} ${minutes}`)
                    .join(' + ');
                const postedText = [
                    leaveAllocated > 0 ? `Leave: ${leaveAllocated}` : '',
                    salaryAllocated > 0 ? `Salary: ${salaryAllocated}` : ''
                ].filter(Boolean).join(' · ');
                const remainingText = lateMinutes > 0 ? `Remaining: ${remaining}` : '';
                const stateLabel = isMissingDtr
                    ? 'No Evaluated DTR'
                    : allocationStatus === 'fully_allocated'
                    ? 'Posted / Fully Allocated'
                    : allocationStatus === 'partially_posted'
                        ? 'Partially Allocated'
                        : allocationStatus === 'unposted' && lateMinutes > 0
                            ? 'Unallocated'
                            : 'No Late';
                const allocationDetail = [postedText, remainingText, bucketText].filter(Boolean).join(' · ');
                const leaveCreditAction = `<span class="dtr-allocation-state ${allocationStatus === 'fully_allocated' ? 'text-danger' : allocationStatus === 'partially_posted' ? 'text-warning' : 'text-muted'}"><strong>${escapeHtml(stateLabel)}</strong>${allocationDetail ? `<small class="d-block">${escapeHtml(allocationDetail)}</small>` : ''}</span>`;

                return [
                    escapeHtml(displayDate),
                    escapeHtml(r.amin ?? ''),
                    escapeHtml(r.amout ?? ''),
                    escapeHtml(r.pmin ?? ''),
                    escapeHtml(r.pmout ?? ''),
                    escapeHtml(displayEvaluatedOtTime(r.otin, r)),
                    escapeHtml(displayEvaluatedOtTime(r.otout, r)),
                    escapeHtml(r.olev ?? ''),
                    escapeHtml(r.cntprob ?? ''),
                    escapeHtml(r.otdtr ?? ''),
                    leaveCreditAction
                ];
            });

            dtrAllTable.clear().rows.add(rows).draw(false);
            dtrAllTable.columns.adjust().draw(false);
        },
        error: function (xhr) {
            dtrAllTable.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR detail.', 'error');
        }
    });
}

function openDtrSourcePicker(dtrid, name) {
    if (!PERMISSIONS.postLate) {
        return;
    }

    const f = getFilters();
    request({
        method: 'GET',
        url: ROUTES.leaveCreditSourceOptions,
        data: Object.assign({ dtrid: dtrid }, f),
        success: function (res) {
            const sources = res.data?.list || [];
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
                return `<button type="button" class="btn btn-outline-primary w-100 text-start mb-2 dtr-source-choice"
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

            $(document).off('click.dtrSourceChoice').on('click.dtrSourceChoice', '.dtr-source-choice', function () {
                const sourceId = $(this).data('source-id');
                Swal.close();
                openLatePostModal(dtrid, name, sourceId);
            });
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR source incidents.', 'error');
        }
    });
}

function syncLateLeavePostCoverageType() {
    const coverageType = $('#lateLeavePostCoverageType option:selected').text().trim();
    $('#lateLeaveCoverageType').text(coverageType || 'Regular Cut-Off');
}

function openLatePostModal(dtrid, name, dtrRecordId) {
    if (!PERMISSIONS.postLate) {
        return;
    }

    const f = getFilters();

    latePostState.dtrid = dtrid;
    latePostState.dtrRecordId = dtrRecordId || '';
    latePostState.employeeName = name;
    latePostState.allocationToken = window.crypto?.randomUUID?.() || `dtr-${Date.now()}-${Math.random().toString(16).slice(2)}`;
    latePostState.payload = null;

    $('#latePostEmployeeName').text(name);
    const defaultPostingPeriod = defaultDtrPostingPeriod();
    $('#lateSalaryPostMonth').val(defaultPostingPeriod.month).trigger('change.select2');
    $('#lateSalaryPostYear').val(defaultPostingPeriod.year).trigger('change.select2');
    const defaultPostCutoff = ['1', '2', '3'].includes(String(f.cutoff)) ? String(f.cutoff) : '1';
    $('#lateSalaryPostSchedule').val(dtrPostScheduleTypeForPeriod(defaultPostCutoff)).trigger('change.select2');
    syncDtrPostPeriodOptions('#lateSalaryPostSchedule', '#lateSalaryPostCutoff', defaultPostCutoff);
    $('#lateSalaryPostCutoff').val(['1', '2', '3'].includes(String(f.cutoff)) ? String(f.cutoff) : '1');
    $('#lateLeavePostMonth').val(defaultPostingPeriod.month).trigger('change.select2');
    $('#lateLeavePostYear').val(defaultPostingPeriod.year).trigger('change.select2');
    const defaultLeavePostCutoff = ['1', '2', '3'].includes(String(f.cutoff)) ? String(f.cutoff) : '1';
    $('#lateLeavePostCoverageType').val(dtrPostScheduleTypeForPeriod(defaultLeavePostCutoff)).trigger('change.select2');
    syncDtrPostPeriodOptions('#lateLeavePostCoverageType', '#lateLeavePostCutoff', defaultLeavePostCutoff);
    $('#lateLeavePostCutoff').val(defaultLeavePostCutoff).trigger('change.select2');
    syncLateLeavePostCoverageType();
    // The row + action is the salary-post shortcut. Reset the modal tab every
    // time it opens so a previous Leave Credit selection cannot carry over.
    const salaryTab = document.getElementById('late-salary-tab');
    if (salaryTab && window.bootstrap?.Tab) {
        window.bootstrap.Tab.getOrCreateInstance(salaryTab).show();
    }
    $('#btnSubmitLateSalaryPost').removeClass('d-none');
    $('#btnSubmitLateLeavePost').addClass('d-none');
    $('#lateLeaveBucket').val('');
    toggleLateLeavePostingMode();

    latePostModal.show();

    request({
        method: 'GET',
        url: ROUTES.latePostForm,
        data: Object.assign({ dtrid: dtrid, dtr_record_id: dtrRecordId || '' }, f),
        success: function (res) {
            latePostState.payload = res.data || null;
            fillLatePostModal(res.data || {});
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load late post form.', 'error');
        }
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

function fillLatePostModal(data) {
    const salary = data.salary || {};
    const leave = data.leave || {};
    const leaveCredit = data.leave_credit || {};
    latePostState.dtrRecordId = data.leave_credit?.source_record_id || latePostState.dtrRecordId || '';
    $('#lateSalaryLateDays').text(salary.days?.late ?? 0);
    $('#lateSalaryEqDays').text(salary.days?.equivalent ?? 0);
    $('#lateSalaryPostDays').val(salary.days?.late ?? 0);
    $('#lateSalaryRateDays').val(salary.days?.rate ?? 0);
    $('#lateSalaryTotalDays').text(formatMoney(salary.days?.total ?? 0));

    $('#lateSalaryLateHours').text(salary.hours?.late ?? 0);
    $('#lateSalaryEqHours').text(salary.hours?.equivalent ?? 0);
    $('#lateSalaryPostHours').val(salary.hours?.late ?? 0);
    $('#lateSalaryRateHours').val(salary.hours?.rate ?? 0);
    $('#lateSalaryTotalHours').text(formatMoney(salary.hours?.total ?? 0));

    $('#lateSalaryLateMinutes').text(salary.minutes?.late ?? 0);
    $('#lateSalaryEqMinutes').text(salary.minutes?.equivalent ?? 0);
    $('#lateSalaryPostMinutes').val(salary.minutes?.late ?? 0);
    $('#lateSalaryRateMinutes').val(Number(salary.minutes?.rate ?? 0).toFixed(4));
    $('#lateSalaryTotalMinutes').text(formatMoney(salary.minutes?.total ?? 0));
    $('#lateSalaryGrandTotal').text(formatMoney(salary.grand_total ?? 0));

    const sourceMinutes = Math.max(0, Math.floor(Number(leaveCredit.source_late_minutes ?? data.raw_acc_minutes ?? 0)));
    const breakdown = Array.isArray(leaveCredit.source_breakdown) ? leaveCredit.source_breakdown : [];
    const totalEligible = Number(leaveCredit.total_eligible_minutes ?? sourceMinutes);
    const remainingUnallocated = Number(leaveCredit.remaining_unallocated_minutes ?? sourceMinutes);
    $('#lateLeaveTotalEligibleMinutes').text(totalEligible);
    $('#lateLeaveMinutesToPost').val(remainingUnallocated > 0 ? remainingUnallocated : '');
    $('#lateLeaveRemainingSalaryMinutes').text(remainingUnallocated);
    $('#lateLeaveBaseDateFrame').text(`${leaveCredit.base_date_from || '—'} – ${leaveCredit.base_date_to || '—'}`);
    renderLateLeaveSourceBreakdown(breakdown);

    const silAware = Boolean(leaveCredit.is_sil_aware);
    lateLeaveCreditState = {
        configured: Boolean(leaveCredit.dtr_leave_credit_conversion_configured),
        enabled: Boolean(leaveCredit.dtr_leave_credit_conversion_enabled),
        bucket: String(leaveCredit.dtr_leave_credit_conversion_bucket || '').toLowerCase(),
        eligibleBuckets: Array.isArray(leaveCredit.dtr_leave_credit_conversion_eligible_buckets)
            ? leaveCredit.dtr_leave_credit_conversion_eligible_buckets.map(bucket => String(bucket).toLowerCase())
            : [],
        scheduledMinutes: leaveCredit.scheduled_workday_minutes ?? null,
        sourceMinutes,
        totalEligibleMinutes: totalEligible,
        salaryRemainingMinutes: remainingUnallocated,
        breakdown,
        available: {
            vl: Number(leaveCredit.available_vl ?? 0),
            sl: Number(leaveCredit.available_sl ?? 0),
            sil: Number(leaveCredit.available_sil ?? 0)
        },
        availableTotal: Number(leaveCredit.available_total ?? leaveCredit.dtr_available_total ?? 0),
        remaining: {
            vl: Number(leaveCredit.remaining_vl ?? 0),
            sl: Number(leaveCredit.remaining_sl ?? 0),
            sil: Number(leaveCredit.remaining_sil ?? 0)
        }
    };
    if (lateLeaveCreditState.eligibleBuckets.length === 0 && lateLeaveCreditState.bucket) {
        lateLeaveCreditState.eligibleBuckets = [lateLeaveCreditState.bucket];
    }
    $('#lateLeaveBucket option').each(function () {
        const optionBucket = String($(this).val()).toLowerCase();
        $(this).prop('disabled', (!silAware && optionBucket === 'sil')
            || (lateLeaveCreditState.enabled && !lateLeaveCreditState.eligibleBuckets.includes(optionBucket)));
    });
    if (lateLeaveCreditState.enabled && lateLeaveCreditState.eligibleBuckets.length > 0
        && !lateLeaveCreditState.eligibleBuckets.includes(String($('#lateLeaveBucket').val()).toLowerCase())) {
        $('#lateLeaveBucket').val(lateLeaveCreditState.eligibleBuckets[0]);
    }
    toggleLateLeavePostingMode();
    renderLateLeavePreview(leaveCredit.preview || null);
    updateLateLeaveCreditPreview();

    computeLateSalaryTotals();
}

function computeLateSalaryTotals() {
    const postDays = parseFloat($('#lateSalaryPostDays').val() || 0);
    const postHours = parseFloat($('#lateSalaryPostHours').val() || 0);
    const postMinutes = parseFloat($('#lateSalaryPostMinutes').val() || 0);

    const dayRate = parseFloat($('#lateSalaryRateDays').val() || 0);
    const hourRate = parseFloat($('#lateSalaryRateHours').val() || 0);
    const minuteRate = parseFloat($('#lateSalaryRateMinutes').val() || 0);

    const totalDays = postDays * dayRate;
    const totalHours = postHours * hourRate;
    const totalMinutes = postMinutes * minuteRate;

    $('#lateSalaryTotalDays').text(formatMoney(totalDays));
    $('#lateSalaryTotalHours').text(formatMoney(totalHours));
    $('#lateSalaryTotalMinutes').text(formatMoney(totalMinutes));
    $('#lateSalaryGrandTotal').text(formatMoney(totalDays + totalHours + totalMinutes));
}

function syncLateLeaveBucketCards() {
    const selectedBucket = String($('#lateLeaveBucket').val() || 'vl').toLowerCase();
    const eligibleBuckets = lateLeaveCreditState.eligibleBuckets || [];
    const silAware = Boolean($('#lateLeaveCreditSilBalance').is(':visible'));

    $('.late-leave-bucket-card').each(function () {
        const bucket = String($(this).data('bucket') || '').toLowerCase();
        const disabled = !lateLeaveCreditState.enabled
            || (bucket === 'sil' && !silAware)
            || (lateLeaveCreditState.enabled && eligibleBuckets.length === 0)
            || (lateLeaveCreditState.enabled && eligibleBuckets.length > 0 && !eligibleBuckets.includes(bucket));
        const active = !disabled && bucket === selectedBucket;
        $(this)
            .prop('disabled', disabled)
            .toggleClass('is-active', active)
            .attr('aria-pressed', active ? 'true' : 'false');
    });

    $('#lateLeaveSelectedBucketLabel').text('Pooled Leave Credit');
    $('#lateLeaveSelectedBucketCode').text('POOL');
    $('#lateLeaveBucketHint').text(lateLeaveCreditState.enabled
        ? 'Eligible leave-credit sources are allocated automatically; no source selection is required.'
        : 'Leave Credit conversion is not enabled for this employee policy.');
    $('.late-leave-bucket-card').addClass('d-none');
}

function toggleLateLeavePostingMode() {
    const leaveCredit = Boolean(lateLeaveCreditState.enabled && lateLeaveCreditState.eligibleBuckets.length > 0);
    $('#lateLeaveBucketWrap').toggleClass('d-none', !leaveCredit);
    $('#lateLeaveMinutesWrap, #lateLeaveModeHelp').toggleClass('d-none', !leaveCredit);
    $('#lateLeaveMinutesToPost').prop('disabled', !leaveCredit);
    syncLateLeaveBucketCards();
    if (latePostState.payload) {
        updateLateLeaveCreditPreview();
    }
}

function renderLateLeavePreview(preview) {
    const data = preview || {};
    const available = Number(data.total_available_leave_credit ?? data.available_units ?? 0);
    const requested = Number(data.requested_minutes || 0);
    const units = Number(data.leave_credit_to_use ?? data.credit_units_to_use ?? 0);
    const remaining = Number(data.remaining_after_posting ?? data.remaining_units_after_posting ?? 0);
    const uncovered = Number(data.uncovered_minutes || 0);
    const conversionReady = Boolean(lateLeaveCreditState.enabled && lateLeaveCreditState.eligibleBuckets.length > 0);

    $('#lateLeaveAvailableBefore').text(available.toFixed(3));
    $('#lateLeaveMinutesPreview').text(Math.max(0, Math.round(requested)));
    $('#lateLeaveCreditToUse').text(units.toFixed(3));
    $('#lateLeaveRemainingAfter').text(Math.max(0, remaining).toFixed(3));
    $('#lateLeaveUncoveredMinutes').text(Math.max(0, Math.round(uncovered)));
    $('#lateLeaveRemainingSalaryMinutes').text(Math.max(0, Number(lateLeaveCreditState.salaryRemainingMinutes || 0) - Number(data.coverable_minutes || 0)));

    const warning = String(data.message || (uncovered > 0 ? 'Available Leave Credit is insufficient. Posting the whole conversion is not allowed.' : '')).trim();
    $('#lateLeavePreviewWarning').toggleClass('d-none', warning === '').text(warning);
    $('#lateLeaveModeHelp .form-text').text(!conversionReady
        ? 'Leave Credit conversion is not enabled for this employee policy. Review the leave-credit policy settings before posting.'
        : 'The preview uses server-verified balances. Posting checks the balance again before saving.');
    $('#btnSubmitLateLeavePost').prop('disabled', !conversionReady || !Boolean(data.can_post));
}

function updateLateLeaveCreditPreview() {
    if (lateLeavePreviewTimer) {
        clearTimeout(lateLeavePreviewTimer);
    }
    lateLeavePreviewTimer = setTimeout(requestLateLeaveCreditPreview, 150);
}

function requestLateLeaveCreditPreview() {
    const sequence = ++lateLeavePreviewSequence;
    if (lateLeavePreviewRequest && typeof lateLeavePreviewRequest.abort === 'function') {
        lateLeavePreviewRequest.abort();
    }

    const requested = Math.max(0, Math.floor(Number($('#lateLeaveMinutesToPost').val() || 0)));
    const f = getFilters();
    lateLeavePreviewRequest = request({
        method: 'GET',
        url: ROUTES.latePostForm,
        data: Object.assign({
            dtrid: latePostState.dtrid,
            dtr_record_id: latePostState.dtrRecordId || '',
            preview_minutes: requested,
            post_month: selectedDtrPostMonth('#lateLeavePostMonth'),
            post_year: $('#lateLeavePostYear').val(),
            post_cutoff: $('#lateLeavePostCutoff').val()
        }, f),
        success: function (res) {
            if (sequence !== lateLeavePreviewSequence) {
                return;
            }
            const data = res.data || {};
            const preview = data.leave_credit?.preview || null;
            if (preview) {
                lateLeaveCreditState.salaryRemainingMinutes = Number(data.leave_credit?.remaining_unallocated_minutes || lateLeaveCreditState.salaryRemainingMinutes || 0);
                renderLateLeavePreview(preview);
            }
        },
        error: function (xhr, status) {
            if (status === 'abort' || sequence !== lateLeavePreviewSequence) {
                return;
            }
            renderLateLeavePreview({
                requested_minutes: requested,
                available_units: 0,
                credit_units_to_use: 0,
                remaining_units_after_posting: 0,
                uncovered_minutes: requested,
                can_post: false,
                message: xhr?.responseJSON?.message || 'Unable to load the authoritative Leave Credit preview.'
            });
        }
    });
}

function submitLateSalaryPost() {
    if (!PERMISSIONS.postLate) {
        return;
    }

    const f = getFilters();

    request({
        method: 'POST',
        url: ROUTES.latePostSalary,
        data: {
            _token: CSRF,
            dtrid: latePostState.dtrid,
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to,
            allocation_mode: 'aggregate',
            posting_token: latePostState.allocationToken,
            post_month: selectedDtrPostMonth('#lateSalaryPostMonth'),
            post_year: $('#lateSalaryPostYear').val(),
            post_cutoff: $('#lateSalaryPostCutoff').val(),
            deduction_id: $('#lateSalaryDeductionType').val(),
            post_days: $('#lateSalaryPostDays').val(),
            post_hours: $('#lateSalaryPostHours').val(),
            post_minutes: $('#lateSalaryPostMinutes').val(),
            salary_day: $('#lateSalaryRateDays').val(),
            salary_hour: $('#lateSalaryRateHours').val(),
            salary_minute: $('#lateSalaryRateMinutes').val()
        },
        success: function (res) {
            if (res.status) {
                latePostModal.hide();
                Swal.fire({ icon: 'success', title: 'Posted!', timer: 1200, showConfirmButton: false });
                loadDtrRecords();
            } else {
                Swal.fire('Error', res.message || 'Late salary post failed.', 'error');
            }
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Late salary post failed.', 'error');
        }
    });
}

function submitLateLeavePost() {
    if (!PERMISSIONS.postLate) {
        return;
    }

    const f = getFilters();

    request({
        method: 'POST',
        url: ROUTES.latePostLeave,
        data: {
            _token: CSRF,
            dtrid: latePostState.dtrid,
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to,
            dtr_record_id: '',
            post_month: selectedDtrPostMonth('#lateLeavePostMonth'),
            post_year: $('#lateLeavePostYear').val(),
            post_cutoff: $('#lateLeavePostCutoff').val(),
            posting_mode: 'leave_credit',
            allocation_mode: 'aggregate',
            leave_credit_minutes: $('#lateLeaveMinutesToPost').val() || 0,
            posting_token: latePostState.allocationToken,
            bucket: ''
        },
        success: function (res) {
            if (res.status) {
                latePostModal.hide();
                Swal.fire({ icon: 'success', title: 'Posted!', timer: 1200, showConfirmButton: false });
                loadDtrRecords();
            } else {
                Swal.fire('Error', res.message || 'Late leave post failed.', 'error');
            }
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Late leave post failed.', 'error');
        }
    });
}

function openOtPostModal(dtrid, name) {
    if (!PERMISSIONS.postOt) {
        return;
    }

    const f = getFilters();

    otPostState.dtrid = dtrid;
    otPostState.employeeName = name;
    otPostState.payload = null;
    otPostState.undertimeGraceMinutes = 0;
    otPostState.normalizeOvertime = loadOtNormalizationPreference();
    $('#normalizeOtPosting').prop('checked', otPostState.normalizeOvertime);
    $('#otNormalizationGrace').text('0');
    $('#otNormalizationExample').text(otNormalizationExample(0));

    $('#otPostEmployeeName').text(name);
    if (window.bootstrap?.Tab) {
        bootstrap.Tab.getOrCreateInstance(document.getElementById('otToPostTab')).show();
    }
    $('#otPostControls').removeClass('d-none');
    $('#btnSubmitOtPost, #btnCancelOtPost').removeClass('d-none');
    $('#otPostedTableBody').html('<tr><td colspan="6" class="text-center text-muted py-4">Select the Posted tab to load records.</td></tr>');
    const defaultPostingPeriod = defaultDtrPostingPeriod();
    $('#otPostMonth').val(defaultPostingPeriod.month).trigger('change.select2');
    $('#otPostYear').val(defaultPostingPeriod.year).trigger('change.select2');
    const defaultPostCutoff = ['1', '2', '3'].includes(String(f.cutoff)) ? String(f.cutoff) : '1';
    $('#otPostSchedule').val(dtrPostScheduleTypeForPeriod(defaultPostCutoff)).trigger('change.select2');
    syncDtrPostPeriodOptions('#otPostSchedule', '#otPostCutoff', defaultPostCutoff);

    otPostModal.show();

    loadOtPostForm();
}

function loadOtPostForm() {
    const f = getFilters();

    request({
        method: 'GET',
        url: ROUTES.otPostForm,
        data: Object.assign({ dtrid: otPostState.dtrid }, f),
        success: function (res) {
            otPostState.payload = res.data || null;
            fillOtPostModal(res.data || {});
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load OT post form.', 'error');
        }
    });
}

function fillOtPostModal(data) {
    const rows = data.rows || [];
    otPostState.undertimeGraceMinutes = Math.max(0, Math.min(120, Number(data.undertime_grace_minutes || 0)));
    $('#otNormalizationGrace').text(String(otPostState.undertimeGraceMinutes));
    $('#otNormalizationExample').text(otNormalizationExample(otPostState.undertimeGraceMinutes));

    const tableRows = rows.map(function (r, idx) {
        r.selected = r.posted ? false : r.selected !== false;
        const selectedBenefitId = r.benefit_id
            ?? (r.allow_default_benefit === false ? '' : (data.default_benefit_id ?? ''));
        if (!r.benefit_id && selectedBenefitId) {
            r.benefit_id = parseInt(selectedBenefitId, 10);
        }
        const selectedBenefit = otBenefitOptions.find(function (option) {
            return String(option.id) === String(selectedBenefitId);
        });
        if (r.holiday_rate_applied && r.holiday_rate_percent !== null && r.holiday_rate_percent !== undefined) {
            r.rate_percent = Number(r.holiday_rate_percent);
            recalculateOtRow(r);
        } else if (selectedBenefit && selectedBenefit.rate_percent !== null) {
            r.rate_percent = selectedBenefit.rate_percent;
            recalculateOtRow(r);
        }
        applyOtPostingNormalization(r);
        const benefitOptions = ['<option value="">Select Benefit</option>'].concat(
            otBenefitOptions.map(function (option) {
                const selected = String(option.id) === String(selectedBenefitId) ? ' selected' : '';
                return `<option value="${escapeHtml(option.id)}"${selected}>${escapeHtml(option.label)}</option>`;
            })
        ).join('');

        return [
            r.posted
                ? '<span class="badge bg-success-subtle text-success">Posted</span>'
                : `<input type="checkbox" class="form-check-input" ${r.selected ? 'checked' : ''} onchange="toggleOtRow(${idx}, this.checked)" aria-label="Post OT row ${idx + 1}">`,
            r.no ?? (idx + 1),
            escapeHtml(String(r.date ?? '').slice(0, 10)),
            escapeHtml(formatOtTimeRange(r.time_from, r.time_to)),
            `<input type="number" min="0" step="0.01" class="form-control form-control-sm text-end" value="${escapeHtml(r.hours ?? 0)}" onchange="updateOtRow(${idx}, this.value)"${r.posted || otPostState.normalizeOvertime ? ' disabled' : ''}><small class="text-muted d-block text-center">${escapeHtml(r.duration_text || formatOtDuration(r.minutes))}${r.normalized_from_text ? ` <span class="text-primary">(from ${escapeHtml(r.normalized_from_text)})</span>` : ''}</small>`,
            escapeHtml(r.rate_percent_text ?? '130.00'),
            escapeHtml(r.rate_per_hour_text ?? '0.00'),
            `<select class="form-select form-select-sm ot-row-benefit" data-row-index="${idx}"${r.posted ? ' disabled' : ''}>${benefitOptions}</select>`,
            escapeHtml(r.total_text ?? '0.00')
        ];
    });

    otPostTable.clear().rows.add(tableRows).draw(false);
    initOtBenefitSelect2();
    refreshOtPostTotals(false);

}

function initOtBenefitSelect2() {
    if (!$.fn.select2) {
        return;
    }

    $('#otPostTable select.ot-row-benefit').each(function () {
        const $select = $(this);
        if (!$select.hasClass('select2-hidden-accessible')) {
            $select.select2({
                width: 'resolve',
                dropdownParent: $('#otPostModal')
            });
        }
        $select.off('change.otBenefit').on('change.otBenefit', function () {
            updateOtRowBenefit(Number($select.data('row-index')), $select.val());
        });
    });
}

function formatOtTimeRange(from, to) {
    const start = String(from || '').slice(0, 5);
    let end = String(to || '').slice(0, 5);
    if (end === '00:00' && start) {
        end = '24:00';
    }
    return start && end ? `${start} - ${end}` : 'Not available';
}

function formatOtDuration(minutes) {
    const totalMinutes = Math.max(0, Math.round(Number(minutes || 0)));
    return `${Math.floor(totalMinutes / 60)}:${String(totalMinutes % 60).padStart(2, '0')}`;
}

function normalizeOtMinutes(minutes, graceMinutes) {
    const totalMinutes = Math.max(0, Math.round(Number(minutes || 0)));
    const remainder = totalMinutes % 30;
    if (remainder === 0) {
        return totalMinutes;
    }

    const minutesToNextBlock = 30 - remainder;
    return minutesToNextBlock <= Math.max(0, Number(graceMinutes || 0))
        ? totalMinutes + minutesToNextBlock
        : totalMinutes - remainder;
}

function otNormalizationExample(graceMinutes) {
    const grace = Math.max(0, Math.min(120, Number(graceMinutes || 0)));
    if (grace === 0) {
        return 'Example: 1:29 → 1:00; exact half-hours stay unchanged.';
    }
    if (grace >= 29) {
        return 'Example: 1:01 → 1:30; exact half-hours stay unchanged.';
    }

    const downMinute = 29 - grace;
    const upMinute = 30 - grace;
    return `Example: 1:${String(downMinute).padStart(2, '0')} → 1:00, 1:${String(upMinute).padStart(2, '0')} → 1:30.`;
}

function otRowMinutes(row) {
    if (row.minutes !== undefined && row.minutes !== null && row.minutes !== '') {
        return Math.max(0, Math.round(Number(row.minutes) || 0));
    }
    return Math.max(0, Math.round((parseFloat(row.hours || 0) || 0) * 60));
}

function applyOtPostingNormalization(row) {
    if (row.posted) {
        return;
    }

    if (otPostState.normalizeOvertime) {
        if (row._otNormalizationSourceMinutes === undefined) {
            row._otNormalizationSourceMinutes = otRowMinutes(row);
        }
        const sourceMinutes = row._otNormalizationSourceMinutes;
        row.normalized_from_text = formatOtDuration(sourceMinutes);
        row.minutes = normalizeOtMinutes(sourceMinutes, otPostState.undertimeGraceMinutes);
    } else if (row._otNormalizationSourceMinutes !== undefined) {
        row.minutes = row._otNormalizationSourceMinutes;
        delete row._otNormalizationSourceMinutes;
        delete row.normalized_from_text;
    } else {
        return;
    }

    row.hours = (otRowMinutes(row) / 60).toFixed(2);
    row.duration_text = formatOtDuration(row.minutes);
    recalculateOtRow(row);
}

function setOtPostingNormalization(enabled) {
    otPostState.normalizeOvertime = Boolean(enabled);
    saveOtNormalizationPreference(otPostState.normalizeOvertime);
    const rows = otPostState.payload?.rows || [];

    rows.forEach(applyOtPostingNormalization);
    fillOtPostModal(otPostState.payload || {});
}

function loadOtNormalizationPreference() {
    try {
        return window.localStorage.getItem(OT_NORMALIZATION_STATE_KEY) === '1';
    } catch (error) {
        return false;
    }
}

function saveOtNormalizationPreference(enabled) {
    try {
        window.localStorage.setItem(OT_NORMALIZATION_STATE_KEY, enabled ? '1' : '0');
    } catch (error) {
        // Keep the current page usable when browser storage is unavailable.
    }
}

function recalculateOtRow(row) {
    const hasMinutes = row.minutes !== undefined && row.minutes !== null && row.minutes !== '';
    const hours = hasMinutes ? Number(row.minutes) / 60 : parseFloat(row.hours || 0);
    const ratePercent = parseFloat(row.rate_percent || 0);
    row.total = hours * parseFloat(row.rate_per_hour || 0) * (ratePercent / 100);
    row.total_text = formatMoney(row.total);
    row.rate_percent_text = Number(ratePercent || 0).toFixed(2);
    return row;
}

function refreshOtPostTotals(redraw) {
    const rows = otPostState.payload?.rows || [];
    const total = rows.reduce(function (sum, row) {
        return row.selected !== false ? sum + parseFloat(row.total || 0) : sum;
    }, 0);
    if (otPostState.payload) {
        otPostState.payload.grand_total = total;
        otPostState.payload.grand_total_text = formatMoney(total);
    }
    $('#otPostGrandTotal').text(formatMoney(total));
    $('#otPostSummaryAmount').text(formatMoney(total));
    if (redraw) {
        fillOtPostModal(otPostState.payload || {});
    }
}

function toggleOtRow(index, selected) {
    if (!otPostState.payload?.rows?.[index]) {
        return;
    }
    if (otPostState.payload.rows[index].posted) {
        return;
    }
    otPostState.payload.rows[index].selected = Boolean(selected);
    refreshOtPostTotals(false);
}

function updateOtRowBenefit(index, benefitId) {
    if (!PERMISSIONS.postOt) {
        return;
    }

    if (!otPostState.payload || !otPostState.payload.rows || !otPostState.payload.rows[index]) {
        return;
    }

    const row = otPostState.payload.rows[index];
    const selectedBenefit = otBenefitOptions.find(function (option) {
        return String(option.id) === String(benefitId);
    });
    if (row.posted) {
        return;
    }
    row.benefit_id = benefitId ? parseInt(benefitId, 10) : null;
    if (row.holiday_rate_applied && row.holiday_rate_percent !== null && row.holiday_rate_percent !== undefined) {
        row.rate_percent = Number(row.holiday_rate_percent);
    } else if (selectedBenefit && selectedBenefit.rate_percent !== null) {
        row.rate_percent = selectedBenefit.rate_percent;
    }
    recalculateOtRow(row);
    otPostState.payload.rows[index] = row;
    // Rebuild the row immediately so the selected benefit and posting total
    // stay in sync without requiring a second click or modal refresh.
    refreshOtPostTotals(true);
}

function updateOtRow(index, hoursValue) {
    if (!PERMISSIONS.postOt || otPostState.normalizeOvertime) {
        return;
    }

    if (!otPostState.payload || !otPostState.payload.rows || !otPostState.payload.rows[index]) {
        return;
    }

    const row = otPostState.payload.rows[index];
    const hours = parseFloat(hoursValue || 0);
    row.hours = hours;
    row.minutes = Math.round(hours * 60);
    row.duration_text = formatOtDuration(row.minutes);
    delete row._otNormalizationSourceMinutes;
    delete row.normalized_from_text;
    recalculateOtRow(row);

    otPostState.payload.rows[index] = row;
    otPostState.payload.grand_total = otPostState.payload.rows.reduce(function (sum, x) {
        return sum + parseFloat(x.total || 0);
    }, 0);
    otPostState.payload.grand_total_text = formatMoney(otPostState.payload.grand_total);

    fillOtPostModal(otPostState.payload);
}

function submitOtPost() {
    if (!PERMISSIONS.postOt) {
        return;
    }

    const f = getFilters();
    const rows = (otPostState.payload?.rows || []).filter(function (row) {
        return row.selected !== false;
    });
    if (rows.length === 0) {
        Swal.fire('Validation', 'Select at least one OT row to post.', 'warning');
        return;
    }
    const missingBenefit = rows.some(function (row) {
        return parseFloat(row.total || 0) > 0 && !row.benefit_id;
    });

    if (missingBenefit) {
        Swal.fire('Validation', 'Please select a benefit for each OT row.', 'warning');
        return;
    }

    request({
        method: 'POST',
        url: ROUTES.otPostSave,
        data: {
            _token: CSRF,
            dtrid: otPostState.dtrid,
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to,
            post_month: selectedDtrPostMonth('#otPostMonth'),
            post_year: $('#otPostYear').val(),
            post_cutoff: $('#otPostCutoff').val(),
            normalize_ot_grace: $('#normalizeOtPosting').is(':checked') ? 1 : 0,
            rows: JSON.stringify(rows)
        },
        success: function (res) {
            if (res.status) {
                otPostModal.hide();
                Swal.fire({ icon: 'success', title: 'Posted!', timer: 1200, showConfirmButton: false });
                loadDtrRecords();
            } else {
                Swal.fire('Error', res.message || 'OT post failed.', 'error');
            }
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'OT post failed.', 'error');
        }
    });
}

function loadOtPostedTab() {
    const f = getFilters();
    const from = f.base_from || 'the selected start date';
    const to = f.base_to || 'the selected end date';
    $('#otPostedCoverage').text(`Posted rows for base period ${from} to ${to}.`);
    $('#otPostedTableBody').html('<tr><td colspan="6" class="text-center text-muted py-4">Loading posted rows...</td></tr>');

    request({
        method: 'GET',
        url: ROUTES.otPostHistory,
        data: {
            dtrid: otPostState.dtrid,
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to
        },
        success: function (res) {
            const list = res.data?.list || [];
            if (list.length === 0) {
                $('#otPostedTableBody').html('<tr><td colspan="6" class="text-center text-muted py-4">No posted OT rows for this base period.</td></tr>');
                return;
            }

            $('#otPostedTableBody').html(list.map(function (r) {
                return `<tr>
                    <td>${escapeHtml(r.no ?? '')}</td>
                    <td>${escapeHtml(r.ot_date || '')}</td>
                    <td>${escapeHtml(formatOtTimeRange(r.time_from, r.time_to))}</td>
                    <td>${escapeHtml(r.benefit || '')}</td>
                    <td class="text-end">${escapeHtml(r.total || '0.00')}</td>
                    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteOtPosted('${escapeJs(r.id)}')" title="Delete posted row"><i class="fas fa-trash"></i></button></td>
                </tr>`;
            }).join(''));
        },
        error: function (xhr) {
            $('#otPostedTableBody').html('<tr><td colspan="6" class="text-center text-danger py-4">Unable to load posted OT rows.</td></tr>');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load posted OT rows.', 'error');
        }
    });
}

function cancelOtPost() {
    otPostModal.hide();
}

function printAllDtr() {
    if (!PERMISSIONS.print) {
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year || !f.cutoff) {
        return;
    }

    const printAllUrl = `${ROUTES.printAll}?branch=${encodeURIComponent(f.branch || '')}&department=${encodeURIComponent(f.department || '')}&month=${encodeURIComponent(f.month)}&year=${encodeURIComponent(f.year)}&cutoff=${encodeURIComponent(f.cutoff)}&base_from=${encodeURIComponent(f.base_from || '')}&base_to=${encodeURIComponent(f.base_to || '')}`;

    window.open(printAllUrl, '_blank');
}

function openAdjustPassword(dtrid, name) {
    if (!PERMISSIONS.adjust) {
        return;
    }

    $('#adjustDtrid').val(dtrid);
    $('#adjustEmpName').val(name);
    $('#adjustPassword').val('');
    adjustPasswordModal.show();
}

function submitAdjustPassword() {
    if (!PERMISSIONS.adjust) {
        return;
    }

    const password = $('#adjustPassword').val();

    if (!password) {
        Swal.fire('Validation', 'Please enter password.', 'warning');
        return;
    }

    request({
        method: 'POST',
        url: ROUTES.verifyAdjustPassword,
        data: {
            _token: CSRF,
            password: password
        },
        success: function (res) {
            if (res.status) {
                adjustPasswordModal.hide();
                openAdjustModal($('#adjustDtrid').val(), $('#adjustEmpName').val());
            } else {
                Swal.fire('Error', 'Password verification failed.', 'error');
            }
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Password verification failed.', 'error');
        }
    });
}

function openAdjustModal(dtrid, name) {
    if (!PERMISSIONS.adjust) {
        return;
    }

    const f = getFilters();

    $('#adjustTitle').text(`${name} (${dtrid})`);
    adjustModal.show();

    request({
        method: 'GET',
        url: ROUTES.adjustmentGrid,
        data: {
            dtrid: dtrid,
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to
        },
        success: function (res) {
            const list = res.data?.list || [];

            let lastDate = '';
            const rows = list.map(function (r) {
                if (r.is_subrow) {
                    return [
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        adjustmentInput(r, 'otin'),
                        adjustmentInput(r, 'otout')
                    ];
                }

                const currentDate = r.date ? String(r.date).trim() : '';
                let displayDate = currentDate;
                if (currentDate !== '' && currentDate === lastDate) {
                    displayDate = '';
                } else if (currentDate !== '') {
                    lastDate = currentDate;
                }

                return [
                    escapeHtml(r.day_no ?? ''),
                    escapeHtml(displayDate),
                    escapeHtml(r.weekday ?? ''),
                    adjustmentInput(r, 'amin'),
                    adjustmentInput(r, 'amout'),
                    adjustmentInput(r, 'pmin'),
                    adjustmentInput(r, 'pmout'),
                    adjustmentInput(r, 'otin'),
                    adjustmentInput(r, 'otout')
                ];
            });

            adjustTable.clear().rows.add(rows).draw(false);
            adjustTable.columns.adjust().draw(false);
        },
        error: function (xhr) {
            adjustTable.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load adjustment grid.', 'error');
        }
    });
}

function adjustmentInput(row, field) {
    const recordId = row.record_id ?? '';
    const dtrid = $('#adjustDtrid').val() || '';
    const date = row.date ?? '';
    let value = row[field] ?? '';
    const isOtField = field === 'otin' || field === 'otout';

    if (isOtField && (value === '0' || value === '00:00:00')) {
        value = '';
    }

    const hasFiledOt = Boolean(row.has_filed_ot);
    const printsAsOb = Array.isArray(row.ob_print_fields)
        && row.ob_print_fields.includes(field);

    // OT fields are read-only if the employee has no filed OT for this date
    const isReadOnly = isOtField && !hasFiledOt;
    const disabled = (!PERMISSIONS.adjust || isReadOnly) ? 'disabled' : '';

    const schedKey = `sched_${field}`;
    const schedVal = row[schedKey] ?? '';

    if (isReadOnly) {
        return `
            <input
                type="text"
                class="form-control form-control-sm bg-light text-muted"
                value=""
                placeholder="No OT Filed"
                disabled
                title="No overtime filed for this date"
                style="cursor:not-allowed; font-style:italic; font-size:0.78rem;"
            >
        `;
    }

    const inputHtml = `
        <input
            type="text"
            class="form-control form-control-sm adjust-input"
            value="${escapeHtml(value)}"
            data-prev="${escapeHtml(value)}"
            data-record-id="${escapeHtml(recordId)}"
            data-dtrid="${escapeHtml(dtrid)}"
            data-date="${escapeHtml(date)}"
            data-field="${escapeHtml(field)}"
            data-sched="${escapeHtml(schedVal)}"
            ${disabled}
            oninput="markAdjustmentChanged(this)"
        >
    `;

    return printsAsOb
        ? `<div>${inputHtml}<small class="d-block mt-1 text-primary fw-semibold" title="This biometric punch is retained for attendance calculations; the DTR print displays OB in this column.">OB on DTR print</small></div>`
        : inputHtml;
}

function autoFillMissingSchedule() {
    let filledCount = 0;

    $('.adjust-input').each(function () {
        const field = this.dataset.field || '';
        if (['amin', 'amout', 'pmin', 'pmout'].includes(field)) {
            const currentVal = (this.value || '').trim();
            const schedVal = (this.dataset.sched || '').trim();

            if ((currentVal === '' || currentVal === '00:00:00' || currentVal === '0') && schedVal !== '' && schedVal !== '00:00:00') {
                this.value = schedVal;
                markAdjustmentChanged(this);
                filledCount++;
            }
        }
    });

    if (filledCount > 0) {
        Swal.fire({
            icon: 'success',
            title: 'Auto Filled',
            text: `Filled ${filledCount} missing schedule time slot(s). Click "Save Changes" to save.`,
            timer: 2200,
            showConfirmButton: false
        });
    } else {
        Swal.fire('No Missing Times', 'No blank schedule time slots were found to auto fill.', 'info');
    }
}

function markAdjustmentChanged(el) {
    const changed = (el.value || '') !== (el.dataset.prev || '');
    $(el).toggleClass('border-warning', changed);
}

function saveAdjustment(el, recordId, dtrid, date, field) {
    if (!PERMISSIONS.adjust) {
        return;
    }

    const value = el.value;
    const oldValue = el.dataset.prev || '';
    const f = getFilters();

    request({
        method: 'POST',
        url: ROUTES.updateAdjustment,
        data: {
            _token: CSRF,
            record_id: recordId,
            dtrid: dtrid,
            date: date,
            field: field,
            value: value,
            old_value: oldValue,
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to
        },
        success: function (res) {
            if (res.status) {
                el.dataset.prev = value;
                loadDtrRecords();
            } else {
                Swal.fire('Error', res.message || 'Unable to save adjustment.', 'error');
            }
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to save adjustment.', 'error');
        }
    });
}

async function saveAllAdjustments() {
    if (!PERMISSIONS.adjust) {
        return;
    }

    const changedInputs = $('.adjust-input').filter(function () {
        return (this.value || '') !== (this.dataset.prev || '');
    }).toArray();

    if (changedInputs.length === 0) {
        Swal.fire('No changes', 'There are no DTR changes to save.', 'info');
        return;
    }

    // OT values can be displayed from the filed record when one side is not
    // yet stored in the final DTR. Saving either side must persist the full
    // displayed pair so evaluation and posting use the same final range.
    const saveInputSet = new Set(changedInputs);
    changedInputs.forEach(function (changedInput) {
        const field = changedInput.dataset.field || '';
        if (field !== 'otin' && field !== 'otout') {
            return;
        }

        const date = changedInput.dataset.date || '';
        $('.adjust-input').filter(function () {
            return (this.dataset.date || '') === date
                && ['otin', 'otout'].includes(this.dataset.field || '');
        }).each(function () {
            saveInputSet.add(this);
        });
    });
    const inputsToSave = Array.from(saveInputSet);
    const f = getFilters();

    const $button = $('#btnSaveAdjustments');
    const originalHtml = $button.html();

    $button
        .prop('disabled', true)
        .html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');

    try {
        for (const el of inputsToSave) {
            const value = el.value || '';

            await $.ajax({
                type: 'POST',
                url: ROUTES.updateAdjustment,
                data: {
                    _token: CSRF,
                    record_id: el.dataset.recordId || '',
                    dtrid: el.dataset.dtrid || '',
                    date: el.dataset.date || '',
                    field: el.dataset.field || '',
                    value: value,
                    old_value: el.dataset.prev || '',
                    month: f.month,
                    year: f.year,
                    cutoff: f.cutoff,
                    base_from: f.base_from,
                    base_to: f.base_to
                }
            });

            el.dataset.prev = value;
            $(el).removeClass('border-warning');
        }

        loadDtrRecords();
        Swal.fire({ icon: 'success', title: 'Saved!', timer: 1200, showConfirmButton: false });
    } catch (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to save adjustment.', 'error');
    } finally {
        $button.prop('disabled', false).html(originalHtml);
    }
}

function evaluateDtrAll() {
    if (!PERMISSIONS.evaluate) {
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year || !f.cutoff) {
        return;
    }

    Swal.fire({
        icon: 'question',
        title: 'Evaluate DTR?',
        text: 'DTR Evaluating may take a while. Continue?',
        showCancelButton: true,
        confirmButtonText: 'Yes',
        cancelButtonText: 'No'
    }).then(function (r) {
        if (!r.isConfirmed) return;

        startDtrOperationProgress(
            'Evaluating Raw Logs',
            'Preparing the employee list...',
            '#btnEvaluateDtrAll, #btnImportDtr',
            {
                determinate: true,
                hint: 'Employees are saved in small batches. Completed batches remain evaluated if a later batch fails.'
            }
        );

        request({
            method: 'POST',
            url: ROUTES.evaluatePlan,
            data: Object.assign({ _token: CSRF }, f),
            success: function (res) {
                if (!res?.status) {
                    failDtrOperationProgress(res?.message || 'Unable to prepare the DTR evaluation batches.');
                    return;
                }

                const plan = res.data || {};
                const employeeIds = Array.isArray(plan.employee_ids) ? plan.employee_ids : [];
                const totalEmployees = employeeIds.length;
                const evaluationFilters = Object.assign({}, f, {
                    base_from: plan.from || f.base_from,
                    base_to: plan.to || f.base_to
                });

                if (totalEmployees === 0) {
                    finishDtrOperationProgress('Nothing to evaluate', 'No active employees match the selected branch and department.');
                    return;
                }

                let nextIndex = 0;

                function evaluateNextBatch() {
                    if (nextIndex >= totalEmployees) {
                        loadDtrRecords();
                        finishDtrOperationProgress(
                            'Evaluation successful!',
                            `Evaluated ${totalEmployees} employee(s) for ${evaluationFilters.base_from} to ${evaluationFilters.base_to}.`
                        );
                        return;
                    }

                    const batch = employeeIds.slice(nextIndex, nextIndex + DTR_EVALUATION_CHUNK_SIZE);
                    const batchStart = nextIndex + 1;
                    const batchEnd = nextIndex + batch.length;
                    updateDtrOperationProgress(
                        (nextIndex / totalEmployees) * 100,
                        `Evaluating employees ${batchStart}-${batchEnd} of ${totalEmployees}...`
                    );

                    request({
                        method: 'POST',
                        url: ROUTES.evaluateBatch,
                        data: Object.assign({ _token: CSRF, employee_ids: batch }, evaluationFilters),
                        success: function (batchResponse) {
                            if (!batchResponse?.status) {
                                const cause = batchResponse?.message || 'The server did not complete this batch.';
                                failDtrOperationProgress(
                                    `Evaluation stopped at employees ${batchStart}-${batchEnd} of ${totalEmployees}. ` +
                                    `${nextIndex} employee(s) were completed; those results remain saved. Cause: ${cause}`
                                );
                                return;
                            }

                            nextIndex = batchEnd;
                            updateDtrOperationProgress(
                                (nextIndex / totalEmployees) * 100,
                                `Evaluated ${nextIndex} of ${totalEmployees} employees...`
                            );
                            evaluateNextBatch();
                        },
                        error: function (xhr) {
                            const cause = xhr?.responseJSON?.message
                                || (xhr?.statusText === 'timeout'
                                    ? 'This batch timed out. Try again; completed batches remain saved.'
                                    : `The server returned HTTP ${xhr?.status || 'unknown'} without a specific error message.`);
                            failDtrOperationProgress(
                                `Evaluation stopped at employees ${batchStart}-${batchEnd} of ${totalEmployees}. ` +
                                `${nextIndex} employee(s) were completed; those results remain saved. Cause: ${cause}`
                            );
                        }
                    });
                }

                updateDtrOperationProgress(0, `Prepared ${totalEmployees} employee(s); starting evaluation...`);
                evaluateNextBatch();
            },
            error: function (xhr) {
                failDtrOperationProgress(xhr?.responseJSON?.message || 'Unable to prepare the DTR evaluation batches.');
            }
        });
    });
}

function evaluateMonthlyAll() {
    if (!PERMISSIONS.evaluate) {
        return;
    }

    const period = getMonthlySchedulePeriod();
    if (!period.month || !period.year) {
        return;
    }

    Swal.fire({
        icon: 'question',
        title: 'Activate all monthly schedules?',
        text: 'This will evaluate the full selected calendar month using every saved monthly schedule.',
        showCancelButton: true,
        confirmButtonText: 'Evaluate All'
    }).then(function (result) {
        if (!result.isConfirmed) return;
        runMonthlyScheduleAction(ROUTES.evaluateMonthlyAll, period, 'Evaluating monthly schedules...');
    });
}

function evaluateMonthlyOne(empDtrId, employeeName) {
    if (!PERMISSIONS.evaluate) {
        return;
    }

    const period = getMonthlySchedulePeriod();
    Swal.fire({
        icon: 'question',
        title: 'Activate monthly schedule?',
        text: `Use ${employeeName}'s monthly schedule and evaluate the full selected month?`,
        showCancelButton: true,
        confirmButtonText: 'Evaluate'
    }).then(function (result) {
        if (!result.isConfirmed) return;
        runMonthlyScheduleAction(ROUTES.evaluateMonthlyOne, Object.assign({ employee_id: empDtrId }, period), 'Activating and evaluating...');
    });
}

function revertMonthlyOne(empDtrId, employeeName) {
    if (!PERMISSIONS.evaluate) return;

    const period = getMonthlySchedulePeriod();
    Swal.fire({
        icon: 'warning',
        title: 'Revert to weekly schedule?',
        text: `${employeeName}'s saved monthly schedule will be kept, but the full selected month will be recalculated using the weekly schedule.`,
        showCancelButton: true,
        confirmButtonText: 'Revert Schedule'
    }).then(function (result) {
        if (!result.isConfirmed) return;
        runMonthlyScheduleAction(ROUTES.revertMonthlyOne, Object.assign({ employee_id: empDtrId }, period), 'Reverting and reevaluating...');
    });
}

function runMonthlyScheduleAction(url, data, loadingText) {
    Swal.fire({
        title: 'DTR Record',
        text: loadingText,
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => Swal.showLoading()
    });

    request({
        method: 'POST',
        url: url,
        data: Object.assign({ _token: CSRF }, data),
        success: function (res) {
            if (!res.status) {
                Swal.fire('Error', res.message || 'Operation failed.', 'error');
                return;
            }
            Swal.fire({ icon: 'success', title: 'Completed', text: res.message, confirmButtonText: 'OK' });
            loadMonthlyScheduleList();
            loadDtrRecords();
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Operation failed.', 'error');
        }
    });
}

function evaluateOneMonthly(dtrid, name) {
    if (!PERMISSIONS.evaluate) {
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year || !f.cutoff) {
        return;
    }

    Swal.fire({
        icon: 'question',
        title: 'Evaluate DTR?',
        text: `Evaluate DTR for ${name}?`,
        showCancelButton: true,
        confirmButtonText: 'Yes',
        cancelButtonText: 'No'
    }).then(function (r) {
        if (!r.isConfirmed) return;

        request({
            method: 'POST',
            url: ROUTES.evaluateOne,
            data: Object.assign({ _token: CSRF, emp_id: dtrid }, f),
            success: function (res) {
                if (res.status) {
                    Swal.fire({ icon: 'success', title: 'Evaluated!', timer: 900, showConfirmButton: false });
                    loadDtrRecords();
                } else {
                    Swal.fire('Error', res.message || 'Evaluate failed.', 'error');
                }
            },
            error: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Evaluate failed.', 'error');
            }
        });
    });
}

function evaluateOneOt(dtrid) {
    if (!PERMISSIONS.evaluate) {
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year || !f.cutoff) {
        return;
    }

    request({
        method: 'POST',
        url: ROUTES.evaluateOtOne,
        data: Object.assign({ _token: CSRF, emp_id: dtrid }, f),
        success: function (res) {
            if (res.status) {
                Swal.fire({ icon: 'success', title: 'OT Evaluated!', timer: 900, showConfirmButton: false });
                loadDtrRecords();
            } else {
                Swal.fire('Error', res.message || 'OT Evaluate failed.', 'error');
            }
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'OT Evaluate failed.', 'error');
        }
    });
}

function deleteDtrBatch() {
    if (!PERMISSIONS.delete) {
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year || !f.cutoff) {
        return;
    }

    const branchLabel = ($('#branch option:selected').text() || 'All Branches').trim();
    const departmentLabel = ($('#department option:selected').text() || 'All Departments').trim();
    const dateRange = f.base_from && f.base_to
        ? `${f.base_from} to ${f.base_to}`
        : `the selected cutoff in ${f.month}/${f.year}`;

    Swal.fire({
        icon: 'warning',
        title: 'Delete DTR?',
        text: `This will delete every DTR record from ${dateRange} for Branch: ${branchLabel} and Department: ${departmentLabel}, across all pages.`,
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (r) {
        if (!r.isConfirmed) return;

        request({
            method: 'POST',
            url: ROUTES.delete,
            data: Object.assign({ _token: CSRF, _method: 'DELETE' }, f),
            success: function (res) {
                if (res.status) {
                    Swal.fire({ icon: 'success', title: 'Deleted!', text: res.message || '', timer: 1600, showConfirmButton: false });
                    loadDtrRecords();
                } else {
                    Swal.fire('Error', res.message || 'Delete failed.', 'error');
                }
            },
            error: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
}

function deleteOneDtr(dtrid, name) {
    if (!PERMISSIONS.delete) {
        return;
    }

    const f = getFilters();

    if (!f.month || !f.year || !f.cutoff) {
        return;
    }

    Swal.fire({
        icon: 'warning',
        title: 'Delete employee DTR?',
        text: `The DTR record of ${name} for the selected period will be deleted. Continue?`,
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (r) {
        if (!r.isConfirmed) return;

        request({
            method: 'POST',
            url: ROUTES.deleteOne,
            data: Object.assign({ _token: CSRF, _method: 'DELETE', dtrid: dtrid }, f),
            success: function (res) {
                if (res.status) {
                    Swal.fire({ icon: 'success', title: 'Deleted!', text: res.message || '', timer: 1600, showConfirmButton: false });
                    loadDtrRecords();
                } else {
                    Swal.fire('Error', res.message || 'Delete failed.', 'error');
                }
            },
            error: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
}

function openLatePostedList(dtrid, name) {
    if (!PERMISSIONS.view) {
        return;
    }

    const f = getFilters();
    if (!f.month || !f.year || !f.cutoff) {
        return;
    }

    postListMode = 'late';
    $('#postListEmployeeName').text(name);
    $('#postListTitle').text('Posted late records for the selected base-date frame');
    buildPostListTable('late');
    postListModal.show();

    request({
        method: 'GET',
        url: ROUTES.latePostHistory,
        data: {
            dtrid: dtrid,
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to
        },
        success: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (r) {
                const breakdown = Array.isArray(r.source_breakdown) && r.source_breakdown.length > 0;
                const encodedBreakdown = encodeURIComponent(JSON.stringify(r.source_breakdown || []));
                const allocationMode = String(r.allocation_mode || r.remark || '').toLowerCase() === 'salary'
                    ? 'Salary'
                    : 'Leave Credit';
                const bucket = r.bucket ? String(r.bucket).toUpperCase() : '—';
                const leaveUnits = allocationMode === 'Salary'
                    ? '—'
                    : (r.leave_units !== undefined ? Number(r.leave_units).toFixed(3) : '0.000');
                return [
                    r.no ?? '',
                    escapeHtml(r.period ?? ''),
                    escapeHtml(allocationMode),
                    escapeHtml(r.allocated_minutes ?? r.late ?? ''),
                    escapeHtml(bucket),
                    escapeHtml(leaveUnits),
                    `<div class="text-center">
                        ${breakdown ? `<button type="button" class="btn btn-outline-secondary btn-sm me-1" title="View source breakdown" onclick="viewLateAllocationBreakdown('${encodedBreakdown}')"><i class="bi bi-list-ul"></i></button>` : ''}
                        ${PERMISSIONS.postLate ? `
                            <button type="button" class="btn btn-outline-danger" onclick="deleteLatePosted('${escapeJs(dtrid)}','${escapeJs(r.recmon)}','${escapeJs(r.recyr)}','${escapeJs(r.rtype)}','${escapeJs(r.crtype)}','${escapeJs(r.basedatefr)}','${escapeJs(r.basedateto)}','${escapeJs(r.batch_fingerprint || '')}')">
                                <i class="fas fa-trash"></i>
                            </button>
                        ` : ''}
                    </div>`
                ];
            });
            postListTable.clear().rows.add(rows).draw(false);
            postListTable.columns.adjust().draw(false);
        },
        error: function (xhr) {
            postListTable.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load posted late records.', 'error');
        }
    });
}

function openOtPostedList(dtrid, name) {
    if (!PERMISSIONS.postOt) {
        return;
    }

    postListMode = 'ot';
    otPostState.dtrid = dtrid;
    $('#postListEmployeeName').text(name);
    $('#postListTitle').text('Posted OT records');
    buildPostListTable('ot');
    postListModal.show();
    const f = getFilters();

    request({
        method: 'GET',
        url: ROUTES.otPostHistory,
        data: {
            dtrid: dtrid,
            month: f.month,
            year: f.year,
            cutoff: f.cutoff,
            base_from: f.base_from,
            base_to: f.base_to
        },
        success: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (r) {
                return [
                    r.no ?? '',
                    escapeHtml(r.post_period ?? r.source_period ?? ''),
                    escapeHtml(r.total ?? ''),
                    escapeHtml(r.benefit ?? ''),
                    `<div class="text-center">
                        ${PERMISSIONS.postOt ? `
                            <button type="button" class="btn btn-outline-danger" onclick="deleteOtPosted('${escapeJs(r.id)}')">
                                <i class="fas fa-trash"></i>
                            </button>
                        ` : ''}
                    </div>`
                ];
            });
            postListTable.clear().rows.add(rows).draw(false);
            postListTable.columns.adjust().draw(false);
        },
        error: function (xhr) {
            postListTable.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load posted OT records.', 'error');
        }
    });
}

function deleteLatePosted(dtrid, recmon, recyr, rtype, crtype, baseFrom, baseTo, batchFingerprint) {
    if (!PERMISSIONS.postLate) {
        return;
    }

    const isLeaveCredit = String(crtype) === '2';
    Swal.fire({
        icon: 'warning',
        title: 'Delete posted late record?',
        text: isLeaveCredit
            ? 'This will delete the Leave Credit posting and return its leave units and allocated minutes.'
            : 'This will delete the Salary posting and return its allocated late minutes.',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (r) {
        if (!r.isConfirmed) return;

        request({
            method: 'DELETE',
            url: ROUTES.latePostHistoryDelete,
            data: {
                _token: CSRF,
                dtrid: dtrid,
                recmon: recmon,
                recyr: recyr,
                rtype: rtype,
                crtype: crtype,
                base_from: baseFrom,
                base_to: baseTo,
                batch_fingerprint: batchFingerprint || ''
            },
            success: function (res) {
                if (res.status) {
                    Swal.fire({ icon: 'success', title: 'Deleted!', timer: 900, showConfirmButton: false });
                    openLatePostedList(dtrid, $('#postListEmployeeName').text());
                    loadDtrRecords();
                } else {
                    Swal.fire('Error', res.message || 'Delete failed.', 'error');
                }
            },
            error: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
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

function deleteOtPosted(id) {
    if (!PERMISSIONS.postOt) {
        return;
    }

    Swal.fire({
        icon: 'warning',
        title: 'Delete posted OT record?',
        text: 'This will remove the OT posting record.',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel'
    }).then(function (r) {
        if (!r.isConfirmed) return;

        request({
            method: 'DELETE',
            url: ROUTES.otPostHistoryDelete,
            data: {
                _token: CSRF,
                id: id
            },
            success: function (res) {
                if (res.status) {
                    Swal.fire({ icon: 'success', title: 'Deleted!', timer: 900, showConfirmButton: false });
                    if ($('#otPostModal').hasClass('show')) {
                        loadOtPostForm();
                        loadOtPostedTab();
                    } else {
                        openOtPostedList(otPostState.dtrid || $('#adjustDtrid').val() || '', $('#postListEmployeeName').text());
                    }
                    loadDtrRecords();
                } else {
                    Swal.fire('Error', res.message || 'Delete failed.', 'error');
                }
            },
            error: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
}

function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function formatLeaveTotal(value) {
    return Number(value || 0).toFixed(3);
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function escapeJs(str) {
    return String(str ?? '')
        .replaceAll('\\', '\\\\')
        .replaceAll("'", "\\'")
        .replaceAll('"', '\\"')
        .replaceAll('\n', '\\n')
        .replaceAll('\r', '\\r');
}
