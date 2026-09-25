let announcementTable;
let announcementRecords = [];
let announcementEmployeeOptions = [];
let announcementBranchOptions = [];
let announcementDepartmentOptions = [];
let selectedAnnouncementEmployees = new Map();
let announcementModalInstance = null;
let announcementEmployeePickerModalInstance = null;
let returnToAnnouncementModal = false;
let announcementAttachmentPreviewUrls = [];
let selectedAnnouncementFiles = [];
const ANNOUNCEMENT_ATTACHMENT_MAX_BYTES = 100 * 1024 * 1024;

$(document).ready(function () {
  const announcementModalEl = document.getElementById('announcementModal');
  const announcementEmployeePickerModalEl = document.getElementById('announcementEmployeePickerModal');

  announcementModalInstance = announcementModalEl ? new bootstrap.Modal(announcementModalEl) : null;
  announcementEmployeePickerModalInstance = announcementEmployeePickerModalEl ? new bootstrap.Modal(announcementEmployeePickerModalEl) : null;

  announcementTable = $('#announcementTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    columnDefs: [
      { targets: [3, 4, 5], className: 'text-center' },
      { targets: 7, className: 'text-end' }
    ]
  });

  $('#announcementSearch').on('keyup', function () {
    announcementTable.search(this.value).draw();
  });

  $('#announcementMonthFilter, #announcementYearFilter').on('change', loadAnnouncements);

  $('#btnCreateAnnouncement').on('click', () => openAnnouncementModal());
  $('#announcementForm').on('submit', submitAnnouncementForm);
  $(document).on('click', '#announcementAttachmentTrigger', function () {
    $('#announcementAttachmentsInput').trigger('click');
  });
  $('#announcementAttachmentsInput').on('change', function () {
    renderAnnouncementAttachmentUploadPreview(this.files);
  });
  $('#btnOpenAnnouncementEmployeeModal').on('click', function () {
    returnToAnnouncementModal = true;
    announcementModalInstance?.hide();
    setTimeout(() => {
      announcementEmployeePickerModalInstance?.show();
    }, 180);
  });
  $('#btnApplyAnnouncementEmployees').on('click', function () {
    syncSelectedAnnouncementEmployees();
    returnToAnnouncementModal = true;
    announcementEmployeePickerModalInstance?.hide();
  });
  $('#announcementEmployeeBranchFilter, #announcementEmployeeDepartmentFilter').on('change', renderAnnouncementEmployeePickerTable);
  $('#announcementEmployeeSearch').on('keyup', renderAnnouncementEmployeePickerTable);
  $('#announcementSelectAllEmployees').on('change', toggleSelectAllAnnouncementEmployees);

  if (announcementEmployeePickerModalEl) {
    announcementEmployeePickerModalEl.addEventListener('hidden.bs.modal', function () {
      if (returnToAnnouncementModal) {
        returnToAnnouncementModal = false;
        setTimeout(() => {
          announcementModalInstance?.show();
        }, 180);
      }
    });
  }

  loadAnnouncementEmployees();
  loadAnnouncements();
  initAnnouncementSelect2();
});

function initAnnouncementSelect2() {
  if (!$.fn.select2) {
    return;
  }

  const base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  $('#announcementForm select[name="is_active"]').select2({
    ...base,
    minimumResultsForSearch: Infinity,
    dropdownParent: $('#announcementModal')
  });

  $('#announcementEmployeeBranchFilter').select2({
    ...base,
    placeholder: 'All Branch',
    allowClear: true,
    dropdownParent: $('#announcementEmployeePickerModal')
  });

  $('#announcementEmployeeDepartmentFilter').select2({
    ...base,
    placeholder: 'All Department',
    allowClear: true,
    dropdownParent: $('#announcementEmployeePickerModal')
  });

  $('#announcementMonthFilter, #announcementYearFilter').select2({
    ...base,
    minimumResultsForSearch: Infinity
  });
}

