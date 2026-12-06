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

$database = new Database();
$dbw = $database->getWarehouseConnection(); // rollrock_warehouse
if (!$dbw) {
    http_response_code(500);
    json_out(['success' => 0, 'error' => 'DB_CONNECTION_FAILED']);
}

// Inventory from rollrock_warehouse.item
// Base price follows "List Restock Bahan Baku" logic: last PO unit_nett + allocated shipping per unit.
// Fallback to item.base_price if no PO found.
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
          -- If multiple PO items exist at the same latest ordered_at, pick the latest row to avoid duplicates.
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
$total = 0.0;
$res = $dbw->query($sql);
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $r['base_price'] = floatval($r['base_price']);
        $rawStock = floatval($r['stock_available']);
        $r['stock_available'] = $rawStock;
        $r['is_negative_stock'] = ($rawStock < 0);
        // If stock is negative, treat as 0 for value calculation.
        $stockForValue = ($rawStock < 0) ? 0.0 : $rawStock;
        $r['stock_for_value'] = $stockForValue;
        $r['value'] = $stockForValue * $r['base_price'];
        $rows[] = $r;
        $total += floatval($r['value']);
    }
}

$dbw->close();
json_out([
    'success' => 1,
    'total_value' => $total,
    'records' => $rows,
]);
