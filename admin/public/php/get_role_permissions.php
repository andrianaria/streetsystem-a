<?php
include_once("inc.func.php");

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';

function json_out($arr) {
    echo json_encode($arr, JSON_NUMERIC_CHECK);
    exit;
}

if (!isset($_SESSION['login'])) {
    http_response_code(401);
    json_out(['success' => 0, 'error' => 'UNAUTHORIZED']);
}

$roleId = intval($_SESSION['login']['role_id'] ?? 0);
$database = new Database();
$db = $database->getConnection();
if (!$db) {
    http_response_code(500);
    json_out(['success' => 0, 'error' => 'DB_CONNECTION_FAILED']);
}

// If table doesn't exist, allow all by returning empty permissions set
$t = $db->query("SHOW TABLES LIKE 'role_page_permissions'");
if (!$t || $t->num_rows === 0) {
    $db->close();
    json_out(['success' => 1, 'role_id' => $roleId, 'permissions' => []]);
}

$perms = [];
$res = $db->query("SELECT page_key, can_view, can_edit FROM role_page_permissions WHERE role_id = $roleId");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $perms[] = $r;
    }
}
$db->close();

json_out(['success' => 1, 'role_id' => $roleId, 'permissions' => $perms]);
