<?php
// Cron runner: Sync Purchase Data for all active outlets.
// Usage:
//   php cron_sync_purchase_all.php
//   php cron_sync_purchase_all.php --month=2026-04
//   php cron_sync_purchase_all.php --outlet=47 --month=2026-04
//   SYNC_PURCHASE_URL="http://localhost:8010/php/sync_purchase_data.php" php cron_sync_purchase_all.php

ini_set('display_errors', '1');
error_reporting(E_ALL);
set_time_limit(0);
date_default_timezone_set('Asia/Jakarta');

include_once(__DIR__ . "/object/database.php");
include_once(__DIR__ . "/lib/sync_purchase_runner.php");

function arg_value($key) {
    global $argv;
    foreach ($argv as $a) {
        if (strpos($a, $key . "=") === 0) return substr($a, strlen($key) + 1);
    }
    return null;
}

function log_line($msg) {
    $ts = date('Y-m-d H:i:s');
    echo "[$ts] $msg\n";
}

$month = arg_value('--month');
if (!$month) $month = date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    fwrite(STDERR, "Invalid --month, expected YYYY-MM\n");
    exit(2);
}

$singleOutlet = arg_value('--outlet');
$singleOutletId = $singleOutlet ? intval($singleOutlet) : 0;

// Load admin DB outlets list
$database = new Database();
$db = $database->getConnection();
if (!$db) {
    fwrite(STDERR, "DB connection failed.\n");
    exit(1);
}

$where = "WHERE sync_id IS NOT NULL AND sync_id <> 0";
// If outlet table has status column, filter active outlets; otherwise keep all.
$hasStatus = false;
$c = $db->query("SHOW COLUMNS FROM outlet LIKE 'status'");
if ($c && $c->num_rows > 0) $hasStatus = true;
if ($hasStatus) $where .= " AND status = 'ACTIVE'";
if ($singleOutletId > 0) $where .= " AND id = " . intval($singleOutletId);

$res = $db->query("SELECT id, name, sync_id FROM outlet $where ORDER BY id ASC");
if (!$res) {
    fwrite(STDERR, "Failed to query outlets: " . $db->error . "\n");
    $db->close();
    exit(1);
}

$outlets = [];
while ($r = $res->fetch_assoc()) {
    $outlets[] = [
        'id' => intval($r['id']),
        'name' => isset($r['name']) ? (string)$r['name'] : ('Outlet #' . intval($r['id'])),
        'sync_id' => intval($r['sync_id']),
    ];
}
$db->close();

if (count($outlets) === 0) {
    log_line("No outlets to sync for month $month.");
    exit(0);
}

log_line("Starting Sync Purchase Data for " . count($outlets) . " outlet(s), month=$month");
log_line("Using direct CLI sync runner");

$ok = 0;
$fail = 0;
$results = [];

foreach ($outlets as $o) {
    $outletId = intval($o['id']);
    $outletName = $o['name'];

    log_line("Sync outlet_id=$outletId ($outletName) ...");
    $json = sync_purchase_run($outletId, $month);

    if (intval($json['success']) === 1) {
        $ok++;
        $stats = isset($json['stats']) ? $json['stats'] : null;
        $results[] = ['outlet_id' => $outletId, 'outlet_name' => $outletName, 'success' => 1, 'stats' => $stats];
        $s = $stats ? json_encode($stats) : '{}';
        log_line("  OK stats=$s");
    } else {
        $fail++;
        $err = isset($json['error']) ? $json['error'] : 'UNKNOWN';
        $msg = isset($json['message']) ? $json['message'] : '';
        $results[] = ['outlet_id' => $outletId, 'outlet_name' => $outletName, 'success' => 0, 'error' => $err, 'message' => $msg];
        log_line("  FAILED error=$err message=$msg");
    }
}

log_line("Done. ok=$ok failed=$fail month=$month");
// Print machine-readable summary for logs / monitoring
echo json_encode([
    'success' => ($fail === 0 ? 1 : 0),
    'month' => $month,
    'ok' => $ok,
    'failed' => $fail,
    'results' => $results,
], JSON_NUMERIC_CHECK) . "\n";
