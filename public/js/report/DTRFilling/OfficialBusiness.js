(function ($) {
    'use strict';

    const OB_CFG = window.dtrFilingOfficialBusinessConfig || {};
    const OB_ROUTES = OB_CFG.routes || {};
    const OB_PERMISSIONS = OB_CFG.permissions || {};
    const OB_CSRF = OB_CFG.csrfToken || '';

    let obTable = null;
    let loadTimer = null;
    let stickySyncFrame = null;

    $(document).ready(function () {
        initSelect2();
        applyPermissions();
        initDataTable();
        setDefaultDates();
        bindEvents();

        if (OB_PERMISSIONS.view) {
            loadOB();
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
        if (!OB_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function footerHost() {
        return document.querySelector('.dt-bottom-host[data-table-host="obTable"]');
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
        if (!obTable) return;

        const host = footerHost();
        if (!host) return;

        const info = obTable.page.info();
        const currentLength = obTable.page.len();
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
                obTable.page.len(Number(this.value)).draw();
            });
        }

        host.querySelectorAll('[data-page]').forEach(function (button) {
            button.addEventListener('click', function () {
                const target = this.getAttribute('data-page');

                if (target === 'first') {
                    obTable.page('first').draw('page');
                    return;
                }

                if (target === 'prev') {
                    obTable.page('previous').draw('page');
                    return;
                }

                if (target === 'next') {
                    obTable.page('next').draw('page');
                    return;
                }

                if (target === 'last') {
                    obTable.page('last').draw('page');
                    return;
                }

                obTable.page(Number(target)).draw('page');
            });
        });
    }

    function syncStickyHeader() {
        const table = document.getElementById('obTable');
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
        $('#obTable tbody tr').each(function () {
            const $td = $(this).find('td');

            $td.eq(0).addClass('sticky-left col-no');
            $td.eq(1).addClass('sticky-left-2 col-name');
            $td.eq(2).addClass('col-date-filed');
            $td.eq(3).addClass('col-purpose');
            $td.eq(4).addClass('col-effectivity');
            $td.eq(5).addClass('col-am');
            $td.eq(6).addClass('col-am');
            $td.eq(7).addClass('col-pm');
            $td.eq(8).addClass('col-pm');
            $td.eq(9).addClass('col-superior');
            $td.eq(10).addClass('col-action text-end');
        });

        if (obTable) {
            obTable.columns.adjust();
        }
    }

    function initDataTable() {
        if ($.fn.dataTable.isDataTable('#obTable')) {
            $('#obTable').DataTable().destroy();
        }

        $('#obTable tbody').empty();

        obTable = $('#obTable').DataTable({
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
                { targets: [5, 6, 7, 8], className: 'text-center' },
                { targets: [10], orderable: false, searchable: false, className: 'text-end' }
            ],
            drawCallback: function () {
                applyDynamicColumnClasses();
                queueStickyHeaderSync();
            },
            initComplete: function () {
                queueStickyHeaderSync();
            }
        });

        window.LeaveCreditDataTableFooter?.bind(obTable);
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
            console.warn('Unable to set default OB dates:', error);
        }
    }

    function bindEvents() {
        $('#obSearch').on('keyup', function () {
            if (obTable) {
                obTable.search(this.value).draw();
            }
            debounceLoad();
        });

        $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', function () {
            loadOB();
        });

        $('#btnPrint').on('click', function () {
            if (!OB_PERMISSIONS.print) {
                if (typeof swal === 'function') {
                    swal('Unauthorized', 'You do not have permission to print this report.', 'warning');
                } else {
                    alert('You do not have permission to print this report.');
                }
                return;
            }

            window.print();
        });

        $('#obTable tbody').on('click', '.btn-print-field-work', function () {
            if (!OB_PERMISSIONS.fieldWorkPrint) {
                return;
            }

            window.openPrintPreview(routeWithId(OB_ROUTES.fieldWorkPrint, $(this).data('id')), 'Official Business Preview');
        });

        $('#obTable tbody').on('click', '.btn-view-field-work', function () {
            if (!OB_PERMISSIONS.view || !OB_ROUTES.fieldWorkView) {
                return;
            }

            showOfficialBusinessDetails($(this).data('id'));
        });

        $(window).on('resize orientationchange', debounce(function () {
            if (obTable) {
                obTable.columns.adjust();
                queueStickyHeaderSync();
            }
        }, 120));
    }

    function debounceLoad() {
        clearTimeout(loadTimer);
        loadTimer = setTimeout(function () {
            loadOB();
        }, 350);
    }

    function loadOB() {
        if (!OB_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        if (!OB_ROUTES.list) {
            console.error('Official Business list route is missing.');
            renderTable([]);
            return;
        }

        $.ajax({
            url: OB_ROUTES.list,
            type: 'GET',
            dataType: 'json',
            headers: {
                'X-CSRF-TOKEN': OB_CSRF
            },
            data: {
                date_from: $('#filterFrom').val(),
                date_to: $('#filterTo').val(),
                branch: $('#filterBranch').val(),
                department: $('#filterDepartment').val(),
                employee: $('#obSearch').val()
            },
            success: function (response) {
                renderTable(response.data || []);
            },
            error: function (xhr) {
                console.log('OB LIST ERROR:', xhr.status, xhr.responseText);
                renderTable([]);
            }
        });
    }

    function renderTable(rows) {
        if (!obTable) return;

        obTable.clear();

        rows.forEach(function (row, index) {
            const viewAction = OB_PERMISSIONS.view && OB_ROUTES.fieldWorkView
                ? `
                    <button type="button"
                            class="btn btn-sm btn-outline-primary btn-view-field-work"
                            data-id="${escapeHtml(row.id ?? '')}"
                            title="View Official Business"
                            aria-label="View Official Business">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                `
                : '';
            const printAction = OB_PERMISSIONS.fieldWorkPrint
                ? `
                    <button type="button"
                            class="btn btn-sm btn-success btn-print-field-work"
                            data-id="${escapeHtml(row.id ?? '')}"
                            title="Print Official Business"
                            aria-label="Print Official Business">
                        <i class="bi bi-printer" aria-hidden="true"></i>
                    </button>
                `
                : `
                    <span class="btn btn-sm btn-outline-secondary"
                          title="Print requires Print Field Work Form or Download Official Business Report permission."
                          aria-label="Print permission required">
                        <i class="bi bi-lock"></i>
                    </span>
                `;
            const actions = [viewAction, printAction].filter(Boolean).join(' ')
                || '<span class="text-muted small">No action</span>';

            obTable.row.add([
                `<div class="cell-value">${index + 1}</div>`,
                `<div class="employee-name">${row.employee_name ?? ''}</div>`,
                `<div class="cell-value">${row.date_filed ?? ''}</div>`,
                `<div class="purpose-text">${row.purpose ?? ''}</div>`,
                `<div class="cell-value">${row.effectivity ?? ''}</div>`,
                `<div class="cell-value">${row.am_in ?? ''}</div>`,
                `<div class="cell-value">${row.am_out ?? ''}</div>`,
                `<div class="cell-value">${row.pm_in ?? ''}</div>`,
                `<div class="cell-value">${row.pm_out ?? ''}</div>`,
                `<div class="superior-text">${row.department_approver ?? ''}</div>`,
                `<div class="d-flex justify-content-end gap-1">${actions}</div>`
            ]);
        });

        obTable.draw(false);

        const keyword = $('#obSearch').val();
        if (keyword) {
            obTable.search(keyword).draw(false);
        }

        queueStickyHeaderSync();
    }

    function routeWithId(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function showOfficialBusinessDetails(id) {
        const modalElement = document.getElementById('obReportViewModal');
        const modalTitle = document.getElementById('obReportViewTitle');
        const modalSubtitle = document.getElementById('obReportViewSubtitle');
        const modalBody = document.getElementById('obReportViewBody');
        const printButton = document.getElementById('obReportViewPrint');
        const printPermissionHint = document.getElementById('obReportViewPrintPermissionHint');

        if (!modalElement || !modalBody || typeof bootstrap === 'undefined') {
            console.error('Official Business detail modal is unavailable.');
            return;
        }

        modalTitle.textContent = 'Official Business Details';
        modalSubtitle.textContent = `Loading record #${id}...`;
        modalBody.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm me-2" role="status"></span>Loading official business details...</div>';
        if (printButton) {
            printButton.classList.toggle('d-none', !OB_PERMISSIONS.fieldWorkPrint);
            printButton.dataset.id = id;
        }
        if (printPermissionHint) {
            printPermissionHint.classList.toggle('d-none', OB_PERMISSIONS.fieldWorkPrint);
        }
        bootstrap.Modal.getOrCreateInstance(modalElement).show();

        $.ajax({
            url: routeWithId(OB_ROUTES.fieldWorkView, id),
            type: 'GET',
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': OB_CSRF }
        })
            .done(function (response) {
                if (!response?.status || !response?.data) {
                    modalBody.innerHTML = '<div class="alert alert-warning mb-0">The official business record could not be loaded.</div>';
                    return;
                }

                renderOfficialBusinessDetails(response.data, modalTitle, modalSubtitle, modalBody);
            })
            .fail(function (xhr) {
                const message = xhr?.responseJSON?.message || 'Unable to load this official business record.';
                modalBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(message)}</div>`;
            });
    }

    function renderOfficialBusinessDetails(data, title, subtitle, body) {
        const employee = data.employee || {};
        const rows = (Array.isArray(data.rows) ? data.rows : []).filter(function (row) {
            return row && (row.date || row.destination_from || row.destination_to);
        });

        title.textContent = `Official Business #${data.id}`;
        subtitle.textContent = data.date_filed ? `Filed ${data.date_filed}` : 'Filed date unavailable';

        const displayValue = value => escapeHtml(value || '\u2014');

        const itineraryRows = rows.length
            ? rows.map(function (row) {
                return `<tr>
                    <td>${escapeHtml(row.date || '—')}</td>
                    <td>${escapeHtml(row.destination_from || '—')}</td>
                    <td>${escapeHtml(row.destination_to || '—')}</td>
                    <td>${escapeHtml(row.am_in || '—')}</td>
                    <td>${escapeHtml(row.am_out || '—')}</td>
                    <td>${escapeHtml(row.pm_in || '—')}</td>
                    <td>${escapeHtml(row.pm_out || '—')}</td>
                    <td>${escapeHtml(row.remarks || '—')}</td>
                </tr>`;
            }).join('')
            : '<tr><td class="text-center text-muted py-4" colspan="8">No daily schedule or destination details were recorded.</td></tr>';

        body.innerHTML = `
            <div class="ob-report-overview">
                <section class="ob-report-person-card">
                    <span class="ob-report-person-icon" aria-hidden="true"><i class="bi bi-person-badge"></i></span>
                    <div class="ob-report-person-copy">
                        <span class="ob-report-detail-label">Employee</span>
                        <h6>${displayValue(employee.name)}</h6>
                        <div class="ob-report-person-meta">
                            <span><i class="bi bi-building" aria-hidden="true"></i>${displayValue(employee.department)}</span>
                            <span><i class="bi bi-briefcase" aria-hidden="true"></i>${displayValue(employee.position)}</span>
                        </div>
                    </div>
                </section>
                <section class="ob-report-approver-card">
                    <span class="ob-report-detail-label">Department Approver</span>
                    <div class="ob-report-detail-value">${displayValue(data.department_approver)}</div>
                </section>
            </div>

            <div class="ob-report-purpose-grid">
                <section class="ob-report-purpose-card">
                    <span class="ob-report-detail-label">Purpose</span>
                    <p>${displayValue(data.purpose)}</p>
                </section>
                <section class="ob-report-effectivity-card">
                    <span class="ob-report-detail-label">Effectivity</span>
                    <div class="ob-report-detail-value"><i class="bi bi-calendar3" aria-hidden="true"></i>${displayValue(data.effectivity)}</div>
                </section>
            </div>

            <section class="ob-report-itinerary-section">
                <div class="ob-report-section-heading">
                    <div>
                        <h6>Daily schedule &amp; destinations</h6>
                        <span>Routes and work hours by date</span>
                    </div>
                    <span class="ob-report-day-count">${rows.length} ${rows.length === 1 ? 'day' : 'days'}</span>
                </div>
                <div class="table-responsive ob-report-itinerary-wrap">
                    <table class="table table-sm table-hover align-middle mb-0 ob-report-itinerary">
                        <thead class="table-light"><tr>
                            <th>Date</th><th>From</th><th>To</th><th>AM In</th><th>AM Out</th><th>PM In</th><th>PM Out</th><th>Remarks</th>
                        </tr></thead>
                        <tbody>${itineraryRows}</tbody>
                    </table>
                </div>
            </section>`;
    }

    $('#obReportViewPrint').on('click', function () {
        if (!OB_PERMISSIONS.fieldWorkPrint) {
            return;
        }

        window.openPrintPreview(routeWithId(OB_ROUTES.fieldWorkPrint, $(this).data('id')), 'Official Business Preview');
    });

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    window.loadDtrFilingOfficialBusiness = loadOB;

})(jQuery);
