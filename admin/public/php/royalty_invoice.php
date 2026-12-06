<?php
include_once("inc.func.php");

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/report.php';

function json_out($arr) {
    echo json_encode($arr, JSON_NUMERIC_CHECK);
    exit;
}

function json_err($code, $message, $http = 400) {
    http_response_code($http);
    json_out(['success' => 0, 'error' => $code, 'message' => $message]);
}

if (!isset($_SESSION['login'])) json_err('UNAUTHORIZED', 'Unauthorized', 401);

$action = proses_input('get', 'f');
$database = new Database();
$db = $database->getConnection();
if (!$db) json_err('DB_CONNECTION_FAILED', 'DB connection failed', 500);

$t = $db->query("SHOW TABLES LIKE 'royalty_invoice'");
if (!$t || $t->num_rows === 0) {
    $db->close();
    json_err('MISSING_TABLE', 'royalty_invoice table missing. Run migration SQL first.', 500);
}

if ($action === 'markPaid') {
    $outletId = intval(proses_input('get', 'outlet'));
    $month = trim((string)proses_input('get', 'month'));
    $paidRef = trim((string)proses_input('get', 'paid_ref'));
    $discount50 = trim((string)proses_input('get', 'discount50'));
    $discountApplied = ($discount50 === '1' || strtolower($discount50) === 'true');
    if ($outletId <= 0) json_err('INVALID_OUTLET', 'Outlet invalid.');
    if ($month === '' || !preg_match('/^\d{4}-\d{2}$/', $month)) json_err('INVALID_MONTH', 'Month invalid.');

    $userId = (string)($_SESSION['login']['id'] ?? 'system');
    $monthEsc = $db->real_escape_string($month);
    $paidRefEsc = $db->real_escape_string($paidRef);
    $userEsc = $db->real_escape_string($userId);

    // Ensure row exists; if not, create snapshot from current computed royalty row.
    $res = $db->query("SELECT id, status FROM royalty_invoice WHERE outlet_id = $outletId AND month = '$monthEsc' LIMIT 1");
    if (!$res || $res->num_rows === 0) {
        $report = new Report($db);
        $rr = $report->getRoyaltyRow($outletId, $month);
        if (!$rr || $rr->num_rows === 0) {
            $db->close();
            json_err('INVOICE_NOT_FOUND', 'Data royalty tidak ditemukan untuk outlet/bulan ini.', 400);
        }
        $r = $rr->fetch_assoc();
        $gross = floatval($r['gross_omzet'] ?? 0);
        $pb1 = floatval($r['pb1'] ?? 0);
        $sc = floatval($r['service_charge'] ?? 0);
        $fee = floatval($r['commission_fee'] ?? 0);
        $nett = floatval($r['nett_omzet'] ?? 0);
        $target = floatval($r['nett_revenue_target'] ?? 20000000);
        $royaltyBase = floatval($r['royalty'] ?? 0);
        $royaltyDue = $discountApplied ? ($royaltyBase * 0.5) : $royaltyBase;
        if ($royaltyDue <= 0) {
            $db->close();
            json_err('ROYALTY_FREE', 'Royalty FREE (0). Tidak perlu mark paid.', 400);
        }
        $discVal = $discountApplied ? 1 : 0;

        $db->query("INSERT INTO royalty_invoice(outlet_id, month, gross_omzet, pb1, service_charge, commission_fee, nett_omzet, nett_revenue_target, discount50, royalty_base, royalty_due, status)
            VALUES($outletId, '$monthEsc', $gross, $pb1, $sc, $fee, $nett, $target, $discVal, $royaltyBase, $royaltyDue, 'UNPAID')");
    }

    $db->query("UPDATE royalty_invoice
        SET status = 'PAID',
            paid_at = NOW(),
            paid_by = '$userEsc',
            paid_ref = " . ($paidRefEsc !== '' ? "'$paidRefEsc'" : "NULL") . "
        WHERE outlet_id = $outletId AND month = '$monthEsc'");

    $db->close();
    json_out(['success' => 1]);
}

if ($action === 'markUnpaid') {
    if (($_SESSION['login']['role_id'] ?? '') != '1') {
        $db->close();
        json_err('FORBIDDEN', 'Admin only', 403);
    }
    $outletId = intval(proses_input('get', 'outlet'));
    $month = trim((string)proses_input('get', 'month'));
    if ($outletId <= 0) json_err('INVALID_OUTLET', 'Outlet invalid.');
    if ($month === '' || !preg_match('/^\d{4}-\d{2}$/', $month)) json_err('INVALID_MONTH', 'Month invalid.');

    $monthEsc = $db->real_escape_string($month);
    $db->query("UPDATE royalty_invoice
        SET status = 'UNPAID', paid_at = NULL, paid_by = NULL, paid_ref = NULL
        WHERE outlet_id = $outletId AND month = '$monthEsc'");
    $db->close();
    json_out(['success' => 1]);
}

$db->close();
json_err('UNKNOWN_ACTION', 'Unknown action');
