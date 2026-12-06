<?php
include_once( "inc.func.php" );
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/account.php';
include_once 'object/franchisor.php';

$database = new Database();
$db = $database->getConnection();
$dbf = $database->getFranchiseConnection();
$accountList = [];
$cashList = [];
$f = proses_input('get', 'f');


if($db) {
    if($f == 'get') {
        $account = new Account($db);
        $result = $account->getAccountList();
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($accountList, $row);
            }
        }
        $json = new stdClass();
        $json->records = $accountList;

        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getLastBalance') {
        $account = new Account($db);
        $id = proses_input('get', 'id');
        $mo= date('Y-m');
        $result = $account->getLastBalance($id, $mo);

        $outlet = [];
        $refundList = [];
        $birthdayList = [];

        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($accountList, $row);
                array_push($outlet, $row["sync_id"]);
            }
        }
        $franchisor = new Franchisor($dbf);

        $result = $franchisor->getDataRefund($outlet);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($refundList, $row);
            }
        }

        $dateNow = date('d');
        $yearMo = date('Y-m');
        $year = date('Y');
        $mo = date('m');
        $endDate = date('Y-m-t');
        if($dateNow <=2) {
            $pastMo = $mo -1;
	    if($pastMo == 0) {
		$year = $year-1;
		$pastMo = 12;
	    }
            $startDate = $year.'-'.$pastMo.'-21';
        } else if($dateNow <= 11 and $dateNow >2) {
            $startDate = $yearMo.'-01';
        } else if($dateNow <= 21) {
            $startDate = $yearMo.'-11';
        } else {
            $startDate = $yearMo.'-21';
        }

        $result = $account->getBirthday($id, $startDate, $endDate);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($birthdayList, $row);
            }
        }

        $result = $account->getLastCash($id);

        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($cashList, $row);
            }
        }

        $json = new stdClass();
        $json->balance = $accountList;
        $json->cash = $cashList;
        $json->refund = $refundList;
        $json->birthday = $birthdayList;

        echo json_encode($json,JSON_NUMERIC_CHECK);
    }

    $db->close();
}


?>