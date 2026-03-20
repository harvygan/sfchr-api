const PERMS = window.deductionPermissions || {};
const DEDUCTION_ROUTES = window.deductionRoutes || {};

let DeductionsTable;

function unformatNumber(val) {
  if (val === null || val === undefined) return '';
  return String(val).replace(/,/g, '').trim();
}

function formatNumber(val) {
  val = unformatNumber(val);
  if (val === '') return '';
  if (isNaN(val)) return '';

  const parts = val.split('.');
  const intPartRaw = (parts[0] || '').replace(/[^\d]/g, '');
  if (intPartRaw === '') return '';

  let decPart = parts[1] !== undefined ? String(parts[1]).replace(/[^\d]/g, '') : '';
  if (decPart.length > 2) decPart = decPart.slice(0, 2);

  const withComma = Number(intPartRaw).toLocaleString('en-US');
  return decPart.length ? `${withComma}.${decPart}` : withComma;
}

function liveFormatInput(el) {
  const start = el.selectionStart ?? el.value.length;
  const old = el.value;
  const rawBeforeCaret = unformatNumber(old.slice(0, start));
  const formatted = formatNumber(old);

  el.value = formatted;

  const formattedBeforeCaret = formatNumber(rawBeforeCaret);
  const newPos = formattedBeforeCaret.length;

  try {
    el.setSelectionRange(newPos, newPos);
  } catch (e) {}
}

function bindLiveNumberFormatting() {
  $(document).on('input', '.contri-field, .sss-field, .tax-input', function () {
    liveFormatInput(this);
  });

  $(document).on('blur', '.contri-field, .sss-field, .tax-input', function () {
    this.value = formatNumber(this.value);
  });
}

window.taxNoTable = function (response) {
  const headers = response.headers || [];
  const ex = response.exemptionValues || [];
  const st = response.statusValues || [];

  if (!headers.length) {
    document.getElementById('contribution-table').innerHTML =
      `<div class="alert alert-info mb-0">No Exemption/Status rows yet.</div>`;
    return;
  }

  window.__taxHeaders = headers
    .map(h => parseInt(h, 10))
    .filter(n => !isNaN(n))
    .sort((a, b) => a - b);

  const canEdit = PERMS.addExemption;
  const ths = headers.map(h => `<th class="text-center">NOH ${h}</th>`).join('');

  const exTds = headers.map((h, i) => `
    <td>
      <input class="form-control form-control-sm tax-ex-input"
        data-noh="${h}" data-field="rexem"
        value="${formatNumber(ex[i] ?? 0)}"
        ${canEdit ? '' : 'disabled'}>
    </td>
  `).join('');

  const stTds = headers.map((h, i) => `
    <td>
      <input class="form-control form-control-sm tax-st-input"
        data-noh="${h}" data-field="rstaus"
        value="${formatNumber(st[i] ?? 0)}"
        ${canEdit ? '' : 'disabled'}>
    </td>
  `).join('');

  const html = `
    <table class="table table-bordered align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th style="width:180px">Field</th>
          ${ths}
        </tr>
      </thead>
      <tbody>
        <tr>
          <th>Exemption</th>
          ${exTds}
        </tr>
        <tr>
          <th>Status</th>
          ${stTds}
        </tr>
      </tbody>
    </table>
  `;

  document.getElementById('contribution-table').innerHTML = html;
};

