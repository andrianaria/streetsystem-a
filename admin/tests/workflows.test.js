const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

const settle = () => new Promise((resolve) => setImmediate(resolve));

function mount(file, respond, { outlets = [], globals = {}, overrides = {} } = {}) {
    const calls = [];
    const messages = [];
    const redirects = [];
    const scope = { $watch() {}, $watchCollection() {}, $on() {} };
    function send(method, url, data, config) {
        const request = { method, url: new URL(url, 'http://fixture.local/'), data, config };
        calls.push(request);
        const result = Promise.resolve().then(() => {
            const response = respond(request);
            if (response !== undefined) return { data: response, config: request };
            if (url === 'php/get_user.php') return { data: { id: 1, role_id: 1 } };
            throw new Error('Unexpected fixture request ' + method + ' ' + url);
        });
        return {
            then: result.then.bind(result),
            success(callback) {
                const next = result.then((response) => callback(response.data));
                return { error: (callback) => next.catch(callback) };
            }
        };
    }
    const http = (config) => send(config.method, config.url, config.data, config);
    http.get = (url, config) => send('GET', url, null, config);
    http.post = (url, data) => send('POST', url, data);
    http.put = (url, data, config) => send('PUT', url, data, config);

    let controller;
    const module = { controller(_name, deps) { controller = deps; }, filter() {} };
    const dependencies = {
        $scope: scope, $http: http, $state: { go: (state) => redirects.push(state) },
        DataService: { getOutlets: async () => outlets },
        toaster: { pop: (...args) => messages.push(args) }, $timeout: (fn) => fn(),
        $window: {}, $resource: {}, $modal: {}, ...overrides
    };
    const source = fs.readFileSync(path.join(__dirname, '../public/js/listing', file + '-controller.js'), 'utf8');
    vm.runInNewContext(source, {
        Date, console: { error() {}, log() {}, dir() {} },
        angular: {
            module: () => module,
            forEach: (rows, fn) => (rows || []).forEach(fn),
            copy: structuredClone,
            isArray: Array.isArray,
            toJson: JSON.stringify
        },
        ...globals
    });
    controller.at(-1)(...controller.slice(0, -1).map((key) => {
        assert.ok(Object.hasOwn(dependencies, key), key);
        return dependencies[key];
    }));
    return { scope, calls, messages, redirects };
}

function mockPo(respond, fileInput = { files: [] }) {
    return mount('pending-po', respond, {
        globals: {
            AWS: { config: { update() {} }, S3: function () {} },
            document: { getElementById: () => fileInput }
        }
    });
}

test('PO pagination moves to distinct records, shows the last partial page, and clamps after filtering', async () => {
    const orders = Array.from({ length: 101 }, (_, index) => ({
        id: index + 1, code: 'PO-' + (index + 1), document_status: 'active',
        payment_status: index === 100 ? 'pending' : 'finished', file_count: index === 100 ? 0 : 1
    }));
    const { scope } = mockPo(({ url }) => url.searchParams.get('f') === 'getAllPo' ? { records: orders } : undefined);
    await settle();
    assert.equal(scope.pageCount(), 3);
    assert.equal(scope.visiblePO[0].id, 1);
    scope.nextPage();
    assert.equal(scope.visiblePO[0].id, 51);
    scope.nextPage();
    assert.deepEqual(scope.visiblePO.map(({ id }) => id), [101]);
    scope.nextPage();
    assert.equal(scope.page, 3);
    scope.previousPage();
    scope.showNoFiles = true;
    scope.paymentFilter = 'pending';
    scope.refreshPageRows();
    assert.equal(scope.page, 1);
    assert.equal(scope.visiblePO[0].id, 101);
});

