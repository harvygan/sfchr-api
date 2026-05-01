let employeeMemoRecords = [];
let employeeMemoTable;
let actionRequiredMemoId = null;
let pendingMemoModalOpened = false;

$(document).ready(function () {
  employeeMemoTable = $('#employeeMemoTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    language: {
      emptyTable: 'No memos found.'
    },
    columnDefs: [
      { targets: [1, 3, 5, 8], className: 'text-center' }
    ]
  });

  $('#employeeMemoSearch').on('keyup', function () {
    employeeMemoTable.search(this.value).draw();
  });

  $('#employeeMemoSeverityFilter, #employeeMemoStatusFilter, #employeeMemoDateFrom, #employeeMemoDateTo').on('change', function () {
    loadEmployeeMemos();
  });

  $('#employeeMemoResponseForm').on('submit', submitEmployeeMemoResponse);
  $('#employeeMemoResponseModal').on('hidden.bs.modal', function () {
    pendingMemoModalOpened = false;
  });

  loadEmployeeMemos();
  initEmployeeMemoSelect2();
});

function initEmployeeMemoSelect2() {
  if (!$.fn.select2) {
    return;
  }

  const base = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  $('#employeeMemoSeverityFilter').select2({
    ...base,
    placeholder: 'All Severity',
    allowClear: true
  });

  $('#employeeMemoStatusFilter').select2({
    ...base,
    placeholder: 'All Status',
    allowClear: true
  });
}

function loadEmployeeMemos(callback) {
  const params = {
    severity: $('#employeeMemoSeverityFilter').val() || '',
    status: $('#employeeMemoStatusFilter').val() || '',
    date_from: $('#employeeMemoDateFrom').val() || '',
    date_to: $('#employeeMemoDateTo').val() || ''
  };

  ajaxRequest({
    method: 'GET',
    url: window.employeeMemoRoutes.list,
    data: params,
    successCallback: function (response) {
      employeeMemoRecords = response.data?.memos || [];
      actionRequiredMemoId = response.data?.action_required_memo_id
        ? Number(response.data.action_required_memo_id)
        : null;
      renderSuspensionBanner(response.data?.suspension || null);
      renderActionRequiredBanner(actionRequiredMemoId);
      renderEmployeeMemos();
      autoOpenPendingMemo();
      if (typeof callback === 'function') callback();
    },
    errorCallback: function (xhr) {
      Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load your memos.', 'error');
    }
  });
}

function renderSuspensionBanner(suspension) {
  const banner = $('#employeeMemoSuspensionBanner');

  if (!suspension) {
    banner.addClass('d-none').empty();
    return;
  }

  banner.removeClass('d-none').html(`
    <strong>Account Restricted:</strong> ${escapeHtml(suspension.memo_title || 'Memo restriction')}
    <div class="mt-1">${escapeHtml(suspension.remarks || suspension.memo_description || '')}</div>
    <small class="d-block mt-1">Decision date: ${escapeHtml(suspension.decided_at_label || '-')}</small>
  `);
}

function renderActionRequiredBanner(memoId) {
  const banner = $('#employeeMemoActionBanner');

  if (!memoId) {
    banner.addClass('d-none').empty();
    return;
  }

  const memo = employeeMemoRecords.find((item) => Number(item.id) === Number(memoId));
  const title = memo?.title || 'Pending memo response';

  banner.removeClass('d-none').html(`
    <strong>Action Required:</strong> You need to submit a response for <strong>${escapeHtml(title)}</strong> before you can access other employee pages.
  `);
}

