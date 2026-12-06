<?php
include_once('inc.func.php');

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=UTF-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);
include_once 'object/database.php';
require_once __DIR__ . '/lib/bca_cash_flow.php';

function bca_sync_response($status, $payload)
{
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

$outletId = isset($_REQUEST['outlet']) ? (int)$_REQUEST['outlet'] : 0;
$period = trim((string)($_REQUEST['period'] ?? ''));
$user = trim((string)($_REQUEST['user'] ?? ''));
if ($outletId <= 0) bca_sync_response(400, ['success' => 0, 'message' => 'Outlet wajib dipilih.']);

$database = new Database();
$db = $database->getConnection();
if (!$db) bca_sync_response(500, ['success' => 0, 'message' => 'Koneksi database gagal.']);
if (!ss_bca_cash_flow_lock($db, $outletId)) {
    bca_sync_response(409, ['success' => 0, 'message' => 'Mutasi outlet ini sedang diproses. Silakan coba lagi.']);
}

$mutationColumn = $db->query("SHOW COLUMNS FROM cash_flow_daily LIKE 'is_bca_mutation'");
if (!$mutationColumn || $mutationColumn->num_rows === 0) {
    if (!$db->query("ALTER TABLE cash_flow_daily ADD COLUMN is_bca_mutation TINYINT(1) NOT NULL DEFAULT 0 AFTER unpaid")) {
        bca_sync_response(500, ['success' => 0, 'message' => 'Flag sumber mutasi tidak dapat disiapkan.']);
    }
}
$hashColumn = $db->query("SHOW COLUMNS FROM cash_flow_daily LIKE 'bca_transaction_hash'");
if (!$hashColumn || $hashColumn->num_rows === 0) {
    if (!$db->query("ALTER TABLE cash_flow_daily ADD COLUMN bca_transaction_hash CHAR(64) DEFAULT NULL AFTER is_bca_mutation")) {
        bca_sync_response(500, ['success' => 0, 'message' => 'Identitas mutasi tidak dapat disiapkan.']);
    }
}
$hashIndex = $db->query("SHOW INDEX FROM cash_flow_daily WHERE Key_name = 'idx_cash_flow_bca_hash'");
if (!$hashIndex || $hashIndex->num_rows === 0) {
    if (!$db->query("ALTER TABLE cash_flow_daily ADD KEY idx_cash_flow_bca_hash (outlet_id, bca_transaction_hash)")) {
        bca_sync_response(500, ['success' => 0, 'message' => 'Index identitas mutasi tidak dapat disiapkan.']);
    }
}

$monthFilter = '';
if (preg_match('/^\d{4}-\d{2}$/', $period)) {
    $periodEsc = $db->real_escape_string($period);
    $monthFilter = " AND bti.transaction_date LIKE '{$periodEsc}-%'";
}
$categoryResult = $db->query("SELECT category_id FROM category WHERE category_id = 2 AND UPPER(category_name) = 'OPERASIONAL' AND type = 'EXPENSE' LIMIT 1");
if (!$categoryResult || $categoryResult->num_rows === 0) {
    bca_sync_response(500, ['success' => 0, 'message' => 'Kategori OPERASIONAL (ID 2) belum tersedia.']);
}

$paymentId = 1;
$paymentResult = $db->query("SELECT payment_id FROM payment WHERE active = 1 AND UPPER(payment_name) LIKE '%BCA%' ORDER BY (UPPER(payment_name) = 'DEBIT BCA') DESC, payment_id ASC LIMIT 1");
if ($paymentResult && $paymentResult->num_rows > 0) $paymentId = (int)$paymentResult->fetch_assoc()['payment_id'];

if (!$db->begin_transaction()) bca_sync_response(500, ['success' => 0, 'message' => 'Sinkronisasi mutasi tidak dapat dimulai.']);

$sql = "SELECT bti.source_filename, bti.account_number, bti.transaction_date, bti.description,
               bti.amount, bti.transaction_type, bti.balance, bti.transaction_hash,
               COALESCE(NULLIF(bti.matched_category_id, 0), 2) AS category_id
        FROM bca_bank_transaction_import bti
        WHERE bti.outlet_id = {$outletId}
          AND bti.transaction_type = 'DB'
          AND bti.manual_excluded = 0
          AND COALESCE(bti.is_so_fhr, 0) = 0
          AND UPPER(bti.description) NOT LIKE '%SO-FHR%'
          AND NOT EXISTS (
              SELECT 1 FROM bca_statement_closing closing
              WHERE closing.outlet_id = bti.outlet_id
                AND closing.period_month = LEFT(bti.transaction_date, 7)
          )
          AND NOT EXISTS (
              SELECT 1 FROM bca_bank_transaction_import older
              WHERE older.outlet_id = bti.outlet_id
                AND older.account_number <=> bti.account_number
                AND older.transaction_date = bti.transaction_date
                AND older.transaction_type = bti.transaction_type
                AND older.amount = bti.amount
                AND older.balance <=> bti.balance
                AND (older.manual_excluded = 1 OR older.id < bti.id)
          )
          {$monthFilter}
        ORDER BY bti.transaction_date ASC, bti.id ASC";
$rows = $db->query($sql);
if (!$rows) bca_sync_response(500, ['success' => 0, 'message' => $db->error]);

$insert = $db->prepare("INSERT INTO cash_flow_daily
    (header_id, cash_date, outlet_id, category_id, payment_id, ref_no, sub_amount, tax, service_charge, amount, remarks, created_by, created_date, last_modified_by, last_modified_date, unpaid, is_bca_mutation, bca_transaction_hash)
    VALUES (0, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, ?, ?, ?, ?, 0, 1, ?)");
if (!$insert) bca_sync_response(500, ['success' => 0, 'message' => $db->error]);

$inserted = 0;
$skipped = 0;
$createdDate = date('Y-m-d');
while ($row = $rows->fetch_assoc()) {
    $date = (string)$row['transaction_date'];
    $amount = (float)$row['amount'];
    $description = (string)$row['description'];
    $filename = (string)$row['source_filename'];
    $categoryId = (int)$row['category_id'];
    $transactionHash = $row['transaction_hash'];
    $stableHash = ss_bca_transaction_hash($outletId, $row['account_number'], $date, $amount, $row['transaction_type'], $row['balance']);
    try {
        $cashId = ss_bca_existing_cash_flow_id($db, $outletId, $transactionHash, $stableHash, $date, $description, $amount);
    } catch (Throwable $error) {
        error_log('BCA cash flow sync: ' . $error->getMessage());
        bca_sync_response(500, ['success' => 0, 'message' => 'Transaksi Income/Expense yang sudah tercatat tidak dapat diperiksa.']);
    }
    if ($cashId > 0) {
        $skipped++;
        continue;
    }
    $remarks = 'Import BCA - ' . $filename;
    $insert->bind_param('siiisdssssss', $date, $outletId, $categoryId, $paymentId, $description, $amount, $remarks, $user, $createdDate, $user, $createdDate, $transactionHash);
    if (!$insert->execute()) bca_sync_response(500, ['success' => 0, 'message' => $insert->error]);
    $inserted++;
}
$insert->close();
if (!$db->commit()) bca_sync_response(500, ['success' => 0, 'message' => 'Sinkronisasi mutasi gagal disimpan.']);
ss_bca_cash_flow_unlock($db, $outletId);
bca_sync_response(200, ['success' => 1, 'inserted' => $inserted, 'skipped' => $skipped]);