for (const s3Fails of [false, true]) {
    test('PO invoice ' + (s3Fails ? 'does not save when S3 rejects upload' : 'saves metadata after S3 confirms upload'), async () => {
        const file = { name: 'fixture.pdf', type: 'application/pdf', size: 100 };
        const { scope, calls, messages } = mockPo(({ url, method }) => {
            const action = url.searchParams.get('f');
            if (action === 'getAllPo' || action === 'getAllAttachment') return { records: [] };
            if (url.pathname.endsWith('/post_attachment.php')) {
                return { ok: true, upload_url: 'https://files.invalid/upload', object_url: 'https://files.invalid/invoice.pdf', s3_key: 'invoice.pdf' };
            }
            if (method === 'PUT') {
                if (s3Fails) throw new Error('Mock S3 rejection');
                return {};
            }
            if (action === 'saveAttachment') return { ok: true };
        }, { files: [file] });
        await settle();
        const row = { id: 51, remarks: 'Invoice fixture', file_count: 0 };
        scope.uploadFile(row);
        await settle();
        const upload = calls.find((call) => call.method === 'PUT');
        const save = calls.find((call) => call.url.searchParams.get('f') === 'saveAttachment');
        assert.equal(upload.config.headers['Content-Type'], 'application/pdf');
        assert.equal(upload.data, file);
        assert.equal(row.file_count, s3Fails ? 0 : 1);
        assert.equal(messages.at(-1)[0], s3Fails ? 'error' : 'success');
        if (s3Fails) assert.equal(save, undefined);
        else {
            assert.ok(calls.indexOf(upload) < calls.indexOf(save));
            assert.equal(save.data.ref_id, 51);
            assert.equal(save.data.s3_key, 'invoice.pdf');
        }
    });
}

test('Operational Analysis defaults to the first available outlet, weights HPP by net channel sales, and exports the selection', async () => {
    const items = [
        { name: 'Roll', channel: 'GrabFood', total_hpp: 10, net_after_commission: 20 },
        { name: 'Ramen', channel: 'GrabFood', total_hpp: 5, net_after_commission: 80 },
        { name: 'Salmon', channel: 'GoFood', total_hpp: 40, net_after_commission: 80 }
    ];
    const { scope, calls } = mount('operational-analysis', ({ url }) =>
        url.pathname.endsWith('get_operational_analysis.php') ? { success: true, items } : undefined, {
        outlets: [{ id: 7, name: 'SyntheticOutletA' }, { id: 1, name: 'SyntheticOutletB' }, { id: 3, name: 'SyntheticOutletC' }]
    });
    await settle();
    assert.equal(scope.selectedOutlets()[0].id, 7);
    assert.equal(scope.outlets.length, 3);
    assert.equal(calls.at(-1).config.params.outlets, '7');
    assert.match(calls.at(-1).config.params.date_start, /^\d{4}-\d{2}-01$/);
    assert.equal(scope.channelGroups[0].channel, 'GoFood');
    assert.equal(scope.channelGroups[1].hpp_percent, 15);
    assert.deepEqual([40, 40.01, 45, 45.01].map((value) => scope.hppClass(value)),
        ['oa-hpp-safe', 'oa-hpp-warning', 'oa-hpp-warning', 'oa-hpp-danger']);
    scope.searchText = 'RAMEN';
    scope.applyFilters();
    assert.equal(scope.channelGroups[0].hpp_percent, 6.25);
    const download = new URL(scope.downloadExcelUrl(), 'http://fixture.local/');
    assert.equal(download.searchParams.get('download'), 'xlsx');
    assert.equal(download.searchParams.get('outlets'), '7');
});

