<?php
include_once("inc.func.php");

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set("display_errors", "0");
ini_set('max_execution_time', 120);
error_reporting(E_ALL);

include_once 'object/database.php';

function mf_json_out($arr) {
    echo json_encode($arr, JSON_NUMERIC_CHECK);
    exit;
}

function mf_json_err($code, $message, $http = 400) {
    http_response_code($http);
    mf_json_out(['success' => 0, 'error' => $code, 'message' => $message]);
}

function mf_require_login() {
    if (!isset($_SESSION['login'])) {
        mf_json_err('UNAUTHORIZED', 'Unauthorized', 401);
    }
}

function mf_require_finance_access() {
    mf_require_login();
    $roleId = strval($_SESSION['login']['role_id'] ?? '');
    if ($roleId !== '1' && $roleId !== '5') {
        mf_json_err('FORBIDDEN', 'Finance access only', 403);
    }
}

function mf_ensure_table($db) {
    $sql = "CREATE TABLE IF NOT EXISTS management_fee_invoice (
        id INT NOT NULL AUTO_INCREMENT,
        invoice_no VARCHAR(64) NOT NULL,
        outlet_id INT NOT NULL,
        cash_id BIGINT UNSIGNED NOT NULL,
        invoice_date DATE NOT NULL,
        period VARCHAR(7) NOT NULL,
        ref_no VARCHAR(255) DEFAULT NULL,
        basis_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        percentage DECIMAL(10,4) NOT NULL DEFAULT 0,
        amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'UNPAID',
        paid_at DATETIME DEFAULT NULL,
        paid_by VARCHAR(100) DEFAULT NULL,
        paid_ref VARCHAR(255) DEFAULT NULL,
        created_by VARCHAR(100) DEFAULT NULL,
        created_at DATETIME DEFAULT NULL,
        updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_management_fee_cash (cash_id),
        UNIQUE KEY uq_management_fee_invoice_no (invoice_no),
        KEY idx_management_fee_outlet_period (outlet_id, period),
        KEY idx_management_fee_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    return $db->query($sql);
}

function mf_extract_percentage($row) {
    $source = (string)($row['ref_no'] ?? '') . ' ' . (string)($row['remarks'] ?? '');
    if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*%/', $source, $m)) {
        return floatval($m[1]);
    }
    return 0.0;
}

function mf_compute_monthly_basis($db, $outletId, $date) {
    $outletId = intval($outletId);
    $periodEsc = $db->real_escape_string(substr((string)$date, 0, 7));
    $sql = "SELECT
            COALESCE(SUM(CASE WHEN cat.type = 'INCOME' AND cat.category_id <> 8 AND COALESCE(cfd.exclude_from_cashflow_profit,0)=0 THEN
                CASE
                    WHEN COALESCE(cfd.sub_amount,0) > 0 THEN COALESCE(cfd.sub_amount,0) + COALESCE(cfd.tax,0) + COALESCE(cfd.service_charge,0)
                    ELSE COALESCE(cfd.amount,0)
                END
            ELSE 0 END), 0) as gross_omzet,
            COALESCE(SUM(CASE WHEN cat.type = 'INCOME' AND cat.category_id <> 8 AND COALESCE(cfd.exclude_from_cashflow_profit,0)=0 THEN cfd.tax ELSE 0 END), 0) as pb1,
            COALESCE(SUM(CASE WHEN cat.type = 'INCOME' AND cat.category_id <> 8 AND COALESCE(cfd.exclude_from_cashflow_profit,0)=0 THEN cfd.service_charge ELSE 0 END), 0) as sc,
            COALESCE(SUM(CASE WHEN cat.type = 'INCOME' AND cat.category_id <> 8 AND COALESCE(cfd.exclude_from_cashflow_profit,0)=0 THEN
                GREATEST(
                    CASE
                        WHEN COALESCE(cfd.sub_amount,0) > 0 THEN COALESCE(cfd.sub_amount,0) + COALESCE(cfd.tax,0) + COALESCE(cfd.service_charge,0)
                        ELSE COALESCE(cfd.amount,0)
                    END - COALESCE(cfd.amount,0),
                    0
                )
            ELSE 0 END), 0) as discount,
            COALESCE(SUM(CASE WHEN cat.type = 'EXPENSE'
                AND (COALESCE(cat.is_fee,0)=1 OR cfd.remarks = 'fee auto calculated')
                AND COALESCE(cfd.exclude_from_cashflow_profit,0)=0 THEN cfd.amount ELSE 0 END), 0) as fee_total
        FROM cash_flow_daily_adjusted cfd
        JOIN category cat ON cat.category_id = cfd.category_id
        WHERE cfd.outlet_id = $outletId
          AND cfd.cash_date LIKE '$periodEsc%'";
    $res = $db->query($sql);
    if (!$res || $res->num_rows === 0) return 0.0;
    $row = $res->fetch_assoc();
    return floatval($row['gross_omzet'] ?? 0)
        - floatval($row['discount'] ?? 0)
        - floatval($row['pb1'] ?? 0)
        - floatval($row['sc'] ?? 0)
        - floatval($row['fee_total'] ?? 0);
}

