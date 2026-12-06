const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { test } = require('node:test');
const vm = require('node:vm');
const utils = require('../public/js/lib/report-utils.js');

const source = (path) => readFileSync(require.resolve('../public/js/' + path), 'utf8');
const selectionKey = 'RollRock.page-selection.app.laporanharian';
const storedDate = '2026-10-31';

function mountReport({ user = { id: 3, role_id: 5 }, saved = { outlet: '56', period: storedDate }, respond, confirm = () => true } = {}) {
    const scope = {};
    const window = {
        RollRockReportUtils: utils,
        confirm,
        localStorage: {
            getItem: (key) => key === selectionKey ? JSON.stringify(saved) : null,
            setItem: (key, value) => {
                assert.equal(key, selectionKey);
                saved = JSON.parse(value);
            }
        }
    };
    const calls = [];
    let controller;
    const app = {
        config: () => app,
        run: () => app,
        filter: () => app,
        directive: () => app,
        controller: (name, dependencies) => { controller = dependencies.at(-1); }
    };
    const context = vm.createContext({
        angular: {
            module: () => app,
            forEach: (list, iterate) => Array.from(list || []).forEach(iterate),
            copy: (value) => JSON.parse(JSON.stringify(value)),
            toJson: JSON.stringify,
        },
        window,
        Date,
        FormData,
    });
    vm.runInContext(source('app.js'), context);
    vm.runInContext(source('listing/input-laporan-controller.js'), context);

    function request(url, method, data) {
        const endpoint = new URL(url, 'http://fixture.local/');
        calls.push({ method, endpoint, data });
        const promise = Promise.resolve().then(() => {
            const override = respond?.(endpoint);
            if (override !== undefined) return override;
            if (method === 'POST') return { success: 1 };
            if (endpoint.pathname.endsWith('get_user.php')) return user;
            if (endpoint.pathname.endsWith('get_outlet.php')) {
                return { records: [{ id: 7, name: 'SyntheticOutletA' }, { id: '56', outlet_name: ' SyntheticOutletA ' }] };
            }
            const action = endpoint.searchParams.get('f');
            if (action === 'readFee') return [];
            if (action === 'checktoday') return { records: [], cashcount: [] };
            return { records: [] };
        });
        return {
            then: (success) => promise.then((data) => success({ data })),
            success: (success) => {
                const next = promise.then(success);
                return { error: (error) => next.catch(error) };
            }
        };
    }
    const http = (config) => request(config.url, config.method, config.data);
    http.get = (url) => request(url, 'GET');
    controller(scope, http, null, null, { pop() {} }, window, null, { go() {} }, () => () => []);
    return { scope, calls, savedSelection: () => saved };
}

const settle = () => new Promise((resolve) => setImmediate(resolve));
const queryFor = (calls, action) => calls.filter(({ endpoint }) => endpoint.searchParams.get('f') === action)
    .map(({ endpoint }) => [endpoint.searchParams.get('outlet'), endpoint.searchParams.get('date')]);

test('restores the available outlet and calendar date before the first load and saves the same selection', async () => {
    const { scope, calls, savedSelection } = mountReport();
    await settle();
    assert.equal(scope.model.outlet, 56);
    assert.equal(scope.outletList[1].name, 'SyntheticOutletA');
    assert.equal(utils.toYMD(scope.model.period), storedDate);
    assert.deepEqual(queryFor(calls, 'checktoday'), [['56', storedDate]]);

    const before = scope.model.period;
    scope.next();
    assert.notEqual(scope.model.period, before);
    assert.equal(utils.toYMD(scope.model.period), '2026-11-01');
    scope.saveData();
    assert.deepEqual(queryFor(calls, 'save'), []);
    await settle();
    scope.saveData();
    await settle();
    assert.deepEqual(queryFor(calls, 'save'), [['56', '2026-11-01']]);
    assert.deepEqual(savedSelection(), { outlet: 56, period: '2026-11-01' });
});

test('uses an allowed outlet when the saved one is unavailable and handles an empty outlet list', async () => {
    const permitted = mountReport({ user: { id: 3, role_id: 3, outlet_id: '7' } });
    const empty = mountReport({ user: { id: 4, role_id: 3, outlet_id: null } });
    await settle();
    assert.equal(permitted.scope.model.outlet, 7);
    assert.deepEqual(queryFor(permitted.calls, 'checktoday'), [['7', storedDate]]);
    assert.equal(empty.scope.model.outlet, null);
    assert.match(empty.scope.reportLoadError, /Tidak ada outlet/);
    assert.deepEqual(queryFor(empty.calls, 'checktoday'), []);
});