window.renderSalaryTable = function (grouped) {
  const $theadRow = $('#salary-bracket-table thead tr');
  const $tbody = $('#salary-bracket-table tbody');

  if (!Array.isArray(grouped) || grouped.length === 0) {
    $theadRow.html('<th class="text-center">No brackets yet.</th>');
    $tbody.html('');
    return;
  }

  let taxNos = Array.isArray(window.__taxHeaders) && window.__taxHeaders.length
    ? window.__taxHeaders
    : (() => {
        const set = new Set();
        grouped.forEach(b => (b.salaries || []).forEach(s => set.add(parseInt(s.taxno, 10))));
        return Array.from(set).filter(n => !isNaN(n)).sort((a, b) => a - b);
      })();

  if (!taxNos.length) {
    $theadRow.html('<th class="text-center">Please add Exemption/Status first.</th>');
    $tbody.html('');
    return;
  }

  const canEditBracket = PERMS.updateBracket;
  const canEditSalary = PERMS.updateSalary;

  $theadRow.html(`
    <th style="width:260px">Bracket</th>
    ${taxNos.map(n => `<th class="text-center">NOH ${n}</th>`).join('')}
  `);

  const rowsHtml = grouped.map(b => {
    const map = new Map((b.salaries || []).map(x => [parseInt(x.taxno, 10), x.amount]));
    const titleInput = `
      <input class="form-control form-control-sm bracket-title-input"
        data-id="${b.id}"
        value="${(b.bracket_name ?? '').toString().replace(/"/g, '&quot;')}"
        ${canEditBracket ? '' : 'disabled'}>
    `;

    const cells = taxNos.map(n => `
      <td>
        <input class="form-control form-control-sm tax-input salary-input"
          data-taxtablename="${b.id}"
          data-taxno="${n}"
          value="${formatNumber(map.get(n) ?? 0)}"
          ${canEditSalary ? '' : 'disabled'}>
      </td>
    `).join('');

    return `<tr><td>${titleInput}</td>${cells}</tr>`;
  }).join('');

  $tbody.html(rowsHtml);
};

window.createExemptionStatus = function () {
  if (!PERMS.addExemption) {
    Swal.fire('Denied', 'You do not have permission to add exemption/status.', 'warning');
    return;
  }

  const deductionId = $('#deduction_id_table').val();

  ajaxRequest({
    method: 'POST',
    url: DEDUCTION_ROUTES.createExemptionStatus,
    data: { deduction: deductionId },
    successCallback: function (res) {
      if (res.success) {
        contributionTaxModal(deductionId);
      } else {
        Swal.fire('Error', res.message || 'Failed to add exemption/status.', 'error');
      }
    },
    errorCallback: function (err) {
      const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Request failed.';
      Swal.fire('Error', msg, 'error');
      console.error(err);
    }
  });
};

window.CreateBracket = function () {
  if (!PERMS.createBracket) {
    Swal.fire('Denied', 'You do not have permission to create bracket.', 'warning');
    return;
  }

  const deductionId = $('#deduction_id_table').val();

  ajaxRequest({
    method: 'POST',
    url: DEDUCTION_ROUTES.createBracket,
    data: { deduction: deductionId },
    successCallback: function (res) {
      if (res.success) {
        contributionTaxModal(deductionId);
      } else {
        Swal.fire('Error', res.message || 'Failed to create bracket.', 'error');
      }
    },
    errorCallback: function (err) {
      const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Request failed.';
      Swal.fire('Error', msg, 'error');
      console.error(err);
    }
  });
};

$(document).off('change', '#contribution-table .tax-ex-input, #contribution-table .tax-st-input')
  .on('change', '#contribution-table .tax-ex-input, #contribution-table .tax-st-input', function () {
    if (!PERMS.addExemption) {
      Swal.fire('Denied', 'You do not have permission to update exemption/status.', 'warning');
      return;
    }

    const deductionId = $('#deduction_id_table').val();
    const noh = $(this).data('noh');
    const field = $(this).data('field');
    const value = unformatNumber($(this).val());

    const payload = { deduction: deductionId, noh: noh };
    payload[field] = value;

    ajaxRequest({
      method: 'PUT',
      url: DEDUCTION_ROUTES.updateExemptionStatus,
      data: payload
    });
  });

$(document).off('change', '#salary-bracket-table .bracket-title-input')
  .on('change', '#salary-bracket-table .bracket-title-input', function () {
    if (!PERMS.updateBracket) {
      Swal.fire('Denied', 'You do not have permission to update bracket.', 'warning');
      return;
    }

    const id = $(this).data('id');
    const taxtitle = $(this).val();

    ajaxRequest({
      method: 'POST',
      url: DEDUCTION_ROUTES.updateBracket,
      data: { id, taxtitle }
    });
  });

