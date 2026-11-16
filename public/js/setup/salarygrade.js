const SG_CFG = window.salaryGradeConfig || {};
const SG_ROUTES = SG_CFG.routes || {};
const SG_ROUTE_TEMPLATES = SG_CFG.routeTemplates || {};
const SG_PERMS = SG_CFG.permissions || {};
const SG_CSRF = SG_CFG.csrfToken || '';

let sgTable;

/* =========================
   LIVE COMMA FORMAT (MONEY)
========================== */
function unformatNumber(val) {
  if (val === null || val === undefined) return '';
  return String(val).replace(/,/g, '').trim();
}

function formatNumber(val, decimals = 2) {
  val = unformatNumber(val);
  if (val === '') return '';
  if (isNaN(val)) return '';

  const parts = val.split('.');
  const intRaw = (parts[0] || '').replace(/[^\d]/g, '');
  if (intRaw === '') return '';

  let dec = parts[1] !== undefined ? String(parts[1]).replace(/[^\d]/g, '') : '';
  if (dec.length > decimals) dec = dec.slice(0, decimals);

  const withComma = Number(intRaw).toLocaleString('en-US');
  return dec.length ? `${withComma}.${dec}` : withComma;
}

function liveFormatInput(el) {
  const decimals = el.id === 'mnamt' ? 4 : 2;
  const start = el.selectionStart ?? el.value.length;
  const old = el.value;

  const rawBeforeCaret = unformatNumber(old.slice(0, start));
  const formatted = formatNumber(old, decimals);
  el.value = formatted;

  const formattedBeforeCaret = formatNumber(rawBeforeCaret, decimals);
  const newPos = formattedBeforeCaret.length;

  try {
    el.setSelectionRange(newPos, newPos);
  } catch (e) {}
}

function bindLiveMoney() {
  $(document).on('input', '.money-input', function () {
    liveFormatInput(this);
  });

  $(document).on('blur', '.money-input', function () {
    this.value = formatNumber(this.value, this.id === 'mnamt' ? 4 : 2);
  });
}

/* =========================
   AUTO COMPUTE SALARY
========================== */
function toMoney(num) {
  num = Number(num || 0);
  return formatNumber(num.toFixed(2));
}

function toMinuteRate(num) {
  num = Number(num || 0);
  const truncated = Math.floor((num * 10000) + 1e-8) / 10000;
  return formatNumber(truncated.toFixed(4), 4);
}

function computeSalaryBreakdown() {
  const monthly = parseFloat(unformatNumber($('#sgamount').val())) || 0;
  const baseDaysInput = parseFloat(unformatNumber($('#base_days').val()));
  const baseDays = baseDaysInput > 0 && baseDaysInput <= 31 ? baseDaysInput : 22;

  const semiMonthly = monthly / 2;
  const perDay = Number((monthly / baseDays).toFixed(2));
  const perHour = Number((perDay / 8).toFixed(2));
  const perMinute = perHour / 60;

  $('#sghalf').val(toMoney(semiMonthly));
  $('#dayamt').val(toMoney(perDay));
  $('#hramt').val(toMoney(perHour));
  $('#mnamt').val(toMinuteRate(perMinute));
}

function bindSalaryAutoCompute() {
  $(document).on('input', '#sgamount, #base_days', function () {
    computeSalaryBreakdown();
  });

  $(document).on('blur', '#sgamount, #base_days', function () {
    computeSalaryBreakdown();
  });
}

$(document).ready(function () {
  bindLiveMoney();
  bindSalaryAutoCompute();

  sgTable = $('#sgTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    dom: "<'dt-scroll'tr>",
    pageLength: 10,
    columnDefs: [
      { targets: [8], orderable: false, searchable: false, className: 'text-end' },
      { targets: [2, 3, 4, 5, 6, 7], className: 'text-end' }
    ]
  });
  window.LeaveCreditDataTableFooter?.bind(sgTable);

  loadSG();

  $('#sgSearch').on('keyup', function () {
    sgTable.search(this.value).draw();
  });

  $('#sgForm').on('submit', function (e) {
    e.preventDefault();
    saveSG(false);
  });

  $('#sgBenefitsForm').on('submit', function (e) {
    e.preventDefault();
    saveBenefits();
  });
});

