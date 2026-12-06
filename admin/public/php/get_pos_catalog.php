<?php
include_once( "inc.func.php" );
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/menu.php';
include_once 'lib/xlsx_mini.php';
include_once 'lib/generated_file.php';

$database = new Database();
$db = $database->getConnection();
$menuList = [];

$f = proses_input('get', 'f');

if($db) {
    if($f == 'getAll') {
        $menu = new Menu($db);
        $result = $menu->readActive();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($menuList, $row);
            }
        }
        $json = new stdClass();
        $json->records = $menuList;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getRecipe') {
        $id = proses_input('get', 'id');
        $menu = new Menu($db);
        $result = $menu->getRecipe($id);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($menuList, $row);
            }
        }
        $json = new stdClass();
        $json->records = $menuList;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'save') {
        $id = proses_input('get', 'id');
        $base_price = proses_input('get', 'base');
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        @$cogs = $request->cogs;
        $menu = new Menu($db);
        $res = [];
        //delete first
        $menu->deleteCogs($id);
        foreach($cogs as $val) {
            if(!empty($val->ingredient_id) ) {
                $r = $menu->insertCogs($id, $val);
                array_push($res, $r);
            }
        }
        //update base price
        $r = $menu->updateBasePrice($id, $base_price);
        array_push($res, $r);
        $json = new stdClass();
        $json->records = $res;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'downloadCost') {
        $today = date("Y-m-d");
        $filename = "MenuCost_$today.xlsx";

        $rows = [];
        $rows[] = ['RollRock Indonesia'];
        $rows[] = ['Laporan COGS Menu'];
        $rows[] = ['Tanggal generate', date('Y-m-d H:i:s')];
        $rows[] = [''];
        $rows[] = ["No", "Nama Menu", "Harga Modal", "Harga Jual", "Profit", "HPP (%)", "Rekomendasi Harga HPP 40%", "Rekomendasi Harga HPP 30%", "Rekomendasi Harga Ojol (+35%)"];

        $r = $menu->getMenuCost();
        $i = 1;
        if ($r && $r->num_rows > 0) {
            while($row = $r->fetch_assoc()) {
                $rows[] = [
                    $i,
                    (string)($row["name"] ?? ''),
                    floatval($row["base_price"] ?? 0),
                    floatval($row["safety_stock"] ?? 0),
                    floatval($row["profit"] ?? 0),
                    (string)($row["hpp"] ?? ''),
                    floatval($row["reccomend_40"] ?? 0),
                    floatval($row["reccomend_30"] ?? 0),
                    floatval($row["reccomend_3pa"] ?? 0),
                ];
                $i++;
            }
        }

        $userId = proses_input('get', 'user');
        $feature = 'menu_cost_download';
        $params = ['date' => $today];

        $storedName = 'menu_cost_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_file($storedPath, 'COGS Menu', $rows);
        ss_log_generated_file($db, $userId, $feature, $filename, $storedPath, $params, null);
        ss_stream_file($storedPath, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
    $db->close();
}


?>
