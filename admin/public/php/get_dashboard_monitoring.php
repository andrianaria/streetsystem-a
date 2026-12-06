<?php
include_once('inc.func.php');
include_once('object/database.php');

header('Content-Type: application/json; charset=UTF-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

function dashboard_monitoring_json($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['login'])) {
    dashboard_monitoring_json(['success' => 0, 'message' => 'Sesi login sudah berakhir.'], 401);
}

$roleId = (string)($_SESSION['login']['role_id'] ?? '');
if (!in_array($roleId, ['1', '5'], true)) {
    dashboard_monitoring_json(['success' => 0, 'message' => 'Menu hanya dapat diakses Finance & Admin.'], 403);
}

$database = new Database();
$db = $database->getConnection();
$franchisor = $database->getFranchiseConnection();
if (!$db || !$franchisor) {
    dashboard_monitoring_json(['success' => 0, 'message' => 'Koneksi database gagal.'], 500);
}

$db->query("CREATE TABLE IF NOT EXISTS dashboard_monitoring_setting (
    setting_id TINYINT UNSIGNED NOT NULL,
    debt_inventory_target_percent DECIMAL(7,2) NOT NULL DEFAULT 150.00,
    updated_by VARCHAR(100) DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->query("CREATE TABLE IF NOT EXISTS dashboard_monitoring_snapshot (
    snapshot_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    review_date DATE NOT NULL,
    inventory_value DECIMAL(18,2) DEFAULT NULL,
    inventory_snapshot_count INT UNSIGNED NOT NULL DEFAULT 0,
    inventory_latest_snapshot DATE DEFAULT NULL,
    supplier_debt DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    overdue_amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    po_count INT UNSIGNED NOT NULL DEFAULT 0,
    overdue_po_count INT UNSIGNED NOT NULL DEFAULT 0,
    overdue_ratio DECIMAL(9,4) DEFAULT NULL,
    debt_inventory_ratio DECIMAL(9,4) DEFAULT NULL,
    target_percent DECIMAL(7,2) NOT NULL DEFAULT 150.00,
    risk_status VARCHAR(30) DEFAULT NULL,
    captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (snapshot_id), UNIQUE KEY uq_dashboard_monitoring_snapshot_date (review_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->query("CREATE TABLE IF NOT EXISTS dashboard_monitoring_snapshot_detail (
    detail_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    snapshot_id BIGINT UNSIGNED NOT NULL,
    po_id BIGINT UNSIGNED DEFAULT NULL,
    po_code VARCHAR(45) NOT NULL,
    supplier_name VARCHAR(150) DEFAULT NULL,
    amount DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    receiving_date DATE DEFAULT NULL,
    eta_date DATE DEFAULT NULL,
    top_days INT UNSIGNED DEFAULT NULL,
    due_date DATE DEFAULT NULL,
    is_overdue TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (detail_id), KEY idx_dashboard_monitoring_detail_snapshot (snapshot_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $target = isset($payload['target_percent']) ? (float)$payload['target_percent'] : 150.0;
    if (!is_finite($target) || $target < 0 || $target > 1000) {
        dashboard_monitoring_json(['success' => 0, 'message' => 'Target rasio harus antara 0% sampai 1000%.'], 400);
    }
    $updatedBy = (string)($_SESSION['login']['name'] ?? $_SESSION['login']['user_id'] ?? 'system');
    $stmt = $db->prepare("INSERT INTO dashboard_monitoring_setting (setting_id, debt_inventory_target_percent, updated_by)
        VALUES (1, ?, ?) ON DUPLICATE KEY UPDATE debt_inventory_target_percent = VALUES(debt_inventory_target_percent), updated_by = VALUES(updated_by), updated_at = NOW()");
    $stmt->bind_param('ds', $target, $updatedBy);
    if (!$stmt->execute()) {
        $stmt->close();
        dashboard_monitoring_json(['success' => 0, 'message' => 'Target rasio gagal disimpan.'], 500);
    }
    $stmt->close();
    dashboard_monitoring_json(['success' => 1, 'target_percent' => round($target, 2), 'message' => 'Target rasio tersimpan.']);
}

$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$selectedOutlet = (int)($_GET['outlet_id'] ?? 0);

$setting = $db->query("SELECT debt_inventory_target_percent, updated_at FROM dashboard_monitoring_setting WHERE setting_id = 1 LIMIT 1");
$settingRow = $setting ? $setting->fetch_assoc() : null;
$targetPercent = isset($settingRow['debt_inventory_target_percent']) ? (float)$settingRow['debt_inventory_target_percent'] : 150.0;

$monthStart = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');
if (!$monthStart) dashboard_monitoring_json(['success' => 0, 'message' => 'Periode tidak valid.'], 400);

function dashboard_monitoring_range(DateTimeImmutable $monthStart, $week) {
    $lastDay = (int)$monthStart->format('t');
    $startDay = (($week - 1) * 7) + 1;
    if ($startDay > $lastDay) return null;
    $endDay = $week === 4 ? $lastDay : min($startDay + 6, $lastDay);
    return [
        'start' => $monthStart->setDate((int)$monthStart->format('Y'), (int)$monthStart->format('m'), $startDay),
        'end' => $monthStart->setDate((int)$monthStart->format('Y'), (int)$monthStart->format('m'), $endDay),
    ];
}

function dashboard_monitoring_month_label(DateTimeImmutable $date) {
    $months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $months[(int)$date->format('n')] . ' ' . $date->format('Y');
}

function dashboard_monitoring_date_label(DateTimeImmutable $date) {
    $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $date->format('d') . ' ' . $months[(int)$date->format('n')] . ' ' . $date->format('Y');
}

function dashboard_monitoring_sales_by_outlet($db, DateTimeImmutable $start, DateTimeImmutable $end) {
    $startValue = $start->format('Y-m-d 00:00:00');
    $endValue = $end->modify('+1 day')->format('Y-m-d 00:00:00');
    $stmt = $db->prepare("SELECT cfd.outlet_id,
            COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END), 0) AS gross_amount,
            COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.tax ELSE 0 END), 0) AS pb1_amount,
            COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.service_charge ELSE 0 END), 0) AS service_amount,
            COALESCE(SUM(CASE WHEN c.is_fee = TRUE THEN cfd.amount ELSE 0 END), 0) AS fee_amount
        FROM cash_flow_daily cfd
        LEFT JOIN category c ON c.category_id = cfd.category_id
        WHERE cfd.cash_date >= ? AND cfd.cash_date < ?
        GROUP BY cfd.outlet_id");
    $stmt->bind_param('ss', $startValue, $endValue);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $gross = (float)$row['gross_amount'];
        $pb1 = (float)$row['pb1_amount'];
        $service = (float)$row['service_amount'];
        $fee = (float)$row['fee_amount'];
        $rows[(int)$row['outlet_id']] = $gross - $pb1 - $service - $fee;
    }
    $stmt->close();
    return $rows;
}

