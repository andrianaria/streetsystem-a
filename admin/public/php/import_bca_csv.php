<?php
include_once('inc.func.php');

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=UTF-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

include_once 'object/database.php';
require_once __DIR__ . '/lib/bca_cash_flow.php';

function bca_response($status, $payload)
{
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

function bca_normalize($value)
{
    $value = strtoupper(trim((string)$value));
    $value = preg_replace('/[^A-Z0-9]+/', ' ', $value);
    return trim(preg_replace('/\s+/', ' ', $value));
}

function bca_transaction_description_identity($value, $amount)
{
    $value = strtoupper((string)$value);
    $amount = (float)$amount;
    $variants = array_unique([
        number_format($amount, 2, '.', ''),
        number_format($amount, 0, '.', ''),
        number_format($amount, 2, ',', '.'),
        number_format($amount, 0, ',', '.'),
        number_format($amount, 2, '.', ','),
        number_format($amount, 0, '.', ','),
    ]);

    foreach ($variants as $variant) {
        if ($variant !== '') $value = str_replace($variant, ' ', $value);
    }

    return bca_normalize($value);
}

function bca_money($value)
{
    $clean = preg_replace('/[^0-9.\-]/', '', (string)$value);
    return is_numeric($clean) ? (float)$clean : 0.0;
}

function bca_clean_cell($value)
{
    return trim((string)$value, " \t\n\r\0\x0B'");
}

function bca_month_number($value)
{
    $month = bca_normalize($value);
    $map = [
        'JANUARI' => 1, 'JANUARY' => 1, 'JAN' => 1,
        'FEBRUARI' => 2, 'FEBRUARY' => 2, 'FEB' => 2,
        'MARET' => 3, 'MARCH' => 3, 'MAR' => 3,
        'APRIL' => 4, 'APR' => 4,
        'MEI' => 5, 'MAY' => 5,
        'JUNI' => 6, 'JUNE' => 6, 'JUN' => 6,
        'JULI' => 7, 'JULY' => 7, 'JUL' => 7,
        'AGUSTUS' => 8, 'AUGUST' => 8, 'AUG' => 8,
        'SEPTEMBER' => 9, 'SEP' => 9,
        'OKTOBER' => 10, 'OCTOBER' => 10, 'OCT' => 10,
        'NOVEMBER' => 11, 'NOV' => 11,
        'DESEMBER' => 12, 'DECEMBER' => 12, 'DEC' => 12,
    ];
    return $map[$month] ?? null;
}

function bca_parse_period_date($value)
{
    if (preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', (string)$value, $match)) {
        return $match[3] . '-' . $match[2] . '-' . $match[1];
    }
    return null;
}

function bca_parse_transaction_date($value, $defaultYear)
{
    $value = bca_clean_cell($value);
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $match)) {
        return sprintf('%04d-%02d-%02d', (int)$match[3], (int)$match[2], (int)$match[1]);
    }
    if (preg_match('/^(\d{2})\/(\d{2})$/', $value, $match)) {
        return sprintf('%04d-%02d-%02d', (int)$defaultYear, (int)$match[2], (int)$match[1]);
    }
    return null;
}

function bca_parse_pdf_transaction_date($value, $defaultYear)
{
    $value = bca_clean_cell($value);
    if (preg_match('/^(\d{1,2})[\s\/\-](\d{1,2})[\s\/\-](\d{2,4})$/', $value, $match)) {
        $year = (int)$match[3];
        if ($year < 100) $year += 2000;
        return sprintf('%04d-%02d-%02d', $year, (int)$match[2], (int)$match[1]);
    }
    if (preg_match('/^(\d{1,2})[\s\/\-](\d{1,2})$/', $value, $match)) {
        return sprintf('%04d-%02d-%02d', (int)$defaultYear, (int)$match[2], (int)$match[1]);
    }
    return null;
}

function bca_pdf_extract_text($path, &$error)
{
    $error = null;
    $escapedPath = escapeshellarg($path);
    $pythonCandidates = ['python3'];
    $configuredPython = $_ENV['PDF_PYTHON_BIN'] ?? getenv('PDF_PYTHON_BIN');
    if ($configuredPython) {
        array_unshift($pythonCandidates, $configuredPython);
    }
    $pythonCandidates = array_values(array_unique($pythonCandidates));

    // Some hosts do not expose /usr/bin on the PHP-FPM PATH. Include the
    // standard locations explicitly, while still allowing PDFTOTEXT_BIN to
    // override the runtime path in production.
    $pdftotextCandidates = ['pdftotext', '/usr/bin/pdftotext', '/usr/local/bin/pdftotext'];
    if (PHP_OS_FAMILY === 'Darwin') {
        $pdftotextCandidates[] = '/opt/homebrew/bin/pdftotext';
        $pdftotextCandidates[] = '/usr/local/opt/poppler/bin/pdftotext';
    }
    $configuredPdfToText = $_ENV['PDFTOTEXT_BIN'] ?? getenv('PDFTOTEXT_BIN');
    if ($configuredPdfToText) {
        array_unshift($pdftotextCandidates, $configuredPdfToText);
    }

    $commands = [];
    foreach (array_values(array_unique($pdftotextCandidates)) as $pdftotextBin) {
        $commands[] = escapeshellarg($pdftotextBin) . " -layout $escapedPath - 2>/dev/null";
    }
    foreach ($pythonCandidates as $pythonBin) {
        $commands[] = escapeshellarg($pythonBin) . " -c " . escapeshellarg("import sys, pdfplumber\ntext=[]\nwith pdfplumber.open(sys.argv[1]) as pdf:\n    for page in pdf.pages:\n        text.append(page.extract_text(x_tolerance=1, y_tolerance=3) or '')\nprint('\\n'.join(text))") . " $escapedPath 2>/dev/null";
        $commands[] = escapeshellarg($pythonBin) . " -c " . escapeshellarg("import sys\nfrom pypdf import PdfReader\nreader=PdfReader(sys.argv[1])\nprint('\\n'.join([(page.extract_text() or '') for page in reader.pages]))") . " $escapedPath 2>/dev/null";
    }

    foreach ($commands as $command) {
        $text = shell_exec($command);
        if (is_string($text) && trim($text) !== '') {
            return $text;
        }
    }

    $error = 'PDF tidak dapat dibaca. Install poppler-utils (pdftotext) di server, atau set PDF_PYTHON_BIN ke Python yang memiliki pdfplumber/pypdf.';
    return null;
}

