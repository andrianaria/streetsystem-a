<?php
include_once( "inc.func.php" );
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/product.php';

$outletId = proses_input('get', 'outlet');
$f = proses_input('get', 'f');

$user = proses_input('get', 'user');
$debugFlag = proses_input('get', 'debug');

$database = new Database();
$db = $database->getConnection();
$product = new Product($db);
$list = [];

if($db) {
    if($f == 'readProduct') {
        $result = $product->getProductList($outletId);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'save') {
        $field = proses_input('get', 'field');
        $val = proses_input('get', 'val');
        $id = proses_input('get', 'id');
        $product = new Product($db);
        $result = $product->update($field, $val, $id);
    } else if($f == 'newProduct') {
        $data = proses_input('get', 'data');
        $x = json_decode($data);
        $product = new Product($db);
        $result = $product->insert($x, $user, $outletId);
        if($result) {
            echo 1;
        } else {
            echo 2;
        }
    } else if($f == 'getSpoil') {
        $result = $product->getSpoilList();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getSpoilOutlet') {
        // Spoil dropdown should use the same derived ingredient list as Input Stock (raw materials by outlet menu recipes)
        $result = $product->getLastStock($outletId);
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        if(($debugFlag == '1' || $debugFlag == 'true')) {
            $json->debug = [
                "outlet_id" => $outletId,
                "count" => count($list),
                "sql" => $product->lastQuery,
                "db_error" => $product->lastError,
            ];
        }
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getSpoilToday') {
        $dateToday = proses_input('get', 'date');
        $result = $product->getSpoilToday($outletId, $dateToday);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getLastStock') {
        $result = $product->getLastStock($outletId);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getStockToday') {
        $dateToday = proses_input('get', 'date');
        $result = $product->getStockToday($outletId, $dateToday);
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
