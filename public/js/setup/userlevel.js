const UL_CFG = window.userLevelConfig || {};
const UL_ROUTES = UL_CFG.routes || {};
const UL_ROUTE_TEMPLATES = UL_CFG.routeTemplates || {};
const UL_PERMS = UL_CFG.permissions || {};
const UL_CSRF = UL_CFG.csrfToken || '';

let ulTable;

$(document).ready(function () {
  ulTable = $('#ulTable').DataTable({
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
    { targets: 3, orderable: false, searchable: false, className: 'text-end' }
  ],
  drawCallback: function () {
    const api = this.api();
    const start = api.page.info().start;

    api.column(0, { page: 'current' }).nodes().each(function (cell, i) {
      cell.innerHTML = start + i + 1;
    });
  }
});

  loadRoles();

  $('#ulSearch').on('keyup', function () {
    ulTable.search($('#ulSearch').val()).draw();
  });

  $('#levelForm').on('submit', function (e) {
    e.preventDefault();
    saveRole();
  });

  $('#privForm').on('submit', function (e) {
    e.preventDefault();
    savePrivileges();
  });

  $(document).on('change', '.js-select-all', function () {
    const target = $(this).data('target');
    const checked = $(this).is(':checked');
    $(target).find('input.permission-input').prop('checked', checked).trigger('change');
  });

  $(document).on('change', '.group-select-all', function () {
    const pageKey = $(this).data('page');
    const checked = $(this).is(':checked');
    $(`.permission-checkbox[data-page="${pageKey}"]`).prop('checked', checked);
  });

  $(document).on('change', 'input[name="permissions[]"], .header-checkbox-master', function () {
    $('[id^="sa_pages_"]').each(function () {
      const group = this.id.replace('sa_pages_', '');
      syncSelectAll(`#pages_${group}`, `#${this.id}`);
    });

    const pageKey = $(this).data('page');
    if (pageKey) {
      syncGroupSelectAll(pageKey);
    }
  });
});

function syncSelectAll(containerSel, selectAllSel) {
  const $c = $(containerSel);
  const $sa = $(selectAllSel);

  const total = $c.find('input.permission-input').length;
  if (total === 0) {
    $sa.prop('checked', false);
    return;
  }

  const checked = $c.find('input.permission-input:checked').length;
  $sa.prop('checked', total === checked);
}

function syncGroupSelectAll(pageKey) {
  const total = $(`.permission-checkbox[data-page="${pageKey}"]`).length;
  const checked = $(`.permission-checkbox[data-page="${pageKey}"]:checked`).length;

  const $sa = $(`.group-select-all[data-page="${pageKey}"]`);
  if (total === 0) {
    $sa.prop('checked', false);
    return;
  }

  $sa.prop('checked', total === checked);
}

function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function normalizeKey(value) {
  return String(value || '')
    .trim()
    .toLowerCase()
    .replace(/\s+/g, '_');
}

function loadRoles() {
  ajaxRequest({
    method: 'GET',
    url: UL_ROUTES.load,
    data: null,
    successCallback: function (res) {
      if (res.success) renderRoles(res.data.levels || []);
    }
  });
}

function renderRoles(rows) {
  ulTable.clear().draw();

  const data = rows.map(r => {
    const resolved = r.is_employee_role === true || r.is_employee_role === false
      || r.is_employee_role === 1 || r.is_employee_role === 0;
    const actions = `
      <div class="d-flex justify-content-end gap-1">
        ${UL_PERMS.editRoles ? `
          <button class="btn btn-sm btn-outline-success action-btn" title="Edit"
            onclick='openLevelModal(${JSON.stringify(r)})'>
            <i class="fa fa-edit"></i>
          </button>
        ` : ''}

        ${UL_PERMS.assignPermissions && resolved ? `
          <button class="btn btn-sm btn-outline-primary action-btn" title="Privileges"
            onclick="openPrivileges(${r.id}, '${String(r.name ?? '').replace(/'/g, "\\'")}')">
            <i class="fas fa-user-shield"></i>
          </button>
        ` : ''}

        ${UL_PERMS.deleteRoles ? `
          <button class="btn btn-sm btn-outline-danger action-btn" title="Delete"
            onclick="deleteRole(${r.id}, '${String(r.name ?? '').replace(/'/g, "\\'")}')">
            <i class="fa fa-trash"></i>
          </button>
        ` : ''}
      </div>
    `;

    return [
      '',
      escapeHtml(r.name),
      !resolved
        ? '<span class="badge bg-warning text-dark">Unresolved</span>'
        : (r.is_employee_role
          ? '<span class="badge bg-primary">Employee Pages</span>'
          : '<span class="badge bg-secondary">Back Office</span>'),
      actions
    ];
  });

  ulTable.rows.add(data).draw();
}

function openLevelModal(row = null) {
  $('#levelForm')[0].reset();
  $('#role_id').val('');
  $('#confirm_context_change').val('0');
  $('#is_employee_role').prop('checked', false);
  $('#levelModalTitle').text(row ? 'Edit Role' : 'Add Role');

  if (row) {
    $('#role_id').val(row.id);
    $('#role_name').val(row.name ?? '');
    $('#is_employee_role').prop('checked', Boolean(row.is_employee_role));
  }

  $('#levelModal').modal('show');
}

