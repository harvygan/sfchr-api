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
    dom: "<'dt-scroll'tr>",
    pageLength: 10,
    lengthMenu: [10, 25, 50, 100],
    language: {
      emptyTable: 'No memos found.'
    },
    columnDefs: [
      { targets: [1, 4, 6, 9], className: 'text-center' }
    ]
  });

  window.LeaveCreditDataTableFooter?.bind(employeeMemoTable);

  $('#employeeMemoSearch').on('keyup', function () {
    employeeMemoTable.search(this.value).draw();
  });

  $('#employeeMemoCategoryFilter, #employeeMemoSeverityFilter, #employeeMemoStatusFilter, #employeeMemoDateFrom, #employeeMemoDateTo').on('change', function () {
    loadEmployeeMemos();
  });

  $('#employeeMemoResponseForm').on('submit', submitEmployeeMemoResponse);
  $('#employeeMemoResponseFiles').on('change', function () {
    const files = Array.from(this.files || []).map((file) => file.name);
    $('#employeeMemoSelectedFiles').text(files.length ? files.join(', ') : 'No files selected.');
  });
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

  $('#employeeMemoCategoryFilter, #employeeMemoSeverityFilter').select2({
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
    offense_category_id: $('#employeeMemoCategoryFilter').val() || '',
    severity_level_id: $('#employeeMemoSeverityFilter').val() || '',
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
      populateEmployeeMemoFilterOptions(response.data || {});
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

function populateEmployeeMemoFilterOptions(data) {
  const category = $('#employeeMemoCategoryFilter');
  const severity = $('#employeeMemoSeverityFilter');
  const currentCategory = String(category.val() || '');
  const currentSeverity = String(severity.val() || '');
  category.find('option:not(:first)').remove();
  severity.find('option:not(:first)').remove();
  (data.categories || []).forEach((item) => category.append(new Option(item.name, item.id)));
  (data.severity_levels || []).forEach((item) => severity.append(new Option(item.name, item.id)));
  category.val(currentCategory).trigger('change.select2');
  severity.val(currentSeverity).trigger('change.select2');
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
    const isAwaiting = Boolean(memo.awaiting_hr_reply);
    const attachments = Array.isArray(memo.attachments) ? memo.attachments : [];
    const attachmentLink = attachments.length
      ? attachments.map(renderEmployeeMemoAttachmentLink).join(' ')
      : '<span class="text-muted">-</span>';

    const latestResponse = Array.isArray(memo.responses) && memo.responses.length
      ? memo.responses[memo.responses.length - 1]
      : memo.response;
    const responseCount = Array.isArray(memo.responses) ? memo.responses.length : (memo.response ? 1 : 0);
    const responseHtml = latestResponse
      ? `<div>${escapeHtml(latestResponse.response_text || '')}</div><small class="d-block text-muted mt-1">${responseCount} response${responseCount === 1 ? '' : 's'} · Latest ${escapeHtml(latestResponse.responded_at_label || '')}</small>${renderEmployeeMemoAttachments(latestResponse.attachments || [])}`
      : '<span class="text-muted">No response submitted yet.</span>';

    const decisionHtml = memo.decision
      ? `<div class="fw-semibold mb-1">${escapeHtml(capitalize(String(memo.decision.decision_type || '').replace(/_/g, ' ')))}</div><small class="d-block text-muted mt-1">${escapeHtml(memo.decision.decided_at_label || '')}</small>`
      : '<span class="text-muted">No admin decision recorded yet.</span>';

    let actionHtml = `
      <div class="d-flex gap-2 justify-content-center">
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="openEmployeeMemoResponseModal(${memo.id})" title="View Details">
          <i class="fas fa-eye"></i>
        </button>`;

    if (!isAwaiting && canRespond) {
      actionHtml += `
        <button type="button" class="btn btn-sm btn-primary" onclick="openEmployeeMemoResponseModal(${memo.id})">
          <i class="fas fa-reply me-1"></i>${memo.effective_status === 'rejected' ? 'Respond Again' : 'Respond'}
        </button>`;
    }

    actionHtml += `</div>`;

    return [
      index + 1,
      severityBadge(memo),
      escapeHtml(memo.offense_category_name || 'Uncategorized'),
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
  const isAwaiting = Boolean(memo.awaiting_hr_reply);
  const isSuspended = memo.effective_status === 'suspended';
  const isApproved = memo.effective_status === 'approved';
  const isLocked = isAwaiting || isSuspended || isApproved;

  pendingMemoModalOpened = true;
  $('#employeeMemoResponseForm')[0].reset();
  $('#employeeMemoResponseId').val(memo.id);
  $('#employeeMemoResponseTitle').text(memo.title || '-');
  $('#employeeMemoConversation').html(renderEmployeeMemoConversation(memo));
  $('#employeeMemoResponseAttachments').html(renderEmployeeMemoAttachments(attachments));
  $('#employeeMemoSubmittedAttachments').html('');
  $('#employeeMemoSelectedFiles').text('No files selected.');
  $('textarea[name="response_text"]').val('');

  // Show or hide the response composer based on the conversation state
  const $composer = $('#employeeMemoResponseModal .memo-chat-composer');
  const $attachSection = $('#employeeMemoResponseModal .mt-3');
  const $awaitingNotice = $('#employeeMemoAwaitingNotice');

  if (isLocked) {
    $composer.addClass('d-none');
    $attachSection.addClass('d-none');
    if (!$awaitingNotice.length) {
      let noticeHtml;
      if (isApproved) {
        noticeHtml = `<div id="employeeMemoAwaitingNotice" class="alert alert-success d-flex align-items-center gap-2 mb-0 mt-3" role="alert">
            <i class="fas fa-check-circle fa-lg"></i>
            <div><strong>Memo Approved</strong> &mdash; This memo has been resolved. No further responses are needed.</div>
           </div>`;
      } else if (isAwaiting) {
        noticeHtml = `<div id="employeeMemoAwaitingNotice" class="alert alert-warning d-flex align-items-center gap-2 mb-0 mt-3" role="alert">
            <i class="fas fa-hourglass-half fa-lg"></i>
            <div><strong>Awaiting HR Reply</strong> &mdash; Your response has been submitted. You can reply again once HR/Admin responds.</div>
           </div>`;
      } else {
        noticeHtml = `<div id="employeeMemoAwaitingNotice" class="alert alert-danger d-flex align-items-center gap-2 mb-0 mt-3" role="alert">
            <i class="fas fa-ban fa-lg"></i>
            <div><strong>Account Restricted</strong> &mdash; Your account is currently suspended. Memo access is view-only.</div>
           </div>`;
      }
      $composer.closest('.border').append(noticeHtml);
    }
  } else {
    $composer.removeClass('d-none');
    $attachSection.removeClass('d-none');
    $awaitingNotice.remove();
  }

  // Scroll conversation to bottom
  setTimeout(() => {
    const chatBox = document.getElementById('employeeMemoConversation');
    if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;
  }, 80);

  $('#employeeMemoResponseModal').modal('show');
}

function submitEmployeeMemoResponse(e) {
  e.preventDefault();

  const form = document.getElementById('employeeMemoResponseForm');
  const fileInput = document.getElementById('employeeMemoResponseFiles');
  const selectedFiles = fileInput?.files || [];

  if (!selectedFiles.length) {
    Swal.fire('Attachment Required', 'Please attach at least one file before submitting your memo response.', 'warning');
    return;
  }

  const formData = new FormData(form);

  ajaxRequest({
    method: 'POST',
    url: window.employeeMemoRoutes.respond,
    data: formData,
    processData: false,
    contentType: false,
    successCallback: function (response) {
      // Clear input
      $('textarea[name="response_text"]').val('');
      $('#employeeMemoResponseFiles').val('');
      $('#employeeMemoSelectedFiles').text('No files selected.');
      
      const memoId = $('#employeeMemoResponseId').val();
      
      Swal.fire({ icon: 'success', title: 'Response Submitted', text: response.message, timer: 1800, showConfirmButton: false });
      
      // Refresh list and update current modal conversation
      loadEmployeeMemos(() => {
        const updatedMemo = employeeMemoRecords.find(m => Number(m.id) === Number(memoId));
        if (updatedMemo) {
          // Re-open the modal view with the updated state (will show awaiting notice automatically)
          openEmployeeMemoResponseModal(Number(memoId));
        }
      });
    },
    errorCallback: function (xhr) {
      const message = xhr?.status === 403
        ? (xhr.responseJSON?.message || 'Action not allowed.')
        : (xhr?.status === 422 && xhr.responseJSON?.errors
            ? Object.values(xhr.responseJSON.errors).flat().join('\n')
            : (xhr?.responseJSON?.message || 'Unable to submit memo response.'));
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

function severityBadge(memo) {
  const value = memo?.severity || '';
  const color = memo?.severity_color || (value === 'violation' ? 'danger' : value);
  const map = {
    info: 'bg-info-subtle text-info border border-info-subtle',
    warning: 'bg-warning-subtle text-warning border border-warning-subtle',
    violation: 'bg-danger-subtle text-danger border border-danger-subtle'
  };

  const badgeClass = memo?.severity_color
    ? `bg-${color}-subtle text-${color} border border-${color}-subtle`
    : (map[value] || 'bg-secondary-subtle text-secondary border border-secondary-subtle');
  return `<span class="badge ${badgeClass}">${escapeHtml(memo?.severity_name || capitalize(value))}</span>`;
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

  const responses = Array.isArray(memo?.responses) && memo.responses.length
    ? memo.responses
    : (memo?.response?.response_text ? [memo.response] : []);

  responses.forEach((response) => {
    const attachmentHtml = renderEmployeeMemoInlineConversationAttachments(response.attachments || []);
    messages.push({
      role: 'employee',
      name: employeeName,
      text: `${escapeHtml(response.response_text || '')}${attachmentHtml}`,
      time: escapeHtml(response.responded_at_label || ''),
      sortTime: response.responded_at_sort || response.responded_at_label || ''
    });
  });

  const decisionMessages = Array.isArray(memo?.decision_messages) && memo.decision_messages.length
    ? memo.decision_messages
    : (memo?.decision?.remarks || memo?.decision?.decision_type ? [memo.decision] : []);

  decisionMessages.forEach((decisionMessage) => {
    const status = decisionMessage.decision_type || '';
    const map = {
      pending: 'bg-secondary-subtle text-secondary border border-secondary-subtle',
      responded: 'bg-primary-subtle text-primary border border-primary-subtle',
      approved: 'bg-success-subtle text-success border border-success-subtle',
      under_review: 'bg-warning-subtle text-warning border border-warning-subtle',
      suspended: 'bg-danger-subtle text-danger border border-danger-subtle',
      rejected: 'bg-danger-subtle text-danger border border-danger-subtle'
    };
    const badgeClass = map[status] || 'bg-secondary-subtle text-secondary border border-secondary-subtle';
    const suspensionRange = status === 'suspended' && decisionMessage.suspension_range_label
      ? `<div class="small text-danger mb-1"><i class="fas fa-calendar-alt me-1"></i>${escapeHtml(decisionMessage.suspension_range_label)}</div>`
      : '';
    const badgeHtml = `<div class="mb-1"><span class="badge ${badgeClass}" style="font-size: 0.65rem; padding: 0.25em 0.6em;">${capitalize(status.replace(/_/g, ' '))}</span></div>${suspensionRange}`;

    messages.push({
      role: 'admin',
      name: escapeHtml(decisionMessage.decided_by_name || memo.assigned_by_name || 'Admin'),
      text: `${badgeHtml}${escapeHtml(decisionMessage.remarks || '')}`,
      time: escapeHtml(decisionMessage.decided_at_label || ''),
      sortTime: decisionMessage.decided_at_sort || decisionMessage.decided_at_label || ''
    });
  });

  if (!messages.length) {
    return '<span class="text-muted">No messages yet.</span>';
  }

  messages.sort((a, b) => {
    const left = Date.parse(a.sortTime || '') || 0;
    const right = Date.parse(b.sortTime || '') || 0;
    return left - right;
  });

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

function renderEmployeeMemoInlineConversationAttachments(attachments) {
  if (!Array.isArray(attachments) || !attachments.length) {
    return '';
  }

  return `<div class="memo-chat-attachments mt-2">${attachments.map(renderEmployeeMemoConversationAttachmentLink).join('')}</div>`;
}

function renderEmployeeMemoConversationAttachmentLink(file) {
  const name = escapeHtml(file?.name || 'Attachment');
  const type = escapeHtml(file?.extension ? file.extension.toUpperCase() : 'FILE');

  return `<a href="${file?.url || '#'}" target="_blank" class="employee-memo-attachment-chip" title="${name}">
    <i class="bi bi-paperclip"></i>
    <span>${name}</span>
    <small class="ms-1 text-muted">${type}</small>
  </a>`;
}