function loadSG() {
  ajaxRequest({
    method: 'GET',
    url: SG_ROUTES.load,
    data: null,
    successCallback: function (res) {
      const rows = res.data?.salarygrade || [];
      renderSG(rows);
    }
  });
}

function renderSG(rows) {
  sgTable.clear().draw();

  const data = rows.map(r => {
    const actions = `
      <div class="d-flex justify-content-end gap-1">
        ${SG_PERMS.update ? `
          <button class="btn btn-sm btn-outline-success action-btn"
                  title="Edit"
                  data-bs-toggle="tooltip"
                  data-bs-title="Edit"
                  onclick='openSGModal(${JSON.stringify(r)})'>
            <i class="fas fa-edit"></i>
          </button>
        ` : ''}

        ${SG_PERMS.updateBenefits ? `
          <button class="btn btn-sm btn-outline-warning action-btn"
                  title="Benefits"
                  data-bs-toggle="tooltip"
                  data-bs-title="Benefits"
                  onclick="openBenefits(${r.id})">
            <i class="fas fa-gift"></i>
          </button>
        ` : ''}

        ${SG_PERMS.delete ? `
          <button class="btn btn-sm btn-outline-danger action-btn"
                  title="Delete"
                  data-bs-toggle="tooltip"
                  data-bs-title="Delete"
                  onclick="deleteSG(${r.id}, '${String(r.code ?? '').replace(/'/g, "\\'")}')">
            <i class="fa fa-trash"></i>
          </button>
        ` : ''}
      </div>
    `;

    return [
      r.id,
      r.code ?? '',
      fmt(r.sgamount),
      fmt(r.base_days ?? 22),
      fmt(r.sghalf),
      fmt(r.dayamt),
      fmt(r.hramt),
      fmtMinuteRate(r.mnamt),
      actions
    ];
  });

  sgTable.rows.add(data).draw();

  try {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.forEach(function (el) {
      new bootstrap.Tooltip(el);
    });
  } catch (e) {}
}

