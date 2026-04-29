const EMP_ANNOUNCEMENT_CFG = window.employeeAnnouncementConfig || {};
const EMP_ANNOUNCEMENT_ROUTES = EMP_ANNOUNCEMENT_CFG.routes || {};
const EMP_ANNOUNCEMENT_DEFAULTS = EMP_ANNOUNCEMENT_CFG.defaults || {};

let employeeAnnouncementTable = null;
let employeeAnnouncementRecords = [];

$(document).ready(function () {
    initEmployeeAnnouncementTable();
    bindEmployeeAnnouncementEvents();
    loadEmployeeAnnouncements();
});

function initEmployeeAnnouncementTable() {
    employeeAnnouncementTable = $('#employeeAnnouncementTable').DataTable({
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No announcements found.'
        },
        columnDefs: [
            { targets: [1, 5, 6, 7], className: 'text-center' }
        ]
    });
}

function bindEmployeeAnnouncementEvents() {
    $('#employeeAnnouncementSearch').on('keyup', function () {
        employeeAnnouncementTable.search(this.value).draw();
    });

    $('#employeeAnnouncementDateFrom, #employeeAnnouncementDateTo').on('change', function () {
        loadEmployeeAnnouncements();
    });

    $('#employeeAnnouncementClearFilters').on('click', function () {
        $('#employeeAnnouncementDateFrom').val(EMP_ANNOUNCEMENT_DEFAULTS.dateFrom || '');
        $('#employeeAnnouncementDateTo').val(EMP_ANNOUNCEMENT_DEFAULTS.dateTo || '');
        $('#employeeAnnouncementSearch').val('');
        employeeAnnouncementTable.search('').draw();
        loadEmployeeAnnouncements();
    });
}

function loadEmployeeAnnouncements() {
    ajaxRequest({
        method: 'GET',
        url: EMP_ANNOUNCEMENT_ROUTES.list,
        data: {
            search: $('#employeeAnnouncementSearch').val() || '',
            date_from: $('#employeeAnnouncementDateFrom').val() || '',
            date_to: $('#employeeAnnouncementDateTo').val() || ''
        },
        successCallback: function (response) {
            employeeAnnouncementRecords = response.data?.announcements || [];
            renderEmployeeAnnouncementTable();
            syncEmployeeAnnouncementTabDot(response.data?.has_unseen === true);
        },
        errorCallback: function (xhr) {
            employeeAnnouncementTable.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load announcements.', 'error');
        }
    });
}

function renderEmployeeAnnouncementTable() {
    employeeAnnouncementTable.clear();

    const rows = employeeAnnouncementRecords.map((announcement, index) => ([
        index + 1,
        renderEmployeeAnnouncementStatus(announcement),
        `<div class="fw-semibold">${escapeEmployeeAnnouncementHtml(announcement.title || '-')}</div>
         <small class="d-block text-muted mt-1">${escapeEmployeeAnnouncementHtml(truncateEmployeeAnnouncement(announcement.description || '-', 110))}</small>`,
        escapeEmployeeAnnouncementHtml(announcement.posted_at_label || '-'),
        escapeEmployeeAnnouncementHtml(announcement.posted_by_name || '-'),
        announcement.attachment_count
            ? `<span class="badge bg-primary-subtle text-primary border border-primary-subtle">${announcement.attachment_count}</span>`
            : '<span class="text-muted">0</span>',
        announcement.is_seen
            ? `<span class="text-muted small">${escapeEmployeeAnnouncementHtml(announcement.seen_at_label || 'Seen')}</span>`
            : '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Unread</span>',
        `<button type="button" class="btn btn-sm btn-primary" onclick="openEmployeeAnnouncement(${announcement.id})">
            <i class="bi bi-eye me-1"></i>View
         </button>`
    ]));

    employeeAnnouncementTable.rows.add(rows).draw(false);
}

function renderEmployeeAnnouncementStatus(announcement) {
    if (announcement.is_seen) {
        return `
            <div class="d-inline-flex align-items-center gap-2">
                <span class="employee-announcement-dot employee-announcement-dot--seen"></span>
                <span class="text-muted small">Seen</span>
            </div>
        `;
    }

    return `
        <div class="d-inline-flex align-items-center gap-2">
            <span class="employee-announcement-dot"></span>
            <span class="text-danger small fw-semibold">New</span>
        </div>
    `;
}

