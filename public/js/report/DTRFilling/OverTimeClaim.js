(function ($) {
    'use strict';

    const OT_CLAIM_CFG = window.dtrFilingOverTimeClaimConfig || {};
    const OT_CLAIM_ROUTES = OT_CLAIM_CFG.routes || {};
    const OT_CLAIM_PERMISSIONS = OT_CLAIM_CFG.permissions || {};
    const OT_CLAIM_CSRF = OT_CLAIM_CFG.csrfToken || '';

    let overtimeTable = null;
    let reloadTimer = null;
    let stickySyncFrame = null;

    $(document).ready(function () {
        applyPermissions();
        initDataTable();
        setDefaultDates();
        bindEvents();

        if (OT_CLAIM_PERMISSIONS.view) {
            overtimeTable.ajax.reload();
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
        if (!OT_CLAIM_PERMISSIONS.print) {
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
                renderFooter();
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
            $td.eq(4).addClass('col-accomplishment');
        });

        if (overtimeTable) {
            overtimeTable.columns.adjust();
        }
    }

    function initDataTable() {
        $.fn.dataTable.ext.errMode = 'none';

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
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: "<'dt-scroll'tr>",
            language: {
                emptyTable: 'No data available in table'
            },

            ajax: function (data, callback) {
                const from = $('#filterFrom').val();
                const to = $('#filterTo').val();

                if (!OT_CLAIM_PERMISSIONS.view || !from || !to || !OT_CLAIM_ROUTES.list) {
                    if (!OT_CLAIM_ROUTES.list) {
                        console.error('Overtime Claim list route is missing.');
                    }

                    callback({
                        draw: data.draw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: []
                    });
                    return;
                }

                $.ajax({
                    url: OT_CLAIM_ROUTES.list,
                    type: 'GET',
                    dataType: 'json',
                    headers: {
                        'X-CSRF-TOKEN': OT_CLAIM_CSRF
                    },
                    data: {
                        draw: data.draw,
                        start: data.start,
                        length: data.length,
                        from: from,
                        to: to,
                        employee: $('#otSearch').val()
                    },
                    success: function (response) {
                        callback(response);
                    },
                    error: function (xhr) {
                        console.log('OT CLAIM LIST ERROR:', xhr.status, xhr.responseText);
                        callback({
                            draw: data.draw,
                            recordsTotal: 0,
                            recordsFiltered: 0,
                            data: []
                        });
                    }
                });
            },

            columns: [
                {
                    data: null,
                    render: function (data, type, row, meta) {
                        return `<div class="cell-value">${meta.settings._iDisplayStart + meta.row + 1}</div>`;
                    }
                },
                {
                    data: 'employee_name',
                    defaultContent: 'EMID: -',
                    render: function (data) {
                        return `<div class="employee-name">${data ?? 'EMID: -'}</div>`;
                    }
                },
                {
                    data: 'filing_date',
                    defaultContent: '-',
                    render: function (data) {
                        return `<div class="cell-value">${data ?? '-'}</div>`;
                    }
                },
                {
                    data: 'inclusive_date',
                    defaultContent: '-',
                    render: function (data) {
                        return `<div class="cell-value">${data ?? '-'}</div>`;
                    }
                },
                {
                    data: 'accomplishment',
                    defaultContent: '-',
                    render: function (data) {
                        return `<div class="accomplishment-text">${data ?? '-'}</div>`;
                    }
                },
                {
                    data: 'approver',
                    defaultContent: '-',
                    render: function (data) {
                        return `<div class="approver-text">${data || '-'}</div>`;
                    }
                },
                {
                    data: 'id',
                    searchable: false,
                    render: function (id) {
                        if (!OT_CLAIM_PERMISSIONS.formPrint || !OT_CLAIM_ROUTES.print) return '';
                        return `<div class="text-end"><a target="_blank" class="btn btn-sm btn-outline-primary" href="${String(OT_CLAIM_ROUTES.print).replace('__ID__', id)}"><i class="bi bi-printer"></i></a></div>`;
                    }
                }
            ],

            drawCallback: function () {
                applyDynamicColumnClasses();
                queueStickyHeaderSync();
            },
            initComplete: function () {
                queueStickyHeaderSync();
            }
        });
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
            debounceReload();
        });

        $('#filterFrom, #filterTo').on('change', function () {
            overtimeTable.ajax.reload();
        });

        $('#btnPrint').on('click', function () {
            if (!OT_CLAIM_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to print this report.', 'warning');
                } else {
                    alert('You do not have permission to print this report.');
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

    function debounceReload() {
        clearTimeout(reloadTimer);
        reloadTimer = setTimeout(function () {
            overtimeTable.ajax.reload();
        }, 400);
    }

    window.loadDtrFilingOverTimeClaim = function () {
        if (overtimeTable) {
            overtimeTable.ajax.reload();
        }
    };

})(jQuery);
