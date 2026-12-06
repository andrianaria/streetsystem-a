<?php
include_once('inc.func.php');
include_once('object/database.php');
include_once('lib/budget_periods.php');

header('Content-Type: application/json; charset=UTF-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

function purchasing_budget_json($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['login'])) {
    purchasing_budget_json(['success' => 0, 'message' => 'Sesi login sudah berakhir.'], 401);
}

$roleId = (string)($_SESSION['login']['role_id'] ?? '');
if (!in_array($roleId, ['1', '5'], true)) {
    purchasing_budget_json(['success' => 0, 'message' => 'Menu hanya dapat diakses Finance & Admin.'], 403);
}

$database = new Database();
$db = $database->getConnection();
$dbFranchisor = $database->getFranchiseConnection();
if (!$db || !$dbFranchisor) {
    purchasing_budget_json(['success' => 0, 'message' => 'Koneksi database gagal.'], 500);
}

$createTable = "CREATE TABLE IF NOT EXISTS purchasing_budget_setting (
    setting_id TINYINT UNSIGNED NOT NULL,
    budget_percent DECIMAL(7,2) NOT NULL DEFAULT 100.00,
    updated_by VARCHAR(100) DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
if (!$db->query($createTable)) {
    purchasing_budget_json(['success' => 0, 'message' => 'Tabel pengaturan budget tidak dapat disiapkan.'], 500);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'POST') {
    $payload = json_decode(file_get_contents('php://input'), true);
    $percent = isset($payload['budget_percent']) ? (float)$payload['budget_percent'] : (float)($_POST['budget_percent'] ?? 100);
    if (!is_finite($percent) || $percent < 0 || $percent > 300) {
        purchasing_budget_json(['success' => 0, 'message' => 'Persentase budget harus antara 0% sampai 300%.'], 400);
    }
    $percent = round($percent, 2);
    $updatedBy = (string)($_SESSION['login']['name'] ?? $_SESSION['login']['user_id'] ?? 'system');
    $statement = $db->prepare("INSERT INTO purchasing_budget_setting (setting_id, budget_percent, updated_by)
        VALUES (1, ?, ?)
        ON DUPLICATE KEY UPDATE budget_percent = VALUES(budget_percent), updated_by = VALUES(updated_by), updated_at = NOW()");
    $statement->bind_param('ds', $percent, $updatedBy);
    if (!$statement->execute()) {
        $statement->close();
        purchasing_budget_json(['success' => 0, 'message' => 'Persentase budget gagal disimpan.'], 500);
    }
    $statement->close();
    purchasing_budget_json(['success' => 1, 'budget_percent' => $percent, 'message' => 'Persentase budget tersimpan.']);
}

$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}

$setting = $db->query("SELECT budget_percent, updated_at FROM purchasing_budget_setting WHERE setting_id = 1 LIMIT 1");
$settingRow = $setting ? $setting->fetch_assoc() : null;
$budgetPercent = isset($settingRow['budget_percent']) ? (float)$settingRow['budget_percent'] : 100.0;

$selectedMonth = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');
if (!$selectedMonth) {
    purchasing_budget_json(['success' => 0, 'message' => 'Periode tidak valid.'], 400);
}
$previousMonth = $selectedMonth->modify('-1 month');
$today = new DateTimeImmutable('today');

function purchasing_budget_week_range(DateTimeImmutable $monthStart, $week) {
    return RollRock_budget_period_range($monthStart, $week, 1);
}

function purchasing_budget_range_label($range) {
    if (!$range) return '-';
    $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $startMonth = $months[(int)$range['start']->format('n')];
    $endMonth = $months[(int)$range['end']->format('n')];
    return $range['start']->format('d') . ' ' . $startMonth . ' - ' . $range['end']->format('d') . ' ' . $endMonth . ' ' . $range['end']->format('Y');
}

function purchasing_budget_month_label(DateTimeImmutable $date) {
    $months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $months[(int)$date->format('n')] . ' ' . $date->format('Y');
}