$(document).off('change', '#salary-bracket-table .salary-input')
  .on('change', '#salary-bracket-table .salary-input', function () {
    if (!PERMS.updateSalary) {
      Swal.fire('Denied', 'You do not have permission to update salary.', 'warning');
      return;
    }

    const taxtablename = $(this).data('taxtablename');
    const taxno = $(this).data('taxno');
    const sgamt = unformatNumber($(this).val());

    ajaxRequest({
      method: 'POST',
      url: DEDUCTION_ROUTES.updateSalary,
      data: { taxtablename, taxno, sgamt }
    });
  });

$(document).ready(function () {
  bindLiveNumberFormatting();

  DeductionsTable = $('#DeductionsTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom:
      "<'dt-scroll'tr>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    columnDefs: [
      { targets: 7, orderable: false, searchable: false, className: 'text-end' },
      { targets: [4, 5, 6], orderable: false, searchable: false, className: 'text-center' }
    ]
  });

  loadDeductions();

  $('#deductionSearch').on('keyup', function () {
    DeductionsTable.search(this.value).draw();
  });

  $('#DeductionForm').on('submit', function (e) {
    e.preventDefault();

    const isUpdate = !!$('#DeductionForm input[name="id"]').val();

    if (isUpdate && !PERMS.updateDeduction) {
      Swal.fire('Denied', 'You do not have permission to update deduction.', 'warning');
      return;
    }

    if (!isUpdate && !PERMS.createDeduction) {
      Swal.fire('Denied', 'You do not have permission to create deduction.', 'warning');
      return;
    }

    const formArray = $(this).serializeArray();
    const formData = {};

    $.each(formArray, function (_, field) {
      formData[field.name] = field.value;
    });

    formData.obliga = $('#obligaInput').is(':checked') ? 1 : 0;

    const url = isUpdate ? DEDUCTION_ROUTES.updateDeduction : DEDUCTION_ROUTES.createDeduction;
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function (res) {
        if (res.success) {
          $('#deductionModal').modal('hide');

          $('#deductionModal').one('hidden.bs.modal', function () {
            Swal.fire({
              icon: 'success',
              title: isUpdate ? 'Deduction Updated!' : 'Deduction Saved!',
              text: res.message,
              timer: 2000,
              showConfirmButton: false
            });

            loadDeductions();
          });
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Failed to save deduction'
          });
        }
      },
      errorCallback: function (err) {
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        Swal.fire({
          icon: 'error',
          title: 'Error',
          text: msg
        });
        console.error(err);
      }
    });
  });
});

function loadDeductions() {
  ajaxRequest({
    method: 'GET',
    url: DEDUCTION_ROUTES.loadDeduction,
    data: null,
    successCallback: function (response) {
      parseDeduction(response.data.deduction || []);
    }
  });
}

