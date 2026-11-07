(function ($) {
    'use strict';

    const OT_REQUEST_CFG = window.dtrFilingOverTimeRequestConfig || {};
    const OT_REQUEST_ROUTES = OT_REQUEST_CFG.routes || {};
    const OT_REQUEST_PERMISSIONS = OT_REQUEST_CFG.permissions || {};
    const OT_REQUEST_CSRF = OT_REQUEST_CFG.csrfToken || '';
    const OT_FILTER_STATE = window.HrmisFilterState?.create(OT_REQUEST_CFG.permissions?.filterState || {});
    const scheduleOtFilterReload = window.HrmisFilterState?.createReloadScheduler
        ? window.HrmisFilterState.createReloadScheduler(() => loadOvertime())
        : () => loadOvertime();

    let overtimeTable = null;
    let loadTimer = null;
    let stickySyncFrame = null;

    $(document).ready(function () {
        applyPermissions();
        initDataTable();
        setDefaultDates();
        restoreFilters();
        bindEvents();

        if (OT_REQUEST_PERMISSIONS.view) {
            loadOvertime();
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

    function applyPermissions() {
        if (!OT_REQUEST_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function footerHost() {
        return document.querySelector('.dt-bottom-host[data-table-host="overtimeTable"]');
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
        if (!overtimeTable) return;

        const host = footerHost();
        if (!host) return;

        const info = overtimeTable.page.info();
        const currentLength = overtimeTable.page.len();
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
                overtimeTable.page.len(Number(this.value)).draw();
            });
        }

        host.querySelectorAll('[data-page]').forEach(function (button) {
            button.addEventListener('click', function () {
                const target = this.getAttribute('data-page');

                if (target === 'first') {
                    overtimeTable.page('first').draw('page');
                    return;
                }

                if (target === 'prev') {
                    overtimeTable.page('previous').draw('page');
                    return;
                }

                if (target === 'next') {
                    overtimeTable.page('next').draw('page');
                    return;
                }

                if (target === 'last') {
                    overtimeTable.page('last').draw('page');
                    return;
                }

                overtimeTable.page(Number(target)).draw('page');
            });
        });
    }

    function syncStickyHeader() {
        const table = document.getElementById('overtimeTable');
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
        $('#overtimeTable tbody tr').each(function () {
            const $td = $(this).find('td');

            $td.eq(0).addClass('sticky-left col-no');
            $td.eq(1).addClass('sticky-left-2 col-name');
            $td.eq(2).addClass('col-filing-date');
            $td.eq(3).addClass('col-inclusive-date');
            $td.eq(4).addClass('col-purpose');
            $td.eq(5).addClass('col-target');
            $td.eq(6).addClass('col-approver');
        });

        if (overtimeTable) {
            overtimeTable.columns.adjust();
        }
    }

    function initDataTable() {
        if ($.fn.dataTable.isDataTable('#overtimeTable')) {
            $('#overtimeTable').DataTable().destroy();
        }

        $('#overtimeTable tbody').empty();

        overtimeTable = $('#overtimeTable').DataTable({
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
            drawCallback: function () {
                applyDynamicColumnClasses();
                queueStickyHeaderSync();
            },
            initComplete: function () {
                queueStickyHeaderSync();
            }
        });

        window.LeaveCreditDataTableFooter?.bind(overtimeTable);
    }

    function setDefaultDates() {
        const today = new Date();
        const yyyy = today.getFullYear();
        const mm = String(today.getMonth() + 1).padStart(2, '0');
        const dd = String(today.getDate()).padStart(2, '0');
        const todayStr = `${yyyy}-${mm}-${dd}`;

        if (!$('#filterFrom').val()) {
            $('#filterFrom').val(todayStr);
        }

        if (!$('#filterTo').val()) {
            $('#filterTo').val(todayStr);
        }
    }

    function bindEvents() {
        $('#otSearch').on('keyup', function () {
            if (overtimeTable) {
                overtimeTable.search(this.value).draw();
            }
            debounceLoad();
        });

        $('#filterFrom, #filterTo').on('change.reportFilters', function () {
            saveFilters();
            loadOvertime();
        });

        $('#filterStatus, #filterBranch, #filterDepartment').on('change.reportFilters select2:clear.reportFilters', function () {
            saveFilters();
            scheduleOtFilterReload();
        });

        $('#otResetFilters').on('click', function () {
            OT_FILTER_STATE?.clear();
            setDefaultDates();
            $('#filterDepartment').val('').trigger('change.select2');
            $('#filterStatus, #filterBranch').val('').trigger('change.select2');
            saveFilters();
            scheduleOtFilterReload();
        });

        $('#btnPrint').on('click', function () {
            if (!OT_REQUEST_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to download or print overtime request reports.', 'warning');
                } else {
                    alert('You do not have permission to download or print overtime request reports.');
                }
                return;
            }

            window.print();
        });

        $(window).on('resize orientationchange', debounce(function () {
            if (overtimeTable) {
                overtimeTable.columns.adjust();
                queueStickyHeaderSync();
            }
        }, 120));
    }

    function debounceLoad() {
        clearTimeout(loadTimer);
        loadTimer = setTimeout(function () {
            loadOvertime();
        }, 350);
    }

    function loadOvertime() {
        if (!OT_REQUEST_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        if (!OT_REQUEST_ROUTES.list) {
            console.error('Overtime Request list route is missing.');
            renderTable([]);
            return;
        }

        $.ajax({
            url: OT_REQUEST_ROUTES.list,
            type: 'GET',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': OT_REQUEST_CSRF
            },
            data: {
                from: $('#filterFrom').val(),
                to: $('#filterTo').val(),
                status: $('#filterStatus').val(),
                branch: $('#filterBranch').val(),
                department: $('#filterDepartment').val(),
                employee: $('#otSearch').val()
            },
            success: function (response) {
                renderTable(response.data || []);
            },
            error: function (xhr) {
                console.log('OT REQUEST LIST ERROR:', xhr.status, xhr.responseText);
                renderTable([]);
            }
        });
    }

    function restoreFilters() {
        const saved = OT_FILTER_STATE?.load() || {};
        if (saved.from) $('#filterFrom').val(saved.from);
        if (saved.to) $('#filterTo').val(saved.to);
        window.HrmisFilterState?.restoreSelectValue('#filterStatus', saved.status);
        window.HrmisFilterState?.restoreSelectValue('#filterBranch', saved.branch);
        window.HrmisFilterState?.restoreSelectValue('#filterDepartment', saved.department);
        if (saved && Object.keys(saved).length) saveFilters();
    }

    function saveFilters() {
        OT_FILTER_STATE?.save({
            from: $('#filterFrom').val() || '',
            to: $('#filterTo').val() || '',
            status: $('#filterStatus').val() || '',
            branch: $('#filterBranch').val() || '',
            department: $('#filterDepartment').val() || ''
        });
    }

    function renderTable(rows) {
        if (!overtimeTable) return;

        overtimeTable.clear();

        rows.forEach(function (row, index) {
            overtimeTable.row.add([
                `<div class="cell-value">${index + 1}</div>`,
                `<div class="employee-name">${row.employee_name ?? 'EMID: -'}</div>`,
                `<div class="cell-value">${row.filing_date ?? '-'}</div>`,
                `<div class="cell-value">${row.inclusive_date ?? '-'}</div>`,
                `<div class="purpose-text">${row.purpose ?? '-'}</div>`,
                `<div class="target-text">${row.target ?? '-'}</div>`,
                `<div class="approver-text">${row.approver ?? '-'}</div>`,
                printAction(row.id)
            ]);
        });

        overtimeTable.draw(false);

        const keyword = $('#otSearch').val();
        if (keyword) {
            overtimeTable.search(keyword).draw(false);
        }

        queueStickyHeaderSync();
    }

    window.loadDtrFilingOverTimeRequest = loadOvertime;

    function printAction(id) {
        if (!OT_REQUEST_PERMISSIONS.formPrint || !OT_REQUEST_ROUTES.print) return '';
        return `<div class="text-end"><a target="_blank" class="btn btn-sm btn-outline-primary" href="${String(OT_REQUEST_ROUTES.print).replace('__ID__', id)}"><i class="bi bi-printer"></i></a></div>`;
    }

})(jQuery);