function purchasing_budget_sales_total($db, $range) {
    if (!$range) return ['amount' => 0.0, 'count' => 0];
    $start = $range['start']->format('Y-m-d 00:00:00');
    $end = $range['end']->modify('+1 day')->format('Y-m-d 00:00:00');
    $statement = $db->prepare("SELECT COALESCE(SUM(COALESCE(so.subtotal_nett, so.total_bill - COALESCE(so.shipping_charges, 0))), 0) AS amount,
            COUNT(*) AS order_count
        FROM sales_order so
        WHERE so.ordered_at >= ? AND so.ordered_at < ?
          AND LOWER(COALESCE(so.payment_status, '')) = 'finished'
          AND LOWER(COALESCE(so.order_status, '')) <> 'cancelled'");
    $statement->bind_param('ss', $start, $end);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return ['amount' => (float)($row['amount'] ?? 0), 'count' => (int)($row['order_count'] ?? 0)];
}

function purchasing_budget_po_total($db, $range) {
    if (!$range) return ['amount' => 0.0, 'count' => 0];
    $start = $range['start']->format('Y-m-d 00:00:00');
    $end = $range['end']->modify('+1 day')->format('Y-m-d 00:00:00');
    $statement = $db->prepare("SELECT COALESCE(SUM(COALESCE(po.total_bill, 0)), 0) AS amount,
            COUNT(*) AS po_count
        FROM purchase_order po
        WHERE po.ordered_at >= ? AND po.ordered_at < ?
          AND LOWER(COALESCE(po.document_status, '')) <> 'void'");
    $statement->bind_param('ss', $start, $end);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    return ['amount' => (float)($row['amount'] ?? 0), 'count' => (int)($row['po_count'] ?? 0)];
}

$rows = [];
$currentWeekNumber = null;
$totalLastMonthSales = 0.0;
$totalPreviousWeekSales = 0.0;
$totalCurrentSales = 0.0;
$totalLastMonthBudget = 0.0;
$totalPreviousWeekBudget = 0.0;
$totalCurrentPo = 0.0;
$totalCurrentPoCount = 0;
$totalCurrentSalesCount = 0;
$hasCurrentSales = false;
$hasCurrentPo = false;
for ($week = 1; $week <= 4; $week++) {
    $currentRange = purchasing_budget_week_range($selectedMonth, $week);
    $lastMonthRange = purchasing_budget_week_range($previousMonth, $week);
    $previousRange = $week === 1
        ? purchasing_budget_week_range($previousMonth, 4)
        : purchasing_budget_week_range($selectedMonth, $week - 1);
    $isCurrent = $selectedMonth->format('Y-m') === $today->format('Y-m')
        && $currentRange
        && $today >= $currentRange['start']
        && $today <= $currentRange['end'];
    if ($isCurrent) {
        $currentWeekNumber = $week;
    }
    $isComplete = $currentRange && $currentRange['end'] < $today;
    $lastMonthSales = purchasing_budget_sales_total($dbFranchisor, $lastMonthRange);
    $previousSales = purchasing_budget_sales_total($dbFranchisor, $previousRange);
    // Keep the active week's SO and purchasing visible as running totals through today.
    $currentSalesRange = $currentRange;
    if ($isCurrent && $currentRange && $today < $currentRange['end']) {
        $currentSalesRange['end'] = $today;
    }
    $currentSales = ($isComplete || $isCurrent) ? purchasing_budget_sales_total($dbFranchisor, $currentSalesRange) : null;
    $currentPoRange = $currentRange;
    if ($isCurrent && $currentRange && $today < $currentRange['end']) {
        $currentPoRange['end'] = $today;
    }
    $currentPo = ($isComplete || $isCurrent) ? purchasing_budget_po_total($dbFranchisor, $currentPoRange) : null;
    $budgetLastMonth = $lastMonthSales['amount'] * $budgetPercent / 100;
    $budgetPreviousWeek = $previousSales['amount'] * $budgetPercent / 100;

    $totalLastMonthSales += $lastMonthSales['amount'];
    $totalPreviousWeekSales += $previousSales['amount'];
    $totalLastMonthBudget += $budgetLastMonth;
    $totalPreviousWeekBudget += $budgetPreviousWeek;
    if ($currentSales !== null) {
        $hasCurrentSales = true;
        $totalCurrentSales += $currentSales['amount'];
        $totalCurrentSalesCount += $currentSales['count'];
    }
    if ($currentPo !== null) {
        $hasCurrentPo = true;
        $totalCurrentPo += $currentPo['amount'];
        $totalCurrentPoCount += $currentPo['count'];
    }

    $rows[] = [
        'week' => $week,
        'period' => purchasing_budget_range_label($currentRange),
        'last_month_period' => purchasing_budget_range_label($lastMonthRange),
        'previous_period' => purchasing_budget_range_label($previousRange),
        'current_sales_period' => $currentSales === null ? purchasing_budget_range_label($currentRange) : purchasing_budget_range_label($currentSalesRange),
        'status' => $isCurrent ? 'Sedang berjalan' : ($isComplete ? 'Selesai' : 'Belum dimulai'),
        'is_complete' => $isComplete,
        'is_current' => $isCurrent,
        'last_month_sales' => $lastMonthSales['amount'],
        'last_month_order_count' => $lastMonthSales['count'],
        'previous_week_sales' => $previousSales['amount'],
        'previous_week_order_count' => $previousSales['count'],
        'current_sales' => $currentSales === null ? null : $currentSales['amount'],
        'current_order_count' => $currentSales === null ? null : $currentSales['count'],
        'budget_last_month' => $budgetLastMonth,
        'budget_previous_week' => $budgetPreviousWeek,
        'current_po' => $currentPo === null ? null : $currentPo['amount'],
        'current_po_count' => $currentPo === null ? null : $currentPo['count'],
        'current_po_percent_last_month_budget' => ($currentPo !== null && $budgetLastMonth > 0) ? ($currentPo['amount'] / $budgetLastMonth * 100) : null,
        'current_po_percent_previous_week_budget' => ($currentPo !== null && $budgetPreviousWeek > 0) ? ($currentPo['amount'] / $budgetPreviousWeek * 100) : null,
    ];
}

$totalCurrentPoValue = $hasCurrentPo ? $totalCurrentPo : null;
$totalCurrentSalesValue = $hasCurrentSales ? $totalCurrentSales : null;
$totalPercentLastMonthBudget = ($totalCurrentPoValue !== null && $totalLastMonthBudget > 0)
    ? ($totalCurrentPoValue / $totalLastMonthBudget * 100) : null;
$totalPercentPreviousWeekBudget = ($totalCurrentPoValue !== null && $totalPreviousWeekBudget > 0)
    ? ($totalCurrentPoValue / $totalPreviousWeekBudget * 100) : null;
$totalBudgetStatus = $totalCurrentPoValue === null
    ? 'Belum ada PO'
    : (($totalPercentLastMonthBudget !== null && $totalPercentLastMonthBudget <= 100
        && $totalPercentPreviousWeekBudget !== null && $totalPercentPreviousWeekBudget <= 100)
        ? 'Dalam budget ' . rtrim(rtrim(number_format($budgetPercent, 2, '.', ''), '0'), '.') . '%'
        : 'Melebihi budget ' . rtrim(rtrim(number_format($budgetPercent, 2, '.', ''), '0'), '.') . '%');
$total = [
    'last_month_sales' => $totalLastMonthSales,
    'previous_week_sales' => $totalPreviousWeekSales,
    'current_sales' => $totalCurrentSalesValue,
    'current_order_count' => $hasCurrentSales ? $totalCurrentSalesCount : null,
    'budget_last_month' => $totalLastMonthBudget,
    'budget_previous_week' => $totalPreviousWeekBudget,
    'current_po' => $totalCurrentPoValue,
    'current_po_count' => $hasCurrentPo ? $totalCurrentPoCount : null,
    'current_po_percent_last_month_budget' => $totalPercentLastMonthBudget,
    'current_po_percent_previous_week_budget' => $totalPercentPreviousWeekBudget,
    'budget_status' => $totalBudgetStatus,
];

$db->close();
$dbFranchisor->close();
purchasing_budget_json([
    'success' => 1,
    'month' => $selectedMonth->format('Y-m'),
    'month_label' => purchasing_budget_month_label($selectedMonth),
    'previous_month_label' => purchasing_budget_month_label($previousMonth),
    'budget_percent' => $budgetPercent,
    'current_week' => $currentWeekNumber,
    'updated_at' => $settingRow['updated_at'] ?? null,
    'total' => $total,
    'rows' => $rows,
]);