test('Outlet Budget saves PB1 and the two-week setting for the selected outlet, then loads updated totals', async () => {
    let includePb1 = false;
    const { scope, calls } = mount('outlet-purchasing-budget', ({ url, method, data }) => {
        if (!url.pathname.endsWith('get_outlet_purchasing_budget.php')) return;
        if (method === 'POST') {
            includePb1 = data.include_pb1;
            return { success: true };
        }
        return {
            success: true, outlet: { id: '56', name: 'SyntheticOutletA' },
            budget_percent: 40, include_pb1: includePb1, period_weeks: includePb1 ? 2 : 1,
            rows: [{ is_current: true, current_spend: 30, budget_previous_week: includePb1 ? 44 : 40 }]
        };
    }, { outlets: [{ id: 56, name: 'SyntheticOutletA' }] });
    await settle();
    assert.equal(scope.model.includePb1, false);
    assert.equal(scope.model.outlet, 56);
    assert.equal(scope.currentBudget.remaining_budget_previous_week, 10);
    scope.model.includePb1 = true;
    scope.model.biweekly = true;
    scope.saveBudget();
    await settle();
    const save = calls.find(({ method }) => method === 'POST');
    assert.equal(save.data.outlet_id, 56);
    assert.equal(save.data.period_weeks, 2);
    assert.equal(save.data.include_pb1, true);
    assert.equal(scope.currentBudget.remaining_budget_previous_week, 14);
});

test('Purchasing Budget displays monthly totals and computes used budget with a zero-safe denominator', async () => {
    const total = { current_po: 800, budget_last_month: 1000, budget_previous_week: 960 };
    const { scope } = mount('purchasing-budget', ({ url }) =>
        url.pathname.endsWith('get_purchasing_budget.php') ? { success: true, rows: [], total } : undefined);
    await settle();
    assert.equal(scope.total, total);
    assert.equal(scope.percentOf(scope.total.current_po, scope.total.budget_last_month), 80);
    assert.equal(scope.percentOf(0, 1000), 0);
    assert.equal(scope.percentOf(800, 0), null);
});

test('Dashboard Monitoring can open per-outlet detail alongside the weekly total and YoY/MoM comparisons', async () => {
    const comparison = { current: 120, previous_month: 100, previous_year: 150, mom_percent: 20, yoy_percent: -20 };
    const total = { ...comparison, name: 'Total' };
    const row = { ...comparison, name: 'SyntheticOutletA' };
    const { scope } = mount('dashboard-monitoring', ({ url }) =>
        url.pathname.endsWith('get_dashboard_monitoring.php')
            ? { success: true, sales_total: total, sales_weekly: [row] }
            : undefined);
    await settle();
    scope.setTab('sales');
    scope.toggleSalesDetails(scope.salesWeekly[0]);
    assert.equal(scope.activeTab, 'sales');
    assert.equal(scope.salesTotal.mom_percent, 20);
    assert.equal(scope.salesWeekly[0].yoy_percent, -20);
    assert.equal(scope.salesWeekly[0].expanded, true);
    scope.toggleSalesDetails(row);
    assert.equal(row.expanded, false);
});

test('Flowee exposes Expense-only mode and toggles only the rows shown by the selected status', async () => {
    const { scope, calls } = mount('flowee-sync', ({ url }) =>
        url.pathname.endsWith('get_user.php') ? { id: 5, role_id: 5 } : undefined);
    await settle();
    assert.equal(calls.length, 1, 'FinanceOps does not load the API key or Flowee config');
    assert.equal(scope.isSuperAdmin(), false);
    assert.equal(scope.floweeTypeList.some(({ id }) => id === 'expense'), true);
    const sent = { sync_status: 'SUCCESS', account_code: '4100' };
    const failed = { sync_status: 'FAILED' };
    scope.records = [sent, failed];
    scope.model.syncStatusFilter = 'not_success';
    scope.filteredFloweeRecords = scope.records.filter(scope.floweeStatusFilter);
    scope.toggleFilteredFloweeSelection();
    assert.equal(failed.selected, true);
    assert.equal(sent.selected, undefined);
    assert.equal(scope.selectedFloweeCount(), 1);
    scope.toggleFilteredFloweeSelection();
    assert.equal(scope.selectedFloweeCount(), 0);
});

