<?php
include_once( "inc.func.php" );
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);

error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/outlet.php';

$outletId = proses_input('get', 'outlet');
$f = proses_input('get', 'f');

$user = proses_input('get', 'user');

$database = new Database();
$db = $database->getConnection();
$list = [];

if($db) {
    $outlet = new Outlet($db);
    if($f == 'readOutlet') {
        $result = $outlet->getOutletList();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                $row['id'] = intval($row['id']);
                $row['name'] = trim((string)($row['name'] ?? $row['outlet_name'] ?? ''));
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if($f == 'save') {
        $field = proses_input('get', 'field');
        $val = proses_input('get', 'val');
        $id = proses_input('get', 'id');
        $result = $outlet->update($field, $val, $id);
    } else if($f == 'newOutlet') {
        $data = proses_input('get', 'data');
        $x = json_decode($data);

        $result = $outlet->insert($x);
        if($result) {
            echo 1;
        } else {
            echo 2;
        }
    } else if($f == 'getOutletData') {
        $result = $outlet->checkCredential($outletId);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getPaymentList') {
        $result = $outlet->getPaymentList();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    }

    $db->close();
}
?>