function mf_upsert_invoice_from_cash($db, $cashId, $userId) {
    $cashId = intval($cashId);
    if ($cashId <= 0) mf_json_err('INVALID_CASH_ID', 'Transaksi management fee tidak valid.');
    $res = $db->query("SELECT cfd.*, o.name as outlet_name
        FROM cash_flow_daily_adjusted cfd
        JOIN outlet o ON o.id = cfd.outlet_id
        JOIN category cat ON cat.category_id = cfd.category_id
        WHERE cfd.cash_id = $cashId
          AND cat.type = 'EXPENSE'
          AND UPPER(TRIM(cat.category_name)) = 'MANAGEMENT FEE'
        LIMIT 1");
    if (!$res || $res->num_rows === 0) {
        mf_json_err('NOT_FOUND', 'Transaksi MANAGEMENT FEE adjusted tidak ditemukan.');
    }
    $row = $res->fetch_assoc();
    $outletId = intval($row['outlet_id']);
    $date = (string)$row['cash_date'];
    $period = substr($date, 0, 7);
    $invoiceNo = sprintf('MGMT-%04d-%s-%d', $outletId, str_replace('-', '', $date), $cashId);
    $basis = mf_compute_monthly_basis($db, $outletId, $date);
    $percentage = mf_extract_percentage($row);
    $amount = floatval($row['amount'] ?? 0);
    $refNo = $db->real_escape_string((string)($row['ref_no'] ?? 'Management Fee'));
    $userEsc = $db->real_escape_string((string)$userId);
    $invoiceEsc = $db->real_escape_string($invoiceNo);
    $dateEsc = $db->real_escape_string($date);
    $periodEsc = $db->real_escape_string($period);

    $existingInvoiceId = 0;
    $existingRes = $db->query("SELECT id
        FROM management_fee_invoice
        WHERE cash_id = $cashId
           OR (outlet_id = $outletId AND period = '$periodEsc')
        ORDER BY CASE WHEN cash_id = $cashId THEN 0 ELSE 1 END, id ASC
        LIMIT 1");
    if ($existingRes && $existingRes->num_rows > 0) {
        $existingInvoiceId = intval($existingRes->fetch_assoc()['id'] ?? 0);
    }

    if ($existingInvoiceId > 0) {
        $db->query("DELETE FROM management_fee_invoice
            WHERE outlet_id = $outletId
              AND period = '$periodEsc'
              AND id <> $existingInvoiceId
              AND status <> 'PAID'");
        $db->query("UPDATE management_fee_invoice
            SET invoice_no = '$invoiceEsc',
                cash_id = $cashId,
                invoice_date = '$dateEsc',
                ref_no = '$refNo',
                basis_amount = $basis,
                percentage = $percentage,
                amount = $amount,
                status = IF(status='PAID', 'PAID', 'UNPAID'),
                updated_at = NOW()
            WHERE id = $existingInvoiceId");
    } else {
        $db->query("INSERT INTO management_fee_invoice
            (invoice_no, outlet_id, cash_id, invoice_date, period, ref_no, basis_amount, percentage, amount, status, created_by, created_at, updated_at)
            VALUES('$invoiceEsc', $outletId, $cashId, '$dateEsc', '$periodEsc', '$refNo', $basis, $percentage, $amount, 'UNPAID', '$userEsc', NOW(), NOW())");
    }

    if ($db->error) mf_json_err('DB_ERROR', $db->error, 500);
    return ['success' => 1, 'invoice_no' => $invoiceNo, 'cash_id' => $cashId];
}

mf_require_login();

$action = proses_input('get', 'f');
$database = new Database();
$db = $database->getConnection();
if (!$db) mf_json_err('DB_CONNECTION_FAILED', 'DB connection failed', 500);
mf_ensure_table($db);

if ($action === 'create') {
    mf_require_finance_access();
    $payload = json_decode(file_get_contents('php://input'));
    $cashId = ($payload && isset($payload->cash_id)) ? $payload->cash_id : proses_input('get', 'cash_id');
    $result = mf_upsert_invoice_from_cash($db, $cashId, $_SESSION['login']['id'] ?? 'system');
    $db->close();
    mf_json_out($result);
}

if ($action === 'list') {
    mf_require_finance_access();
    $outletId = intval(proses_input('get', 'outlet'));
    $period = trim((string)proses_input('get', 'period'));
    $status = strtoupper(trim((string)proses_input('get', 'status')));
    $where = "1=1";
    if ($outletId > 0) $where .= " AND mfi.outlet_id = $outletId";
    if ($period !== '' && preg_match('/^\d{4}-\d{2}$/', $period)) {
        $periodEsc = $db->real_escape_string($period);
        $where .= " AND mfi.period = '$periodEsc'";
    }
    if ($status === 'PAID' || $status === 'UNPAID') {
        $statusEsc = $db->real_escape_string($status);
        $where .= " AND mfi.status = '$statusEsc'";
    }
    $sql = "SELECT mfi.*, o.name as outlet_name
        FROM management_fee_invoice mfi
        JOIN outlet o ON o.id = mfi.outlet_id
        WHERE $where
        ORDER BY mfi.invoice_date DESC, mfi.id DESC
        LIMIT 500";
    $res = $db->query($sql);
    $records = [];
    while ($res && $row = $res->fetch_assoc()) $records[] = $row;
    $db->close();
    mf_json_out(['success' => 1, 'records' => $records]);
}

if ($action === 'markPaid') {
    mf_require_finance_access();
    $id = intval(proses_input('get', 'id'));
    $paidRef = trim((string)proses_input('get', 'paid_ref'));
    if ($id <= 0) mf_json_err('INVALID_ID', 'Invoice tidak valid.');
    $paidRefEsc = $db->real_escape_string($paidRef);
    $userEsc = $db->real_escape_string((string)($_SESSION['login']['id'] ?? 'system'));
    $db->query("UPDATE management_fee_invoice
        SET status = 'PAID',
            paid_at = NOW(),
            paid_by = '$userEsc',
            paid_ref = " . ($paidRefEsc !== '' ? "'$paidRefEsc'" : "NULL") . ",
            updated_at = NOW()
        WHERE id = $id");
    $db->close();
    mf_json_out(['success' => 1]);
}

$db->close();
mf_json_err('UNKNOWN_ACTION', 'Unknown action');
?>
