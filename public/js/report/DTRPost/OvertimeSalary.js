const OVERTIME_SALARY_CFG = window.pageConfig || {};
const OVERTIME_SALARY_ROUTES = OVERTIME_SALARY_CFG.routes || {};
const OVERTIME_SALARY_PERMISSIONS = OVERTIME_SALARY_CFG.permissions || {};
const OVERTIME_SALARY_CSRF = OVERTIME_SALARY_CFG.csrfToken || '';

let overtimeTable = null;

$(document).ready(function () {
    const toNum = (value) => {
        const number = Number(String(value ?? 0).replace(/,/g, ''));
        return Number.isNaN(number) ? 0 : number;
    };

    const money = (value) => {
        return toNum(value).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    };

    function initSelect2() {
        const s2 = {
            width: 'resolve',
            dropdownAutoWidth: false
        };

        if (!$.fn.select2) return;

        $('#filterMonth').select2({
            ...s2,
            placeholder: 'All Month',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });

        $('#filterYear').select2({
            ...s2,
            placeholder: 'All Year',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });

        $('#filterCutoff').select2({
            ...s2,
            placeholder: 'All Cutoff',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });

        $('#otBenid').select2({
            ...s2,
            dropdownParent: $('#overtimeModal')
        });

        $('#otMonth').select2({
            ...s2,
            dropdownParent: $('#overtimeModal'),
            minimumResultsForSearch: Infinity
        });

        $('#otYear').select2({
            ...s2,
            dropdownParent: $('#overtimeModal'),
            minimumResultsForSearch: Infinity
        });

        $('#otCutoff').select2({
            ...s2,
            dropdownParent: $('#overtimeModal'),
            minimumResultsForSearch: Infinity
        });
    }

    function applyPermissions() {
        if (!OVERTIME_SALARY_PERMISSIONS.view) {
            $('#otSearch').prop('disabled', true);
        }

        if (!OVERTIME_SALARY_PERMISSIONS.download) {
            $('#btnDownload').prop('disabled', true).hide();
        }

        if (!OVERTIME_SALARY_PERMISSIONS.print) {
            $('#btnPrint').prop('disabled', true).hide();
        }
    }

    function initTable() {
        overtimeTable = $('#overtimeTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: "<'dt-scroll'tr>",
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            columnDefs: [
                {
                    targets: [2],
                    className: 'text-end',
                    render: function (data) {
                        return money(data);
                    }
                },
                {
                    targets: [4],
                    className: 'text-center',
                    orderable: false,
                    searchable: false
                }
            ]
        });

        window.LeaveCreditDataTableFooter?.bind(overtimeTable);
    }

    function ajaxSend(options) {
        if (typeof ajaxRequest === 'function') {
            ajaxRequest({
                method: options.method,
                url: options.url,
                data: options.data,
                successCallback: options.success,
                errorCallback: options.error
            });
            return;
        }

        $.ajax({
            method: options.method,
            url: options.url,
            data: options.data,
            headers: {
                'X-CSRF-TOKEN': OVERTIME_SALARY_CSRF
            },
            success: options.success,
            error: options.error
        });
    }

    function paytypeToUiCutoff(paytype) {
        const value = String(paytype ?? '');
        if (value === '1') return '15';
        if (value === '2') return '30';
        if (value === '3') return '1530';
        if (['4', '5', '6', '7', '8'].includes(value)) return value;
        return '30';
    }

    function getFilters() {
        return {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            cutoff: $('#filterCutoff').val()
        };
    }

    function loadOvertime() {
        if (!OVERTIME_SALARY_PERMISSIONS.view) {
            renderTable([]);
            return;
        }

        $.ajax({
            url: OVERTIME_SALARY_ROUTES.list,
            method: 'GET',
            data: getFilters(),
            success: function (res) {
                if (res.used) {
                    if (res.used.month !== null && res.used.month !== undefined) {
                        $('#filterMonth').val(res.used.month).trigger('change.select2');
                    }

                    if (res.used.year !== null && res.used.year !== undefined) {
                        $('#filterYear').val(res.used.year).trigger('change.select2');
                    }

                    if (res.used.paytype !== null && res.used.paytype !== undefined) {
                        $('#filterCutoff').val(paytypeToUiCutoff(res.used.paytype)).trigger('change.select2');
                    }
                }

                renderTable(res.data || []);
            },
            error: function (xhr) {
                console.log('OT LIST ERROR:', xhr.status, xhr.responseText);
                renderTable([]);
            }
        });
    }

    function buildActionButtons(row) {
        const safeJson = JSON.stringify(row).replace(/'/g, '&apos;');
        const employeeName = String(row.employee_name ?? '').replace(/'/g, "\\'");
        const buttons = [];

        if (OVERTIME_SALARY_PERMISSIONS.update) {
            buttons.push(`
                <button class="btn btn-sm btn-outline-success me-1 ot-action-btn btn-edit-ot"
                    title="Edit"
                    data-ot='${safeJson}'>
                    <i class="fas fa-edit"></i>
                </button>
            `);
        }

        if (OVERTIME_SALARY_PERMISSIONS.delete) {
            buttons.push(`
                <button class="btn btn-sm btn-outline-danger ot-action-btn"
                    title="Delete"
                    onclick="deleteOvertime(${row.ot_id}, '${employeeName}')">
                    <i class="fas fa-trash"></i>
                </button>
            `);
        }

        return buttons.join('');
    }

    function renderTable(rows) {
        overtimeTable.clear();

        rows.forEach((row, index) => {
            overtimeTable.row.add([
                index + 1,
                row.employee_name ?? '',
                toNum(row.amount ?? 0),
                row.benefit_name ?? 'N/A',
                buildActionButtons(row)
            ]);
        });

        overtimeTable.draw();
    }

    function openEditModal(ot) {
        if (!OVERTIME_SALARY_PERMISSIONS.update) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to update overtime salary.'
                });
            }
            return;
        }

        $('#OvertimeForm')[0].reset();
        $('#OvertimeModalTitle').text('Update Overtime');
        $('#OvertimeModalSubmit').html('<i class="fas fa-save me-1"></i> Post');

        $('#OvertimeEmployeeName').text(ot.employee_name ?? 'Employee');
        $('#OvertimeForm input[name="id"]').val(ot.ot_id);
        $('#otBenid').val(ot.benid ?? '').trigger('change.select2');
        $('#otAmount').val(toNum(ot.amount ?? 0));
        $('#otMonth').val(String(ot.paymon ?? '01').padStart(2, '0')).trigger('change.select2');
        $('#otYear').val(String(ot.payyr ?? new Date().getFullYear())).trigger('change.select2');
        $('#otCutoff').val(paytypeToUiCutoff(ot.paytype)).trigger('change.select2');

        $('#overtimeModal').modal('show');
    }

    function handleFormSubmit(event) {
        event.preventDefault();

        if (!OVERTIME_SALARY_PERMISSIONS.update) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to update overtime salary.'
                });
            }
            return;
        }

        const payload = {
            id: $('#OvertimeForm input[name="id"]').val(),
            benid: $('#otBenid').val(),
            amount: $('#otAmount').val(),
            month: $('#otMonth').val(),
            year: $('#otYear').val(),
            cutoff: $('#otCutoff').val()
        };

        ajaxSend({
            method: 'POST',
            url: OVERTIME_SALARY_ROUTES.update,
            data: payload,
            success: function (res) {
                if (res?.success) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Saved!',
                            text: res.message || 'Updated',
                            timer: 1500,
                            showConfirmButton: false
                        });
                    }

                    $('#overtimeModal').modal('hide');
                    loadOvertime();
                } else if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Update failed'
                    });
                }
            },
            error: function (err) {
                const message = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Server Error',
                        text: message
                    });
                }

                console.error(err);
            }
        });
    }

    function handlePrint() {
        if (!OVERTIME_SALARY_PERMISSIONS.print) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to print this report.'
                });
            }
            return;
        }

        window.print();
    }

    function handleDownload() {
        if (!OVERTIME_SALARY_PERMISSIONS.download) {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Unauthorized',
                    text: 'You do not have permission to download this report.'
                });
            }
            return;
        }

        const params = new URLSearchParams({
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            cutoff: $('#filterCutoff').val()
        });

        window.location.href = `${OVERTIME_SALARY_ROUTES.download}?${params.toString()}`;
    }

    function bindEvents() {
        $('#otSearch').on('keyup', function () {
            overtimeTable.search(this.value).draw();
        });

        $('#filterMonth, #filterYear, #filterCutoff').on('change', function () {
            loadOvertime();
        });

        $('#btnPrint').on('click', function () {
            handlePrint();
        });

        $('#btnDownload').on('click', function () {
            handleDownload();
        });

        $(document).on('click', '.btn-edit-ot', function () {
            const ot = $(this).data('ot');
            openEditModal(ot);
        });

        $('#OvertimeForm').on('submit', handleFormSubmit);
    }

    initSelect2();
    applyPermissions();
    initTable();
    bindEvents();
    loadOvertime();
});

