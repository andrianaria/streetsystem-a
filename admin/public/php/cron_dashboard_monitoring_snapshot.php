<?php
/**
 * Daily cron for immutable weekly Dashboard Monitoring snapshots.
 * Example crontab: 15 1 * * * /usr/bin/php /var/www/html/RollRock/admin/public/php/cron_dashboard_monitoring_snapshot.php >> /var/log/RollRock-dashboard-monitoring.log 2>&1
 */
require_once __DIR__ . '/inc.func.php';
require_once __DIR__ . '/object/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("CLI only\n");
}

function monitoring_cli_arg($name, $default = null) {
    global $argv;
    foreach ($argv as $arg) {
        if (strpos($arg, '--' . $name . '=') === 0) return substr($arg, strlen($name) + 3);
    }
    return $default;
}

function monitoring_week_range(DateTimeImmutable $monthStart, $week) {
    $lastDay = (int)$monthStart->format('t');
    $startDay = (($week - 1) * 7) + 1;
    if ($startDay > $lastDay) return null;
    $endDay = $week === 4 ? $lastDay : min($startDay + 6, $lastDay);
    return [
        'start' => $monthStart->setDate((int)$monthStart->format('Y'), (int)$monthStart->format('m'), $startDay),
        'end' => $monthStart->setDate((int)$monthStart->format('Y'), (int)$monthStart->format('m'), $endDay),
    ];
}

function monitoring_inventory($db, $reviewDate) {
    $date = $db->real_escape_string($reviewDate);
    $sql = "SELECT COALESCE(SUM(sc.total_value), 0) AS total_value, COUNT(*) AS snapshot_count,
            MAX(COALESCE(sc.date_of_stock_taking, sc.stock_date)) AS latest_snapshot
        FROM stock_count sc
        JOIN (
            SELECT outlet_id, MAX(stock_id) AS stock_id
            FROM stock_count
            WHERE status = 'PUBLISHED' AND COALESCE(date_of_stock_taking, stock_date) <= '$date'
            GROUP BY outlet_id
        ) latest ON latest.stock_id = sc.stock_id
        WHERE sc.status = 'PUBLISHED'";
    $res = $db->query($sql);
    $row = $res ? $res->fetch_assoc() : null;
    $count = (int)($row['snapshot_count'] ?? 0);
    return [
        'value' => $count > 0 ? (float)$row['total_value'] : null,
        'count' => $count,
        'latest' => $row['latest_snapshot'] ?? null,
    ];
}

function monitoring_supplier_debt($db, $reviewDate) {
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

function monitoring_supplier_detail_rows($db, $reviewDate) {
    $date = $db->real_escape_string($reviewDate);
    $rows = [];
    $sql = "SELECT po.id, po.code, po.supplier_name, s.name AS supplier_master_name, po.total_bill,
            DATE(po.receiving_at) AS receiving_date, po.eta_date, TRIM(s.top) AS top_days,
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

$database = new Database();
$db = $database->getConnection();
$franchisor = $database->getFranchiseConnection();
if (!$db || !$franchisor) exit("Database connection failed\n");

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

$target = 150.0;
$setting = $db->query("SELECT debt_inventory_target_percent FROM dashboard_monitoring_setting WHERE setting_id = 1 LIMIT 1");
if ($setting && ($settingRow = $setting->fetch_assoc())) $target = (float)$settingRow['debt_inventory_target_percent'];
$todayValue = monitoring_cli_arg('date', date('Y-m-d'));
$today = DateTimeImmutable::createFromFormat('!Y-m-d', $todayValue) ?: new DateTimeImmutable('today');
$months = max(1, min(12, (int)monitoring_cli_arg('months', 3)));
$inserted = 0;
$skipped = 0;

for ($offset = $months - 1; $offset >= 0; $offset--) {
    $monthStart = $today->modify('first day of this month')->modify('-' . $offset . ' months');
    for ($week = 1; $week <= 4; $week++) {
        $range = monitoring_week_range($monthStart, $week);
        if (!$range || $range['end'] > $today) continue;
        $reviewDate = $range['end']->format('Y-m-d');
        $exists = $db->query("SELECT snapshot_id FROM dashboard_monitoring_snapshot WHERE review_date = '" . $db->real_escape_string($reviewDate) . "' LIMIT 1");
        if ($exists && $exists->num_rows > 0) { $skipped++; continue; }
        $inventory = monitoring_inventory($db, $reviewDate);
        $debt = monitoring_supplier_debt($franchisor, $reviewDate);
        $overdueRatio = $debt['debt'] > 0 ? $debt['overdue'] / $debt['debt'] * 100 : null;
        $debtInventoryRatio = ($inventory['value'] !== null && $inventory['value'] > 0) ? $debt['debt'] / $inventory['value'] * 100 : null;
        $status = $debtInventoryRatio === null ? ($debt['debt'] > 0 ? 'Perlu Cek' : null) : ($debtInventoryRatio <= $target ? 'Aman' : 'Risiko Tinggi');
        $stmt = $db->prepare("INSERT INTO dashboard_monitoring_snapshot
            (review_date, inventory_value, inventory_snapshot_count, inventory_latest_snapshot, supplier_debt, overdue_amount, po_count, overdue_po_count, overdue_ratio, debt_inventory_ratio, target_percent, risk_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('sdisddiiddds', $reviewDate, $inventory['value'], $inventory['count'], $inventory['latest'], $debt['debt'], $debt['overdue'], $debt['po_count'], $debt['overdue_po_count'], $overdueRatio, $debtInventoryRatio, $target, $status);
        if ($stmt->execute()) {
            $inserted++;
            $snapshotId = (int)$stmt->insert_id;
            $detailRows = monitoring_supplier_detail_rows($franchisor, $reviewDate);
            $detailStmt = $db->prepare("INSERT INTO dashboard_monitoring_snapshot_detail
                (snapshot_id, po_id, po_code, supplier_name, amount, receiving_date, eta_date, top_days, due_date, is_overdue)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($detailRows as $detail) {
                $supplierName = $detail['supplier_master_name'] ?: $detail['supplier_name'];
                $amount = (float)$detail['total_bill'];
                $topDays = preg_match('/^\d+$/', trim((string)$detail['top_days'])) ? (int)$detail['top_days'] : null;
                $isOverdue = (int)$detail['is_overdue'];
                $detailStmt->bind_param('iissdssisi', $snapshotId, $detail['id'], $detail['code'], $supplierName, $amount, $detail['receiving_date'], $detail['eta_date'], $topDays, $detail['due_date'], $isOverdue);
                $detailStmt->execute();
            }
            $detailStmt->close();
        }
        $stmt->close();
    }
}
$db->close();
$franchisor->close();
echo json_encode(['success' => 1, 'inserted' => $inserted, 'skipped' => $skipped, 'as_of' => $today->format('Y-m-d')]) . "\n";
