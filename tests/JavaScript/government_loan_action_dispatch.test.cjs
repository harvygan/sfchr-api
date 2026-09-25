const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.resolve(__dirname, '../../public/js/transaction/government_loan_action_dispatch.js'), 'utf8');
const window = {};
vm.runInNewContext(source, { window });
const dispatch = window.GovernmentLoanActionDispatch;

function fixture(type, id) {
  const key = type === 'view' ? 'view' : type === 'process' ? 'process' : 'reject';
  const element = { dataset: { [key]: id } };
  const nestedTarget = { closest: selector => selector === '[data-view], [data-process], [data-reject]' ? element : null };
  const container = { contains: candidate => candidate === element };
  return { nestedTarget, container };
}

for (const type of ['view', 'process', 'reject']) {
  test(`dispatches dynamically rendered ${type} action with its loan ID`, () => {
    const { nestedTarget, container } = fixture(type, '42');
    const result = dispatch.fromTarget(nestedTarget, container);
    assert.equal(result.type, type);
    assert.equal(result.id, '42');
  });
}

test('rejects an action outside the delegated table container', () => {
  const { nestedTarget } = fixture('view', '42');
  assert.equal(dispatch.fromTarget(nestedTarget, { contains: () => false }), null);
});

test('returns a visible-error candidate when an action has no loan ID', () => {
  const { nestedTarget, container } = fixture('process', '');
  const result = dispatch.fromTarget(nestedTarget, container);
  assert.equal(result.type, 'process');
  assert.equal(result.id, null);
});