function loadAnnouncementEmployees() {
  ajaxRequest({
    method: 'GET',
    url: window.announcementRoutes.employees,
    successCallback: function (response) {
      announcementEmployeeOptions = response.data?.employees || [];
      announcementBranchOptions = response.data?.branches || [];
      announcementDepartmentOptions = response.data?.departments || [];

      fillAnnouncementEmployeeFilters();
      renderAnnouncementEmployeePickerTable();
      syncSelectedAnnouncementEmployees();
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load employees.', 'error');
    }
  });
}

function fillAnnouncementEmployeeFilters() {
  const branchSelect = $('#announcementEmployeeBranchFilter');
  const departmentSelect = $('#announcementEmployeeDepartmentFilter');

  branchSelect.find('option:not(:first)').remove();
  departmentSelect.find('option:not(:first)').remove();

  announcementBranchOptions.forEach((branch) => {
    branchSelect.append(new Option(branch.name, branch.id, false, false));
  });

  announcementDepartmentOptions.forEach((department) => {
    departmentSelect.append(new Option(department.name, department.id, false, false));
  });
}

function loadAnnouncements() {
  const month = $('#announcementMonthFilter').val() || '';
  const year = $('#announcementYearFilter').val() || '';

  ajaxRequest({
    method: 'GET',
    url: window.announcementRoutes.load,
    data: { month, year },
    successCallback: function (response) {
      announcementRecords = response.data?.announcements || [];
      renderAnnouncementTable(announcementRecords);
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load announcements.', 'error');
    }
  });
}

function renderAnnouncementTable(records) {
  announcementTable.clear().draw();

  const rows = records.map((item, index) => {
    const attachmentCount = item.attachments?.length || 0;
    const attachmentHtml = attachmentCount
      ? `<div class="announcement-thumb-grid justify-content-center">${item.attachments.slice(0, 3).map(renderAnnouncementAttachmentPreview).join('')}</div>`
      : '<span class="text-muted">No attachment</span>';
    const statusBadge = item.is_active
      ? '<span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>'
      : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Inactive</span>';

    return [
      index + 1,
      `<div class="fw-semibold">${escapeHtml(item.title || '-')}</div>`,
      escapeHtml(item.description || '-'),
      renderAnnouncementAudienceBadge(item),
      attachmentHtml,
      statusBadge,
      `<div>${escapeHtml(item.posted_at_label || '-')}</div><small class="text-muted">${escapeHtml(item.posted_by_name || '')}</small>`,
      `
        <button type="button" class="btn btn-sm btn-outline-success me-1" onclick="openAnnouncementModal(${item.id})"><i class="fas fa-edit"></i></button>
        <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteAnnouncement(${item.id}, '${escapeQuote(item.title)}')"><i class="fas fa-trash"></i></button>
      `
    ];
  });

  announcementTable.rows.add(rows).draw();
}

function renderAnnouncementAudienceBadge(item) {
  if (item.is_for_all_employees) {
    return '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">All Employees</span>';
  }

  const count = Number(item.audience_count || 0);
  const label = count === 1 ? '1 Employee' : `${count} Employees`;
  return `<span class="badge bg-info-subtle text-info border border-info-subtle">${escapeHtml(label)}</span>`;
}

