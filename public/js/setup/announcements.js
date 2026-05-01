let announcementTable;
let announcementRecords = [];

$(document).ready(function () {
  announcementTable = $('#announcementTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    columnDefs: [
      { targets: [3, 4], className: 'text-center' },
      { targets: 6, className: 'text-end' }
    ]
  });

  $('#announcementSearch').on('keyup', function () {
    announcementTable.search(this.value).draw();
  });

  $('#btnCreateAnnouncement').on('click', () => openAnnouncementModal());
  $('#announcementForm').on('submit', submitAnnouncementForm);

  loadAnnouncements();
  initAnnouncementSelect2();
});

function initAnnouncementSelect2() {
  if (!$.fn.select2) {
    return;
  }

  $('#announcementForm select[name="is_active"]').select2({
    width: 'resolve',
    dropdownAutoWidth: false,
    minimumResultsForSearch: Infinity,
    dropdownParent: $('#announcementModal')
  });
}

function loadAnnouncements() {
  ajaxRequest({
    method: 'GET',
    url: window.announcementRoutes.load,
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
      attachmentHtml,
      statusBadge,
      `<div>${escapeHtml(item.posted_at ? item.posted_at.substring(0, 10) : '-')}</div><small class="text-muted">${escapeHtml(item.posted_by_name || '')}</small>`,
      `
        <button type="button" class="btn btn-sm btn-outline-success me-1" onclick="openAnnouncementModal(${item.id})"><i class="fas fa-edit"></i></button>
        <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteAnnouncement(${item.id}, '${escapeQuote(item.title)}')"><i class="fas fa-trash"></i></button>
      `
    ];
  });

  announcementTable.rows.add(rows).draw();
}

function openAnnouncementModal(id = null) {
  const form = $('#announcementForm')[0];
  form.reset();
  $('#announcementForm input[name="id"]').val('');
  $('#announcementExistingImages').empty();
  $('#announcementExistingImagesWrap').addClass('d-none');

  if (id) {
    const item = announcementRecords.find((record) => Number(record.id) === Number(id));
    if (!item) return;
    $('#announcementModalTitle').text('Update Announcement');
    $('#announcementForm input[name="id"]').val(item.id);
    $('#announcementForm input[name="title"]').val(item.title || '');
    $('#announcementForm textarea[name="description"]').val(item.description || '');
    $('#announcementForm input[name="posted_at"]').val(item.posted_at ? item.posted_at.substring(0, 10) : '');
    $('#announcementForm select[name="is_active"]').val(item.is_active ? '1' : '0');
    if (item.attachments?.length) {
      $('#announcementExistingImagesWrap').removeClass('d-none');
      $('#announcementExistingImages').html(item.attachments.map(renderAnnouncementAttachmentPreview).join(''));
    }
  } else {
    $('#announcementModalTitle').text('New Announcement');
    $('#announcementForm select[name="is_active"]').val('1');
    $('#announcementForm input[name="posted_at"]').val(new Date().toISOString().slice(0, 10));
  }

  $('#announcementModal').modal('show');
}

function submitAnnouncementForm(e) {
  e.preventDefault();

  const form = document.getElementById('announcementForm');
  const formData = new FormData(form);
  const isUpdate = Boolean($('#announcementForm input[name="id"]').val());
  const url = isUpdate ? window.announcementRoutes.update : window.announcementRoutes.store;

  ajaxRequest({
    method: 'POST',
    url: url,
    data: formData,
    processData: false,
    contentType: false,
    successCallback: function (response) {
      $('#announcementModal').modal('hide');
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
    return Object.values(xhr.responseJSON.errors).flat().join('\n');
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

  const extension = escapeHtml((file?.extension || 'file').toUpperCase());
  const name = escapeHtml(file?.name || 'Attachment');

  return `<a href="${file?.url || '#'}" target="_blank" class="announcement-file-chip" title="${name}">
    <i class="bi bi-paperclip"></i><span>${extension}</span>
  </a>`;
}

window.openAnnouncementModal = openAnnouncementModal;
window.deleteAnnouncement = deleteAnnouncement;
