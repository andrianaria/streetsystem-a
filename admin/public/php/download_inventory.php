<?php
include_once("inc.func.php");

header("Access-Control-Allow-Origin: *");

ini_set("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'lib/xlsx_mini.php';
include_once 'lib/generated_file.php';

$tab = trim((string)proses_input('get', 'tab'));
if ($tab !== 'equipment' && $tab !== 'general' && $tab !== 'all') $tab = 'general';

$database = new Database();
$dbw = $database->getWarehouseConnection();
if (!$dbw) {
    http_response_code(500);
    echo "DB_CONNECTION_FAILED";
    exit;
}

// Same query as get_inventory.php
$sql = "
    SELECT
        i.id,
        i.name,
        i.category,
        COALESCE(p.base_price, i.base_price) as base_price,
        i.stock_available
    FROM item i
    LEFT JOIN (
        SELECT
            poi.item_id,
            (poi.unit_nett + ((po.shipping_charges / (SELECT COUNT(x.id) FROM rollrock_franchisor.purchase_order_item x WHERE x.order_id = po.id)) / NULLIF(poi.quantity_ordered,0))) as base_price
        FROM rollrock_franchisor.purchase_order_item poi
        JOIN rollrock_franchisor.purchase_order po ON poi.order_id = po.id
        WHERE po.document_status = 'finished'
          AND po.ordered_at = (
              SELECT MAX(po2.ordered_at)
              FROM rollrock_franchisor.purchase_order po2
              JOIN rollrock_franchisor.purchase_order_item poi2 ON poi2.order_id = po2.id
              WHERE po2.document_status = 'finished'
                AND poi2.item_id = poi.item_id
          )
          AND poi.id = (
              SELECT MAX(poi3.id)
              FROM rollrock_franchisor.purchase_order_item poi3
              JOIN rollrock_franchisor.purchase_order po3 ON poi3.order_id = po3.id
              WHERE po3.document_status = 'finished'
                AND poi3.item_id = poi.item_id
                AND po3.ordered_at = po.ordered_at
          )
    ) p ON p.item_id = i.id
    WHERE i.is_deleted = 0
      AND i.is_active = 1
    ORDER BY i.name ASC
";

$rows = [];
$res = $dbw->query($sql);
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $cat = strtoupper(trim((string)($r['category'] ?? '')));
        $isEquipment = ($cat === 'EQUIPMENT');
        if ($tab === 'equipment' && !$isEquipment) continue;
        if ($tab === 'general' && $isEquipment) continue;

        $name = (string)$r['name'];
        $basePrice = floatval($r['base_price']);
        $stock = floatval($r['stock_available']);
        $isNeg = ($stock < 0);
        $stockForValue = $isNeg ? 0.0 : $stock;
        $val = $stockForValue * $basePrice;

        $rows[] = [$name, (string)($r['category'] ?? ''), $stock, $basePrice, $val, ($isNeg ? 'NEGATIVE (counted as 0)' : '')];
    }
}
$dbw->close();

$today = date('Y-m-d');
$filename = "Inventory_" . $tab . "_$today.xlsx";
$sheetName = ($tab === 'equipment') ? "Equipment" : (($tab === 'general') ? "General" : "Inventory");

// Build a simple consistent template: title + meta + header + data + footer
$exportRows = [];
$exportRows[] = ['Roll&amp;Rock Indonesia'];
$exportRows[] = ['Laporan Inventory'];
$exportRows[] = ['Tab', $tab];
$exportRows[] = ['Tanggal generate', date('Y-m-d H:i:s')];
$exportRows[] = [''];
$exportRows[] = ['Nama Bahan Baku', 'Kategori', 'Stok', 'Harga Modal', 'Nilai', 'Peringatan'];
$exportRows = array_merge($exportRows, $rows);

// Total row
$total = 0.0;
for ($i = 0; $i < count($rows); $i++) {
    $total += floatval($rows[$i][4] ?? 0);
}
$exportRows[] = [''];
$exportRows[] = ['', '', '', 'TOTAL', $total, ''];

$userId = proses_input('get', 'user');
$feature = 'inventory_download';
$params = ['tab' => $tab];

$generatedDir = ss_generated_files_dir();
$storedName = 'inventory_' . $tab . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
$storedPath = $generatedDir . '/' . $storedName;
ss_xlsx_write_file($storedPath, $sheetName, $exportRows);
ss_log_generated_file($database->getConnection(), $userId, $feature, $filename, $storedPath, $params, null);
ss_stream_file($storedPath, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
