const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtPending = null;
let dtApproved = null;
let dtDisapproved = null;
let leaveActionModalInstance = null;

const LEAVE_TABLE_IDS = ['leavePendingTable', 'leaveApprovedTable', 'leaveDisapprovedTable'];

$(document).ready(function () {
    initLeaveTables();
    initLeaveModal();
    bindLeaveEvents();
    bindResizeEvents();
    applyLeavePermissionUI();

    if (PERMISSIONS.view) {
        loadActiveLeaveTab();
    }
});

function initLeaveTables() {
    const tableConfig = function (emptyText) {
        return {
            deferRender: true,
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: dtDom(),
            pageLength: 10,
            language: {
                emptyTable: emptyText
            },
            columnDefs: [
                { targets: [7], orderable: false, searchable: false, className: 'text-end' }
            ],
            drawCallback: function () {
                renderFooter(`#${this.api().table().node().id}`);
            },
            initComplete: function () {
                renderFooter(`#${this.api().table().node().id}`);
            }
        };
    };

    dtPending = $('#leavePendingTable').DataTable(tableConfig('No leave filing records found.'));
    dtApproved = $('#leaveApprovedTable').DataTable(tableConfig('No approved leave records found.'));
    dtDisapproved = $('#leaveDisapprovedTable').DataTable(tableConfig('No dis-approved leave records found.'));

    adjustVisibleTables();
    renderAllFooters();
}

function initLeaveModal() {
    const modalEl = document.getElementById('leaveActionModal');
    if (modalEl) {
        leaveActionModalInstance = new bootstrap.Modal(modalEl);
    }
}

function bindLeaveEvents() {
    $('#leaveSearch').on('keyup', function () {
        const dt = getActiveDT();
        if (dt) {
            dt.search(this.value).draw();
        }
    });

    $('#leaveFrom, #leaveTo').on('change', function () {
        loadActiveLeaveTab();
    });

    $('#leaveTabs [data-bs-toggle="tab"]').on('shown.bs.tab', function () {
        adjustVisibleTables();
        applyTableSearch();
        loadActiveLeaveTab();
    });

    $(document).on('click', '.btn-view-leave', function () {
        viewLeave($(this).data('id'));
    });

    $(document).on('click', '.btn-print-leave-request', function () {
        if (!PERMISSIONS.print) {
            return;
        }

        window.openPrintPreview(routeWithId(ROUTES.print, $(this).data('id')), 'Leave Request Form Preview');
    });

    $('#btnApproveLeave').on('click', function () {
        approveLeave();
    });

    $('#btnDisapproveLeave').on('click', function () {
        disapproveLeave();
    });
}

function bindResizeEvents() {
    const onResize = debounce(function () {
        adjustVisibleTables();
    }, 120);

    $(window).on('resize orientationchange', onResize);
}

function debounce(fn, wait) {
    let timer = null;

    return function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), wait);
    };
}

function applyLeavePermissionUI() {
    if (!PERMISSIONS.approve) {
        $('#btnApproveLeave').hide();
    }

    if (!PERMISSIONS.disapprove) {
        $('#btnDisapproveLeave').hide();
    }
}

function dtDom() {
    return "<'dt-scroll'tr>";
}

function adjustVisibleTables() {
    window.requestAnimationFrame(function () {
        if ($.fn.dataTable) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }

        renderAllFooters();
    });
}

function applyTableSearch() {
    const dt = getActiveDT();
    if (dt) {
        dt.search($('#leaveSearch').val() || '').draw();
    }
}

function getLeaveFilters() {
    return {
        from: $('#leaveFrom').val(),
        to: $('#leaveTo').val()
    };
}

function getActiveKey() {
    const active = document.querySelector('#leaveTabs .nav-link.active');

    if (!active) {
        return 'pending';
    }

    if (active.id === 'tab-approved') {
        return 'approved';
    }

    if (active.id === 'tab-disapproved') {
        return 'disapproved';
    }

    return 'pending';
}

function getActiveDT() {
    const key = getActiveKey();

    if (key === 'approved') {
        return dtApproved;
    }

    if (key === 'disapproved') {
        return dtDisapproved;
    }

    return dtPending;
}

function getTableApiById(tableId) {
    if (tableId === 'leavePendingTable') return dtPending;
    if (tableId === 'leaveApprovedTable') return dtApproved;
    if (tableId === 'leaveDisapprovedTable') return dtDisapproved;
    return null;
}

function footerHost(tableId) {
    return document.querySelector(`.dt-bottom-host[data-table-host="${tableId}"]`);
}

function pageButtons(currentPage, totalPages) {
    const pages = [];
    const start = Math.max(0, currentPage - 1);
    const end = Math.min(totalPages - 1, currentPage + 1);

    for (let i = start; i <= end; i++) {
        pages.push(i);
    }

    return pages;
}

function footerInfoText(info) {
    if (!info || info.recordsDisplay === 0) {
        return 'Showing 0 to 0 of 0 entries';
    }

    return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
}

