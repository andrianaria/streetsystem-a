<?php
include_once( "inc.func.php" );

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);

error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/supplier.php';

$outletId = proses_input('get', 'outlet');
$f = proses_input('get', 'f');
$user = proses_input('get', 'user');

$database = new Database();
$db = $database->getConnection();
$list = [];

if($db) {
    if($f == 'readSupplier') {
        $supplier = new Supplier($db);
        $result = $supplier->getSupplierList();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'readSupplierDropdown') {
        $supplier = new Supplier($db);
        $result = $supplier->getSupplierDropdown();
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
        $supplier = new Supplier($db);
        $result = $supplier->update($field, $val, $id);
    } else if($f == 'newSupplier') {
        $data = proses_input('get', 'data');
        $x = json_decode($data);
        $supplier = new Supplier($db);
        $result = $supplier->insert($x);
        if($result) {
            echo 1;
        } else {
            echo 2;
        }
    }
    $db->close();
}
?>