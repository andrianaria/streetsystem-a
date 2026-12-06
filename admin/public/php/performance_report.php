<?php
include_once("inc.func.php");
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set("display_errors", "0");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/report.php';

function pr_json($payload, $http = 200) {
    http_response_code($http);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

function pr_require_login() {
    if (!isset($_SESSION['login'])) {
        pr_json(['success' => 0, 'message' => 'Unauthorized'], 401);
    }
}

function pr_can_manage() {
    $roleId = strval($_SESSION['login']['role_id'] ?? '');
    return $roleId === '1' || $roleId === '5';
}

function pr_require_manage() {
    pr_require_login();
    if (!pr_can_manage()) {
        pr_json(['success' => 0, 'message' => 'Setting performance hanya bisa diubah Superadmin / FinanceOps.'], 403);
    }
}

function pr_esc($db, $value) {
    return mysqli_real_escape_string($db, (string)$value);
}

function pr_num($value, $default = 0) {
    return is_numeric($value) ? (float)$value : $default;
}

function pr_ensure_tables($db) {
    $db->query("CREATE TABLE IF NOT EXISTS performance_outlet_setting (
        outlet_id INT NOT NULL PRIMARY KEY,
        baseline_target DECIMAL(18,2) NOT NULL DEFAULT 120000000,
        optimal_target DECIMAL(18,2) NOT NULL DEFAULT 180000000,
        profit_sharing_percent DECIMAL(8,4) NOT NULL DEFAULT 95,
        franchisee_percent DECIMAL(8,4) NOT NULL DEFAULT 70,
        management_percent DECIMAL(8,4) NOT NULL DEFAULT 30,
        reserved_percent DECIMAL(8,4) NOT NULL DEFAULT 5,
        food_cost_target_percent DECIMAL(8,4) NOT NULL DEFAULT 45,
        payroll_target_percent DECIMAL(8,4) NOT NULL DEFAULT 20,
        profit_margin_target_percent DECIMAL(8,4) NOT NULL DEFAULT 20,
        tax_download_mode VARCHAR(20) NOT NULL DEFAULT 'pb1_sc',
        tax_download_effective_period VARCHAR(7) DEFAULT NULL,
        created_by VARCHAR(100) DEFAULT NULL,
        created_at DATETIME DEFAULT NULL,
        updated_by VARCHAR(100) DEFAULT NULL,
        updated_at DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->query("CREATE TABLE IF NOT EXISTS performance_investment_item (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        outlet_id INT NOT NULL,
        description VARCHAR(255) NOT NULL,
        amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        notes VARCHAR(255) DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_by VARCHAR(100) DEFAULT NULL,
        created_at DATETIME DEFAULT NULL,
        updated_by VARCHAR(100) DEFAULT NULL,
        updated_at DATETIME DEFAULT NULL,
        KEY idx_performance_investment_outlet (outlet_id, is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->query("CREATE TABLE IF NOT EXISTS performance_monthly_snapshot (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        outlet_id INT NOT NULL,
        period VARCHAR(7) NOT NULL,
        report_mode VARCHAR(20) NOT NULL DEFAULT 'original',
        google_rating DECIMAL(5,2) DEFAULT NULL,
        google_review_count INT DEFAULT NULL,
        google_rating_delta DECIMAL(5,2) DEFAULT NULL,
        manual_calc_json MEDIUMTEXT DEFAULT NULL,
        metrics_json MEDIUMTEXT DEFAULT NULL,
        so_fhr_comparison_json MEDIUMTEXT DEFAULT NULL,
        unrecorded_mutation_json MEDIUMTEXT DEFAULT NULL,
        notes MEDIUMTEXT DEFAULT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
        generated_by VARCHAR(100) DEFAULT NULL,
        generated_at DATETIME DEFAULT NULL,
        finalized_by VARCHAR(100) DEFAULT NULL,
        finalized_at DATETIME DEFAULT NULL,
        UNIQUE KEY uq_performance_snapshot (outlet_id, period, report_mode),
        KEY idx_performance_snapshot_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->query("CREATE TABLE IF NOT EXISTS performance_metric_override (
        outlet_id INT NOT NULL,
        period VARCHAR(7) NOT NULL,
        report_mode VARCHAR(20) NOT NULL DEFAULT 'original',
        gross_omzet DECIMAL(18,2) DEFAULT NULL,
        nett_revenue DECIMAL(18,2) DEFAULT NULL,
        profit DECIMAL(18,2) DEFAULT NULL,
        notes VARCHAR(255) DEFAULT NULL,
        updated_by VARCHAR(100) DEFAULT NULL,
        updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY (outlet_id, period, report_mode)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->query("CREATE TABLE IF NOT EXISTS performance_snapshot_allocation (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        snapshot_id BIGINT UNSIGNED NOT NULL,
        outlet_id INT NOT NULL,
        period VARCHAR(7) NOT NULL,
        profit_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        profit_sharing_percent DECIMAL(8,4) NOT NULL DEFAULT 0,
        franchisee_percent DECIMAL(8,4) NOT NULL DEFAULT 0,
        management_percent DECIMAL(8,4) NOT NULL DEFAULT 0,
        franchisee_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        management_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        investment_return_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        reserve_cash_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        created_by VARCHAR(100) DEFAULT NULL,
        created_at DATETIME DEFAULT NULL,
        UNIQUE KEY uq_performance_allocation_snapshot (snapshot_id),
        KEY idx_performance_allocation_outlet_period (outlet_id, period)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->query("CREATE TABLE IF NOT EXISTS performance_reserve_adjustment (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        outlet_id INT NOT NULL,
        period VARCHAR(7) NOT NULL,
        adjustment_type VARCHAR(30) NOT NULL,
        description VARCHAR(255) NOT NULL,
        amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        created_by VARCHAR(100) DEFAULT NULL,
        created_at DATETIME DEFAULT NULL,
        KEY idx_reserve_adjustment_outlet_period (outlet_id, period)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $col = $db->query("SHOW COLUMNS FROM performance_outlet_setting LIKE 'tax_download_effective_period'");
    if (!$col || $col->num_rows === 0) {
        $db->query("ALTER TABLE performance_outlet_setting ADD COLUMN tax_download_effective_period VARCHAR(7) DEFAULT NULL AFTER tax_download_mode");
    }
    $db->query("ALTER TABLE performance_monthly_snapshot MODIFY report_mode VARCHAR(20) NOT NULL DEFAULT 'original'");
}

function pr_default_setting($outletId) {
    return [
        'outlet_id' => (int)$outletId,
        'baseline_target' => 120000000,
        'optimal_target' => 180000000,
        'profit_sharing_percent' => 95,
        'franchisee_percent' => 70,
        'management_percent' => 30,
        'reserved_percent' => 5,
        'food_cost_target_percent' => 45,
        'payroll_target_percent' => 20,
        'profit_margin_target_percent' => 20,
        'tax_download_mode' => 'pb1_sc',
        'tax_download_effective_period' => null,
    ];
}

function pr_effective_tax_download_mode($setting, $period) {
    $mode = $setting['tax_download_mode'] ?? 'pb1_sc';
    if ($mode !== 'sc_only') return 'pb1_sc';
    $effective = trim((string)($setting['tax_download_effective_period'] ?? ''));
    if ($effective !== '' && preg_match('/^\d{4}-\d{2}$/', $effective) && $period < $effective) {
        return 'pb1_sc';
    }
    return 'sc_only';
}

function pr_recalculate_profit_sharing_metrics(&$metrics, $setting) {
    $nettRevenue = (float)($metrics['nett_revenue'] ?? 0);
    $profit = (float)($metrics['profit'] ?? 0);
    $metrics['profit_margin'] = $nettRevenue != 0 ? ($profit / $nettRevenue) * 100 : 0;
    $metrics['baseline_achievement'] = pr_num($setting['baseline_target'] ?? 0) > 0 ? ($nettRevenue / pr_num($setting['baseline_target'])) * 100 : 0;
    $metrics['optimal_achievement'] = pr_num($setting['optimal_target'] ?? 0) > 0 ? ($nettRevenue / pr_num($setting['optimal_target'])) * 100 : 0;
    $metrics['profit_sharing_amount'] = $profit * (pr_num($setting['profit_sharing_percent'] ?? 0) / 100);
    $metrics['franchisee_share'] = $metrics['profit_sharing_amount'] * (pr_num($setting['franchisee_percent'] ?? 0) / 100);
    $metrics['management_share'] = $metrics['profit_sharing_amount'] * (pr_num($setting['management_percent'] ?? 0) / 100);
    $metrics['reserved_amount'] = $profit * (pr_num($setting['reserved_percent'] ?? 0) / 100);
}

function pr_apply_allocation(&$metrics, $setting, $investmentReturn = 0) {
    $profit = max(0, (float)($metrics['profit'] ?? 0));
    $sharingPercent = max(0, pr_num($setting['profit_sharing_percent'] ?? 0));
    $franchiseePercent = max(0, pr_num($setting['franchisee_percent'] ?? 0));
    $managementPercent = max(0, pr_num($setting['management_percent'] ?? 0));
    $sharingAmount = min($profit, $profit * $sharingPercent / 100);
    $franchiseeAmount = $sharingAmount * $franchiseePercent / 100;
    $managementAmount = $sharingAmount * $managementPercent / 100;
    $investmentReturn = max(0, min($franchiseeAmount, pr_num($investmentReturn)));
    $metrics['profit_sharing_amount'] = $sharingAmount;
    $metrics['franchisee_share'] = $franchiseeAmount;
    $metrics['franchisee_net_share'] = $franchiseeAmount - $investmentReturn;
    $metrics['management_share'] = $managementAmount;
    $metrics['investment_return_amount'] = $investmentReturn;
    $metrics['reserve_cash_amount'] = max(0, $profit - $franchiseeAmount - $managementAmount);
    $metrics['base_reserve_cash_amount'] = $metrics['reserve_cash_amount'];
    $metrics['allocation_total'] = $metrics['franchisee_net_share'] + $managementAmount + $investmentReturn + $metrics['reserve_cash_amount'];
}

function pr_apply_reserve_adjustment(&$metrics, $adjustment) {
    $base = (float)($metrics['reserve_cash_amount'] ?? 0);
    $delta = (float)$adjustment;
    $metrics['reserve_adjustment_amount'] = $delta;
    $metrics['reserve_cash_amount'] = max(0, $base + $delta);
    $metrics['allocation_total'] = (float)($metrics['franchisee_net_share'] ?? $metrics['franchisee_share'] ?? 0)
        + (float)($metrics['management_share'] ?? 0)
        + (float)($metrics['investment_return_amount'] ?? 0)
        + $metrics['reserve_cash_amount'];
}

function pr_apply_metric_override($db, &$metrics, $outletId, $period, $mode, $setting) {
    $outletId = (int)$outletId;
    $periodEsc = pr_esc($db, $period);
    $modeEsc = pr_esc($db, $mode);
    $res = $db->query("SELECT * FROM performance_metric_override WHERE outlet_id=$outletId AND period='$periodEsc' AND report_mode='$modeEsc' LIMIT 1");
    if (!$res || $res->num_rows === 0) return;
    $override = $res->fetch_assoc();
    $metrics['raw_before_override'] = [
        'gross_omzet' => $metrics['gross_omzet'] ?? 0,
        'nett_revenue' => $metrics['nett_revenue'] ?? 0,
        'profit' => $metrics['profit'] ?? 0,
    ];
    foreach (['gross_omzet', 'nett_revenue', 'profit'] as $field) {
        if ($override[$field] !== null && $override[$field] !== '') {
            $metrics[$field] = (float)$override[$field];
        }
    }
    $metrics['metric_override'] = [
        'applied' => true,
        'notes' => $override['notes'] ?? '',
    ];
    pr_recalculate_profit_sharing_metrics($metrics, $setting);
}

function pr_get_setting($db, $outletId) {
    $outletId = (int)$outletId;
    $setting = pr_default_setting($outletId);
    $res = $db->query("SELECT * FROM performance_outlet_setting WHERE outlet_id = $outletId LIMIT 1");
    if ($res && $res->num_rows > 0) {
        $setting = array_merge($setting, $res->fetch_assoc());
    }
    return $setting;
}

function pr_cashflow_table($mode) {
    return $mode === 'adjusted' ? 'cash_flow_daily_adjusted' : 'cash_flow_daily';
}

function pr_cashflow_condition($mode) {
    if ($mode === 'adjusted') {
        return "COALESCE(cfd.exclude_from_cashflow_profit,0)=0";
    }
    return "COALESCE(cfd.exclude_from_cashflow_profit,0)=0";
}

function pr_sales_channel_key($paymentName, $paymentId = 0) {
    $paymentId = (int)$paymentId;
    if ($paymentId === 1) return 'dine_cash';
    if ($paymentId === 2 || $paymentId === 13) return 'dine_qris';
    $value = strtoupper(trim((string)$paymentName));
    $value = preg_replace('/\s+/', ' ', $value);
    if (strpos($value, 'GRAB') !== false) return 'grabfood';
    if (strpos($value, 'UFOOD') !== false || strpos($value, 'U-FOOD') !== false) return 'ufood';
    if (strpos($value, 'TIKTOK') !== false || strpos($value, 'TIK TOK') !== false) return 'tiktok';
    if (strpos($value, 'GOFOOD') !== false || strpos($value, 'GO-FOOD') !== false || strpos($value, 'GO-RESTO') !== false || strpos($value, 'DIGIRESTO') !== false) return 'gofood';
    if (strpos($value, 'QPON') !== false) return 'qpon';
    if (strpos($value, 'SHOPEE') !== false) return 'shopeefood';
    if ($value === 'CASH' || strpos($value, 'CASH') !== false) return 'dine_cash';
    if (strpos($value, 'QRIS') !== false || strpos($value, 'QR CODE') !== false) return 'dine_qris';
    return 'other';
}

function pr_sales_channel_rows($db, $table, $outletId, $periodEsc, $active) {
    $labels = [
        'grabfood' => 'GrabFood', 'ufood' => 'UFood', 'tiktok' => 'TikTok',
        'gofood' => 'GoFood', 'qpon' => 'Qpon', 'shopeefood' => 'ShopeeFood',
        'dine_cash' => 'Dine In (Cash)', 'dine_qris' => 'Dine In (QRIS / Debit)', 'other' => 'Lainnya',
    ];
    $totals = array_fill_keys(array_keys($labels), 0.0);
    $sql = "SELECT COALESCE(p.payment_id, 0) AS payment_id,
                COALESCE(p.payment_name, '') AS payment_name,
                COALESCE(SUM(cfd.amount), 0) AS amount,
                COALESCE(SUM(cfd.sub_amount), 0) AS sub_amount,
                COALESCE(SUM(cfd.tax), 0) AS tax,
                COALESCE(SUM(cfd.service_charge), 0) AS service_charge
            FROM $table cfd
            JOIN category cat ON cat.category_id = cfd.category_id
            LEFT JOIN payment p ON p.payment_id = cfd.payment_id
            WHERE cfd.outlet_id = $outletId
              AND cfd.cash_date LIKE '$periodEsc%'
              AND cat.category_id = 1
              AND $active
            GROUP BY p.payment_id, p.payment_name";
    $result = $db->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $key = pr_sales_channel_key($row['payment_name'] ?? '', $row['payment_id'] ?? 0);
            $amount = (float)($row['amount'] ?? 0);
            $tax = (float)($row['tax'] ?? 0);
            $serviceCharge = (float)($row['service_charge'] ?? 0);
            $gross = (float)($row['sub_amount'] ?? 0);
            if ($gross <= 0 && $amount > 0) {
                $gross = max($amount - $tax - $serviceCharge, 0);
            }
            $totals[$key] += $gross + $tax + $serviceCharge;
        }
    }
    $rows = [];
    foreach ($labels as $key => $label) {
        $rows[] = ['key' => $key, 'label' => $label, 'amount' => $totals[$key]];
    }
    return $rows;
}

function pr_cashflow_metrics($db, $outletId, $period, $mode, $setting) {
    $outletId = (int)$outletId;
    $periodEsc = pr_esc($db, $period);
    $table = pr_cashflow_table($mode);
    if ($mode === 'adjusted') {
        $exists = $db->query("SHOW TABLES LIKE 'cash_flow_daily_adjusted'");
        if (!$exists || $exists->num_rows === 0) $table = 'cash_flow_daily';
    }
    $active = pr_cashflow_condition($mode);
    $includeColumn = $db->query("SHOW COLUMNS FROM category LIKE 'include_in_profit'");
    $includeExpr = ($includeColumn && $includeColumn->num_rows > 0) ? "COALESCE(cat.include_in_profit,1)" : "1";

    $sql = "SELECT
            COALESCE(SUM(CASE WHEN cat.type='INCOME' AND cat.category_id <> 8 THEN
                CASE WHEN COALESCE(cfd.sub_amount,0) > 0
                    THEN COALESCE(cfd.sub_amount,0) + COALESCE(cfd.tax,0) + COALESCE(cfd.service_charge,0)
                    ELSE COALESCE(cfd.amount,0)
                END
            ELSE 0 END),0) AS gross_omzet,
            COALESCE(SUM(CASE WHEN cat.type='INCOME' AND cat.category_id <> 8 THEN COALESCE(cfd.tax,0) ELSE 0 END),0) AS pb1,
            COALESCE(SUM(CASE WHEN cat.type='INCOME' AND cat.category_id <> 8 THEN COALESCE(cfd.service_charge,0) ELSE 0 END),0) AS service_charge,
            COALESCE(SUM(CASE WHEN cat.type='INCOME' AND cat.category_id <> 8 THEN
                GREATEST(
                    CASE WHEN COALESCE(cfd.sub_amount,0) > 0
                        THEN COALESCE(cfd.sub_amount,0) + COALESCE(cfd.tax,0) + COALESCE(cfd.service_charge,0)
                        ELSE COALESCE(cfd.amount,0)
                    END - COALESCE(cfd.amount,0),
                    0
                )
            ELSE 0 END),0) AS discount,
            COALESCE(SUM(CASE WHEN cat.type='EXPENSE'
                AND (COALESCE(cat.is_fee,0)=1 OR COALESCE(cfd.remarks,'')='fee auto calculated')
                THEN COALESCE(cfd.amount,0) ELSE 0 END),0) AS platform_fee,
            COALESCE(SUM(CASE WHEN cat.type='INCOME' AND cat.category_id <> 8 THEN COALESCE(cfd.amount,0) ELSE 0 END),0) AS income_total,
            COALESCE(SUM(CASE WHEN cat.type='EXPENSE'
                AND COALESCE(cat.is_fee,0) = 0
                AND $includeExpr = 1
                THEN COALESCE(cfd.amount,0) ELSE 0 END),0) AS expense_total
        FROM $table cfd
        JOIN category cat ON cat.category_id = cfd.category_id
        WHERE cfd.outlet_id = $outletId
          AND cfd.cash_date LIKE '$periodEsc%'
          AND $active";
    $res = $db->query($sql);
    $row = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : [];
    $gross = (float)($row['gross_omzet'] ?? 0);
    $discount = (float)($row['discount'] ?? 0);
    $pb1 = (float)($row['pb1'] ?? 0);
    $sc = (float)($row['service_charge'] ?? 0);
    $fee = (float)($row['platform_fee'] ?? 0);
    $effectiveTaxMode = pr_effective_tax_download_mode($setting, $period);
    $pb1Deduction = $effectiveTaxMode === 'sc_only' ? 0 : $pb1;
    $nettRevenue = $gross - $discount - $pb1Deduction - $sc - $fee;
    $profit = $nettRevenue - (float)($row['expense_total'] ?? 0);

    $categoryRows = [];
    $catRes = $db->query("SELECT
            cat.category_id,
            cat.category_name,
            cat.type,
            COALESCE(SUM(cfd.amount),0) AS amount
        FROM $table cfd
        JOIN category cat ON cat.category_id = cfd.category_id
        WHERE cfd.outlet_id = $outletId
          AND cfd.cash_date LIKE '$periodEsc%'
          AND $active
        GROUP BY cat.category_id, cat.category_name, cat.type
        ORDER BY cat.type DESC, cat.category_name ASC");
    if ($catRes) {
        while ($cat = $catRes->fetch_assoc()) {
            $categoryRows[] = $cat;
        }
    }
    $salesChannels = pr_sales_channel_rows($db, $table, $outletId, $periodEsc, $active);

    return [
        'gross_omzet' => $gross,
        'discount' => $discount,
        'pb1' => $pb1,
        'service_charge' => $sc,
        'platform_fee' => $fee,
        'nett_revenue' => $nettRevenue,
        'income_total' => (float)($row['income_total'] ?? 0),
        'expense_total' => (float)($row['expense_total'] ?? 0),
        'profit' => $profit,
        'profit_margin' => $nettRevenue != 0 ? ($profit / $nettRevenue) * 100 : 0,
        'baseline_achievement' => pr_num($setting['baseline_target'] ?? 0) > 0 ? ($nettRevenue / pr_num($setting['baseline_target'])) * 100 : 0,
        'optimal_achievement' => pr_num($setting['optimal_target'] ?? 0) > 0 ? ($nettRevenue / pr_num($setting['optimal_target'])) * 100 : 0,
        'profit_sharing_amount' => $profit * (pr_num($setting['profit_sharing_percent'] ?? 0) / 100),
        'franchisee_share' => $profit * (pr_num($setting['profit_sharing_percent'] ?? 0) / 100) * (pr_num($setting['franchisee_percent'] ?? 0) / 100),
        'management_share' => $profit * (pr_num($setting['profit_sharing_percent'] ?? 0) / 100) * (pr_num($setting['management_percent'] ?? 0) / 100),
        'reserved_amount' => $profit * (pr_num($setting['reserved_percent'] ?? 0) / 100),
        'tax_download_mode' => $setting['tax_download_mode'] ?? 'pb1_sc',
        'tax_download_effective_period' => $setting['tax_download_effective_period'] ?? null,
        'effective_tax_download_mode' => $effectiveTaxMode,
        'pb1_deducted_from_profit' => $pb1Deduction,
        'sales_channels' => $salesChannels,
        'categories' => $categoryRows,
    ];
}

function pr_so_fhr_comparison($db, $outletId, $period) {
    $outletId = (int)$outletId;
    $periodEsc = pr_esc($db, $period);
    $tableResult = $db->query("SHOW TABLES LIKE 'bca_bank_transaction_import'");
    if (!$tableResult || $tableResult->num_rows === 0) return [];
    $soFhrColumn = $db->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE 'is_so_fhr'");
    $soFhrExpr = ($soFhrColumn && $soFhrColumn->num_rows > 0) ? "COALESCE(is_so_fhr,0)" : "0";
    $soFhrRefColumn = $db->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE 'so_fhr_ref'");
    $soFhrRefSelect = ($soFhrRefColumn && $soFhrRefColumn->num_rows > 0) ? "so_fhr_ref" : "NULL AS so_fhr_ref";

    $bankTotals = [];
    $res = $db->query("SELECT $soFhrRefSelect, description, amount, transaction_type
        FROM bca_bank_transaction_import
        WHERE outlet_id = $outletId
          AND transaction_type IN ('DB', 'CR')
          AND ($soFhrExpr=1 OR UPPER(description) LIKE '%SO-FHR%')
          AND transaction_date LIKE '$periodEsc%'
        ORDER BY transaction_date ASC, id ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $ref = trim((string)($row['so_fhr_ref'] ?? ''));
            if ($ref === '' && preg_match('/SO-FHR\s*\/?\s*(20\d{2})\s*\/?\s*(XII|XI|IX|VIII|VII|VI|IV|V|III|II|I)\s*\/?\s*(\d{1,4})/i', (string)$row['description'], $m)) {
                $ref = 'SO-FHR/' . $m[1] . '/' . strtoupper($m[2]) . '/' . str_pad($m[3], 3, '0', STR_PAD_LEFT);
            }
            $keyRef = $ref !== '' ? $ref : 'TIDAK_TERDETEKSI';
            $type = strtoupper((string)$row['transaction_type']) === 'CR' ? 'CR' : 'DB';
            $key = $type . '|' . $keyRef;
            if (!isset($bankTotals[$key])) $bankTotals[$key] = ['so_fhr_ref' => $keyRef, 'transaction_type' => $type, 'bank_amount' => 0];
            $bankTotals[$key]['bank_amount'] += abs((float)$row['amount']);
        }
    }

    $records = [];
    $stmt = $db->prepare("SELECT COALESCE(SUM(ABS(amount)),0) AS system_amount
        FROM cash_flow_daily
        WHERE outlet_id = ?
          AND ((? = 'CR' AND UPPER(ref_no) LIKE CONCAT('REFUND - ', UPPER(?), '%'))
            OR (? = 'DB' AND (UPPER(ref_no) = UPPER(?) OR UPPER(ref_no) LIKE CONCAT(UPPER(?), ' -%'))))");
    foreach ($bankTotals as $item) {
        $ref = $item['so_fhr_ref'] === 'TIDAK_TERDETEKSI' ? '' : $item['so_fhr_ref'];
        $type = $item['transaction_type'];
        $systemAmount = 0;
        if ($ref !== '' && $stmt) {
            $stmt->bind_param('isssss', $outletId, $type, $ref, $type, $ref, $ref);
            $stmt->execute();
            $systemRow = $stmt->get_result()->fetch_assoc();
            $systemAmount = (float)($systemRow['system_amount'] ?? 0);
        }
        $diff = (float)$item['bank_amount'] - $systemAmount;
        $records[] = [
            'so_fhr_ref' => $ref !== '' ? $ref : null,
            'transaction_type' => $type,
            'transaction_label' => $type === 'CR' ? 'Refund' : 'Pembelian',
            'bank_amount' => (float)$item['bank_amount'],
            'system_amount' => $systemAmount,
            'difference' => $diff,
            'status' => $ref === '' ? 'REFERENCE_NOT_FOUND' : ($systemAmount == 0.0 ? 'NOT_FOUND' : (abs($diff) < 0.01 ? 'MATCHED' : 'MISMATCH')),
        ];
    }
    if ($stmt) $stmt->close();
    return $records;
}

pr_require_login();
$database = new Database();
$db = $database->getConnection();
if (!$db) pr_json(['success' => 0, 'message' => 'DB connection failed'], 500);
pr_ensure_tables($db);

$f = proses_input('get', 'f');
$userId = $_SESSION['login']['id'] ?? 'system';

if ($f === 'getSettings') {
    $outletId = (int)proses_input('get', 'outlet');
    if ($outletId <= 0) pr_json(['success' => 0, 'message' => 'Outlet tidak valid.'], 400);
    $investments = [];
    $res = $db->query("SELECT * FROM performance_investment_item WHERE outlet_id = $outletId AND is_active = 1 ORDER BY id ASC");
    while ($res && $row = $res->fetch_assoc()) $investments[] = $row;
    pr_json(['success' => 1, 'setting' => pr_get_setting($db, $outletId), 'investments' => $investments]);
}

if ($f === 'saveSettings') {
    pr_require_manage();
    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
    $outletId = (int)($payload['outlet_id'] ?? 0);
    if ($outletId <= 0) pr_json(['success' => 0, 'message' => 'Outlet tidak valid.'], 400);
    $mode = in_array(($payload['tax_download_mode'] ?? 'pb1_sc'), ['pb1_sc', 'sc_only'], true) ? $payload['tax_download_mode'] : 'pb1_sc';
    $effectivePeriod = trim((string)($payload['tax_download_effective_period'] ?? ''));
    $effectivePeriodSql = preg_match('/^\d{4}-\d{2}$/', $effectivePeriod) ? "'" . pr_esc($db, $effectivePeriod) . "'" : "NULL";
    $userEsc = pr_esc($db, $userId);
    $sql = sprintf("INSERT INTO performance_outlet_setting
        (outlet_id, baseline_target, optimal_target, profit_sharing_percent, franchisee_percent, management_percent, reserved_percent, food_cost_target_percent, payroll_target_percent, profit_margin_target_percent, tax_download_mode, tax_download_effective_period, created_by, created_at, updated_by, updated_at)
        VALUES (%d, %.2f, %.2f, %.4f, %.4f, %.4f, %.4f, %.4f, %.4f, %.4f, '%s', %s, '%s', NOW(), '%s', NOW())
        ON DUPLICATE KEY UPDATE
            baseline_target=VALUES(baseline_target),
            optimal_target=VALUES(optimal_target),
            profit_sharing_percent=VALUES(profit_sharing_percent),
            franchisee_percent=VALUES(franchisee_percent),
            management_percent=VALUES(management_percent),
            reserved_percent=VALUES(reserved_percent),
            food_cost_target_percent=VALUES(food_cost_target_percent),
            payroll_target_percent=VALUES(payroll_target_percent),
            profit_margin_target_percent=VALUES(profit_margin_target_percent),
            tax_download_mode=VALUES(tax_download_mode),
            tax_download_effective_period=VALUES(tax_download_effective_period),
            updated_by=VALUES(updated_by),
            updated_at=NOW()",
        $outletId,
        pr_num($payload['baseline_target'], 120000000),
        pr_num($payload['optimal_target'], 180000000),
        pr_num($payload['profit_sharing_percent'], 95),
        pr_num($payload['franchisee_percent'], 70),
        pr_num($payload['management_percent'], 30),
        pr_num($payload['reserved_percent'], 5),
        pr_num($payload['food_cost_target_percent'], 45),
        pr_num($payload['payroll_target_percent'], 20),
        pr_num($payload['profit_margin_target_percent'], 20),
        pr_esc($db, $mode),
        $effectivePeriodSql,
        $userEsc,
        $userEsc
    );
    $ok = $db->query($sql);
    pr_json(['success' => $ok ? 1 : 0, 'message' => $ok ? 'Setting performance tersimpan.' : $db->error]);
}

if ($f === 'saveInvestment') {
    pr_require_manage();
    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($payload['id'] ?? 0);
    $outletId = (int)($payload['outlet_id'] ?? 0);
    $desc = pr_esc($db, trim((string)($payload['description'] ?? '')));
    $notes = pr_esc($db, trim((string)($payload['notes'] ?? '')));
    $amount = pr_num($payload['amount'] ?? 0);
    $userEsc = pr_esc($db, $userId);
    if ($outletId <= 0 || $desc === '') pr_json(['success' => 0, 'message' => 'Outlet dan keterangan wajib diisi.'], 400);
    if ($id > 0) {
        $ok = $db->query("UPDATE performance_investment_item
            SET description='$desc', amount=$amount, notes=" . ($notes !== '' ? "'$notes'" : "NULL") . ", updated_by='$userEsc', updated_at=NOW()
            WHERE id=$id AND outlet_id=$outletId");
    } else {
        $ok = $db->query("INSERT INTO performance_investment_item(outlet_id, description, amount, notes, created_by, created_at, updated_by, updated_at)
            VALUES($outletId, '$desc', $amount, " . ($notes !== '' ? "'$notes'" : "NULL") . ", '$userEsc', NOW(), '$userEsc', NOW())");
    }
    pr_json(['success' => $ok ? 1 : 0, 'message' => $ok ? 'Investasi tersimpan.' : $db->error]);
}

if ($f === 'deleteInvestment') {
    pr_require_manage();
    $id = (int)proses_input('get', 'id');
    $ok = $db->query("UPDATE performance_investment_item SET is_active=0 WHERE id=$id");
    pr_json(['success' => $ok ? 1 : 0, 'message' => $ok ? 'Investasi dihapus.' : $db->error]);
}

if ($f === 'getSnapshot') {
    $outletId = (int)proses_input('get', 'outlet');
    $period = trim((string)proses_input('get', 'period'));
    $mode = proses_input('get', 'mode') === 'adjusted' ? 'adjusted' : 'original';
    $periodEsc = pr_esc($db, $period);
    $res = $db->query("SELECT * FROM performance_monthly_snapshot WHERE outlet_id=$outletId AND period='$periodEsc' AND report_mode='$mode' LIMIT 1");
    $snapshot = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;
    if ($snapshot) {
        foreach (['manual_calc_json', 'metrics_json', 'so_fhr_comparison_json', 'unrecorded_mutation_json'] as $field) {
            $snapshot[$field] = json_decode($snapshot[$field] ?: '[]', true);
        }
    }
    pr_json(['success' => 1, 'snapshot' => $snapshot]);
}

if ($f === 'getInvestmentReturns') {
    $outletId = (int)proses_input('get', 'outlet');
    if ($outletId <= 0) pr_json(['success' => 0, 'message' => 'Outlet tidak valid.'], 400);
    $rows = [];
    $res = $db->query("SELECT a.*, s.report_mode, s.status
        FROM performance_snapshot_allocation a
        JOIN performance_monthly_snapshot s ON s.id = a.snapshot_id
        WHERE a.outlet_id=$outletId AND s.status='FINAL'
        ORDER BY a.period DESC, a.id DESC");
    while ($res && $row = $res->fetch_assoc()) $rows[] = $row;
    $periodRows = [];
    foreach ($rows as $row) {
        $key = (string)$row['period'];
        if (!isset($periodRows[$key]) || (string)$row['report_mode'] === 'original') $periodRows[$key] = $row;
    }
    $rows = array_values($periodRows);
    $investmentTotal = 0;
    $invRes = $db->query("SELECT COALESCE(SUM(amount),0) AS total FROM performance_investment_item WHERE outlet_id=$outletId AND is_active=1");
    if ($invRes && $invRes->num_rows > 0) $investmentTotal = (float)$invRes->fetch_assoc()['total'];
    usort($rows, function($a, $b) {
        return strcmp((string)$a['period'] . '-' . (string)$a['id'], (string)$b['period'] . '-' . (string)$b['id']);
    });
    $returned = 0;
    $reserveBalance = 0;
    foreach ($rows as &$row) {
        $reservePeriod = (float)$row['reserve_cash_amount'];
        $row['franchisee_gross_amount'] = (float)$row['franchisee_amount'] + (float)$row['investment_return_amount'];
        $row['franchisee_net_amount'] = (float)$row['franchisee_amount'];
        $row['reserve_opening_balance'] = $reserveBalance;
        $row['reserve_period_amount'] = $reservePeriod;
        $reserveBalance += $reservePeriod;
        $row['reserve_closing_balance'] = $reserveBalance;
        $returned += (float)$row['investment_return_amount'];
    }
    unset($row);
    $rows = array_reverse($rows);
    pr_json(['success' => 1, 'rows' => $rows, 'investment_total' => $investmentTotal, 'returned_total' => $returned, 'remaining_investment' => max(0, $investmentTotal - $returned), 'reserve_balance' => $reserveBalance]);
}

if ($f === 'getReserveAdjustments') {
    $outletId = (int)proses_input('get', 'outlet');
    $period = pr_esc($db, trim((string)proses_input('get', 'period')));
    $rows = [];
    $res = $db->query("SELECT * FROM performance_reserve_adjustment WHERE outlet_id=$outletId AND period='$period' ORDER BY id DESC");
    while ($res && $row = $res->fetch_assoc()) $rows[] = $row;
    $total = 0;
    foreach ($rows as $row) $total += (float)$row['amount'] * ($row['adjustment_type'] === 'investment_increase' ? -1 : 1);
    pr_json(['success' => 1, 'rows' => $rows, 'total' => $total]);
}

if ($f === 'saveReserveAdjustment') {
    pr_require_manage();
    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
    $outletId = (int)($payload['outlet_id'] ?? 0);
    $period = trim((string)($payload['period'] ?? ''));
    $type = (string)($payload['adjustment_type'] ?? '');
    $description = trim((string)($payload['description'] ?? ''));
    $amount = pr_num($payload['amount'] ?? 0);
    if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period) || !in_array($type, ['investment_increase', 'investment_decrease'], true) || $description === '' || $amount <= 0) {
        pr_json(['success' => 0, 'message' => 'Jenis, periode, keterangan, dan nominal penyesuaian wajib valid.'], 400);
    }
    $periodEsc = pr_esc($db, $period);
    $descEsc = pr_esc($db, $description);
    $typeEsc = pr_esc($db, $type);
    $userEsc = pr_esc($db, $userId);
    $ok = $db->query("INSERT INTO performance_reserve_adjustment(outlet_id, period, adjustment_type, description, amount, created_by, created_at)
        VALUES($outletId, '$periodEsc', '$typeEsc', '$descEsc', $amount, '$userEsc', NOW())");
    pr_json(['success' => $ok ? 1 : 0, 'message' => $ok ? 'Penyesuaian reserve tersimpan.' : $db->error]);
}

if ($f === 'deleteReserveAdjustment') {
    pr_require_manage();
    $id = (int)proses_input('get', 'id');
    $ok = $db->query("DELETE FROM performance_reserve_adjustment WHERE id=$id");
    pr_json(['success' => $ok ? 1 : 0, 'message' => $ok ? 'Penyesuaian reserve dihapus.' : $db->error]);
}

if ($f === 'downloadHighlight') {
    $outletId = (int)proses_input('get', 'outlet');
    $period = trim((string)proses_input('get', 'period'));
    $mode = proses_input('get', 'mode') === 'adjusted' ? 'adjusted' : 'original';
    if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
        pr_json(['success' => 0, 'message' => 'Outlet atau periode tidak valid.'], 400);
    }
    include_once 'lib/xlsx_mini.php';
    include_once 'lib/generated_file.php';
    $setting = pr_get_setting($db, $outletId);
    $metrics = pr_cashflow_metrics($db, $outletId, $period, $mode, $setting);
    pr_apply_metric_override($db, $metrics, $outletId, $period, $mode, $setting);
    $metrics['setting'] = $setting;
    pr_apply_allocation($metrics, $setting, 0);
    $periodEsc = pr_esc($db, $period);
    $snapshotRes = $db->query("SELECT metrics_json FROM performance_monthly_snapshot WHERE outlet_id=$outletId AND period='$periodEsc' AND report_mode='$mode' LIMIT 1");
    if ($snapshotRes && $snapshotRes->num_rows > 0) {
        $snapshotMetrics = json_decode($snapshotRes->fetch_assoc()['metrics_json'] ?: '{}', true);
        if (is_array($snapshotMetrics) && !empty($snapshotMetrics)) $metrics = array_merge($metrics, $snapshotMetrics);
    }
    $outletName = 'Outlet ' . $outletId;
    $outletRes = $db->query("SELECT name FROM outlet WHERE id=$outletId LIMIT 1");
    if ($outletRes && $outletRes->num_rows > 0) $outletName = $outletRes->fetch_assoc()['name'];
    $rows = [
        [['value' => 'LAPORAN PERFORMANCE ' . strtoupper($outletName) . ' ' . $period, 'style' => 'title']],
        [['value' => 'Versi laporan: ' . ($mode === 'adjusted' ? 'Laporan Adjusted' : 'Laporan Asli'), 'style' => 'subtitle']],
        [''],
        [['value' => 'PENDAPATAN', 'style' => 'section']],
        ['OMZET', ['value' => (float)$metrics['gross_omzet'], 'type' => 'number', 'style' => 'currency']],
        [['value' => 'PENJUALAN PER KANAL', 'style' => 'section']],
    ];
    foreach (($metrics['sales_channels'] ?? []) as $channel) {
        $rows[] = [$channel['label'], ['value' => (float)$channel['amount'], 'type' => 'number', 'style' => 'currency']];
    }
    $rows = array_merge($rows, [
        ['PB1', ['value' => (float)$metrics['pb1'], 'type' => 'number', 'style' => 'currency']],
        ['SERVICE CHARGE', ['value' => (float)$metrics['service_charge'], 'type' => 'number', 'style' => 'currency']],
        ['TOTAL FEE', ['value' => (float)$metrics['platform_fee'], 'type' => 'number', 'style' => 'currency']],
        ['NETT OMZET', ['value' => (float)$metrics['nett_revenue'], 'type' => 'number', 'style' => 'total_currency']],
        [''],
        [['value' => 'OPERATIONAL', 'style' => 'section']],
    ]);
    foreach (($metrics['categories'] ?? []) as $category) {
        if (($category['type'] ?? '') !== 'EXPENSE') continue;
        $rows[] = [$category['category_name'], ['value' => (float)$category['amount'], 'type' => 'number', 'style' => 'currency']];
    }
    $rows[] = ['TOTAL EXPENSE', ['value' => (float)$metrics['expense_total'], 'type' => 'number', 'style' => 'total_currency']];
    $rows[] = ['PROFIT', ['value' => (float)$metrics['profit'], 'type' => 'number', 'style' => 'total_currency']];
    $rows[] = ['PROFIT MARGIN', ['value' => (float)$metrics['profit_margin'] / 100, 'type' => 'number', 'style' => 'total_percent']];
    $rows[] = [''];
    $rows[] = [['value' => 'PEMBAGIAN PROFIT', 'style' => 'section']];
    $rows[] = ['Profit Sharing ' . (float)($metrics['setting']['profit_sharing_percent'] ?? 0) . '%', ['value' => (float)($metrics['profit_sharing_amount'] ?? 0), 'type' => 'number', 'style' => 'currency']];
    $rows[] = ['Franchisee (hak) ' . (float)($metrics['setting']['franchisee_percent'] ?? 0) . '%', ['value' => (float)($metrics['franchisee_share'] ?? 0), 'type' => 'number', 'style' => 'currency']];
    $rows[] = ['Franchisee (setelah pengembalian investasi)', ['value' => (float)($metrics['franchisee_net_share'] ?? $metrics['franchisee_share'] ?? 0), 'type' => 'number', 'style' => 'currency']];
    $rows[] = ['Management ' . (float)($metrics['setting']['management_percent'] ?? 0) . '%', ['value' => (float)($metrics['management_share'] ?? 0), 'type' => 'number', 'style' => 'currency']];
    $rows[] = ['PENGEMBALIAN INVESTASI', ['value' => (float)($metrics['investment_return_amount'] ?? 0), 'type' => 'number', 'style' => 'currency']];
    $rows[] = ['RESERVE CASH', ['value' => (float)($metrics['reserve_cash_amount'] ?? 0), 'type' => 'number', 'style' => 'total_currency']];
    $storedName = 'performance_highlight_' . $outletId . '_' . $period . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.xlsx';
    $storedPath = rtrim(ss_generated_files_dir(), '/') . '/' . $storedName;
    ss_xlsx_write_file($storedPath, 'Highlights', $rows);
    $filename = 'Laporan_Performance_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $outletName) . '_' . $period . '.xlsx';
    ss_stream_file($storedPath, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}

if ($f === 'generateSnapshot') {
    $outletId = (int)proses_input('get', 'outlet');
    $period = trim((string)proses_input('get', 'period'));
    $mode = proses_input('get', 'mode') === 'adjusted' ? 'adjusted' : 'original';
    if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
        pr_json(['success' => 0, 'message' => 'Outlet atau periode tidak valid.'], 400);
    }
    $payload = json_decode(file_get_contents('php://input'), true) ?: [];
    $setting = pr_get_setting($db, $outletId);
    if (!empty($payload['disable_pb1_for_period'])) {
        $setting['tax_download_mode'] = 'sc_only';
        $setting['tax_download_effective_period'] = $period;
    }
    $report = new Report($db);
    $recon = $report->getCashFlowEndingReconciliation($outletId, $period, $mode);
    $metrics = pr_cashflow_metrics($db, $outletId, $period, $mode, $setting);
    pr_apply_metric_override($db, $metrics, $outletId, $period, $mode, $setting);
    $metrics['reconciliation'] = $recon;
    $metrics['setting'] = $setting;
    $metrics['investment_total'] = 0;
    $invRes = $db->query("SELECT COALESCE(SUM(amount),0) AS total FROM performance_investment_item WHERE outlet_id=$outletId AND is_active=1");
    if ($invRes && $invRes->num_rows > 0) $metrics['investment_total'] = (float)$invRes->fetch_assoc()['total'];
    pr_apply_allocation($metrics, $setting, $payload['investment_return_amount'] ?? 0);
    $adjustmentTotal = 0;
    $adjustmentPeriodEsc = pr_esc($db, $period);
    $adjustmentRes = $db->query("SELECT adjustment_type, amount FROM performance_reserve_adjustment WHERE outlet_id=$outletId AND period='$adjustmentPeriodEsc'");
    while ($adjustmentRes && $adjustmentRow = $adjustmentRes->fetch_assoc()) {
        $adjustmentTotal += (float)$adjustmentRow['amount'] * ($adjustmentRow['adjustment_type'] === 'investment_increase' ? -1 : 1);
    }
    pr_apply_reserve_adjustment($metrics, $adjustmentTotal);

    $soFhr = pr_so_fhr_comparison($db, $outletId, $period);
    $manualCalc = $payload['manual_calc'] ?? [];
    $googleRating = isset($payload['google_rating']) && $payload['google_rating'] !== '' ? pr_num($payload['google_rating']) : null;
    $googleReviewCount = isset($payload['google_review_count']) && $payload['google_review_count'] !== '' ? (int)$payload['google_review_count'] : null;
    $googleRatingDelta = isset($payload['google_rating_delta']) && $payload['google_rating_delta'] !== '' ? pr_num($payload['google_rating_delta']) : null;
    $notes = trim((string)($payload['notes'] ?? ''));

    $metricsJson = pr_esc($db, json_encode($metrics, JSON_UNESCAPED_UNICODE));
    $manualJson = pr_esc($db, json_encode($manualCalc, JSON_UNESCAPED_UNICODE));
    $soJson = pr_esc($db, json_encode($soFhr, JSON_UNESCAPED_UNICODE));
    $unrecordedJson = pr_esc($db, json_encode($recon['unrecorded_bank_expense_details'] ?? [], JSON_UNESCAPED_UNICODE));
    $notesEsc = pr_esc($db, $notes);
    $periodEsc = pr_esc($db, $period);
    $userEsc = pr_esc($db, $userId);
    $googleRatingSql = $googleRating === null ? "NULL" : (string)$googleRating;
    $googleReviewSql = $googleReviewCount === null ? "NULL" : (string)$googleReviewCount;
    $googleDeltaSql = $googleRatingDelta === null ? "NULL" : (string)$googleRatingDelta;

    $ok = $db->query("INSERT INTO performance_monthly_snapshot
        (outlet_id, period, report_mode, google_rating, google_review_count, google_rating_delta, manual_calc_json, metrics_json, so_fhr_comparison_json, unrecorded_mutation_json, notes, status, generated_by, generated_at)
        VALUES($outletId, '$periodEsc', '$mode', $googleRatingSql, $googleReviewSql, $googleDeltaSql, '$manualJson', '$metricsJson', '$soJson', '$unrecordedJson', '$notesEsc', 'DRAFT', '$userEsc', NOW())
        ON DUPLICATE KEY UPDATE
            google_rating=VALUES(google_rating),
            google_review_count=VALUES(google_review_count),
            google_rating_delta=VALUES(google_rating_delta),
            manual_calc_json=VALUES(manual_calc_json),
            metrics_json=VALUES(metrics_json),
            so_fhr_comparison_json=VALUES(so_fhr_comparison_json),
            unrecorded_mutation_json=VALUES(unrecorded_mutation_json),
            notes=VALUES(notes),
            generated_by=VALUES(generated_by),
            generated_at=NOW()");
    if (!$ok) pr_json(['success' => 0, 'message' => $db->error], 500);
    pr_json([
        'success' => 1,
        'message' => 'Snapshot performance berhasil dibuat.',
        'metrics' => $metrics,
        'so_fhr_comparison' => $soFhr,
        'unrecorded_mutations' => $recon['unrecorded_bank_expense_details'] ?? [],
    ]);
}

if ($f === 'finalizeSnapshot') {
    pr_require_manage();
    $outletId = (int)proses_input('get', 'outlet');
    $period = pr_esc($db, proses_input('get', 'period'));
    $mode = proses_input('get', 'mode') === 'adjusted' ? 'adjusted' : 'original';
    $userEsc = pr_esc($db, $userId);
    $snapshotRes = $db->query("SELECT * FROM performance_monthly_snapshot
        WHERE outlet_id=$outletId AND period='$period' AND report_mode='$mode' LIMIT 1");
    if (!$snapshotRes || $snapshotRes->num_rows === 0) {
        pr_json(['success' => 0, 'message' => 'Generate snapshot terlebih dahulu sebelum finalize.'], 400);
    }
    $snapshot = $snapshotRes->fetch_assoc();
    $metrics = json_decode($snapshot['metrics_json'] ?: '{}', true) ?: [];
    $profit = max(0, (float)($metrics['profit'] ?? 0));
    $franchiseeAmount = max(0, (float)($metrics['franchisee_share'] ?? 0));
    $managementAmount = max(0, (float)($metrics['management_share'] ?? 0));
    $investmentReturn = max(0, (float)($metrics['investment_return_amount'] ?? 0));
    $franchiseeNetAmount = max(0, (float)($metrics['franchisee_net_share'] ?? ($franchiseeAmount - $investmentReturn)));
    $reserveCash = max(0, (float)($metrics['reserve_cash_amount'] ?? ($profit - $franchiseeAmount - $managementAmount)));
    $snapshotId = (int)$snapshot['id'];
    $periodEsc = pr_esc($db, $period);
    $allocationOk = $db->query("INSERT INTO performance_snapshot_allocation
        (snapshot_id, outlet_id, period, profit_amount, profit_sharing_percent, franchisee_percent, management_percent, franchisee_amount, management_amount, investment_return_amount, reserve_cash_amount, created_by, created_at)
        VALUES($snapshotId, $outletId, '$periodEsc', $profit, " . (float)($metrics['setting']['profit_sharing_percent'] ?? 0) . ", " . (float)($metrics['setting']['franchisee_percent'] ?? 0) . ", " . (float)($metrics['setting']['management_percent'] ?? 0) . ", $franchiseeAmount, $managementAmount, $investmentReturn, $reserveCash, '$userEsc', NOW())
        ON DUPLICATE KEY UPDATE
            profit_amount=VALUES(profit_amount), profit_sharing_percent=VALUES(profit_sharing_percent), franchisee_percent=VALUES(franchisee_percent), management_percent=VALUES(management_percent), franchisee_amount=VALUES(franchisee_amount), management_amount=VALUES(management_amount), investment_return_amount=VALUES(investment_return_amount), reserve_cash_amount=VALUES(reserve_cash_amount)");
    if (!$allocationOk) pr_json(['success' => 0, 'message' => 'Alokasi snapshot gagal disimpan: ' . $db->error], 500);
    $ok = $db->query("UPDATE performance_monthly_snapshot
        SET status='FINAL', finalized_by='$userEsc', finalized_at=NOW()
        WHERE outlet_id=$outletId AND period='$period' AND report_mode='$mode'");
    pr_json(['success' => $ok ? 1 : 0, 'message' => $ok ? 'Snapshot difinalisasi dan alokasi disimpan.' : $db->error, 'allocation' => [
        'franchisee_amount' => $franchiseeNetAmount,
        'management_amount' => $managementAmount,
        'investment_return_amount' => $investmentReturn,
        'reserve_cash_amount' => $reserveCash,
    ]]);
}

pr_json(['success' => 0, 'message' => 'Action tidak dikenal.'], 400);
?>