test('Flowee resync sends selected expenses in batches and reports partial failure', async () => {
    function respond({ url, data }) {
        const action = url.searchParams.get('f');
        if (action === 'readIncome' || action === 'readExpense') return { records: [] };
        if (url.pathname.endsWith('get_outlet.php')) return { records: [{ id: 56, name: 'SyntheticOutletA' }] };
        if (action !== 'sendFloweeExpense') return;
        if (data.external_ids[0] === 'expense-10') throw new Error('Mock connection failure');
        return {
            processed: data.external_ids.length, sent: data.external_ids.length,
            results: data.external_ids.map((external_id) => ({ external_id, status: 'SUCCESS' }))
        };
    }
    const { scope, calls } = mount('flowee-sync', respond, { globals: { confirm: () => true } });
    await settle();
    scope.model.period = new Date(2026, 8, 1);
    scope.model.floweeType = 'expense';
    const selected = Array.from({ length: 11 }, (_, index) => ({
        external_id: 'expense-' + index, account_code: '5211', selected: true, sync_status: 'FAILED'
    }));
    scope.records = [...selected, { external_id: 'unselected', account_code: '5211' },
        { external_id: 'unmapped', selected: true }];
    scope.sendFlowee(true, true);
    await settle();
    const sends = calls.filter(({ url }) => url.searchParams.get('f') === 'sendFloweeExpense');
    assert.deepEqual(sends.flatMap(({ data }) => data.external_ids), selected.map(({ external_id }) => external_id));
    assert.deepEqual(sends.map(({ data }) => data.external_ids.length), [10, 1]);
    assert.ok(sends.every(({ url, data }) => url.searchParams.get('outlet') === '56'
        && url.searchParams.get('date') === '2026-09' && data.flowee_type === 'expense' && data.force_resync));
    assert.equal(scope.sending, false);
    assert.equal(scope.syncProgress.success, 10);
    assert.equal(scope.syncProgress.failed, 1);
    assert.equal(scope.syncProgress.percent, 100);
});

test('Supplier can search by contact details, save a supplier name, and refresh the list', async () => {
    const records = [{ supplier_name: 'Ikan Panggang', email: 'orders@fixture.invalid' }];
    const { scope, calls, messages } = mount('supplier', ({ url }) => {
        const action = url.searchParams.get('f');
        if (action === 'readSupplier') return { records };
        if (action === 'newSupplier') {
            records.push(JSON.parse(url.searchParams.get('data')));
            return 1;
        }
    });
    await settle();
    scope.qcksearch.query = 'ORDERS';
    assert.equal(scope.searchSupplier(records[0]), true);
    scope.createSupplier();
    scope.new = { supplier_name: 'Beras & Minyak' };
    scope.saveSupplier();
    await settle();
    assert.equal(scope.openCreate, false);
    assert.equal(scope.suppliers.at(-1).supplier_name, 'Beras & Minyak');
    assert.equal(calls.filter(({ url }) => url.searchParams.get('f') === 'readSupplier').length, 2);
    assert.equal(messages.at(-1)[0], 'success');
});

test('User management normalizes outlet IDs and saves changes for the selected user', async () => {
    const { scope, calls } = mount('user', ({ url }) => {
        if (url.pathname.endsWith('get_outlet.php')) return { records: [
            { id: 56, name: 'SyntheticOutletA' }, { id: 7, name: 'SyntheticOutletA' }
        ] };
        if (url.searchParams.get('f') === 'readRole') return { records: [{ id: 5, name: 'FinanceOps' }] };
        if (url.searchParams.get('f') === 'readUser') return { records: [
            { user_id: 'fixture-user', effective_role_id: 5, outlet_id: ' 56 ', active: 1 }
        ] };
        if (url.searchParams.get('f') === 'save') return 1;
    });
    await settle();
    const user = scope.users[0];
    assert.equal(user.role_id, '5');
    assert.equal(scope.outletSummary(user), 'SyntheticOutletA');
    const secondOutlet = scope.outletList[1];
    scope.toggleOutletAssignment(user, secondOutlet);
    assert.equal(scope.isOutletAssigned(user, secondOutlet), true);
    scope.saveOutletAccess(user);
    await settle();
    const params = calls.at(-1).url.searchParams;
    assert.equal(params.get('field'), 'outlet_id');
    assert.equal(params.get('id'), 'fixture-user');
    assert.deepEqual(JSON.parse(params.get('val')), ['56', '7']);
    assert.equal(user._outletDirty, false);
});