function openEmployeeAnnouncement(id) {
    ajaxRequest({
        method: 'GET',
        url: buildEmployeeAnnouncementShowUrl(id),
        successCallback: function (response) {
            const announcement = response.data?.announcement;

            if (!announcement) {
                Swal.fire('Error', 'Announcement details were not found.', 'error');
                return;
            }

            updateEmployeeAnnouncementRecord(announcement);
            renderEmployeeAnnouncementTable();
            syncEmployeeAnnouncementTabDot(employeeAnnouncementRecords.some(item => !item.is_seen));
            showEmployeeAnnouncementModal(announcement);
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load announcement details.', 'error');
        }
    });
}

function showEmployeeAnnouncementModal(announcement) {
    $('#employeeAnnouncementModalTitle').text(announcement.title || '-');
    $('#employeeAnnouncementModalMeta').text(buildEmployeeAnnouncementMeta(announcement));
    $('#employeeAnnouncementModalDescription').text(announcement.description || '-');

    const attachments = Array.isArray(announcement.attachments) ? announcement.attachments : [];
    const imageAttachments = attachments.filter(item => item && item.is_image);
    const fileAttachments = attachments.filter(item => item && !item.is_image);

    const imagesWrap = $('#employeeAnnouncementModalImagesWrap');
    const imagesBox = $('#employeeAnnouncementModalImages');
    const filesWrap = $('#employeeAnnouncementModalFilesWrap');
    const filesBox = $('#employeeAnnouncementModalFiles');

    imagesBox.empty();
    filesBox.empty();

    if (imageAttachments.length) {
        imagesWrap.removeClass('d-none');
        imageAttachments.forEach(function (attachment) {
            imagesBox.append(`
                <a href="${escapeEmployeeAnnouncementAttribute(attachment.url || '#')}" target="_blank">
                    <img src="${escapeEmployeeAnnouncementAttribute(attachment.url || '')}" alt="${escapeEmployeeAnnouncementAttribute(announcement.title || 'Announcement image')}">
                </a>
            `);
        });
    } else {
        imagesWrap.addClass('d-none');
    }

    if (fileAttachments.length) {
        filesWrap.removeClass('d-none');
        fileAttachments.forEach(function (attachment) {
            filesBox.append(`
                <a href="${escapeEmployeeAnnouncementAttribute(attachment.url || '#')}" target="_blank" class="employee-announcement-file-link">
                    <i class="bi bi-paperclip"></i>
                    <span>${escapeEmployeeAnnouncementHtml(attachment.name || 'Attachment')}</span>
                </a>
            `);
        });
    } else {
        filesWrap.addClass('d-none');
    }

    $('#employeeAnnouncementViewModal').modal('show');
}

function updateEmployeeAnnouncementRecord(updatedAnnouncement) {
    employeeAnnouncementRecords = employeeAnnouncementRecords.map(function (item) {
        return Number(item.id) === Number(updatedAnnouncement.id) ? updatedAnnouncement : item;
    });
}

function syncEmployeeAnnouncementTabDot(hasUnseen) {
    const tab = document.querySelector('.rb-tab[data-ribbon="employee-announcements"]');
    if (!tab) return;

    let dot = tab.querySelector('.rb-tab-dot');

    if (hasUnseen) {
        if (!dot) {
            dot = document.createElement('span');
            dot.className = 'rb-tab-dot';
            dot.setAttribute('aria-label', 'Unread announcements');
            tab.appendChild(dot);
        }
        return;
    }

    if (dot) {
        dot.remove();
    }
}

function buildEmployeeAnnouncementShowUrl(id) {
    return String(EMP_ANNOUNCEMENT_ROUTES.show || '').replace('__ID__', id);
}

function buildEmployeeAnnouncementMeta(announcement) {
    const parts = [];

    if (announcement.posted_at_label) {
        parts.push(`Posted ${announcement.posted_at_label}`);
    }

    if (announcement.posted_by_name) {
        parts.push(`by ${announcement.posted_by_name}`);
    }

    return parts.join(' ') || '-';
}

function truncateEmployeeAnnouncement(value, maxLength) {
    const text = String(value || '');
    if (text.length <= maxLength) {
        return text;
    }

    return text.substring(0, maxLength - 1).trimEnd() + '...';
}

function escapeEmployeeAnnouncementHtml(value) {
    return $('<div>').text(value ?? '').html();
}

function escapeEmployeeAnnouncementAttribute(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('"', '&quot;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;');
}

window.openEmployeeAnnouncement = openEmployeeAnnouncement;
