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

function json_err($code, $message, $http = 400) {
    http_response_code($http);
    json_out(['success' => 0, 'error' => $code, 'message' => $message]);
}

if (!isset($_SESSION['login'])) json_err('UNAUTHORIZED', 'Unauthorized', 401);
if (($_SESSION['login']['role_id'] ?? '') != '1') json_err('FORBIDDEN', 'Admin only', 403);

$f = proses_input('get', 'f');
$database = new Database();
$db = $database->getConnection();
if (!$db) json_err('DB_CONNECTION_FAILED', 'DB connection failed', 500);

// Ensure permission table exists
$t = $db->query("SHOW TABLES LIKE 'role_page_permissions'");
if (!$t || $t->num_rows === 0) {
    // Don't auto-create; ask to run migration
    $db->close();
    json_err('MISSING_TABLE', 'role_page_permissions table missing. Run migration SQL first.', 500);
}

if ($f === 'listRoles') {
    $roles = [];
    $res = $db->query("SELECT role_id as id, role_name as name FROM roles ORDER BY role_id ASC");
    if ($res) while ($r = $res->fetch_assoc()) $roles[] = $r;
    $db->close();
    json_out(['success' => 1, 'records' => $roles]);
}

if ($f === 'getPermissions') {
    $roleId = intval(proses_input('get', 'role_id'));
    if ($roleId <= 0) json_err('INVALID_ROLE', 'Invalid role_id');
    $rows = [];
    $res = $db->query("SELECT page_key, can_view, can_edit FROM role_page_permissions WHERE role_id = $roleId ORDER BY page_key ASC");
    if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
    $db->close();
    json_out(['success' => 1, 'records' => $rows]);
}

if ($f === 'savePermissions') {
    $postdata = file_get_contents("php://input");
    $request = json_decode($postdata);
    $roleId = intval($request->role_id ?? 0);
    $perms = $request->permissions ?? null;
    if ($roleId <= 0) json_err('INVALID_ROLE', 'Invalid role_id');
    if (!is_array($perms)) json_err('INVALID_PAYLOAD', 'Invalid permissions payload');

    $db->query("DELETE FROM role_page_permissions WHERE role_id = $roleId");
    $inserted = 0;
    foreach ($perms as $p) {
        $pageKey = $db->real_escape_string((string)($p->page_key ?? ''));
        if ($pageKey === '') continue;
        $canView = intval($p->can_view ?? 0) ? 1 : 0;
        $canEdit = intval($p->can_edit ?? 0) ? 1 : 0;
        $db->query("INSERT INTO role_page_permissions(role_id, page_key, can_view, can_edit)
            VALUES($roleId, '$pageKey', $canView, $canEdit)");
        $inserted++;
    }
    $db->close();
    json_out(['success' => 1, 'inserted' => $inserted]);
}

$db->close();
json_err('UNKNOWN_ACTION', 'Unknown action');