function openAnnouncementModal(id = null) {
  const form = $('#announcementForm')[0];
  form.reset();
  $('#announcementForm input[name="id"]').val('');
  $('#announcementExistingImages').empty();
  $('#announcementExistingImagesWrap').addClass('d-none');
  selectedAnnouncementEmployees = new Map();
  selectedAnnouncementFiles = [];

  resetAnnouncementAudienceFilters();
  resetAnnouncementAttachmentUploadPreview();

  if (id) {
    const item = announcementRecords.find((record) => Number(record.id) === Number(id));
    if (!item) return;

    $('#announcementModalTitle').text('Update Announcement');
    $('#announcementForm input[name="id"]').val(item.id);
    $('#announcementForm input[name="title"]').val(item.title || '');
    $('#announcementForm textarea[name="description"]').val(item.description || '');
    $('#announcementForm input[name="posted_at"]').val(item.posted_at_input || announcementDateTimeInputValue(item.posted_at));
    $('#announcementForm select[name="is_active"]').val(item.is_active ? '1' : '0').trigger('change');

    if (Array.isArray(item.target_employee_ids) && item.target_employee_ids.length) {
      item.target_employee_ids.forEach((employeeId) => {
        const employee = announcementEmployeeOptions.find((option) => Number(option.id) === Number(employeeId));

        if (employee) {
          selectedAnnouncementEmployees.set(Number(employee.id), employee);
        }
      });
    }

    if (item.attachments?.length) {
      $('#announcementExistingImagesWrap').removeClass('d-none');
      $('#announcementExistingImages').html(item.attachments.map(renderAnnouncementAttachmentPreview).join(''));
    }
  } else {
    $('#announcementModalTitle').text('New Announcement');
    $('#announcementForm select[name="is_active"]').val('1').trigger('change');
    $('#announcementForm input[name="posted_at"]').val(announcementDateTimeInputValue());
  }

  renderAnnouncementEmployeePickerTable();
  syncSelectedAnnouncementEmployees();
  announcementModalInstance?.show();
}