function renderFooter(selector) {
    const $table = $(selector);
    if (!$table.length) return;

    const tableId = $table.attr('id');
    const dt = getTableApiById(tableId);
    const host = footerHost(tableId);

    if (!dt || !host) return;

    const info = dt.page.info();
    const currentLength = dt.page.len();
    const currentPage = info.page;
    const totalPages = Math.max(info.pages, 1);

    const numberButtons = pageButtons(currentPage, totalPages)
        .map(function (pageIndex) {
            const active = pageIndex === currentPage ? ' is-active' : '';
            return `<button type="button" class="dt-page-btn${active}" data-page="${pageIndex}">${pageIndex + 1}</button>`;
        })
        .join('');

    host.innerHTML = `
        <div class="dt-bottom">
            <div class="dt-footer__length">
                <label class="dt-footer__label">
                    <select class="dt-footer__select form-select form-select-sm" data-role="length">
                        <option value="10" ${currentLength === 10 ? 'selected' : ''}>10</option>
                        <option value="25" ${currentLength === 25 ? 'selected' : ''}>25</option>
                        <option value="50" ${currentLength === 50 ? 'selected' : ''}>50</option>
                        <option value="100" ${currentLength === 100 ? 'selected' : ''}>100</option>
                    </select>
                    <span>entries per page</span>
                </label>
            </div>

            <div class="dt-footer__info">
                ${footerInfoText(info)}
            </div>

            <div class="dt-footer__paginate">
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
                ${numberButtons}
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="next" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&rsaquo;</button>
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="last" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&raquo;</button>
            </div>
        </div>
    `;

    const lengthSelect = host.querySelector('[data-role="length"]');
    if (lengthSelect) {
        lengthSelect.addEventListener('change', function () {
            dt.page.len(Number(this.value)).draw();
        });
    }

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') {
                dt.page('first').draw('page');
                return;
            }

            if (target === 'prev') {
                dt.page('previous').draw('page');
                return;
            }

            if (target === 'next') {
                dt.page('next').draw('page');
                return;
            }

            if (target === 'last') {
                dt.page('last').draw('page');
                return;
            }

            dt.page(Number(target)).draw('page');
        });
    });
}

function renderAllFooters() {
    LEAVE_TABLE_IDS.forEach(function (id) {
        renderFooter(`#${id}`);
    });
}

function loadActiveLeaveTab() {
    const key = getActiveKey();

    if (key === 'approved') {
        loadLeaveApproved();
        return;
    }

    if (key === 'disapproved') {
        loadLeaveDisapproved();
        return;
    }

    loadLeavePending();
}

function loadLeavePending() {
    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: getLeaveFilters(),
        successCallback: function (res) {
            populateTable(dtPending, res.data?.list || []);
        },
        errorCallback: function (xhr) {
            dtPending.clear().draw(false);
            renderFooter('#leavePendingTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load pending leave list.', 'error');
        }
    });
}

function loadLeaveApproved() {
    requestAjax({
        method: 'GET',
        url: ROUTES.approved,
        data: getLeaveFilters(),
        successCallback: function (res) {
            populateTable(dtApproved, res.data?.list || []);
        },
        errorCallback: function (xhr) {
            dtApproved.clear().draw(false);
            renderFooter('#leaveApprovedTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load approved leave list.', 'error');
        }
    });
}

function loadLeaveDisapproved() {
    requestAjax({
        method: 'GET',
        url: ROUTES.disapproved,
        data: getLeaveFilters(),
        successCallback: function (res) {
            populateTable(dtDisapproved, res.data?.list || []);
        },
        errorCallback: function (xhr) {
            dtDisapproved.clear().draw(false);
            renderFooter('#leaveDisapprovedTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load dis-approved leave list.', 'error');
        }
    });
}

function populateTable(table, list) {
    const rows = list.map(function (row, index) {
        return [
            index + 1,
            escapeHtml(row.filing_date ?? ''),
            escapeHtml(row.inclusive_date ?? ''),
            escapeHtml(row.name ?? ''),
            escapeHtml(row.nwd ?? ''),
            escapeHtml(row.leave_day ?? ''),
            renderStatusBadge(row.status ?? 'PENDING'),
            `
                <div class="d-flex justify-content-end gap-1">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary btn-view-leave"
                        data-id="${escapeAttr(row.id ?? '')}"
                        title="View"
                    >
                        <i class="bi bi-eye"></i>
                    </button>
                    ${
                        PERMISSIONS.print
                            ? `
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-primary btn-print-leave-request"
                                    data-id="${escapeAttr(row.id ?? '')}"
                                    title="Print Leave Request Form"
                                >
                                    <i class="bi bi-printer"></i>
                                </button>
                            `
                            : ''
                    }
                </div>
            `
        ];
    });

    table.clear().rows.add(rows).draw(false);
    table.columns.adjust().draw(false);
    applyTableSearch();
    renderFooter(`#${table.table().node().id}`);
}

