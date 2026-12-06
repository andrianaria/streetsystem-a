<?php

/**
 * Created by PhpStorm.
 * User: user
 * Date: 5/21/2021
 * Time: 12:03 PM
 */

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

$id = '1';
$debug = isset($_GET['debug']) ? (string)$_GET['debug'] : '';
$monthParam = isset($_GET['month']) ? trim((string)$_GET['month']) : '';
$logs = [];

$year = (int)date('Y');
$mo = (int)date('m');

if ($monthParam !== '') {
    if (preg_match('/^(\d{4})-(\d{2})$/', $monthParam, $m)) {
        $year = (int)$m[1];
        $mo = (int)$m[2];
        if ($mo < 1 || $mo > 12) {
            http_response_code(400);
            echo json_encode([
                'success' => 0,
                'error' => 'INVALID_MONTH',
                'message' => 'Invalid month value (must be 01..12).',
            ]);
            exit;
        }
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => 0,
            'error' => 'INVALID_MONTH_FORMAT',
            'message' => 'Invalid month format (expected YYYY-MM).',
        ]);
        exit;
    }
}

$prevMo = $mo - 1;
$prevYear = $year;
if ($prevMo === 0) {
    $prevMo = 12;
    $prevYear = $year - 1;
}

$endYear = $year;
$nextMo = $mo + 1;
if ($mo === 12) {
    $nextMo = 1;
    $endYear = $year + 1;
}

$dtStart = sprintf('%04d-%02d-25', $prevYear, $prevMo);
$dtEnd = sprintf('%04d-%02d-01', $endYear, $nextMo);

$database = new Database();
$db = $database->getConnection();
$db_f = $database->getFranchiseConnection();
$list = [];

if ($db && $db_f) {
    $fr = new Franchisor($db_f);
    $outletDb = new Outlet($db);
    $report = new Report($db);
    $stats = [
        'sales_order' => ['created' => 0, 'skipped' => 0],
        'sales_return' => ['created' => 0, 'skipped' => 0],
        'purchase_order_tanbar' => ['created' => 0, 'skipped' => 0],
    ];
    $result = $fr->getSalesOrder($dtStart, $dtEnd);
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $code = $row['code'];
            if ($id != '0') {
                $syncId = $row['outlet_id'];
            } else {
                $syncId = $id;
            }
            //get outlet id
            $outlet = $outletDb->getBySyncId($syncId);
            if ($outlet->num_rows > 0) {
                while ($row1 = $outlet->fetch_assoc()) {
                    $outletId = $row1['id'];
                }
            }
            if ($debug) $logs[] = $syncId . " vs " . $outletId;
            if ($outletId) {
                //check if certain code already exist
                $data = $report->getByCode($outletId, $code);
                if ($data->num_rows == 0) {
                    //create
                    if ($debug) $logs[] = "Creating data with $code";
                    $value = new stdClass();
                    if ($id == 0) {
                        $value->category_id = 1;
                    } else {
                        $value->category_id = 3;
                    }
                    $value->payment_id = 1;
                    $value->amount = $row['total_bill'];
                    $date = $row['shipping_date'];
                    $value->ref_no = $code;
                    $value->tax = 0;
                    $value->sub_amount = 0;
                    $value->service_charge = 0;
                    $value->remarks = $row['name'];
                    $value->unpaid = 0;
                    $report->insertData(0, $value, $outletId, $date, 'system');
                    $stats['sales_order']['created']++;
                } else {
                    $stats['sales_order']['skipped']++;
                    if ($debug) $logs[] = "Data with $code already exist";
                }
            }
            $outletId = null;
            //array_push($list, $row);
        }
    }

    //get Sales return
    $result = $fr->getSalesReturn($dtStart, $dtEnd);
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $code = $row['code'];
            if ($id != '0') {
                $syncId = $row['outlet_id'];
            } else {
                $syncId = $id;
            }
            //get outlet id
            $outlet = $outletDb->getBySyncId($syncId);
            if ($outlet->num_rows > 0) {
                while ($row1 = $outlet->fetch_assoc()) {
                    $outletId = $row1['id'];
                }
            }
            if ($debug) $logs[] = $syncId . " vs " . $outletId;
            if ($outletId) {
                //check if certain code already exist
                $data = $report->getByCode($outletId, $code);
                if ($data->num_rows == 0) {
                    //create
                    if ($row['total_bill'] < 0) {
                        if ($debug) $logs[] = "Creating data with $code";
                        $value = new stdClass();
                        if ($id == 0) {
                            $value->category_id = 1;
                        } else {
                            $value->category_id = 3;
                        }
                        $value->payment_id = 1;
                        $value->amount = $row['total_bill'];
                        $date = $row['shipping_date'];
                        $value->ref_no = $code;
                        $value->tax = 0;
                        $value->sub_amount = 0;
                        $value->service_charge = 0;
                        $value->remarks = $row['name'];
                        $value->unpaid = 0;
                        $report->insertData(0, $value, $outletId, $date, 'system');
                        $stats['sales_return']['created']++;
                    }
                } else {
                    $stats['sales_return']['skipped']++;
                    if ($debug) $logs[] = "Data with $code already exist";
                }
            }
            $outletId = null;
        }
    }

    $result = $fr->getPurchaseOrderTanbar($dtStart, $dtEnd);
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $code = $row['code'];
            $outletId = 19;
            if ($outletId) {
                //check if certain code already exist
                $data = $report->getByCode($outletId, $code);
                if ($data->num_rows == 0) {
                    //create
                    if ($debug) $logs[] = "Creating data with $code";
                    $value = new stdClass();
                    $value->category_id = 27;
                    $value->payment_id = 1;
                    $value->amount = $row['total_bill'];
                    $date = $row['eta_date'];
                    $value->ref_no = $code;
                    $value->tax = 0;
                    $value->sub_amount = 0;
                    $value->service_charge = 0;
                    $value->remarks = $row['name'];
                    $value->unpaid = 0;
                    $report->insertData(0, $value, $outletId, $date, 'system');
                    $stats['purchase_order_tanbar']['created']++;
                } else {
                    $stats['purchase_order_tanbar']['skipped']++;
                    if ($debug) $logs[] = "Data with $code already exist";
                }
            }
            $outletId = null;
        }
    }

    //update electricity
    $outlet = $outletDb->updateElectricityCategory();

    $resp = [
        'success' => 1,
        'month' => sprintf('%04d-%02d', $year, $mo),
        'dtStart' => $dtStart,
        'dtEnd' => $dtEnd,
        'stats' => $stats,
    ];
    if ($debug) $resp['logs'] = $logs;
    echo json_encode($resp);
} else {
    http_response_code(500);
    echo json_encode([
        'success' => 0,
        'error' => 'DB_CONNECTION_FAILED',
        'message' => 'Failed to connect to database.',
    ]);
}
