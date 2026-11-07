(function () {
    'use strict';

    var C = window.travelPassAdminConfig;
    if (!C) return;
    var FILTER_STATE = window.HrmisFilterState && window.HrmisFilterState.create(C.filterState || {});

    var isSubmitting = false;
    var travelPassTable = null;
    var scheduleTravelPassFilterReload = window.HrmisFilterState && window.HrmisFilterState.createReloadScheduler
        ? window.HrmisFilterState.createReloadScheduler(function () { load(); })
        : function () { load(); };

    function url(template, id) {
        return template.replace('__ID__', id);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function badge(status) {
        var value = String(status || 'pending').toLowerCase();
        var color = value === 'approved' ? 'success' : (value === 'rejected' ? 'danger' : 'warning text-dark');
        var label = value === 'rejected' ? 'Disapproved' : value;
        return '<span class="badge bg-' + color + '">' + escapeHtml(label) + '</span>';
    }

    function formatDate(value) {
        var raw = String(value || '');
        var match = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);

        if (match) {
            return match[2] + '/' + match[3] + '/' + match[1];
        }

        return raw;
    }

    function dtDom() {
        return "<'dt-scroll'tr>";
    }

    function footerHost() {
        return document.querySelector('.dt-bottom-host[data-table-host="tpAdminTable"]');
    }

    function footerInfoText(info) {
        if (!info || info.recordsDisplay === 0) {
            return 'Showing 0 to 0 of 0 entries';
        }

        return 'Showing ' + (info.start + 1) + ' to ' + info.end + ' of ' + info.recordsDisplay + ' entries';
    }

    function pageButtons(currentPage, totalPages) {
        var pages = [];
        var start = Math.max(0, currentPage - 1);
        var end = Math.min(totalPages - 1, currentPage + 1);

        for (var page = start; page <= end; page++) {
            pages.push(page);
        }

        return pages;
    }

    function renderFooter() {
        if (travelPassTable && window.LeaveCreditDataTableFooter) {
            window.LeaveCreditDataTableFooter.bind(travelPassTable);
            return;
        }

        var host = footerHost();
        if (!host || !travelPassTable) return;

        var info = travelPassTable.page.info();
        var currentLength = travelPassTable.page.len();
        var currentPage = info.page;
        var totalPages = Math.max(info.pages, 1);
        var pageMarkup = pageButtons(currentPage, totalPages).map(function (page) {
            var active = page === currentPage ? ' is-active' : '';
            return '<button type="button" class="dt-page-btn' + active + '" data-page="' + page + '">' + (page + 1) + '</button>';
        }).join('');

        host.innerHTML =
            '<div class="dt-bottom">' +
                '<div class="dt-footer__length">' +
                    '<label class="dt-footer__label">' +
                        '<select class="dt-footer__select form-select form-select-sm" data-role="length">' +
                            '<option value="10" ' + (currentLength === 10 ? 'selected' : '') + '>10</option>' +
                            '<option value="25" ' + (currentLength === 25 ? 'selected' : '') + '>25</option>' +
                            '<option value="50" ' + (currentLength === 50 ? 'selected' : '') + '>50</option>' +
                            '<option value="100" ' + (currentLength === 100 ? 'selected' : '') + '>100</option>' +
                        '</select>' +
                        '<span>entries per page</span>' +
                    '</label>' +
                '</div>' +
                '<div class="dt-footer__info">' + footerInfoText(info) + '</div>' +
                '<div class="dt-footer__paginate">' +
                    '<button type="button" class="dt-page-btn ' + (currentPage <= 0 ? 'is-disabled' : '') + '" data-page="first" ' + (currentPage <= 0 ? 'disabled' : '') + '>&laquo;</button>' +
                    '<button type="button" class="dt-page-btn ' + (currentPage <= 0 ? 'is-disabled' : '') + '" data-page="prev" ' + (currentPage <= 0 ? 'disabled' : '') + '>&lsaquo;</button>' +
                    pageMarkup +
                    '<button type="button" class="dt-page-btn ' + (currentPage >= totalPages - 1 ? 'is-disabled' : '') + '" data-page="next" ' + (currentPage >= totalPages - 1 ? 'disabled' : '') + '>&rsaquo;</button>' +
                    '<button type="button" class="dt-page-btn ' + (currentPage >= totalPages - 1 ? 'is-disabled' : '') + '" data-page="last" ' + (currentPage >= totalPages - 1 ? 'disabled' : '') + '>&raquo;</button>' +
                '</div>' +
            '</div>';

        host.querySelector('[data-role="length"]').addEventListener('change', function () {
            travelPassTable.page.len(Number(this.value)).draw();
        });

        host.querySelectorAll('[data-page]').forEach(function (button) {
            button.addEventListener('click', function () {
                var target = this.getAttribute('data-page');

                if (target === 'first') return travelPassTable.page('first').draw('page');
                if (target === 'prev') return travelPassTable.page('previous').draw('page');
                if (target === 'next') return travelPassTable.page('next').draw('page');
                if (target === 'last') return travelPassTable.page('last').draw('page');

                travelPassTable.page(Number(target)).draw('page');
            });
        });
    }

    function notify(icon, title, message) {
        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            Swal.fire({ icon: icon, title: title, text: message, confirmButtonText: 'OK' });
            return;
        }
        window.alert(message);
    }

    function load() {
        saveFilters();
        $.get(C.list, {
            from: $('#tpFrom').val(),
            to: $('#tpTo').val(),
            status: $('#tpStatus').val(),
            branch_id: $('#tpBranch').val(),
            department_id: $('#tpDepartment').val()
        }, function (response) {
            var table = $('#tpAdminTable').DataTable();
            if (!table) return;
            table.clear();
            (response.data || []).forEach(function (row) {
                table.row.add([
                    escapeHtml(formatDate(row.travel_date || row.created_at || '')),
                    escapeHtml(row.employee ? row.employee.full_name || '' : ''),
                    escapeHtml(row.branch ? row.branch.name || '' : ''),
                    escapeHtml(row.driver || ''),
                    escapeHtml(row.vehicle_plate || ''),
                    badge(row.status),
                    '<div class="d-flex gap-1 justify-content-end">' +
                        '<a target="_blank" class="btn btn-sm btn-outline-primary" href="' + url(C.print, row.id) + '">' +
                            '<i class="bi bi-printer"></i> Print' +
                        '</a>' +
                    '</div>'
                ]);
            });
            table.draw();
        }).fail(function (xhr) {
            notify('error', 'Unable to Load Travel Passes', xhr.responseJSON ? xhr.responseJSON.message : 'Please refresh and try again.');
        });
    }

    function settings() {
        var branchId = $('#tpSettingsForm [name=branch_id]').val();
        if (!branchId) return;
        $.get(C.settings, { branch_id: branchId }, function (response) {
            var data = response.data || {};
            Object.entries(data).forEach(function (_a) {
                var key = _a[0], value = _a[1];
                var element = $('#tpSettingsForm [name=' + key + ']');
                if (element.is(':checkbox')) {
                    element.prop('checked', !!value);
                } else {
                    element.val(value);
                }
            });
        }).fail(function (xhr) {
            notify('error', 'Unable to Load Settings', xhr.responseJSON ? xhr.responseJSON.message : 'Please select a valid branch and try again.');
        });
    }

    function resetForm() {
        $('#tpSettingsForm')[0].reset();
        $('#tpSettingsForm [name=branch_id]').val($('#tpSettingsForm [name=branch_id] option:first').val());
    }

    $(function () {
        travelPassTable = $('#tpAdminTable').DataTable({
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
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-end' }
            ],
            language: { emptyTable: 'No travel pass records found.' },
            drawCallback: function () {
                renderFooter();
            },
            initComplete: function () {
                renderFooter();
            }
        });
        window.LeaveCreditDataTableFooter?.bind(travelPassTable);

        if ($.fn.select2) {
            $('#tpStatus').select2({
                width: '100%',
                dropdownParent: $('#travelorder'),
                placeholder: 'All Status',
                allowClear: true
            });
            $('#tpBranch').select2({
                width: '100%',
                dropdownParent: $('#travelorder'),
                placeholder: 'All Branches',
                allowClear: true
            });
            $('#tpDepartment').select2({
                width: '100%',
                dropdownParent: $('#travelorder'),
                placeholder: 'All Departments',
                allowClear: true
            });
        }

        restoreFilters();

        $('#tpFrom, #tpTo').on('change.travelPassFilters', function () {
            load();
        });

        $('#tpStatus, #tpBranch, #tpDepartment').on('change.travelPassFilters select2:clear.travelPassFilters', function () {
            saveFilters();
            scheduleTravelPassFilterReload();
        });

        $('#tpResetFilters').on('click.travelPassFilters', function () {
            FILTER_STATE && FILTER_STATE.clear();
            $('#tpFrom, #tpTo').val('');
            $('#tpStatus, #tpBranch, #tpDepartment').val('').trigger('change.select2');
            saveFilters();
            scheduleTravelPassFilterReload();
        });

        $('#tpSearch').on('input.travelPassTable', function () {
            travelPassTable.search(this.value).draw();
        });

        $(window).on('resize.travelPassTable orientationchange.travelPassTable', function () {
            if (travelPassTable) {
                travelPassTable.columns.adjust();
                renderFooter();
            }
        });

        $('#tpSettings').off('.travelPassSettings');
        $('#tpSettingsForm').off('.travelPassSettings');
        $('#tpSettingsForm [name=branch_id]').off('.travelPassSettings');
        $('#tpSaveBtn').off('.travelPassSettings');

        $('#tpSettings').on('shown.bs.modal.travelPassSettings', function () {
            isSubmitting = false;
            $('#tpSaveBtn').prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i> Save');
            var defaultBranch = $('#tpSettingsForm [name=branch_id] option:first').val();
            if (!defaultBranch) {
                $('#tpSettingsForm [name=branch_id]').val($('#tpSettingsForm [name=branch_id] option:first').next().val());
            }
            settings();
        });

        $('#tpSettings').on('hidden.bs.modal.travelPassSettings', function () {
            isSubmitting = false;
            resetForm();
        });

        $('#tpSettingsForm [name=branch_id]').on('change.travelPassSettings', function () {
            settings();
        });

        $('#tpSettingsForm').on('submit.travelPassSettings', function (event) {
            event.preventDefault();
        });

        $('#tpSaveBtn').on('click.travelPassSettings', function () {
            if (isSubmitting) return;
            var form = document.getElementById('tpSettingsForm');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            isSubmitting = true;
            var btn = $('#tpSaveBtn');
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');
            $.post(C.save, $('#tpSettingsForm').serialize())
                .done(function (response) {
                    notify('success', 'Settings Saved', response.message || 'Travel pass print settings saved.');
                    bootstrap.Modal.getInstance(document.getElementById('tpSettings')).hide();
                })
                .fail(function (xhr) {
                    notify('error', 'Unable to Save Settings', xhr.responseJSON ? xhr.responseJSON.message || 'Please check the form and try again.' : 'Server error. Please try again.');
                })
                .always(function () {
                    isSubmitting = false;
                    btn.prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i> Save');
                });
        });

        load();
    });

    function restoreFilters() {
        var saved = FILTER_STATE ? (FILTER_STATE.load() || {}) : {};
        if (saved.from) $('#tpFrom').val(saved.from);
        if (saved.to) $('#tpTo').val(saved.to);
        window.HrmisFilterState?.restoreSelectValue('#tpStatus', saved.status);
        window.HrmisFilterState?.restoreSelectValue('#tpBranch', saved.branch);
        window.HrmisFilterState?.restoreSelectValue('#tpDepartment', saved.department);
        $('#tpStatus, #tpBranch, #tpDepartment').trigger('change.select2');
        if (saved && Object.keys(saved).length) saveFilters();
    }

    function saveFilters() {
        if (!FILTER_STATE) return;
        FILTER_STATE.save({
            from: $('#tpFrom').val() || '',
            to: $('#tpTo').val() || '',
            status: $('#tpStatus').val() || '',
            branch: $('#tpBranch').val() || '',
            department: $('#tpDepartment').val() || ''
        });
    }

})();