function bca_parse_pdf_transactions($text, $defaultYear, &$accountNumber, &$accountName, &$periodStart, &$periodEnd)
{
    $rawRows = [];
    $lines = preg_split('/\r\n|\r|\n/', (string)$text);
    $current = null;
    $rowNumber = 0;

    foreach ($lines as $line) {
        $line = trim(preg_replace('/\s+/', ' ', (string)$line));
        if ($line === '') continue;

        if ($accountNumber === null && preg_match('/(?:No\.?\s*Rekening|Account\s*(?:No|Number))\s*:?\s*([0-9\-]+)/i', $line, $match)) {
            $accountNumber = $match[1];
        }
        if ($accountName === null && preg_match('/(?:Nama|Account\s*Name)\s*:?\s*(.+)$/i', $line, $match) && stripos($line, 'tanggal') === false) {
            $accountName = trim($match[1]);
        }
        if (($periodStart === null || $periodEnd === null) && preg_match('/(\d{1,2}[\s\/\-]\d{1,2}[\s\/\-]\d{2,4})\s*(?:-|s\/d|sd|to)\s*(\d{1,2}[\s\/\-]\d{1,2}[\s\/\-]\d{2,4})/i', $line, $match)) {
            $periodStart = bca_parse_pdf_transaction_date($match[1], $defaultYear);
            $periodEnd = bca_parse_pdf_transaction_date($match[2], $defaultYear);
        }
        if (($periodStart === null || $periodEnd === null) && preg_match('/PERIODE\s*:?\s*([A-Z]+)\s+(20\d{2})/i', $line, $match)) {
            $month = bca_month_number($match[1]);
            $year = (int)$match[2];
            if ($month) {
                $periodStart = sprintf('%04d-%02d-01', $year, $month);
                $periodEnd = date('Y-m-t', strtotime($periodStart));
                $defaultYear = $year;
            }
        }

        if (preg_match('/^(\d{1,2}[\/\-]\d{1,2}(?:[\/\-]\d{2,4})?)\s+(.+)$/', $line, $match)) {
            if ($current) {
                $rawRows[] = $current;
            }
            $rowNumber++;
            $current = [
                'row_number' => $rowNumber,
                'date_raw' => $match[1],
                'first_text' => $match[2],
                'text' => $match[2],
            ];
            continue;
        }

        if ($current && !preg_match('/^(Tanggal|Date|Keterangan|Description|Saldo|Balance)\b/i', $line)) {
            $current['text'] .= ' ' . $line;
        }
    }
    if ($current) {
        $rawRows[] = $current;
    }

    $transactions = [];
    foreach ($rawRows as $row) {
        $line = trim($row['text']);
        $firstLine = trim($row['first_text'] ?? $line);
        if (preg_match('/\s(DB|CR)\s+/i', ' ' . $firstLine . ' ', $typeMatch)) {
            $transactionType = strtoupper($typeMatch[1]);
        } elseif (preg_match('/^(KR\s+OTOMATIS|KARTU\s+KREDIT)\b/i', $firstLine)) {
            $transactionType = 'CR';
        } else {
            continue;
        }
        $moneyPattern = '\(?-?Rp\.?\s*[0-9][0-9.,]*\)?|\(?-?[0-9]{1,3}(?:[.,][0-9]{3})*(?:[.,][0-9]{2})\)?|\(?-?[0-9]+(?:[.,][0-9]{2})\)?';
        if (!preg_match_all('/' . $moneyPattern . '/i', $firstLine, $moneyMatches) || count($moneyMatches[0]) < 1) {
            continue;
        }
        $amountRaw = $moneyMatches[0][0] . ' ' . $transactionType;
        $balanceRaw = count($moneyMatches[0]) > 1 ? $moneyMatches[0][count($moneyMatches[0]) - 1] : '0';
        $firstMoneyPosition = strpos($firstLine, $moneyMatches[0][0]);
        $descriptionHead = $firstMoneyPosition === false ? $firstLine : trim(substr($firstLine, 0, $firstMoneyPosition));
        $descriptionTail = $firstMoneyPosition === false ? '' : trim(substr($line, strlen($firstLine)));
        $description = trim($descriptionHead . ' ' . $descriptionTail);
        $description = preg_replace('/\b(DB|CR)\b/i', ' ', $description);
        $description = preg_replace('/' . $moneyPattern . '/i', ' ', $description);
        $description = preg_replace('/\s+/', ' ', $description);
        $description = trim($description);
        $branchCode = '';
        if (preg_match('/\s(\d{3,5})$/', $descriptionHead, $branchMatch)) {
            $branchCode = $branchMatch[1];
            $description = trim(preg_replace('/\s' . preg_quote($branchCode, '/') . '\b/', ' ', $description));
        }
        $transactions[] = [
            $row['date_raw'],
            $description,
            $branchCode,
            $amountRaw,
            $balanceRaw,
            $line,
            $row['row_number'],
        ];
    }

    return $transactions;
}