function renderEmployeeMemos() {
  employeeMemoTable.clear().draw();

  if (!employeeMemoRecords.length) {
    return;
  }

  const rows = employeeMemoRecords.map((memo, index) => {
    const canRespond = memo.requires_response && memo.effective_status !== 'suspended';
    const attachments = Array.isArray(memo.attachments) ? memo.attachments : [];
    const attachmentLink = attachments.length
      ? attachments.map(renderEmployeeMemoAttachmentLink).join(' ')
      : '<span class="text-muted">-</span>';

    const responseHtml = memo.response
      ? `<div>${escapeHtml(memo.response.response_text || '')}</div><small class="d-block text-muted mt-1">Submitted ${escapeHtml(memo.response.responded_at_label || '')}</small>`
      : '<span class="text-muted">No response submitted yet.</span>';

    const decisionHtml = memo.decision
      ? `<div class="fw-semibold mb-1">${escapeHtml(capitalize(String(memo.decision.decision_type || '').replace(/_/g, ' ')))}</div><small class="d-block text-muted mt-1">${escapeHtml(memo.decision.decided_at_label || '')}</small>`
      : '<span class="text-muted">No admin decision recorded yet.</span>';

    const actionHtml = `
      <div class="d-flex gap-2 justify-content-center">
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="openEmployeeMemoResponseModal(${memo.id})" title="View Details">
          <i class="fas fa-eye"></i>
        </button>
        ${canRespond ? `
          <button type="button" class="btn btn-sm btn-primary" onclick="openEmployeeMemoResponseModal(${memo.id})">
            <i class="fas fa-reply me-1"></i>${memo.effective_status === 'rejected' ? 'Respond Again' : 'Respond'}
          </button>
        ` : ''}
      </div>
    `;

    return [
      index + 1,
      severityBadge(memo.severity),
      `<div class="fw-semibold">${escapeHtml(memo.title || '-')}</div><small class="d-block text-muted mt-1">${escapeHtml(memo.description || '-')}</small>`,
      statusBadge(memo.effective_status),
      `<div>${escapeHtml(memo.assigned_at_label || '-')}</div><small class="d-block text-muted mt-1">${memo.acknowledged_at ? 'Acknowledged' : 'Not acknowledged'}</small>`,
      attachmentLink,
      responseHtml,
      decisionHtml,
      actionHtml
    ];
  });

  employeeMemoTable.rows.add(rows).draw();
}

function openEmployeeMemoResponseModal(id) {
  const memo = employeeMemoRecords.find((item) => Number(item.id) === Number(id));
  if (!memo) return;
  const attachments = Array.isArray(memo.attachments) ? memo.attachments : [];

  pendingMemoModalOpened = true;
  $('#employeeMemoResponseForm')[0].reset();
  $('#employeeMemoResponseId').val(memo.id);
  $('#employeeMemoResponseTitle').text(memo.title || '-');
  $('#employeeMemoConversation').html(renderEmployeeMemoConversation(memo));
  $('#employeeMemoResponseAttachments').html(renderEmployeeMemoAttachments(attachments));
  $('textarea[name="response_text"]').val('');
  $('#employeeMemoResponseModal').modal('show');
}

function submitEmployeeMemoResponse(e) {
  e.preventDefault();

  ajaxRequest({
    method: 'POST',
    url: window.employeeMemoRoutes.respond,
    data: $('#employeeMemoResponseForm').serialize(),
    successCallback: function (response) {
      // Clear input
      $('textarea[name="response_text"]').val('');
      
      const memoId = $('#employeeMemoResponseId').val();
      
      Swal.fire({ icon: 'success', title: 'Response Submitted', text: response.message, timer: 1800, showConfirmButton: false });
      
      // Refresh list and update current modal conversation
      loadEmployeeMemos(() => {
        const updatedMemo = employeeMemoRecords.find(m => Number(m.id) === Number(memoId));
        if (updatedMemo) {
          $('#employeeMemoConversation').html(renderEmployeeMemoConversation(updatedMemo));
          // Scroll to bottom
          const chatBox = document.getElementById('employeeMemoConversation');
          if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;
        }
      });
    },
    errorCallback: function (xhr) {
      const message = xhr?.status === 422 && xhr.responseJSON?.errors
        ? Object.values(xhr.responseJSON.errors).flat().join('\n')
        : (xhr?.responseJSON?.message || 'Unable to submit memo response.');
      Swal.fire('Error', message, 'error');
    }
  });
}

function autoOpenPendingMemo() {
  if (pendingMemoModalOpened || !actionRequiredMemoId) {
    return;
  }

  const memo = employeeMemoRecords.find((item) => Number(item.id) === Number(actionRequiredMemoId));

  if (!memo || !memo.requires_response) {
    return;
  }

  setTimeout(function () {
    openEmployeeMemoResponseModal(actionRequiredMemoId);
  }, 250);
}

function severityBadge(value) {
  const map = {
    info: 'bg-info-subtle text-info border border-info-subtle',
    warning: 'bg-warning-subtle text-warning border border-warning-subtle',
    violation: 'bg-danger-subtle text-danger border border-danger-subtle'
  };

  return `<span class="badge ${map[value] || 'bg-secondary-subtle text-secondary border border-secondary-subtle'}">${capitalize(value)}</span>`;
}

function statusBadge(value) {
  const map = {
    pending: 'bg-secondary-subtle text-secondary border border-secondary-subtle',
    responded: 'bg-primary-subtle text-primary border border-primary-subtle',
    approved: 'bg-success-subtle text-success border border-success-subtle',
    under_review: 'bg-warning-subtle text-warning border border-warning-subtle',
    suspended: 'bg-danger-subtle text-danger border border-danger-subtle',
    rejected: 'bg-danger-subtle text-danger border border-danger-subtle'
  };

  return `<span class="badge ${map[value] || 'bg-secondary-subtle text-secondary border border-secondary-subtle'}">${capitalize(String(value || '').replace(/_/g, ' '))}</span>`;
}

