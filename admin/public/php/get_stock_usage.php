<?php
include_once( "inc.func.php" );
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/stock_usage.php';
include_once 'lib/xlsx_mini.php';
include_once 'lib/generated_file.php';

$outletId = proses_input('get', 'outlet');
$f = proses_input('get', 'f');
$database = new Database();
$db = $database->getConnection();
$data = [];

if($db) {
    if($f == 'getStockUsage') {
        $date = proses_input('get', 'date'); // legacy YYYY-MM
        $dateStart = proses_input('get', 'date_start'); // YYYY-MM-DD
        $dateEnd = proses_input('get', 'date_end'); // YYYY-MM-DD
        $debug = proses_input('get', 'debug');
        $db_f = $database->getFranchiseConnection();
        $stock_usage = new StockUsage($db, $db_f);
        $query = null;
        $useRange = ($dateStart != null && $dateStart != '' && $dateEnd != null && $dateEnd != '');
        if($debug == '1' || $debug == 'true') {
            if($useRange) {
                $query = $stock_usage->buildStockUsageRangeQuery($outletId, $dateStart, $dateEnd);
            } else {
                $query = $stock_usage->buildStockUsageQuery($outletId, $date);
            }
        }
        if($debug == 'sql') {
            header("Content-Type: text/plain; charset=UTF-8");
            if($useRange) {
                echo $stock_usage->buildStockUsageRangeQuery($outletId, $dateStart, $dateEnd);
            } else {
                echo $stock_usage->buildStockUsageQuery($outletId, $date);
            }
            $db->close();
            exit;
        }
        if($useRange) {
            $data = $stock_usage->getStockUsageRangeData($outletId, $dateStart, $dateEnd);
        } else {
            $data = $stock_usage->getStockUsageData($outletId, $date);
        }
        if($query !== null) {
            $json = new stdClass();
            $json->query = $query;
            $json->records = $data;
            echo json_encode($json,JSON_NUMERIC_CHECK);
            if ($db_f) $db_f->close();
            $db->close();
            exit;
        }
        if ($db_f) $db_f->close();
        $db->close();
    } else if($f == 'getAllIngredients') {
        $stock_usage = new StockUsage($db);
        $result = $stock_usage->getAllIngredients();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($data, $row);
            }
        }
        $db->close();
    } else if($f == 'getPurchaseSummary') {
        $dateStart = proses_input('get', 'date_start');
        $dateEnd = proses_input('get', 'date_end');
        $excludeRecentDays = proses_input('get', 'exclude_recent_days');
        $stock_usage = new StockUsage($db);
        echo json_encode($stock_usage->getPurchaseSummary($outletId, $dateStart, $dateEnd, $excludeRecentDays), JSON_NUMERIC_CHECK);
        $db->close();
        exit;
    } else if($f == 'getPurchaseOverview') {
        $dateStart = proses_input('get', 'date_start');
        $dateEnd = proses_input('get', 'date_end');
        $excludeRecentDays = proses_input('get', 'exclude_recent_days');
        $outletIds = array_filter(array_map('intval', explode(',', (string)proses_input('get', 'outlets'))));
        $stock_usage = new StockUsage($db);
        echo json_encode($stock_usage->getPurchaseOverview($outletIds, $dateStart, $dateEnd, $excludeRecentDays), JSON_NUMERIC_CHECK);
        $db->close();
        exit;
    } else if($f == 'getPurchaseStockAudit') {
        $dateStart = proses_input('get', 'date_start');
        $dateEnd = proses_input('get', 'date_end');
        $effectiveEnd = proses_input('get', 'effective_end');
        $db_f = $database->getFranchiseConnection();
        $db_fe = $database->getFranchiseeConnection();
        $stock_usage = new StockUsage($db, $db_f, $db_fe);
        echo json_encode($stock_usage->getPurchaseStockAudit($outletId, $dateStart, $dateEnd, $effectiveEnd), JSON_NUMERIC_CHECK);
        if ($db_f) $db_f->close();
        if ($db_fe) $db_fe->close();
        $db->close();
        exit;
    } else if($f == 'getStockUsageDetail') {
        $dateStart = proses_input('get', 'date_start'); // YYYY-MM-DD
        $dateEnd = proses_input('get', 'date_end'); // YYYY-MM-DD
        $debug = proses_input('get', 'debug');

        $db_f = $database->getFranchiseConnection();
        $db_fe = $database->getFranchiseeConnection();
        $stock_usage = new StockUsage($db, $db_f, $db_fe);

        if($debug == 'sql') {
            header("Content-Type: text/plain; charset=UTF-8");
            echo $stock_usage->debugStockUsageDetailRange($outletId, $dateStart, $dateEnd, true);
            if ($db_f) $db_f->close();
            if ($db_fe) $db_fe->close();
            $db->close();
            exit;
        }
        if($debug == '1' || $debug == 'true') {
            $debugObj = $stock_usage->debugStockUsageDetailRange($outletId, $dateStart, $dateEnd, false);
            echo json_encode($debugObj,JSON_NUMERIC_CHECK);
            if ($db_f) $db_f->close();
            if ($db_fe) $db_fe->close();
            $db->close();
            exit;
        }

        $result = $stock_usage->getStockUsageDetailRange($outletId, $dateStart, $dateEnd);
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($data, $row);
            }
        }
        $meta = $stock_usage->getStockUsageDetailMeta($outletId, $dateStart, $dateEnd);
        $extra = $stock_usage->getStockUsageDetailExtra($outletId, $dateStart, $dateEnd);
        $json = new stdClass();
        $json->records = $data;
        $json->meta = $meta;
        $json->extra = $extra;
        echo json_encode($json,JSON_NUMERIC_CHECK);
        if ($db_f) $db_f->close();
        if ($db_fe) $db_fe->close();
        $db->close();
        exit;
    } else if($f == 'downloadStockUsageDetail') {
        $dateStart = proses_input('get', 'date_start'); // YYYY-MM-DD
        $dateEnd = proses_input('get', 'date_end'); // YYYY-MM-DD
        $userId = proses_input('get', 'user');

        $db_f = $database->getFranchiseConnection();
        $db_fe = $database->getFranchiseeConnection();
        $stock_usage = new StockUsage($db, $db_f, $db_fe);

        $meta = $stock_usage->getStockUsageDetailMeta($outletId, $dateStart, $dateEnd);
        $result = $stock_usage->getStockUsageDetailRange($outletId, $dateStart, $dateEnd);

        $tot = [
            'penggunaan_qty' => 0,
            'penggunaan_value' => 0,
            'aktual_qty' => 0,
            'aktual_value' => 0,
            'selisih_qty' => 0,
            'selisih_value' => 0,
        ];

        $rows = [];
        $rows[] = ['RollRock Indonesia'];
        $rows[] = ['Detail Stok (Analisa Penggunaan Stok)'];
        $rows[] = ['Outlet ID', intval($outletId)];
        $rows[] = ['Tanggal filter', $dateStart . ' s/d ' . $dateEnd];
        if ($meta) {
            $rows[] = ['Periode stok', (string)($meta['stock_start_datetime'] ?? '') . ' s/d ' . (string)($meta['stock_end_datetime'] ?? '')];
            $rows[] = ['Gross Omset (Omset - Fee)', (string)($meta['gross_omzet'] ?? '')];
            $rows[] = ['Nett Omset (Omset - Fee - PB1 - SC)', (string)($meta['nett_omzet'] ?? '')];
        }
        $rows[] = ['Tanggal generate', date('Y-m-d H:i:s')];
        $rows[] = [''];
        $rows[] = ["No", "Nama Bahan Baku", "Stok Awal", "Qty Pembelian", "Stok Akhir", "Penggunaan Stok", "Value Penggunaan", "Aktual Stok Berdasar Resep", "Value Aktual", "Selisih", "Value Selisih"];

        $i = 0;
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                $i++;
                $pengQty = isset($row['penggunaan_qty']) ? floatval($row['penggunaan_qty']) : (floatval($row['stok_awal']) + floatval($row['qty_pembelian']) - floatval($row['stok_akhir']));
                $aktQty = isset($row['aktual_resep']) ? floatval($row['aktual_resep']) : 0;
                $selQty = isset($row['selisih_qty']) ? floatval($row['selisih_qty']) : ($pengQty - $aktQty);
                $pengVal = isset($row['penggunaan_value']) ? floatval($row['penggunaan_value']) : 0;
                $aktVal = isset($row['aktual_value']) ? floatval($row['aktual_value']) : 0;
                $selVal = isset($row['selisih_value']) ? floatval($row['selisih_value']) : 0;

                $tot['penggunaan_qty'] += $pengQty;
                $tot['penggunaan_value'] += $pengVal;
                $tot['aktual_qty'] += $aktQty;
                $tot['aktual_value'] += $aktVal;
                $tot['selisih_qty'] += $selQty;
                $tot['selisih_value'] += $selVal;
                $rows[] = [
                    $i,
                    (string)($row['ingredient_name'] ?? ''),
                    floatval($row['stok_awal'] ?? 0),
                    floatval($row['qty_pembelian'] ?? 0),
                    floatval($row['stok_akhir'] ?? 0),
                    $pengQty,
                    $pengVal,
                    $aktQty,
                    $aktVal,
                    $selQty,
                    $selVal,
                ];
            }
        }

        $rows[] = [''];
        $rows[] = ["", "", "", "", "TOTAL", $tot['penggunaan_qty'], $tot['penggunaan_value'], $tot['aktual_qty'], $tot['aktual_value'], $tot['selisih_qty'], $tot['selisih_value']];

        $downloadFilename = "detail_stok_outlet_".intval($outletId)."_".$dateStart."_to_".$dateEnd.".xlsx";
        $storedName = 'detail_stok_' . intval($outletId) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_file($storedPath, 'Detail Stok', $rows);
        ss_log_generated_file($db, $userId, 'stock_usage_detail_download', $downloadFilename, $storedPath, ['outlet' => intval($outletId), 'date_start' => $dateStart, 'date_end' => $dateEnd], intval($outletId));

        if ($db_f) $db_f->close();
        if ($db_fe) $db_fe->close();
        $db->close();

        ss_stream_file($storedPath, $downloadFilename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if($f == 'getIngredientUsageBreakdown') {
        $dateStart = proses_input('get', 'date_start'); // YYYY-MM-DD
        $dateEnd = proses_input('get', 'date_end'); // YYYY-MM-DD
        $ingredientId = proses_input('get', 'ingredient_id');
        $ingredientName = proses_input('get', 'ingredient_name');
        $debug = proses_input('get', 'debug');

        if (intval($outletId) <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dateStart)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dateEnd) || $dateStart > $dateEnd) {
            http_response_code(400);
            echo json_encode(['success' => 0, 'error' => 'INVALID_SCOPE', 'message' => 'Choose an outlet and a valid date range.']);
            $db->close();
            exit;
        }

        $db_f = $database->getFranchiseConnection();
        $db_fe = $database->getFranchiseeConnection();
        $stock_usage = new StockUsage($db, $db_f, $db_fe);

        if($debug == 'sql') {
            header("Content-Type: text/plain; charset=UTF-8");
            echo $stock_usage->debugIngredientUsageBreakdown($outletId, $dateStart, $dateEnd, $ingredientId, true);
            if ($db_f) $db_f->close();
            if ($db_fe) $db_fe->close();
            $db->close();
            exit;
        }
        if($debug == '1' || $debug == 'true') {
            $debugObj = $stock_usage->debugIngredientUsageBreakdown($outletId, $dateStart, $dateEnd, $ingredientId, false);
            echo json_encode($debugObj,JSON_NUMERIC_CHECK);
            if ($db_f) $db_f->close();
            if ($db_fe) $db_fe->close();
            $db->close();
            exit;
        }

        $result = $stock_usage->getIngredientUsageBreakdown($outletId, $dateStart, $dateEnd, $ingredientId, $ingredientName);
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($data, $row);
            }
        }

        if ($db_f) $db_f->close();
        if ($db_fe) $db_fe->close();
        $db->close();
    } else if($f == 'getMenuIngredientUsage') {
        $dateStart = proses_input('get', 'date_start'); // YYYY-MM-DD
        $dateEnd = proses_input('get', 'date_end'); // YYYY-MM-DD
        $debug = proses_input('get', 'debug');

        $db_f = $database->getFranchiseConnection();
        $db_fe = $database->getFranchiseeConnection();
        $stock_usage = new StockUsage($db, $db_f, $db_fe);

        if($debug == 'sql') {
            header("Content-Type: text/plain; charset=UTF-8");
            echo $stock_usage->debugMenuIngredientUsage($outletId, $dateStart, $dateEnd, true);
            if ($db_f) $db_f->close();
            if ($db_fe) $db_fe->close();
            $db->close();
            exit;
        }
        if($debug == '1' || $debug == 'true') {
            $debugObj = $stock_usage->debugMenuIngredientUsage($outletId, $dateStart, $dateEnd, false);
            echo json_encode($debugObj,JSON_NUMERIC_CHECK);
            if ($db_f) $db_f->close();
            if ($db_fe) $db_fe->close();
            $db->close();
            exit;
        }

        $menus = $stock_usage->getMenuIngredientUsage($outletId, $dateStart, $dateEnd);
        $json = new stdClass();
        $json->records = $menus;
        echo json_encode($json,JSON_NUMERIC_CHECK);

        if ($db_f) $db_f->close();
        if ($db_fe) $db_fe->close();
        $db->close();
        exit;
    }
}

$json = new stdClass();
$json->records = $data;

echo json_encode($json,JSON_NUMERIC_CHECK);
?>
