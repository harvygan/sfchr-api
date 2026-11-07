import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

const helperSource = fs.readFileSync(
    path.join(__dirname, '../../public/js/shared/filter_state.js'),
    'utf8'
);

function storage() {
    const values = new Map();

    return {
        getItem: key => values.has(key) ? values.get(key) : null,
        setItem: (key, value) => values.set(key, String(value)),
        removeItem: key => values.delete(key),
        raw: key => values.get(key),
        has: key => values.has(key),
    };
}

function loadHelper(localStorage) {
    const context = { window: { localStorage, setTimeout }, setTimeout };
    vm.runInNewContext(helperSource, context, { filename: 'filter_state.js' });
    return context.window.HrmisFilterState;
}

test('filter state is isolated by authenticated user and page key', () => {
    const localStorage = storage();
    const helper = loadHelper(localStorage);
    const userOneOb = helper.create({ context: 'backoffice', userId: 7, pageKey: 'dtr.ob_time' });
    const userTwoOb = helper.create({ context: 'backoffice', userId: 8, pageKey: 'dtr.ob_time' });
    const userOneLeave = helper.create({ context: 'backoffice', userId: 7, pageKey: 'dtr.leave' });

    userOneOb.save({ branch: '1', department: '11' });

    assert.equal(userOneOb.key, 'hrmis.filters.v2.backoffice.7.dtr.ob_time');
    assert.equal(JSON.stringify(userOneOb.load()), JSON.stringify({ branch: '1', department: '11' }));
    assert.equal(userTwoOb.load(), null);
    assert.equal(userOneLeave.load(), null);
});

test('filter state rejects malformed and expired envelopes', () => {
    const localStorage = storage();
    const helper = loadHelper(localStorage);
    const state = helper.create({ userId: 7, pageKey: 'dtr.leave', ttlMs: 1000 });

    localStorage.setItem(state.key, '{not-json');
    assert.equal(state.load(), null);
    assert.equal(localStorage.has(state.key), false);

    localStorage.setItem(state.key, JSON.stringify({
        version: 2,
        userId: '7',
        pageKey: 'dtr.leave',
        savedAt: Date.now() - 2000,
        filters: { status: 'approved' },
    }));
    assert.equal(state.load(), null);
    assert.equal(localStorage.has(state.key), false);
});

test('filter state supports reset, sanitization, and unavailable storage fallback', () => {
    const localStorage = storage();
    const helper = loadHelper(localStorage);
    const state = helper.create({ userId: 7, pageKey: 'dtr.travel_pass' });

    state.save({ branch: '1', department: '11' });
    assert.equal(JSON.stringify(state.load(filters => ({ branch: filters.branch }))), JSON.stringify({ branch: '1' }));
    state.clear();
    assert.equal(state.load(), null);

    const unavailableStorage = {
        getItem: () => { throw new Error('storage disabled'); },
        setItem: () => { throw new Error('storage disabled'); },
        removeItem: () => { throw new Error('storage disabled'); },
    };
    const fallback = loadHelper(unavailableStorage).create({ userId: 7, pageKey: 'dtr.travel_pass' });
    assert.equal(fallback.available, false);
    assert.equal(fallback.save({ branch: '1' }), false);
    assert.equal(fallback.load(), null);
});

test('department restoration is independent of branch and invalid values are cleared', () => {
    const helper = loadHelper(storage());
    const select = {
        value: '',
        options: [
            { value: '' },
            { value: '11' },
            { value: '21' },
        ],
    };

    assert.equal(helper.restoreSelectValue(select, '21'), '21');
    assert.equal(select.value, '21');
    assert.equal(helper.restoreSelectValue(select, '999'), '');
    assert.equal(select.value, '');
});

test('filter reload scheduling coalesces change and select2 clear events', async () => {
    const helper = loadHelper(storage());
    let reloads = 0;
    const schedule = helper.createReloadScheduler(() => { reloads += 1; });

    schedule();
    schedule();
    schedule();
    assert.equal(reloads, 0);

    await new Promise(resolve => setTimeout(resolve, 10));
    assert.equal(reloads, 1);

    schedule();
    await new Promise(resolve => setTimeout(resolve, 10));
    assert.equal(reloads, 2);
});