function dashboard_monitoring_sales_ranges_by_outlet($db, $ranges) {
    if (!$ranges) return [];
    $select = [];
    $minStart = null;
    $maxEnd = null;
    foreach ($ranges as $key => $range) {
        if (!$range) continue;
        $start = $range['start']->format('Y-m-d 00:00:00');
        $end = $range['end']->modify('+1 day')->format('Y-m-d 00:00:00');
        $startEsc = $db->real_escape_string($start);
        $endEsc = $db->real_escape_string($end);
        $select[] = "COALESCE(SUM(CASE WHEN cfd.cash_date >= '$startEsc' AND cfd.cash_date < '$endEsc' THEN
            (CASE WHEN cfd.category_id = 1 THEN cfd.amount - cfd.tax - cfd.service_charge ELSE 0 END)
            - (CASE WHEN c.is_fee = TRUE THEN cfd.amount ELSE 0 END)
            ELSE 0 END), 0) AS `" . preg_replace('/[^a-zA-Z0-9_]/', '_', $key) . "`";
        if ($minStart === null || $start < $minStart) $minStart = $start;
        if ($maxEnd === null || $end > $maxEnd) $maxEnd = $end;
    }
    if (!$select || $minStart === null || $maxEnd === null) return [];
    $minStartEsc = $db->real_escape_string($minStart);
    $maxEndEsc = $db->real_escape_string($maxEnd);
    $sql = "SELECT cfd.outlet_id, " . implode(', ', $select) . "
        FROM cash_flow_daily cfd
        LEFT JOIN category c ON c.category_id = cfd.category_id
        WHERE cfd.cash_date >= '$minStartEsc' AND cfd.cash_date < '$maxEndEsc'
        GROUP BY cfd.outlet_id";
    $result = $db->query($sql);
    $rows = [];
    if ($result) while ($row = $result->fetch_assoc()) {
        $outletId = (int)$row['outlet_id'];
        $rows[$outletId] = [];
        foreach ($ranges as $key => $_range) {
            $safeKey = preg_replace('/[^a-zA-Z0-9_]/', '_', $key);
            $rows[$outletId][$key] = (float)($row[$safeKey] ?? 0);
        }
    }
    return $rows;
}

