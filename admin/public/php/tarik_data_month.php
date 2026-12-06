<?php
include_once("inc.func.php");

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/franchisor.php';
include_once 'object/outlet.php';
include_once 'object/report.php';

function json_err($code, $message, $extra = [], $status = 400) {
    http_response_code($status);
    echo json_encode(array_merge([
        'success' => 0,
        'error' => $code,
        'message' => $message,
    ], $extra), JSON_NUMERIC_CHECK);
    exit;
}

if (!isset($_SESSION['login'])) {
    json_err('UNAUTHORIZED', 'Silakan login terlebih dahulu.', [], 401);
}
if ((string)($_SESSION['login']['role_id'] ?? '') !== '1') {
    json_err('FORBIDDEN', 'Hanya admin yang dapat refresh laporan harian satu bulan.', [], 403);
}

$outletId = intval(proses_input('get', 'outlet'));
$monthParam = trim((string)proses_input('get', 'month')); // YYYY-MM

if ($outletId <= 0) json_err('INVALID_OUTLET', 'Outlet invalid.');
if ($monthParam === '' || !preg_match('/^(\d{4})-(\d{2})$/', $monthParam, $m)) {
    json_err('INVALID_MONTH', 'Month invalid (expected YYYY-MM).');
}
$year = intval($m[1]);
$mo = intval($m[2]);
if ($mo < 1 || $mo > 12) json_err('INVALID_MONTH', 'Month invalid (01..12).');

$database = new Database();
$db = $database->getConnection(); // rollrock_admin
$db_f = $database->getFranchiseConnection(); // rollrock_franchisor (cross-db access used)
if (!$db || !$db_f) json_err('DB_CONNECTION_FAILED', 'DB connection failed.');

$outlet = new Outlet($db);
$report = new Report($db);
$fr = new Franchisor($db_f);

// Resolve sync_id for franchisee outlet (ref_id in rollrock_franchisee.outlet)
$syncRes = $outlet->getSyncId($outletId);
$syncId = null;
if ($syncRes && $syncRes->num_rows > 0) {
    $syncId = intval($syncRes->fetch_assoc()['sync_id'] ?? 0);
}
if (!$syncId) json_err('OUTLET_SYNC_ID_MISSING', 'Outlet sync_id kosong.');

// Date range for month
$firstDay = sprintf('%04d-%02d-01', $year, $mo);
$lastDay = date('Y-m-t', strtotime($firstDay)); // last day of month

// Fee list for this outlet
$feeList = [];
$feeRes = $report->readFee($outletId);
if ($feeRes) {
    while ($r = $feeRes->fetch_assoc()) {
        $feeList[] = $r;
    }
}

$stats = [
    'outlet_id' => $outletId,
    'sync_id' => $syncId,
    'month' => $monthParam,
    'days' => 0,
    'headers_created' => 0,
    'income_rows_inserted' => 0,
    'fee_rows_inserted' => 0,
    'income_rows_deleted' => 0,
    'fee_rows_deleted' => 0,
];
$days = [];