function bca_extract_so_fhr($description)
{
    if (stripos((string)$description, 'SO-FHR') === false) return null;
    if (!preg_match('/SO-FHR\s*\/?\s*(20\d{2})\s*\/?\s*(XII|XI|IX|VIII|VII|VI|IV|V|III|II|I)\s*\/?\s*(\d{1,4})/i', (string)$description, $match)) {
        return null;
    }
    return 'SO-FHR/' . $match[1] . '/' . strtoupper($match[2]) . '/' . str_pad($match[3], 3, '0', STR_PAD_LEFT);
}

function bca_match_category($description, $categories, $type = null)
{
    $normalizedDescription = bca_normalize($description);

    // Uang makan is reported under Gaji for bank statement imports.
    if (strpos(' ' . $normalizedDescription . ' ', ' UANG MAKAN ') !== false) {
        foreach ($categories as $category) {
            if (bca_normalize($category['name']) === 'GAJI') {
                return [
                    'id' => (int)$category['id'],
                    'name' => $category['name'],
                    'tag' => 'UANG MAKAN',
                    'score' => strlen('UANG MAKAN'),
                ];
            }
        }
    }

    $best = null;
    foreach ($categories as $category) {
        if ($type !== null && strtoupper((string)($category['type'] ?? '')) !== strtoupper($type)) continue;
        foreach ($category['tags'] as $tag) {
            if ($tag !== '' && strpos(' ' . $normalizedDescription . ' ', ' ' . $tag . ' ') !== false) {
                $score = strlen($tag);
                if ($best === null || $score > $best['score']) {
                    $best = [
                        'id' => (int)$category['id'],
                        'name' => $category['name'],
                        'tag' => $tag,
                        'score' => $score,
                    ];
                }
            }
        }
    }
    return $best;
}

function bca_build_expense_payload($rawRow, $categoryId, $paymentId, $outletId, $filename)
{
    return [
        'header_id' => 0,
        'ref_no' => $rawRow['description'],
        'payment_id' => $paymentId,
        'category_id' => $categoryId ?: 0,
        'cash_date' => $rawRow['transaction_date'],
        'outlet_id' => $outletId,
        'sub_amount' => 0,
        'tax' => 0,
        'service_charge' => 0,
        'amount' => $rawRow['amount'],
        'remarks' => 'Import BCA - ' . $filename,
        'type' => 'EXPENSE',
        'unpaid' => 0,
        'is_bca_mutation' => 1,
        'bca_transaction_hash' => $rawRow['transaction_hash'] ?? '',
        'matched_category_name' => $rawRow['category']['name'] ?? null,
        'matched_tag' => $rawRow['category']['tag'] ?? null,
    ];
}

function bca_build_cash_flow_payload($rawRow, $categoryId, $paymentId, $outletId, $filename)
{
    $type = $rawRow['transaction_type'] === 'CR' ? 'INCOME' : 'EXPENSE';
    return [
        'header_id' => 0,
        'ref_no' => $rawRow['description'],
        'payment_id' => $paymentId,
        'category_id' => $categoryId,
        'cash_date' => $rawRow['transaction_date'],
        'outlet_id' => $outletId,
        'sub_amount' => 0,
        'tax' => 0,
        'service_charge' => 0,
        'amount' => $rawRow['amount'],
        'remarks' => 'Import BCA - ' . $filename,
        'type' => $type,
        'unpaid' => 0,
        'is_bca_mutation' => 1,
        'bca_transaction_hash' => $rawRow['transaction_hash'] ?? '',
    ];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    bca_response(405, ['success' => 0, 'error' => 'METHOD_NOT_ALLOWED']);
}

$outletId = isset($_POST['outlet']) ? (int)$_POST['outlet'] : 0;
$user = trim((string)($_POST['user'] ?? ''));
$requestedPeriod = trim((string)($_POST['period'] ?? ''));
$importMode = strtolower(trim((string)($_POST['import_mode'] ?? 'income_expense')));
if (!in_array($importMode, ['reconciliation', 'income_expense'], true)) $importMode = 'income_expense';
$autoSaveIncomeExpense = $importMode === 'reconciliation';
if ($outletId <= 0) {
    bca_response(400, ['success' => 0, 'error' => 'INVALID_OUTLET', 'message' => 'Outlet wajib dipilih.']);
}
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    bca_response(400, ['success' => 0, 'error' => 'INVALID_FILE', 'message' => 'File CSV/PDF tidak ditemukan atau gagal di-upload.']);
}

$file = $_FILES['file'];
$extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ((int)$file['size'] > 10 * 1024 * 1024) {
    bca_response(413, ['success' => 0, 'error' => 'FILE_TOO_LARGE', 'message' => 'Ukuran file maksimal 10 MB.']);
}
if (!in_array($extension, ['csv', 'pdf'], true)) {
    bca_response(400, ['success' => 0, 'error' => 'INVALID_EXTENSION', 'message' => 'File harus berformat CSV atau PDF.']);
}

