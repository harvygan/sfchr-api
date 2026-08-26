const USERNAME_CFG = window.usernameConfig || {};
const PERM = USERNAME_CFG.permissions || {};
const USERNAME_ROUTES = USERNAME_CFG.routes || {};
const USERNAME_CSRF = USERNAME_CFG.csrfToken || '';

let userTable;
let USER_CACHE = [];
let USER_ROLES = [];
let USER_POSITIONS = [];

$(document).ready(function () {
    userTable = $('#userTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom:
            "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        columnDefs: [
            { targets: 0, orderable: false, searchable: false, className: 'text-center' },
            { targets: 6, orderable: false, searchable: false, className: 'text-end' }
        ],
        drawCallback: function () {
            const api = this.api();
            const start = api.page.info().start;

            api.column(0, { page: 'current' }).nodes().each(function (cell, i) {
                cell.innerHTML = start + i + 1;
            });
        }
    });

    if (PERM.view) {
        loadUsers();
    }

    $('#userSearch').on('keyup', function () {
        userTable.search(this.value).draw();
    });

    $('#btnAddUser').on('click', function () {
        openUserModal(null);
    });

    $('#userTable tbody').on('click', '.btn-edit', function () {
        const id = $(this).data('id');
        const row = USER_CACHE.find(u => String(u.id) === String(id));
        if (!row) return;
        openUserModal(row);
    });

    $('#userTable tbody').on('click', '.btn-delete', function () {
        const id = $(this).data('id');
        const row = USER_CACHE.find(u => String(u.id) === String(id));
        if (!row) return;
        deleteUser(row.id, row.username ?? '');
    });

    $('#userForm').on('submit', function (e) {
        e.preventDefault();
        saveUser();
    });
});

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function loadUsers() {
    ajaxRequest({
        method: 'GET',
        url: USERNAME_ROUTES.load,
        data: null,
        successCallback: function (res) {
            if (!res.success) return;

            USER_CACHE = res.data?.users || [];
            USER_ROLES = res.data?.levels || [];
            USER_POSITIONS = res.data?.positions || [];

            fillRoles(USER_ROLES, 'backoffice');
            fillPositions(USER_POSITIONS);
            renderUsers(USER_CACHE);
        }
    });
}

function fillPositions(positions) {
    const $select = $('#u_position_id');
    $select.empty().append('<option value="" disabled selected>Select Position</option>');
    positions.forEach(position => {
        $select.append(`<option value="${position.id}">${escapeHtml(position.title)}</option>`);
    });
}

function fillRoles(roles, context = 'backoffice') {
    const $sel = $('#u_role');
    $sel.empty().append('<option value="" disabled selected>Select user role</option>');

    roles.filter(r => {
        if (context === 'employee') return r.is_employee_role === true || r.is_employee_role === 1;
        if (context === 'backoffice') return r.is_employee_role === false || r.is_employee_role === 0;
        return false;
    }).forEach(r => {
        $sel.append(`<option value="${escapeHtml(r.name)}">${escapeHtml(r.name)}</option>`);
    });
}

function renderUsers(rows) {
    userTable.clear().draw();

    const data = rows.map(r => {
        const username = escapeHtml(r.username);
        const fullname = escapeHtml(r.fullname);
        const position = escapeHtml(r.position);
        const roleName = escapeHtml(r.role_name);
        const context = r.account_context === 'employee'
            ? '<span class="badge bg-primary">Employee Pages</span>'
            : (r.account_context === 'backoffice'
                ? '<span class="badge bg-secondary">Back Office</span>'
                : '<span class="badge bg-warning text-dark">Unresolved</span>');

        let actions = `<div class="d-flex justify-content-end gap-1">`;

        if (PERM.edit) {
            actions += `
                <button class="btn btn-sm btn-outline-success action-btn btn-edit" title="Edit" data-id="${r.id}">
                    <i class="fa fa-edit"></i>
                </button>
            `;
        }

        if (PERM.del) {
            actions += `
                <button class="btn btn-sm btn-outline-danger action-btn btn-delete" title="Delete" data-id="${r.id}">
                    <i class="fa fa-trash"></i>
                </button>
            `;
        }

        actions += `</div>`;

        return [
            '',
            username,
            fullname,
            position,
            context,
            roleName,
            actions
        ];
    });

    userTable.rows.add(data).draw();
}

