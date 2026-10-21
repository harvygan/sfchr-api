let accountTable;

$(document).ready(function () {
  accountTable = $('#accountTable').DataTable({
    processing: true, paging: true, searching: true, ordering: false, lengthChange: true,
    dom: "<'dt-scroll'tr>", pageLength: 10,
    columnDefs: [{ targets: 4, orderable: false, searchable: false, className: 'text-end' }]
  });
  window.LeaveCreditDataTableFooter?.bind(accountTable);
  loadAccounts();

  $('#accountSearch').on('keyup', function () { accountTable.search(this.value).draw(); });

  $('#accountForm').on('submit', function (event) {
    event.preventDefault();
    const formData = Object.fromEntries($(this).serializeArray().map(field => [field.name, field.value]));
    const isUpdate = Boolean(formData.id);

    ajaxRequest({
      method: isUpdate ? 'PUT' : 'POST',
      url: isUpdate ? window.accountRoutes.update : window.accountRoutes.create,
      data: formData,
      successCallback: function (response) {
        if (!response.success) {
          Swal.fire({ icon: 'error', title: 'Unable to save', text: response.message || 'Save failed.' });
          return;
        }
        $('#accountModal').modal('hide');
        Swal.fire({ icon: 'success', title: isUpdate ? 'Account Updated!' : 'Account Saved!', text: response.message, timer: 1800, showConfirmButton: false });
        loadAccounts();
      },
      errorCallback: function (error) {
        const errors = error?.responseJSON?.errors;
        const message = errors ? Object.values(errors).flat().join('\n') : (error?.responseJSON?.message || 'Something went wrong.');
        Swal.fire({ icon: 'error', title: 'Unable to save', text: message });
      }
    });
  });
});

function openAccountModal(account = null) {
  $('#accountForm')[0].reset();
  $('#accountForm input[name="id"]').val(account?.id || '');
  const employeeAssignmentCount = Number(account?.employee_assignment_count || 0);
  const codeIsLocked = Boolean(account?.id) && employeeAssignmentCount > 0;
  $('#accountForm input[name="code"]')
    .val(account?.code || '')
    .prop('readonly', codeIsLocked);
  $('#accountCodeHelp')
    .toggleClass('text-danger', codeIsLocked)
    .text(codeIsLocked
      ? 'This code cannot be changed while it is assigned to one or more employees.'
      : 'Codes are case-insensitive and may be changed only while unassigned.');
  $('#accountForm input[name="name"]').val(account?.name || '');
  $('#accountModalTitle').text(account ? 'Update Account' : 'Add Account');
  $('#accountModalSubmit').html(`<i class="fas fa-save me-1"></i> ${account ? 'Update Account' : 'Save Account'}`);
  $('#accountModal').modal('show');
}

function loadAccounts() {
  ajaxRequest({ method: 'GET', url: window.accountRoutes.load, data: null, successCallback: response => renderAccounts(response?.data?.accounts || []) });
}

function renderAccounts(accounts) {
  accountTable.clear();
  accountTable.rows.add(accounts.map((account, index) => {
    const active = Boolean(account.is_active);
    const actions = `
      ${window.accountPermissions.update ? `<button class="btn btn-sm btn-outline-success me-1" title="Edit" onclick='openAccountModal(${JSON.stringify(account)})'><i class="fas fa-edit"></i></button>` : ''}
      ${window.accountPermissions.manageStatus ? `<button class="btn btn-sm ${active ? 'btn-outline-danger' : 'btn-outline-primary'}" title="${active ? 'Deactivate' : 'Activate'}" onclick="toggleAccountStatus(${account.id}, ${active ? 'false' : 'true'})"><i class="fas ${active ? 'fa-ban' : 'fa-check'}"></i></button>` : ''}`;
    return [index + 1, account.code || '', account.name || account.code || '', `<span class="badge ${active ? 'text-bg-success' : 'text-bg-secondary'}">${active ? 'Active' : 'Inactive'}</span>`, actions];
  })).draw();
}

function toggleAccountStatus(id, active) {
  Swal.fire({
    icon: 'warning', title: active ? 'Activate Account?' : 'Deactivate Account?',
    text: active ? 'This Account will be available in employee and payroll filters.' : 'This Account will no longer be available for payroll filtering.',
    showCancelButton: true, confirmButtonText: active ? 'Yes, activate' : 'Yes, deactivate', reverseButtons: true
  }).then(result => {
    if (!result.isConfirmed) return;
    ajaxRequest({
      method: 'POST', url: window.accountRoutes.status, data: { id, is_active: active ? 1 : 0 },
      successCallback: response => { Swal.fire({ icon: 'success', title: 'Updated!', text: response.message, timer: 1600, showConfirmButton: false }); loadAccounts(); },
      errorCallback: error => Swal.fire({ icon: 'error', title: 'Unable to update', text: error?.responseJSON?.message || 'Status update failed.' })
    });
  });
}

window.openAccountModal = openAccountModal;
window.toggleAccountStatus = toggleAccountStatus;