function capitalize(value) {
  return String(value || '').replace(/\b\w/g, (ch) => ch.toUpperCase());
}

function escapeHtml(value) {
  return $('<div>').text(value ?? '').html();
}

function renderEmployeeMemoAttachmentLink(file) {
  const label = escapeHtml(file?.is_image ? 'Image' : (file?.is_video ? 'Video' : ((file?.extension || 'file').toUpperCase())));
  const name = escapeHtml(file?.name || 'Attachment');

  return `<a href="${file?.url || '#'}" target="_blank" class="btn btn-sm btn-outline-secondary mb-1" title="${name}">${label}</a>`;
}

function renderEmployeeMemoAttachments(attachments) {
  if (!attachments.length) {
    return '<span class="text-muted">No attachments uploaded.</span>';
  }

  return `<div class="employee-memo-attachment-list">${attachments.map((file) => {
    const label = escapeHtml(file?.name || (file?.is_image ? 'Image attachment' : (file?.is_video ? 'Video attachment' : 'Attachment')));

    return `<a href="${file?.url || '#'}" target="_blank" class="employee-memo-attachment-chip" title="${label}">
      <i class="bi bi-paperclip"></i>
      <span>${label}</span>
    </a>`;
  }).join('')}</div>`;
}

function renderEmployeeMemoConversation(memo) {
  const messages = [];
  const adminName = escapeHtml(memo?.assigned_by_name || memo?.decision?.decided_by_name || 'Admin');
  const employeeName = escapeHtml(memo?.employee_name || 'Employee');

  let anchorHtml = '';
  if (memo?.description) {
    anchorHtml = `
      <div class="memo-description-anchor p-3 mb-3 border-bottom bg-light-subtle rounded-3">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <span class="small fw-bold text-primary text-uppercase" style="letter-spacing: 0.5px; font-size: 0.7rem;">Original Memo</span>
          <span class="small text-muted" style="font-size: 0.65rem;">${escapeHtml(memo.assigned_at_label || '')}</span>
        </div>
        <div class="text-dark" style="line-height: 1.5; font-size: 0.95rem;">${escapeHtml(memo.description)}</div>
        <div class="mt-2 small text-muted">— Issued by ${adminName}</div>
      </div>
    `;
  }

  if (memo?.response?.response_text) {
    messages.push({
      role: 'employee',
      name: employeeName,
      text: escapeHtml(memo.response.response_text),
      time: escapeHtml(memo.response.responded_at_label || '')
    });
  }

  if (memo?.decision?.remarks) {
    const status = memo.decision.decision_type || '';
    const map = {
      pending: 'bg-secondary-subtle text-secondary border border-secondary-subtle',
      responded: 'bg-primary-subtle text-primary border border-primary-subtle',
      approved: 'bg-success-subtle text-success border border-success-subtle',
      under_review: 'bg-warning-subtle text-warning border border-warning-subtle',
      suspended: 'bg-danger-subtle text-danger border border-danger-subtle',
      rejected: 'bg-danger-subtle text-danger border border-danger-subtle'
    };
    const badgeClass = map[status] || 'bg-secondary-subtle text-secondary border border-secondary-subtle';
    const badgeHtml = `<div class="mb-1"><span class="badge ${badgeClass}" style="font-size: 0.65rem; padding: 0.25em 0.6em;">${capitalize(status.replace(/_/g, ' '))}</span></div>`;

    messages.push({
      role: 'admin',
      name: escapeHtml(memo.decision.decided_by_name || memo.assigned_by_name || 'Admin'),
      text: `${badgeHtml}${escapeHtml(memo.decision.remarks)}`,
      time: escapeHtml(memo.decision.decided_at_label || '')
    });
  }

  if (!messages.length) {
    return '<span class="text-muted">No messages yet.</span>';
  }

  return `<div class="memo-conversation-history-inner p-1">
    ${anchorHtml}
    <div class="d-flex flex-column gap-3">
      ${messages.map((message) => `
        <div class="employee-memo-chat-item ${message.role}">
          <div class="employee-memo-chat-meta">${message.name}${message.time ? ` • ${message.time}` : ''}</div>
          <div class="employee-memo-chat-bubble">${message.text}</div>
        </div>
      `).join('')}
    </div>
  </div>`;
}

window.openEmployeeMemoResponseModal = openEmployeeMemoResponseModal;
