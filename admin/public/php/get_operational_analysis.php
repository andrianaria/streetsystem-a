<?php
include_once 'inc.func.php';
include_once 'object/database.php';
include_once 'object/outlet.php';
include_once 'lib/xlsx_mini.php';
include_once 'lib/generated_file.php';

if (session_status() === PHP_SESSION_NONE) session_start();
$isDownload = (string)($_GET['download'] ?? '') === 'xlsx';
if (!$isDownload) header('Content-Type: application/json; charset=UTF-8');
ini_set('max_execution_time', '300');

function oa_json($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK);
    exit;
}

$roleId = (string)($_SESSION['login']['role_id'] ?? '');
if ($roleId !== '1') {
    oa_json(['success' => 0, 'message' => 'Anda tidak memiliki akses ke Operational Analysis.'], 403);
}

$today = new DateTime('today');
$start = trim((string)($_GET['date_start'] ?? ''));
$end = trim((string)($_GET['date_end'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = $today->format('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) $end = $today->format('Y-m-d');
if ($start > $end) oa_json(['success' => 0, 'message' => 'Tanggal mulai tidak boleh melewati tanggal akhir.'], 422);

try {
    $database = new Database();
    $db = $database->getConnection();
    $franchiseDb = $database->getFranchiseeConnection();
} catch (Throwable $e) {
    oa_json(['success' => 0, 'message' => 'Koneksi database gagal. Silakan coba lagi atau periksa koneksi server.'], 500);
}
if (!$db || !$franchiseDb) oa_json(['success' => 0, 'message' => 'Database tidak tersedia.'], 500);

$outlets = [];
$allowedIds = [];
$outletResult = $db->query("SELECT id, name, sync_id FROM outlet WHERE status = 'ACTIVE' ORDER BY name ASC");
while ($row = $outletResult ? $outletResult->fetch_assoc() : null) {
    $id = (int)$row['id'];
    if ($roleId !== '1') {
        $assigned = array_filter(array_map('intval', explode(',', (string)($_SESSION['login']['outlet_id'] ?? ''))));
        if ($assigned && !in_array($id, $assigned, true)) continue;
    }
    $allowedIds[$id] = true;
    $outlets[$id] = ['id' => $id, 'name' => $row['name'], 'sync_id' => (int)($row['sync_id'] ?? 0)];
}

$requested = trim((string)($_GET['outlets'] ?? 'all'));
$selectedIds = [];
if ($requested === '' || $requested === 'all') {
    $selectedIds = array_keys($outlets);
} else {
    foreach (explode(',', $requested) as $id) {
        $id = (int)trim($id);
        if ($id > 0 && isset($allowedIds[$id])) $selectedIds[] = $id;
    }
}
$selectedIds = array_values(array_unique($selectedIds));
if (!$selectedIds) oa_json(['success' => 0, 'message' => 'Pilih minimal satu outlet.'], 422);

$syncIds = [];
$selectedNames = [];
foreach ($selectedIds as $id) {
    $selectedNames[] = $outlets[$id]['name'];
    if ($outlets[$id]['sync_id'] > 0) $syncIds[] = $outlets[$id]['sync_id'];
}
if (!$syncIds) oa_json(['success' => 1, 'date_start' => $start, 'date_end' => $end, 'selected_outlets' => $selectedNames, 'outlet_count' => count($selectedIds), 'summary' => ['qty' => 0, 'subtotal' => 0, 'discount' => 0, 'total' => 0, 'tax' => 0, 'service_charge' => 0, 'net_after_tax_sc' => 0, 'commission' => 0, 'net_after_commission' => 0, 'total_hpp' => 0, 'bills' => 0, 'hpp_percent' => 0, 'channels' => []], 'items' => []]);

function oa_columns($conn, $table) {
    $found = [];
    $result = $conn->query("SHOW COLUMNS FROM `$table`");
    while ($result && ($row = $result->fetch_assoc())) $found[strtolower($row['Field'])] = $row['Field'];
    return $found;
}
function oa_col($columns, $names, $fallback = null) {
    foreach ($names as $name) if (isset($columns[strtolower($name)])) return 'soi.`' . $columns[strtolower($name)] . '`';
    return $fallback;
}
function oa_catalog_col($columns, $names, $fallback = null) {
    foreach ($names as $name) if (isset($columns[strtolower($name)])) return 'c.`' . $columns[strtolower($name)] . '`';
    return $fallback;
}
function oa_table_col($alias, $columns, $names, $fallback = null) {
    foreach ($names as $name) if (isset($columns[strtolower($name)])) return $alias . '.`' . $columns[strtolower($name)] . '`';
    return $fallback;
}
function oa_channel_key($name) {
    $value = strtoupper(trim((string)$name));
    $value = preg_replace('/\s+/', ' ', $value);
    if (strpos($value, 'GRAB') !== false) return 'grabfood';
    if (strpos($value, 'GOFOOD') !== false || strpos($value, 'GO-FOOD') !== false || strpos($value, 'GO-RESTO') !== false || strpos($value, 'DIGIRESTO') !== false) return 'gofood';
    if (strpos($value, 'SHOPEE') !== false) return 'shopeefood';
    if (strpos($value, 'TIKTOK') !== false || strpos($value, 'TIK TOK') !== false) return 'tiktok';
    if (strpos($value, 'UFOOD') !== false || strpos($value, 'U-FOOD') !== false) return 'ufood';
    if (strpos($value, 'QRIS') !== false || strpos($value, 'QR CODE') !== false) return 'qris';
    if ($value === 'CASH' || strpos($value, 'CASH') !== false) return 'cash';
    if ($value === '') return 'other';
    return strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $value), '-')) ?: 'other';
}
function oa_channel_label($key, $fallback = '') {
    $labels = ['grabfood' => 'GrabFood', 'gofood' => 'GoFood', 'shopeefood' => 'ShopeeFood', 'tiktok' => 'TikTok', 'ufood' => 'UFood', 'qris' => 'QRIS / Debit', 'cash' => 'Cash'];
    return $labels[$key] ?? ($fallback !== '' ? $fallback : 'Lainnya');
}

$itemColumns = oa_columns($franchiseDb, 'sales_order_item');
$catalogColumns = oa_columns($franchiseDb, 'catalog');
$paymentMethodColumns = oa_columns($franchiseDb, 'sales_payment_method');
$qtyCol = oa_col($itemColumns, ['quantity', 'quantity_ordered']);
$itemIdCol = oa_col($itemColumns, ['catalog_id', 'item_id']);
$priceCol = oa_col($itemColumns, ['unit_nett', 'unit_price', 'price']);
$nameCol = oa_catalog_col($catalogColumns, ['name', 'catalog_name']);
$channelCol = oa_table_col('pm', $paymentMethodColumns, ['payment_name', 'name', 'title'], "''");
$paymentSyncCol = oa_table_col('pm', $paymentMethodColumns, ['sync_id'], 'so.payment_method_id');
if (!$qtyCol || !$itemIdCol || !$priceCol || !$nameCol) oa_json(['success' => 0, 'message' => 'Struktur data item penjualan tidak sesuai.'], 500);

$orderColumns = oa_columns($franchiseDb, 'sales_order');
$discountCol = null;
foreach (['discount_value', 'discount'] as $name) if (isset($orderColumns[$name])) { $discountCol = 'so.`' . $orderColumns[$name] . '`'; break; }
if (!$discountCol) $discountCol = '0';
$orderNoteCol = oa_table_col('so', $orderColumns, ['remarks', 'remark', 'note', 'notes', 'description'], "''");
$bundleFilter = isset($itemColumns['bundle_id']) ? ' AND soi.`' . $itemColumns['bundle_id'] . '` IS NULL' : '';
$syncList = implode(',', array_map('intval', array_unique($syncIds)));
$startEsc = $franchiseDb->real_escape_string($start . ' 00:00:00');
$endDate = new DateTime($end . ' 00:00:00');
$endDate->modify('+1 day');
$endEsc = $franchiseDb->real_escape_string($endDate->format('Y-m-d H:i:s'));
$orderCodeCol = isset($orderColumns['code']) ? 'so.`' . $orderColumns['code'] . '`' : 'so.id';
$sql = "SELECT so.id AS order_id, $orderCodeCol AS order_code, COALESCE($discountCol,0) AS order_discount, COALESCE($orderNoteCol, '') AS order_note,
               COALESCE(so.ppn_value, 0) AS order_tax, COALESCE(so.service_charges_value, 0) AS order_service_charge,
               o.ref_id AS sync_id, o.name AS outlet_name, $itemIdCol AS menu_item_id,
               $nameCol AS menu_name, COALESCE($qtyCol,0) AS qty,
               COALESCE($priceCol,0) AS unit_price, COALESCE(c.base_price,0) AS unit_hpp,
               COALESCE($channelCol, '') AS channel_name, COALESCE($paymentSyncCol, 0) AS payment_id
        FROM sales_order so
        JOIN sales_order_item soi ON soi.order_id = so.id
        LEFT JOIN sales_session ss ON ss.id = so.session_id
        LEFT JOIN outlet o ON o.id = ss.outlet_id
        LEFT JOIN catalog c ON c.id = $itemIdCol
        LEFT JOIN sales_payment_method pm ON pm.id = so.payment_method_id
        WHERE o.ref_id IN ($syncList)
          AND so.ordered_at >= '$startEsc' AND so.ordered_at < '$endEsc'
          AND (so.status = 'completed' OR so.status = 'finished')
          AND c.id IS NOT NULL $bundleFilter
        ORDER BY so.id ASC, soi.id ASC";
$result = $franchiseDb->query($sql);
if (!$result) oa_json(['success' => 0, 'message' => 'Gagal mengambil data penjualan: ' . $franchiseDb->error], 500);

$feeByOutletChannel = [];
$adminList = implode(',', array_map('intval', $selectedIds));
$feeEndDate = new DateTime($end . ' 00:00:00');
$feeEndDate->modify('+1 day');
$feeSql = "SELECT cfd.outlet_id, cfd.payment_id, COALESCE(SUM(cfd.amount), 0) AS commission
           FROM cash_flow_daily cfd
           JOIN category cat ON cat.category_id = cfd.category_id
           WHERE cfd.outlet_id IN ($adminList)
             AND cfd.cash_date >= '" . $db->real_escape_string($start) . "'
             AND cfd.cash_date < '" . $db->real_escape_string($feeEndDate->format('Y-m-d')) . "'
             AND (COALESCE(cat.is_fee, 0) = 1 OR cfd.remarks = 'fee auto calculated')
           GROUP BY cfd.outlet_id, cfd.payment_id";
$feeResult = $db->query($feeSql);
while ($feeResult && ($feeRow = $feeResult->fetch_assoc())) {
    $feeByOutletChannel[(int)$feeRow['outlet_id'] . ':' . (int)$feeRow['payment_id']] = max(0, (float)$feeRow['commission']);
}

$orders = [];
while ($row = $result->fetch_assoc()) {
    $orderId = (string)$row['order_id'];
    if (!isset($orders[$orderId])) $orders[$orderId] = ['discount' => max(0, (float)$row['order_discount']), 'rows' => []];
    $orders[$orderId]['rows'][] = $row;
}

$items = [];
$channelTotals = [];
$summary = ['qty' => 0, 'subtotal' => 0, 'discount' => 0, 'total' => 0, 'tax' => 0, 'service_charge' => 0, 'net_after_tax_sc' => 0, 'commission' => 0, 'net_after_commission' => 0, 'total_hpp' => 0, 'bills' => count($orders), 'hpp_percent' => 0];
foreach ($orders as $order) {
    $lineCount = count($order['rows']);
    $discountPerLine = $lineCount ? $order['discount'] / $lineCount : 0;
    $lineNetTotal = 0;
    foreach ($order['rows'] as $orderRow) {
        $lineNetTotal += max(0, ((float)$orderRow['qty'] * (float)$orderRow['unit_price']) - min((float)$orderRow['qty'] * (float)$orderRow['unit_price'], $discountPerLine));
    }
    foreach ($order['rows'] as $row) {
        $key = (string)$row['sync_id'] . ':' . (string)$row['menu_item_id'];
        $qty = (float)$row['qty'];
        $subtotal = $qty * (float)$row['unit_price'];
        $discount = min($subtotal, $discountPerLine);
        $total = max(0, $subtotal - $discount);
        $tax = $lineNetTotal > 0 ? max(0, (float)$row['order_tax']) * ($total / $lineNetTotal) : 0;
        $serviceCharge = $lineNetTotal > 0 ? max(0, (float)$row['order_service_charge']) * ($total / $lineNetTotal) : 0;
        $netAfterTaxSc = max(0, $total - $tax - $serviceCharge);
        $hpp = $qty * (float)$row['unit_hpp'];
        $channelKey = oa_channel_key($row['channel_name']);
        $channelName = oa_channel_label($channelKey, $row['channel_name']);
        $channelId = (string)$row['sync_id'] . ':' . (string)$row['payment_id'];
        $itemKey = $key . ':' . $channelKey;
        if (!isset($channelTotals[$channelId])) $channelTotals[$channelId] = ['outlet_id' => 0, 'channel_key' => $channelKey, 'channel' => $channelName, 'payment_id' => (int)$row['payment_id'], 'total' => 0, 'tax' => 0, 'service_charge' => 0, 'net_after_tax_sc' => 0, 'total_hpp' => 0, 'qty' => 0, 'discount' => 0, 'subtotal' => 0, 'bills' => []];
        $channelTotals[$channelId]['total'] += $total; $channelTotals[$channelId]['tax'] += $tax; $channelTotals[$channelId]['service_charge'] += $serviceCharge; $channelTotals[$channelId]['net_after_tax_sc'] += $netAfterTaxSc; $channelTotals[$channelId]['total_hpp'] += $hpp; $channelTotals[$channelId]['qty'] += $qty; $channelTotals[$channelId]['discount'] += $discount; $channelTotals[$channelId]['subtotal'] += $subtotal; $channelTotals[$channelId]['bills'][$row['order_id']] = true;
        if (!isset($items[$itemKey])) $items[$itemKey] = ['outlet_name' => $row['outlet_name'], 'channel' => $channelName, 'menu_item_id' => (int)$row['menu_item_id'], 'name' => $row['menu_name'], 'qty' => 0, 'subtotal' => 0, 'discount' => 0, 'total' => 0, 'tax' => 0, 'service_charge' => 0, 'net_after_tax_sc' => 0, 'commission' => 0, 'net_after_commission' => 0, 'total_hpp' => 0, 'bills' => 0, 'bill_codes' => [], 'payment_methods' => [], 'bill_details' => []];
        $items[$itemKey]['channel_id'] = $channelId; $items[$itemKey]['qty'] += $qty; $items[$itemKey]['subtotal'] += $subtotal; $items[$itemKey]['discount'] += $discount; $items[$itemKey]['total'] += $total; $items[$itemKey]['tax'] += $tax; $items[$itemKey]['service_charge'] += $serviceCharge; $items[$itemKey]['net_after_tax_sc'] += $netAfterTaxSc; $items[$itemKey]['total_hpp'] += $hpp; $items[$itemKey]['bills']++;
        $billCode = trim((string)($row['order_code'] ?? ''));
        if ($billCode !== '' && !in_array($billCode, $items[$itemKey]['bill_codes'], true)) $items[$itemKey]['bill_codes'][] = $billCode;
        $rawPaymentMethod = trim((string)($row['channel_name'] ?? '')) ?: ('Payment ID ' . (int)$row['payment_id']);
        if (!in_array($rawPaymentMethod, $items[$itemKey]['payment_methods'], true)) $items[$itemKey]['payment_methods'][] = $rawPaymentMethod;
        $billDetailKey = $billCode !== '' ? $billCode : (string)$row['order_id'];
        $isMarkom = preg_match('/\b(kol|markom)\b/i', $billCode . ' ' . (string)($row['order_note'] ?? '') . ' ' . $rawPaymentMethod) === 1;
        if (!isset($items[$itemKey]['bill_details'][$billDetailKey])) $items[$itemKey]['bill_details'][$billDetailKey] = ['code' => $billCode !== '' ? $billCode : ('Order #' . $row['order_id']), 'payment_method' => $rawPaymentMethod, 'discount' => (float)$row['order_discount'], 'note' => (string)($row['order_note'] ?? ''), 'is_markom' => $isMarkom];
        $summary['qty'] += $qty; $summary['subtotal'] += $subtotal; $summary['discount'] += $discount; $summary['total'] += $total; $summary['tax'] += $tax; $summary['service_charge'] += $serviceCharge; $summary['net_after_tax_sc'] += $netAfterTaxSc; $summary['total_hpp'] += $hpp;
    }
}
foreach ($channelTotals as $channelId => &$channel) {
    $syncId = 0; $parts = explode(':', $channelId, 2); $syncId = (int)($parts[0] ?? 0);
    $adminOutletId = 0;
    foreach ($outlets as $outlet) if ((int)$outlet['sync_id'] === $syncId) { $adminOutletId = (int)$outlet['id']; break; }
    $channel['commission'] = $feeByOutletChannel[$adminOutletId . ':' . $channel['payment_id']] ?? 0;
    $channel['net_after_commission'] = max(0, $channel['net_after_tax_sc'] - $channel['commission']);
    $channel['hpp_percent'] = $channel['net_after_commission'] > 0 ? ($channel['total_hpp'] / $channel['net_after_commission']) * 100 : 0;
    $channel['bills'] = count($channel['bills']);
}
unset($channel);
foreach ($items as &$item) {
    $channel = $channelTotals[$item['channel_id']] ?? ['commission' => 0, 'total' => 0];
    $item['commission'] = $channel['net_after_tax_sc'] > 0 ? ($channel['commission'] * $item['net_after_tax_sc'] / $channel['net_after_tax_sc']) : 0;
    $item['net_after_commission'] = max(0, $item['net_after_tax_sc'] - $item['commission']);
    $item['hpp_percent'] = $item['net_after_commission'] > 0 ? ($item['total_hpp'] / $item['net_after_commission']) * 100 : 0;
    $item['bill_details'] = array_values($item['bill_details']);
    unset($item['channel_id']);
}
unset($item);
usort($items, function($a, $b) { return $b['total'] <=> $a['total']; });
$channelSummary = [];
foreach ($channelTotals as $channel) {
    $key = $channel['channel_key'];
    if (!isset($channelSummary[$key])) $channelSummary[$key] = ['channel_key' => $key, 'channel' => $channel['channel'], 'total' => 0, 'tax' => 0, 'service_charge' => 0, 'net_after_tax_sc' => 0, 'commission' => 0, 'net_after_commission' => 0, 'total_hpp' => 0, 'qty' => 0, 'subtotal' => 0, 'discount' => 0, 'bills' => 0];
    $channelSummary[$key]['total'] += $channel['total']; $channelSummary[$key]['tax'] += $channel['tax']; $channelSummary[$key]['service_charge'] += $channel['service_charge']; $channelSummary[$key]['net_after_tax_sc'] += $channel['net_after_tax_sc']; $channelSummary[$key]['commission'] += $channel['commission']; $channelSummary[$key]['total_hpp'] += $channel['total_hpp']; $channelSummary[$key]['qty'] += $channel['qty']; $channelSummary[$key]['subtotal'] += $channel['subtotal']; $channelSummary[$key]['discount'] += $channel['discount']; $channelSummary[$key]['bills'] += $channel['bills'];
}
foreach ($channelSummary as &$channel) {
    $channel['net_after_commission'] = max(0, $channel['net_after_tax_sc'] - $channel['commission']);
    $channel['hpp_percent'] = $channel['net_after_commission'] > 0 ? ($channel['total_hpp'] / $channel['net_after_commission']) * 100 : 0;
}
unset($channel);
$summary['channels'] = array_values($channelSummary);
$summary['commission'] = 0;
foreach ($summary['channels'] as $channel) $summary['commission'] += (float)$channel['commission'];
$summary['net_after_commission'] = max(0, $summary['net_after_tax_sc'] - $summary['commission']);
$summary['hpp_percent'] = $summary['net_after_commission'] > 0 ? ($summary['total_hpp'] / $summary['net_after_commission']) * 100 : 0;

if ($isDownload) {
    $rows = [];
    $rows[] = [ss_xlsx_cell('Operational Analysis', 'title')];
    $rows[] = [ss_xlsx_cell('Periode', 'metadata'), ss_xlsx_cell($start . ' s/d ' . $end, 'text')];
    $rows[] = [ss_xlsx_cell('Outlet', 'metadata'), ss_xlsx_cell(implode(', ', $selectedNames), 'text')];
    $rows[] = [''];
    $rows[] = [ss_xlsx_cell('RINGKASAN', 'section')];
    $rows[] = ['Metric', 'Nilai'];
    $rows[] = ['Total Subtotal', ss_xlsx_cell($summary['subtotal'], 'currency', 'number')];
    $rows[] = ['Total Diskon', ss_xlsx_cell($summary['discount'], 'currency', 'number')];
    $rows[] = ['Total Penjualan', ss_xlsx_cell($summary['total'], 'currency', 'number')];
    $rows[] = ['Total PB1', ss_xlsx_cell($summary['tax'], 'currency', 'number')];
    $rows[] = ['Total Service Charge', ss_xlsx_cell($summary['service_charge'], 'currency', 'number')];
    $rows[] = ['Komisi Online', ss_xlsx_cell($summary['commission'], 'currency', 'number')];
    $rows[] = ['Penjualan Setelah Potongan', ss_xlsx_cell($summary['net_after_commission'], 'currency', 'number')];
    $rows[] = ['Total HPP', ss_xlsx_cell($summary['total_hpp'], 'currency', 'number')];
    $rows[] = ['Average HPP', ss_xlsx_cell($summary['hpp_percent'] / 100, 'percent', 'number')];
    $rows[] = [''];
    $rows[] = [ss_xlsx_cell('RINGKASAN PER CHANNEL', 'section')];
    $rows[] = ['Channel', 'Total Penjualan', 'PB1', 'Service Charge', 'Komisi', 'Nett Setelah Potongan', 'Total HPP', 'Average HPP', 'Jumlah Bill'];
    foreach ($summary['channels'] as $channel) {
        $rows[] = [
            $channel['channel'],
            ss_xlsx_cell($channel['total'], 'currency', 'number'),
            ss_xlsx_cell($channel['tax'], 'currency', 'number'),
            ss_xlsx_cell($channel['service_charge'], 'currency', 'number'),
            ss_xlsx_cell($channel['commission'], 'currency', 'number'),
            ss_xlsx_cell($channel['net_after_commission'], 'currency', 'number'),
            ss_xlsx_cell($channel['total_hpp'], 'currency', 'number'),
            ss_xlsx_cell($channel['hpp_percent'] / 100, 'percent', 'number'),
            ss_xlsx_cell($channel['bills'], 'plain_number', 'number'),
        ];
    }
    $rows[] = [''];
    $rows[] = [ss_xlsx_cell('DETAIL ITEM TERJUAL', 'section')];
    $rows[] = ['No', 'Outlet', 'Channel', 'Metode Pembayaran', 'Bill', 'Nama Item', 'Qty', 'Subtotal', 'Diskon', 'Total', 'PB1', 'Service Charge', 'Komisi', 'Nett Setelah Potongan', 'Total HPP', '% HPP'];
    $number = 1;
    foreach ($items as $item) {
        $rows[] = [
            $number++,
            $item['outlet_name'],
            $item['channel'],
            implode(', ', $item['payment_methods']),
            implode(', ', $item['bill_codes']),
            $item['name'],
            ss_xlsx_cell($item['qty'], 'plain_number', 'number'),
            ss_xlsx_cell($item['subtotal'], 'currency', 'number'),
            ss_xlsx_cell($item['discount'], 'currency', 'number'),
            ss_xlsx_cell($item['total'], 'currency', 'number'),
            ss_xlsx_cell($item['tax'], 'currency', 'number'),
            ss_xlsx_cell($item['service_charge'], 'currency', 'number'),
            ss_xlsx_cell($item['commission'], 'currency', 'number'),
            ss_xlsx_cell($item['net_after_commission'], 'currency', 'number'),
            ss_xlsx_cell($item['total_hpp'], 'currency', 'number'),
            ss_xlsx_cell($item['hpp_percent'] / 100, 'percent', 'number'),
        ];
    }

    $downloadFilename = 'operational_analysis_' . $start . '_to_' . $end . '.xlsx';
    $storedName = 'operational_analysis_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
    $storedPath = ss_generated_files_dir() . '/' . $storedName;
    $detailHeaderRow = 21 + count($summary['channels']);
    ss_xlsx_write_file($storedPath, 'Operational Analysis', $rows, [
        'cols' => [7, 18, 16, 20, 24, 32, 12, 16, 16, 16, 14, 18, 16, 20, 16, 12],
        'freeze' => $detailHeaderRow,
        'autofilter' => 'A' . $detailHeaderRow . ':P' . count($rows),
    ]);
    $userId = $_SESSION['login']['id'] ?? null;
    ss_log_generated_file($db, $userId, 'operational_analysis_download', $downloadFilename, $storedPath, ['date_start' => $start, 'date_end' => $end, 'outlets' => $selectedIds], count($selectedIds) === 1 ? $selectedIds[0] : null);
    if ($franchiseDb) $franchiseDb->close();
    $db->close();
    ss_stream_file($storedPath, $downloadFilename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}

oa_json(['success' => 1, 'date_start' => $start, 'date_end' => $end, 'selected_outlets' => $selectedNames, 'outlet_count' => count($selectedIds), 'summary' => $summary, 'items' => array_values($items)]);
