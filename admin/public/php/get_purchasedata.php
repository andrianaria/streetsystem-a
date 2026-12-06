<?php

include_once( "inc.func.php" );

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/franchisor.php';
include_once 'object/outlet.php';

$outletId = proses_input('get', 'outlet');
$f = proses_input('get', 'f');

$user = proses_input('get', 'user');
$database = new Database();
$db = $database->getConnection();
$db_f = $database->getFranchiseConnection();
$franchisor = new Franchisor($db_f);
$list = [];

if($db) {
    if($f == 'getPo') {
        $status = proses_input('get', 'status');
        $po = $franchisor->getPO($status);
        while($row = $po->fetch_assoc()) {
            array_push($list, $row);
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    }

    $db->close();
    $db_f->close();
}

?>