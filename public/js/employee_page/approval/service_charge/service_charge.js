const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const PERMISSIONS = CFG.permissions || {};

let table;
let modal;
let selectedId = null;

$(function () {
    modal = new bootstrap.Modal(document.getElementById('scaModal'));
    if ($.fn.select2) $('#scaStatus').select2({ width: '170px' });
    table = $('#scaTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        columnDefs: [{ targets: [4], className: 'text-end' }, { targets: [6], className: 'text-center', orderable: false }]
    });
    bindEvents();
    loadRows();
});

function bindEvents() {
    $('#scaSearch').on('keyup', function () { table.search(this.value).draw(); });
    $('#scaStatus').on('change', loadRows);
    $('#scaTable tbody').on('click', '.btn-view', function () { showRow($(this).data('id')); });
    $('#btnScaApprove').on('click', function () { approve(selectedId); });
    $('#btnScaDisapprove').on('click', function () { disapprove(selectedId); });
}

function ajax(options) {
    return $.ajax({ method: options.method || 'GET', url: options.url, data: options.data || {}, headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' } });
}

function route(template, id) { return String(template || '').replace('__ID__', id); }
function escapeHtml(value) { return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;'); }
function money(value) { return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function badge(status) {
    const value = String(status || 'pending');
    const cls = value === 'approved' ? 'bg-success' : value === 'department_approved' ? 'bg-info text-dark' : value === 'disapproved' ? 'bg-danger' : value === 'cancelled' ? 'bg-secondary' : 'bg-warning text-dark';
    const label = value === 'department_approved' ? 'Department Approved' : value.charAt(0).toUpperCase() + value.slice(1);
    return `<span class="badge ${cls}">${escapeHtml(label)}</span>`;
}

function loadRows() {
    ajax({ url: ROUTES.list, data: { status: $('#scaStatus').val() } }).done(function (res) {
        table.clear();
        (res.data || []).forEach(function (row) {
            table.row.add([
                escapeHtml(row.employee_name || ''),
                escapeHtml(row.department || ''),
                escapeHtml(row.filing_date || ''),
                escapeHtml(row.payroll_period_text || ''),
                money(row.service_charge_amount),
                badge(row.status),
                `<button type="button" class="btn btn-outline-primary btn-sm btn-view" data-id="${row.id}"><i class="bi bi-eye"></i> View</button>`
            ]);
        });
        table.draw(false);
    });
}

function showRow(id) {
    ajax({ url: route(ROUTES.show, id) }).done(function (res) {
        const row = res.data || {};
        selectedId = row.id;
        $('#scaDetails').html(`
          <div class="row g-3">
            <div class="col-md-6"><strong>Employee:</strong><br>${escapeHtml(row.employee_name || '')}</div>
            <div class="col-md-6"><strong>Department:</strong><br>${escapeHtml(row.department || '')}</div>
            <div class="col-md-6"><strong>Payroll Period:</strong><br>${escapeHtml(row.payroll_period_text || '')}</div>
            <div class="col-md-6"><strong>Amount:</strong><br>${money(row.service_charge_amount)}</div>
            <div class="col-md-6"><strong>Status:</strong><br>${badge(row.status)}</div>
            <div class="col-md-6"><strong>Department Approver:</strong><br>${escapeHtml(row.department_approver || '—')}</div>
            <div class="col-12"><strong>Reason:</strong><br>${escapeHtml(row.reason || '')}</div>
            <div class="col-12"><strong>Remarks:</strong><br>${escapeHtml(row.remarks || '')}</div>
          </div>
        `);
        $('#btnScaApprove').toggle(Boolean(PERMISSIONS.approve && row.can_approve));
        $('#btnScaDisapprove').toggle(Boolean(PERMISSIONS.disapprove && row.can_disapprove));
        modal.show();
    });
}

function approve(id) {
    ajax({ method: 'POST', url: route(ROUTES.approve, id), data: { _token: CSRF } }).done(function (res) {
        Swal.fire('Approved', res.message || 'Service charge approved.', 'success');
        modal.hide();
        loadRows();
    });
}

function disapprove(id) {
    const openReasonDialog = function () {
        Swal.fire({
            title: 'Disapprove service charge',
            input: 'textarea',
            inputLabel: 'Reason',
            inputPlaceholder: 'Enter the reason for disapproval',
            inputAttributes: { 'aria-label': 'Reason for disapproval' },
            inputValidator: value => !String(value || '').trim() ? 'Reason is required.' : undefined,
            showCancelButton: true,
            didOpen: function () {
                Swal.getInput()?.focus();
            }
        }).then(function (result) {
            if (!result.isConfirmed) return;
            ajax({ method: 'POST', url: route(ROUTES.disapprove, id), data: { reason: result.value, _token: CSRF } }).done(function (res) {
                Swal.fire('Disapproved', res.message || 'Service charge disapproved.', 'success');
                loadRows();
            });
        });
    };

    const detailsModal = document.getElementById('scaModal');
    if (detailsModal?.classList.contains('show')) {
        $('#scaModal').one('hidden.bs.modal', openReasonDialog);
        modal.hide();
        return;
    }

    openReasonDialog();
}
