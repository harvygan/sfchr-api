(function ($) {
    'use strict';

    const PAGE_CFG = window.dtrFilingLeaveConfig || {};
    const PAGE_ROUTES = PAGE_CFG.routes || {};
    const PAGE_PERMISSIONS = PAGE_CFG.permissions || {};
    const PAGE_CSRF = PAGE_CFG.csrfToken || '';
    const LEAVE_FILTER_STATE = window.HrmisFilterState?.create(PAGE_CFG.filterState || {});
    const scheduleLeaveFilterReload = window.HrmisFilterState?.createReloadScheduler
        ? window.HrmisFilterState.createReloadScheduler(() => loadLeaves())
        : () => loadLeaves();

    let leaveTable = null;
    let loadTimer = null;
    let stickySyncFrame = null;

    $(document).ready(function () {
        initSelect2();
        applyPermissions();
        initDataTable();
        setDefaultDates();
        restoreFilters();
        bindEvents();

        if (PAGE_PERMISSIONS.view) {
            loadLeaves();
        } else {
            renderTable([]);
        }
    });

    function debounce(fn, delay = 250) {
        let timer;

        return function () {
            clearTimeout(timer);
            const args = arguments;
            const context = this;
            timer = setTimeout(function () {
                fn.apply(context, args);
            }, delay);
        };
    }

    function initSelect2() {
        const s2Config = {
            width: 'resolve',
            dropdownAutoWidth: false
        };

        if ($.fn.select2) {
            $('#filterBranch').select2({
                ...s2Config,
                placeholder: 'All Branch',
                allowClear: true
            });

            $('#filterDepartment').select2({
                ...s2Config,
                placeholder: 'All Department',
                allowClear: true
            });
        }
    }

    function applyPermissions() {
        if (!PAGE_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function footerHost() {
        return document.querySelector('.dt-bottom-host[data-table-host="leaveTable"]');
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

    function renderFooter() {
        if (!leaveTable) return;

        const host = footerHost();
        if (!host) return;

        const info = leaveTable.page.info();
        const currentLength = leaveTable.page.len();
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
                leaveTable.page.len(Number(this.value)).draw();
            });
        }

        host.querySelectorAll('[data-page]').forEach(function (button) {
            button.addEventListener('click', function () {
                const target = this.getAttribute('data-page');

                if (target === 'first') {
                    leaveTable.page('first').draw('page');
                    return;
                }

                if (target === 'prev') {
                    leaveTable.page('previous').draw('page');
                    return;
                }

                if (target === 'next') {
                    leaveTable.page('next').draw('page');
                    return;
                }

                if (target === 'last') {
                    leaveTable.page('last').draw('page');
                    return;
                }

                leaveTable.page(Number(target)).draw('page');
            });
        });
    }

    function syncStickyHeader() {
        const table = document.getElementById('leaveTable');
        if (!table || !table.tHead || !$(table).is(':visible')) return;

        const rows = Array.from(table.tHead.rows);
        let topOffset = 0;
        const totalRows = rows.length;

        rows.forEach(function (row, index) {
            const rowHeight = Math.ceil(row.getBoundingClientRect().height || row.offsetHeight || 0);
            const baseZ = 40 + (totalRows - index);

            Array.from(row.cells).forEach(function (cell) {
                cell.style.top = `${topOffset}px`;
                cell.style.zIndex = String(baseZ);
            });

            row.querySelectorAll('th.sticky-left, th.sticky-left-2').forEach(function (cell) {
                cell.style.zIndex = String(baseZ + 20);
            });

            topOffset += rowHeight;
        });
    }

    function queueStickyHeaderSync() {
        if (stickySyncFrame) {
            cancelAnimationFrame(stickySyncFrame);
        }

        stickySyncFrame = requestAnimationFrame(function () {
            stickySyncFrame = requestAnimationFrame(function () {
                syncStickyHeader();
            });
        });
    }

    function applyDynamicColumnClasses() {
        $('#leaveTable tbody tr').each(function () {
            const $td = $(this).find('td');

            $td.eq(0).addClass('sticky-left col-no');
            $td.eq(1).addClass('sticky-left-2 col-name');
            $td.eq(2).addClass('col-filing-date');
            $td.eq(3).addClass('col-purpose');
            $td.eq(4).addClass('col-date-from');
            $td.eq(5).addClass('col-date-to');
            $td.eq(6).addClass('col-days');
            $td.eq(7).addClass('col-action text-end');
        });

        if (leaveTable) {
            leaveTable.columns.adjust();
        }
    }

    function initDataTable() {
        if ($.fn.dataTable.isDataTable('#leaveTable')) {
            $('#leaveTable').DataTable().destroy();
        }

        $('#leaveTable tbody').empty();

        leaveTable = $('#leaveTable').DataTable({
            deferRender: true,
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
            language: {
                emptyTable: 'No data available in table'
            },
            columnDefs: [
                { targets: [7], orderable: false, searchable: false, className: 'text-end' }
            ],
            drawCallback: function () {
                applyDynamicColumnClasses();
                queueStickyHeaderSync();
            },
            initComplete: function () {
                queueStickyHeaderSync();
            }
        });

        window.LeaveCreditDataTableFooter?.bind(leaveTable);
    }

    function setDefaultDates() {
        try {
            const today = new Date().toISOString().split('T')[0];

            if (!$('#filterFrom').val()) {
                $('#filterFrom').val(today);
            }

            if (!$('#filterTo').val()) {
                $('#filterTo').val(today);
            }
        } catch (error) {
            console.warn('Unable to set default dates:', error);
        }
    }

    function bindEvents() {
        $('#leaveSearch').on('keyup', function () {
            if (leaveTable) {
                leaveTable.search(this.value).draw();
            }
            debounceLoad();
        });

        $('#filterFrom, #filterTo').on('change.reportFilters', function () {
            saveFilters();
            loadLeaves();
        });

        $('#filterStatus, #filterBranch, #filterDepartment').on('change.reportFilters select2:clear.reportFilters', function () {
            saveFilters();
            scheduleLeaveFilterReload();
        });

        $('#leaveResetFilters').on('click', function () {
            LEAVE_FILTER_STATE?.clear();
            $('#filterFrom, #filterTo').val(new Date().toISOString().split('T')[0]);
            $('#filterDepartment').val('').trigger('change.select2');
            $('#filterStatus, #filterBranch').val('').trigger('change.select2');
            saveFilters();
            scheduleLeaveFilterReload();
        });

        $('#btnPrint').on('click', function () {
            if (!PAGE_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to print this report.', 'warning');
                } else {
                    alert('You do not have permission to print this report.');
                }
                return;
            }

            window.print();
        });

        $('#leaveTable tbody').on('click', '.btn-print-leave-request', function () {
            if (!PAGE_PERMISSIONS.leavePrint) {
                return;
            }

            window.openPrintPreview(routeWithId(PAGE_ROUTES.print, $(this).data('id')), 'Leave Request Form Preview');
        });

        $(window).on('resize orientationchange', debounce(function () {
            if (leaveTable) {
                leaveTable.columns.adjust();
                queueStickyHeaderSync();
            }
        }, 120));
    }

    function debounceLoad() {
        clearTimeout(loadTimer);
        loadTimer = setTimeout(function () {
            loadLeaves();
        }, 400);
    }

    function loadLeaves() {
        if (!PAGE_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        if (!PAGE_ROUTES.list) {
            console.error('DTR Filing Leave list route is missing.');
            renderTable([]);
            return;
        }

        $.ajax({
            url: PAGE_ROUTES.list,
            type: 'GET',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': PAGE_CSRF
            },
            data: {
                date_from: $('#filterFrom').val(),
                date_to: $('#filterTo').val(),
                status: $('#filterStatus').val(),
                branch: $('#filterBranch').val(),
                department: $('#filterDepartment').val(),
                employee: $('#leaveSearch').val()
            },
            success: function (response) {
                renderTable(response.data || []);
            },
            error: function (xhr) {
                console.log('LEAVE LIST ERROR:', xhr.status, xhr.responseText);
                renderTable([]);
            }
        });
    }

    function restoreFilters() {
        const saved = LEAVE_FILTER_STATE?.load() || {};
        if (saved.from) $('#filterFrom').val(saved.from);
        if (saved.to) $('#filterTo').val(saved.to);
        window.HrmisFilterState?.restoreSelectValue('#filterStatus', saved.status);
        window.HrmisFilterState?.restoreSelectValue('#filterBranch', saved.branch);
        window.HrmisFilterState?.restoreSelectValue('#filterDepartment', saved.department);
        $('#filterBranch, #filterDepartment, #filterStatus').trigger('change.select2');
        if (saved && Object.keys(saved).length) saveFilters();
    }

    function saveFilters() {
        LEAVE_FILTER_STATE?.save({
            from: $('#filterFrom').val() || '',
            to: $('#filterTo').val() || '',
            status: $('#filterStatus').val() || '',
            branch: $('#filterBranch').val() || '',
            department: $('#filterDepartment').val() || ''
        });
    }

    function renderTable(rows) {
        if (!leaveTable) return;

        leaveTable.clear();

        rows.forEach(function (row, index) {
            const printAction = PAGE_PERMISSIONS.leavePrint && row.id
                ? `
                    <button type="button"
                            class="btn btn-sm btn-outline-primary btn-print-leave-request"
                            data-id="${escapeHtml(row.id)}"
                            title="Print Leave Request Form">
                        <i class="bi bi-printer"></i>
                    </button>
                `
                : '<span class="text-muted small">No action</span>';

            leaveTable.row.add([
                `<div class="cell-value">${index + 1}</div>`,
                `<div class="employee-name">${row.employee_name ?? ''}</div>`,
                `<div class="cell-value">${row.filing_date ?? ''}</div>`,
                `<div class="purpose-text">${row.purpose ?? ''}</div>`,
                `<div class="cell-value">${row.date_from ?? ''}</div>`,
                `<div class="cell-value">${row.date_to ?? ''}</div>`,
                `<div class="cell-value">${row.duration_label ?? 'Whole Day'}</div>`,
                `<div class="cell-value">${row.no_of_days ?? ''}</div>`,
                `<div class="d-flex justify-content-end">${printAction}</div>`
            ]);
        });

        leaveTable.draw(false);

        const keyword = $('#leaveSearch').val();
        if (keyword) {
            leaveTable.search(keyword).draw(false);
        }

        queueStickyHeaderSync();
    }

    function routeWithId(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    window.loadDtrFilingLeaveReport = loadLeaves;

})(jQuery);
