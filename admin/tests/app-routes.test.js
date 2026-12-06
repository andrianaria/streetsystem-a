const assert = require('node:assert/strict');
const { existsSync, readFileSync, readdirSync } = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

const publicDir = path.resolve(__dirname, '../public');
const read = (file) => readFileSync(path.join(publicDir, file), 'utf8');
const uncomment = (html) => html.replace(/<!--[\s\S]*?-->/g, '');
const states = new Map();
const stateProvider = {
    state(name, config) {
        assert.ok(!states.has(name), `Duplicate state ${name}`);
        states.set(name, config);
        return this;
    }
};
let fallback;
let installRoleGuard;
const app = {
    config(deps) {
        if (deps[0] === '$stateProvider') {
            deps.at(-1)(stateProvider, { otherwise(value) { fallback = value; } });
        }
        return app;
    },
    run(deps) { installRoleGuard = deps.at(-1); return app; },
    filter: () => app,
    directive: () => app,
    factory: () => app,
    service: () => app,
    controller: () => app
};
vm.runInNewContext(read('js/app.js'), {
    angular: { module: () => app, forEach: (rows, fn) => rows.forEach(fn) },
    window: {}
});

const scripts = Array.from(uncomment(read('index.php')).matchAll(/<script\b[^>]*\bsrc\s*=\s*['"]([^'"]+)/gi), ([, src]) => src.split('?')[0])
    .filter((src) => !/^(?:https?:)?\/\//.test(src));
const controllers = new Set();
for (const script of scripts.filter((src) => src.startsWith('js/') && existsSync(path.join(publicDir, src)))) {
    for (const [, name] of read(script).matchAll(/\.controller\s*\(\s*['"]([^'"]+)/g)) {
        controllers.add(name);
    }
}

test('all route URLs are unique and the default route resolves', () => {
    const urls = Array.from(states.values()).filter((route) => !route.abstract).map((route) => route.url);
    assert.equal(new Set(urls).size, urls.length);
    assert.ok(urls.every((url) => url.startsWith('/')));
    assert.ok(urls.includes(fallback.slice(states.get('app').url.length)));
});

test('every local entry-page script is present', () => {
    const knownMissing = 'js/function/function.js';
    assert.deepEqual(scripts.filter((src) => src !== knownMissing && !existsSync(path.join(publicDir, src))), []);
});
if (scripts.includes('js/function/function.js') && !existsSync(path.join(publicDir, 'js/function/function.js'))) {
    test.todo('index.php references missing legacy js/function/function.js');
}

for (const [name, route] of states) {
    const template = route.templateUrl.split('?')[0];
    if (name === 'app.editso' && !existsSync(path.join(publicDir, template))) {
        test.todo('app.editso needs a template and a registered controller');
        continue;
    }
    test(`${name} has a template and a registered controller`, () => {
        assert.ok(existsSync(path.join(publicDir, template)), template);
        if (route.controller) assert.ok(controllers.has(route.controller), route.controller);
    });
}

test('every static ui-sref in a view resolves to a registered route', () => {
    for (const file of readdirSync(path.join(publicDir, 'views'), { recursive: true }).filter((file) => file.endsWith('.php'))) {
        for (const [, name] of uncomment(read(path.join('views', file))).matchAll(/\bui-sref\s*=\s*['"](app\.[\w]+)/g)) {
            assert.ok(states.has(name), `${file}: ${name}`);
        }
    }
});

function mountPermissions(roleId, permissions = []) {
    let onRouteChange;
    const redirects = [];
    const scope = { $on(_event, callback) { onRouteChange = callback; } };
    const http = { get(url) {
        return {
            success(callback) {
                callback(url === 'php/get_user.php' ? { id: 10, role_id: roleId } : { permissions });
                return { error() {} };
            }
        };
    } };
    installRoleGuard(scope, http, { go: (route) => redirects.push(route) }, () => {});
    return { perms: scope.rolePerms, onRouteChange, redirects };
}

test('Finance & Warehouse can view monitoring and purchasing, and Manager can view Outlet Budget', () => {
    const finance = mountPermissions(5).perms;
    assert.equal(finance.canView('app.dashboardmonitoring'), true);
    assert.equal(finance.canView('app.purchasingbudget'), true);
    assert.equal(finance.canView('app.outletpurchasingbudget'), true);
    assert.equal(mountPermissions(2).perms.canView('app.outletpurchasingbudget'), true);
});

test('bank pages inherit Income/Expense permissions and denied routes redirect home', () => {
    const { perms, onRouteChange, redirects } = mountPermissions(5, [
        { page_key: 'app.inputexternal', can_view: 1, can_edit: 0 }
    ]);
    for (const page of ['app.inputexternal', 'app.bankreconciliation', 'app.bankmutations']) {
        assert.equal(perms.canView(page), true, page);
        assert.equal(perms.canEdit(page), false, page);
    }
    let prevented = false;
    onRouteChange({ preventDefault() { prevented = true; } }, { name: 'app.user' });
    assert.equal(prevented, true);
    assert.deepEqual(redirects, ['app.home']);
    assert.equal(mountPermissions(1).perms.canEdit('app.user'), true);
});