function saveRole() {
  const isUpdate = $('#role_id').val() !== '';

  ajaxRequest({
    method: isUpdate ? 'PUT' : 'POST',
    url: isUpdate ? UL_ROUTES.update : UL_ROUTES.create,
    data: $('#levelForm').serialize(),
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

      $('#levelModal').modal('hide');
      loadRoles();
    },
    errorCallback: function (xhr) {
      if (xhr.status === 409 && xhr.responseJSON?.requires_confirmation) {
        const items = xhr.responseJSON?.incompatible_permissions || [];
        const names = items.slice(0, 10).map(p => escapeHtml(p.name)).join('<br>');
        Swal.fire({
          icon: 'warning',
          title: 'Change role context?',
          html: `${escapeHtml(xhr.responseJSON.message || '')}${names ? `<hr><small>${names}</small>` : ''}`,
          showCancelButton: true,
          confirmButtonText: 'Change context and remove permissions'
        }).then(result => {
          if (!result.isConfirmed) return;
          $('#confirm_context_change').val('1');
          saveRole();
        });
        return;
      }

      if (xhr.status === 409) {
        Swal.fire('Conflict', xhr.responseJSON?.message || 'Role context conflict', 'warning');
        return;
      }

      if (xhr.status === 422 && xhr.responseJSON?.errors) {
        const k = Object.keys(xhr.responseJSON.errors)[0];
        Swal.fire('Validation', xhr.responseJSON.errors[k][0], 'warning');
        return;
      }

      if (xhr.status === 422) {
        Swal.fire('Validation', xhr.responseJSON?.message || 'Validation failed', 'warning');
        return;
      }

      Swal.fire('Server Error', 'Something went wrong.', 'error');
    }
  });
}

function deleteRole(role_id, name) {
  Swal.fire({
    icon: 'warning',
    title: 'Delete role?',
    html: `<b>${name}</b>`,
    showCancelButton: true,
    confirmButtonText: 'Delete',
    cancelButtonText: 'Cancel',
    reverseButtons: true
  }).then(r => {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: UL_ROUTES.delete,
      data: { _token: UL_CSRF, role_id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted',
            timer: 1200,
            showConfirmButton: false
          });
          loadRoles();
        } else {
          Swal.fire('Error', res.message || 'Delete failed', 'error');
        }
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed', 'error');
      }
    });
  });
}