function dashboard_monitoring_sales_change($current, $comparison) {
    if ($current === null || $comparison === null || (float)$comparison == 0.0) return null;
    return (($current - $comparison) / abs($comparison)) * 100;
}

function dashboard_monitoring_sales_direction($change) {
    if ($change === null || abs((float)$change) < 0.005) return 'flat';
    return $change > 0 ? 'up' : 'down';
}

function dashboard_monitoring_inventory($db, $reviewDate, $outletId) {
    $date = $db->real_escape_string($reviewDate);
    $outletFilter = $outletId > 0 ? " AND sc.outlet_id = " . (int)$outletId : '';
    $sql = "SELECT COALESCE(SUM(sc.total_value), 0) AS total_value, COUNT(*) AS snapshot_count,
            MAX(COALESCE(sc.date_of_stock_taking, sc.stock_date)) AS latest_snapshot
        FROM stock_count sc
        JOIN (
            SELECT outlet_id, MAX(stock_id) AS stock_id
            FROM stock_count
            WHERE status = 'PUBLISHED'
              AND COALESCE(date_of_stock_taking, stock_date) <= '$date'
              $outletFilter
            GROUP BY outlet_id
        ) latest ON latest.stock_id = sc.stock_id
        WHERE sc.status = 'PUBLISHED' $outletFilter";
    $res = $db->query($sql);
    $row = $res ? $res->fetch_assoc() : null;
    $count = (int)($row['snapshot_count'] ?? 0);
    return [
        'value' => $count > 0 ? (float)$row['total_value'] : null,
        'snapshot_count' => $count,
        'latest_snapshot' => $row['latest_snapshot'] ?? null,
    ];
}

function dashboard_monitoring_supplier_debt($db, $reviewDate) {
    $date = $db->real_escape_string($reviewDate);
    $sql = "SELECT
            COALESCE(SUM(po.total_bill), 0) AS debt,
            COALESCE(SUM(CASE WHEN TRIM(COALESCE(s.top, '')) REGEXP '^[0-9]+$'
                AND DATE_ADD(COALESCE(DATE(po.receiving_at), po.eta_date, DATE(po.ordered_at)), INTERVAL CAST(s.top AS UNSIGNED) DAY) < '$date'
                THEN po.total_bill ELSE 0 END), 0) AS overdue,
            COUNT(*) AS po_count,
            COALESCE(SUM(CASE WHEN TRIM(COALESCE(s.top, '')) REGEXP '^[0-9]+$'
                AND DATE_ADD(COALESCE(DATE(po.receiving_at), po.eta_date, DATE(po.ordered_at)), INTERVAL CAST(s.top AS UNSIGNED) DAY) < '$date'
                THEN 1 ELSE 0 END), 0) AS overdue_po_count
        FROM purchase_order po
        LEFT JOIN supplier s ON s.id = po.supplier_id
        WHERE po.ordered_at < DATE_ADD('$date', INTERVAL 1 DAY)
          AND LOWER(COALESCE(po.receiving_status, '')) = 'completed'
          AND LOWER(COALESCE(po.payment_status, '')) <> 'finished'
          AND LOWER(COALESCE(po.document_status, '')) NOT IN ('void', 'cancelled')";
    $res = $db->query($sql);
    $row = $res ? $res->fetch_assoc() : null;
    return [
        'debt' => (float)($row['debt'] ?? 0),
        'overdue' => (float)($row['overdue'] ?? 0),
        'po_count' => (int)($row['po_count'] ?? 0),
        'overdue_po_count' => (int)($row['overdue_po_count'] ?? 0),
    ];
}