function fmt(v) {
  v = v ?? 0;
  return Number(v).toLocaleString(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

function fmtMinuteRate(v) {
  return Number(v ?? 0).toLocaleString(undefined, {
    minimumFractionDigits: 4,
    maximumFractionDigits: 4
  });
}

function openSGModal(row = null) {
  $('#sgForm')[0].reset();
  $('#sg_id').val('');

  if (row) {
    $('#sgModalTitle').text('Edit');
    $('#sg_id').val(row.id);
    $('#sg_code').val(row.code);

    $('#sgamount').val(formatNumber(Number(row.sgamount ?? 0).toFixed(2)));
    $('#base_days').val(Number(row.base_days ?? 22).toFixed(2));
    $('#sghalf').val(formatNumber(Number(row.sghalf ?? 0).toFixed(2)));
    $('#dayamt').val(formatNumber(Number(row.dayamt ?? 0).toFixed(2)));
    $('#hramt').val(formatNumber(Number(row.hramt ?? 0).toFixed(2)));
    $('#mnamt').val(formatNumber(Number(row.mnamt ?? 0).toFixed(4), 4));
  } else {
    $('#sgModalTitle').text('Add New');
    $('#sgamount').val('');
    $('#base_days').val('22');
    $('#sghalf').val('');
    $('#dayamt').val('');
    $('#hramt').val('');
    $('#mnamt').val('');
  }

  $('#sgModal').modal('show');
}

function saveSG(openNew) {
  const isUpdate = $('#sg_id').val() !== '';

  const payload = {
    _token: SG_CSRF,
    id: $('#sg_id').val(),
    code: $('#sg_code').val(),
    sgamount: unformatNumber($('#sgamount').val()) || 0,
    base_days: unformatNumber($('#base_days').val()) || 22,
    sghalf: unformatNumber($('#sghalf').val()) || 0,
    dayamt: unformatNumber($('#dayamt').val()) || 0,
    hramt: unformatNumber($('#hramt').val()) || 0,
    mnamt: unformatNumber($('#mnamt').val()) || 0
  };

  ajaxRequest({
    method: isUpdate ? 'PUT' : 'POST',
    url: isUpdate ? SG_ROUTES.update : SG_ROUTES.create,
    data: payload,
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

      loadSG();

      if (openNew) {
        $('#sgForm')[0].reset();
        $('#sg_id').val('');
        $('#sg_code').focus();
      } else {
        $('#sgModal').modal('hide');
      }
    },
    errorCallback: function (xhr) {
      if (xhr.status === 409) {
        Swal.fire('Duplicate', xhr.responseJSON?.message || 'Duplicate code', 'warning');
        return;
      }

      if (xhr.status === 422) {
        const errs = xhr.responseJSON?.errors;
        const k = errs ? Object.keys(errs)[0] : null;
        Swal.fire('Validation', k ? errs[k][0] : 'Invalid', 'warning');
        return;
      }

      Swal.fire('Server Error', 'Something went wrong.', 'error');
    }
  });
}

function deleteSG(id, code) {
  Swal.fire({
    icon: 'warning',
    title: 'Delete?',
    html: `<b>${code}</b>`,
    showCancelButton: true,
    confirmButtonText: 'Delete',
    cancelButtonText: 'Cancel',
    reverseButtons: true
  }).then(r => {
    if (!r.isConfirmed) return;

    ajaxRequest({
      method: 'POST',
      url: SG_ROUTES.delete,
      data: { _token: SG_CSRF, id: id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted',
            timer: 1200,
            showConfirmButton: false
          });
          loadSG();
        } else {
          Swal.fire('Error', res.message || 'Delete failed', 'error');
        }
      },
      errorCallback: function () {
        Swal.fire('Error', 'Delete failed', 'error');
      }
    });
  });
}

function openBenefits(id) {
  const url = SG_ROUTE_TEMPLATES.benefits.replace(':id', id);

  ajaxRequest({
    method: 'GET',
    url: url,
    data: null,
    successCallback: function (res) {
      if (!res.success) return;

      const sg = res.data.salarygrade;
      const benefits = res.data.benefits || [];

      $('#sg_benefits_id').val(sg.id);
      $('#sgBenefitsTitle').text(`Benefits for ${sg.code}`);

      const body = benefits.map((b, idx) => {
        const amt = formatNumber(Number(b.amount ?? 0).toFixed(2));
        return `
          <tr>
            <td>${idx + 1}</td>
            <td>${b.name}</td>
            <td>
              <input type="text" inputmode="decimal"
                     class="form-control form-control-sm money-input"
                     data-benid="${b.benid}" value="${amt}">
            </td>
          </tr>
        `;
      }).join('');

      $('#sgBenefitsBody').html(body);
      $('#sgBenefitsModal').modal('show');
    }
  });
}

function saveBenefits() {
  const sgid = $('#sg_benefits_id').val();

  const items = [];
  $('#sgBenefitsBody input[data-benid]').each(function () {
    items.push({
      benid: $(this).data('benid'),
      amount: unformatNumber($(this).val()) || 0
    });
  });

  ajaxRequest({
    method: 'POST',
    url: SG_ROUTES.updateBenefits,
    data: { _token: SG_CSRF, sgid: sgid, items: items },
    successCallback: function (res) {
      if (res.success) {
        Swal.fire({
          icon: 'success',
          title: res.message || 'Saved',
          timer: 1200,
          showConfirmButton: false
        });
        $('#sgBenefitsModal').modal('hide');
      } else {
        Swal.fire('Error', res.message || 'Failed', 'error');
      }
    },
    errorCallback: function () {
      Swal.fire('Error', 'Failed to save benefits', 'error');
    }
  });
}

window.openSGModal = openSGModal;
window.deleteSG = deleteSG;
window.openBenefits = openBenefits;