function openUserModal(row = null) {
    $('#userForm')[0].reset();
    $('#u_id').val('');
    const accountContext = row ? row.account_context : 'backoffice';
    fillRoles(USER_ROLES, accountContext);
    $('#u_context_badge')
        .toggleClass('bg-primary', accountContext === 'employee')
        .toggleClass('bg-secondary', accountContext === 'backoffice')
        .toggleClass('bg-warning text-dark', accountContext !== 'employee' && accountContext !== 'backoffice')
        .text(accountContext === 'employee' ? 'Employee Pages' : (accountContext === 'backoffice' ? 'Back Office' : 'Unresolved'));

    const isEdit = !!row;
    const isResolved = accountContext === 'employee' || accountContext === 'backoffice';
    $('#userModalSubmit').prop('disabled', isEdit && !isResolved);

    if (isEdit) {
        $('#userModalTitle').text('Edit Record');
        $('#u_id').val(row.id);
        $('#u_role').val(row.role_name ?? '');
        $('#u_fullname').val(row.fullname ?? '');
        $('#u_position_id').val(row.position_id ?? '');
        $('#u_username').val(row.username ?? '');
        $('#pwNote').show();

        $('#u_pass').prop('required', false);
        $('#u_pass2').prop('required', false);

        if (!isResolved) {
            $('#u_role').prop('disabled', true);
            $('#userModalSubmit').prop('disabled', true);
        } else if (!PERM.assign) {
            $('#u_role').prop('disabled', true);
        } else {
            $('#u_role').prop('disabled', false);
            $('#userModalSubmit').prop('disabled', false);
        }
    } else {
        $('#userModalSubmit').prop('disabled', false);
        $('#userModalTitle').text('Add Record');
        $('#pwNote').hide();

        $('#u_pass').prop('required', true);
        $('#u_pass2').prop('required', true);

        if (!PERM.assign) {
            Swal.fire('Not allowed', 'You do not have permission to assign roles.', 'warning');
            return;
        }

        $('#u_role').prop('disabled', false);
    }

    $('#userModal').modal('show');
}

function saveUser() {
    const isUpdate = $('#u_id').val() !== '';

    if (isUpdate && !PERM.edit) {
        Swal.fire('Not allowed', 'You do not have permission to edit users.', 'warning');
        return;
    }

    if (!isUpdate && !PERM.create) {
        Swal.fire('Not allowed', 'You do not have permission to create users.', 'warning');
        return;
    }

    const url = isUpdate ? USERNAME_ROUTES.update : USERNAME_ROUTES.create;

    ajaxRequest({
        method: isUpdate ? 'PUT' : 'POST',
        url: url,
        data: $('#userForm').serialize(),
        successCallback: function (res) {
            if (!res.success) {
                Swal.fire('Error', res.message || 'Failed', 'error');
                return;
            }

            Swal.fire({
                icon: 'success',
                title: res.message || 'Saved',
                timer: 1200,
                showConfirmButton: false
            });

            $('#userModal').modal('hide');
            loadUsers();
        },
        errorCallback: function (xhr) {
            if (xhr.status === 403) {
                Swal.fire('Forbidden', 'You are not allowed to do that.', 'error');
                return;
            }

            if (xhr.status === 409) {
                Swal.fire('Conflict', xhr.responseJSON?.message || 'Conflict', 'warning');
                return;
            }

            if (xhr.status === 422 && xhr.responseJSON?.errors) {
                const errs = xhr.responseJSON.errors;
                Swal.fire('Validation', errs[Object.keys(errs)[0]][0], 'warning');
                return;
            }

            if (xhr.status === 422) {
                Swal.fire('Validation', xhr.responseJSON?.message || 'Validation failed.', 'warning');
                return;
            }

            Swal.fire('Server Error', 'Something went wrong.', 'error');
        }
    });
}

function deleteUser(id, username) {
    if (!PERM.del) {
        Swal.fire('Not allowed', 'You do not have permission to delete users.', 'warning');
        return;
    }

    Swal.fire({
        icon: 'warning',
        title: 'Delete user?',
        html: `<b>${escapeHtml(username)}</b>`,
        showCancelButton: true,
        confirmButtonText: 'Delete',
        cancelButtonText: 'Cancel',
        reverseButtons: true
    }).then(r => {
        if (!r.isConfirmed) return;

        ajaxRequest({
            method: 'POST',
            url: USERNAME_ROUTES.delete,
            data: { _token: USERNAME_CSRF, id: id },
            successCallback: function (res) {
                if (res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted',
                        timer: 1200,
                        showConfirmButton: false
                    });
                    loadUsers();
                } else {
                    Swal.fire('Error', res.message || 'Delete failed', 'error');
                }
            },
            errorCallback: function (xhr) {
                if (xhr.status === 403) {
                    Swal.fire('Forbidden', 'You are not allowed to delete users.', 'error');
                    return;
                }

                Swal.fire('Error', 'Delete failed', 'error');
            }
        });
    });
}