function parseDeduction(res) {
  DeductionsTable.clear().draw();

  if (!res || res.length === 0) {
    DeductionsTable.draw();
    return;
  }

  const dataToAdd = res.map(row => {
    const showContriBtn = !(String(row.deductype) === "0" && String(row.groupto) === "0");
    const dt = String(row.deductype || "");

    let contriBtn = '';

    if (showContriBtn && PERMS.viewDeduction) {
      if (dt === "1" || dt === "2") {
        contriBtn = `
          <button class="btn btn-sm btn-outline-warning me-1"
                  title="Contribution Table"
                  onclick="contributionModal('${row.id}')">
            <i class="fas fa-table"></i>
          </button>`;
      } else if (dt === "3") {
        contriBtn = `
          <button class="btn btn-sm btn-outline-warning me-1"
                  title="SSS Contribution Table"
                  onclick="contributionSSSModal('${row.id}')">
            <i class="fas fa-table"></i>
          </button>`;
      } else if (dt === "4") {
        contriBtn = PERMS.viewDeductionArray ? `
          <button class="btn btn-sm btn-outline-warning me-1"
                  title="Tax Table"
                  onclick="contributionTaxModal('${row.id}')">
            <i class="fas fa-table"></i>
          </button>` : '';
      }
    }

    const contriText = row.contritype == 1 ? 'Monthly' : (row.contritype == 2 ? 'Semi-Monthly' : '—');
    const canUpdateFlags = PERMS.updateContributionDeduction;

    return [
      `${row.id}`,
      `${row.code ?? ''}`,
      `${row.name ?? ''}`,
      `${contriText}`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="obliga"
          ${String(row.obliga) === "1" ? 'checked' : ''}
          ${canUpdateFlags ? '' : 'disabled'}>`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="taxable"
          ${String(row.taxable) === "1" ? 'checked' : ''}
          ${canUpdateFlags ? '' : 'disabled'}>`,

      `<input class="form-check-input deduction-checkbox"
          type="checkbox"
          data-id="${row.id}"
          data-field="ssscon"
          ${String(row.ssscon) === "1" ? 'checked' : ''}
          ${canUpdateFlags ? '' : 'disabled'}>`,

      `
        ${PERMS.updateDeduction ? `
          <button class="btn btn-sm btn-outline-success me-1"
              title="Edit"
              onclick='openDeductionModal(${JSON.stringify(row)})'>
              <i class="fas fa-edit"></i>
          </button>
        ` : ''}

        ${contriBtn}

        ${PERMS.deleteDeduction ? `
          <button class="btn btn-sm btn-outline-danger"
              title="Delete"
              onclick="deleteDeduction(
                ${row.id},
                '${String(row.code ?? '').replace(/'/g, "\\'")}',
                '${String(row.name ?? '').replace(/'/g, "\\'")}'
              )">
              <i class="fas fa-trash"></i>
          </button>
        ` : ''}
      `
    ];
  });

  DeductionsTable.rows.add(dataToAdd).draw();

  $('#DeductionsTable')
    .off('change', '.deduction-checkbox')
    .on('change', '.deduction-checkbox', function () {
      if (!PERMS.updateContributionDeduction) {
        const isChecked = $(this).is(':checked');
        $(this).prop('checked', !isChecked);
        Swal.fire('Denied', 'You do not have permission to update deduction flags.', 'warning');
        return;
      }

      const $cb = $(this);
      const id = $cb.data('id');
      const field = $cb.data('field');
      const value = $cb.is(':checked') ? 1 : 0;

      ajaxRequest({
        method: 'POST',
        url: DEDUCTION_ROUTES.updateContributionDeduction,
        data: { id, field, value },
        errorCallback: function () {
          $cb.prop('checked', !value);
          Swal.fire('Error', 'Update failed.', 'error');
        }
      });
    });
}

function openDeductionModal(deduction = null) {
  $('#DeductionForm')[0].reset();

  if (deduction) {
    if (!PERMS.updateDeduction) {
      Swal.fire('Denied', 'You do not have permission to update deduction.', 'warning');
      return;
    }

    $('#DeductionModalTitle').text('Update Deduction');
    $('#DeductionModalSubmit').html('<i class="fas fa-save me-1"></i> Update Deduction');

    $('#DeductionForm input[name="id"]').val(deduction.id);
    $('#DeductionForm input[name="code"]').val(deduction.code);
    $('#DeductionForm input[name="name"]').val(deduction.name);
    $('#DeductionForm select[name="contritype"]').val(deduction.contritype);
    $('#DeductionForm select[name="deductype"]').val(deduction.deductype);
    $('#DeductionForm select[name="groupto"]').val(deduction.groupto);
    $('#obligaInput').prop('checked', String(deduction.obliga) === "1");
  } else {
    if (!PERMS.createDeduction) {
      Swal.fire('Denied', 'You do not have permission to create deduction.', 'warning');
      return;
    }

    $('#DeductionModalTitle').text('Add Deduction');
    $('#DeductionModalSubmit').html('<i class="fas fa-save me-1"></i> Save Deduction');
    $('#DeductionForm input[name="id"]').val('');
    $('#obligaInput').prop('checked', false);
  }

  $('#deductionModal').modal('show');
}

