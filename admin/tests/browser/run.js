const { readFileSync, mkdtempSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const path = require('node:path');
const http = require('node:http');
const { spawn } = require('node:child_process');
const assert = require('node:assert/strict');

const read = (file) => readFileSync(path.join(__dirname, '../../public', file), 'utf8');
const chromeBin = process.env.CHROME_BIN || (process.platform === 'darwin'
    ? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' : 'chromium');
const app = read('js/app.js');
const assets = ['lib/angular/angular.js', 'lib/angular-bootstrap/ui-bootstrap-tpls.js', 'js/lib/report-utils.js',
    'js/listing/input-laporan-controller.js', 'js/home/login-controller.js', 'js/listing/pending-po-controller.js',
    'js/listing/input-external-controller.js'];
const scripts = assets.slice(0, 3).map(path => '<script src="/' + path + '"></script>').join('');
const template = (file) => read(file).replace(/<\?php[\s\S]*?\?>/g, '');
const bootstrap = `
angular.module('Roll&amp;Rock', ['ui.bootstrap']).value('$resource', {}).value('$state', {go: function(){}}).value('toaster', {pop: function(){}});
`;
const fixture = `<!doctype html><html><head><meta charset="utf-8">${scripts}
<script>
${bootstrap}
${app.slice(app.indexOf('function formatDateYMD('))}
localStorage.setItem('Roll&amp;Rock.page-selection.app.laporanharian', '{"outlet":"56","period":"2026-10-31"}');
</script><script src="/${assets[3]}"></script><script src="/${assets[4]}"></script></head>
<body ng-app="RollRock">
<aside ng-controller="LoginController">${template('views/home/login.php')}</aside>
<section id="daily-fixture" ng-controller="InputLaporanController">${template('views/listing/input-laporan.php')}</section>
<script>
var steps = [
    ['31 Oct 2026', '31-10-2026', 'SyntheticOutletA', function() {
        if (document.querySelector('#password').type !== 'password') throw new Error('Password starts visible');
        click('.login-password-toggle');
        if (document.querySelector('#password').type !== 'text') throw new Error('Password visibility did not toggle on');
        click('.login-password-toggle');
        if (document.querySelector('#password').type !== 'password') throw new Error('Password visibility did not toggle off');
        click('[aria-label="Tanggal berikutnya"]');
    }],
    ['01 Nov 2026', '01-11-2026', 'SyntheticOutletA', function() {
        var select = document.querySelector('#outlet');
        select.selectedIndex = Array.from(select.options).findIndex(function(option) { return option.text === 'SyntheticOutletA'; });
        select.dispatchEvent(new Event('change', {bubbles: true}));
    }],
    ['01 Nov 2026', '01-11-2026', 'SyntheticOutletA', function() {
        var input = document.querySelector('#daily-report-date');
        input.value = '24-11-2026';
        input.dispatchEvent(new Event('input', {bubbles: true}));
    }],
    ['24 Nov 2026', '24-11-2026', 'SyntheticOutletA', function() {
        click('[aria-label="Buka kalender"]');
    }],
    ['24 Nov 2026', '24-11-2026', 'SyntheticOutletA', function() {
        var button = Array.from(document.querySelectorAll('button[ng-click="select(dt.date)"]')).find(function(button) {
            return button.textContent.trim() === '26' && !button.querySelector('.text-muted');
        });
        button.click();
    }],
    ['26 Nov 2026', '26-11-2026', 'SyntheticOutletA', function() {
        click('[ng-click="createLaporan(1)"]');
        var trash = document.querySelector('[aria-label="Hapus pengeluaran baris 1"]');
        if (!trash || !trash.querySelector('.glyphicon-trash') || trash.textContent.trim()) throw new Error('Expected icon-only delete button');
        window.confirm = function(message) {
            if (message.indexOf('Fixture expense') < 0) throw new Error('Delete message did not identify the expense');
            return false;
        };
        trash.click();
        if (!document.contains(trash)) throw new Error('Cancel removed the expense');
        window.confirm = function() { return true; };
        trash.click();
        if (document.contains(trash)) throw new Error('Confirm did not remove the expense');
        click('[ng-click="saveData()"]');
    }],
    ['26 Nov 2026', '26-11-2026', 'SyntheticOutletA', function() { clearInterval(timer); location.assign('/po'); }]
];
function click(selector) { document.querySelector(selector).click(); }
function finish(message) {
    clearInterval(timer);
    fetch('/__result', {method: 'POST', body: message});
}
var timer = setInterval(function() {
    var scope = angular.element(document.querySelector('#daily-fixture')).scope();
    if (!scope || !scope.reportReady || scope.reportSaving) return;
    var step = steps.shift();
    try {
        var actual = [document.querySelector('.input-daily-navigation strong').textContent,
            document.querySelector('#daily-report-date').value,
            document.querySelector('#outlet').selectedOptions[0].text];
        if (actual.join('|') !== step.slice(0, 3).join('|')) throw new Error(actual.join('|'));
        step[3]();
    } catch (err) { finish(err.message); }
}, 125);
</script></body></html>`;

const poFixture = `<!doctype html><html><head><meta charset="utf-8">${scripts}
<script>${bootstrap}var AWS = {config: {update: function(){}}, S3: function(){}};</script>
<script src="/${assets[5]}"></script></head>
<body ng-app="RollRock">
<section ng-controller="PendingPOController">${template('views/listing/pending-po.php')}</section>
<script>
function rows() { return Array.from(document.querySelectorAll('tr[ng-repeat-start="row in visiblePO"]')); }
function checkRows(count, first) {
    var products = rows();
    var actual = products[0] && products[0].cells[3].textContent.trim();
    if (products.length !== count || actual !== first) throw new Error('PO: ' + products.length + ' rows starting at ' + actual);
}
var timer = setInterval(function() {
    if (!document.querySelector('[ng-click="nextPage()"]')) return;
    clearInterval(timer);
    var result = 'passed';
    try {
        checkRows(50, 'PO-1');
        document.querySelector('[ng-click="nextPage()"]').click();
        checkRows(50, 'PO-51');
        document.querySelector('[ng-click="nextPage()"]').click();
        checkRows(1, 'PO-101');
        document.querySelector('[ng-model="showNoFiles"]').click();
        checkRows(1, 'PO-101');
    } catch (error) { result = error.message; }
    if (result === 'passed') location.assign('/adjusted');
    else fetch('/__result', {method: 'POST', body: result});
}, 125);
</script></body></html>`;

const adjustedFixture = `<!doctype html><html><head><meta charset="utf-8">${scripts}
<script>
${bootstrap}
${app.slice(app.indexOf('function formatDateYMD('))}
angular.module('Roll&amp;Rock').value('$state', {go: function(){}, includes: function(){ return false; }, current: {name: 'app.inputexternal'}});
</script><script src="/${assets[6]}"></script></head>
<body ng-app="RollRock"><section id="adjusted-fixture" ng-controller="InputExternalController">${template('views/listing/input_external.php')}</section>
<script>
function finish(result) {
    clearInterval(timer);
    fetch('/__result', {method: 'POST', body: result});
}
var stage = 0;
var timer = setInterval(function() {
    var scope = angular.element(document.querySelector('#adjusted-fixture')).scope();
    if (!scope || !scope.model.outlet || scope.externalLoading || scope.externalSaving) return;
    try {
        if (stage === 0) {
            scope.$apply(function() { scope.model.period = new Date(2026, 10, 1); });
            Array.from(document.querySelectorAll('button[ng-click]')).find(function(button) {
                return button.textContent.trim() === 'Laporan Adjusted';
            }).click();
        } else if (stage === 1) {
            if (scope.input.length) throw new Error('Expected an empty Adjusted period');
            document.querySelector('[ng-click="addExternalRows(1)"]').click();
        } else if (stage === 2) {
            var description = document.querySelector('#external-description-1');
            if (!description || document.activeElement !== description) throw new Error('New row did not receive focus');
            if (scope.input[0].cash_date !== '2026-11-01') throw new Error('New row did not use the selected period');
            description.value = 'Browser fixture expense';
            description.dispatchEvent(new Event('input', {bubbles: true}));
            var amount = description.closest('tr').querySelector('[ng-model="row.amount"]');
            amount.value = '-25000';
            amount.dispatchEvent(new Event('input', {bubbles: true}));
            document.querySelector('[ng-click="saveData()"]').click();
        } else {
            if (scope.input[0]?.cash_id !== 90 || scope.input[0]?.amount !== -25000) {
                throw new Error('Adjusted row did not reload after saving');
            }
            finish('passed');
        }
        stage++;
    } catch (error) { finish(error.message); }
}, 125);
</script></body></html>`;

const seen = [];
let savedAdjusted = [];
let finishTest;
const server = http.createServer((req, res) => {
    const url = new URL(req.url, 'http://127.0.0.1');
    const path = url.pathname.slice(1);
    if (path === '__result' && req.method === 'POST') {
        req.setEncoding('utf8');
        let result = '';
        req.on('data', (chunk) => { result += chunk; });
        req.on('end', () => { res.end(); finishTest(result); });
        return;
    }
    if (!path) { res.setHeader('Content-Type', 'text/html'); return res.end(fixture); }
    if (path === 'po') { res.setHeader('Content-Type', 'text/html'); return res.end(poFixture); }
    if (path === 'adjusted') { res.setHeader('Content-Type', 'text/html'); return res.end(adjustedFixture); }
    if (assets.includes(path)) { res.setHeader('Content-Type', 'text/javascript'); return res.end(read(path)); }
    if (!path.startsWith('php/')) { res.statusCode = 404; return res.end(); }
    const action = url.searchParams.get('f');
    seen.push([action, url.searchParams.get('outlet'), url.searchParams.get('date')]);
    let data = { records: [] };
    if (path.endsWith('get_user.php')) data = {id: 1, role_id: 1};
    if (path.endsWith('get_outlet.php')) data = {records: [{id: 7, name: 'SyntheticOutletA'}, {id: '56', outlet_name: 'SyntheticOutletA'}]};
    if (action === 'readFee') data = [];
    if (action === 'checktoday') data = {records: [], cashcount: []};
    if (action === 'checktoday' && url.searchParams.get('date') === '2026-11-26') {
        data.records = [{ cash_id: 1, ref_no: 'Fixture expense', category_id: 3, amount: 5000, type: 'EXPENSE' }];
    }
    if (action === 'getAllPo') data.records = Array.from({ length: 101 }, (_, index) => ({
        id: index + 1, code: 'PO-' + (index + 1), file_count: index === 100 ? 0 : 1
    }));
    if (action === 'save') data = {success: 1};
    if (action === 'readIncomeExpense') data = {
        income: [{category_id: 1, category_name: 'OMZET'}],
        expense: [{category_id: 2, category_name: 'OPERASIONAL'}]
    };
    if (action === 'getManagementFeeBasis') data = {success: 1, basis: 0};
    if (action === 'getExternalData' && url.searchParams.get('mode') === 'adjusted') data.records = savedAdjusted;
    if (action === 'saveExternalAdjusted' && req.method === 'POST') {
        req.setEncoding('utf8');
        let body = '';
        req.on('data', (chunk) => { body += chunk; });
        req.on('end', () => {
            savedAdjusted = JSON.parse(body).input.map((row) => ({ ...row, amount: Number(row.amount), cash_id: 90 }));
            res.setHeader('Content-Type', 'application/json');
            res.end(JSON.stringify({ success: 1, inserted: savedAdjusted.length }));
        });
        return;
    }
    req.resume();
    res.setHeader('Content-Type', 'application/json');
    res.end(JSON.stringify(data));
});
server.listen(0, '127.0.0.1', () => {
    const profile = mkdtempSync(path.join(tmpdir(), 'RollRock-chrome-'));
    const chrome = spawn(chromeBin, [
        '--user-data-dir=' + profile,
        '--headless', '--no-first-run', '--disable-background-networking',
        'http://127.0.0.1:' + server.address().port + '/'
    ], { env: { ...process.env, TZ: 'Asia/Jakarta' } });
    let result = 'Browser closed without reporting a result';
    let spawnError;
    const timer = setTimeout(() => finishTest('Browser timed out'), 20000);
    finishTest = (message) => {
        result = message;
        chrome.kill();
    };
    chrome.on('error', (error) => { spawnError = error; });
    chrome.stdout.resume();
    chrome.stderr.resume();
    chrome.on('close', () => {
        clearTimeout(timer);
        server.close();
        rmSync(profile, { recursive: true, force: true, maxRetries: 3 });
        if (spawnError) throw spawnError;
        assert.equal(result, 'passed', result + ' | API calls: ' + JSON.stringify(seen));
        assert.deepEqual(seen.filter(([f]) => f === 'save'), [['save', '7', '2026-11-26']]);
        assert.deepEqual(seen.filter(([f]) => f === 'saveExternalAdjusted'), [['saveExternalAdjusted', '7', '2026-11']]);
        assert.equal(savedAdjusted.length, 1);
        assert.equal(savedAdjusted[0].ref_no, 'Browser fixture expense');
        assert.equal(savedAdjusted[0].amount, -25000);
        console.log('PASS: Chrome tested the password toggle, report outlet/date, delete confirmation, and save.');
        console.log('PASS: Chrome rendered 50, 50, and 1 PO rows on successive pages and applied the attachment filter.');
        console.log('PASS: Chrome added, saved, and reopened a negative Adjusted expense.');
    });
});