function openPrivileges(role_id, name) {
  const url = UL_ROUTE_TEMPLATES.privileges.replace(':id', role_id);

  ajaxRequest({
    method: 'GET',
    url: url,
    successCallback: function (res) {
      if (!res.success) return;

      const assigned = new Set(res.data.assigned || []);
      const perms = res.data.permissions || [];
      const incompatible = res.data.incompatible_assigned || [];
      const unresolved = res.data.unresolved_permissions || [];

      $('#priv_role_id').val(role_id);
      $('#privTitle').text(`Privileges - ${name}`);
      $('#privSub').text(res.data.role_context === 'employee'
        ? 'Employee Pages role: Employee and shared permissions'
        : 'Back Office role: Admin and shared permissions');

      if (incompatible.length || unresolved.length) {
        const incompatibleNames = incompatible.map(p => escapeHtml(p.fname || p.name)).join(', ');
        const unresolvedNames = unresolved.map(p => escapeHtml(p.fname || p.name)).join(', ');
        const details = [
          incompatible.length ? `${incompatible.length} incompatible assigned permission(s): ${incompatibleNames}` : '',
          unresolved.length ? `${unresolved.length} unresolved permission(s) are unavailable for assignment: ${unresolvedNames}` : ''
        ].filter(Boolean).join('<br>');
        $('#privIntegrityWarning')
          .removeClass('d-none')
          .html(`<strong>Integrity warning:</strong> ${details}`);
      } else {
        $('#privIntegrityWarning').addClass('d-none').empty();
      }

      $('#pages-sections').empty();
      $('#perms-sections').empty();

      const headers = perms
        .filter(p => (p.sub_group || '').toLowerCase() === 'header')
        .map(p => ({
          id: p.id,
          group: normalizeKey(p.group),
          label: p.fname || p.sub_name || p.name || p.group
        }));

      const headerMap = new Map(headers.map(h => [h.group, h]));
      perms.forEach(p => {
        const group = normalizeKey(p.group);
        if (!group || headerMap.has(group)) return;
        headerMap.set(group, {
          id: null,
          group,
          label: p.group || p.sub_name || 'Other'
        });
      });
      const uniqueHeaders = Array.from(headerMap.values());

      uniqueHeaders.forEach(h => {
        const checked = h.id && assigned.has(h.id) ? 'checked' : '';
        const headerControl = h.id ? `
                <input class="form-check-input header-checkbox-master"
                  type="checkbox"
                  name="permissions[]"
                  value="${h.id}"
                  data-perm-id="${h.id}"
                  id="header_pages_${h.id}"
                  ${checked}>
                <label for="header_pages_${h.id}">${escapeHtml(h.label)}</label>
        ` : `<span>${escapeHtml(h.label)}</span>`;

        $('#pages-sections').append(`
          <div class="priv-section" data-group="${escapeHtml(h.group)}">
            <div class="priv-title">
              <div class="header-perm">
                ${headerControl}
              </div>

              <div class="priv-actions">
                <div class="form-check">
                  <input class="form-check-input js-select-all"
                    type="checkbox"
                    id="sa_pages_${escapeHtml(h.group)}"
                    data-target="#pages_${escapeHtml(h.group)}">
                  <label class="form-check-label" for="sa_pages_${escapeHtml(h.group)}">Select All</label>
                </div>
              </div>
            </div>

            <div class="priv-grid" id="pages_${escapeHtml(h.group)}"></div>
          </div>
        `);
      });

      uniqueHeaders.forEach(h => {
        $('#perms-sections').append(`
          <div class="priv-section" data-group="${escapeHtml(h.group)}">
            <div class="priv-title">
              <span>${escapeHtml(h.label)}</span>
            </div>

            <div id="perms_${escapeHtml(h.group)}"></div>
          </div>
        `);
      });

      perms.forEach(p => {
        const group = normalizeKey(p.group);
        const sub = normalizeKey(p.sub_group);

        if (sub !== 'page') return;
        if (!$(`#pages_${group}`).length) return;

        const label = p.fname || p.sub_name || p.name || '';
        if (!label) return;

        const checked = assigned.has(p.id) ? 'checked' : '';

        $(`#pages_${group}`).append(`
          <div class="priv-item">
            <input class="form-check-input permission-input"
              type="checkbox"
              name="permissions[]"
              value="${p.id}"
              id="p_${p.id}"
              ${checked}>
            <label for="p_${p.id}">${escapeHtml(label)}</label>
          </div>
        `);
      });

      const permMap = {};

      perms.forEach(p => {
        const group = normalizeKey(p.group);
        const sub = normalizeKey(p.sub_group);

        if (sub !== 'permission') return;
        if (!group) return;

        const page = p.sub_name || 'Other';

        if (!permMap[group]) permMap[group] = {};
        if (!permMap[group][page]) permMap[group][page] = [];
        permMap[group][page].push(p);
      });

      Object.keys(permMap).forEach(group => {
        if (!$(`#perms_${group}`).length) return;

        Object.keys(permMap[group]).forEach(page => {
          const permsForPage = permMap[group][page];
          const uniquePerms = Array.from(new Map(permsForPage.map(x => [x.name, x])).values());
          const pageKey = `${group}_${normalizeKey(page)}`;

          const pageSection = $(`
            <div class="priv-section" style="margin:0 0 12px 0;">
              <div class="priv-title">
                <span>${escapeHtml(page)}</span>
                <div class="priv-actions">
                  <div class="form-check">
                    <input class="form-check-input group-select-all"
                      type="checkbox"
                      id="sa_group_${pageKey}"
                      data-page="${pageKey}">
                    <label class="form-check-label" for="sa_group_${pageKey}">Select All</label>
                  </div>
                </div>
              </div>
              <div class="priv-grid" data-page="${pageKey}"></div>
            </div>
          `);

          uniquePerms.forEach(p => {
            const checked = assigned.has(p.id) ? 'checked' : '';
            pageSection.find('.priv-grid').append(`
              <div class="priv-item">
                <input class="form-check-input permission-checkbox"
                  type="checkbox"
                  name="permissions[]"
                  value="${p.id}"
                  data-page="${pageKey}"
                  id="p_${p.id}"
                  ${checked}>
                <label for="p_${p.id}">${escapeHtml(p.fname || p.name)}</label>
              </div>
            `);
          });

          $(`#perms_${group}`).append(pageSection);
          syncGroupSelectAll(pageKey);
        });
      });

      uniqueHeaders.forEach(h => {
        syncSelectAll(`#pages_${h.group}`, `#sa_pages_${h.group}`);
      });

      $('#privModal').modal('show');
    }
  });
}

function savePrivileges() {
  ajaxRequest({
    method: 'POST',
    url: UL_ROUTES.savePrivileges,
    data: $('#privForm').serialize(),
    successCallback: function (res) {
      if (res.success) {
        Swal.fire({
          icon: 'success',
          title: res.message || 'Saved',
          timer: 1200,
          showConfirmButton: false
        });
        $('#privModal').modal('hide');
      } else {
        Swal.fire('Error', res.message || 'Failed', 'error');
      }
    },
    errorCallback: function (xhr) {
      if (xhr.status === 422) {
        const details = xhr.responseJSON?.incompatible_permissions || [];
        const names = details.map(p => escapeHtml(p.name)).join('<br>');
        Swal.fire('Invalid permissions', `${escapeHtml(xhr.responseJSON?.message || 'Validation failed')}${names ? `<hr>${names}` : ''}`, 'warning');
        return;
      }
      Swal.fire('Error', 'Failed to save privileges', 'error');
    }
  });
}

window.openLevelModal = openLevelModal;
window.openPrivileges = openPrivileges;
window.deleteRole = deleteRole;
