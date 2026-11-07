const assert = require('node:assert/strict');
const fs = require('node:fs');
const test = require('node:test');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const source = file => fs.readFileSync(path.resolve(root, file), 'utf8');

const files = {
    governmentLoan: source('public/js/transaction/government_loans.js'),
    cashAdvance: source('public/js/transaction/cash_advance.js'),
    retentionAdmin: source('public/js/transaction/retention_requests.js'),
    retentionEmployee: source('public/js/employee_page/filling/retention/employee_retention_filing.js'),
};

test('new protected-frequency forms expose only atomic regular choices', () => {
    for (const file of [
        'resources/views/pages/transaction/government_loans.blade.php',
        'resources/views/pages/transaction/cash_advance.blade.php',
        'resources/views/pages/transaction/retention_requests.blade.php',
        'resources/views/pages/employee_page/filling/retention/index.blade.php',
    ]) {
        const markup = source(file);
        assert.doesNotMatch(markup, /value=["']whole_month["']/);
        assert.doesNotMatch(markup, /governmentLoanWholeMonth|cashAdvanceWholeMonth|retentionWholeMonth/);
    }
});

test('atomic choices remain independently selectable while weekly hides regular choices', () => {
    for (const script of Object.values(files)) assert.doesNotMatch(script, /ProtectedFrequencyUi/);
    assert.match(files.governmentLoan, /input\.disabled = unavailable/);
    assert.match(files.cashAdvance, /regularPeriodSelection input\[name="regular_periods\[\]\"\]/);
    assert.match(files.cashAdvance, /prop\('disabled', weekly \|\| legacyWholeMonth\)/);
    assert.match(files.retentionAdmin, /retentionAtomicFrequencyOptions.*toggleClass\('d-none', weekly\)/s);
    assert.match(files.retentionEmployee, /retentionAtomicFrequencyOptions.*toggleClass\('d-none', weekly\)/s);
});

test('legacy explicit whole-month rows are readable without creating a new option in blank forms', () => {
    assert.match(files.governmentLoan, /whole_month/);
    assert.match(files.cashAdvance, /coverageType === 'whole_month'/);
    assert.match(files.governmentLoan, /15th & 30th of the Month/);
    assert.match(files.cashAdvance, /15th & 30th of the Month/);
});

test('Retention previews use a guarded calculation path after valid context changes', () => {
    assert.match(files.retentionAdmin, /calculateRetentionSchedule/);
    assert.match(files.retentionAdmin, /retentionPreviewReady/);
    assert.match(files.retentionEmployee, /queuePreview/);
    assert.match(files.retentionEmployee, /previewReady/);
});
