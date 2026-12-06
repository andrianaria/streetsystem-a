<?php
// Keep API responses parseable even when PHP notices occur elsewhere.
ini_set('display_errors', '0');
error_reporting(E_ALL);
include_once 'inc.func.php';
include_once 'object/database.php';
header('Content-Type: application/json; charset=UTF-8');

function bank_mutations_json($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['login'])) bank_mutations_json(['success' => 0, 'message' => 'UNAUTHORIZED'], 401);
$outletId = (int)($_GET['outlet'] ?? 0);
$month = trim((string)($_GET['month'] ?? date('Y-m')));
if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $month)) {
    bank_mutations_json(['success' => 0, 'message' => 'Outlet atau periode tidak valid.'], 400);
}

$database = new Database();
$db = $database->getConnection();
if (!$db) bank_mutations_json(['success' => 0, 'message' => 'Koneksi database gagal.'], 500);
$table = $db->query("SHOW TABLES LIKE 'bca_bank_transaction_import'");
if (!$table || $table->num_rows === 0) bank_mutations_json(['success' => 1, 'records' => [], 'summary' => ['total' => 0, 'debit' => 0, 'credit' => 0]]);

$start = $month . '-01';
$end = date('Y-m-t', strtotime($start));
$statement = $db->prepare("SELECT bti.id, bti.transaction_date, bti.description, bti.branch_code,
        bti.amount, bti.transaction_type, bti.balance, bti.source_filename,
        bti.matched_category_id, COALESCE(c.category_name, '') AS category_name,
        COALESCE(bti.is_so_fhr, 0) AS is_so_fhr, COALESCE(bti.is_cash_deposit, 0) AS is_cash_deposit,
        COALESCE(bti.manual_reconciled, 0) AS manual_reconciled,
        bti.manual_reconciled_at, bti.reconciliation_status
    FROM bca_bank_transaction_import bti
    LEFT JOIN category c ON c.category_id = bti.matched_category_id
    WHERE bti.outlet_id = ? AND bti.transaction_date BETWEEN ? AND ?
    ORDER BY bti.transaction_date ASC, bti.id ASC");
$statement->bind_param('iss', $outletId, $start, $end);
$statement->execute();
$result = $statement->get_result();
$records = [];
$summary = ['total' => 0, 'debit' => 0, 'credit' => 0];
while ($row = $result->fetch_assoc()) {
    $row['id'] = (int)$row['id'];
    $row['amount'] = (float)$row['amount'];
    $row['balance'] = $row['balance'] === null ? null : (float)$row['balance'];
    $row['is_so_fhr'] = (int)$row['is_so_fhr'];
    $row['is_cash_deposit'] = (int)$row['is_cash_deposit'];
    $row['manual_reconciled'] = (int)$row['manual_reconciled'];
    $records[] = $row;
    $summary['total']++;
    if ($row['transaction_type'] === 'DB') $summary['debit']++; else $summary['credit']++;
}
$statement->close();
$db->close();
bank_mutations_json(['success' => 1, 'period' => ['start' => $start, 'end' => $end], 'records' => $records, 'summary' => $summary]);
