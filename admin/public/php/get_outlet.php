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
include_once 'lib/access_control.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!RollRock_session_is_authenticated($_SESSION)) {
    http_response_code(401);
    echo json_encode(['success' => 0, 'message' => 'Sesi login sudah berakhir.'], JSON_NUMERIC_CHECK);
    exit;
}

$database = new Database();
$db = $database->getConnection();
$outletList = [];

if($db) {
    $outlet = new Outlet($db);
    $result = $outlet->readActive();
    if ($result->num_rows > 0) {
        $showAll = RollRock_can_list_all_outlets($_SESSION, proses_input('get', 'all') == '1');
        $roleId = isset($_SESSION['login']['role_id']) ? strval($_SESSION['login']['role_id']) : '';
        $assigned = isset($_SESSION['login']['outlet_id']) ? strval($_SESSION['login']['outlet_id']) : '';
        $allowed = [];
        foreach (explode(',', $assigned) as $outletId) {
            $outletId = trim($outletId);
            if ($outletId !== '') $allowed[$outletId] = true;
        }
        while($row = $result->fetch_assoc()) {
            // Keep the public dropdown contract numeric for Angular ng-options.
            $row['id'] = intval($row['id']);
            $row['name'] = trim((string)($row['name'] ?? ''));
            // Superadmin, Captain, and FinanceOps operate across outlets.
            if (!$showAll && count($allowed) > 0 && !isset($allowed[strval($row['id'])])) {
                continue;
            }
            array_push($outletList, $row);
        }
    }
    $db->close();
}

$json = new stdClass();
$json->records = $outletList;

echo json_encode($json, JSON_NUMERIC_CHECK);
?>
