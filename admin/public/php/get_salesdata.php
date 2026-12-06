<?php

include_once("inc.func.php");

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/franchisor.php';
include_once 'object/outlet.php';
include_once 'lib/xlsx_mini.php';
include_once 'lib/generated_file.php';

$outletId = proses_input('get', 'outlet');
$f = proses_input('get', 'f');
if ($f === '') {
    $f = proses_input('post', 'f');
}

$user = proses_input('get', 'user');
$database = new Database();
$db = $database->getConnection();
$db_f = $database->getFranchiseConnection();
$franchisor = new Franchisor($db_f);
$list = [];

if ($db) {
    if ($f == 'updateSafetyStock') {
        if (!in_array((string)($_SESSION['login']['role_id'] ?? ''), ['1', '5'], true)) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Tidak memiliki akses untuk mengubah safety stock.']);
            exit;
        }
        $payload = json_decode(file_get_contents('php://input'), true);
        $itemId = intval($payload['id'] ?? proses_input('post', 'id'));
        $safetyStock = max(0, intval($payload['safety_stock'] ?? proses_input('post', 'safety_stock')));
        $success = $franchisor->updateSafetyStock($itemId, $safetyStock);
        echo json_encode(['success' => $success ? 1 : 0, 'safety_stock' => $safetyStock]);
    } else if ($f == 'salesdata') {
        $date = proses_input('get', 'date');
        $outlet = new Outlet($db);
        $result = $outlet->getSyncId($outletId);

        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $syncId = $row['sync_id'];
            }
            if ($syncId) {
                $salesResult = $franchisor->getSalesData($syncId, $date);
                while ($row = $salesResult->fetch_assoc()) {
                    array_push($list, $row);
                }
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if ($f == 'getSummaryData') {
        $firstDate = proses_input('get', 'first');
        $endDate = proses_input('get', 'end');
        $outlet = new Outlet($db);
        $totalBase = 0;
        $totalSales = 0;
        $totalProfit = 0;
        if ($outletId == 0) {
            $syncId = 0;
        } else {
            $result = $outlet->getSyncId($outletId);
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $syncId = $row['sync_id'];
                }
            }
        }
        $total = [];
        $unpaid = [];
        if ($syncId !== null) {
            $salesResult = $franchisor->getStockSales($syncId, $firstDate, $endDate);
            while ($row = $salesResult->fetch_assoc()) {
                array_push($list, $row);
                $totalBase += $row["total_base"];
                $totalSales += $row["total_sales"];
                $totalProfit += $row["total_profit"];
            }
            $salesResult = $franchisor->getUnpaidSupplier($outletId);
            while ($row = $salesResult->fetch_assoc()) {
                array_push($unpaid, $row);
            }
        }
        array_push($total, $totalBase);
        array_push($total, $totalSales);
        array_push($total, $totalProfit);

        $json = new stdClass();
        $json->records = $list;
        $json->total = $total;
        $json->unpaid = $unpaid;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if ($f == 'downloadStockSales') {
        $firstDate = proses_input('get', 'first');
        $endDate = proses_input('get', 'end');
        $outlet = new Outlet($db);
        if ($outletId == 0) {
            $syncId = 0;
            $outletName = "Semua Outlet";
        } else {
            $result = $outlet->getSyncId($outletId);
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $syncId = $row['sync_id'];
                }
            }
            $result = $outlet->getOutletName($outletId);
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $outletName = $row["name"];
                }
            }
        }
        $filename = "DataPenjualanBahanBaku_" . $outletName . "_" . $firstDate . "-" . $endDate . ".xlsx";

        $rows = [];
        $rows[] = ['RollRock Indonesia'];
        $rows[] = ['Data Penjualan Bahan Baku'];
        $rows[] = ['Outlet', (string)$outletName];
        $rows[] = ['Periode', $firstDate . ' s/d ' . $endDate];
        $rows[] = ['Tanggal generate', date('Y-m-d H:i:s')];
        $rows[] = [''];

        $salesResult = $franchisor->getStockSales($syncId, $firstDate, $endDate);
        if ($salesResult->num_rows > 0) {
            $i = 1;
            $totalJual = 0;
            $totalModal = 0;
            $totalProfit = 0;
            $rows[] = [
                "No", "Produk", "Qty", "Qty Return", "Total Qty",
                "Harga Jual", "Harga Modal", "Total Jual", "Total Modal", "Total Profit"
            ];
            while ($row = $salesResult->fetch_assoc()) {
                $rows[] = [
                    $i,
                    (string)$row["name"],
                    floatval($row["qty"]),
                    floatval($row["return_qty"]),
                    floatval($row["total_qty"]),
                    floatval($row["unit_price"]),
                    floatval($row["base_price"]),
                    floatval($row["total_sales"]),
                    floatval($row["total_base"]),
                    floatval($row["total_profit"]),
                ];

                $totalJual += $row["total_sales"];
                $totalModal += $row["total_base"];
                $totalProfit += $row["total_profit"];
                $i++;
            }
            $rows[] = [
                "TOTAL", "", "", "", "",
                "", "", $totalJual, $totalModal,  $totalProfit
            ];
        }

        $storedName = 'stock_sales_' . intval($outletId) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_file($storedPath, 'Penjualan', $rows);
        ss_log_generated_file($db, $user, 'stock_sales_download', $filename, $storedPath, ['outlet' => intval($outletId), 'first' => $firstDate, 'end' => $endDate], intval($outletId));
        $db_f->close();
        $db->close();
        ss_stream_file($storedPath, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if ($f == 'downloadStockMovement') {
        $firstDate = proses_input('get', 'first');
        $endDate = proses_input('get', 'end');
        $filename = "StockMovement_OUT_" . $firstDate . "-" . $endDate . ".xlsx";

        $rows = [];
        $rows[] = ['RollRock Indonesia'];
        $rows[] = ['Stock Movement (Out)'];
        $rows[] = ['Periode', $firstDate . ' s/d ' . $endDate];
        $rows[] = ['Tanggal generate', date('Y-m-d H:i:s')];
        $rows[] = [''];

        $stockList = $franchisor->getStockMovement($firstDate, $endDate);

        if ($stockList->num_rows > 0) {
            $arrayList = [];
            $index = 0;
            $id = 0;
            while ($row = $stockList->fetch_assoc()) {
                if ($id !== $row["id"]) {
                    if ($index != 0) {
                        while (strtotime($first) <= strtotime($endDate)) {
                            $list[$first]["stock_in"] = 0;
                            $list[$first]["stock_out"] = 0;
                            $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
                        }
                        array_push($arrayList, $list);
                    }
                    $list = array();
                    $list["id"] = $row["id"];
                    $list["name"] = $row["name"];
                    $list["safety_stock"] = $row["safety_stock"];
                    $list["stock_available"] = $row["stock_available"];
                    $first = $firstDate;
                }

                while ($first != $row["day_ordered"]) {
                    $list[$first]["stock_in"] = 0;
                    $list[$first]["stock_out"] = 0;
                    $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
                }
                if ($first == $row["day_ordered"]) {
                    $list[$first]["stock_in"] = $row["stock_in"];
                    $list[$first]["stock_out"] = $row["stock_out"];
                    $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
                }
                $id = $row["id"];
                $index++;
            }
            while (strtotime($first) <= strtotime($endDate)) {
                $list[$first]["stock_in"] = 0;
                $list[$first]["stock_out"] = 0;
                $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
            }
            array_push($arrayList, $list);
            //print_r($arrayList);
        }

        if ($arrayList) {
            $i = 1;
            $upper = ["", "", "", ""];
            $header = ["No", "Produk", "Stock", "Safety Stock"];
            $first = $firstDate;
            while (strtotime($first) <= strtotime($endDate)) {
                array_push($upper, $first);
                array_push($header, "OUT");
                $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
            }
            $rows[] = $upper;
            $rows[] = $header;
            foreach ($arrayList as $row) {
                $first = $firstDate;
                $line = [];
                $line[] = $i;
                $line[] = (string)$row["name"];
                $line[] = floatval($row["stock_available"]);
                $line[] = floatval($row["safety_stock"]);
                while (strtotime($first) <= strtotime($endDate)) {
                    $line[] = floatval($row[$first]["stock_out"]);
                    $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
                }
                $rows[] = $line;
                $i++;
            }
        }

        $storedName = 'stock_movement_out_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_file($storedPath, 'Movement OUT', $rows);
        ss_log_generated_file($db, $user, 'stock_movement_out_download', $filename, $storedPath, ['first' => $firstDate, 'end' => $endDate], intval($outletId));
        $db_f->close();
        $db->close();
        ss_stream_file($storedPath, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if ($f == 'downloadStockMovementIn') {
        $firstDate = proses_input('get', 'first');
        $endDate = proses_input('get', 'end');
        $filename = "StockMovement_IN_" . $firstDate . "-" . $endDate . ".xlsx";

        $rows = [];
        $rows[] = ['RollRock Indonesia'];
        $rows[] = ['Stock Movement (In)'];
        $rows[] = ['Periode', $firstDate . ' s/d ' . $endDate];
        $rows[] = ['Tanggal generate', date('Y-m-d H:i:s')];
        $rows[] = [''];

        $stockList = $franchisor->getStockMovement($firstDate, $endDate);

        if ($stockList->num_rows > 0) {
            $arrayList = [];
            $index = 0;
            $id = 0;
            while ($row = $stockList->fetch_assoc()) {
                if ($id !== $row["id"]) {
                    if ($index != 0) {
                        while (strtotime($first) <= strtotime($endDate)) {
                            $list[$first]["stock_in"] = 0;
                            $list[$first]["stock_out"] = 0;
                            $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
                        }
                        array_push($arrayList, $list);
                    }
                    $list = array();
                    $list["id"] = $row["id"];
                    $list["name"] = $row["name"];
                    $list["safety_stock"] = $row["safety_stock"];
                    $list["stock_available"] = $row["stock_available"];
                    $first = $firstDate;
                }

                while ($first != $row["day_ordered"]) {
                    $list[$first]["stock_in"] = 0;
                    $list[$first]["stock_out"] = 0;
                    $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
                }
                if ($first == $row["day_ordered"]) {
                    $list[$first]["stock_in"] = $row["stock_in"];
                    $list[$first]["stock_out"] = $row["stock_out"];
                    $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
                }
                $id = $row["id"];
                $index++;
            }
            while (strtotime($first) <= strtotime($endDate)) {
                $list[$first]["stock_in"] = 0;
                $list[$first]["stock_out"] = 0;
                $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
            }
            array_push($arrayList, $list);
            //print_r($arrayList);
        }

        if ($arrayList) {
            $i = 1;
            $upper = ["", "", "", ""];
            $header = ["No", "Produk", "Stock", "Safety Stock"];
            $first = $firstDate;
            while (strtotime($first) <= strtotime($endDate)) {
                array_push($upper, $first);
                //array_push($upper, "");
                array_push($header, "IN");
                //array_push($header, "OUT");
                $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
            }
            $rows[] = $upper;
            $rows[] = $header;
            foreach ($arrayList as $row) {
                $first = $firstDate;
                $line = [];
                $line[] = $i;
                $line[] = (string)$row["name"];
                $line[] = floatval($row["stock_available"]);
                $line[] = floatval($row["safety_stock"]);
                while (strtotime($first) <= strtotime($endDate)) {
                    $line[] = floatval($row[$first]["stock_in"]);
                    //$list[$first."stock_out"] = $row[$first]["stock_out"];
                    $first = date("Y-m-d", strtotime("+1 days", strtotime($first)));
                }
                $rows[] = $line;
                $i++;
            }
        }

        $storedName = 'stock_movement_in_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_file($storedPath, 'Movement IN', $rows);
        ss_log_generated_file($db, $user, 'stock_movement_in_download', $filename, $storedPath, ['first' => $firstDate, 'end' => $endDate], intval($outletId));
        $db_f->close();
        $db->close();
        ss_stream_file($storedPath, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if ($f == 'getPendingSo') {
        $salesResult = $franchisor->getPendingSO();
        while ($row = $salesResult->fetch_assoc()) {
            array_push($list, $row);
        }

        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if ($f == 'getAllPo') {
        $firstDate = proses_input('get', 'first');
        $endDate = proses_input('get', 'end');
        $status = proses_input('get', 'status');
        $purchaseResult = $franchisor->getAllPO($status, $firstDate, $endDate);
        while ($row = $purchaseResult->fetch_assoc()) {
            array_push($list, $row);
        }

        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if ($f == 'getPendingPo') {
        $purchaseResult = $franchisor->getPendingPO();
        while ($row = $purchaseResult->fetch_assoc()) {
            array_push($list, $row);
        }

        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if ($f == 'getAllAttachment') {
        $ref_id = proses_input('get', 'ref_id');
        $attachments = $franchisor->getAttachment($ref_id);
        while ($row = $attachments->fetch_assoc()) {
            array_push($list, $row);
        }

        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if ($f == 'saveSalesOrder') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        @$input = $request->input;

        if (!empty($input->id)) {
            $id = $input->id;
            $franchisor->updateSalesData($id, $input);
        } else {
        }
    } else if ($f == 'savePurchaseOrder') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        @$input = $request->input;

        if (!empty($input->id)) {
            $id = $input->id;
            $franchisor->updatePurchaseData($id, $input);
        } else {
        }
    } else if ($f == 'saveAttachment') {
        // $postdata = file_get_contents("php://input");
        // $request = json_decode($postdata);
        // @$ref_id = $request->ref_id;
        // @$url = $request->url;
        // @$remarks = $request->remarks;

        // if (!empty($ref_id)) {
        //     $franchisor->addAttachment($ref_id, $url, $remarks);
        // } else {
        // }
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);

        @$ref_id = $request->ref_id;
        @$url = $request->url;
        @$remarks = $request->remarks;
        @$s3_key = $request->s3_key;

        if (!empty($ref_id) && !empty($url)) {
            if (method_exists($franchisor, 'addAttachmentV2')) {
                $franchisor->addAttachmentV2($ref_id, $url, $remarks, $s3_key);
            } else {
                $franchisor->addAttachment($ref_id, $url, $remarks);
            }
            echo json_encode(['ok' => true], JSON_NUMERIC_CHECK);
        } else {
            echo json_encode(['ok' => false, 'message' => 'ref_id/url empty'], JSON_NUMERIC_CHECK);
        }
    } else if ($f == 'deleteAttachment') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);

        @$file_id = $request->file_id;

        if (empty($file_id)) {
            echo json_encode(['ok' => false, 'message' => 'file_id empty'], JSON_NUMERIC_CHECK);
            exit;
        }

        // 1) ambil data file dulu (butuh s3_key)
        $row = null;
        if (method_exists($franchisor, 'getAttachmentById')) {
            $res = $franchisor->getAttachmentById($file_id);
            if ($res && $res->num_rows > 0) {
                $row = $res->fetch_assoc();
            }
        }

        if (!$row) {
            echo json_encode(['ok' => false, 'message' => 'File not found'], JSON_NUMERIC_CHECK);
            exit;
        }

        $bucket = $_ENV['AWS_BUCKET'] ?? null;
        $region = $_ENV['AWS_DEFAULT_REGION'] ?? 'ap-southeast-1';
        $accessKey = $_ENV['AWS_ACCESS_KEY_ID'] ?? null;
        $secretKey = $_ENV['AWS_SECRET_ACCESS_KEY'] ?? null;

        if (!$bucket || !$accessKey || !$secretKey) {
            echo json_encode(['ok' => false, 'message' => 'AWS env missing'], JSON_NUMERIC_CHECK);
            exit;
        }

        // 2) tentukan key (utamakan s3_key)
        $s3_key = $row['s3_key'] ?? '';

        // fallback: parse dari url kalau s3_key kosong (untuk data lama)
        if (!$s3_key && !empty($row['url'])) {
            $path = parse_url($row['url'], PHP_URL_PATH); // /files/attachment/...
            $path = ltrim($path, '/');
            $s3_key = urldecode($path);
        }

        // 3) delete di S3 (kalau key ada)
        $s3_deleted = false;
        $s3_error = null;

        if ($s3_key) {
            try {
                $s3 = new \Aws\S3\S3Client([
                    'version' => 'latest',
                    'region'  => $region,
                    'credentials' => [
                        'key'    => $accessKey,
                        'secret' => $secretKey,
                    ],
                    'http' => [
                        'connect_timeout' => 2,
                        'timeout' => 10,
                    ],
                ]);

                $s3->deleteObject([
                    'Bucket' => $bucket,
                    'Key'    => $s3_key,
                ]);

                $s3_deleted = true;
            } catch (Exception $e) {
                // Kalau object sudah tidak ada, kita tetep lanjut delete DB
                $s3_error = $e->getMessage();
            }
        }

        // 4) delete row DB
        $franchisor->deleteAttachment($file_id);

        echo json_encode([
            'ok' => true,
            's3_deleted' => $s3_deleted,
            's3_key' => $s3_key,
            's3_error' => $s3_error
        ], JSON_NUMERIC_CHECK);
    } else if ($f == 'listRestock') {
        $salesResult = $franchisor->listRestock();
        while ($row = $salesResult->fetch_assoc()) {
            array_push($list, $row);
        }

        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if ($f == 'downloadListRestock') {
        $today = date("Y-m-d");
        $filename = "ListRestock_$today.xlsx";

        $rows = [];
        $rows[] = [ss_xlsx_cell('RollRock Indonesia', 'title')];
        $rows[] = [ss_xlsx_cell('List Restock', 'subtitle')];
        $rows[] = [ss_xlsx_cell('Tanggal generate', 'metadata'), ss_xlsx_cell(date('Y-m-d H:i:s'), 'note')];
        $rows[] = [''];
        $salesResult = $franchisor->listRestock();
        if ($salesResult->num_rows > 0) {
            $i = 1;
            $totalRestock = 0;
            $downloadQuery = strtolower(trim((string)proses_input('get', 'q')));
            $hideZeroSafety = proses_input('get', 'hide_zero_safety') === '1';
            $hideSafe = proses_input('get', 'hide_safe') === '1';
            $header = [
                "No", "Produk", "Stock Real", "Safety Stock", "Pending Qty",
                "Status", "Rekomendasi Qty", "Harga Modal", "Harga Jual", "Profit", "Kategori", "Weight", "Last Ordered", "Last Supplier", "Last Qty Ordered",
                "Fraction", "Last Price", "Total"
            ];
            $rows[] = array_map(function ($value) {
                return ss_xlsx_cell($value, 'header');
            }, $header);
            while ($row = $salesResult->fetch_assoc()) {
                $recommendedQty = isset($row["recommended_qty"])
                    ? max(0, floatval($row["recommended_qty"]))
                    : max(0, floatval($row["safety_stock"]) - floatval($row["stock_available"]) - floatval($row["qty_pending"] ?? 0));
                if ($downloadQuery !== '' && strpos(strtolower((string)$row['name']), $downloadQuery) === false) {
                    continue;
                }
                if ($hideZeroSafety && floatval($row['safety_stock']) == 0) {
                    continue;
                }
                if ($hideSafe && $recommendedQty <= 0) {
                    continue;
                }
                $restockLabel = ($recommendedQty > 0) ? 'RESTOCK' : 'AMAN';
                $statusStyle = $recommendedQty > 0 ? 'restock' : 'safe';
                $rows[] = [
                    ss_xlsx_cell($i, 'plain_number'),
                    ss_xlsx_cell((string)$row["name"], 'text'),
                    ss_xlsx_cell(floatval($row["stock_available"]), 'plain_number'),
                    ss_xlsx_cell(floatval($row["safety_stock"]), 'plain_number'),
                    ss_xlsx_cell(floatval($row["qty_pending"]), 'plain_number'),
                    ss_xlsx_cell($restockLabel, $statusStyle),
                    ss_xlsx_cell($recommendedQty, 'plain_number'),
                    ss_xlsx_cell(floatval($row["base_price"]), 'currency'),
                    ss_xlsx_cell(floatval($row["unit_price"]), 'currency'),
                    ss_xlsx_cell(floatval($row["profit"]), 'currency'),
                    ss_xlsx_cell((string)$row["category"], 'text'),
                    ss_xlsx_cell((string)$row["weight"], 'text'),
                    ss_xlsx_cell((string)$row["ordered_at"], 'text'),
                    ss_xlsx_cell((string)$row["supplier_name"], 'text'),
                    ss_xlsx_cell((string)$row["quantity_ordered"], 'plain_number'),
                    ss_xlsx_cell((string)$row["unit"], 'text'),
                    ss_xlsx_cell(floatval($row["unit_nett"]), 'currency'),
                    ss_xlsx_cell(floatval($row["total"]), 'currency'),
                ];

                $totalRestock += $row["total"];
                $i++;
            }
            $totalRow = array_fill(0, 18, '');
            $totalRow[16] = ss_xlsx_cell('TOTAL', 'total_label');
            $totalRow[17] = ss_xlsx_cell($totalRestock, 'total_currency');
            $rows[] = $totalRow;
        }

        $storedName = 'list_restock_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_file($storedPath, 'Restock', $rows, [
            'cols' => [8, 34, 13, 14, 14, 14, 16, 16, 16, 16, 14, 12, 16, 30, 16, 12, 16, 18],
            'freeze' => 5,
            'autofilter' => 'A5:R' . count($rows),
            'merges' => ['A1:R1', 'A2:R2'],
        ]);
        ss_log_generated_file($db, $user, 'list_restock_download', $filename, $storedPath, ['date' => $today], intval($outletId));
        $db_f->close();
        $db->close();
        ss_stream_file($storedPath, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if ($f == 'listRestockEquipment') {
        $salesResult = $franchisor->listRestockEquipment();
        while ($row = $salesResult->fetch_assoc()) {
            array_push($list, $row);
        }

        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if ($f == 'downloadListRestockEquipment') {
        $today = date("Y-m-d");
        $filename = "ListRestockEquipment_$today.xlsx";

        $rows = [];
        $rows[] = [ss_xlsx_cell('RollRock Indonesia', 'title')];
        $rows[] = [ss_xlsx_cell('List Restock Equipment', 'subtitle')];
        $rows[] = [ss_xlsx_cell('Tanggal generate', 'metadata'), ss_xlsx_cell(date('Y-m-d H:i:s'), 'note')];
        $rows[] = [''];
        $salesResult = $franchisor->listRestockEquipment();
        if ($salesResult->num_rows > 0) {
            $i = 1;
            $totalRestock = 0;
            $downloadQuery = strtolower(trim((string)proses_input('get', 'q')));
            $hideZeroSafety = proses_input('get', 'hide_zero_safety') === '1';
            $hideSafe = proses_input('get', 'hide_safe') === '1';
            $header = [
                "No", "Produk", "Stock Real", "Safety Stock", "Pending Qty",
                "Status", "Rekomendasi Qty", "Harga Modal", "Harga Jual", "Profit", "Kategori", "Weight", "Last Ordered", "Last Supplier", "Last Qty Ordered",
                "Fraction", "Last Price", "Total"
            ];
            $rows[] = array_map(function ($value) {
                return ss_xlsx_cell($value, 'header');
            }, $header);
            while ($row = $salesResult->fetch_assoc()) {
                $recommendedQty = max(0, floatval($row["recommended_qty"] ?? 0));
                if ($downloadQuery !== '' && strpos(strtolower((string)$row['name']), $downloadQuery) === false) continue;
                if ($hideZeroSafety && floatval($row['safety_stock']) == 0) continue;
                if ($hideSafe && $recommendedQty <= 0) continue;
                $restockLabel = ($recommendedQty > 0) ? 'RESTOCK' : 'AMAN';
                $statusStyle = $recommendedQty > 0 ? 'restock' : 'safe';
                $rows[] = [
                    ss_xlsx_cell($i, 'plain_number'),
                    ss_xlsx_cell((string)$row["name"], 'text'),
                    ss_xlsx_cell(floatval($row["stock_available"]), 'plain_number'),
                    ss_xlsx_cell(floatval($row["safety_stock"]), 'plain_number'),
                    ss_xlsx_cell(floatval($row["qty_pending"]), 'plain_number'),
                    ss_xlsx_cell($restockLabel, $statusStyle),
                    ss_xlsx_cell($recommendedQty, 'plain_number'),
                    ss_xlsx_cell(floatval($row["base_price"]), 'currency'),
                    ss_xlsx_cell(floatval($row["unit_price"]), 'currency'),
                    ss_xlsx_cell(floatval($row["profit"]), 'currency'),
                    ss_xlsx_cell((string)$row["category"], 'text'),
                    ss_xlsx_cell((string)$row["weight"], 'text'),
                    ss_xlsx_cell((string)$row["ordered_at"], 'text'),
                    ss_xlsx_cell((string)$row["supplier_name"], 'text'),
                    ss_xlsx_cell((string)$row["quantity_ordered"], 'plain_number'),
                    ss_xlsx_cell((string)$row["unit"], 'text'),
                    ss_xlsx_cell(floatval($row["unit_nett"]), 'currency'),
                    ss_xlsx_cell(floatval($row["total"]), 'currency'),
                ];

                $totalRestock += $row["total"];
                $i++;
            }
            $totalRow = array_fill(0, 18, '');
            $totalRow[16] = ss_xlsx_cell('TOTAL', 'total_label');
            $totalRow[17] = ss_xlsx_cell($totalRestock, 'total_currency');
            $rows[] = $totalRow;
        }

        $storedName = 'list_restock_equipment_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_file($storedPath, 'Restock Equipment', $rows, [
            'cols' => [8, 34, 13, 14, 14, 14, 16, 16, 16, 16, 14, 12, 16, 30, 16, 12, 16, 18],
            'freeze' => 5,
            'autofilter' => 'A5:R' . count($rows),
            'merges' => ['A1:R1', 'A2:R2'],
        ]);
        ss_log_generated_file($db, $user, 'list_restock_equipment_download', $filename, $storedPath, ['date' => $today], intval($outletId));
        $db_f->close();
        $db->close();
        ss_stream_file($storedPath, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    $db->close();
    $db_f->close();
}
