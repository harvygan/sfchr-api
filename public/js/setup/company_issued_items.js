let companyItemsTable;

$(document).ready(function () {
  companyItemsTable = $('#companyItemsTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom:
      "<'dt-scroll'tr>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    columnDefs: [
      { targets: 4, className: 'text-end' },
      { targets: 5, className: 'text-center' },
      { targets: 6, orderable: false, searchable: false, className: 'text-end' }
    ]
  });

  loadCompanyItems();

  $('#companyItemSearch').on('keyup', function () {
    companyItemsTable.search(this.value).draw();
  });

  $('#companyItemForm').on('submit', function (e) {
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};

    $.each(formArray, function (_, field) {
      formData[field.name] = field.value;
    });

    const isUpdate = formData.id && formData.id !== '';
    const url = isUpdate ? window.companyItemRoutes.update : window.companyItemRoutes.create;
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function (res) {
        if (!res.status) {
          Swal.fire('Error', res.message || 'Unable to save item.', 'error');
          return;
        }

        $('#companyItemModal').modal('hide');
        $('#companyItemModal').one('hidden.bs.modal', function () {
          Swal.fire({
            icon: 'success',
            title: isUpdate ? 'Item Updated!' : 'Item Saved!',
            text: res.message,
            timer: 1800,
            showConfirmButton: false
          });

          loadCompanyItems();
        });
      },
      errorCallback: function (xhr) {
        let message = xhr?.responseJSON?.message || 'Something went wrong.';

        if (xhr?.status === 422 && xhr.responseJSON?.errors) {
          message = Object.values(xhr.responseJSON.errors)
            .flat()
            .join('\n');
        }

        Swal.fire('Error', message, 'error');
      }
    });
  });
});

function loadCompanyItems() {
  ajaxRequest({
    method: 'GET',
    url: window.companyItemRoutes.load,
    data: null,
    successCallback: function (response) {
      parseCompanyItems(response.data?.items || []);
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load company items.', 'error');
    }
  });
}

function parseCompanyItems(items) {
  companyItemsTable.clear().draw();

  if (!items || !items.length) {
    return;
  }

  const rows = items.map(function (row, index) {
    const safeRow = JSON.stringify(row).replace(/'/g, '&#39;');
    const statusBadge = row.is_active
      ? '<span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>'
      : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Inactive</span>';

    const actions = `
      <button class="btn btn-sm btn-outline-success me-1" title="Edit" onclick='openCompanyItemModal(${safeRow})'>
        <i class="fas fa-edit"></i>
      </button>
      <button class="btn btn-sm btn-outline-danger" title="Delete" onclick="deleteCompanyItem(${row.id}, '${escapeSingleQuote(row.item_name || '')}')">
        <i class="fas fa-trash"></i>
      </button>
    `;

    return [
      index + 1,
      row.item_name || '',
      row.category || '-',
      row.description || '-',
      moneyFormat(row.default_value),
      statusBadge,
      actions
    ];
  });

  companyItemsTable.rows.add(rows).draw();
}

function openCompanyItemModal(item = null) {
  $('#companyItemForm')[0].reset();

  if (item) {
    $('#companyItemModalTitle').text('Update Company Item');
    $('#companyItemModalSubmit').html('<i class="fas fa-save me-1"></i> Update Item');
    $('#companyItemForm input[name="id"]').val(item.id ?? '');
    $('#companyItemForm input[name="item_name"]').val(item.item_name ?? '');
    $('#companyItemForm input[name="category"]').val(item.category ?? '');
    $('#companyItemForm textarea[name="description"]').val(item.description ?? '');
    $('#companyItemForm input[name="default_value"]').val(item.default_value ?? '');
    $('#companyItemForm select[name="is_active"]').val(String(item.is_active ? 1 : 0));
  } else {
    $('#companyItemModalTitle').text('Add Company Item');
    $('#companyItemModalSubmit').html('<i class="fas fa-save me-1"></i> Save Item');
    $('#companyItemForm input[name="id"]').val('');
    $('#companyItemForm select[name="is_active"]').val('1');
  }

  $('#companyItemModal').modal('show');
}

function deleteCompanyItem(id, itemName = '') {
  Swal.fire({
    icon: 'warning',
    title: 'Delete Company Item?',
    html: `
      <div class="text-start">
        <div><strong>Item:</strong> ${itemName || '-'}</div>
        <div class="mt-2 text-muted">This action cannot be undone.</div>
      </div>
    `,
    showCancelButton: true,
    confirmButtonText: 'Yes, delete',
    cancelButtonText: 'Cancel',
    reverseButtons: true
  }).then((result) => {
    if (!result.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: window.companyItemRoutes.delete,
      data: { id: id },
      successCallback: function (res) {
        if (!res.status) {
          Swal.fire('Error', res.message || 'Delete failed.', 'error');
          return;
        }

        Swal.fire({
          icon: 'success',
          title: 'Deleted!',
          text: res.message || 'Item deleted.',
          timer: 1800,
          showConfirmButton: false
        });

        loadCompanyItems();
      },
      errorCallback: function (xhr) {
        Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to delete item.', 'error');
      }
    });
  });
}

function moneyFormat(value) {
  const number = parseFloat(value ?? 0);
  return number.toLocaleString(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

function escapeSingleQuote(value) {
  return String(value ?? '').replace(/'/g, "\\'");
}

window.openCompanyItemModal = openCompanyItemModal;
window.deleteCompanyItem = deleteCompanyItem;