function dashboard_monitoring_saved_snapshot($db, $reviewDate) {
    $date = $db->real_escape_string($reviewDate);
    $res = $db->query("SELECT * FROM dashboard_monitoring_snapshot WHERE review_date = '$date' LIMIT 1");
    return $res && $res->num_rows > 0 ? $res->fetch_assoc() : null;
}

function dashboard_monitoring_live_detail_rows($db, $reviewDate) {
    $date = $db->real_escape_string($reviewDate);
    $rows = [];
    $sql = "SELECT po.id AS po_id, po.code AS po_code, COALESCE(s.name, po.supplier_name) AS supplier_name,
            po.total_bill AS amount, DATE(po.receiving_at) AS receiving_date, po.eta_date,
            TRIM(s.top) AS top_days,
            DATE_ADD(COALESCE(DATE(po.receiving_at), po.eta_date, DATE(po.ordered_at)), INTERVAL CAST(s.top AS UNSIGNED) DAY) AS due_date,
            CASE WHEN TRIM(COALESCE(s.top, '')) REGEXP '^[0-9]+$'
                AND DATE_ADD(COALESCE(DATE(po.receiving_at), po.eta_date, DATE(po.ordered_at)), INTERVAL CAST(s.top AS UNSIGNED) DAY) < '$date' THEN 1 ELSE 0 END AS is_overdue
        FROM purchase_order po
        LEFT JOIN supplier s ON s.id = po.supplier_id
        WHERE po.ordered_at < DATE_ADD('$date', INTERVAL 1 DAY)
          AND LOWER(COALESCE(po.receiving_status, '')) = 'completed'
          AND LOWER(COALESCE(po.payment_status, '')) <> 'finished'
          AND LOWER(COALESCE(po.document_status, '')) NOT IN ('void', 'cancelled')
        ORDER BY is_overdue DESC, due_date ASC, po.ordered_at ASC, po.id ASC";
    $res = $db->query($sql);
    if ($res) while ($row = $res->fetch_assoc()) $rows[] = $row;
    return $rows;
}