function contributionModal(contriId) {
  $('#contribution_id').val(contriId);

  ajaxRequest({
    method: 'POST',
    url: DEDUCTION_ROUTES.loadContributionTable,
    data: { deduction_id: contriId },
    successCallback: function (res) {
      let rows = '';

      if (res.data.deduction && res.data.deduction.length > 0) {
        res.data.deduction.forEach((item, index) => {
          const ee = parseFloat(item.see || 0);
          const er = parseFloat(item.ser || 0);
          const totalRaw = (ee + er).toFixed(2);

          rows += `
            <tr data-id="${item.id}">
              <td class="text-center">${index + 1}</td>

              <td style="min-width:160px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="sgrage1" value="${formatNumber(item.sgrage1 ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:160px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="sgrage2" value="${formatNumber(item.sgrage2 ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:150px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="sg" value="${formatNumber(item.sg ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:140px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="see" value="${formatNumber(item.see ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:140px">
                <input type="text" class="form-control form-control-sm contri-input contri-field"
                       data-field="ser" value="${formatNumber(item.ser ?? '')}"
                       ${PERMS.updateDeductionTable ? '' : 'disabled'}>
              </td>

              <td style="min-width:160px">
                <input type="text" class="form-control form-control-sm contri-input" readonly
                       value="${formatNumber(totalRaw)}">
              </td>

              <td class="text-center">
                ${PERMS.deleteDeductionTable ? `
                  <button class="btn btn-sm btn-outline-danger btn-action-sm btn-delete-row"
                          type="button" title="Delete Row">
                    <i class="fas fa-trash"></i>
                  </button>
                ` : ''}
              </td>
            </tr>
          `;
        });
      } else {
        rows = `
          <tr>
            <td colspan="8" class="text-center text-muted py-4">
              No contribution table yet.
              ${PERMS.createDeductionTable ? `Click <strong>Add Row</strong> to create one.` : ''}
            </td>
          </tr>
        `;
      }

      $('#contributionTableBody').html(rows);
      $('#contributionModal').modal('show');
    }
  });
}

function contributionSSSModal(contriId) {
  if (!PERMS.viewSSSTable) {
    Swal.fire('Denied', 'You do not have permission to view SSS table.', 'warning');
    return;
  }

  $('#sss_contribution_id').val(contriId);

  ajaxRequest({
    method: 'POST',
    url: DEDUCTION_ROUTES.loadSssTable,
    data: { deduction_id: contriId },
    successCallback: function (res) {
      let rows = '';

      if (res.data.deduction && res.data.deduction.length > 0) {
        res.data.deduction.forEach((item, index) => {
          const er = parseFloat(item.ser || 0);
          const ee = parseFloat(item.see || 0);
          const totalRaw = (er + ee).toFixed(2);

          rows += `
            <tr data-id="${item.id}">
              <td class="text-center">${index + 1}</td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field"
                       data-field="sgrage1"
                       value="${formatNumber(item.sgrage1 ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field"
                       data-field="sgrage2"
                       value="${formatNumber(item.sgrage2 ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field"
                       data-field="sg"
                       value="${formatNumber(item.sg ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field sss-er"
                       data-field="ser"
                       value="${formatNumber(item.ser ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-field sss-ee"
                       data-field="see"
                       value="${formatNumber(item.see ?? '')}"
                       ${PERMS.updateSSSTable ? '' : 'disabled'}>
              </td>

              <td>
                <input type="text"
                       class="form-control form-control-sm sss-input sss-total"
                       value="${formatNumber(totalRaw)}"
                       readonly>
              </td>

              <td class="text-center">
                ${PERMS.deleteSSSTable ? `
                  <button class="btn btn-sm btn-outline-danger btn-action-sm btn-delete-sss-row"
                          type="button" title="Delete Row">
                    <i class="fas fa-trash"></i>
                  </button>
                ` : ''}
              </td>
            </tr>
          `;
        });
      } else {
        rows = `
          <tr>
            <td colspan="8" class="text-center text-muted py-4">
              No SSS table yet.
              ${PERMS.createSSSTable ? `Click <strong>Add Row</strong> to create one.` : ''}
            </td>
          </tr>
        `;
      }

      $('#sssContributionTableBody').html(rows);
      $('#contributionSSSModal').modal('show');
    }
  });
}

