<?php
include_once("inc.func.php");

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'lib/sync_purchase_runner.php';

$outletId = intval(proses_input('get', 'outlet'));
$monthParam = trim((string)proses_input('get', 'month'));
$debug = trim((string)proses_input('get', 'debug'));
$stream = trim((string)proses_input('get', 'stream'));

if ($stream === '1' || $stream === 'true') {
    header("Content-Type: text/plain; charset=UTF-8");
    header("X-Accel-Buffering: no");
    @ini_set('output_buffering', 'off');
    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) { @ob_end_flush(); }
    @ob_implicit_flush(true);

    $result = sync_purchase_run($outletId, $monthParam, !empty($debug), function($payload) {
        echo json_encode($payload, JSON_NUMERIC_CHECK) . "\n";
        flush();
    });

    if (!isset($result['success']) || intval($result['success']) !== 1) {
        http_response_code(400);
        echo json_encode($result, JSON_NUMERIC_CHECK) . "\n";
    }
    exit;
}

$result = sync_purchase_run($outletId, $monthParam, !empty($debug));
if (!isset($result['success']) || intval($result['success']) !== 1) {
    http_response_code(400);
}
echo json_encode($result, JSON_NUMERIC_CHECK);