$detailAction = strtolower(trim((string)($_GET['action'] ?? '')));
if ($detailAction === 'detail') {
    $detailDate = trim((string)($_GET['review_date'] ?? ''));
    $detailType = strtolower(trim((string)($_GET['type'] ?? 'debt')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $detailDate)) dashboard_monitoring_json(['success' => 0, 'message' => 'Tanggal snapshot tidak valid.'], 400);
    $rows = [];
    $snapshotDate = $db->real_escape_string($detailDate);
    $snapshotRes = $db->query("SELECT snapshot_id FROM dashboard_monitoring_snapshot WHERE review_date = '$snapshotDate' LIMIT 1");
    if ($snapshotRes && $snapshotRes->num_rows > 0) {
        $snapshot = $snapshotRes->fetch_assoc();
        $where = $detailType === 'overdue' ? ' AND is_overdue = 1' : '';
        $detailRes = $db->query("SELECT po_id, po_code, supplier_name, amount, receiving_date, eta_date, top_days, due_date, is_overdue
            FROM dashboard_monitoring_snapshot_detail WHERE snapshot_id = " . (int)$snapshot['snapshot_id'] . $where . " ORDER BY is_overdue DESC, due_date ASC, po_code ASC");
        if ($detailRes) while ($row = $detailRes->fetch_assoc()) $rows[] = $row;
    } else {
        $rows = dashboard_monitoring_live_detail_rows($franchisor, $detailDate);
        if ($detailType === 'overdue') $rows = array_values(array_filter($rows, function($row) { return (int)$row['is_overdue'] === 1; }));
    }
    $db->close();
    $franchisor->close();
    dashboard_monitoring_json(['success' => 1, 'review_date' => $detailDate, 'type' => $detailType, 'rows' => $rows]);
}

$today = new DateTimeImmutable('today');
$rows = [];
$currentWeek = null;
for ($week = 1; $week <= 4; $week++) {
    $range = dashboard_monitoring_range($monthStart, $week);
    if (!$range) continue;
    $reviewDate = $range['end'];
    $isCurrent = $monthStart->format('Y-m') === $today->format('Y-m') && $today >= $range['start'] && $today <= $range['end'];
    if ($isCurrent) $currentWeek = $week;
    $isFuture = !$isCurrent && $reviewDate > $today;
    $asOfDate = $isCurrent ? $today : $reviewDate;
    $saved = !$isFuture ? dashboard_monitoring_saved_snapshot($db, $reviewDate->format('Y-m-d')) : null;
    if ($saved) {
        $inventory = ['value' => $saved['inventory_value'] === null ? null : (float)$saved['inventory_value'], 'snapshot_count' => (int)$saved['inventory_snapshot_count'], 'latest_snapshot' => $saved['inventory_latest_snapshot']];
        $debt = ['debt' => (float)$saved['supplier_debt'], 'overdue' => (float)$saved['overdue_amount'], 'po_count' => (int)$saved['po_count'], 'overdue_po_count' => (int)$saved['overdue_po_count']];
        $ratioOverdue = $saved['overdue_ratio'] === null ? null : (float)$saved['overdue_ratio'];
        $ratioDebtInventory = $saved['debt_inventory_ratio'] === null ? null : (float)$saved['debt_inventory_ratio'];
        $status = $saved['risk_status'] ?: null;
        $snapshotSource = 'Tersimpan ' . $saved['captured_at'];
    } else {
        $inventory = $isFuture ? ['value' => null, 'snapshot_count' => 0, 'latest_snapshot' => null] : dashboard_monitoring_inventory($db, $asOfDate->format('Y-m-d'), $selectedOutlet);
        $debt = $isFuture ? ['debt' => null, 'overdue' => null, 'po_count' => 0, 'overdue_po_count' => 0] : dashboard_monitoring_supplier_debt($franchisor, $asOfDate->format('Y-m-d'));
        $ratioOverdue = $debt['debt'] > 0 ? ($debt['overdue'] / $debt['debt'] * 100) : null;
        $ratioDebtInventory = ($inventory['value'] !== null && $inventory['value'] > 0) ? ($debt['debt'] / $inventory['value'] * 100) : null;
        $status = null;
        if ($ratioDebtInventory !== null) $status = $ratioDebtInventory <= $targetPercent ? 'Aman' : 'Risiko Tinggi';
        elseif ($debt['debt'] > 0) $status = 'Perlu Cek';
        $snapshotSource = $isFuture ? null : 'Belum disimpan';
    }
    $rows[] = [
        'week' => $week,
        'review_date' => $reviewDate->format('Y-m-d'),
        'review_label' => dashboard_monitoring_date_label($reviewDate),
        'data_as_of' => $asOfDate->format('Y-m-d'),
        'data_as_of_label' => dashboard_monitoring_date_label($asOfDate),
        'is_future' => $isFuture,
        'snapshot_source' => $snapshotSource,
        'period_start' => $range['start']->format('Y-m-d'),
        'period_end' => $range['end']->format('Y-m-d'),
        'is_current' => $isCurrent,
        'inventory_value' => $inventory['value'],
        'inventory_snapshot_count' => $inventory['snapshot_count'],
        'inventory_latest_snapshot' => $inventory['latest_snapshot'],
        'supplier_debt' => $debt['debt'],
        'overdue_amount' => $debt['overdue'],
        'po_count' => $debt['po_count'],
        'overdue_po_count' => $debt['overdue_po_count'] ?? 0,
        'overdue_ratio' => $ratioOverdue,
        'debt_inventory_ratio' => $ratioDebtInventory,
        'risk_status' => $status,
    ];
}

$outletRows = [];
$outletResult = $db->query("SELECT id, name FROM outlet WHERE status = 'ACTIVE' ORDER BY name ASC");
if ($outletResult) while ($outlet = $outletResult->fetch_assoc()) {
    $outletRows[(int)$outlet['id']] = [
        'id' => (int)$outlet['id'],
        'name' => $outlet['name'],
    ];
}

$salesRanges = [];
for ($week = 1; $week <= 4; $week++) {
    $range = dashboard_monitoring_range($monthStart, $week);
    if (!$range) continue;
    $isCurrent = $monthStart->format('Y-m') === $today->format('Y-m') && $today >= $range['start'] && $today <= $range['end'];
    $isFuture = !$isCurrent && $range['end'] > $today;
    $salesRanges['current_' . $week] = $isFuture ? null : [
        'start' => $range['start'],
        'end' => $isCurrent && $today < $range['end'] ? $today : $range['end'],
    ];
    $salesRanges['previous_month_' . $week] = dashboard_monitoring_range($monthStart->modify('-1 month'), $week);
    $salesRanges['previous_year_' . $week] = dashboard_monitoring_range($monthStart->modify('-1 year'), $week);
}
$salesByRange = dashboard_monitoring_sales_ranges_by_outlet($db, $salesRanges);

$salesWeekly = [];
for ($week = 1; $week <= 4; $week++) {
    $currentRange = dashboard_monitoring_range($monthStart, $week);
    if (!$currentRange) continue;
    $previousMonthRange = dashboard_monitoring_range($monthStart->modify('-1 month'), $week);
    $previousYearRange = dashboard_monitoring_range($monthStart->modify('-1 year'), $week);
    $isCurrent = $monthStart->format('Y-m') === $today->format('Y-m') && $today >= $currentRange['start'] && $today <= $currentRange['end'];
    $isFuture = !$isCurrent && $currentRange['end'] > $today;
    $currentEnd = $isCurrent && $today < $currentRange['end'] ? $today : $currentRange['end'];
    $currentSales = $isFuture ? [] : [];
    $previousMonthSales = [];
    $previousYearSales = [];
    foreach ($salesByRange as $outletId => $rangeValues) {
        $currentSales[$outletId] = $rangeValues['current_' . $week] ?? 0;
        $previousMonthSales[$outletId] = $rangeValues['previous_month_' . $week] ?? 0;
        $previousYearSales[$outletId] = $rangeValues['previous_year_' . $week] ?? 0;
    }
    $details = [];
    $totalCurrent = $totalPreviousMonth = $totalPreviousYear = 0.0;
    foreach ($outletRows as $outletId => $outlet) {
        $current = $isFuture ? null : (float)($currentSales[$outletId] ?? 0);
        $previousMonth = (float)($previousMonthSales[$outletId] ?? 0);
        $previousYear = (float)($previousYearSales[$outletId] ?? 0);
        $mom = dashboard_monitoring_sales_change($current, $previousMonth);
        $yoy = dashboard_monitoring_sales_change($current, $previousYear);
        $details[] = [
            'outlet_id' => $outletId,
            'outlet_name' => $outlet['name'],
            'current' => $current,
            'previous_month' => $previousMonth,
            'previous_year' => $previousYear,
            'mom_percent' => $mom,
            'mom_direction' => dashboard_monitoring_sales_direction($mom),
            'yoy_percent' => $yoy,
            'yoy_direction' => dashboard_monitoring_sales_direction($yoy),
        ];
        if ($current !== null) $totalCurrent += $current;
        $totalPreviousMonth += $previousMonth;
        $totalPreviousYear += $previousYear;
    }
    $totalMom = dashboard_monitoring_sales_change($isFuture ? null : $totalCurrent, $totalPreviousMonth);
    $totalYoy = dashboard_monitoring_sales_change($isFuture ? null : $totalCurrent, $totalPreviousYear);
    $salesWeekly[] = [
        'week' => $week,
        'period_start' => $currentRange['start']->format('Y-m-d'),
        'period_end' => $currentRange['end']->format('Y-m-d'),
        'current_period_end' => $isCurrent ? $currentEnd->format('Y-m-d') : $currentRange['end']->format('Y-m-d'),
        'is_current' => $isCurrent,
        'is_future' => $isFuture,
        'current' => $isFuture ? null : $totalCurrent,
        'previous_month' => $totalPreviousMonth,
        'previous_year' => $totalPreviousYear,
        'mom_percent' => $totalMom,
        'mom_direction' => dashboard_monitoring_sales_direction($totalMom),
        'yoy_percent' => $totalYoy,
        'yoy_direction' => dashboard_monitoring_sales_direction($totalYoy),
        'details' => $details,
    ];
}

$salesTotalDetails = [];
$salesTotalCurrent = 0.0;
$salesTotalPreviousMonth = 0.0;
$salesTotalPreviousYear = 0.0;
foreach ($outletRows as $outletId => $outlet) {
    $current = 0.0;
    $previousMonth = 0.0;
    $previousYear = 0.0;
    $hasCurrent = false;
    foreach ($salesWeekly as $weekRow) {
        if ($weekRow['current'] !== null) {
            $hasCurrent = true;
            $weekDetail = null;
            foreach ($weekRow['details'] as $detail) {
                if ((int)$detail['outlet_id'] === (int)$outletId) {
                    $weekDetail = $detail;
                    break;
                }
            }
            $current += (float)($weekDetail['current'] ?? 0);
        }
        foreach ($weekRow['details'] as $detail) {
            if ((int)$detail['outlet_id'] === (int)$outletId) {
                $previousMonth += (float)$detail['previous_month'];
                $previousYear += (float)$detail['previous_year'];
                break;
            }
        }
    }
    $detailMom = dashboard_monitoring_sales_change($hasCurrent ? $current : null, $previousMonth);
    $detailYoy = dashboard_monitoring_sales_change($hasCurrent ? $current : null, $previousYear);
    $salesTotalDetails[] = [
        'outlet_id' => $outletId,
        'outlet_name' => $outlet['name'],
        'current' => $hasCurrent ? $current : null,
        'previous_month' => $previousMonth,
        'previous_year' => $previousYear,
        'mom_percent' => $detailMom,
        'mom_direction' => dashboard_monitoring_sales_direction($detailMom),
        'yoy_percent' => $detailYoy,
        'yoy_direction' => dashboard_monitoring_sales_direction($detailYoy),
    ];
    if ($hasCurrent) $salesTotalCurrent += $current;
    $salesTotalPreviousMonth += $previousMonth;
    $salesTotalPreviousYear += $previousYear;
}
$totalMom = dashboard_monitoring_sales_change($salesTotalCurrent, $salesTotalPreviousMonth);
$totalYoy = dashboard_monitoring_sales_change($salesTotalCurrent, $salesTotalPreviousYear);
$salesTotal = [
    'current' => $salesTotalCurrent,
    'previous_month' => $salesTotalPreviousMonth,
    'previous_year' => $salesTotalPreviousYear,
    'mom_percent' => $totalMom,
    'mom_direction' => dashboard_monitoring_sales_direction($totalMom),
    'yoy_percent' => $totalYoy,
    'yoy_direction' => dashboard_monitoring_sales_direction($totalYoy),
    'details' => $salesTotalDetails,
];

$db->close();
$franchisor->close();
dashboard_monitoring_json([
    'success' => 1,
    'month' => $monthStart->format('Y-m'),
    'month_label' => dashboard_monitoring_month_label($monthStart),
    'target_percent' => $targetPercent,
    'current_week' => $currentWeek,
    'sales_total' => $salesTotal,
    'sales_weekly' => $salesWeekly,
    'rows' => $rows,
]);
