<?php

require_once __DIR__ . '/../public/php/lib/report_calculations.php';
require_once __DIR__ . '/../public/php/lib/budget_periods.php';
require_once __DIR__ . '/../public/php/lib/access_control.php';
require_once __DIR__ . '/../public/php/object/stock_usage.php';
require_once __DIR__ . '/../public/php/lib/xlsx_mini.php';

$passed = 0;
$failed = 0;

function test_assert($condition, $message)
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL: " . $message . "\n");
}

function test_same($expected, $actual, $message)
{
    test_assert($expected === $actual, $message . " (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")");
}

test_same(100.0, RollRock_calculate_nett_omzet(125, 10, 5, 10), 'nett omzet subtracts PB1, service charge, and fee');
test_same(-10.0, RollRock_calculate_nett_omzet(0, 5, 3, 2), 'nett omzet preserves negative result for reconciliation');
test_same(25.0, RollRock_percentage_of(250, 1000), 'percentage uses the selected base');
test_same(0.0, RollRock_percentage_of(250, 0), 'percentage avoids division by zero');
test_same(0.0, RollRock_percentage_of(250, -10), 'percentage ignores non-positive base');
test_same('2026-09-21', RollRock_recent_purchase_start('2026-09-25', 5), 'five-day window includes period end');
test_same('2026-09-25', RollRock_recent_purchase_start('2026-09-25', 1), 'one-day window starts at period end');
test_same(null, RollRock_recent_purchase_start('2026-02-30', 5), 'invalid date is rejected');
test_assert(RollRock_is_recent_purchase('2026-09-21 14:00:00', '2026-09-25', 5), 'purchase on five-day boundary is excluded');
test_assert(!RollRock_is_recent_purchase('2026-09-20', '2026-09-25', 5), 'purchase before five-day window is retained');
test_same(" AND NOT (c.cash_date >= '2026-09-21' AND c.cash_date <= '2026-09-25')", RollRock_recent_purchase_sql_condition('c.cash_date', '2026-09-25', 5), 'SQL exclusion matches five calendar days');
test_same('', RollRock_recent_purchase_sql_condition('c.cash-date', '2026-09-25', 5), 'SQL column identifier is allow-listed');
test_same(125.0, RollRock_stock_usage_value(100, 50, 25), 'stock usage value is opening plus purchases minus closing');
test_same(85.0, RollRock_calculate_budget_sales_base(100, 10, 3, 2, false), 'budget sales base excludes PB1 by default');
test_same(95.0, RollRock_calculate_budget_sales_base(100, 10, 3, 2, true), 'budget sales base can include PB1');

$novemberWeek4 = RollRock_budget_period_range(new DateTimeImmutable('2026-11-01'), 4, 1);
test_same('2026-11-22', $novemberWeek4['start']->format('Y-m-d'), 'November week 4 starts on the 22nd');
test_same('2026-11-30', $novemberWeek4['end']->format('Y-m-d'), 'November week 4 runs through month end');
$octoberWeek4 = RollRock_budget_period_range(new DateTimeImmutable('2026-10-01'), 4, 1);
test_same('2026-10-31', $octoberWeek4['end']->format('Y-m-d'), 'October week 4 runs through month end');
$novemberBiweeklySecond = RollRock_budget_period_range(new DateTimeImmutable('2026-11-01'), 2, 2);
test_same('2026-11-30', $novemberBiweeklySecond['end']->format('Y-m-d'), 'biweekly final period runs through month end');

test_assert(!RollRock_session_is_authenticated([]), 'empty session is unauthenticated');
test_assert(!RollRock_session_is_authenticated(['login' => ['role_id' => '5']]), 'session without user identity is unauthenticated');
test_assert(RollRock_session_is_authenticated(['login' => ['user_id' => 'finance_fixture', 'role_id' => '5']]), 'session with user identity is authenticated');
test_assert(RollRock_can_list_all_outlets(['login' => ['user_id' => 'admin', 'role_id' => '1']], true), 'superadmin may request all outlets');
test_assert(!RollRock_can_list_all_outlets(['login' => ['user_id' => 'finance_fixture', 'role_id' => '5']], true), 'non-superadmin cannot use all outlet override');
test_assert(RollRock_can_list_all_outlets(['login' => ['user_id' => 'finance_fixture', 'role_id' => '5']], false), 'financeops may use full outlet scope');
test_assert(!RollRock_can_list_all_outlets(['login' => ['user_id' => 'ops', 'role_id' => '2']], false), 'outlet ops does not get full outlet scope');

class StockUsageTestConnection
{
    public function real_escape_string($value) { return addslashes($value); }
    public function query($query) { return false; }
}

$stockUsage = new StockUsage(new StockUsageTestConnection());
$stockQuery = $stockUsage->buildStockUsageRangeQuery(43, '2026-09-01', '2026-09-25');
test_assert(strpos($stockQuery, 'stock_usage_nett') !== false, 'stock usage query exposes nett omzet percentage');
test_assert(strpos($stockQuery, 'outlet_id = 43') !== false, 'stock usage query scopes to the requested outlet');
test_assert(strpos($stockQuery, "COALESCE(s1.date_of_stock_taking, s1.stock_date) >= '2026-09-01'") !== false, 'stock usage query scopes the requested start date');
test_same('Outlet atau periode tidak valid.', $stockUsage->getPurchaseSummary(0, '2026-09-01', '2026-09-25')['message'], 'summary rejects invalid outlet');
test_same(0, $stockUsage->getPurchaseOverview([], '2026-09-01', '2026-09-25')['success'], 'overview rejects an empty outlet list');

$fallbackPath = tempnam(sys_get_temp_dir(), 'RollRock-xlsx-');
ss_xlsx_write_zip_without_extension($fallbackPath, ['test.txt' => 'fallback works']);
$fallbackBytes = file_get_contents($fallbackPath, false, null, 0, 4);
test_same("PK\x03\x04", $fallbackBytes, 'xlsx fallback writes a valid ZIP local header without ZipArchive');
@unlink($fallbackPath);

echo "PHP unit tests: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
