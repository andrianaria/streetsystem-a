<?php
include_once('inc.func.php');
include_once 'object/database.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
ini_set('display_errors', '0');
error_reporting(E_ALL);

function so_reconciliation_response($status, $payload)
{
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

function so_reconciliation_extract_reference($description)
{
    if (!preg_match('/SO-FHR\s*\/?\s*(20\d{2})\s*\/?\s*(XII|XI|IX|VIII|VII|VI|IV|V|III|II|I)\s*\/?\s*(\d{1,4})/i', (string)$description, $match)) {
        return null;
    }
    return 'SO-FHR/' . $match[1] . '/' . strtoupper($match[2]) . '/' . str_pad($match[3], 3, '0', STR_PAD_LEFT);
}

$outletId = isset($_GET['outlet']) ? (int)$_GET['outlet'] : 0;
$month = trim((string)($_GET['month'] ?? ''));
if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $month)) {
    so_reconciliation_response(400, ['success' => 0, 'error' => 'INVALID_FILTER', 'message' => 'Outlet atau periode tidak valid.']);
}

try {
    $database = new Database();
    $db = $database->getConnection();
    $tableResult = $db->query("SHOW TABLES LIKE 'bca_bank_transaction_import'");
    if (!$tableResult || $tableResult->num_rows === 0) {
        so_reconciliation_response(200, ['success' => 1, 'records' => []]);
    }

    $monthLike = $month . '%';
    $statement = $db->prepare("SELECT so_fhr_ref, description, amount, transaction_type
        FROM bca_bank_transaction_import
        WHERE outlet_id = ?
          AND transaction_type IN ('DB', 'CR')
          AND (is_so_fhr = 1 OR UPPER(description) LIKE '%SO-FHR%')
          AND transaction_date LIKE ?
        ORDER BY transaction_date ASC, id ASC");
    $statement->bind_param('is', $outletId, $monthLike);
    $statement->execute();
    $result = $statement->get_result();

    $bankTotals = [];
    while ($row = $result->fetch_assoc()) {
        $reference = trim((string)($row['so_fhr_ref'] ?? ''));
        if ($reference === '') {
            $reference = (string)(so_reconciliation_extract_reference($row['description'] ?? '') ?? '');
        }
        $referenceKey = $reference !== '' ? $reference : 'TIDAK_TERDETEKSI';
        $transactionType = strtoupper((string)($row['transaction_type'] ?? 'DB')) === 'CR' ? 'CR' : 'DB';
        $key = $transactionType . '|' . $referenceKey;
        if (!isset($bankTotals[$key])) {
            $bankTotals[$key] = ['reference' => $referenceKey, 'transaction_type' => $transactionType, 'amount' => 0.0];
        }
        $bankTotals[$key]['amount'] += (float)($row['amount'] ?? 0);
    }

    $systemStatement = $db->prepare("SELECT COALESCE(SUM(ABS(amount)), 0) AS system_amount
        FROM cash_flow_daily
        WHERE outlet_id = ?
          AND ((? = 'CR' AND UPPER(ref_no) LIKE CONCAT('REFUND - ', UPPER(?), '%'))
            OR (? = 'DB' AND (UPPER(ref_no) = UPPER(?) OR UPPER(ref_no) LIKE CONCAT(UPPER(?), ' -%'))))");
    $records = [];
    foreach ($bankTotals as $bankEntry) {
        $reference = $bankEntry['reference'] === 'TIDAK_TERDETEKSI' ? '' : $bankEntry['reference'];
        $transactionType = $bankEntry['transaction_type'];
        $bankAmount = $bankEntry['amount'];
        $systemAmount = 0.0;
        if ($reference !== '') {
            $systemStatement->bind_param('isssss', $outletId, $transactionType, $reference, $transactionType, $reference, $reference);
            $systemStatement->execute();
            $systemRow = $systemStatement->get_result()->fetch_assoc();
            $systemAmount = (float)($systemRow['system_amount'] ?? 0);
        }
        $difference = $bankAmount - $systemAmount;
        $records[] = [
            'so_fhr_ref' => $reference !== '' ? $reference : null,
            'transaction_type' => $transactionType,
            'transaction_label' => $transactionType === 'CR' ? 'Refund' : 'Pembelian',
            'bank_amount' => $bankAmount,
            'system_amount' => $systemAmount,
            'difference' => $difference,
            'status' => $reference === '' ? 'REFERENCE_NOT_FOUND' : ($systemAmount == 0.0 ? 'NOT_FOUND' : (abs($difference) < 0.01 ? 'MATCHED' : 'MISMATCH')),
        ];
    }
    $statement->close();
    $systemStatement->close();
    so_reconciliation_response(200, ['success' => 1, 'records' => $records]);
} catch (Throwable $exception) {
    so_reconciliation_response(500, ['success' => 0, 'error' => 'LOAD_FAILED', 'message' => $exception->getMessage()]);
}
