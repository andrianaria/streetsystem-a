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

$id = '0';
$year = date('Y');
$mo = date('m');
$prevMo = $mo - 1;
$prevYear = $year;
if ($prevMo == 0) {
    $prevMo = 12;
    $prevYear = $prevYear - 1;
}
$dtStart = $prevYear . '-' . $prevMo . '-25';

if ($mo == 12) {
    $nextMo = 01;
    $year = $year + 1;
} else {
    $nextMo = $mo + 1;
}
if ($nextMo < 10) {
    $nextMo = '0' . $nextMo;
}
$dtEnd = $year . '-' . $nextMo . '-01';

$database = new Database();
$db = $database->getConnection();
$db_f = $database->getFranchiseConnection();
$list = [];

if ($db && $db_f) {
    $fr = new Franchisor($db_f);
    $outletDb = new Outlet($db);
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
            echo $syncId . " vs " . $outletId . "\r\n";
            if ($outletId) {
                //check if certain code already exist
                $report = new Report($db);
                $data = $report->getByCode($outletId, $code);
                if ($data->num_rows == 0) {
                    //create
                    echo "Creating data with $code \r\n";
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
                    print_r($value);
                    $report->insertData(0, $value, $outletId, $date, 'system');
                } else {
                    echo "Data with $code already exist \r\n";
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
            echo $syncId . " vs " . $outletId . "\r\n";
            if ($outletId) {
                //check if certain code already exist
                $report = new Report($db);
                $data = $report->getByCode($outletId, $code);
                if ($data->num_rows == 0) {
                    //create
                    echo "Creating data with $code \r\n";
                    if ($row['total_bill'] < 0) {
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
                        $value->unpaid = 1;
                        print_r($value);
                        $report->insertData(0, $value, $outletId, $date, 'system');
                    }
                } else {
                    echo "Data with $code already exist \r\n";
                }
            }
            $outletId = null;
        }
    }


    if ($id == 0) {
        $outlet = $outletDb->getBySyncId($syncId);
        if ($outlet->num_rows > 0) {
            while ($row1 = $outlet->fetch_assoc()) {
                $outletId = $row1['id'];
            }
        }
        $result = $fr->getPurchaseOrder($dtStart, $dtEnd);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $code = $row['code'];
                $supplierId = $row['supplier_id'];
                echo $supplierId . "\r\n";
                if ($outletId) {
                    //check if certain code already exist
                    $report = new Report($db);
                    $data = $report->getByCode($outletId, $code);
                    if ($data->num_rows == 0) {
                        //create
                        echo "Creating data with $code \r\n";
                        $value = new stdClass();
                        $value->category_id = 3;
                        $value->payment_id = 1;
                        $value->amount = $row['total_bill'];
                        $date = $row['eta_date'];
                        $value->ref_no = $code;
                        $value->tax = 0;
                        $value->sub_amount = 0;
                        $value->service_charge = 0;
                        $value->remarks = $row['name'];
                        $value->unpaid = 0;
                        print_r($value);
                        $report->insertData(0, $value, $outletId, $date, 'system');
                    } else {
                        echo "Data with $code already exist \r\n";
                    }
                }
            }
        }
    }
}