// Iterate day by day
$cur = $firstDay;
while (strtotime($cur) <= strtotime($lastDay)) {
    $stats['days']++;

    // Ensure header exists for this date
    $headerId = null;
    $hRes = $report->checkTodayHeader($outletId, $cur);
    if ($hRes && $hRes->num_rows > 0) {
        $headerId = intval($hRes->fetch_assoc()['header_id']);
    } else {
        $headerId = $report->insertHeader($outletId, $cur, 'system', 0, 0);
        if ($headerId) $stats['headers_created']++;
    }

    if (!$headerId) {
        $days[] = ['date' => $cur, 'success' => 0, 'error' => 'HEADER_CREATE_FAILED'];
        $cur = date('Y-m-d', strtotime($cur . ' +1 day'));
        continue;
    }

    // Delete existing income rows (category_id=1) for this header/date, and auto fee rows
    $delIncome = $db->query("DELETE FROM cash_flow_daily WHERE header_id = $headerId AND outlet_id = $outletId AND cash_date = '$cur' AND category_id = 1");
    if ($delIncome) $stats['income_rows_deleted'] += $db->affected_rows;
    $delFee = $db->query("DELETE FROM cash_flow_daily WHERE header_id = $headerId AND outlet_id = $outletId AND cash_date = '$cur' AND remarks = 'fee auto calculated'");
    if ($delFee) $stats['fee_rows_deleted'] += $db->affected_rows;

    // Pull POS sales for this day (completed only)
    $salesRes = $fr->getSalesData($syncId, $cur);
    $salesCount = 0;
    $incomeTotal = 0.0;
    $grossOmzetTotal = 0.0;
    $discountTotal = 0.0;
    $pb1Total = 0.0;
    $scTotal = 0.0;

    // Summary per payment_id to compute fee
    $paymentSums = []; // payment_id => sum(amount)

    if ($salesRes) {
        while ($s = $salesRes->fetch_assoc()) {
            $salesCount++;
            $value = new stdClass();
            $value->ref_no = $s['code'];
            $value->category_id = 1;
            $value->payment_id = intval($s['sync_id'] ?? 1);
            $value->sub_amount = floatval($s['amount'] ?? 0);
            $value->discount = floatval($s['discount'] ?? 0);
            $value->tax = floatval($s['tax'] ?? 0);
            $value->service_charge = floatval($s['sc'] ?? 0);
            $value->amount = floatval($s['total_bill'] ?? 0);
            $value->remarks = '';
            $value->type = 'INCOME';
            $value->unpaid = 0;

            $incomeTotal += $value->amount;
            $grossOmzetTotal += $value->sub_amount + $value->tax + $value->service_charge;
            $discountTotal += $value->discount;
            $pb1Total += $value->tax;
            $scTotal += $value->service_charge;

            $pid = (string)$value->payment_id;
            if (!isset($paymentSums[$pid])) $paymentSums[$pid] = 0.0;
            $paymentSums[$pid] += $value->amount;

            $ok = $report->insertData($headerId, $value, $outletId, $cur, 'system');
            if ($ok) $stats['income_rows_inserted']++;
        }
    }

    // Insert fee auto calculated rows (EXPENSE) based on fee rules per payment method
    $feeTotal = 0.0;
    $feeRowCount = 0;
    foreach ($feeList as $fee) {
        $paymentId = intval($fee['payment_id'] ?? 0);
        $percentage = floatval($fee['percentage'] ?? 0);
        $taxMode = intval($fee['tax'] ?? 0);
        $categoryId = intval($fee['category_id'] ?? 0);
        $catName = (string)($fee['name'] ?? '');

        if ($paymentId <= 0 || $categoryId <= 0 || $percentage <= 0) continue;
        $sum = floatval($paymentSums[(string)$paymentId] ?? 0);
        if (abs($sum) < 0.00001) continue;

        if ($taxMode == 1) {
            $percentageVal = (($sum / 110) * $percentage);
        } else if ($taxMode == 2) {
            $percentageVal = (($sum / 110) * ($percentage + 10));
        } else {
            $percentageVal = ($sum * $percentage) / 100;
        }
        if (abs($percentageVal) < 0.00001) continue;

        $fv = new stdClass();
        $fv->ref_no = $catName . " - " . $cur;
        $fv->category_id = $categoryId;
        $fv->payment_id = $paymentId;
        $fv->sub_amount = 0;
        $fv->tax = 0;
        $fv->service_charge = 0;
        $fv->amount = $percentageVal;
        $fv->remarks = 'fee auto calculated';
        $fv->type = 'EXPENSE';
        $fv->unpaid = 0;

        $ok = $report->insertData($headerId, $fv, $outletId, $cur, 'system');
        if ($ok) {
            $stats['fee_rows_inserted']++;
            $feeRowCount++;
            $feeTotal += $percentageVal;
        }
    }

    $days[] = [
        'date' => $cur,
        'header_id' => $headerId,
        'sales_count' => $salesCount,
        'gross_omzet' => $grossOmzetTotal,
        'discount' => $discountTotal,
        'total_collected' => $incomeTotal,
        'pb1' => $pb1Total,
        'service_charge' => $scTotal,
        'fee_total' => $feeTotal,
        'fee_rows' => $feeRowCount,
        'success' => 1,
    ];

    $cur = date('Y-m-d', strtotime($cur . ' +1 day'));
}

echo json_encode([
    'success' => 1,
    'stats' => $stats,
    'days' => $days,
], JSON_NUMERIC_CHECK);

$db_f->close();
$db->close();