function createSSSDeductionTable() {
  if (!PERMS.createSSSTable) {
    Swal.fire('Denied', 'You do not have permission to create SSS table rows.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: DEDUCTION_ROUTES.createSssTable,
    data: { deduction_id: $('#sss_contribution_id').val() },
    successCallback: function () {
      contributionSSSModal($('#sss_contribution_id').val());
    }
  });
}

$(document).off('change', '#sssContributionTableBody .sss-field')
  .on('change', '#sssContributionTableBody .sss-field', function () {
    if (!PERMS.updateSSSTable) {
      Swal.fire('Denied', 'You do not have permission to update SSS table.', 'warning');
      return;
    }

    const $row = $(this).closest('tr');
    const id = $row.data('id');

    const payload = {
      id: id,
      sgrage1: unformatNumber($row.find('[data-field="sgrage1"]').val()),
      sgrage2: unformatNumber($row.find('[data-field="sgrage2"]').val()),
      sg: unformatNumber($row.find('[data-field="sg"]').val()),
      ser: unformatNumber($row.find('[data-field="ser"]').val()),
      see: unformatNumber($row.find('[data-field="see"]').val())
    };

    ajaxRequest({
      method: 'POST',
      url: DEDUCTION_ROUTES.updateSssTable,
      data: payload,
      successCallback: function (res) {
        if (res.success) {
          const er = parseFloat(unformatNumber($row.find('[data-field="ser"]').val()) || 0);
          const ee = parseFloat(unformatNumber($row.find('[data-field="see"]').val()) || 0);
          const total = er + ee;
          $row.find('.sss-total').val(formatNumber(total.toFixed(2)));
        } else {
          Swal.fire('Error', res.message || 'Failed to update SSS row.', 'error');
        }
      },
      errorCallback: function (err) {
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Failed to update SSS row.';
        Swal.fire('Error', msg, 'error');
        console.error(err);
      }
    });
  });

$(document).off('click', '#sssContributionTableBody .btn-delete-sss-row')
  .on('click', '#sssContributionTableBody .btn-delete-sss-row', function () {
    if (!PERMS.deleteSSSTable) {
      Swal.fire('Denied', 'You do not have permission to delete SSS table rows.', 'warning');
      return;
    }

    const $row = $(this).closest('tr');
    const id = $row.data('id');

    Swal.fire({
      title: 'Delete row?',
      text: 'This SSS row will be permanently deleted.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#d33',
      confirmButtonText: 'Yes, delete',
      cancelButtonText: 'Cancel'
    }).then((result) => {
      if (!result.isConfirmed) return;

      ajaxRequest({
        method: 'POST',
        url: DEDUCTION_ROUTES.deleteSssTable,
        data: { id: id },
        successCallback: function (res) {
          if (res.success) {
            contributionSSSModal($('#sss_contribution_id').val());
          } else {
            Swal.fire('Error', res.message || 'Failed to delete row.', 'error');
          }
        },
        errorCallback: function (err) {
          const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Failed to delete row.';
          Swal.fire('Error', msg, 'error');
          console.error(err);
        }
      });
    });
  });

$(document).off('input', '#sssContributionTableBody .sss-er, #sssContributionTableBody .sss-ee')
  .on('input', '#sssContributionTableBody .sss-er, #sssContributionTableBody .sss-ee', function () {
    const $row = $(this).closest('tr');
    const er = parseFloat(unformatNumber($row.find('.sss-er').val()) || 0);
    const ee = parseFloat(unformatNumber($row.find('.sss-ee').val()) || 0);
    const total = er + ee;
    $row.find('.sss-total').val(formatNumber(total.toFixed(2)));
  });

$(document).off('change', '#contributionTableBody .contri-field')
  .on('change', '#contributionTableBody .contri-field', function () {
    if (!PERMS.updateDeductionTable) {
      Swal.fire('Denied', 'You do not have permission to update deduction table.', 'warning');
      return;
    }

    const $row = $(this).closest('tr');
    const id = $row.data('id');

    const payload = {
      id: id,
      sgrage1: unformatNumber($row.find('[data-field="sgrage1"]').val()),
      sgrage2: unformatNumber($row.find('[data-field="sgrage2"]').val()),
      sg: unformatNumber($row.find('[data-field="sg"]').val()),
      ser: unformatNumber($row.find('[data-field="ser"]').val()),
      see: unformatNumber($row.find('[data-field="see"]').val())
    };

    ajaxRequest({
      method: 'POST',
      url: DEDUCTION_ROUTES.updateDeductionTable,
      data: payload,
      successCallback: function () {
        contributionModal($('#contribution_id').val());
      }
    });
  });