$database = new Database();
$db = $database->getConnection();
if (!$db) {
    bca_response(500, ['success' => 0, 'error' => 'DB_CONNECTION_FAILED', 'message' => 'Koneksi database gagal.']);
}
$mutationColumn = $db->query("SHOW COLUMNS FROM cash_flow_daily LIKE 'is_bca_mutation'");
if (!$mutationColumn || $mutationColumn->num_rows === 0) {
    if (!$db->query("ALTER TABLE cash_flow_daily ADD COLUMN is_bca_mutation TINYINT(1) NOT NULL DEFAULT 0 AFTER unpaid")) {
        bca_response(500, ['success' => 0, 'error' => 'MUTATION_FLAG_FAILED', 'message' => 'Flag sumber mutasi tidak dapat disiapkan.']);
    }
}
$createSql = "CREATE TABLE IF NOT EXISTS bca_bank_transaction_import (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    outlet_id INT NOT NULL,
    source_filename VARCHAR(255) NOT NULL,
    file_hash CHAR(64) NOT NULL,
    source_row_number INT NOT NULL,
    account_number VARCHAR(50) DEFAULT NULL,
    account_name VARCHAR(255) DEFAULT NULL,
    period_start DATE DEFAULT NULL,
    period_end DATE DEFAULT NULL,
    transaction_date DATE NOT NULL,
    description TEXT NOT NULL,
    branch_code VARCHAR(30) DEFAULT NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0,
    transaction_type ENUM('DB','CR') NOT NULL,
    balance DECIMAL(18,2) DEFAULT NULL,
    raw_amount VARCHAR(80) DEFAULT NULL,
    raw_balance VARCHAR(80) DEFAULT NULL,
    raw_row_json LONGTEXT DEFAULT NULL,
    matched_category_id INT DEFAULT NULL,
    manual_excluded TINYINT(1) NOT NULL DEFAULT 0,
    is_so_fhr TINYINT(1) NOT NULL DEFAULT 0,
    is_cash_deposit TINYINT(1) NOT NULL DEFAULT 0,
    so_fhr_ref VARCHAR(100) DEFAULT NULL,
    system_amount DECIMAL(18,2) DEFAULT NULL,
    amount_difference DECIMAL(18,2) DEFAULT NULL,
    reconciliation_status VARCHAR(30) DEFAULT NULL,
    manual_reconciled TINYINT(1) NOT NULL DEFAULT 0,
    manual_reconciled_by VARCHAR(100) DEFAULT NULL,
    manual_reconciled_at DATETIME DEFAULT NULL,
    manual_reconciled_note VARCHAR(255) DEFAULT NULL,
    transaction_hash CHAR(64) NOT NULL,
    created_by VARCHAR(100) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bca_import_transaction (transaction_hash),
    KEY idx_bca_import_outlet_date (outlet_id, transaction_date),
    KEY idx_bca_import_type (transaction_type),
    KEY idx_bca_import_category (matched_category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
try {
    $db->query($createSql);
} catch (mysqli_sql_exception $exception) {
    bca_response(500, ['success' => 0, 'error' => 'TABLE_CREATE_FAILED', 'message' => $exception->getMessage()]);
}

$requiredColumns = [
    'manual_excluded' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_excluded TINYINT(1) NOT NULL DEFAULT 0 AFTER matched_category_id",
    'is_so_fhr' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN is_so_fhr TINYINT(1) NOT NULL DEFAULT 0 AFTER matched_category_id",
    'is_cash_deposit' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN is_cash_deposit TINYINT(1) NOT NULL DEFAULT 0 AFTER is_so_fhr",
    'so_fhr_ref' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN so_fhr_ref VARCHAR(100) DEFAULT NULL AFTER is_so_fhr",
    'system_amount' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN system_amount DECIMAL(18,2) DEFAULT NULL AFTER so_fhr_ref",
    'amount_difference' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN amount_difference DECIMAL(18,2) DEFAULT NULL AFTER system_amount",
    'reconciliation_status' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN reconciliation_status VARCHAR(30) DEFAULT NULL AFTER amount_difference",
    'manual_reconciled' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled TINYINT(1) NOT NULL DEFAULT 0 AFTER reconciliation_status",
    'manual_reconciled_by' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_by VARCHAR(100) DEFAULT NULL AFTER manual_reconciled",
    'manual_reconciled_at' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_at DATETIME DEFAULT NULL AFTER manual_reconciled_by",
    'manual_reconciled_note' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_note VARCHAR(255) DEFAULT NULL AFTER manual_reconciled_at",
];
foreach ($requiredColumns as $column => $alterSql) {
    $columnResult = $db->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE '" . $db->real_escape_string($column) . "'");
    if (!$columnResult || $columnResult->num_rows === 0) {
        try {
            $db->query($alterSql);
        } catch (mysqli_sql_exception $exception) {
            bca_response(500, ['success' => 0, 'error' => 'TABLE_ALTER_FAILED', 'message' => $exception->getMessage()]);
        }
    }
}

$uniqueIndexResult = $db->query("SHOW INDEX FROM bca_bank_transaction_import WHERE Key_name = 'uq_bca_import_transaction'");
if (!$uniqueIndexResult || $uniqueIndexResult->num_rows === 0) {
    try {
        $db->query("ALTER TABLE bca_bank_transaction_import ADD UNIQUE KEY uq_bca_import_transaction (transaction_hash)");
    } catch (mysqli_sql_exception $exception) {
        bca_response(500, ['success' => 0, 'error' => 'UNIQUE_INDEX_FAILED', 'message' => $exception->getMessage()]);
    }
}

$cashFlowHashColumn = $db->query("SHOW COLUMNS FROM cash_flow_daily LIKE 'bca_transaction_hash'");
if (!$cashFlowHashColumn || $cashFlowHashColumn->num_rows === 0) {
    try {
        $db->query("ALTER TABLE cash_flow_daily ADD COLUMN bca_transaction_hash CHAR(64) DEFAULT NULL AFTER is_bca_mutation");
    } catch (mysqli_sql_exception $exception) {
        bca_response(500, ['success' => 0, 'error' => 'CASH_FLOW_HASH_COLUMN_FAILED', 'message' => $exception->getMessage()]);
    }
}
$cashFlowHashIndex = $db->query("SHOW INDEX FROM cash_flow_daily WHERE Key_name = 'idx_cash_flow_bca_hash'");
if (!$cashFlowHashIndex || $cashFlowHashIndex->num_rows === 0) {
    try {
        $db->query("ALTER TABLE cash_flow_daily ADD KEY idx_cash_flow_bca_hash (outlet_id, bca_transaction_hash)");
    } catch (mysqli_sql_exception $exception) {
        bca_response(500, ['success' => 0, 'error' => 'CASH_FLOW_HASH_INDEX_FAILED', 'message' => $exception->getMessage()]);
    }
}

$categories = [];
$defaultIncomeCategoryId = 0;
$defaultExpenseCategoryId = 0;
$categoryResult = $db->query("SELECT category_id, category_name, type, remarks FROM category WHERE type IN ('EXPENSE', 'INCOME') AND (is_active = 1 OR is_active IS NULL)");
if ($categoryResult) {
    while ($category = $categoryResult->fetch_assoc()) {
        $categoryType = strtoupper(trim((string)$category['type']));
        $categoryName = bca_normalize($category['category_name']);
        if ($categoryType === 'INCOME' && (int)$category['category_id'] === 1 && $categoryName === 'OMZET') $defaultIncomeCategoryId = 1;
        if ($categoryType === 'EXPENSE' && (int)$category['category_id'] === 2 && $categoryName === 'OPERASIONAL') $defaultExpenseCategoryId = 2;
        $tags = [bca_normalize($category['category_name'])];
        foreach (preg_split('/[,;|\n]+/', (string)($category['remarks'] ?? '')) as $tag) {
            $tag = bca_normalize($tag);
            if ($tag !== '') $tags[] = $tag;
        }
        $categories[] = [
            'id' => (int)$category['category_id'],
            'name' => (string)$category['category_name'],
            'type' => $categoryType,
            'tags' => array_values(array_unique($tags)),
        ];
    }
}

if ($defaultIncomeCategoryId <= 0 || $defaultExpenseCategoryId <= 0) {
    bca_response(500, ['success' => 0, 'error' => 'DEFAULT_CATEGORY_NOT_FOUND', 'message' => 'Kategori OMZET (ID 1) dan OPERASIONAL (ID 2) wajib tersedia sebelum import mutasi BCA.']);
}

$paymentId = 1;
$paymentResult = $db->query("SELECT payment_id FROM payment WHERE active = 1 AND UPPER(payment_name) LIKE '%BCA%' ORDER BY (UPPER(payment_name) = 'DEBIT BCA') DESC, payment_id ASC LIMIT 1");
if ($paymentResult && $paymentResult->num_rows > 0) {
    $paymentId = (int)$paymentResult->fetch_assoc()['payment_id'];
}

$accountNumber = null;
$accountName = null;
$periodStart = null;
$periodEnd = null;
$year = null;
$headerFound = false;
$rowNumber = 0;
$rawRows = [];

if ($extension === 'csv') {
    $handle = fopen($file['tmp_name'], 'rb');
    if (!$handle) {
        bca_response(400, ['success' => 0, 'error' => 'READ_FAILED', 'message' => 'File CSV tidak dapat dibaca.']);
    }

    while (($row = fgetcsv($handle)) !== false) {
        $rowNumber++;
        if (!$headerFound) {
            $first = trim((string)($row[0] ?? ''));
            $firstNormalized = bca_normalize($first);
            if (stripos($first, 'No. rekening') === 0) {
                $accountNumber = strpos($first, ':') !== false ? trim(substr($first, strpos($first, ':') + 1)) : bca_clean_cell($row[2] ?? '');
            }
            if (stripos($first, 'Nama :') === 0 || $firstNormalized === 'NAMA') {
                $accountName = strpos($first, ':') !== false ? trim(substr($first, strpos($first, ':') + 1)) : bca_clean_cell($row[2] ?? '');
            }
            if (stripos($first, 'Periode :') === 0 && preg_match('/(\d{2}\/\d{2}\/\d{4})\s*-\s*(\d{2}\/\d{2}\/\d{4})/', $first, $matches)) {
                $periodStart = bca_parse_period_date($matches[1]);
                $periodEnd = bca_parse_period_date($matches[2]);
                $year = (int)substr($periodStart, 0, 4);
            }
            if ($firstNormalized === 'TANGGAL TRANSAKSI' || ($firstNormalized === 'TANGGAL' && bca_normalize($row[1] ?? '') === 'KETERANGAN')) $headerFound = true;
            continue;
        }

        $dateRaw = trim((string)($row[0] ?? ''));
        $amountRaw = trim((string)($row[3] ?? ''));
        if (!$year) $year = (int)date('Y');
        $transactionDate = bca_parse_transaction_date($dateRaw, $year);
        $transactionTypeRaw = trim((string)($row[4] ?? ''));
        $hasAmountWithType = preg_match('/\s(DB|CR)\s*$/i', $amountRaw, $typeMatch);
        $hasSeparateType = preg_match('/^(DB|CR)$/i', $transactionTypeRaw, $separateTypeMatch);
        if (!$transactionDate || (!$hasAmountWithType && !$hasSeparateType)) continue;

        $description = trim((string)($row[1] ?? ''));
        $branchCode = bca_clean_cell($row[2] ?? '');
        $transactionType = strtoupper($hasAmountWithType ? $typeMatch[1] : $separateTypeMatch[1]);
        $amount = bca_money($amountRaw);
        $balanceRaw = trim((string)($hasAmountWithType ? ($row[4] ?? '') : ($row[5] ?? '')));
        $balance = bca_money($balanceRaw);
        $match = bca_match_category($description, $categories, $transactionType === 'CR' ? 'INCOME' : 'EXPENSE');
        $rawRows[] = [
            'row_number' => $rowNumber,
            'transaction_date' => $transactionDate,
            'description' => $description,
            'branch_code' => $branchCode,
            'amount' => $amount,
            'transaction_type' => $transactionType,
            'balance' => $balance,
            'raw_amount' => $amountRaw,
            'raw_balance' => $balanceRaw,
            'raw_row_json' => json_encode($row, JSON_UNESCAPED_UNICODE),
            'category' => $match,
            'is_so_fhr' => stripos($description, 'SO-FHR') !== false,
            'so_fhr_ref' => bca_extract_so_fhr($description),
        ];
    }
    fclose($handle);
} else {
    $pdfError = null;
    $pdfText = bca_pdf_extract_text($file['tmp_name'], $pdfError);
    if ($pdfText === null) {
        bca_response(400, ['success' => 0, 'error' => 'PDF_READ_FAILED', 'message' => $pdfError]);
    }
    $year = (int)date('Y');
    if (preg_match('/(?:Periode|Period).*?(\d{1,2}[\/\-]\d{1,2}[\/\-](\d{2,4}))/i', $pdfText, $yearMatch)) {
        $parsedYear = (int)$yearMatch[2];
        $year = $parsedYear < 100 ? 2000 + $parsedYear : $parsedYear;
    }
    $pdfRows = bca_parse_pdf_transactions($pdfText, $year, $accountNumber, $accountName, $periodStart, $periodEnd);
    $headerFound = count($pdfRows) > 0;
    foreach ($pdfRows as $row) {
        $rowNumber = (int)($row[6] ?? ($rowNumber + 1));
        $dateRaw = trim((string)($row[0] ?? ''));
        $amountRaw = trim((string)($row[3] ?? ''));
        $transactionDate = bca_parse_pdf_transaction_date($dateRaw, $year);
        $transactionTypeRaw = trim((string)($row[4] ?? ''));
        $hasAmountWithType = preg_match('/\s(DB|CR)\s*$/i', $amountRaw, $typeMatch);
        $hasSeparateType = preg_match('/^(DB|CR)$/i', $transactionTypeRaw, $separateTypeMatch);
        if (!$transactionDate || (!$hasAmountWithType && !$hasSeparateType)) continue;

        $description = trim((string)($row[1] ?? ''));
        $branchCode = bca_clean_cell($row[2] ?? '');
        $transactionType = strtoupper($hasAmountWithType ? $typeMatch[1] : $separateTypeMatch[1]);
        $amount = bca_money($amountRaw);
        $balanceRaw = trim((string)($hasAmountWithType ? ($row[4] ?? '') : ($row[5] ?? '')));
        $balance = bca_money($balanceRaw);
        $match = bca_match_category($description, $categories, $transactionType === 'CR' ? 'INCOME' : 'EXPENSE');
        $rawRows[] = [
            'row_number' => $rowNumber,
            'transaction_date' => $transactionDate,
            'description' => $description,
            'branch_code' => $branchCode,
            'amount' => $amount,
            'transaction_type' => $transactionType,
            'balance' => $balance,
            'raw_amount' => $amountRaw,
            'raw_balance' => $balanceRaw,
            'raw_row_json' => json_encode($row, JSON_UNESCAPED_UNICODE),
            'category' => $match,
            'is_so_fhr' => stripos($description, 'SO-FHR') !== false,
            'so_fhr_ref' => bca_extract_so_fhr($description),
        ];
    }
}

if ($periodStart === null && count($rawRows) > 0) {
    $dates = array_column($rawRows, 'transaction_date');
    sort($dates);
    $periodStart = $dates[0];
    $periodEnd = $dates[count($dates) - 1];
}

if (!$headerFound || count($rawRows) === 0) {
    bca_response(400, ['success' => 0, 'error' => 'INVALID_BCA_STATEMENT', 'message' => 'Format mutasi rekening BCA tidak dikenali.']);
}

if (!ss_bca_cash_flow_lock($db, $outletId)) {
    bca_response(409, ['success' => 0, 'message' => 'Mutasi outlet ini sedang diproses. Silakan coba lagi.']);
}
$statementMonths = [$requestedPeriod, substr((string)$periodStart, 0, 7), substr((string)$periodEnd, 0, 7)];
foreach ($rawRows as $rawRow) {
    $statementMonths[] = substr($rawRow['transaction_date'], 0, 7);
}
$statementMonths = array_filter(array_unique($statementMonths), function ($month) {
    return preg_match('/^\d{4}-\d{2}$/', $month);
});
$monthsSql = "'" . implode("','", $statementMonths) . "'";
$closed = $db->query("SELECT period_month FROM bca_statement_closing
    WHERE outlet_id = $outletId AND period_month IN ($monthsSql) LIMIT 1");
if (!$closed) bca_response(500, ['success' => 0, 'message' => 'Status tutup periode tidak dapat diperiksa.']);
if ($closedMonth = $closed->fetch_assoc()) {
    bca_response(423, ['success' => 0, 'error' => 'STATEMENT_PERIOD_CLOSED', 'message' => 'Periode mutasi BCA ' . $closedMonth['period_month'] . ' untuk outlet ini sudah ditutup.']);
}
if (!$db->begin_transaction()) bca_response(500, ['success' => 0, 'message' => 'Import mutasi tidak dapat dimulai.']);

$fileHash = hash_file('sha256', $file['tmp_name']);
$filename = basename((string)$file['name']);
$inserted = 0;
$existing = 0;
$expenses = [];
$cashFlowRows = [];
$autoSavedInserted = 0;
$autoSavedExisting = 0;
$unmatched = 0;
$debitRows = 0;
$soFhrSkipped = 0;
$reconciliation = [];
$now = date('Y-m-d H:i:s');

$bankTotalsBySo = [];
foreach ($rawRows as $rawRow) {
    if (!$rawRow['is_so_fhr']) continue;
    $reference = $rawRow['so_fhr_ref'] ?: 'TIDAK_TERDETEKSI';
    $transactionType = $rawRow['transaction_type'] === 'CR' ? 'CR' : 'DB';
    $key = $transactionType . '|' . $reference;
    if (!isset($bankTotalsBySo[$key])) {
        $bankTotalsBySo[$key] = ['reference' => $reference, 'transaction_type' => $transactionType, 'amount' => 0.0];
    }
    $bankTotalsBySo[$key]['amount'] += (float)$rawRow['amount'];
}

$systemAmountStatement = $db->prepare("SELECT COALESCE(SUM(ABS(amount)), 0) AS system_amount
    FROM cash_flow_daily
    WHERE outlet_id = ?
      AND ((? = 'CR' AND UPPER(ref_no) LIKE CONCAT('REFUND - ', UPPER(?), '%'))
        OR (? = 'DB' AND (UPPER(ref_no) = UPPER(?) OR UPPER(ref_no) LIKE CONCAT(UPPER(?), ' -%'))))");
$reconciliationBySo = [];
foreach ($bankTotalsBySo as $key => $bankEntry) {
    $reference = $bankEntry['reference'];
    $transactionType = $bankEntry['transaction_type'];
    $bankAmount = $bankEntry['amount'];
    $systemAmount = 0.0;
    if ($reference !== 'TIDAK_TERDETEKSI') {
        $systemAmountStatement->bind_param('isssss', $outletId, $transactionType, $reference, $transactionType, $reference, $reference);
        $systemAmountStatement->execute();
        $systemResult = $systemAmountStatement->get_result()->fetch_assoc();
        $systemAmount = (float)($systemResult['system_amount'] ?? 0);
    }
    $difference = $bankAmount - $systemAmount;
    $status = $reference === 'TIDAK_TERDETEKSI'
        ? 'REFERENCE_NOT_FOUND'
        : ($systemAmount == 0.0 ? 'NOT_FOUND' : (abs($difference) < 0.01 ? 'MATCHED' : 'MISMATCH'));
    $item = [
        'so_fhr_ref' => $reference === 'TIDAK_TERDETEKSI' ? null : $reference,
        'transaction_type' => $transactionType,
        'transaction_label' => $transactionType === 'CR' ? 'Refund' : 'Pembelian',
        'bank_amount' => $bankAmount,
        'system_amount' => $systemAmount,
        'difference' => $difference,
        'status' => $status,
    ];
    $reconciliationBySo[$key] = $item;
    $reconciliation[] = $item;
}
$systemAmountStatement->close();

$statement = $db->prepare("INSERT IGNORE INTO bca_bank_transaction_import
    (outlet_id, source_filename, file_hash, source_row_number, account_number, account_name, period_start, period_end,
     transaction_date, description, branch_code, amount, transaction_type, balance, raw_amount, raw_balance,
     raw_row_json, matched_category_id, transaction_hash, created_by, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$refreshExistingTransaction = $db->prepare("UPDATE bca_bank_transaction_import
    SET source_filename = ?, file_hash = ?, source_row_number = ?, period_start = ?, period_end = ?, created_by = ?, created_at = ?
    WHERE transaction_hash = ?");
$updateReconciliation = $db->prepare("UPDATE bca_bank_transaction_import
    SET is_so_fhr = 1, so_fhr_ref = ?, system_amount = ?, amount_difference = ?, reconciliation_status = ?
    WHERE transaction_hash = ?");
$existingTransactionStatement = $db->prepare("SELECT transaction_hash, description, matched_category_id, manual_excluded
    FROM bca_bank_transaction_import
    WHERE outlet_id = ?
      AND account_number <=> ?
      AND transaction_date = ?
      AND amount = ?
      AND transaction_type = ?
      AND balance <=> ?
    ORDER BY manual_excluded DESC, id ASC LIMIT 1");
$insertCashFlowStatement = $db->prepare("INSERT INTO cash_flow_daily
    (header_id, cash_date, outlet_id, category_id, payment_id, ref_no, sub_amount, tax, service_charge, amount, remarks, created_by, created_date, last_modified_by, last_modified_date, unpaid, is_bca_mutation, bca_transaction_hash)
    VALUES (0, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, ?, ?, ?, ?, 0, 1, ?)");
if (!$statement || !$updateReconciliation || !$refreshExistingTransaction || !$existingTransactionStatement || !$insertCashFlowStatement) {
    bca_response(500, ['success' => 0, 'error' => 'CASH_FLOW_PREPARE_FAILED', 'message' => $db->error]);
}

foreach ($rawRows as $rawRow) {
    $matchedCategoryId = $rawRow['category'] ? (int)$rawRow['category']['id'] : 0;
    $rowNo = (int)$rawRow['row_number'];
    $transactionDate = $rawRow['transaction_date'];
    $description = $rawRow['description'];
    $branchCode = $rawRow['branch_code'];
    $amount = (float)$rawRow['amount'];
    $transactionType = $rawRow['transaction_type'];
    $balance = (float)$rawRow['balance'];
    $rawAmount = $rawRow['raw_amount'];
    $rawBalance = $rawRow['raw_balance'];
    $rawRowJson = $rawRow['raw_row_json'];

    // Branch codes in BCA exports can change between overlapping statements
    // (for example 0000 vs 0998) without representing a new transaction.
    // Keep the branch in the stored row, but exclude it from the identity hash.
    // BCA statements can spell the same bank transaction differently across
    // overlapping exports. The account/date/amount/type/balance tuple is the
    // stable identity; description and filename are presentation metadata.
    $stableHash = ss_bca_transaction_hash(
        $outletId,
        $accountNumber,
        $transactionDate,
        $amount,
        $transactionType,
        $balance
    );

    // Retain the stored identity of legacy imports and keep their manual flags.
    $existingTransactionStatement->bind_param(
        'issdsd',
        $outletId,
        $accountNumber,
        $transactionDate,
        $amount,
        $transactionType,
        $balance
    );
    if (!$existingTransactionStatement->execute()) bca_response(500, ['success' => 0, 'message' => 'Identitas mutasi tidak dapat diperiksa.']);
    $candidate = $existingTransactionStatement->get_result()->fetch_assoc();
    $transactionHash = $candidate['transaction_hash'] ?? $stableHash;
    $manualExcluded = (int)($candidate['manual_excluded'] ?? 0);
    $stagingCategoryId = (int)($candidate['matched_category_id'] ?? 0);
    if ($stagingCategoryId > 0) $matchedCategoryId = $stagingCategoryId;
    $categoryId = $matchedCategoryId ?: ($transactionType === 'DB' ? $defaultExpenseCategoryId : 0);
    $rawRow['transaction_hash'] = $transactionHash;

    $statement->bind_param(
        'ississsssssdsdsssisss',
        $outletId,
        $filename,
        $fileHash,
        $rowNo,
        $accountNumber,
        $accountName,
        $periodStart,
        $periodEnd,
        $transactionDate,
        $description,
        $branchCode,
        $amount,
        $transactionType,
        $balance,
        $rawAmount,
        $rawBalance,
        $rawRowJson,
        $categoryId,
        $transactionHash,
        $user,
        $now
    );
    if (!$statement->execute()) {
        bca_response(500, ['success' => 0, 'error' => 'IMPORT_FAILED', 'message' => $statement->error]);
    }
    $isNewTransaction = $statement->affected_rows > 0;
    if ($isNewTransaction) {
        $inserted++;
    } else {
        // Overlapping BCA statements can contain the same transaction.
        // Keep the staging row id, but make its source metadata reflect the latest upload.
        $refreshExistingTransaction->bind_param(
            'ssisssss',
            $filename,
            $fileHash,
            $rowNo,
            $periodStart,
            $periodEnd,
            $user,
            $now,
            $transactionHash
        );
        $refreshExistingTransaction->execute();
        $existing++;
    }

    if ($rawRow['is_so_fhr']) {
        $soFhrSkipped++;
        $referenceKey = ($rawRow['transaction_type'] === 'CR' ? 'CR' : 'DB') . '|' . ($rawRow['so_fhr_ref'] ?: 'TIDAK_TERDETEKSI');
        $matchedReconciliation = $reconciliationBySo[$referenceKey];
        $reconciliationReference = $rawRow['so_fhr_ref'];
        $reconciliationSystemAmount = (float)$matchedReconciliation['system_amount'];
        $reconciliationDifference = (float)$matchedReconciliation['difference'];
        $reconciliationStatus = $matchedReconciliation['status'];
        $updateReconciliation->bind_param(
            'sddss',
            $reconciliationReference,
            $reconciliationSystemAmount,
            $reconciliationDifference,
            $reconciliationStatus,
            $transactionHash
        );
        $updateReconciliation->execute();
    }

    if ($transactionType === 'DB') {
        $debitRows++;
        if ($rawRow['is_so_fhr'] || $manualExcluded) continue;
        try {
            $cashId = ss_bca_existing_cash_flow_id($db, $outletId, $transactionHash, $stableHash, $transactionDate, $candidate['description'] ?? $description, $amount);
        } catch (Throwable $error) {
            error_log('BCA cash flow lookup: ' . $error->getMessage());
            bca_response(500, ['success' => 0, 'message' => 'Transaksi Income/Expense yang sudah tercatat tidak dapat diperiksa.']);
        }
        if ($cashId > 0) {
            if ($autoSaveIncomeExpense) $autoSavedExisting++;
            continue;
        }
        $expenses[] = bca_build_expense_payload($rawRow, $categoryId, $paymentId, $outletId, $filename);
        if (!$matchedCategoryId) $unmatched++;
        $cashFlowRow = bca_build_cash_flow_payload($rawRow, $categoryId, $paymentId, $outletId, $filename);
        $cashFlowRows[] = $cashFlowRow;

        if ($autoSaveIncomeExpense) {
            $createdDate = gmdate('Y-m-d');
            $insertCashFlowStatement->bind_param('siiisdssssss', $transactionDate, $outletId, $categoryId, $paymentId, $description, $amount, $cashFlowRow['remarks'], $user, $createdDate, $user, $createdDate, $transactionHash);
            if (!$insertCashFlowStatement->execute()) {
                bca_response(500, ['success' => 0, 'error' => 'CASH_FLOW_INSERT_FAILED', 'message' => $insertCashFlowStatement->error]);
            }
            $autoSavedInserted++;
        }
    }
}
$statement->close();
$updateReconciliation->close();
$existingTransactionStatement->close();
$refreshExistingTransaction->close();
$insertCashFlowStatement->close();
if (!$db->commit()) bca_response(500, ['success' => 0, 'message' => 'Import mutasi gagal disimpan.']);
ss_bca_cash_flow_unlock($db, $outletId);

bca_response(200, [
    'success' => 1,
    'message' => strtoupper($extension) . ' BCA berhasil dibaca.',
    'summary' => [
        'total_rows' => count($rawRows),
        'debit_rows' => $debitRows,
        'credit_rows' => count($rawRows) - $debitRows,
        'expense_rows' => count($expenses),
        'income_expense_rows' => count($cashFlowRows),
        'auto_saved_inserted' => $autoSavedInserted,
        'auto_saved_existing' => $autoSavedExisting,
        'so_fhr_skipped' => $soFhrSkipped,
        'staging_inserted' => $inserted,
        'staging_existing' => $existing,
        'category_unmatched' => $unmatched,
    ],
    'account' => [
        'number' => $accountNumber,
        'name' => $accountName,
        'period_start' => $periodStart,
        'period_end' => $periodEnd,
    ],
    'expenses' => $expenses,
    'cash_flow_rows' => $cashFlowRows,
    'reconciliation' => $reconciliation,
]);
