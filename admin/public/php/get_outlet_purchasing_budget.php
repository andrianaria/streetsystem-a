<?php
include_once('inc.func.php');
include_once('object/database.php');
include_once('lib/report_calculations.php');
include_once('lib/budget_periods.php');

header('Content-Type: application/json; charset=UTF-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

function outlet_purchasing_budget_json($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['login'])) {
    outlet_purchasing_budget_json(['success' => 0, 'message' => 'Sesi login sudah berakhir.'], 401);
}

$roleId = (string)($_SESSION['login']['role_id'] ?? '');
if (!in_array($roleId, ['1', '2', '4', '5'], true)) {
    outlet_purchasing_budget_json(['success' => 0, 'message' => 'Menu hanya dapat diakses Manager & Operasional.'], 403);
}

$database = new Database();
$db = $database->getConnection();
if (!$db) {
    outlet_purchasing_budget_json(['success' => 0, 'message' => 'Koneksi database gagal.'], 500);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$payload = $method === 'POST' ? (json_decode(file_get_contents('php://input'), true) ?: []) : [];
$outletId = intval($_GET['outlet_id'] ?? $payload['outlet_id'] ?? $_POST['outlet_id'] ?? 0);
$assigned = array_filter(array_map('intval', explode(',', (string)($_SESSION['login']['outlet_id'] ?? ''))));
if ($roleId !== '1' && $roleId !== '5' && !in_array($outletId, $assigned, true)) {
    outlet_purchasing_budget_json(['success' => 0, 'message' => 'Anda tidak memiliki akses ke outlet ini.'], 403);
}
if ($outletId <= 0) {
    outlet_purchasing_budget_json(['success' => 0, 'message' => 'Outlet belum dipilih.'], 400);
}

$outletStatement = $db->prepare("SELECT id, name, sync_id FROM outlet WHERE id = ? AND status = 'ACTIVE' LIMIT 1");
$outletStatement->bind_param('i', $outletId);
$outletStatement->execute();
$outletRow = $outletStatement->get_result()->fetch_assoc();
$outletStatement->close();
if (!$outletRow || intval($outletRow['sync_id']) <= 0) {
    outlet_purchasing_budget_json(['success' => 0, 'message' => 'Outlet tidak memiliki koneksi data penjualan.'], 400);
}
$syncId = intval($outletRow['sync_id']);

$createTable = "CREATE TABLE IF NOT EXISTS outlet_purchasing_budget_setting (
    outlet_id INT UNSIGNED NOT NULL,
    budget_percent DECIMAL(7,2) NOT NULL DEFAULT 40.00,
    period_weeks TINYINT UNSIGNED NOT NULL DEFAULT 1,
    include_pb1 TINYINT(1) NOT NULL DEFAULT 0,
    updated_by VARCHAR(100) DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (outlet_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
if (!$db->query($createTable)) {
    outlet_purchasing_budget_json(['success' => 0, 'message' => 'Tabel pengaturan budget tidak dapat disiapkan.'], 500);
}
$periodColumn = $db->query("SHOW COLUMNS FROM outlet_purchasing_budget_setting LIKE 'period_weeks'");
if (!$periodColumn || !$periodColumn->num_rows) {
    if (!$db->query("ALTER TABLE outlet_purchasing_budget_setting ADD COLUMN period_weeks TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER budget_percent")) {
        outlet_purchasing_budget_json(['success' => 0, 'message' => 'Pengaturan periode budget tidak dapat disiapkan.'], 500);
    }
}
$pb1Column = $db->query("SHOW COLUMNS FROM outlet_purchasing_budget_setting LIKE 'include_pb1'");
if (!$pb1Column || !$pb1Column->num_rows) {
    if (!$db->query("ALTER TABLE outlet_purchasing_budget_setting ADD COLUMN include_pb1 TINYINT(1) NOT NULL DEFAULT 0 AFTER period_weeks")) {
        outlet_purchasing_budget_json(['success' => 0, 'message' => 'Pengaturan PB1 tidak dapat disiapkan.'], 500);
    }
}

if ($method === 'POST') {
    $percent = isset($payload['budget_percent']) ? (float)$payload['budget_percent'] : (float)($_POST['budget_percent'] ?? 40);
    $periodWeeks = isset($payload['period_weeks']) ? intval($payload['period_weeks']) : intval($_POST['period_weeks'] ?? 1);
    $includePb1 = !empty($payload['include_pb1']) || !empty($_POST['include_pb1']);
    if (!in_array($periodWeeks, [1, 2], true)) $periodWeeks = 1;
    if (!is_finite($percent) || $percent < 0 || $percent > 300) {
        outlet_purchasing_budget_json(['success' => 0, 'message' => 'Persentase budget harus antara 0% sampai 300%.'], 400);
    }
    $percent = round($percent, 2);
    $updatedBy = (string)($_SESSION['login']['name'] ?? $_SESSION['login']['user_id'] ?? 'system');
    $statement = $db->prepare('INSERT INTO outlet_purchasing_budget_setting (outlet_id, budget_percent, period_weeks, include_pb1, updated_by)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE budget_percent = VALUES(budget_percent), period_weeks = VALUES(period_weeks), include_pb1 = VALUES(include_pb1), updated_by = VALUES(updated_by), updated_at = NOW()');
    $includePb1Int = $includePb1 ? 1 : 0;
    $statement->bind_param('idiis', $outletId, $percent, $periodWeeks, $includePb1Int, $updatedBy);
    if (!$statement->execute()) {
        $statement->close();
        outlet_purchasing_budget_json(['success' => 0, 'message' => 'Persentase budget gagal disimpan.'], 500);
    }
    $statement->close();
    outlet_purchasing_budget_json(['success' => 1, 'budget_percent' => $percent, 'period_weeks' => $periodWeeks, 'include_pb1' => $includePb1, 'message' => 'Pengaturan budget tersimpan.']);
}

$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$setting = $db->query('SELECT budget_percent, period_weeks, include_pb1, updated_at FROM outlet_purchasing_budget_setting WHERE outlet_id = ' . $outletId . ' LIMIT 1');
$settingRow = $setting ? $setting->fetch_assoc() : null;
$budgetPercent = isset($settingRow['budget_percent']) ? (float)$settingRow['budget_percent'] : 40.0;
$periodWeeks = isset($settingRow['period_weeks']) && intval($settingRow['period_weeks']) === 2 ? 2 : 1;
$includePb1 = isset($settingRow['include_pb1']) && intval($settingRow['include_pb1']) === 1;

$selectedMonth = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');
if (!$selectedMonth) outlet_purchasing_budget_json(['success' => 0, 'message' => 'Periode tidak valid.'], 400);
$previousMonth = $selectedMonth->modify('-1 month');
$today = new DateTimeImmutable('today');

function outlet_purchasing_budget_week_range(DateTimeImmutable $monthStart, $period, $periodWeeks = 1) {
    return RollRock_budget_period_range($monthStart, $period, $periodWeeks);
}

function outlet_purchasing_budget_range_label($range) {
    if (!$range) return '-';
    $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $range['start']->format('d') . ' ' . $months[(int)$range['start']->format('n')] . ' - ' . $range['end']->format('d') . ' ' . $months[(int)$range['end']->format('n')] . ' ' . $range['end']->format('Y');
}

function outlet_purchasing_budget_month_label(DateTimeImmutable $date) {
    $months = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $months[(int)$date->format('n')] . ' ' . $date->format('Y');
}

function outlet_purchasing_budget_sales($db, $outletId, $range, $includePb1 = false) {
    if (!$range) return ['amount' => 0.0, 'count' => 0];
    $start = $range['start']->format('Y-m-d 00:00:00');
    $end = $range['end']->modify('+1 day')->format('Y-m-d 00:00:00');
    // Match the Sales Dashboard definition: gross - PB1 - service charge - fee.
    $statement = $db->prepare("SELECT
            COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END), 0) AS gross_amount,
            COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.tax ELSE 0 END), 0) AS pb1_amount,
            COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.service_charge ELSE 0 END), 0) AS service_amount,
            COALESCE(SUM(CASE WHEN c.is_fee = TRUE THEN cfd.amount ELSE 0 END), 0) AS fee_amount,
            COUNT(DISTINCT CASE WHEN cfd.category_id = 1 THEN cfd.cash_id END) AS order_count
        FROM cash_flow_daily cfd
        LEFT JOIN category c ON c.category_id = cfd.category_id
        WHERE cfd.outlet_id = ? AND cfd.cash_date >= ? AND cfd.cash_date < ?");
    $statement->bind_param('iss', $outletId, $start, $end);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    $gross = (float)($row['gross_amount'] ?? 0);
    $pb1 = (float)($row['pb1_amount'] ?? 0);
    $service = (float)($row['service_amount'] ?? 0);
    $fee = (float)($row['fee_amount'] ?? 0);
    return ['amount' => RollRock_calculate_budget_sales_base($gross, $pb1, $service, $fee, $includePb1), 'count' => (int)($row['order_count'] ?? 0)];
}