function announcementDateTimeInputValue(value = null) {
  if (value) {
    const normalized = String(value).replace(' ', 'T');
    return normalized.substring(0, 16);
  }

  const now = new Date();
  const pad = (part) => String(part).padStart(2, '0');

  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

function resetAnnouncementAudienceFilters() {
  $('#announcementEmployeeBranchFilter').val('').trigger('change');
  $('#announcementEmployeeDepartmentFilter').val('').trigger('change');
  $('#announcementEmployeeSearch').val('');
  $('#announcementSelectAllEmployees').prop('checked', false);
}

function renderAnnouncementEmployeePickerTable() {
  const branchId = String($('#announcementEmployeeBranchFilter').val() || '');
  const departmentId = String($('#announcementEmployeeDepartmentFilter').val() || '');
  const keyword = String($('#announcementEmployeeSearch').val() || '').trim().toLowerCase();

  const filtered = announcementEmployeeOptions.filter((employee) => {
    if (branchId && String(employee.branch_id || '') !== branchId) return false;
    if (departmentId && String(employee.department_id || '') !== departmentId) return false;

    if (!keyword) return true;

    return [
      employee.ecode,
      employee.name,
      employee.department_name,
      employee.branch_name
    ].filter(Boolean).join(' ').toLowerCase().includes(keyword);
  });

  const tbody = $('#announcementEmployeePickerTableBody');
  tbody.empty();

  if (!filtered.length) {
    tbody.html('<tr><td colspan="5" class="text-center text-muted py-4">No employees found.</td></tr>');
    $('#announcementSelectAllEmployees').prop('checked', false);
    updateAnnouncementSelectedCount();
    return;
  }

  filtered.forEach((employee) => {
    const isChecked = selectedAnnouncementEmployees.has(Number(employee.id));
    tbody.append(`
      <tr>
        <td class="text-center">
          <input
            class="form-check-input announcement-employee-checkbox"
            type="checkbox"
            value="${employee.id}"
            ${isChecked ? 'checked' : ''}
          >
        </td>
        <td>${escapeHtml(employee.ecode || '-')}</td>
        <td><div class="fw-semibold">${escapeHtml(employee.name || '-')}</div></td>
        <td>${escapeHtml(employee.department_name || '-')}</td>
        <td>${escapeHtml(employee.branch_name || '-')}</td>
      </tr>
    `);
  });

  $('.announcement-employee-checkbox').off('change').on('change', function () {
    const employeeId = Number($(this).val());
    const employee = announcementEmployeeOptions.find((item) => Number(item.id) === employeeId);

    if (!employee) return;

    if ($(this).is(':checked')) {
      selectedAnnouncementEmployees.set(employeeId, employee);
    } else {
      selectedAnnouncementEmployees.delete(employeeId);
    }

    syncAnnouncementSelectAllState(filtered);
    updateAnnouncementSelectedCount();
  });

  syncAnnouncementSelectAllState(filtered);
  updateAnnouncementSelectedCount();
}

function toggleSelectAllAnnouncementEmployees() {
  const shouldSelect = $('#announcementSelectAllEmployees').is(':checked');

  $('.announcement-employee-checkbox').each(function () {
    const employeeId = Number($(this).val());
    const employee = announcementEmployeeOptions.find((item) => Number(item.id) === employeeId);

    if (!employee) return;

    $(this).prop('checked', shouldSelect);

    if (shouldSelect) {
      selectedAnnouncementEmployees.set(employeeId, employee);
    } else {
      selectedAnnouncementEmployees.delete(employeeId);
    }
  });

  updateAnnouncementSelectedCount();
}

function syncAnnouncementSelectAllState(filtered) {
  if (!filtered.length) {
    $('#announcementSelectAllEmployees').prop('checked', false);
    return;
  }

  const allVisibleSelected = filtered.every((employee) => selectedAnnouncementEmployees.has(Number(employee.id)));
  $('#announcementSelectAllEmployees').prop('checked', allVisibleSelected);
}

function syncSelectedAnnouncementEmployees() {
  const summary = $('#announcementRecipientSummary');
  const inputsWrap = $('#announcementSelectedEmployeeInputs');
  const employees = Array.from(selectedAnnouncementEmployees.values()).sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')));

  inputsWrap.empty();

  if (!employees.length) {
    summary.html(`
      <div class="fw-semibold">All employees</div>
      <small class="text-muted">None selected. This announcement will be visible to all employees.</small>
    `);
    updateAnnouncementSelectedCount();
    return;
  }

  employees.forEach((employee) => {
    inputsWrap.append(`<input type="hidden" name="employee_ids[]" value="${employee.id}">`);
  });

  const firstFew = employees.slice(0, 4).map((employee) => escapeHtml(employee.name || employee.text || `Employee #${employee.id}`));
  const remaining = employees.length - firstFew.length;

  summary.html(`
    <div class="fw-semibold">${employees.length} employee${employees.length === 1 ? '' : 's'} selected</div>
    <small class="text-muted">${firstFew.join(', ')}${remaining > 0 ? ` and ${remaining} more` : ''}</small>
  `);

  updateAnnouncementSelectedCount();
}

function updateAnnouncementSelectedCount() {
  const count = selectedAnnouncementEmployees.size;
  $('#announcementEmployeeSelectedCount').text(count ? `${count} selected` : 'All employees');
}

function submitAnnouncementForm(e) {
  e.preventDefault();

  syncSelectedAnnouncementEmployees();
  const oversizedFile = selectedAnnouncementFiles.find((file) => file.size > ANNOUNCEMENT_ATTACHMENT_MAX_BYTES);

  if (oversizedFile) {
    Swal.fire(
      'File Too Large',
      `${oversizedFile.name} is ${formatAnnouncementFileSize(oversizedFile.size)}. Maximum allowed size is 100 MB per file.`,
      'warning'
    );
    return;
  }

  const form = document.getElementById('announcementForm');
  const formData = new FormData(form);
  const isUpdate = Boolean($('#announcementForm input[name="id"]').val());
  const url = isUpdate ? window.announcementRoutes.update : window.announcementRoutes.store;

  formData.delete('attachments[]');
  selectedAnnouncementFiles.forEach((file) => {
    formData.append('attachments[]', file);
  });

  ajaxRequest({
    method: 'POST',
    url: url,
    data: formData,
    processData: false,
    contentType: false,
    successCallback: function (response) {
      announcementModalInstance?.hide();
      Swal.fire({ icon: 'success', title: isUpdate ? 'Announcement Updated' : 'Announcement Posted', text: response.message, timer: 1800, showConfirmButton: false });
      loadAnnouncements();
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', buildAnnouncementValidationMessage(xhr) || 'Unable to save announcement.', 'error');
    }
  });
}

function deleteAnnouncement(id, title) {
  Swal.fire({
    icon: 'warning',
    title: 'Delete announcement?',
    text: `Delete "${title}"?`,
    showCancelButton: true,
    confirmButtonText: 'Delete',
    cancelButtonText: 'Cancel'
  }).then((result) => {
    if (!result.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: window.announcementRoutes.delete,
      data: { id },
      successCallback: function (response) {
        Swal.fire({ icon: 'success', title: 'Deleted', text: response.message, timer: 1600, showConfirmButton: false });
        loadAnnouncements();
      }
    });
  });
}

