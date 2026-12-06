<?php
include_once( "inc.func.php" );

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/user.php';

$outletId = proses_input('get', 'outlet');
$f = proses_input('get', 'f');
$user = proses_input('get', 'user');

$database = new Database();
$db = $database->getConnection();

$list = [];
if($db) {
    if($f == 'readUser') {
        $userDb = new User($db);
        $result = $userDb->getUserList();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'readRole') {
        $userDb = new User($db);
        $result = $userDb->getRoleList();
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

        if ($field == 'user_password') {
            $rawPassword = proses_input('get', 'val');
            $val = preg_match('/^[a-f0-9]{32}$/i', (string)$rawPassword) ? $rawPassword : md5($rawPassword);
        } else {
            $val = proses_input('get', 'val');
            if ($field == 'outlet_id') {
                $decoded = json_decode($val, true);
                if (is_array($decoded)) {
                    $clean = [];
                    foreach ($decoded as $outletId) {
                        $outletId = trim((string)$outletId);
                        if ($outletId !== '') $clean[] = $outletId;
                    }
                    $val = implode(',', $clean);
                }
            }
        }

        $id = proses_input('get', 'id');
        $userDb = new User($db);
        $result = $userDb->update($field, $val, $id);
    } else if($f == 'newUser') {
        $data = proses_input('get', 'data');
        $x = json_decode($data);
        $userDb = new User($db);
        $result = $userDb->insert($x);
        if($result) {
            echo 1;
        } else {
            echo 2;
        }
    }
    $db->close();
}
?>