test('ignores late report data after the calendar or outlet changes', async () => {
    let resolveFirst;
    const first = new Promise((resolve) => { resolveFirst = resolve; });
    const { scope, calls } = mountReport({
        respond(endpoint) {
            if (endpoint.searchParams.get('f') === 'checktoday' && endpoint.searchParams.get('date') === storedDate) return first;
        }
    });
    await settle();
    assert.equal(scope.reportReady, false);
    scope.model.period = utils.parseYMD('2026-11-24');
    scope.changeDate();
    scope.model.outlet = 7;
    scope.changeOutlet();
    await settle();
    assert.equal(scope.reportReady, true);
    resolveFirst({ records: [{ ref_no: 'old report', category_id: 1 }], cashcount: [] });
    await settle();
    assert.equal(scope.report[0].ref_no, '');
    assert.deepEqual(queryFor(calls, 'checktoday').at(-1), ['7', '2026-11-24']);
});

test('reveals the 21st expense and saves the selected deletions with the loaded revision', async () => {
    const records = Array.from({ length: 21 }, (_, index) => ({
        cash_id: index + 1, ref_no: 'Belanja ' + (index + 1), amount: 5000,
        category_id: 3, payment_id: 1, type: 'EXPENSE'
    }));
    let confirmed = false;
    const { scope, calls } = mountReport({
        confirm(message) {
            assert.match(message, /Belanja 8/);
            assert.match(message, /Simpan/);
            return confirmed;
        },
        respond(endpoint) {
            if (endpoint.searchParams.get('f') === 'checktoday') return { records, cashcount: [], revision: 'fixture-revision' };
        }
    });
    await settle();
    assert.equal(scope.expenseVisibleCount, 20);
    scope.showAllExpenseRows();
    assert.equal(scope.expenseVisibleCount, 21);
    assert.equal(scope.expense.length, 21);

    const expense = scope.expense[7];
    scope.removeExpenseRow(expense);
    assert.equal(scope.expense.length, 21);
    assert.equal(scope.expense[7], expense);
    assert.equal(scope.somechanges, false);

    confirmed = true;
    scope.removeExpenseRow(expense);
    assert.equal(scope.cash_expense, 100000);
    assert.equal(scope.expense[19].ref_no, 'Belanja 21');
    assert.equal(scope.expense[19].no, 20);
    scope.saveData();
    await settle();

    const save = calls.find(({ method }) => method === 'POST');
    assert.equal(save.data.get('revision'), 'fixture-revision');
    const savedExpenses = JSON.parse(save.data.get('expense'));
    assert.equal(savedExpenses.length, 20);
    assert.ok(savedExpenses.every(({ cash_id }) => cash_id !== 8));
});

test('clearing the description or setting the amount to zero removes the expense at save', async () => {
    const records = Array.from({ length: 3 }, (_, index) => ({
        cash_id: index + 1, ref_no: 'Belanja ' + (index + 1), amount: 5000,
        category_id: 3, payment_id: 1, type: 'EXPENSE'
    }));
    const { scope, calls } = mountReport({
        respond(endpoint) {
            if (endpoint.searchParams.get('f') === 'checktoday') return { records, cashcount: [] };
        }
    });
    await settle();
    scope.expense[0].ref_no = '  ';
    scope.expense[1].amount = 0;
    scope.expense[1]._proofFile = new Blob(['fixture']);
    scope.saveData();
    const save = calls.find(({ method }) => method === 'POST');
    const expenses = JSON.parse(save.data.get('expense'));
    assert.deepEqual(expenses.map(({ cash_id }) => cash_id), [3]);
    assert.equal(save.data.get('total_cash'), '-5000');
    assert.equal(save.data.has('expense_proof_2'), false);
    await settle();
});

test('an expense-only save omits the default stock list and an explicit stock edit sends just the edited rows', async () => {
    const { scope, calls } = mountReport({
        respond(endpoint) {
            if (endpoint.searchParams.get('f') === 'getLastStock') {
                return { records: [{ ingredient_id: 1, price: 20, fraction: 2 }, { ingredient_id: 3237 }] };
            }
        }
    });
    await settle();
    assert.equal(scope.lastStock.length, 2);
    scope.saveData();
    assert.equal(calls.find(({ method }) => method === 'POST').data.has('stock'), false);
    await settle();

    scope.lastStock[0].measurement = 4;
    scope.checkStock(scope.lastStock[0]);
    scope.saveData();
    const stock = JSON.parse(calls.filter(({ method }) => method === 'POST').at(-1).data.get('stock'));
    assert.deepEqual(stock.map(({ ingredient_id, measurement, stock_cost }) => [ingredient_id, measurement, stock_cost]), [[1, 4, 40]]);
    await settle();
});