function buildAnnouncementValidationMessage(xhr) {
  if (xhr?.status === 422 && xhr.responseJSON?.errors) {
    const lines = [];

    Object.entries(xhr.responseJSON.errors).forEach(([field, messages]) => {
      messages.forEach((message) => {
        const match = field.match(/^attachments\.(\d+)$/);

        if (match && /failed to upload/i.test(message)) {
          const fileIndex = Number(match[1]);
          const file = selectedAnnouncementFiles[fileIndex];
          const fileLabel = file?.name || `Attachment #${fileIndex + 1}`;
          lines.push(`${fileLabel} failed to upload. It may be larger than 100 MB.`);
          return;
        }

        lines.push(message);
      });
    });

    return lines.join('\n');
  }
  return xhr?.responseJSON?.message || '';
}

function escapeHtml(value) {
  return $('<div>').text(value ?? '').html();
}

function escapeQuote(value) {
  return String(value ?? '').replace(/'/g, "\\'");
}

function renderAnnouncementAttachmentPreview(file) {
  if (file?.is_image) {
    return `<a href="${file.url}" target="_blank" title="${escapeHtml(file.name || '')}"><img src="${file.url}" alt="${escapeHtml(file.name || '')}"></a>`;
  }

  if (file?.is_video) {
    const name = escapeHtml(file?.name || 'Video');

    return `<a href="${file?.url || '#'}" target="_blank" class="announcement-attachment-preview-link" title="${name}">
      <video preload="metadata" muted>
        <source src="${file?.url || '#'}">
      </video>
    </a>`;
  }

  const extension = escapeHtml((file?.extension || 'file').toUpperCase());
  const name = escapeHtml(file?.name || 'Attachment');

  return `<a href="${file?.url || '#'}" target="_blank" class="announcement-file-chip" title="${name}">
    <i class="bi bi-paperclip"></i><span>${extension}</span>
  </a>`;
}

function resetAnnouncementAttachmentUploadPreview() {
  selectedAnnouncementFiles = [];
  revokeAnnouncementAttachmentPreviewUrls();
  $('#announcementAttachmentPreview').html(`
    <div class="announcement-attachment-toolbar">
      <button type="button" class="announcement-attachment-trigger" id="announcementAttachmentTrigger">
        <i class="bi bi-paperclip"></i>
        <span>Choose Files</span>
      </button>
      <div class="announcement-attachment-list">
        <span class="announcement-attachment-empty">No files selected. Maximum 100 MB per file.</span>
      </div>
    </div>
  `);
  $('#announcementAttachmentsInput').val('');
}

function renderAnnouncementAttachmentUploadPreview(files) {
  const preview = $('#announcementAttachmentPreview');
  const incomingFiles = Array.from(files || []);

  if (incomingFiles.length) {
    const existingKeys = new Set(
      selectedAnnouncementFiles.map((file) => `${file.name}__${file.size}__${file.lastModified}`)
    );

    incomingFiles.forEach((file) => {
      const key = `${file.name}__${file.size}__${file.lastModified}`;

      if (!existingKeys.has(key)) {
        selectedAnnouncementFiles.push(file);
        existingKeys.add(key);
      }
    });
  }

  revokeAnnouncementAttachmentPreviewUrls();
  preview.html(`
    <div class="announcement-attachment-toolbar">
      <button type="button" class="announcement-attachment-trigger" id="announcementAttachmentTrigger">
        <i class="bi bi-paperclip"></i>
        <span>${selectedAnnouncementFiles.length ? 'Add More Files' : 'Choose Files'}</span>
      </button>
      <div class="announcement-attachment-list"></div>
    </div>
  `);

  const list = preview.find('.announcement-attachment-list');

  if (!selectedAnnouncementFiles.length) {
    list.html('<span class="announcement-attachment-empty">No files selected. Maximum 100 MB per file.</span>');
    $('#announcementAttachmentsInput').val('');
    return;
  }

  selectedAnnouncementFiles.forEach((file, index) => {
    const extension = String(file.name || '').split('.').pop().toLowerCase();
    const isImage = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'].includes(extension);
    const isVideo = ['mp4', 'mov', 'avi', 'webm', 'mkv', 'm4v', 'mpeg', 'mpg'].includes(extension);
    const item = $('<div class="announcement-attachment-preview-item"></div>');
    const removeButton = $(`
      <button type="button" class="announcement-attachment-remove" title="Remove file" aria-label="Remove file" data-index="${index}">
        <span aria-hidden="true">&times;</span>
      </button>
    `);

    if (isImage) {
      const objectUrl = URL.createObjectURL(file);
      announcementAttachmentPreviewUrls.push(objectUrl);
      item.append(`<a href="${objectUrl}" target="_blank" class="announcement-attachment-preview-link" title="${escapeHtml(file.name || '')} (${formatAnnouncementFileSize(file.size)})"><img src="${objectUrl}" alt="${escapeHtml(file.name || '')}"></a>`);
      item.append(removeButton);
      list.append(item);
      return;
    }

    if (isVideo) {
      const objectUrl = URL.createObjectURL(file);
      announcementAttachmentPreviewUrls.push(objectUrl);
      item.append(`
        <a href="${objectUrl}" target="_blank" class="announcement-attachment-preview-link" title="${escapeHtml(file.name || '')} (${formatAnnouncementFileSize(file.size)})">
          <video preload="metadata" muted>
            <source src="${objectUrl}">
          </video>
        </a>
      `);
      item.append(removeButton);
      list.append(item);
      return;
    }

    const objectUrl = URL.createObjectURL(file);
    announcementAttachmentPreviewUrls.push(objectUrl);
    item.append(`
      <a href="${objectUrl}" target="_blank" class="announcement-file-chip" title="${escapeHtml(file.name || '')} (${formatAnnouncementFileSize(file.size)})">
        <i class="bi bi-paperclip"></i><span>${escapeHtml((extension || 'file').toUpperCase())}</span>
      </a>
    `);
    item.append(removeButton);
    list.append(item);
  });

  $('.announcement-attachment-remove').off('click').on('click', function () {
    const index = Number($(this).data('index'));

    if (Number.isNaN(index)) {
      return;
    }

    selectedAnnouncementFiles.splice(index, 1);
    renderAnnouncementAttachmentUploadPreview([]);
  });

  $('#announcementAttachmentsInput').val('');
}

function revokeAnnouncementAttachmentPreviewUrls() {
  announcementAttachmentPreviewUrls.forEach((url) => URL.revokeObjectURL(url));
  announcementAttachmentPreviewUrls = [];
}

function formatAnnouncementFileSize(bytes) {
  const size = Number(bytes || 0);

  if (size >= 1024 * 1024) {
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
  }

  if (size >= 1024) {
    return `${Math.round(size / 1024)} KB`;
  }

  return `${size} B`;
}

window.openAnnouncementModal = openAnnouncementModal;
window.deleteAnnouncement = deleteAnnouncement;