function outlet_purchasing_budget_spend($db, $outletId, $range) {
    if (!$range) return ['amount' => 0.0, 'count' => 0, 'so_fhr' => 0.0, 'manual' => 0.0];
    // SO-FHR is recorded on shipping_date; allocate it to the outlet three days later for CK lead time.
    $start = $range['start']->modify('-3 days')->format('Y-m-d 00:00:00');
    $end = $range['end']->modify('-2 days')->format('Y-m-d 00:00:00');
    $manualStart = $range['start']->format('Y-m-d 00:00:00');
    $manualEnd = $range['end']->modify('+1 day')->format('Y-m-d 00:00:00');
    $statement = $db->prepare("SELECT
        COALESCE(SUM(CASE WHEN UPPER(COALESCE(ref_no, '')) LIKE 'SO-FHR% - INGREDIENTS' THEN amount ELSE 0 END), 0) AS so_fhr,
        COALESCE(SUM(CASE WHEN UPPER(COALESCE(ref_no, '')) NOT LIKE '%SO-FHR%' AND UPPER(COALESCE(remarks, '')) NOT LIKE '%SO-FHR%' THEN amount ELSE 0 END), 0) AS manual,
        COUNT(CASE WHEN UPPER(COALESCE(ref_no, '')) LIKE 'SO-FHR% - INGREDIENTS' OR (UPPER(COALESCE(ref_no, '')) NOT LIKE '%SO-FHR%' AND UPPER(COALESCE(remarks, '')) NOT LIKE '%SO-FHR%') THEN 1 END) AS transaction_count
        FROM cash_flow_daily cfd
        LEFT JOIN rollrock_franchisor.sales_order so ON so.code = SUBSTRING_INDEX(cfd.ref_no, ' - ', 1)
        WHERE cfd.outlet_id = ? AND cfd.category_id = 3
          AND (so.order_status IS NULL OR LOWER(so.order_status) <> 'cancelled')
          AND ((UPPER(COALESCE(cfd.ref_no, '')) LIKE 'SO-FHR% - INGREDIENTS' AND cfd.cash_date >= ? AND cfd.cash_date < ?)
               OR (UPPER(COALESCE(cfd.ref_no, '')) NOT LIKE '%SO-FHR%' AND UPPER(COALESCE(cfd.remarks, '')) NOT LIKE '%SO-FHR%'
                   AND cfd.cash_date >= ? AND cfd.cash_date < ?))");
    $statement->bind_param('issss', $outletId, $start, $end, $manualStart, $manualEnd);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    $statement->close();
    $soFhr = (float)($row['so_fhr'] ?? 0);
    $manual = (float)($row['manual'] ?? 0);
    $details = [];
    $detailStatement = $db->prepare("SELECT cash_date, ref_no, remarks, amount
        FROM cash_flow_daily cfd
        LEFT JOIN rollrock_franchisor.sales_order so ON so.code = SUBSTRING_INDEX(cfd.ref_no, ' - ', 1)
        WHERE cfd.outlet_id = ? AND cfd.category_id = 3
          AND (so.order_status IS NULL OR LOWER(so.order_status) <> 'cancelled')
          AND ((UPPER(COALESCE(ref_no, '')) LIKE 'SO-FHR% - INGREDIENTS' AND cash_date >= ? AND cash_date < ?)
               OR (UPPER(COALESCE(ref_no, '')) NOT LIKE '%SO-FHR%' AND UPPER(COALESCE(remarks, '')) NOT LIKE '%SO-FHR%'
                   AND cash_date >= ? AND cash_date < ?))
        ORDER BY cash_date ASC, cash_id ASC");
    $detailStatement->bind_param('issss', $outletId, $start, $end, $manualStart, $manualEnd);
    $detailStatement->execute();
    $detailResult = $detailStatement->get_result();
    while ($detail = $detailResult->fetch_assoc()) {
        $isSoFhr = stripos((string)($detail['ref_no'] ?? ''), 'SO-FHR') === 0;
        $actualDate = (string)$detail['cash_date'];
        $allocatedDate = $isSoFhr ? date('Y-m-d', strtotime($actualDate . ' +3 days')) : $actualDate;
        $details[] = [
            'source' => $isSoFhr ? 'SO-FHR' : 'Input Staf',
            'transaction' => trim((string)($detail['ref_no'] ?: $detail['remarks'] ?: 'Transaksi bahan baku')),
            'remarks' => trim((string)($detail['remarks'] ?? '')),
            'actual_date' => $actualDate,
            'allocated_date' => $allocatedDate,
            'amount' => (float)$detail['amount'],
        ];
    }
    $detailStatement->close();
    return ['amount' => $soFhr + $manual, 'count' => (int)($row['transaction_count'] ?? 0), 'so_fhr' => $soFhr, 'manual' => $manual, 'details' => $details];
}

$rows = [];
$currentWeekNumber = null;
$currentWeekLabel = null;
for ($period = 1; $period <= (4 / $periodWeeks); $period++) {
    $currentRange = outlet_purchasing_budget_week_range($selectedMonth, $period, $periodWeeks);
    $lastMonthRange = outlet_purchasing_budget_week_range($previousMonth, $period, $periodWeeks);
    $previousPeriod = $period === 1 ? (4 / $periodWeeks) : $period - 1;
    $previousRange = outlet_purchasing_budget_week_range($period === 1 ? $previousMonth : $selectedMonth, $previousPeriod, $periodWeeks);
    $periodStartWeek = (($period - 1) * $periodWeeks) + 1;
    $periodEndWeek = $period * $periodWeeks;
    $periodLabel = $periodWeeks === 2 ? 'Minggu ' . $periodStartWeek . ' & ' . $periodEndWeek : 'Minggu ' . $period;
    $isCurrent = $selectedMonth->format('Y-m') === $today->format('Y-m') && $currentRange && $today >= $currentRange['start'] && $today <= $currentRange['end'];
    if ($isCurrent) {
        $currentWeekNumber = $period;
        $currentWeekLabel = $periodLabel;
    }
    $isComplete = $currentRange && $currentRange['end'] < $today;
    $lastMonthSales = outlet_purchasing_budget_sales($db, $outletId, $lastMonthRange, $includePb1);
    $previousSales = outlet_purchasing_budget_sales($db, $outletId, $previousRange, $includePb1);
    // Show running sales through today for the active period; future periods remain blank.
    $currentSalesRange = $currentRange;
    if ($isCurrent && $today < $currentRange['end']) {
        $currentSalesRange['end'] = $today;
    }
    $currentSales = ($isComplete || $isCurrent) ? outlet_purchasing_budget_sales($db, $outletId, $currentSalesRange, $includePb1) : null;
    // Show running purchasing for the active week; future weeks remain blank.
    $currentSpend = ($isComplete || $isCurrent) ? outlet_purchasing_budget_spend($db, $outletId, $currentRange) : null;
    $budgetLastMonth = $lastMonthSales['amount'] * $budgetPercent / 100;
    $budgetPreviousWeek = $previousSales['amount'] * $budgetPercent / 100;
    $rows[] = [
        'week' => $periodWeeks === 2 ? ($periodStartWeek . ' & ' . $periodEndWeek) : $period,
        'period_label' => $periodLabel,
        'period' => outlet_purchasing_budget_range_label($currentRange),
        'current_sales_period' => $currentSales === null ? outlet_purchasing_budget_range_label($currentRange) : outlet_purchasing_budget_range_label($currentSalesRange),
        'last_month_period' => outlet_purchasing_budget_range_label($lastMonthRange),
        'previous_period' => outlet_purchasing_budget_range_label($previousRange),
        'status' => $isCurrent ? 'Sedang berjalan' : ($isComplete ? 'Selesai' : 'Belum dimulai'),
        'is_complete' => $isComplete,
        'is_current' => $isCurrent,
        'last_month_sales' => $lastMonthSales['amount'], 'last_month_order_count' => $lastMonthSales['count'],
        'previous_week_sales' => $previousSales['amount'], 'previous_week_order_count' => $previousSales['count'],
        'current_sales' => $currentSales === null ? null : $currentSales['amount'],
        'current_order_count' => $currentSales === null ? null : $currentSales['count'],
        'budget_last_month' => $budgetLastMonth, 'budget_previous_week' => $budgetPreviousWeek,
        'current_spend' => $currentSpend === null ? null : $currentSpend['amount'],
        'current_spend_count' => $currentSpend === null ? null : $currentSpend['count'],
        'current_spend_so_fhr' => $currentSpend === null ? null : $currentSpend['so_fhr'],
        'current_spend_manual' => $currentSpend === null ? null : $currentSpend['manual'],
        'current_spend_details' => $currentSpend === null ? [] : $currentSpend['details'],
        'current_spend_percent_last_month_budget' => ($currentSpend !== null && $budgetLastMonth > 0) ? ($currentSpend['amount'] / $budgetLastMonth * 100) : null,
        'current_spend_percent_previous_week_budget' => ($currentSpend !== null && $budgetPreviousWeek > 0) ? ($currentSpend['amount'] / $budgetPreviousWeek * 100) : null,
        'current_spend_percent_current_sales' => ($currentSpend !== null && $currentSales !== null && $currentSales['amount'] > 0) ? ($currentSpend['amount'] / $currentSales['amount'] * 100) : null,
    ];
}

$db->close();
outlet_purchasing_budget_json([
    'success' => 1,
    'outlet' => ['id' => $outletId, 'name' => $outletRow['name']],
    'month' => $selectedMonth->format('Y-m'),
    'month_label' => outlet_purchasing_budget_month_label($selectedMonth),
    'previous_month_label' => outlet_purchasing_budget_month_label($previousMonth),
    'budget_percent' => $budgetPercent,
    'period_weeks' => $periodWeeks,
    'include_pb1' => $includePb1,
    'current_week' => $currentWeekNumber,
    'current_week_label' => $currentWeekLabel,
    'updated_at' => $settingRow['updated_at'] ?? null,
    'rows' => $rows,
]);