$(document).off('click', '#contributionTableBody .btn-delete-row')
  .on('click', '#contributionTableBody .btn-delete-row', function () {
    if (!PERMS.deleteDeductionTable) {
      Swal.fire('Denied', 'You do not have permission to delete deduction table rows.', 'warning');
      return;
    }

    const $row = $(this).closest('tr');
    const id = $row.data('id');

    Swal.fire({
      title: 'Delete row?',
      text: 'This record will be permanently deleted.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#d33',
      confirmButtonText: 'Yes, delete',
      cancelButtonText: 'Cancel'
    }).then((result) => {
      if (!result.isConfirmed) return;

      ajaxRequest({
        method: 'POST',
        url: DEDUCTION_ROUTES.deleteDeductionTable,
        data: { id: id },
        successCallback: function () {
          contributionModal($('#contribution_id').val());
        }
      });
    });
  });

function createDeductionTable() {
  if (!PERMS.createDeductionTable) {
    Swal.fire('Denied', 'You do not have permission to create deduction table rows.', 'warning');
    return;
  }

  ajaxRequest({
    method: 'POST',
    url: DEDUCTION_ROUTES.createDeductionTable,
    data: { deduction_id: $('#contribution_id').val() },
    successCallback: function () {
      contributionModal($('#contribution_id').val());
    }
  });
}

function contributionTaxModal(id) {
  if (!PERMS.viewDeductionArray) {
    Swal.fire('Denied', 'You do not have permission to view deduction array (tax tables).', 'warning');
    return;
  }

  $('#contributionTaxModal').modal('show');
  $('#deduction_id_table').val(id);

  window.__taxHeaders = [];

  document.getElementById('contribution-table').innerHTML = '';
  document.querySelector('#salary-bracket-table tbody').innerHTML = '';
  document.querySelector('#salary-bracket-table thead tr').innerHTML = '';

  ajaxRequest({
    method: 'POST',
    url: DEDUCTION_ROUTES.loadDeductionArray,
    data: { deduction_id: id },
    successCallback: function (response) {
      window.taxNoTable(response);
    }
  });

  ajaxRequest({
    method: 'POST',
    url: DEDUCTION_ROUTES.loadDeductionArrayBracket,
    data: { deduction_id: id },
    successCallback: function (response) {
      window.renderSalaryTable(response);
    }
  });
}

function deleteDeduction(id, code = '', name = '') {
  if (!PERMS.deleteDeduction) {
    Swal.fire('Denied', 'You do not have permission to delete deduction.', 'warning');
    return;
  }

  Swal.fire({
    icon: 'warning',
    title: 'Delete Permanently',
    html: `
      <div class="text-start">
        <div><strong>${code}</strong> ${name}</div>
        <div class="mt-2 text-muted">Are you sure you want to delete this record?</div>
      </div>
    `,
    showCancelButton: true,
    confirmButtonText: 'Yes',
    cancelButtonText: 'No',
    reverseButtons: true
  }).then((result) => {
    if (!result.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: DEDUCTION_ROUTES.deleteDeduction,
      data: { id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            text: res.message || 'Deleted successfully.',
            timer: 2000,
            showConfirmButton: false
          });

          loadDeductions();
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Delete failed'
          });
        }
      },
      errorCallback: function (err) {
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        Swal.fire({
          icon: 'error',
          title: 'Server Error',
          text: msg
        });
        console.error(err);
      }
    });
  });
}

window.openDeductionModal = openDeductionModal;
window.contributionModal = contributionModal;
window.contributionSSSModal = contributionSSSModal;
window.contributionTaxModal = contributionTaxModal;
window.createDeductionTable = createDeductionTable;
window.createSSSDeductionTable = createSSSDeductionTable;
window.deleteDeduction = deleteDeduction;