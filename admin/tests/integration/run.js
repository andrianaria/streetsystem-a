const { spawn, execFileSync } = require('node:child_process');
const fs = require('node:fs');
const { createServer } = require('node:net');
const os = require('node:os');
const path = require('node:path');
const { setTimeout: delay } = require('node:timers/promises');

const adminDir = path.resolve(__dirname, '../..');
const fixturePassword = 'rollrock-integration-only';
const database = 'rollrock_admin';

async function retry(check, description) {
    for (let attempt = 0; attempt < 90; attempt++) {
        try {
            const value = await check();
            if (value) return value;
        } catch (error) {
            if (attempt === 89) throw error;
        }
        await delay(500);
    }
    throw new Error('Timed out waiting for ' + description);
}

function loopbackPort() {
    return new Promise((resolve, reject) => {
        const server = createServer().once('error', reject);
        server.listen(0, '127.0.0.1', () => {
            const port = server.address().port;
            server.close((error) => error ? reject(error) : resolve(port));
        });
    });
}

async function main() {
    const vendor = path.join(adminDir, 'vendor');
    if (!fs.existsSync(path.join(vendor, 'autoload.php'))) {
        throw new Error('Install admin Composer dependencies before running the HTTP suite.');
    }
    const extensions = execFileSync('php', ['-m'], { encoding: 'utf8' }).split(/\s+/);
    if (!['curl', 'mysqli', 'SimpleXML', 'zip'].every((extension) => extensions.includes(extension))) {
        throw new Error('PHP CLI requires curl, mysqli, SimpleXML, and zip.');
    }
    const root = fs.mkdtempSync(path.join(os.tmpdir(), 'RollRock-test-'));
    const container = path.basename(root).toLowerCase();
    let dbStarted = false;
    let php;
    let phpLog = '';
    const docker = (args, options = {}) => execFileSync('docker', args, {
        encoding: 'utf8', timeout: 120000, ...options
    }).trim();

    try {
        const publicDir = path.join(root, 'public');
        const sessionDir = path.join(root, 'sessions');
        fs.mkdirSync(publicDir);
        fs.mkdirSync(sessionDir, { mode: 0o700 });
        fs.cpSync(path.join(adminDir, 'public/php'), path.join(publicDir, 'php'), { recursive: true });
        fs.symlinkSync(vendor, path.join(root, 'vendor'), 'dir');
        fs.writeFileSync(path.join(publicDir, 'health.txt'), 'fixture-ready');

        docker(['run', '--detach', '--rm', '--name', container, '--publish', '127.0.0.1::3306',
            '--env', 'MYSQL_ROOT_PASSWORD=' + fixturePassword, '--env', 'MYSQL_DATABASE=' + database,
            '--env', 'MYSQL_USER=fixture', '--env', 'MYSQL_PASSWORD=' + fixturePassword, 'mysql:8.4']);
        dbStarted = true;
        const mapping = docker(['port', container, '3306/tcp']);
        if (!/^127\.0\.0\.1:\d+$/.test(mapping)) throw new Error('Expected a loopback MySQL port.');
        const mysql = ['exec', '-i', container, 'mysql', '-h127.0.0.1', '-uroot', '-p' + fixturePassword, database];
        await retry(() => docker([...mysql, '-Nse', 'SELECT 1'], { stdio: ['ignore', 'pipe', 'ignore'] }) === '1', 'fixture MySQL');
        const fixture = fs.readFileSync(path.join(__dirname, 'fixture.sql'), 'utf8');
        const migrations = ['2026-11-20_create_bca_statement_closing.sql', '2026-05-29_create_generated_file.sql']
            .map((file) => fs.readFileSync(path.join(adminDir, 'sql', file), 'utf8'));
        docker(mysql, { input: [fixture, ...migrations].join('\n') });

        const port = await loopbackPort();
        const address = '127.0.0.1:' + port;
        const phpOptions = ['-d', 'session.save_path=' + sessionDir, '-d', 'variables_order=EGPCS'];
        const environment = {
            PATH: process.env.PATH,
            TZ: 'Asia/Jakarta',
            RollRock_TEST_PDF: process.env.RollRock_TEST_PDF || '',
            PDFTOTEXT_BIN: process.env.PDFTOTEXT_BIN || '',
            PDF_PYTHON_BIN: process.env.PDF_PYTHON_BIN || '',
            DB_HOST: mapping,
            DB_USER: 'fixture',
            DB_PASS: fixturePassword,
            DB_ADMIN_NAME: database,
            DB_FRANCHISEE_NAME: database,
            DB_FRANCHISOR_NAME: 'rollrock_franchisor',
            DB_WAREHOUSE_NAME: database
        };
        php = spawn('php', [...phpOptions, '-S', address, '-t', publicDir], {
            cwd: root, env: environment, stdio: ['ignore', 'ignore', 'pipe']
        });
        php.stderr.on('data', (chunk) => { phpLog = (phpLog + chunk).slice(-12000); });
        const base = 'http://' + address;
        await retry(async () => {
            if (php.exitCode !== null) throw new Error('Fixture PHP server terminated.');
            const health = await fetch(base + '/health.txt', { signal: AbortSignal.timeout(1000) });
            return health.ok && (await health.text()) === 'fixture-ready';
        }, 'fixture PHP server');
        execFileSync('php', [...phpOptions, path.join(__dirname, 'scenarios.php'), base], {
            cwd: root, env: environment, stdio: 'inherit', timeout: 120000
        });
    } catch (error) {
        if (phpLog) console.error(phpLog);
        throw error;
    } finally {
        php?.kill();
        try {
            if (dbStarted) docker(['rm', '--force', container]);
        } finally {
            fs.rmSync(root, { recursive: true, force: true });
        }
    }
}

main().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
});