function viewLeave(id) {
    if (!id) {
        return;
    }

    requestAjax({
        method: 'GET',
        url: routeWithId(ROUTES.show, id),
        data: null,
        successCallback: function (res) {
            const row = res.data || {};
            const pending = String(row.status || '').toUpperCase() === 'PENDING';

            $('#leave_action_id').val(row.id || '');
            $('#view_employee_name').text(row.employee_name || '');
            $('#view_employee_code').text(row.employee_code || '');
            $('#view_designation').text(row.designation || '');
            $('#view_department').text(row.department || '');
            $('#view_branch').text(row.branch || '');
            $('#view_filing_date').text(row.filing_date || '');
            $('#view_inclusive_from').text(row.inclusive_from || '');
            $('#view_inclusive_to').text(row.inclusive_to || '');
            $('#view_leave_type').text(row.leave_type || '');
            $('#view_nwd').text(row.nwd || '');
            $('#view_apply_sl').text(row.apply_sl || '');
            $('#view_apply_vl').text(row.apply_vl || '');
            $('#view_apply_sil').text(row.apply_sil || '');
            $('#view_apply_total').text(row.apply_total || '');
            $('#view_commutation').text(row.commutation || '');
            $('#view_spentname').text(row.spentname || '');
            $('#view_purpose').text(row.purpose || '');
            $('#view_recommended_by').text(row.recommended_by || '');
            $('#view_superior_remark').text(row.superior_remark || '');
            $('#view_status').html(renderStatusBadge(row.status || ''));

            $('#approved_with_pay').val(Number(row.approved_with_pay || 0).toFixed(2));
            $('#approved_without_pay').val(Number(row.approved_without_pay || 0).toFixed(2));
            $('#approved_others').val(Number(row.approved_others || 0).toFixed(2));
            $('#approved_others_text').val(row.approved_others_text || '');
            $('#hr_remark').val(row.hr_remark || '');

            toggleModalActionState(pending);
            leaveActionModalInstance.show();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Failed to load leave details.', 'error');
        }
    });
}

function toggleModalActionState(isPending) {
    const canApprove = isPending && PERMISSIONS.approve;
    const canDisapprove = isPending && PERMISSIONS.disapprove;
    const allowEdit = canApprove || canDisapprove;

    $('#approved_with_pay').prop('readonly', !allowEdit);
    $('#approved_without_pay').prop('readonly', !allowEdit);
    $('#approved_others').prop('readonly', !allowEdit);
    $('#approved_others_text').prop('readonly', !allowEdit);
    $('#hr_remark').prop('readonly', !allowEdit);

    $('#btnApproveLeave').toggle(canApprove);
    $('#btnDisapproveLeave').toggle(canDisapprove);
}

function approveLeave() {
    const id = $('#leave_action_id').val();

    if (!id || !PERMISSIONS.approve) {
        return;
    }

    requestAjax({
        method: 'POST',
        url: ROUTES.approve,
        data: {
            _token: CSRF,
            id: id,
            approved_with_pay: $('#approved_with_pay').val(),
            approved_without_pay: $('#approved_without_pay').val(),
            approved_others: $('#approved_others').val(),
            approved_others_text: $('#approved_others_text').val(),
            hr_remark: $('#hr_remark').val()
        },
        successCallback: function (res) {
            leaveActionModalInstance.hide();
            Swal.fire('Approved', res.message || 'Leave has been approved.', 'success');
            loadActiveLeaveTab();
        },
        errorCallback: function (xhr) {
            const message = xhr?.responseJSON?.message
                || xhr?.responseJSON?.errors?.approved_with_pay?.[0]
                || xhr?.responseJSON?.errors?.approved_without_pay?.[0]
                || xhr?.responseJSON?.errors?.approved_others?.[0]
                || xhr?.responseJSON?.errors?.approved_others_text?.[0]
                || 'Approve failed.';

            Swal.fire('Error', message, 'error');
        }
    });
}

function disapproveLeave() {
    const id = $('#leave_action_id').val();

    if (!id || !PERMISSIONS.disapprove) {
        return;
    }

    requestAjax({
        method: 'POST',
        url: ROUTES.disapprove,
        data: {
            _token: CSRF,
            id: id,
            hr_remark: $('#hr_remark').val()
        },
        successCallback: function (res) {
            leaveActionModalInstance.hide();
            Swal.fire('Done', res.message || 'Leave has been dis-approved.', 'success');
            loadActiveLeaveTab();
        },
        errorCallback: function (xhr) {
            const message = xhr?.responseJSON?.message
                || xhr?.responseJSON?.errors?.hr_remark?.[0]
                || 'Disapprove failed.';

            Swal.fire('Error', message, 'error');
        }
    });
}

function renderStatusBadge(status) {
    const value = String(status ?? '').toUpperCase();

    if (value === 'APPROVED') {
        return '<span class="badge bg-success">Approved</span>';
    }

    if (value === 'DISAPPROVED') {
        return '<span class="badge bg-danger">Disapproved</span>';
    }

    return '<span class="badge bg-warning text-dark">Pending</span>';
}

function routeWithId(template, id) {
    return String(template || '').replace('__ID__', id);
}

function requestAjax(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    $.ajax({
        url: options.url,
        type: options.method || 'GET',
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

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function escapeAttr(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