test('Recipe computes ingredient unit cost, HPP and profit, then saves the recipe total', async () => {
    const { scope, calls } = mount('recipe', ({ url }) => {
        const action = url.searchParams.get('f');
        if (action === 'getAll') return { records: [{ id: 7, base_price: 3000, unit_price: 20000 }] };
        if (action === 'getRecipe') return { records: [] };
        if (action === 'getAllIngredients') return { records: [{ id: 3, price: 10000, fraction: 100, unit: 'gram', is_product: 0 }] };
        if (action === 'save') return { success: true };
    }, { overrides: { $filter: () => (rows, filters) => rows.filter((row) => row.id === filters.id) } });
    await settle();
    const ingredient = scope.cogs[0];
    ingredient.ingredient_id = 3;
    ingredient.measurement = 50;
    scope.checkIngredients(ingredient, 0);
    assert.equal(ingredient.cost, 5000);
    assert.equal(scope.percentage, 25);
    assert.equal(scope.profit, 15000);
    scope.saveData();
    await settle();
    const save = calls.at(-1);
    assert.equal(save.method, 'POST');
    assert.equal(save.url.searchParams.get('id'), '7');
    assert.equal(save.url.searchParams.get('base'), '5000');
    assert.equal(save.data.cogs[0].measurement, 50);
});

test('Restock subtracts stock and pending orders, filters safe stock, and passes the filter to Excel', async () => {
    const shortage = { id: 9, name: 'Nori', safety_stock: 20, stock_available: 7, qty_pending: 4 };
    const safe = { id: 10, name: 'Beras', safety_stock: 20, stock_available: 21, qty_pending: 0 };
    let exported;
    const { scope, calls } = mount('restock', ({ url }) => {
        if (url.searchParams.get('f') === 'listRestock') return { records: [shortage, safe] };
        if (url.searchParams.get('f') === 'updateSafetyStock') return { success: true };
    }, { overrides: { $window: { location: { assign(url) { exported = url; } } } } });
    await settle();
    assert.equal(scope.recommendedRestock(shortage), 9);
    assert.equal(scope.recommendedRestock(safe), 0);
    scope.hideSafe = true;
    assert.deepEqual(scope.list.filter(scope.searchStock), [shortage]);
    scope.qcksearch.query = 'Nori';
    scope.downloadReport();
    const query = new URL(exported, 'http://fixture.local/').searchParams;
    assert.equal(query.get('q'), 'Nori');
    assert.equal(query.get('hide_safe'), '1');
    shortage.safety_stock = -2;
    scope.updateSafetyStock(shortage);
    await settle();
    assert.equal(calls.at(-1).data.safety_stock, 0);
    assert.equal(shortage.safetySaving, false);
});

test('Stock Opname History loads the next page and opens activity for that outlet and record', async () => {
    const { scope, calls } = mount('stock-opname-history', ({ url }) => {
        const action = url.searchParams.get('f');
        if (action === 'history') return { total: 21, records: [{ stock_id: Number(url.searchParams.get('page')) }] };
        if (action === 'activities') return { records: [{ action: 'updated' }] };
    }, { outlets: [{ id: 56, name: 'SyntheticOutletA' }] });
    await settle();
    assert.equal(scope.model.totalPages, 2);
    assert.equal(scope.history[0].stock_id, 1);
    scope.nextPage();
    await settle();
    assert.equal(scope.history[0].stock_id, 2);
    scope.loadActivities(scope.history[0]);
    await settle();
    const query = calls.at(-1).url.searchParams;
    assert.equal(query.get('outlet'), '56');
    assert.equal(query.get('id'), '2');
    assert.equal(scope.activities[0].action, 'updated');
    scope.changeFilter();
    await settle();
    assert.equal(scope.model.page, 1);
    assert.equal(scope.selected, null);
});