function deleteOvertime(id, name = '') {
    if (!OVERTIME_SALARY_PERMISSIONS.delete) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'warning',
                title: 'Unauthorized',
                text: 'You do not have permission to delete overtime salary.'
            });
        }
        return;
    }

    const doDelete = () => {
        if (typeof ajaxRequest === 'function') {
            ajaxRequest({
                method: 'POST',
                url: OVERTIME_SALARY_ROUTES.delete,
                data: { id: id },
                successCallback: function (res) {
                    if (res?.success) {
                        Swal?.fire?.({
                            icon: 'success',
                            title: 'Deleted!',
                            timer: 1200,
                            showConfirmButton: false
                        });

                        if ($.fn.dataTable.isDataTable('#overtimeTable')) {
                            $('#filterMonth, #filterYear, #filterCutoff').trigger('change');
                        } else {
                            location.reload();
                        }
                    } else {
                        Swal?.fire?.({
                            icon: 'error',
                            title: 'Oops...',
                            text: res.message || 'Delete failed'
                        });
                    }
                },
                errorCallback: function (err) {
                    const message = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
                    Swal?.fire?.({
                        icon: 'error',
                        title: 'Server Error',
                        text: message
                    });
                    console.error(err);
                }
            });
            return;
        }

        $.ajax({
            method: 'POST',
            url: OVERTIME_SALARY_ROUTES.delete,
            data: { id: id },
            headers: {
                'X-CSRF-TOKEN': OVERTIME_SALARY_CSRF
            },
            success: function (res) {
                if (res?.success) {
                    Swal?.fire?.({
                        icon: 'success',
                        title: 'Deleted!',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    if ($.fn.dataTable.isDataTable('#overtimeTable')) {
                        $('#filterMonth, #filterYear, #filterCutoff').trigger('change');
                    } else {
                        location.reload();
                    }
                } else {
                    Swal?.fire?.({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Delete failed'
                    });
                }
            },
            error: function (err) {
                const message = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
                Swal?.fire?.({
                    icon: 'error',
                    title: 'Server Error',
                    text: message
                });
                console.error(err);
            }
        });
    };

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'warning',
            title: 'Delete Overtime?',
            html: `
                <div class="text-start">
                    <div><strong>${name || '-'}</strong></div>
                    <div class="mt-2 text-muted">This action cannot be undone.</div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'Yes, delete',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then((result) => {
            if (!result.isConfirmed) return;
            doDelete();
        });
    } else if (confirm('Delete overtime?')) {
        doDelete();
    }
}

window.deleteOvertime = deleteOvertime;
