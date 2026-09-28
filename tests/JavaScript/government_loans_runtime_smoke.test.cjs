const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

function createElement(name, values = {}) {
  const listeners = {};
  return {
    name,
    value: values.value ?? '',
    checked: false,
    required: false,
    textContent: '',
    innerHTML: '',
    options: [],
    dataset: {},
    classList: { add() {}, remove() {}, toggle() {} },
    addEventListener(type, handler) { listeners[type] = handler; },
    getListener(type) { return listeners[type]; },
    querySelectorAll() { return []; },
    add(option) { this.options.push(option); },
    contains(candidate) { return candidate === this; },
    closest() { return null; },
    reset() {},
  };
}

test('Government Loan page initializes and performs the default list request', async () => {
  const elements = new Map();
  const form = createElement('form');
  form.elements = {};
  for (const name of [
    'calculator_mode', 'coverage_type', 'official_monthly_amortization', 'term_months',
    'government_loan_id', 'approved_principal', 'official_total_payable',
    'interest_rate_percent', 'interest_amount', 'fees', 'penalties', 'prior_balance',
    'planned_end_mode', 'planned_end_year', 'planned_end_month', 'planned_end_payroll_period',
  ]) {
    form.elements[name] = createElement(name, { value: name === 'calculator_mode' ? 'monthly_amount' : name === 'coverage_type' ? 'cutoff' : name === 'planned_end_mode' ? 'auto' : '' });
  }
  elements.set('#governmentLoanTermsForm', form);
  elements.set('#governmentLoanAdminTable tbody', createElement('tbody'));
  for (const id of [
    '#governmentLoanAdminTable', '#governmentLoanAdminError', '#governmentLoanTermsError',
    '#governmentLoanRequestSummary', '#governmentLoanAdminDetailBody', '#governmentLoanScheduleBody',
    '#governmentLoanStatus', '#governmentLoanAgencyStatus', '#governmentLoanAdminSearch',
    '#governmentLoanMonthlyGroup', '#governmentLoanTermGroup', '#governmentLoanInterestCharges',
    '#governmentLoanEstimatedTotal', '#governmentLoanUseEstimate', '#governmentLoanPreview',
    '#governmentLoanStartPeriod', '#governmentLoanPlannedEnd', '#governmentLoanRegularPeriods',
    '#governmentLoanWeeklyPeriods', '#governmentLoanSelectionTitle', '#governmentLoanPreviewButton',
    '#governmentLoanOfficialReference', '#governmentLoanAdminDetailModal', '#governmentLoanTermsModal',
    '#governmentLoanPlannedEndMode', '#governmentLoanFixedEndGroup', '#governmentLoanPlannedEndPeriodLabel',
    '#governmentLoanResetPlannedEnd',
  ]) {
    elements.set(id, createElement(id, { value: id === '#governmentLoanStatus' ? 'all' : id === '#governmentLoanAgencyStatus' ? 'all' : '' }));
  }

  const tableElement = elements.get('#governmentLoanAdminTable');
  const requests = [];
  const table = {
    clear() {},
    draw() {},
    search() { return this; },
    row: { add() { return this; } },
  };
  const jquery = () => ({ DataTable: () => table });
  jquery.fn = {};
  const context = {
    window: {
      governmentLoanAdminConfig: { routes: { list: '/transaction/government-loans/list', show: '/transaction/government-loans/__ID__' } },
    },
    document: { querySelector: selector => elements.get(selector) || createElement(selector) },
    $: jquery,
    bootstrap: { Modal: { getOrCreateInstance: () => ({ show() {} }) }, Collapse: { getOrCreateInstance: () => ({ show() {} }) } },
    fetch: async url => {
      requests.push(String(url));
      return { ok: true, json: async () => ({ data: [] }) };
    },
    FormData: class { entries() { return []; } },
    URLSearchParams,
    Option: class { constructor(text, value) { this.text = text; this.value = value; } },
    setTimeout,
    clearTimeout,
    console,
  };
  context.window.GovernmentLoanActionDispatch = undefined;
  const helper = fs.readFileSync(path.resolve(__dirname, '../../public/js/transaction/government_loan_action_dispatch.js'), 'utf8');
  const main = fs.readFileSync(path.resolve(__dirname, '../../public/js/transaction/government_loans.js'), 'utf8');

  vm.runInNewContext(`${helper}\n${main}`, context);
  await new Promise(resolve => setImmediate(resolve));

  assert.equal(requests.length, 1);
  assert.equal(requests[0], '/transaction/government-loans/list?status=all');
  assert.equal(typeof tableElement.getListener('click'), 'function');
  assert.equal(typeof elements.get('#governmentLoanStatus').getListener('change'), 'function');
  assert.equal(typeof elements.get('#governmentLoanAgencyStatus').getListener('change'), 'function');

  const status = elements.get('#governmentLoanStatus');
  status.value = 'pending_admin';
  await status.getListener('change')();
  assert.equal(requests[1], '/transaction/government-loans/list?status=pending_admin');

  const agencyStatus = elements.get('#governmentLoanAgencyStatus');
  agencyStatus.value = 'pending';
  await agencyStatus.getListener('change')();
  assert.equal(requests[2], '/transaction/government-loans/list?status=pending_admin&agency_status=pending');

  const search = elements.get('#governmentLoanAdminSearch');
  search.value = 'EMP001';
  search.getListener('input')();
  await new Promise(resolve => setTimeout(resolve, 275));
  assert.equal(requests[3], '/transaction/government-loans/list?status=pending_admin&search=EMP001&agency_status=pending');

  agencyStatus.value = 'all';
  await agencyStatus.getListener('change')();
  assert.equal(requests[4], '/transaction/government-loans/list?status=pending_admin&search=EMP001');

  search.value = '';
  search.getListener('input')();
  await new Promise(resolve => setTimeout(resolve, 275));
  assert.equal(requests[5], '/transaction/government-loans/list?status=pending_admin');
});
