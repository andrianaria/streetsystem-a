<?php
require_once __DIR__ . '/../lib/runtime_config.php';

require_once __DIR__ . '/../lib/bca_cash_flow.php';

/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Report
{
    // database connection and table name
    private $conn;
    private $adjustedTableReady = false;

    private function toInt($value)
    {
        return intval($value);
    }

    private function esc($value)
    {
        return $this->conn->real_escape_string($value ?? '');
    }

    private function normalizeManagementFeeCashDate($date)
    {
        $date = trim((string)$date);
        if (preg_match('/^\d{4}-\d{2}$/', $date)) {
            $timestamp = strtotime($date . '-01');
            if ($timestamp !== false) {
                return date('Y-m-t', $timestamp);
            }
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }
        return $date;
    }

    private function normalizeManualOmzetAmounts($categoryId, &$subAmount, &$tax, &$serviceCharge, $amount, $headerId = 0)
    {
        // Manual income rows have no POS bill breakdown. Treat their entered
        // amount as both subtotal and total, with no PB1 or service charge.
        if ((int)$categoryId === 1 && (int)$headerId === 0 && (float)$subAmount <= 0) {
            $subAmount = (float)$amount;
            $tax = 0;
            $serviceCharge = 0;
        }
    }

    private function normalizeFloweeType($floweeType)
    {
        $type = strtolower(trim((string)$floweeType));
        $legacyCashflowTypes = [
            '',
            'all',
            'all_cashflow',
            'cashflow',
            'cash_flow',
            'petty_cash',
            'pettycash',
            'fee_grab',
            'grab_fee',
            'fee',
        ];
        if (in_array($type, $legacyCashflowTypes, true)) return 'cashflow';
        if (in_array($type, ['revenue', 'sales', 'income', 'pendapatan', 'penjualan'], true)) return 'revenue';
        return $type;
    }

    private function normalizeCashCountJson($value)
    {
        $defaults = [
            'hundredthousand' => 0,
            'fiftythousand' => 0,
            'twentythousand' => 0,
            'tenthousand' => 0,
            'fivethousand' => 0,
            'twothousand' => 0,
            'onethousand' => 0,
            'onethousandcoin' => 0,
            'fivehundred' => 0,
            'twohundred' => 0,
            'onehundred' => 0,
        ];

        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
        } elseif (is_object($value)) {
            $decoded = get_object_vars($value);
        } elseif (is_array($value)) {
            $decoded = $value;
        } else {
            $decoded = [];
        }

        if (!is_array($decoded)) {
            $decoded = [];
        }

        foreach ($defaults as $key => $defaultValue) {
            $defaults[$key] = isset($decoded[$key]) && is_numeric($decoded[$key])
                ? intval($decoded[$key])
                : $defaultValue;
        }

        return json_encode($defaults);
    }

    private function categoryHasActiveColumn()
    {
        $res = $this->conn->query("SHOW COLUMNS FROM category LIKE 'is_active'");
        return ($res && $res->num_rows > 0);
    }

    private function categoryHasProfitColumn()
    {
        $res = $this->conn->query("SHOW COLUMNS FROM category LIKE 'include_in_profit'");
        return ($res && $res->num_rows > 0);
    }

    private function paymentHasActiveColumn()
    {
        $res = $this->conn->query("SHOW COLUMNS FROM payment LIKE 'active'");
        return ($res && $res->num_rows > 0);
    }

    function ensureCashFlowReportExcludeColumn()
    {
        $res = $this->conn->query("SHOW COLUMNS FROM cash_flow_daily LIKE 'exclude_from_cashflow_profit'");
        if (!$res || $res->num_rows === 0) {
            $this->conn->query("ALTER TABLE cash_flow_daily ADD COLUMN exclude_from_cashflow_profit TINYINT(1) NOT NULL DEFAULT 0 AFTER unpaid");
        }
        $this->ensureCashFlowPerformanceIndexes();
    }

    private function ensureCashFlowPerformanceIndexes()
    {
        $indexes = [
            'cash_flow_daily' => [
                'idx_cfd_outlet_date_header' => 'ALTER TABLE cash_flow_daily ADD INDEX idx_cfd_outlet_date_header (outlet_id, cash_date, header_id)',
                'idx_cfd_outlet_date_category' => 'ALTER TABLE cash_flow_daily ADD INDEX idx_cfd_outlet_date_category (outlet_id, cash_date, category_id)',
            ],
            'cash_flow_header' => [
                'idx_cfh_outlet_date' => 'ALTER TABLE cash_flow_header ADD INDEX idx_cfh_outlet_date (outlet_id, cash_date, header_id)',
            ],
            'bca_bank_transaction_import' => [
                'idx_bca_outlet_date_type' => 'ALTER TABLE bca_bank_transaction_import ADD INDEX idx_bca_outlet_date_type (outlet_id, transaction_date, transaction_type)',
            ],
        ];

        foreach ($indexes as $table => $tableIndexes) {
            $tableRes = $this->conn->query("SHOW TABLES LIKE '" . $this->esc($table) . "'");
            if (!$tableRes || $tableRes->num_rows === 0) continue;
            foreach ($tableIndexes as $indexName => $alterSql) {
                $indexRes = $this->conn->query("SHOW INDEX FROM `$table` WHERE Key_name = '" . $this->esc($indexName) . "'");
                if (!$indexRes || $indexRes->num_rows === 0) {
                    $this->conn->query($alterSql);
                }
            }
        }
    }

    private function ensureAdjustedCashFlowTable()
    {
        if ($this->adjustedTableReady) return true;
        $this->ensureCashFlowReportExcludeColumn();
        $query = "CREATE TABLE IF NOT EXISTS cash_flow_daily_adjusted (
            cash_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            original_cash_id INT DEFAULT NULL,
            header_id INT NOT NULL DEFAULT 0,
            cash_date DATE NOT NULL,
            outlet_id INT NOT NULL,
            category_id INT NOT NULL,
            payment_id INT NOT NULL DEFAULT 1,
            ref_no VARCHAR(255) DEFAULT NULL,
            sub_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            tax DECIMAL(18,2) NOT NULL DEFAULT 0,
            service_charge DECIMAL(18,2) NOT NULL DEFAULT 0,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            remarks VARCHAR(500) DEFAULT NULL,
            unpaid TINYINT(1) NOT NULL DEFAULT 0,
            exclude_from_cashflow_profit TINYINT(1) NOT NULL DEFAULT 0,
            created_by VARCHAR(100) DEFAULT NULL,
            created_date DATETIME DEFAULT NULL,
            last_modified_by VARCHAR(100) DEFAULT NULL,
            last_modified_date DATETIME DEFAULT NULL,
            adjusted_created_at DATETIME NOT NULL,
            adjusted_updated_at DATETIME DEFAULT NULL,
            is_manually_edited TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (cash_id),
            UNIQUE KEY uq_cash_flow_adjusted_original (original_cash_id),
            KEY idx_cash_flow_adjusted_outlet_date (outlet_id, cash_date),
            KEY idx_cash_flow_adjusted_header (header_id),
            KEY idx_cash_flow_adjusted_category (category_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $ok = $this->conn->query($query);
        if ($ok) {
            $columns = $this->conn->query("SHOW COLUMNS FROM cash_flow_daily_adjusted");
            if (!$columns) return false;
            $fields = [];
            while ($column = $columns->fetch_assoc()) $fields[$column['Field']] = $column;
            if (($fields['original_cash_id']['Null'] ?? '') === 'NO') {
                if (!$this->conn->query("ALTER TABLE cash_flow_daily_adjusted MODIFY original_cash_id INT DEFAULT NULL")) return false;
            }
            if (!isset($fields['is_manually_edited'])) {
                if (!$this->conn->query("ALTER TABLE cash_flow_daily_adjusted ADD COLUMN is_manually_edited TINYINT(1) NOT NULL DEFAULT 0")) return false;
            }
            $indexRes = $this->conn->query("SHOW INDEX FROM cash_flow_daily_adjusted WHERE Key_name = 'uq_cash_flow_adjusted_original'");
            if (!$indexRes || $indexRes->num_rows === 0) {
                if (!$this->conn->query("ALTER TABLE cash_flow_daily_adjusted ADD UNIQUE KEY uq_cash_flow_adjusted_original (original_cash_id)")) return false;
            }
            $this->adjustedTableReady = true;
        }
        return $ok;
    }

    private function syncAdjustedCashFlow($outlet, $date)
    {
        if (!$this->ensureAdjustedCashFlowTable()) {
            return false;
        }
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        if ($outletId <= 0) return false;

        $this->conn->query("DELETE adj FROM cash_flow_daily_adjusted adj
            LEFT JOIN cash_flow_daily cfd ON cfd.cash_id = adj.original_cash_id
            WHERE adj.outlet_id = $outletId
              AND adj.cash_date LIKE '$dateLike'
              AND adj.original_cash_id IS NOT NULL
              AND cfd.cash_id IS NULL");

        $updateQuery = "UPDATE cash_flow_daily_adjusted adj
            JOIN cash_flow_daily cfd ON cfd.cash_id = adj.original_cash_id
            SET adj.header_id = cfd.header_id,
                adj.cash_date = cfd.cash_date,
                adj.outlet_id = cfd.outlet_id,
                adj.category_id = cfd.category_id,
                adj.payment_id = cfd.payment_id,
                adj.ref_no = cfd.ref_no,
                adj.sub_amount = COALESCE(cfd.sub_amount, 0),
                adj.tax = COALESCE(cfd.tax, 0),
                adj.service_charge = COALESCE(cfd.service_charge, 0),
                adj.amount = COALESCE(cfd.amount, 0),
                adj.remarks = cfd.remarks,
                adj.unpaid = COALESCE(cfd.unpaid, 0),
                adj.created_by = cfd.created_by,
                adj.created_date = cfd.created_date,
                adj.last_modified_by = cfd.last_modified_by,
                adj.last_modified_date = cfd.last_modified_date,
                adj.adjusted_updated_at = NOW()
            WHERE cfd.outlet_id = $outletId
              AND cfd.cash_date LIKE '$dateLike'
              AND adj.is_manually_edited = 0
              AND cfd.cash_id IS NOT NULL
              AND cfd.cash_id > 0";
        $this->conn->query($updateQuery);

        $query = "INSERT IGNORE INTO cash_flow_daily_adjusted
            (original_cash_id, header_id, cash_date, outlet_id, category_id, payment_id, ref_no,
             sub_amount, tax, service_charge, amount, remarks, unpaid, exclude_from_cashflow_profit,
             created_by, created_date, last_modified_by, last_modified_date, adjusted_created_at)
            SELECT
                cfd.cash_id,
                cfd.header_id,
                cfd.cash_date,
                cfd.outlet_id,
                cfd.category_id,
                cfd.payment_id,
                cfd.ref_no,
                COALESCE(cfd.sub_amount, 0),
                COALESCE(cfd.tax, 0),
                COALESCE(cfd.service_charge, 0),
                COALESCE(cfd.amount, 0),
                cfd.remarks,
                COALESCE(cfd.unpaid, 0),
                0,
                cfd.created_by,
                cfd.created_date,
                cfd.last_modified_by,
                cfd.last_modified_date,
                NOW()
            FROM cash_flow_daily cfd
            WHERE cfd.outlet_id = $outletId
              AND cfd.cash_date LIKE '$dateLike'
              AND cfd.cash_id IS NOT NULL
              AND cfd.cash_id > 0";
        return $this->conn->query($query);
    }

    private function cashFlowSourceTable($mode, $outlet = null, $date = null)
    {
        if ($mode === 'adjusted') {
            if ($outlet !== null && $date !== null) {
                $this->syncAdjustedCashFlow($outlet, $date);
            } else {
                $this->ensureAdjustedCashFlowTable();
            }
            return 'cash_flow_daily_adjusted';
        }
        return 'cash_flow_daily';
    }

    private function activeCashFlowCondition($alias = 'cfd')
    {
        return "COALESCE($alias.exclude_from_cashflow_profit, 0) = 0";
    }

    private function reportModeCashFlowCondition($mode = 'original', $alias = 'cfd')
    {
        return $mode === 'adjusted' ? $this->activeCashFlowCondition($alias) : "1=1";
    }

    private function extractSoFhrReference($value)
    {
        if (!preg_match('/SO-FHR\s*\/?\s*(20\d{2})\s*\/?\s*(XII|XI|IX|VIII|VII|VI|IV|V|III|II|I)\s*\/?\s*(\d{1,4})/i', (string)$value, $match)) {
            return null;
        }
        return 'SO-FHR/' . $match[1] . '/' . strtoupper($match[2]) . '/' . str_pad($match[3], 3, '0', STR_PAD_LEFT);
    }

    private function ensureCategoryActiveColumn()
    {
        if (!$this->categoryHasActiveColumn()) {
            $this->conn->query("ALTER TABLE category ADD COLUMN is_active TINYINT NOT NULL DEFAULT 1");
        }
        return $this->categoryHasActiveColumn();
    }

    private function ensureCategoryProfitColumn()
    {
        if (!$this->categoryHasProfitColumn()) {
            $this->conn->query("ALTER TABLE category ADD COLUMN include_in_profit TINYINT NOT NULL DEFAULT 1 AFTER is_active");
        }
        return $this->categoryHasProfitColumn();
    }

    private function ensureServiceChargeExpenseCategory()
    {
        $this->ensureCategoryActiveColumn();
        $this->ensureCategoryProfitColumn();
        $result = $this->conn->query("SELECT category_id FROM category WHERE UPPER(TRIM(category_name)) = 'SERVICE CHARGE' AND type = 'EXPENSE' LIMIT 1");
        if ($result && $result->num_rows === 0) {
            $this->conn->query("INSERT INTO category(category_name, type, outlet_id, remarks, payment_id, is_fee, is_active, include_in_profit)
                VALUES('SERVICE CHARGE', 'EXPENSE', 0, 'Pengurang cash flow; tidak dihitung ulang pada laporan profit.', 0, 0, 1, 0)");
        }
    }

    private function ensurePaymentActiveColumn()
    {
        if (!$this->paymentHasActiveColumn()) {
            $this->conn->query("ALTER TABLE payment ADD COLUMN active TINYINT NOT NULL DEFAULT 1");
        }
        return $this->paymentHasActiveColumn();
    }

    private function getOutletCreatedDateExpr(): string
    {
        $cols = [];
        $res = $this->conn->query("SHOW COLUMNS FROM outlet");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $cols[strtolower($r['Field'])] = true;
            }
        }
        // Prefer opening_date when available (explicit business meaning)
        $candidates = ['opening_date', 'created_date', 'created_at', 'created', 'opened_date', 'start_date'];
        foreach ($candidates as $c) {
            if (isset($cols[$c])) {
                return "DATE(o.$c)";
            }
        }
        return "NULL";
    }

    // constructor with $db as database connection
    public function __construct($db)
    {
        $this->conn = $db;
    }

    function getBcaStatementCloseStatus($outlet, $period)
    {
        $outletId = intval($outlet);
        $period = trim((string)$period);
        if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return ['success' => 0, 'closed' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }
        $periodEsc = $this->esc($period);
        $result = $this->conn->query("SELECT closed_by, closed_at FROM bca_statement_closing WHERE outlet_id = $outletId AND period_month = '$periodEsc' LIMIT 1");
        if (!$result) return ['success' => 0, 'closed' => 0, 'message' => $this->conn->error];
        $row = $result->fetch_assoc();
        return [
            'success' => 1,
            'closed' => $row ? 1 : 0,
            'closed_by' => $row['closed_by'] ?? null,
            'closed_at' => $row['closed_at'] ?? null,
        ];
    }

    function setBcaStatementCloseStatus($outlet, $period, $closed, $user)
    {
        $outletId = intval($outlet);
        $period = trim((string)$period);
        if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }
        $periodEsc = $this->esc($period);
        $userEsc = $this->esc($user);
        if (!ss_bca_cash_flow_lock($this->conn, $outletId)) {
            return ['success' => 0, 'message' => 'Mutasi outlet ini sedang diproses. Silakan coba lagi.'];
        }
        try {
            if (intval($closed) === 1) {
                $ok = $this->conn->query("INSERT INTO bca_statement_closing (outlet_id, period_month, closed_by, closed_at)
                    VALUES ($outletId, '$periodEsc', '$userEsc', NOW())
                    ON DUPLICATE KEY UPDATE closed_by = '$userEsc', closed_at = NOW()");
            } else {
                $ok = $this->conn->query("DELETE FROM bca_statement_closing WHERE outlet_id = $outletId AND period_month = '$periodEsc'");
            }
            if (!$ok) return ['success' => 0, 'message' => $this->conn->error];
            return $this->getBcaStatementCloseStatus($outletId, $period);
        } finally {
            ss_bca_cash_flow_unlock($this->conn, $outletId);
        }
    }

    // read OUTLET
    function readPayment()
    {
        $this->ensurePaymentActiveColumn();
        $query = "select payment_id as id, payment_name as name
         from payment
         where active = 1
         order by name asc ";
        $res = $this->conn->query($query);
        return $res;
    }

    function getPaymentAdminList()
    {
        $this->ensurePaymentActiveColumn();
        $query = "SELECT payment_id, payment_name, remarks, voucher, active
            FROM payment
            ORDER BY payment_name ASC";
        return $this->conn->query($query);
    }

    function createPaymentAdmin($row)
    {
        $this->ensurePaymentActiveColumn();
        $name = $this->esc($row->payment_name ?? '');
        $remarks = $this->esc($row->remarks ?? '');
        $voucher = $this->toInt($row->voucher ?? 0);
        $active = $this->toInt($row->active ?? 1);
        if ($name === '') return false;

        $query = "INSERT INTO payment(payment_name, remarks, voucher, active)
            VALUES('$name', '$remarks', $voucher, $active)";
        $res = $this->conn->query($query);
        if ($res) return $this->conn->insert_id;
        return false;
    }

    function updatePaymentAdmin($row)
    {
        $this->ensurePaymentActiveColumn();
        $id = $this->toInt($row->payment_id ?? 0);
        if ($id <= 0) return false;

        $name = $this->esc($row->payment_name ?? '');
        $remarks = $this->esc($row->remarks ?? '');
        $voucher = $this->toInt($row->voucher ?? 0);
        $active = $this->toInt($row->active ?? 1);
        if ($name === '') return false;

        $query = "UPDATE payment
            SET payment_name = '$name',
                remarks = '$remarks',
                voucher = $voucher,
                active = $active
            WHERE payment_id = $id";
        return $this->conn->query($query);
    }

    function readExpense()
    {
        $this->ensureServiceChargeExpenseCategory();
        $activeWhere = $this->categoryHasActiveColumn() ? " and is_active = 1" : "";
        $query = "select category_id as id, category_name as name
         from category
         where type = 'EXPENSE' $activeWhere
         order by name asc ";
        $res = $this->conn->query($query);
        return $res;
    }

    function readIncome()
    {
        $activeWhere = $this->categoryHasActiveColumn() ? " and is_active = 1" : "";
        $query = "select category_id as id, category_name as name
         from category
         where type = 'INCOME' $activeWhere
         order by name asc ";
        $res = $this->conn->query($query);
        return $res;
    }

    function getCategoryList()
    {
        $this->ensureServiceChargeExpenseCategory();
        $query = "SELECT c.category_id, c.category_name, c.type, c.outlet_id, c.remarks, c.payment_id, c.is_fee, c.is_active, c.include_in_profit,
                (SELECT COUNT(*) FROM cash_flow_daily cfd WHERE cfd.category_id = c.category_id) as usage_count,
                (SELECT COUNT(*) FROM fee f WHERE f.category_id = c.category_id) as fee_usage_count
            FROM category c
            ORDER BY type ASC, category_name ASC";
        return $this->conn->query($query);
    }

    function createCategory($row)
    {
        $this->ensureCategoryActiveColumn();
        $this->ensureCategoryProfitColumn();
        $name = $this->esc($row->category_name ?? '');
        $type = strtoupper(trim((string)($row->type ?? 'EXPENSE')));
        if ($type !== 'INCOME' && $type !== 'EXPENSE') $type = 'EXPENSE';
        $outletId = $this->toInt($row->outlet_id ?? 0);
        $remarks = $this->esc($row->remarks ?? '');
        $paymentId = $this->toInt($row->payment_id ?? 0);
        $isFee = $this->toInt($row->is_fee ?? 0);
        $isActive = $this->toInt($row->is_active ?? 1);
        $includeInProfit = $this->toInt($row->include_in_profit ?? 1);

        if ($name === '') return false;

        $query = "INSERT INTO category(category_name, type, outlet_id, remarks, payment_id, is_fee, is_active, include_in_profit)
            VALUES('$name', '$type', $outletId, '$remarks', $paymentId, $isFee, $isActive, $includeInProfit)";
        $res = $this->conn->query($query);
        if ($res) return $this->conn->insert_id;
        return false;
    }

    function updateCategory($row)
    {
        $this->ensureCategoryActiveColumn();
        $this->ensureCategoryProfitColumn();
        $id = $this->toInt($row->category_id ?? 0);
        if ($id <= 0) return false;

        $name = $this->esc($row->category_name ?? '');
        $type = strtoupper(trim((string)($row->type ?? 'EXPENSE')));
        if ($type !== 'INCOME' && $type !== 'EXPENSE') $type = 'EXPENSE';
        $outletId = $this->toInt($row->outlet_id ?? 0);
        $remarks = $this->esc($row->remarks ?? '');
        $paymentId = $this->toInt($row->payment_id ?? 0);
        $isFee = $this->toInt($row->is_fee ?? 0);
        $isActive = $this->toInt($row->is_active ?? 1);
        $includeInProfit = $this->toInt($row->include_in_profit ?? 1);

        if ($name === '') return false;

        $query = "UPDATE category
            SET category_name = '$name',
                type = '$type',
                outlet_id = $outletId,
                remarks = '$remarks',
                payment_id = $paymentId,
                is_fee = $isFee,
                is_active = $isActive,
                include_in_profit = $includeInProfit
            WHERE category_id = $id";
        return $this->conn->query($query);
    }

    function getCategoryUsageCount($categoryId)
    {
        $id = $this->toInt($categoryId);
        if ($id <= 0) return 0;
        $total = 0;
        $res = $this->conn->query("SELECT COUNT(*) as total FROM cash_flow_daily WHERE category_id = $id");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            $total += intval($row['total'] ?? 0);
        }
        $res2 = $this->conn->query("SELECT COUNT(*) as total FROM fee WHERE category_id = $id");
        if ($res2 && $res2->num_rows > 0) {
            $row2 = $res2->fetch_assoc();
            $total += intval($row2['total'] ?? 0);
        }
        return $total;
    }

    function deleteCategory($categoryId)
    {
        $id = $this->toInt($categoryId);
        if ($id <= 0) return false;
        if ($this->getCategoryUsageCount($id) > 0) {
            return ['success' => 0, 'error' => 'CATEGORY_IN_USE', 'message' => 'Category sudah dipakai transaksi atau fee, ubah menjadi inactive saja.'];
        }
        $query = "DELETE FROM category WHERE category_id = $id";
        $res = $this->conn->query($query);
        return ['success' => ($res ? 1 : 0), 'error' => ($res ? null : 'DELETE_FAILED'), 'message' => ($res ? null : 'Gagal hapus category.')];
    }

    function getRoyaltyReport($date)
    {
        $dateLike = $this->esc($date) . "%"; // YYYY-MM%
        $createdExpr = $this->getOutletCreatedDateExpr();
        $discountExpr = "CASE WHEN $createdExpr IS NOT NULL AND $createdExpr >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR) THEN 1 ELSE 0 END";
        $operatingDaysExpr = "CASE WHEN $createdExpr IS NOT NULL THEN DATEDIFF(CURDATE(), $createdExpr) ELSE NULL END";
        $monthEsc = $this->esc($date);

        // Note:
        // - Gross omzet: sum(amount) for category_id = 1 (OMZET) for the month
        // - PB1: sum(tax) from OMZET rows
        // - Service charge: sum(service_charge) from OMZET rows
        // - Commission fee: sum(amount) where category.is_fee = true
        // - Nett omzet: gross - pb1 - sc - commission fee
        // - Royalty: 3% of nett omzet
        $query = "
            SELECT
                o.id as outlet_id,
                o.name as outlet_name,
                $createdExpr as opening_date,
                $operatingDaysExpr as operating_days,
                COALESCE(omz.gross_omzet, 0) as gross_omzet,
                COALESCE(omz.pb1, 0) as pb1,
                COALESCE(omz.service_charge, 0) as service_charge,
                COALESCE(fee.commission_fee, 0) as commission_fee,
                (COALESCE(omz.gross_omzet, 0) - COALESCE(omz.pb1, 0) - COALESCE(omz.service_charge, 0) - COALESCE(fee.commission_fee, 0)) as nett_omzet,
                COALESCE(o.nett_revenue_target, 20000000) as nett_revenue_target,
                (
                    CASE
                        WHEN (COALESCE(omz.gross_omzet, 0) - COALESCE(omz.pb1, 0) - COALESCE(omz.service_charge, 0) - COALESCE(fee.commission_fee, 0))
                            < COALESCE(o.nett_revenue_target, 20000000)
                        THEN 0
                        ELSE ((COALESCE(omz.gross_omzet, 0) - COALESCE(omz.pb1, 0) - COALESCE(omz.service_charge, 0) - COALESCE(fee.commission_fee, 0)) * 0.03)
                    END
                ) as royalty,
                $discountExpr as discount_default,
                COALESCE(ri.status, 'UNPAID') as invoice_status,
                ri.paid_at,
                ri.paid_by,
                ri.paid_ref,
                ri.discount50 as invoice_discount50
            FROM outlet o
            LEFT JOIN (
                SELECT
                    outlet_id,
                    COALESCE(SUM(amount),0) as gross_omzet,
                    COALESCE(SUM(tax),0) as pb1,
                    COALESCE(SUM(service_charge),0) as service_charge
                FROM cash_flow_daily
                WHERE cash_date LIKE '$dateLike'
                  AND category_id = 1
                GROUP BY outlet_id
            ) omz ON omz.outlet_id = o.id
            LEFT JOIN (
                SELECT
                    cfd.outlet_id,
                    COALESCE(SUM(cfd.amount),0) as commission_fee
                FROM cash_flow_daily cfd
                JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.cash_date LIKE '$dateLike'
                  AND c.is_fee is true
                GROUP BY cfd.outlet_id
            ) fee ON fee.outlet_id = o.id
            LEFT JOIN royalty_invoice ri
                ON ri.outlet_id = o.id
                AND ri.month = '$monthEsc'
            WHERE o.status = 'ACTIVE'
              AND (o.royalty = 1 OR o.royalty = true)
            ORDER BY o.name ASC
        ";
        return $this->conn->query($query);
    }

    function getRoyaltyRow($outletId, $date)
    {
        $outletIdInt = $this->toInt($outletId);
        $dateLike = $this->esc($date) . "%"; // YYYY-MM%
        $createdExpr = $this->getOutletCreatedDateExpr();
        $discountExpr = "CASE WHEN $createdExpr IS NOT NULL AND $createdExpr >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR) THEN 1 ELSE 0 END";
        $operatingDaysExpr = "CASE WHEN $createdExpr IS NOT NULL THEN DATEDIFF(CURDATE(), $createdExpr) ELSE NULL END";
        $monthEsc = $this->esc($date);

        $query = "
            SELECT
                o.id as outlet_id,
                o.name as outlet_name,
                $createdExpr as opening_date,
                $operatingDaysExpr as operating_days,
                COALESCE(omz.gross_omzet, 0) as gross_omzet,
                COALESCE(omz.pb1, 0) as pb1,
                COALESCE(omz.service_charge, 0) as service_charge,
                COALESCE(fee.commission_fee, 0) as commission_fee,
                (COALESCE(omz.gross_omzet, 0) - COALESCE(omz.pb1, 0) - COALESCE(omz.service_charge, 0) - COALESCE(fee.commission_fee, 0)) as nett_omzet,
                COALESCE(o.nett_revenue_target, 20000000) as nett_revenue_target,
                (
                    CASE
                        WHEN (COALESCE(omz.gross_omzet, 0) - COALESCE(omz.pb1, 0) - COALESCE(omz.service_charge, 0) - COALESCE(fee.commission_fee, 0))
                            < COALESCE(o.nett_revenue_target, 20000000)
                        THEN 0
                        ELSE ((COALESCE(omz.gross_omzet, 0) - COALESCE(omz.pb1, 0) - COALESCE(omz.service_charge, 0) - COALESCE(fee.commission_fee, 0)) * 0.03)
                    END
                ) as royalty,
                $discountExpr as discount_default,
                COALESCE(ri.status, 'UNPAID') as invoice_status,
                ri.paid_at,
                ri.paid_by,
                ri.paid_ref,
                ri.discount50 as invoice_discount50
            FROM outlet o
            LEFT JOIN (
                SELECT
                    outlet_id,
                    COALESCE(SUM(amount),0) as gross_omzet,
                    COALESCE(SUM(tax),0) as pb1,
                    COALESCE(SUM(service_charge),0) as service_charge
                FROM cash_flow_daily
                WHERE cash_date LIKE '$dateLike'
                  AND category_id = 1
                GROUP BY outlet_id
            ) omz ON omz.outlet_id = o.id
            LEFT JOIN (
                SELECT
                    cfd.outlet_id,
                    COALESCE(SUM(cfd.amount),0) as commission_fee
                FROM cash_flow_daily cfd
                JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.cash_date LIKE '$dateLike'
                  AND c.is_fee is true
                GROUP BY cfd.outlet_id
            ) fee ON fee.outlet_id = o.id
            LEFT JOIN royalty_invoice ri
                ON ri.outlet_id = o.id
                AND ri.month = '$monthEsc'
            WHERE o.id = $outletIdInt
              AND o.status = 'ACTIVE'
              AND (o.royalty = 1 OR o.royalty = true)
            LIMIT 1
        ";
        return $this->conn->query($query);
    }

    function readFee($outlet_id)
    {
        $query = "select fee_id as id, fee.payment_id, percentage, fee.category_id, category_name as name, tax
         from fee, category
         where fee.outlet_id = $outlet_id and fee.category_id = category.category_id";
        $res = $this->conn->query($query);
        return $res;
    }

    function getFeeSetupList($outletId)
    {
        $outletId = $this->toInt($outletId);
        $query = "SELECT
                f.fee_id,
                f.outlet_id,
                f.payment_id,
                p.payment_name,
                f.category_id,
                c.category_name,
                c.is_fee,
                f.percentage,
                f.tax
            FROM fee f
            LEFT JOIN payment p ON p.payment_id = f.payment_id
            LEFT JOIN category c ON c.category_id = f.category_id
            WHERE f.outlet_id = $outletId
            ORDER BY p.payment_name ASC, c.category_name ASC, f.fee_id ASC";
        return $this->conn->query($query);
    }

    function createFeeSetup($row)
    {
        $outletId = $this->toInt($row->outlet_id ?? 0);
        $paymentId = $this->toInt($row->payment_id ?? 0);
        $categoryId = $this->toInt($row->category_id ?? 0);
        $percentage = floatval($row->percentage ?? 0);
        $tax = $this->toInt($row->tax ?? 0);

        if ($outletId <= 0 || $paymentId <= 0 || $categoryId <= 0) return false;

        $query = "INSERT INTO fee(payment_id, category_id, outlet_id, percentage, tax)
            VALUES($paymentId, $categoryId, $outletId, $percentage, $tax)";
        $res = $this->conn->query($query);
        if ($res) return $this->conn->insert_id;
        return false;
    }

    function updateFeeSetup($row)
    {
        $feeId = $this->toInt($row->fee_id ?? 0);
        if ($feeId <= 0) return false;

        $outletId = $this->toInt($row->outlet_id ?? 0);
        $paymentId = $this->toInt($row->payment_id ?? 0);
        $categoryId = $this->toInt($row->category_id ?? 0);
        $percentage = floatval($row->percentage ?? 0);
        $tax = $this->toInt($row->tax ?? 0);
        if ($outletId <= 0 || $paymentId <= 0 || $categoryId <= 0) return false;

        $query = "UPDATE fee
            SET outlet_id = $outletId,
                payment_id = $paymentId,
                category_id = $categoryId,
                percentage = $percentage,
                tax = $tax
            WHERE fee_id = $feeId";
        return $this->conn->query($query);
    }

    function bulkUpsertFeeSetup($row, $outletIds)
    {
        $paymentId = $this->toInt($row->payment_id ?? 0);
        $categoryId = $this->toInt($row->category_id ?? 0);
        $percentage = floatval($row->percentage ?? 0);
        $tax = $this->toInt($row->tax ?? 0);
        $outletIds = array_values(array_unique(array_filter(array_map('intval', (array)$outletIds), function ($id) {
            return $id > 0;
        })));

        if ($paymentId <= 0 || $categoryId <= 0 || count($outletIds) === 0 || $percentage < 0) {
            return ['success' => 0, 'error' => 'INVALID_DATA'];
        }

        $percentageSql = number_format($percentage, 6, '.', '');
        $inserted = 0;
        $updated = 0;
        $this->conn->begin_transaction();

        try {
            foreach ($outletIds as $outletId) {
                $existing = $this->conn->query("SELECT fee_id FROM fee
                    WHERE outlet_id = $outletId
                      AND payment_id = $paymentId
                      AND category_id = $categoryId");

                if ($existing && $existing->num_rows > 0) {
                    $ok = $this->conn->query("UPDATE fee
                        SET percentage = $percentageSql, tax = $tax
                        WHERE outlet_id = $outletId
                          AND payment_id = $paymentId
                          AND category_id = $categoryId");
                    if (!$ok) throw new Exception($this->conn->error);
                    $updated++;
                } else {
                    $ok = $this->conn->query("INSERT INTO fee(payment_id, category_id, outlet_id, percentage, tax)
                        VALUES($paymentId, $categoryId, $outletId, $percentageSql, $tax)");
                    if (!$ok) throw new Exception($this->conn->error);
                    $inserted++;
                }
            }

            $this->conn->commit();
            return [
                'success' => 1,
                'inserted' => $inserted,
                'updated' => $updated,
                'total' => count($outletIds),
            ];
        } catch (Throwable $error) {
            $this->conn->rollback();
            return ['success' => 0, 'error' => 'BULK_SAVE_FAILED', 'message' => $error->getMessage()];
        }
    }

    function deleteFeeSetup($feeId)
    {
        $feeId = $this->toInt($feeId);
        if ($feeId <= 0) return false;
        return $this->conn->query("DELETE FROM fee WHERE fee_id = $feeId");
    }

    function checkTodayHeader($outlet, $date)
    {
        $outlet = $this->toInt($outlet);
        $date = $this->esc($date);
        $query = "select * from cash_flow_header
         where cash_date = '$date' and outlet_id = $outlet order by header_id";
        $res = $this->conn->query($query);
        return $res;
    }

    function checkTodayDetail($id)
    {
        $id = $this->toInt($id);
        $query = "select cfd.*, c.type from cash_flow_daily cfd, category c
         where cfd.header_id = $id and cfd.category_id = c.category_id order by cfd.cash_id";
        $res = $this->conn->query($query);
        return $res;
    }

    function checkTodayAdjustedDetail($outlet, $date)
    {
        $this->syncAdjustedCashFlow($outlet, $date);
        $outletId = $this->toInt($outlet);
        $dateEsc = $this->esc($date);
        $query = "select cfd.*, c.type
            from cash_flow_daily_adjusted cfd
            join category c on cfd.category_id = c.category_id
            where cfd.outlet_id = $outletId
              and cfd.cash_date = '$dateEsc'
            order by cfd.cash_id asc";
        return $this->conn->query($query);
    }

    function checkCashCount($id)
    {
        $query = "select * from cash_count
         where header_id = $id";
        $res = $this->conn->query($query);
        return $res;
    }

    function ensureExpenseProofTable()
    {
        $query = "CREATE TABLE IF NOT EXISTS cash_flow_expense_proof (
            proof_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            header_id INT NOT NULL,
            row_no INT NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            original_name VARCHAR(255) DEFAULT NULL,
            mime_type VARCHAR(120) DEFAULT NULL,
            file_size INT DEFAULT 0,
            created_by VARCHAR(100) DEFAULT NULL,
            created_date DATETIME DEFAULT NULL,
            updated_by VARCHAR(100) DEFAULT NULL,
            updated_date DATETIME DEFAULT NULL,
            PRIMARY KEY (proof_id),
            UNIQUE KEY uq_header_row (header_id, row_no),
            KEY idx_header_id (header_id),
            KEY idx_file_path (file_path)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        return $this->conn->query($query);
    }

    function getExpenseProofs($id, $ensureTable = true)
    {
        if ($ensureTable && !$this->ensureExpenseProofTable()) return false;
        $id = $this->toInt($id);
        $query = "SELECT * FROM cash_flow_expense_proof WHERE header_id = $id ORDER BY row_no ASC";
        return $this->conn->query($query);
    }

    function getCashBeginning($outlet, $date)
    {
        $query = "select cash_end from cash_flow_header
            where  cash_date ='$date' and outlet_id = $outlet ";

        $res = $this->conn->query($query);
        return $res;
    }

    function insertHeader($outlet, $date, $user, $cash, $total_cash)
    {
        $outlet = intval($outlet);
        $date = $this->conn->real_escape_string((string)$date);
        $user = $this->conn->real_escape_string((string)$user);
        $cash = is_numeric($cash) ? floatval($cash) : 0;
        $total_cash = is_numeric($total_cash) ? floatval($total_cash) : 0;
        $query = "INSERT INTO cash_flow_header(outlet_id, cash_date, cash_beginning, cash_end, status, json_income,
            json_expense, created_by, created_date) VALUES ($outlet,'$date',$cash,$total_cash,'','','','$user','" . gmdate('Y-m-d') . "')";
        $res = $this->conn->query($query);
        if ($res) {
            return $this->conn->insert_id;
        }
        return $res;
    }

    function updateHeader($id, $cash, $total_cash)
    {
        $id = intval($id);
        $cash = is_numeric($cash) ? floatval($cash) : 0;
        $total_cash = is_numeric($total_cash) ? floatval($total_cash) : 0;
        $query = "UPDATE cash_flow_header set cash_beginning = $cash, cash_end = $total_cash where header_id = $id";
        $res = $this->conn->query($query);
        return $res;
    }

    function insertData($id, $value, $outlet, $date, $user)
    {
        $id = intval($id);
        $outlet = intval($outlet);
        $categoryId = intval($value->category_id ?? 0);
        $paymentId = intval($value->payment_id ?? 1);
        $refNo = $this->esc($value->ref_no ?? '');
        $remarks = $this->esc($value->remarks ?? '');
        $date = $this->esc($date);
        $user = $this->esc($user);
        $subAmount = floatval($value->sub_amount ?? 0);
        $tax = floatval($value->tax ?? 0);
        $serviceCharge = floatval($value->service_charge ?? 0);
        $amount = floatval($value->amount ?? 0);
        $unpaid = intval($value->unpaid ?? 0);
        $this->normalizeManualOmzetAmounts($categoryId, $subAmount, $tax, $serviceCharge, $amount, $id);
        $query = "INSERT INTO cash_flow_daily( header_id, cash_date, outlet_id, category_id,
payment_id, ref_no,sub_amount, tax, service_charge, amount, remarks, created_by, created_date, last_modified_by, last_modified_date, unpaid)
VALUES ($id,'$date',$outlet,$categoryId,$paymentId,
'$refNo',$subAmount,$tax,$serviceCharge,$amount,'$remarks','$user','" . gmdate('Y-m-d') . "'
,'$user','" . gmdate('Y-m-d') . "', $unpaid)";
        $res = $this->conn->query($query);
        return $res;
    }

    function saveExternalDataPreservingIds($rows, $outlet, $period, $user)
    {
        $outletId = $this->toInt($outlet);
        if ($outletId <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$period)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }
        if (!is_array($rows)) return ['success' => 0, 'message' => 'Data Income/Expense tidak valid.'];
        if (!ss_bca_cash_flow_lock($this->conn, $outletId)) {
            return ['success' => 0, 'message' => 'Mutasi outlet ini sedang diproses. Silakan coba lagi.'];
        }
        try {
            if (!$this->conn->begin_transaction()) throw new RuntimeException($this->conn->error);
            $result = $this->writeExternalRows($rows, $outletId, $period, $user);
            if (!$this->conn->commit()) throw new RuntimeException($this->conn->error);
            return $result;
        } catch (InvalidArgumentException $error) {
            $this->conn->rollback();
            return ['success' => 0, 'message' => $error->getMessage()];
        } catch (Throwable $error) {
            $this->conn->rollback();
            error_log('Income/Expense save: ' . $error->getMessage());
            return ['success' => 0, 'message' => 'Perubahan Income/Expense gagal disimpan.'];
        } finally {
            ss_bca_cash_flow_unlock($this->conn, $outletId);
        }
    }

    function saveExternalAdjustedData($rows, $outlet, $period, $user)
    {
        $outletId = $this->toInt($outlet);
        if ($outletId <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$period)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }
        if (!is_array($rows)) return ['success' => 0, 'message' => 'Data Income/Expense tidak valid.'];

        try {
            // DDL commits implicitly in MySQL. Prepare the table before saving the batch.
            if (!$this->ensureAdjustedCashFlowTable() || !$this->conn->begin_transaction()) {
                throw new RuntimeException($this->conn->error);
            }
            $result = $this->writeExternalAdjustedRows($rows, $outletId, $period, $user);
            if (!$this->conn->commit()) throw new RuntimeException($this->conn->error);
            return $result;
        } catch (InvalidArgumentException $error) {
            $this->conn->rollback();
            return ['success' => 0, 'message' => $error->getMessage()];
        } catch (Throwable $error) {
            $this->conn->rollback();
            error_log('Adjusted Income/Expense save: ' . $error->getMessage());
            return ['success' => 0, 'message' => 'Perubahan Income/Expense adjusted gagal disimpan.'];
        }
    }

    private function writeExternalAdjustedRows($rows, $outletId, $period, $user)
    {
        $updated = 0;
        $inserted = 0;
        foreach ($rows as $row) {
            if (!is_object($row)) throw new InvalidArgumentException('Baris Income/Expense tidak valid.');
            $label = !empty($row->no) ? 'Baris ' . $this->toInt($row->no) . ' — ' : '';
            if (!empty($row->cash_id)) {
                $result = $this->updateAdjustedCashFlowItem($row, $outletId, $user);
                if (empty($result['success'])) throw new InvalidArgumentException($label . $result['message']);
                $result = $this->setCashFlowReportExclusion(
                    $row->cash_id, $outletId, $row->exclude_from_cashflow_profit ?? 0, $user, 'adjusted'
                );
                if (empty($result['success'])) throw new InvalidArgumentException($label . $result['message']);
                $updated++;
                continue;
            }

            $description = trim((string)($row->ref_no ?? ''));
            $amount = $row->amount ?? 0;
            if ($description === '' && ($amount === '' || (is_numeric($amount) && (float)$amount === 0.0))
                && trim((string)($row->remarks ?? '')) === '') continue;
            if ($description === '') throw new InvalidArgumentException($label . 'Keterangan wajib diisi.');
            if (!is_numeric($amount) || !is_finite((float)$amount)) {
                throw new InvalidArgumentException($label . 'Jumlah harus berupa angka.');
            }
            $roundedAmount = round((float)$amount, 2);
            $isExpense = strtoupper(trim((string)($row->type ?? 'EXPENSE'))) === 'EXPENSE';
            if ($roundedAmount === 0.0) {
                throw new InvalidArgumentException($label . 'Jumlah tidak boleh 0.');
            }
            if ($roundedAmount < 0 && !$isExpense) {
                throw new InvalidArgumentException($label . 'Jumlah harus lebih dari 0.');
            }

            $cashDate = trim((string)($row->cash_date ?? ''));
            $cashDate = $cashDate === '' ? $period . '-01' : $cashDate;
            if (substr($cashDate, 0, 7) !== $period) {
                throw new InvalidArgumentException($label . 'Tanggal transaksi harus berada dalam periode yang dipilih.');
            }
            $result = $this->insertAdjustedCashFlowItem($row, $outletId, $cashDate, $user);
            if (empty($result['success'])) throw new InvalidArgumentException($label . $result['message']);
            $inserted++;
        }
        return ['success' => 1, 'updated' => $updated, 'inserted' => $inserted];
    }

    private function writeExternalRows($rows, $outletId, $period, $user)
    {
        $dateLike = $this->esc($period) . '-%';
        $userEsc = $this->esc($user);
        $existingRows = [];
        $existingRes = $this->conn->query("SELECT *
            FROM cash_flow_daily
            WHERE header_id = 0
              AND cash_date LIKE '$dateLike'
              AND outlet_id = $outletId
              AND ref_no NOT LIKE 'SO-FHR%'
              AND ref_no NOT LIKE 'PO-FHR%'
              AND ref_no NOT LIKE 'REFUND - SO-FHR%'
              AND ref_no NOT LIKE 'REFUND SO-FHR%'");
        if (!$existingRes) throw new RuntimeException($this->conn->error);
        while ($row = $existingRes->fetch_assoc()) {
            $existingRows[(int)$row['cash_id']] = $row;
        }

        $inserted = 0;
        $updated = 0;
        $deleted = 0;
        $previewHashes = [];
        $closed = null;
        foreach ($rows as $row) {
            if (!is_object($row)) throw new InvalidArgumentException('Baris Income/Expense tidak valid.');
            $cashId = $this->toInt($row->cash_id ?? 0);
            $refNoRaw = trim((string)($row->ref_no ?? ''));
            if ($cashId <= 0 && $refNoRaw === '') continue;
            $oldRow = $existingRows[$cashId] ?? null;
            if ($cashId > 0 && !$oldRow) {
                throw new InvalidArgumentException('Transaksi sudah berubah sejak halaman dibuka. Muat ulang data sebelum menyimpan.');
            }
            $bcaHash = (string)($oldRow['bca_transaction_hash'] ?? '');
            if ($oldRow && $bcaHash === '' && (!empty($oldRow['is_bca_mutation']) || stripos((string)$oldRow['remarks'], 'Import BCA - ') === 0)) {
                $bcaHash = $this->findBcaTransactionHash($outletId, $oldRow['cash_date'], $oldRow['ref_no'], $oldRow['amount']);
            }
            if ($refNoRaw === '') {
                if ($bcaHash !== '') $this->updateBcaStaging($outletId, $bcaHash, null);
                if (!$this->conn->query("DELETE FROM cash_flow_daily WHERE cash_id = $cashId AND outlet_id = $outletId AND header_id = 0")) {
                    throw new RuntimeException($this->conn->error);
                }
                $deleted++;
                continue;
            }

            $cashDate = substr((string)($row->cash_date ?? ''), 0, 10);
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cashDate, $date) || !checkdate((int)$date[2], (int)$date[3], (int)$date[1])) {
                throw new InvalidArgumentException('Tanggal transaksi tidak valid.');
            }
            $categoryId = $this->toInt($row->category_id ?? 0);
            if ($categoryId <= 0) throw new InvalidArgumentException('Pilih kategori untuk semua transaksi sebelum menyimpan.');
            $paymentId = $this->toInt($row->payment_id ?? 1);
            if ($paymentId <= 0) $paymentId = 1;
            $refNo = $this->esc($refNoRaw);
            $remarks = $this->esc($row->remarks ?? '');
            $subAmount = floatval($row->sub_amount ?? 0);
            $tax = floatval($row->tax ?? 0);
            $serviceCharge = floatval($row->service_charge ?? 0);
            $amount = floatval($row->amount ?? 0);
            $unpaid = intval($row->unpaid ?? 0);
            if (!$oldRow && !empty($row->is_bca_mutation)) {
                $bcaHash = (string)($row->bca_transaction_hash ?? '');
                if (!preg_match('/^[a-f0-9]{64}$/', $bcaHash)) throw new InvalidArgumentException('Upload kembali file mutasi untuk memuat identitas transaksinya.');
                if (isset($previewHashes[$bcaHash])) continue;
                $previewHashes[$bcaHash] = true;
                $hashEsc = $this->esc($bcaHash);
                $destinationPeriod = substr($cashDate, 0, 7);
                $bank = $this->conn->query("SELECT bti.*, EXISTS (
                        SELECT 1 FROM bca_statement_closing closing WHERE closing.outlet_id = bti.outlet_id
                          AND closing.period_month IN (LEFT(bti.transaction_date, 7), '$destinationPeriod')
                    ) AS period_closed
                    FROM bca_bank_transaction_import bti
                    WHERE bti.outlet_id = $outletId AND bti.transaction_hash = '$hashEsc' AND bti.transaction_type = 'DB'");
                if (!$bank) throw new RuntimeException($this->conn->error);
                $bankRow = $bank->fetch_assoc();
                if (!$bankRow || !empty($bankRow['manual_excluded']) || !empty($bankRow['is_so_fhr'])) throw new InvalidArgumentException('Transaksi mutasi tidak dapat ditambahkan. Muat ulang data.');
                $closed = $closed ?? $this->getBcaStatementCloseStatus($outletId, $period);
                if (empty($closed['success'])) throw new RuntimeException('BCA closing status could not be read');
                if (!empty($closed['closed']) || !empty($bankRow['period_closed'])) throw new InvalidArgumentException('Periode mutasi BCA sudah ditutup.');
                $stableHash = ss_bca_transaction_hash($outletId, $bankRow['account_number'], $bankRow['transaction_date'], $bankRow['amount'], $bankRow['transaction_type'], $bankRow['balance']);
                if (ss_bca_existing_cash_flow_id($this->conn, $outletId, $bcaHash, $stableHash, $bankRow['transaction_date'], $bankRow['description'], $bankRow['amount'])) {
                    throw new InvalidArgumentException('Transaksi mutasi sudah tercatat. Muat ulang data sebelum menyimpan.');
                }
            }
            $bcaHashEsc = $this->esc($bcaHash);
            $this->normalizeManualOmzetAmounts($categoryId, $subAmount, $tax, $serviceCharge, $amount);

            if ($oldRow) {
                $bcaFields = $bcaHash !== ''
                    ? ", is_bca_mutation = 1, bca_transaction_hash = '$bcaHashEsc'"
                    : '';
                $ok = $this->conn->query("UPDATE cash_flow_daily
                    SET cash_date = '$cashDate',
                        category_id = $categoryId,
                        payment_id = $paymentId,
                        ref_no = '$refNo',
                        sub_amount = $subAmount,
                        tax = $tax,
                        service_charge = $serviceCharge,
                        amount = $amount,
                        remarks = '$remarks',
                        unpaid = $unpaid,
                        last_modified_by = '$userEsc',
                        last_modified_date = NOW()$bcaFields
                    WHERE cash_id = $cashId
                      AND outlet_id = $outletId
                      AND header_id = 0");
                if (!$ok) throw new RuntimeException($this->conn->error);
                $updated++;
            } else {
                $insertValue = (object)[
                    'category_id' => $categoryId,
                    'payment_id' => $paymentId,
                    'ref_no' => $refNoRaw,
                    'sub_amount' => $subAmount,
                    'tax' => $tax,
                    'service_charge' => $serviceCharge,
                    'amount' => $amount,
                    'remarks' => $row->remarks ?? '',
                    'unpaid' => $unpaid,
                ];
                $ok = $this->insertData(0, $insertValue, $outletId, $cashDate, $user);
                if (!$ok) throw new RuntimeException($this->conn->error);
                $newId = $this->toInt($this->conn->insert_id);
                if ($newId > 0 && $bcaHash !== '') {
                    $linked = $this->conn->query("UPDATE cash_flow_daily
                        SET is_bca_mutation = 1, bca_transaction_hash = '$bcaHashEsc'
                        WHERE cash_id = $newId AND outlet_id = $outletId");
                    if (!$linked) throw new RuntimeException($this->conn->error);
                }
                $inserted++;
            }
            if ($bcaHash !== '') $this->updateBcaStaging($outletId, $bcaHash, $categoryId);
        }

        return [
            'success' => 1,
            'updated' => $updated,
            'inserted' => $inserted,
            'deleted' => $deleted,
        ];
    }

    private function updateBcaStaging($outletId, $hash, $categoryId)
    {
        $hashEsc = $this->esc($hash);
        $change = $categoryId === null ? 'manual_excluded = 1' : 'matched_category_id = ' . (int)$categoryId;
        $ok = $this->conn->query("UPDATE bca_bank_transaction_import
            SET $change
            WHERE outlet_id = $outletId AND transaction_hash = '$hashEsc'");
        if (!$ok) throw new RuntimeException($this->conn->error);
    }

    function findBcaTransactionHash($outletId, $cashDate, $refNo, $amount)
    {
        $outletId = intval($outletId);
        $cashDateEsc = $this->esc($cashDate);
        $refNoEsc = $this->esc($refNo);
        $amount = floatval($amount);
        if ($outletId <= 0 || $cashDateEsc === '' || $refNoEsc === '') return '';
        $table = $this->conn->query("SHOW TABLES LIKE 'bca_bank_transaction_import'");
        if (!$table || $table->num_rows === 0) return '';
        $result = $this->conn->query("SELECT transaction_hash
            FROM bca_bank_transaction_import
            WHERE outlet_id = $outletId
              AND transaction_date = '$cashDateEsc'
              AND transaction_type = 'DB'
              AND description = '$refNoEsc'
              AND (ABS(amount - $amount) < 0.01 OR ROUND(amount) = $amount)
            ORDER BY id ASC LIMIT 1");
        if (!$result || !$result->num_rows) return '';
        return trim((string)($result->fetch_assoc()['transaction_hash'] ?? ''));
    }

    function insertSpoil($id, $value, $outlet, $spoil_date, $user)
    {
        $id = intval($id);
        $outlet = intval($outlet);
        $ingredientId = intval($value->ingredient_id ?? 0);
        $measurement = ($value->measurement === null || $value->measurement === '') ? 0 : floatval($value->measurement);
        $remarks = $this->conn->real_escape_string((string)($value->remarks ?? ''));
        $userEsc = $this->conn->real_escape_string((string)$user);
        $spoilDateEsc = $this->conn->real_escape_string((string)$spoil_date);
        $spoilCost = ($value->spoil_cost === null || $value->spoil_cost === '') ? 0 : floatval($value->spoil_cost);

        $query = "INSERT INTO `rollrock_admin`.`spoil_list`
                    (
                    `header_id`,
                    `ingredient_id`,
                    `measurement`,
                    `remarks`,
                    `created_by`,
                    `created_date`,
                    `updated_by`,
                    `updated_date`,
                    `outlet_id`,
                    `spoil_date`,
                    `spoil_cost`)
                    VALUES
                    (
                    $id,
                    $ingredientId,
                    $measurement,
                    '$remarks',
                    '$userEsc',
                    '" . gmdate('Y-m-d') . "',
                    '$userEsc',
                    '" . gmdate('Y-m-d') . "',
                    $outlet,
                    '$spoilDateEsc',
                    $spoilCost
                    )";
        $res = $this->conn->query($query);
        return $res;
    }

    function insertStock($id, $value, $outlet, $stock_date, $user)
    {
        $id = intval($id);
        $outlet = intval($outlet);
        $ingredientId = intval($value->ingredient_id ?? 0);
        $measurement = ($value->measurement === null || $value->measurement === '') ? 0 : floatval($value->measurement);
        $remarks = $this->conn->real_escape_string((string)($value->remarks ?? ''));
        $userEsc = $this->conn->real_escape_string((string)$user);
        $stockDateEsc = $this->conn->real_escape_string((string)$stock_date);
        $stockCost = ($value->stock_cost === null || $value->stock_cost === '') ? 0 : floatval($value->stock_cost);

        $query = "INSERT INTO `rollrock_admin`.`stock_list`
                    (
                    `header_id`,
                    `ingredient_id`,
                    `measurement`,
                    `remarks`,
                    `created_by`,
                    `created_date`,
                    `updated_by`,
                    `updated_date`,
                    `outlet_id`,
                    `stock_date`,
                    `stock_cost`)
                    VALUES
                    (
                    $id,
                    $ingredientId,
                    $measurement,
                    '$remarks',
                    '$userEsc',
                    '" . gmdate('Y-m-d') . "',
                    '$userEsc',
                    '" . gmdate('Y-m-d') . "',
                    $outlet,
                    '$stockDateEsc',
                    $stockCost
                    )";
        $res = $this->conn->query($query);
        return $res;
    }

    function deleteData($id, $replaceStock)
    {
        $id = $this->toInt($id);
        if ($id <= 0) return false;
        $tables = ['cash_flow_daily', 'cash_count', 'spoil_list'];
        if ($replaceStock) $tables[] = 'stock_list';
        foreach ($tables as $table) {
            if (!$this->conn->query("DELETE FROM $table WHERE header_id = $id")) return false;
        }
        return true;
    }

    function replaceExpenseProofs($headerId, $proofRows, $user)
    {
        $headerId = intval($headerId);
        $userEsc = $this->conn->real_escape_string((string)$user);
        $now = gmdate('Y-m-d H:i:s');
        if (!$this->conn->query("DELETE FROM cash_flow_expense_proof WHERE header_id = $headerId")) return false;

        if (!is_array($proofRows)) return true;

        foreach ($proofRows as $row) {
            $rowNo = intval($row['row_no'] ?? 0);
            $filePath = $this->conn->real_escape_string((string)($row['file_path'] ?? ''));
            if ($rowNo <= 0 || $filePath === '') continue;
            $originalName = $this->conn->real_escape_string((string)($row['original_name'] ?? ''));
            $mimeType = $this->conn->real_escape_string((string)($row['mime_type'] ?? ''));
            $fileSize = intval($row['file_size'] ?? 0);
            $query = "INSERT INTO cash_flow_expense_proof
                (header_id, row_no, file_path, original_name, mime_type, file_size, created_by, created_date, updated_by, updated_date)
                VALUES
                ($headerId, $rowNo, '$filePath', '$originalName', '$mimeType', $fileSize, '$userEsc', '$now', '$userEsc', '$now')";
            if (!$this->conn->query($query)) return false;
        }
        return true;
    }

    function countExpenseProofByPath($filePath)
    {
        $filePathEsc = $this->conn->real_escape_string((string)$filePath);
        $query = "SELECT COUNT(*) AS total FROM cash_flow_expense_proof WHERE file_path = '$filePathEsc'";
        $res = $this->conn->query($query);
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return intval($row['total'] ?? 0);
        }
        return null;
    }

    function insertCashCount($id, $cash_count, $total_cash, $total_cashcount, $cash_taken, $taken_by, $date, $user, $cash_put, $put_by)
    {
        $id = intval($id);
        $total_cash = floatval($total_cash);
        $total_cashcount = floatval($total_cashcount);
        $cash_taken = ($cash_taken === null || $cash_taken === '') ? 0 : floatval($cash_taken);
        $cash_put = ($cash_put === null || $cash_put === '') ? 0 : floatval($cash_put);
        $taken_by = $this->conn->real_escape_string((string)$taken_by);
        $put_by = $this->conn->real_escape_string((string)$put_by);
        $cash_count = $this->conn->real_escape_string($this->normalizeCashCountJson($cash_count));
        $user = $this->conn->real_escape_string((string)$user);
        $date = $this->conn->real_escape_string((string)$date);
        $diff = $total_cash - $total_cashcount;

        $nextId = 1;
        $idRes = $this->conn->query("SELECT COALESCE(MAX(cash_count_id), 0) + 1 as next_id FROM cash_count");
        if ($idRes && $idRes->num_rows > 0) {
            $nextRow = $idRes->fetch_assoc();
            $nextId = intval($nextRow['next_id']);
        }

        $query = "INSERT INTO cash_count(cash_count_id, header_id, cash_count_date, cash_count_total, cash_diff,
            cash_taken, json_cashcount, taken_by, reason, created_by, created_date, cash_put, put_by)
             VALUES ($nextId, $id,'$date',$total_cashcount,
            $diff,$cash_taken,'$cash_count','$taken_by','','$user','" . gmdate('Y-m-d') . "', $cash_put, '$put_by')";
        $res = $this->conn->query($query);
        return $res;
    }

    function getExternalData($outlet, $date, $mode = 'original')
    {
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $query = "select cfd.*, cat.category_name, cat.type, p.payment_name from $cashFlowTable cfd, category cat, payment p
            where header_id = 0 and cfd.outlet_id = $outletId and cash_date like '$dateLike'
            and p.payment_id = cfd.payment_id and cfd.category_id =cat.category_id
             and ref_no NOT LIKE 'SO-FHR%'
             and ref_no NOT LIKE 'PO-FHR%'  and ref_no NOT LIKE 'REFUND - SO-FHR%'
             and ref_no NOT LIKE 'REFUND SO-FHR%'
             order by cash_date asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getExternalFhrData($outlet, $date)
    {
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $query = "select cfd.*, cat.category_name, cat.type, p.payment_name from cash_flow_daily cfd, category cat, payment p
            where header_id = 0 and cfd.outlet_id = $outletId and cash_date like '$dateLike'
            and p.payment_id = cfd.payment_id and cfd.category_id =cat.category_id
            and (
                ref_no LIKE 'SO-FHR%'
                OR ref_no LIKE 'REFUND - SO-FHR%'
                OR ref_no LIKE 'REFUND SO-FHR%'
            )
             order by cash_date asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function deleteExternal($date, $outlet)
    {
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $query = "DELETE FROM cash_flow_daily where header_id = 0 and cash_date like '$dateLike' and outlet_id = $outletId
        and ref_no NOT LIKE 'SO-FHR%'
             and ref_no NOT LIKE 'PO-FHR%'  and ref_no NOT LIKE 'REFUND - SO-FHR%'
             and ref_no NOT LIKE 'REFUND SO-FHR%'";
        $res = $this->conn->query($query);
        return $res;
    }

    function updateExternalFhrRow($cashId, $outlet, $cashDate, $categoryId, $user, $amount = null, $canEditAmount = false)
    {
        $cashIdInt = $this->toInt($cashId);
        $outletId = $this->toInt($outlet);
        $categoryIdInt = $this->toInt($categoryId);
        $cashDateEsc = $this->esc($cashDate);
        $userEsc = $this->esc($user);
        $today = gmdate('Y-m-d');
        $amountInt = $this->toInt($amount);
        $amountSql = $canEditAmount ? "amount = $amountInt,\n                " : "";

        $query = "UPDATE cash_flow_daily
            SET cash_date = '$cashDateEsc',
                category_id = $categoryIdInt,
                $amountSql
                last_modified_by = '$userEsc',
                last_modified_date = '$today'
            WHERE cash_id = $cashIdInt
                AND outlet_id = $outletId
                AND header_id = 0
                AND (
                    ref_no LIKE 'SO-FHR%'
                    OR ref_no LIKE 'REFUND - SO-FHR%'
                    OR ref_no LIKE 'REFUND SO-FHR%'
                )";
        return $this->conn->query($query);
    }

    function deleteInvestment($date, $outlet)
    {
        $query = "DELETE FROM cash_flow_daily where header_id = 0 and
            cash_date like '" . $date . "%' and outlet_id = $outlet and ref_no like 'LAST AMOUNT%'";
        $res = $this->conn->query($query);
        return $res;
    }

    function getCashFlowData($outlet, $date, $mode = 'original')
    {
        $this->ensureCashFlowReportExcludeColumn();
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $monthStart = $this->esc($date) . "-01";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');

        $query = "select a.* from (
                    select
                        cfd.cash_id,
                        cfd.header_id,
                        cfd.cash_date,
                        cfd.outlet_id,
                        cfd.category_id,
                        cfd.payment_id,
                        cfd.ref_no,
                        cfd.amount,
                        cfd.tax,
                        cfd.sub_amount,
                        CASE WHEN cfd.category_id = 1 THEN GREATEST(COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0) - COALESCE(cfd.amount, 0), 0) ELSE 0 END as discount,
                        cfd.service_charge,
                        cfd.remarks,
                        cfd.unpaid,
                        cfd.exclude_from_cashflow_profit,
                        cfd.created_by,
                        cfd.created_date,
                        cfd.last_modified_by,
                        cfd.last_modified_date,
                        cat.category_name,
                        cat.type,
                        cat.is_fee,
                        p.payment_name
                    from $cashFlowTable cfd
                    join category cat on cfd.category_id = cat.category_id
                    join payment p on p.payment_id = cfd.payment_id
                    where cfd.header_id = 0 and $activeCashFlow

                    UNION ALL

                    select
                        min(cfd.cash_id) as cash_id,
                        cfd.header_id,
                        cfd.cash_date,
                        cfd.outlet_id,
                        cfd.category_id,
                        min(cfd.payment_id) as payment_id,
                        min(cfd.ref_no) as ref_no,
                        sum(cfd.amount) as amount,
                        sum(cfd.tax) as tax,
                        sum(cfd.sub_amount) as sub_amount,
                        sum(CASE WHEN cfd.category_id = 1 THEN GREATEST(COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0) - COALESCE(cfd.amount, 0), 0) ELSE 0 END) as discount,
                        sum(cfd.service_charge) as service_charge,
                        min(cfd.remarks) as remarks,
                        min(cfd.unpaid) as unpaid,
                        max(cfd.exclude_from_cashflow_profit) as exclude_from_cashflow_profit,
                        min(cfd.created_by) as created_by,
                        min(cfd.created_date) as created_date,
                        min(cfd.last_modified_by) as last_modified_by,
                        min(cfd.last_modified_date) as last_modified_date,
                        c.category_name,
                        c.type,
                        c.is_fee,
                        min(p.payment_name) as payment_name
                    from $cashFlowTable cfd
                    join category c on cfd.category_id = c.category_id
                    join payment p on p.payment_id = cfd.payment_id
                    where cfd.header_id <> 0 and cfd.category_id = 1 and $activeCashFlow
                    group by cfd.header_id, cfd.cash_date, cfd.outlet_id, cfd.category_id, c.category_name, c.type, c.is_fee

                    UNION ALL

                    select
                        min(cfd.cash_id) as cash_id,
                        cfd.header_id,
                        cfd.cash_date,
                        cfd.outlet_id,
                        cfd.category_id,
                        cfd.payment_id,
                        cfd.ref_no,
                        sum(cfd.amount) as amount,
                        sum(cfd.tax) as tax,
                        sum(cfd.sub_amount) as sub_amount,
                        sum(CASE WHEN cfd.category_id = 1 THEN GREATEST(COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0) - COALESCE(cfd.amount, 0), 0) ELSE 0 END) as discount,
                        sum(cfd.service_charge) as service_charge,
                        min(cfd.remarks) as remarks,
                        min(cfd.unpaid) as unpaid,
                        max(cfd.exclude_from_cashflow_profit) as exclude_from_cashflow_profit,
                        min(cfd.created_by) as created_by,
                        min(cfd.created_date) as created_date,
                        min(cfd.last_modified_by) as last_modified_by,
                        min(cfd.last_modified_date) as last_modified_date,
                        c.category_name,
                        c.type,
                        c.is_fee,
                        p.payment_name
                    from $cashFlowTable cfd
                    join category c on cfd.category_id = c.category_id
                    join payment p on p.payment_id = cfd.payment_id
                    where cfd.header_id <> 0 and cfd.category_id <> 1 and $activeCashFlow
                    group by
                        cfd.header_id,
                        cfd.cash_date,
                        cfd.outlet_id,
                        cfd.category_id,
                        cfd.payment_id,
                        cfd.ref_no,
                        c.category_name,
                        c.type,
                        c.is_fee,
                        p.payment_name
                ) as a
                where a.outlet_id = $outletId and a.cash_date like '$dateLike'
                order by a.cash_date";

        $res = $this->conn->query($query);

        return $res;
    }

    function getCashFlowEndingReconciliation($outlet, $date, $mode = 'original')
    {
        $this->ensureCashFlowReportExcludeColumn();
        $outletId = $this->toInt($outlet);
        $dateEsc = $this->esc($date);
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');
        $revenueCashFlowTable = 'cash_flow_daily';
        $revenueActiveCashFlow = $this->reportModeCashFlowCondition('original', 'cfd');
        $monthStart = $dateEsc . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $nextMonthFirst = date('Y-m-d', strtotime($monthEnd . ' +1 day'));
        $bankStart = date('Y-m-d', strtotime($monthStart . ' +1 day'));

        $result = [
            'period_start' => $monthStart,
            'period_end' => $monthEnd,
            'bank_period_start' => $bankStart,
            'bank_period_end' => $nextMonthFirst,
            'bank_ending_balance' => 0,
            'bank_ending_balance_date' => null,
            'bank_next_day_balance' => 0,
            'bank_next_day_balance_date' => null,
            'cash_ending_balance' => 0,
            'cash_ending_balance_date' => null,
            'revenue_reconciliation_base_difference' => 0,
            'revenue_reconciliation_difference' => 0,
            'inventory_adjustment' => 0,
            'inventory_adjustment_raw' => 0,
            'inventory_adjustment_details' => [],
            'so_fhr_refund_difference' => 0,
            'so_fhr_refund_details' => [],
            'unrecorded_bank_expense' => 0,
            'unrecorded_bank_expense_count' => 0,
            'unrecorded_bank_expense_details' => [],
            'complete_ending_balance' => 0,
            'system_ending_balance' => 0,
            'difference' => 0,
            'has_bank_mutation' => 0,
        ];

        $cashSql = "SELECT cash_date, cash_end
            FROM cash_flow_header
            WHERE outlet_id = $outletId
              AND cash_date >= '$monthStart'
              AND cash_date <= '$monthEnd'
            ORDER BY cash_date DESC, header_id DESC
            LIMIT 1";
        $cashRes = $this->conn->query($cashSql);
        if ($cashRes && $cashRes->num_rows > 0) {
            $row = $cashRes->fetch_assoc();
            $result['cash_ending_balance'] = floatval($row['cash_end']);
            $result['cash_ending_balance_date'] = $row['cash_date'];
        }

        $systemSql = "SELECT
                COALESCE(SUM(CASE WHEN c.type = 'INCOME' THEN cfd.amount ELSE 0 END), 0) -
                COALESCE(SUM(CASE WHEN c.type = 'EXPENSE' THEN cfd.amount ELSE 0 END), 0) AS ending_balance
            FROM $cashFlowTable cfd
            JOIN category c ON c.category_id = cfd.category_id
            WHERE cfd.outlet_id = $outletId
              AND $activeCashFlow
              AND cfd.cash_date >= '$monthStart'
              AND cfd.cash_date <= '$monthEnd'";
        $systemRes = $this->conn->query($systemSql);
        if ($systemRes && $systemRes->num_rows > 0) {
            $result['system_ending_balance'] = floatval($systemRes->fetch_assoc()['ending_balance']);
        }

        $inventorySql = "SELECT
                cfd.cash_id,
                cfd.cash_date,
                COALESCE(cfd.ref_no, '') AS ref_no,
                c.category_name,
                c.type,
                COALESCE(cfd.remarks, '') AS remarks,
                COALESCE(cfd.amount, 0) AS amount,
                CASE WHEN c.type = 'INCOME' THEN COALESCE(cfd.amount, 0) ELSE -COALESCE(cfd.amount, 0) END AS signed_amount
            FROM $cashFlowTable cfd
            JOIN category c ON c.category_id = cfd.category_id
            WHERE cfd.outlet_id = $outletId
              AND $activeCashFlow
              AND cfd.cash_date >= '$monthStart'
              AND cfd.cash_date <= '$monthEnd'
              AND (
                UPPER(TRIM(COALESCE(cfd.ref_no, ''))) = 'BAHAN BAKU INVENTORY'
                OR UPPER(TRIM(COALESCE(cfd.remarks, ''))) = 'BAHAN BAKU INVENTORY'
              )
            ORDER BY cfd.cash_date ASC, cfd.cash_id ASC";
        $inventoryRes = $this->conn->query($inventorySql);
        if ($inventoryRes) {
            while ($row = $inventoryRes->fetch_assoc()) {
                $signedAmount = floatval($row['signed_amount']);
                $result['inventory_adjustment_raw'] += $signedAmount;
                $result['inventory_adjustment_details'][] = [
                    'cash_id' => intval($row['cash_id']),
                    'cash_date' => $row['cash_date'],
                    'ref_no' => $row['ref_no'],
                    'category_name' => $row['category_name'],
                    'type' => $row['type'],
                    'remarks' => $row['remarks'],
                    'amount' => floatval($row['amount']),
                    'signed_amount' => $signedAmount,
                ];
            }
            $result['inventory_adjustment'] = abs($result['inventory_adjustment_raw']);
        }

        $tableRes = $this->conn->query("SHOW TABLES LIKE 'bca_bank_transaction_import'");
        if ($tableRes && $tableRes->num_rows > 0) {
            $result['has_bank_mutation'] = 1;
            $this->ensureBankMutationManualConfirmColumns();
            $cashDepositColumn = $this->conn->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE 'is_cash_deposit'");
            $cashDepositExpr = ($cashDepositColumn && $cashDepositColumn->num_rows > 0) ? "COALESCE(is_cash_deposit, 0)" : "0";
            $soFhrColumn = $this->conn->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE 'is_so_fhr'");
            $soFhrExpr = ($soFhrColumn && $soFhrColumn->num_rows > 0) ? "COALESCE(is_so_fhr, 0)" : "0";
            $soFhrRefColumn = $this->conn->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE 'so_fhr_ref'");
            $soFhrRefSelect = ($soFhrRefColumn && $soFhrRefColumn->num_rows > 0) ? "so_fhr_ref" : "NULL AS so_fhr_ref";
            $soFhrRefMatch = ($soFhrRefColumn && $soFhrRefColumn->num_rows > 0)
                ? "OR (bti.so_fhr_ref IS NOT NULL AND COALESCE(cfd.ref_no, '') LIKE CONCAT('%', bti.so_fhr_ref, '%'))"
                : "";

            $bankSql = "SELECT transaction_date, balance
                FROM bca_bank_transaction_import
                WHERE outlet_id = $outletId
                  AND transaction_date >= '$monthStart'
                  AND transaction_date <= '$monthEnd'
                  AND balance IS NOT NULL
                ORDER BY transaction_date DESC, id DESC
                LIMIT 1";
            $bankRes = $this->conn->query($bankSql);
            if ($bankRes && $bankRes->num_rows > 0) {
                $row = $bankRes->fetch_assoc();
                $result['bank_ending_balance'] = floatval($row['balance']);
                $result['bank_ending_balance_date'] = $row['transaction_date'];
            }

            $nextDayBankSql = "SELECT transaction_date, balance
                FROM bca_bank_transaction_import
                WHERE outlet_id = $outletId
                  AND transaction_date = '$nextMonthFirst'
                  AND balance IS NOT NULL
                ORDER BY id DESC
                LIMIT 1";
            $nextDayBankRes = $this->conn->query($nextDayBankSql);
            if ($nextDayBankRes && $nextDayBankRes->num_rows > 0) {
                $row = $nextDayBankRes->fetch_assoc();
                $result['bank_next_day_balance'] = floatval($row['balance']);
                $result['bank_next_day_balance_date'] = $row['transaction_date'];
            }

            $expectedSql = "SELECT
                    COALESCE(SUM(CASE
                        WHEN cfd.category_id = 1 AND UPPER(COALESCE(p.payment_name, '')) NOT LIKE '%CASH%' THEN cfd.amount
                        ELSE 0
                    END), 0) -
                    COALESCE(SUM(CASE WHEN COALESCE(c.is_fee, 0) = 1 THEN cfd.amount ELSE 0 END), 0) AS expected_transfer
                FROM $revenueCashFlowTable cfd
                JOIN category c ON c.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND $revenueActiveCashFlow
                  AND cfd.cash_date >= '$monthStart'
                  AND cfd.cash_date <= '$monthEnd'
                  AND (cfd.category_id = 1 OR COALESCE(c.is_fee, 0) = 1)";
            $expectedTransfer = 0;
            $expectedRes = $this->conn->query($expectedSql);
            if ($expectedRes && $expectedRes->num_rows > 0) {
                $expectedTransfer = floatval($expectedRes->fetch_assoc()['expected_transfer']);
            }

            $bankTransferSql = "SELECT COALESCE(SUM(amount), 0) AS bank_transfer
                FROM bca_bank_transaction_import
                WHERE outlet_id = $outletId
                  AND transaction_type = 'CR'
                  AND $soFhrExpr = 0
                  AND $cashDepositExpr = 0
                  AND transaction_date >= '$bankStart'
                  AND transaction_date <= '$nextMonthFirst'
                  AND (
                    UPPER(description) NOT LIKE '%ROLLROCK%'
                    OR UPPER(description) LIKE '%TIKTOK%'
                    OR UPPER(description) LIKE '%TIK TOK%'
                  )";
            $bankTransfer = 0;
            $bankTransferRes = $this->conn->query($bankTransferSql);
            if ($bankTransferRes && $bankTransferRes->num_rows > 0) {
                $bankTransfer = floatval($bankTransferRes->fetch_assoc()['bank_transfer']);
            }
            $result['revenue_reconciliation_base_difference'] = $expectedTransfer - $bankTransfer;
            $result['revenue_reconciliation_difference'] = $result['revenue_reconciliation_base_difference'];

            $soFhrRefundByRef = [];
            $systemRefundSql = "SELECT cfd.cash_id, cfd.cash_date, cfd.ref_no, cfd.amount
                FROM $revenueCashFlowTable cfd
                WHERE cfd.outlet_id = $outletId
                  AND $revenueActiveCashFlow
                  AND cfd.cash_date >= '$monthStart'
                  AND cfd.cash_date <= '$monthEnd'
                  AND (
                    UPPER(COALESCE(cfd.ref_no, '')) LIKE 'REFUND - SO-FHR%'
                    OR UPPER(COALESCE(cfd.ref_no, '')) LIKE 'REFUND SO-FHR%'
                  )";
            $systemRefundRes = $this->conn->query($systemRefundSql);
            if ($systemRefundRes) {
                while ($row = $systemRefundRes->fetch_assoc()) {
                    $ref = $this->extractSoFhrReference($row['ref_no'] ?? '') ?: 'TIDAK_TERDETEKSI';
                    if (!isset($soFhrRefundByRef[$ref])) {
                        $soFhrRefundByRef[$ref] = [
                            'so_fhr_ref' => $ref === 'TIDAK_TERDETEKSI' ? null : $ref,
                            'system_amount' => 0,
                            'bank_amount' => 0,
                            'system_rows' => [],
                            'bank_rows' => [],
                        ];
                    }
                    $amount = abs(floatval($row['amount'] ?? 0));
                    $soFhrRefundByRef[$ref]['system_amount'] += $amount;
                    $soFhrRefundByRef[$ref]['system_rows'][] = [
                        'cash_id' => intval($row['cash_id'] ?? 0),
                        'cash_date' => $row['cash_date'] ?? null,
                        'ref_no' => $row['ref_no'] ?? '',
                        'amount' => $amount,
                    ];
                }
            }

            $bankRefundSql = "SELECT id, transaction_date, description, amount, $soFhrRefSelect
                FROM bca_bank_transaction_import
                WHERE outlet_id = $outletId
                  AND transaction_type = 'CR'
                  AND ($soFhrExpr = 1 OR UPPER(description) LIKE '%SO-FHR%')
                  AND transaction_date >= '$monthStart'
                  AND transaction_date <= '$monthEnd'";
            $bankRefundRes = $this->conn->query($bankRefundSql);
            if ($bankRefundRes) {
                while ($row = $bankRefundRes->fetch_assoc()) {
                    $ref = trim((string)($row['so_fhr_ref'] ?? ''));
                    if ($ref === '') {
                        $ref = $this->extractSoFhrReference($row['description'] ?? '') ?: 'TIDAK_TERDETEKSI';
                    }
                    if (!isset($soFhrRefundByRef[$ref])) {
                        $soFhrRefundByRef[$ref] = [
                            'so_fhr_ref' => $ref === 'TIDAK_TERDETEKSI' ? null : $ref,
                            'system_amount' => 0,
                            'bank_amount' => 0,
                            'system_rows' => [],
                            'bank_rows' => [],
                        ];
                    }
                    $amount = abs(floatval($row['amount'] ?? 0));
                    $soFhrRefundByRef[$ref]['bank_amount'] += $amount;
                    $soFhrRefundByRef[$ref]['bank_rows'][] = [
                        'id' => intval($row['id'] ?? 0),
                        'transaction_date' => $row['transaction_date'] ?? null,
                        'description' => $row['description'] ?? '',
                        'amount' => $amount,
                    ];
                }
            }

            foreach ($soFhrRefundByRef as $ref => $item) {
                $rawDifference = floatval($item['system_amount']) - floatval($item['bank_amount']);
                $difference = max($rawDifference, 0);
                if ($difference < 0.01) {
                    continue;
                }
                $result['so_fhr_refund_difference'] += $difference;
                $result['so_fhr_refund_details'][] = [
                    'so_fhr_ref' => $item['so_fhr_ref'],
                    'system_amount' => floatval($item['system_amount']),
                    'bank_amount' => floatval($item['bank_amount']),
                    'difference' => $difference,
                    'raw_difference' => $rawDifference,
                    'status' => floatval($item['bank_amount']) == 0.0 ? 'BELUM_DITRANSFER' : 'SELISIH',
                    'system_rows' => $item['system_rows'],
                    'bank_rows' => $item['bank_rows'],
                ];
            }
            $result['revenue_reconciliation_difference'] += $result['so_fhr_refund_difference'];

            $unrecordedSql = "SELECT
                    bti.id,
                    bti.transaction_date,
                    bti.description,
                    bti.amount,
                    bti.balance,
                    bti.branch_code,
                    COALESCE(bti.manual_reconciled, 0) AS manual_reconciled,
                    bti.manual_reconciled_by,
                    bti.manual_reconciled_at,
                    bti.manual_reconciled_note
                FROM bca_bank_transaction_import bti
                WHERE bti.outlet_id = $outletId
                  AND bti.transaction_type = 'DB'
                  AND COALESCE(bti.manual_reconciled, 0) = 0
                  AND bti.transaction_date >= '$monthStart'
                  AND bti.transaction_date <= '$monthEnd'
                  AND UPPER(bti.description) NOT LIKE '%SO-FHR%'
                  AND NOT EXISTS (
                    SELECT 1
                    FROM $cashFlowTable cfd
                    WHERE cfd.outlet_id = bti.outlet_id
                      AND cfd.cash_date = bti.transaction_date
                      AND cfd.category_id <> 1
                      AND $activeCashFlow
                      AND ABS(ABS(COALESCE(cfd.amount, 0)) - ABS(COALESCE(bti.amount, 0))) < 1.00
                      AND (
                        COALESCE(cfd.ref_no, '') = bti.description
                        OR COALESCE(cfd.remarks, '') = bti.description
                        OR (
                            COALESCE(cfd.ref_no, '') <> ''
                            AND UPPER(bti.description) LIKE CONCAT(UPPER(cfd.ref_no), '%')
                        )
                        $soFhrRefMatch
                        OR (UPPER(bti.description) LIKE '%SO-FHR%' AND UPPER(COALESCE(cfd.ref_no, '')) LIKE '%SO-FHR%')
                        OR (
                            COALESCE(bti.source_filename, '') <> ''
                            AND UPPER(COALESCE(cfd.remarks, '')) LIKE CONCAT('%', UPPER(bti.source_filename), '%')
                            AND (
                                (bti.matched_category_id IS NOT NULL AND cfd.category_id = bti.matched_category_id)
                                OR (bti.transaction_type = 'DB' AND COALESCE(cfd.amount, 0) < 0 AND cfd.category_id IN (1, 8))
                            )
                        )
                      )
                  )";
            $unrecordedRes = $this->conn->query($unrecordedSql);
            if ($unrecordedRes) {
                while ($row = $unrecordedRes->fetch_assoc()) {
                    $amount = floatval($row['amount']);
                    $result['unrecorded_bank_expense'] += $amount;
                    $result['unrecorded_bank_expense_count']++;
                    $result['unrecorded_bank_expense_details'][] = [
                        'id' => intval($row['id']),
                        'transaction_date' => $row['transaction_date'],
                        'description' => $row['description'],
                        'amount' => $amount,
                        'balance' => isset($row['balance']) ? floatval($row['balance']) : null,
                        'branch_code' => $row['branch_code'],
                        'manual_reconciled' => intval($row['manual_reconciled'] ?? 0),
                        'manual_reconciled_by' => $row['manual_reconciled_by'] ?? null,
                        'manual_reconciled_at' => $row['manual_reconciled_at'] ?? null,
                        'manual_reconciled_note' => $row['manual_reconciled_note'] ?? null,
                    ];
                }
            }
        }

        $result['complete_ending_balance'] = $result['bank_ending_balance']
            + $result['cash_ending_balance']
            + $result['revenue_reconciliation_difference']
            + $result['inventory_adjustment']
            + $result['unrecorded_bank_expense'];
        $result['difference'] = $result['system_ending_balance'] - $result['complete_ending_balance'];

        return $result;
    }

    function ensureBankMutationManualConfirmColumns()
    {
        $tableRes = $this->conn->query("SHOW TABLES LIKE 'bca_bank_transaction_import'");
        if (!$tableRes || $tableRes->num_rows === 0) return false;

        $columns = [
            'manual_reconciled' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled TINYINT(1) NOT NULL DEFAULT 0 AFTER reconciliation_status",
            'manual_reconciled_by' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_by VARCHAR(100) DEFAULT NULL AFTER manual_reconciled",
            'manual_reconciled_at' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_at DATETIME DEFAULT NULL AFTER manual_reconciled_by",
            'manual_reconciled_note' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_note VARCHAR(255) DEFAULT NULL AFTER manual_reconciled_at",
        ];

        foreach ($columns as $column => $alterSql) {
            $columnRes = $this->conn->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE '" . $this->esc($column) . "'");
            if (!$columnRes || $columnRes->num_rows === 0) {
                $this->conn->query($alterSql);
            }
        }
        return true;
    }

    function confirmBankMutationReconciled($id, $outlet, $user, $note = '')
    {
        if (!$this->ensureBankMutationManualConfirmColumns()) {
            return ['success' => 0, 'message' => 'Tabel mutasi bank belum tersedia.'];
        }

        $id = $this->toInt($id);
        $outletId = $this->toInt($outlet);
        $userEsc = $this->esc($user);
        $noteEsc = $this->esc($note);
        if ($id <= 0 || $outletId <= 0) {
            return ['success' => 0, 'message' => 'Mutasi tidak valid.'];
        }

        $query = "UPDATE bca_bank_transaction_import
            SET manual_reconciled = 1,
                manual_reconciled_by = '$userEsc',
                manual_reconciled_at = NOW(),
                manual_reconciled_note = '$noteEsc'
            WHERE id = $id
              AND outlet_id = $outletId";
        $ok = $this->conn->query($query);
        return [
            'success' => ($ok && $this->conn->affected_rows >= 0) ? 1 : 0,
            'message' => $ok ? 'Mutasi sudah dikonfirmasi tercatat.' : $this->conn->error,
        ];
    }

    function confirmBankMutationsReconciled($ids, $outlet, $user, $note = '')
    {
        if (!$this->ensureBankMutationManualConfirmColumns()) {
            return ['success' => 0, 'message' => 'Tabel mutasi bank belum tersedia.'];
        }

        $outletId = $this->toInt($outlet);
        $userEsc = $this->esc($user);
        $noteEsc = $this->esc($note);
        $safeIds = [];
        if (is_array($ids)) {
            foreach ($ids as $id) {
                $idInt = $this->toInt($id);
                if ($idInt > 0) $safeIds[$idInt] = $idInt;
            }
        }

        if ($outletId <= 0 || count($safeIds) === 0) {
            return ['success' => 0, 'message' => 'Mutasi tidak valid.'];
        }

        $idSql = implode(',', array_values($safeIds));
        $query = "UPDATE bca_bank_transaction_import
            SET manual_reconciled = 1,
                manual_reconciled_by = '$userEsc',
                manual_reconciled_at = NOW(),
                manual_reconciled_note = '$noteEsc'
            WHERE outlet_id = $outletId
              AND id IN ($idSql)";
        $ok = $this->conn->query($query);
        return [
            'success' => ($ok && $this->conn->affected_rows >= 0) ? 1 : 0,
            'updated' => $ok ? $this->conn->affected_rows : 0,
            'ids' => array_values($safeIds),
            'message' => $ok ? 'Mutasi terpilih sudah dikonfirmasi tercatat.' : $this->conn->error,
        ];
    }

    function setCashFlowReportExclusion($cashId, $outlet, $excluded, $user, $mode = 'original')
    {
        $cashId = $this->toInt($cashId);
        $outletId = $this->toInt($outlet);
        $excludedInt = $this->toInt($excluded) ? 1 : 0;
        $userEsc = $this->esc($user);
        $table = $mode === 'adjusted' ? 'cash_flow_daily_adjusted' : 'cash_flow_daily';
        if ($mode === 'adjusted') {
            $this->ensureAdjustedCashFlowTable();
        } else {
            $this->ensureCashFlowReportExcludeColumn();
        }

        if ($cashId <= 0 || $outletId <= 0) {
            return ['success' => 0, 'message' => 'Transaksi tidak valid.'];
        }

        $scopeWhere = $mode === 'adjusted'
            ? "AND cash_id = $cashId"
            : "AND cash_id = $cashId AND header_id <> 0 AND category_id <> 1";
        $query = "UPDATE $table
            SET exclude_from_cashflow_profit = $excludedInt,
                last_modified_by = '$userEsc',
                last_modified_date = NOW()
            WHERE outlet_id = $outletId
              $scopeWhere";
        $ok = $this->conn->query($query);

        return [
            'success' => ($ok && $this->conn->affected_rows >= 0) ? 1 : 0,
            'message' => $ok
                ? ($excludedInt ? 'Transaksi dikeluarkan dari cash flow dan laporan profit.' : 'Transaksi dikembalikan ke cash flow dan laporan profit.')
                : $this->conn->error,
        ];
    }

    function updateAdjustedCashFlowItem($row, $outlet, $user)
    {
        if (!$this->ensureAdjustedCashFlowTable()) {
            return ['success' => 0, 'message' => 'Laporan adjusted tidak dapat disiapkan.'];
        }
        $cashId = $this->toInt($row->cash_id ?? 0);
        $outletId = $this->toInt($outlet);
        $userEsc = $this->esc($user);

        if ($cashId <= 0 || $outletId <= 0) {
            return ['success' => 0, 'message' => 'Data adjusted tidak valid.'];
        }

        $existingRes = $this->conn->query("SELECT cash_date, unpaid, category_id, payment_id, ref_no, sub_amount, tax, service_charge, amount, remarks
            FROM cash_flow_daily_adjusted
            WHERE cash_id = $cashId
              AND outlet_id = $outletId
            LIMIT 1");
        if (!$existingRes || $existingRes->num_rows === 0) {
            return ['success' => 0, 'message' => 'Transaksi adjusted tidak ditemukan.'];
        }
        $existing = $existingRes->fetch_assoc();

        $cashDate = substr((string)($row->cash_date ?? $existing['cash_date']), 0, 10);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cashDate, $date) || !checkdate((int)$date[2], (int)$date[3], (int)$date[1])) {
            return ['success' => 0, 'message' => 'Tanggal transaksi tidak valid.'];
        }
        $unpaid = (int)($row->unpaid ?? $existing['unpaid']);
        $categoryId = isset($row->category_id) ? $this->toInt($row->category_id) : $this->toInt($existing['category_id'] ?? 0);
        $paymentId = isset($row->payment_id) ? $this->toInt($row->payment_id) : $this->toInt($existing['payment_id'] ?? 1);
        if ($paymentId <= 0) $paymentId = 1;
        $refNo = $this->esc(isset($row->ref_no) ? $row->ref_no : ($existing['ref_no'] ?? ''));
        $amount = isset($row->amount) && is_numeric($row->amount) ? floatval($row->amount) : floatval($existing['amount'] ?? 0);
        $subAmount = isset($row->sub_amount) && is_numeric($row->sub_amount) ? floatval($row->sub_amount) : floatval($existing['sub_amount'] ?? 0);
        $tax = isset($row->tax) && is_numeric($row->tax) ? floatval($row->tax) : floatval($existing['tax'] ?? 0);
        $serviceCharge = isset($row->service_charge) && is_numeric($row->service_charge) ? floatval($row->service_charge) : floatval($existing['service_charge'] ?? 0);
        $remarks = $this->esc(isset($row->remarks) ? $row->remarks : ($existing['remarks'] ?? ''));
        $this->normalizeManualOmzetAmounts($categoryId, $subAmount, $tax, $serviceCharge, $amount, 0);

        if ($categoryId <= 0) {
            return ['success' => 0, 'message' => 'Data adjusted tidak valid.'];
        }

        $categoryCheck = $this->conn->query("SELECT category_id FROM category WHERE category_id = $categoryId LIMIT 1");
        if (!$categoryCheck || $categoryCheck->num_rows === 0) {
            return ['success' => 0, 'message' => 'Kategori tidak valid.'];
        }

        $amountSql = number_format($amount, 2, '.', '');
        $subAmountSql = number_format($subAmount, 2, '.', '');
        $taxSql = number_format($tax, 2, '.', '');
        $serviceChargeSql = number_format($serviceCharge, 2, '.', '');
        $query = "UPDATE cash_flow_daily_adjusted
            SET is_manually_edited = CASE WHEN cash_date = '$cashDate' AND unpaid = $unpaid
                AND category_id = $categoryId AND payment_id = $paymentId
                AND BINARY COALESCE(ref_no, '') = BINARY '$refNo' AND sub_amount = $subAmountSql
                AND tax = $taxSql AND service_charge = $serviceChargeSql
                AND amount = $amountSql AND BINARY COALESCE(remarks, '') = BINARY '$remarks'
                THEN is_manually_edited ELSE 1 END,
                cash_date = '$cashDate',
                unpaid = $unpaid,
                category_id = $categoryId,
                payment_id = $paymentId,
                ref_no = '$refNo',
                sub_amount = $subAmountSql,
                tax = $taxSql,
                service_charge = $serviceChargeSql,
                amount = $amountSql,
                remarks = '$remarks',
                last_modified_by = '$userEsc',
                last_modified_date = NOW(),
                adjusted_updated_at = NOW()
            WHERE cash_id = $cashId
              AND outlet_id = $outletId";
        $ok = $this->conn->query($query);

        return [
            'success' => ($ok && $this->conn->affected_rows >= 0) ? 1 : 0,
            'message' => $ok ? 'Transaksi adjusted berhasil disimpan.' : $this->conn->error,
        ];
    }

    function deleteAdjustedCashFlowItem($row, $outlet, $user)
    {
        $this->ensureAdjustedCashFlowTable();
        $cashId = $this->toInt($row->cash_id ?? 0);
        $headerId = $this->toInt($row->header_id ?? 0);
        $outletId = $this->toInt($outlet);
        $categoryId = $this->toInt($row->category_id ?? 0);
        $paymentId = $this->toInt($row->payment_id ?? 0);
        $refNo = $this->esc($row->ref_no ?? '');

        if ($cashId <= 0 || $outletId <= 0 || $categoryId <= 0) {
            return ['success' => 0, 'message' => 'Transaksi adjusted tidak valid.'];
        }
        if ($categoryId === 1) {
            return ['success' => 0, 'message' => 'Transaksi penjualan tidak dapat dihapus dari sini.'];
        }

        if ($headerId > 0) {
            $scope = "header_id = $headerId AND category_id = $categoryId";
            if ($paymentId > 0) $scope .= " AND payment_id = $paymentId";
            if ($refNo !== '') $scope .= " AND ref_no = '$refNo'";
        } else {
            $scope = "cash_id = $cashId";
        }
        $userEsc = $this->esc($user);
        // Keep the copied row linked to its original so the next sync does not recreate it.
        $query = "UPDATE cash_flow_daily_adjusted
            SET exclude_from_cashflow_profit = 1,
                is_manually_edited = 1,
                last_modified_by = '$userEsc',
                last_modified_date = NOW(),
                adjusted_updated_at = NOW()
            WHERE outlet_id = $outletId AND $scope
              AND category_id <> 1 AND COALESCE(exclude_from_cashflow_profit, 0) = 0";
        $ok = $this->conn->query($query);
        return [
            'success' => $ok ? 1 : 0,
            'deleted' => $ok ? $this->conn->affected_rows : 0,
            'message' => $ok ? 'Transaksi adjusted berhasil dihapus dan saldo dihitung ulang.' : $this->conn->error,
        ];
    }

    function updateCashFlowMetadata($row, $outlet, $user, $mode = 'original')
    {
        $cashId = $this->toInt($row->cash_id ?? 0);
        $headerId = $this->toInt($row->header_id ?? 0);
        $outletId = $this->toInt($outlet);
        $categoryId = $this->toInt($row->category_id ?? 0);
        $originalCategoryId = $this->toInt($row->original_category_id ?? $categoryId);
        $paymentId = $this->toInt($row->payment_id ?? 0);
        $originalRefNo = $this->esc($row->original_ref_no ?? '');
        $remarks = $this->esc($row->remarks ?? '');
        $userEsc = $this->esc($user);
        $table = $mode === 'adjusted' ? 'cash_flow_daily_adjusted' : 'cash_flow_daily';

        if ($mode === 'adjusted') {
            $this->ensureAdjustedCashFlowTable();
        } else {
            $this->ensureCashFlowReportExcludeColumn();
        }
        if ($cashId <= 0 || $outletId <= 0 || $categoryId <= 0) {
            return ['success' => 0, 'message' => 'Transaksi atau kategori tidak valid.'];
        }
        $categoryCheck = $this->conn->query("SELECT category_id FROM category WHERE category_id = $categoryId LIMIT 1");
        if (!$categoryCheck || $categoryCheck->num_rows === 0) {
            return ['success' => 0, 'message' => 'Kategori tidak valid.'];
        }

        if ($headerId > 0) {
            $scope = "header_id = $headerId AND category_id = $originalCategoryId";
            if ($originalCategoryId !== 1 && $paymentId > 0) $scope .= " AND payment_id = $paymentId";
            if ($originalCategoryId !== 1 && $originalRefNo !== '') $scope .= " AND ref_no = '$originalRefNo'";
        } else {
            $scope = "cash_id = $cashId";
        }
        $query = "UPDATE $table
            SET category_id = $categoryId,
                remarks = '$remarks',
                last_modified_by = '$userEsc',
                last_modified_date = NOW()" . ($mode === 'adjusted' ? ", adjusted_updated_at = NOW()" : "") . "
            WHERE outlet_id = $outletId AND $scope";
        $ok = $this->conn->query($query);
        return [
            'success' => $ok ? 1 : 0,
            'updated' => $ok ? $this->conn->affected_rows : 0,
            'message' => $ok ? 'Kategori dan deskripsi berhasil disimpan.' : $this->conn->error,
        ];
    }

    function insertAdjustedCashFlowItem($row, $outlet, $date, $user, $forcedType = null)
    {
        if (!$this->ensureAdjustedCashFlowTable()) {
            return ['success' => 0, 'message' => 'Tabel adjusted tidak dapat disiapkan.'];
        }
        $outletId = $this->toInt($outlet);
        $dateRaw = trim((string)$date);
        if (preg_match('/^\d{4}-\d{2}$/', $dateRaw)) {
            $dateRaw .= '-01';
        } else if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $dateRaw, $matches)) {
            $dateRaw = $matches[1];
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateRaw, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
            return ['success' => 0, 'message' => 'Tanggal transaksi tidak valid.'];
        }
        $dateEsc = $this->esc($dateRaw);
        $type = strtoupper(trim((string)($forcedType ?: ($row->type ?? 'EXPENSE'))));
        if ($type !== 'INCOME' && $type !== 'EXPENSE') {
            return ['success' => 0, 'message' => 'Tipe transaksi adjusted tidak valid.'];
        }
        $categoryId = $this->toInt($row->category_id ?? 0);
        $paymentId = $this->toInt($row->payment_id ?? 1);
        if ($paymentId <= 0) $paymentId = 1;
        $refNo = $this->esc($row->ref_no ?? '');
        $amount = isset($row->amount) && is_numeric($row->amount) ? floatval($row->amount) : null;
        $subAmount = isset($row->sub_amount) && is_numeric($row->sub_amount) ? floatval($row->sub_amount) : 0;
        $tax = isset($row->tax) && is_numeric($row->tax) ? floatval($row->tax) : 0;
        $serviceCharge = isset($row->service_charge) && is_numeric($row->service_charge) ? floatval($row->service_charge) : 0;
        $remarks = $this->esc($row->remarks ?? '');
        $unpaid = empty($row->unpaid) ? 0 : 1;
        $excluded = empty($row->exclude_from_cashflow_profit) ? 0 : 1;
        $userEsc = $this->esc($user);
        $this->normalizeManualOmzetAmounts($categoryId, $subAmount, $tax, $serviceCharge, $amount, 0);

        if ($outletId <= 0 || $dateEsc === '' || $categoryId <= 0 || $amount === null) {
            return ['success' => 0, 'message' => 'Data transaksi adjusted tidak valid.'];
        }
        if (trim($refNo) === '') {
            return ['success' => 0, 'message' => ($type === 'INCOME' ? 'No nota/keterangan income wajib diisi.' : 'Belanja/keterangan expense wajib diisi.')];
        }

        $categoryCheck = $this->conn->query("SELECT category_id FROM category WHERE category_id = $categoryId AND type = '$type' LIMIT 1");
        if (!$categoryCheck || $categoryCheck->num_rows === 0) {
            return ['success' => 0, 'message' => ($type === 'INCOME' ? 'Kategori income tidak valid.' : 'Kategori expense tidak valid.')];
        }

        $amountSql = number_format($amount, 2, '.', '');
        $subAmountSql = number_format($subAmount, 2, '.', '');
        $taxSql = number_format($tax, 2, '.', '');
        $serviceChargeSql = number_format($serviceCharge, 2, '.', '');
        $query = "INSERT INTO cash_flow_daily_adjusted
            (original_cash_id, header_id, cash_date, outlet_id, category_id, payment_id, ref_no,
             sub_amount, tax, service_charge, amount, remarks, unpaid, exclude_from_cashflow_profit,
             created_by, created_date, last_modified_by, last_modified_date, adjusted_created_at, adjusted_updated_at)
            VALUES
            (NULL, 0, '$dateEsc', $outletId, $categoryId, $paymentId, '$refNo',
             $subAmountSql, $taxSql, $serviceChargeSql, $amountSql, '$remarks', $unpaid, $excluded,
             '$userEsc', NOW(), '$userEsc', NOW(), NOW(), NOW())";
        $ok = $this->conn->query($query);

        return [
            'success' => $ok ? 1 : 0,
            'cash_id' => $ok ? intval($this->conn->insert_id) : 0,
            'message' => $ok ? 'Transaksi adjusted berhasil ditambahkan.' : $this->conn->error,
        ];
    }

    function insertAdjustedExpenseItem($row, $outlet, $date, $user)
    {
        return $this->insertAdjustedCashFlowItem($row, $outlet, $date, $user, 'EXPENSE');
    }

    function upsertManagementFeeOriginalAndAdjusted($row, $outlet, $date, $user)
    {
        if (!$this->ensureAdjustedCashFlowTable()) {
            return ['success' => 0, 'message' => 'Tabel adjusted tidak dapat disiapkan.'];
        }

        $outletId = $this->toInt($outlet);
        $dateEsc = $this->esc($this->normalizeManagementFeeCashDate($date));
        $cashId = $this->toInt($row->cash_id ?? 0);
        $categoryId = $this->toInt($row->category_id ?? 0);
        $paymentId = $this->toInt($row->payment_id ?? 1);
        if ($paymentId <= 0) $paymentId = 1;
        $refNo = $this->esc($row->ref_no ?? '');
        $amount = isset($row->amount) && is_numeric($row->amount) ? floatval($row->amount) : null;
        $subAmount = isset($row->sub_amount) && is_numeric($row->sub_amount) ? floatval($row->sub_amount) : 0;
        $tax = isset($row->tax) && is_numeric($row->tax) ? floatval($row->tax) : 0;
        $serviceCharge = isset($row->service_charge) && is_numeric($row->service_charge) ? floatval($row->service_charge) : 0;
        $remarks = $this->esc($row->remarks ?? '');
        $userEsc = $this->esc($user);

        if ($outletId <= 0 || $dateEsc === '' || $categoryId <= 0 || $amount === null) {
            return ['success' => 0, 'message' => 'Data management fee tidak valid.'];
        }
        if (trim($refNo) === '') {
            return ['success' => 0, 'message' => 'Keterangan management fee wajib diisi.'];
        }

        $categoryCheck = $this->conn->query("SELECT category_id FROM category
            WHERE category_id = $categoryId
              AND type = 'EXPENSE'
              AND UPPER(TRIM(category_name)) = 'MANAGEMENT FEE'
            LIMIT 1");
        if (!$categoryCheck || $categoryCheck->num_rows === 0) {
            return ['success' => 0, 'message' => 'Kategori MANAGEMENT FEE tidak valid.'];
        }

        $headerId = 0;

        $amountSql = number_format($amount, 2, '.', '');
        $subAmountSql = number_format($subAmount, 2, '.', '');
        $taxSql = number_format($tax, 2, '.', '');
        $serviceChargeSql = number_format($serviceCharge, 2, '.', '');

        if ($cashId > 0) {
            $existingRes = $this->conn->query("SELECT cfd.cash_id
                FROM cash_flow_daily cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                WHERE cfd.cash_id = $cashId
                  AND cfd.outlet_id = $outletId
                  AND UPPER(TRIM(cat.category_name)) = 'MANAGEMENT FEE'
                LIMIT 1");
            if (!$existingRes || $existingRes->num_rows === 0) {
                $cashId = 0;
            }
        }

        if ($cashId <= 0) {
            $existingMgmtRes = $this->conn->query("SELECT cfd.cash_id
                FROM cash_flow_daily cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date = '$dateEsc'
                  AND UPPER(TRIM(cat.category_name)) = 'MANAGEMENT FEE'
                ORDER BY CASE WHEN cfd.header_id = 0 THEN 0 ELSE 1 END, cfd.cash_id ASC
                LIMIT 1");
            if ($existingMgmtRes && $existingMgmtRes->num_rows > 0) {
                $existingMgmt = $existingMgmtRes->fetch_assoc();
                $cashId = $this->toInt($existingMgmt['cash_id'] ?? 0);
            }
        }

        if ($cashId > 0) {
            $ok = $this->conn->query("UPDATE cash_flow_daily
                SET header_id = 0,
                    cash_date = '$dateEsc',
                    category_id = $categoryId,
                    payment_id = $paymentId,
                    ref_no = '$refNo',
                    sub_amount = $subAmountSql,
                    tax = $taxSql,
                    service_charge = $serviceChargeSql,
                    amount = $amountSql,
                    remarks = '$remarks',
                    unpaid = 0,
                    last_modified_by = '$userEsc',
                    last_modified_date = NOW()
                WHERE cash_id = $cashId
                  AND outlet_id = $outletId");
            if (!$ok) {
                return ['success' => 0, 'message' => $this->conn->error];
            }
        } else {
            $ok = $this->conn->query("INSERT INTO cash_flow_daily
                (header_id, cash_date, outlet_id, category_id, payment_id, ref_no,
                 sub_amount, tax, service_charge, amount, remarks, created_by, created_date,
                 last_modified_by, last_modified_date, unpaid)
                VALUES
                ($headerId, '$dateEsc', $outletId, $categoryId, $paymentId, '$refNo',
                 $subAmountSql, $taxSql, $serviceChargeSql, $amountSql, '$remarks', '$userEsc', NOW(),
                 '$userEsc', NOW(), 0)");
            if (!$ok) {
                return ['success' => 0, 'message' => $this->conn->error];
            }
            $cashId = $this->toInt($this->conn->insert_id);
        }

        $this->conn->query("DELETE cfd FROM cash_flow_daily cfd
            JOIN category cat ON cat.category_id = cfd.category_id
            WHERE cfd.outlet_id = $outletId
              AND cfd.cash_date = '$dateEsc'
              AND cfd.cash_id <> $cashId
              AND UPPER(TRIM(cat.category_name)) = 'MANAGEMENT FEE'");

        $this->syncAdjustedCashFlow($outletId, $dateEsc);

        $adjustedRes = $this->conn->query("SELECT cash_id FROM cash_flow_daily_adjusted
            WHERE original_cash_id = $cashId
              AND outlet_id = $outletId
            LIMIT 1");
        $adjustedCashId = 0;
        if ($adjustedRes && $adjustedRes->num_rows > 0) {
            $adjusted = $adjustedRes->fetch_assoc();
            $adjustedCashId = $this->toInt($adjusted['cash_id'] ?? 0);
        }

        if ($adjustedCashId <= 0) {
            $ok = $this->conn->query("INSERT INTO cash_flow_daily_adjusted
                (original_cash_id, header_id, cash_date, outlet_id, category_id, payment_id, ref_no,
                 sub_amount, tax, service_charge, amount, remarks, unpaid, exclude_from_cashflow_profit,
                 created_by, created_date, last_modified_by, last_modified_date, adjusted_created_at, adjusted_updated_at)
                VALUES
                ($cashId, $headerId, '$dateEsc', $outletId, $categoryId, $paymentId, '$refNo',
                 $subAmountSql, $taxSql, $serviceChargeSql, $amountSql, '$remarks', 0, 0,
                 '$userEsc', NOW(), '$userEsc', NOW(), NOW(), NOW())");
            if (!$ok) {
                return ['success' => 0, 'message' => $this->conn->error];
            }
            $adjustedCashId = $this->toInt($this->conn->insert_id);
        } else {
            $ok = $this->conn->query("UPDATE cash_flow_daily_adjusted
                SET header_id = $headerId,
                    cash_date = '$dateEsc',
                    category_id = $categoryId,
                    payment_id = $paymentId,
                    ref_no = '$refNo',
                    sub_amount = $subAmountSql,
                    tax = $taxSql,
                    service_charge = $serviceChargeSql,
                    amount = $amountSql,
                    remarks = '$remarks',
                    unpaid = 0,
                    exclude_from_cashflow_profit = 0,
                    last_modified_by = '$userEsc',
                    last_modified_date = NOW(),
                    adjusted_updated_at = NOW()
                WHERE cash_id = $adjustedCashId
                  AND outlet_id = $outletId");
            if (!$ok) {
                return ['success' => 0, 'message' => $this->conn->error];
            }
        }

        $this->conn->query("DELETE adj FROM cash_flow_daily_adjusted adj
            JOIN category cat ON cat.category_id = adj.category_id
            WHERE adj.outlet_id = $outletId
              AND adj.cash_date = '$dateEsc'
              AND adj.cash_id <> $adjustedCashId
              AND UPPER(TRIM(cat.category_name)) = 'MANAGEMENT FEE'");

        return [
            'success' => 1,
            'header_id' => $headerId,
            'original_cash_id' => $cashId,
            'adjusted_cash_id' => $adjustedCashId,
            'message' => 'Management fee berhasil disimpan ke laporan asli dan adjusted.',
        ];
    }

    function syncManagementFeeAdjustedForDate($outlet, $date, $user)
    {
        $this->ensureAdjustedCashFlowTable();
        $outletId = $this->toInt($outlet);
        $dateEsc = $this->esc($this->normalizeManagementFeeCashDate($date));
        if ($outletId <= 0 || $dateEsc === '') {
            return ['success' => 0, 'message' => 'Data management fee tidak valid.'];
        }

        $originalRes = $this->conn->query("SELECT cfd.*
            FROM cash_flow_daily cfd
            JOIN category cat ON cat.category_id = cfd.category_id
            WHERE cfd.outlet_id = $outletId
              AND cfd.cash_date = '$dateEsc'
              AND UPPER(TRIM(cat.category_name)) = 'MANAGEMENT FEE'
            ORDER BY cfd.cash_id ASC
            LIMIT 1");

        if ($originalRes && $originalRes->num_rows > 0) {
            $row = $originalRes->fetch_object();
            return $this->upsertManagementFeeOriginalAndAdjusted($row, $outletId, $dateEsc, $user);
        }

        $this->conn->query("DELETE adj FROM cash_flow_daily_adjusted adj
            JOIN category cat ON cat.category_id = adj.category_id
            WHERE adj.outlet_id = $outletId
              AND adj.cash_date = '$dateEsc'
              AND UPPER(TRIM(cat.category_name)) = 'MANAGEMENT FEE'");

        return ['success' => 1, 'message' => 'Management fee adjusted disinkronkan.'];
    }

    function getManagementFeeBasis($outlet, $date, $mode = 'original')
    {
        $this->ensureCashFlowReportExcludeColumn();
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');

        $sql = "SELECT
                COALESCE(SUM(CASE WHEN cat.type = 'INCOME' AND cat.category_id <> 8 THEN
                    CASE
                        WHEN COALESCE(cfd.sub_amount, 0) > 0
                            THEN COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0)
                        ELSE COALESCE(cfd.amount, 0)
                    END
                ELSE 0 END), 0) AS gross_omzet,
                COALESCE(SUM(CASE WHEN cat.type = 'INCOME' AND cat.category_id <> 8
                    THEN COALESCE(cfd.tax, 0) ELSE 0 END), 0) AS pb1,
                COALESCE(SUM(CASE WHEN cat.type = 'INCOME' AND cat.category_id <> 8
                    THEN COALESCE(cfd.service_charge, 0) ELSE 0 END), 0) AS service_charge,
                COALESCE(SUM(CASE WHEN cat.type = 'INCOME' AND cat.category_id <> 8 THEN
                    GREATEST(
                        CASE
                            WHEN COALESCE(cfd.sub_amount, 0) > 0
                                THEN COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0)
                            ELSE COALESCE(cfd.amount, 0)
                        END - COALESCE(cfd.amount, 0),
                        0
                    )
                ELSE 0 END), 0) AS discount,
                COALESCE(SUM(CASE WHEN cat.type = 'EXPENSE'
                    AND (COALESCE(cat.is_fee, 0) = 1 OR COALESCE(cfd.remarks, '') = 'fee auto calculated')
                    THEN COALESCE(cfd.amount, 0) ELSE 0 END), 0) AS total_fee
            FROM $cashFlowTable cfd
            JOIN category cat ON cat.category_id = cfd.category_id
            WHERE cfd.outlet_id = $outletId
              AND cfd.cash_date LIKE '$dateLike'
              AND $activeCashFlow";
        $res = $this->conn->query($sql);
        $row = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : [];
        $gross = floatval($row['gross_omzet'] ?? 0);
        $pb1 = floatval($row['pb1'] ?? 0);
        $serviceCharge = floatval($row['service_charge'] ?? 0);
        $discount = floatval($row['discount'] ?? 0);
        $fee = floatval($row['total_fee'] ?? 0);
        $basis = $gross - $discount - $pb1 - $serviceCharge - $fee;

        return [
            'success' => 1,
            'gross_omzet' => $gross,
            'discount' => $discount,
            'pb1' => $pb1,
            'service_charge' => $serviceCharge,
            'total_fee' => $fee,
            'basis' => $basis,
        ];
    }

    function batchSetAdjustedPettyCashExclusionByCategory($outlet, $date, $categoryId, $excluded, $user)
    {
        $this->syncAdjustedCashFlow($outlet, $date);
        $outletId = $this->toInt($outlet);
        $categoryId = $this->toInt($categoryId);
        $excludedInt = $this->toInt($excluded) ? 1 : 0;
        $dateLike = $this->esc($date) . "%";
        $userEsc = $this->esc($user);

        if ($outletId <= 0 || $categoryId <= 0) {
            return ['success' => 0, 'message' => 'Kategori atau outlet tidak valid.'];
        }

        $query = "UPDATE cash_flow_daily_adjusted cfd
            JOIN category cat ON cat.category_id = cfd.category_id
            LEFT JOIN payment p ON p.payment_id = cfd.payment_id
            SET cfd.exclude_from_cashflow_profit = $excludedInt,
                cfd.last_modified_by = '$userEsc',
                cfd.last_modified_date = NOW(),
                cfd.adjusted_updated_at = NOW()
            WHERE cfd.outlet_id = $outletId
              AND cfd.cash_date LIKE '$dateLike'
              AND cfd.category_id = $categoryId
              AND cfd.header_id <> 0
              AND cat.type = 'EXPENSE'
              AND (cfd.payment_id = 1 OR UPPER(COALESCE(p.payment_name, '')) LIKE '%CASH%')";
        $ok = $this->conn->query($query);

        return [
            'success' => $ok ? 1 : 0,
            'updated' => $ok ? max(0, $this->conn->affected_rows) : 0,
            'message' => $ok
                ? ($excludedInt ? 'Kategori petty cash dikeluarkan dari adjusted.' : 'Kategori petty cash dimasukkan kembali ke adjusted.')
                : $this->conn->error,
        ];
    }

    function batchResetAdjustedAmountByCategory($outlet, $date, $categoryId, $user)
    {
        $this->syncAdjustedCashFlow($outlet, $date);
        $outletId = $this->toInt($outlet);
        $categoryId = $this->toInt($categoryId);
        $dateLike = $this->esc($date) . "%";
        $userEsc = $this->esc($user);

        if ($outletId <= 0 || $categoryId <= 0) {
            return ['success' => 0, 'message' => 'Kategori atau outlet tidak valid.'];
        }

        $categoryCheck = $this->conn->query("SELECT category_id FROM category WHERE category_id = $categoryId LIMIT 1");
        if (!$categoryCheck || $categoryCheck->num_rows === 0) {
            return ['success' => 0, 'message' => 'Kategori tidak valid.'];
        }

        $query = "UPDATE cash_flow_daily_adjusted adj
            JOIN cash_flow_daily ori ON ori.cash_id = adj.original_cash_id
            SET adj.amount = COALESCE(ori.amount, 0),
                adj.sub_amount = COALESCE(ori.sub_amount, 0),
                adj.tax = COALESCE(ori.tax, 0),
                adj.service_charge = COALESCE(ori.service_charge, 0),
                adj.last_modified_by = '$userEsc',
                adj.last_modified_date = NOW(),
                adj.adjusted_updated_at = NOW()
            WHERE adj.outlet_id = $outletId
              AND adj.cash_date LIKE '$dateLike'
              AND adj.category_id = $categoryId
              AND adj.original_cash_id IS NOT NULL";
        $ok = $this->conn->query($query);

        return [
            'success' => $ok ? 1 : 0,
            'updated' => $ok ? max(0, $this->conn->affected_rows) : 0,
            'message' => $ok ? 'Amount kategori adjusted dikembalikan sesuai laporan asli.' : $this->conn->error,
        ];
    }

    function ensureFloweeTables()
    {
        $this->conn->query("CREATE TABLE IF NOT EXISTS outlet_flowee_config (
            outlet_id INT NOT NULL PRIMARY KEY,
            api_base_url VARCHAR(255) NOT NULL DEFAULT '',
            api_key TEXT NULL,
            petty_cash_account_code VARCHAR(64) NULL,
            grab_fee_account_code VARCHAR(64) NULL,
            petty_cash_category_source VARCHAR(64) NOT NULL DEFAULT 'operational',
            grab_fee_category_source VARCHAR(64) NOT NULL DEFAULT 'operational',
            petty_cash_payment_source VARCHAR(64) NOT NULL DEFAULT 'petty_cash',
            grab_fee_payment_source VARCHAR(64) NOT NULL DEFAULT 'grab',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NULL,
            updated_by VARCHAR(100) NULL,
            updated_at DATETIME NULL
        )");

        $this->conn->query("CREATE TABLE IF NOT EXISTS flowee_expense_send_log (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            outlet_id INT NOT NULL,
            period VARCHAR(7) NOT NULL,
            flowee_type VARCHAR(32) NOT NULL,
            external_id VARCHAR(100) NOT NULL,
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            account_code VARCHAR(64) NULL,
            request_payload MEDIUMTEXT NULL,
            response_code INT NULL,
            response_body MEDIUMTEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
            message VARCHAR(255) NULL,
            sent_by VARCHAR(100) NULL,
            sent_at DATETIME NULL,
            created_at DATETIME NULL,
            UNIQUE KEY uq_flowee_external_id (external_id),
            KEY idx_flowee_outlet_period (outlet_id, period, flowee_type)
        )");

        $this->conn->query("CREATE TABLE IF NOT EXISTS outlet_flowee_category_account (
            outlet_id INT NOT NULL,
            category_id INT NOT NULL,
            account_code VARCHAR(64) NOT NULL,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NULL,
            updated_by VARCHAR(100) NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (outlet_id, category_id),
            KEY idx_flowee_category_account_category (category_id)
        )");

        $this->conn->query("CREATE TABLE IF NOT EXISTS outlet_flowee_channel_account (
            outlet_id INT NOT NULL,
            channel_key VARCHAR(64) NOT NULL,
            channel_name VARCHAR(100) NOT NULL,
            account_code VARCHAR(64) NULL,
            account_name VARCHAR(150) NULL,
            created_by VARCHAR(100) NULL,
            created_at DATETIME NULL,
            updated_by VARCHAR(100) NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (outlet_id, channel_key),
            KEY idx_flowee_channel_account_outlet (outlet_id)
        )");

        $closingBankColumn = $this->conn->query("SHOW COLUMNS FROM outlet_flowee_config LIKE 'closing_bank_account_id'");
        if (!$closingBankColumn || $closingBankColumn->num_rows === 0) {
            $this->conn->query("ALTER TABLE outlet_flowee_config ADD COLUMN closing_bank_account_id INT NULL AFTER grab_fee_payment_source");
        }
    }

    private function maskFloweeApiKey($apiKey)
    {
        $apiKey = trim((string)$apiKey);
        if ($apiKey === '') return '';
        $len = strlen($apiKey);
        if ($len <= 10) return str_repeat('*', $len);
        return substr($apiKey, 0, 6) . str_repeat('*', max(4, $len - 10)) . substr($apiKey, -4);
    }

    function getFloweeOutletConfig($outlet)
    {
        $this->ensureFloweeTables();
        $outletId = $this->toInt($outlet);
        $res = $this->conn->query("SELECT * FROM outlet_flowee_config WHERE outlet_id = $outletId LIMIT 1");
        $row = ($res && $res->num_rows > 0) ? $res->fetch_assoc() : [];
        $mappings = [];
        $mapRes = $this->conn->query("SELECT category_id, account_code FROM outlet_flowee_category_account WHERE outlet_id = $outletId ORDER BY category_id ASC");
        if ($mapRes && $mapRes->num_rows > 0) {
            while ($mapRow = $mapRes->fetch_assoc()) {
                $mappings[] = [
                    'category_id' => intval($mapRow['category_id'] ?? 0),
                    'account_code' => $mapRow['account_code'] ?? '',
                ];
            }
        }
        $channelMappings = [];
        $channelRes = $this->conn->query("SELECT channel_key, channel_name, account_code, account_name FROM outlet_flowee_channel_account WHERE outlet_id = $outletId ORDER BY channel_name ASC");
        if ($channelRes && $channelRes->num_rows > 0) {
            while ($channelRow = $channelRes->fetch_assoc()) {
                $channelMappings[] = [
                    'channel_key' => $channelRow['channel_key'] ?? '',
                    'channel_name' => $channelRow['channel_name'] ?? '',
                    'account_code' => $channelRow['account_code'] ?? '',
                    'account_name' => $channelRow['account_name'] ?? '',
                ];
            }
        }

        return [
            'success' => 1,
            'config' => [
                'outlet_id' => $outletId,
                'api_base_url' => $row['api_base_url'] ?? '',
                'has_api_key' => trim((string)($row['api_key'] ?? '')) !== '' ? 1 : 0,
                'api_key_masked' => $this->maskFloweeApiKey($row['api_key'] ?? ''),
                'petty_cash_account_code' => $row['petty_cash_account_code'] ?? '',
                'grab_fee_account_code' => $row['grab_fee_account_code'] ?? '',
                'petty_cash_category_source' => $row['petty_cash_category_source'] ?? 'operational',
                'grab_fee_category_source' => $row['grab_fee_category_source'] ?? 'operational',
                'petty_cash_payment_source' => $row['petty_cash_payment_source'] ?? 'cashflow',
                'grab_fee_payment_source' => $row['grab_fee_payment_source'] ?? 'grab',
                'closing_bank_account_id' => isset($row['closing_bank_account_id']) ? intval($row['closing_bank_account_id']) : null,
                'is_active' => isset($row['is_active']) ? intval($row['is_active']) : 1,
                'updated_at' => $row['updated_at'] ?? null,
                'updated_by' => $row['updated_by'] ?? null,
                'category_accounts' => $mappings,
                'channel_accounts' => $channelMappings,
            ],
        ];
    }

    private function callFloweeAccountMatchApi($config, $accounts)
    {
        if (!RollRock_external_integrations_enabled()) throw new RuntimeException('Reporting integration is disabled.');
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'body' => 'PHP cURL tidak tersedia.'];
        }
        if (!is_array($accounts) || count($accounts) === 0) {
            return ['ok' => false, 'code' => 0, 'body' => 'Tidak ada akun untuk dicocokkan.'];
        }

        $url = rtrim((string)$config['api_base_url'], '/') . '/api/external/v1/accounts/match';
        $body = json_encode(['accounts' => array_values($accounts)]);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 45);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $config['api_key'],
            'Content-Type: application/json',
        ]);
        $responseBody = curl_exec($ch);
        $error = curl_error($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);

        if ($responseBody === false) $responseBody = $error ?: 'Flowee account match request gagal.';
        return [
            'ok' => ($code >= 200 && $code < 300),
            'code' => $code,
            'body' => $responseBody,
        ];
    }

    function matchFloweeChannelAccounts($outlet, $payload)
    {
        $this->ensureFloweeTables();
        $outletId = $this->toInt($outlet);
        $config = $this->getFloweeConfigRow($outletId);
        if ($outletId <= 0) return ['success' => 0, 'message' => 'Outlet tidak valid.'];
        if (!$config || trim((string)($config['api_key'] ?? '')) === '') {
            return ['success' => 0, 'message' => 'API key Flowee outlet belum diset.'];
        }

        $channels = isset($payload->channels) && is_array($payload->channels) ? $payload->channels : [];
        $accounts = [];
        $channelByExternalId = [];
        foreach ($channels as $channel) {
            $key = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)($channel->channel_key ?? '')));
            $name = trim((string)($channel->channel_name ?? ''));
            if ($key === '' || $name === '') continue;
            $externalId = 'channel_' . $key;
            $accounts[] = [
                'external_id' => $externalId,
                'name' => 'Penjualan ' . $name,
                'type' => 'revenue',
            ];
            $channelByExternalId[$externalId] = [
                'channel_key' => $channel->channel_key,
                'channel_name' => $name,
            ];
        }
        if (count($accounts) === 0) return ['success' => 0, 'message' => 'Daftar kanal penjualan kosong.'];

        $apiResult = $this->callFloweeAccountMatchApi($config, $accounts);
        $decoded = json_decode((string)$apiResult['body'], true);
        if (!$apiResult['ok']) {
            $message = is_array($decoded) && isset($decoded['error']) ? $decoded['error'] : 'Flowee gagal mencocokkan akun.';
            return ['success' => 0, 'message' => $message, 'response_code' => $apiResult['code']];
        }

        $matches = [];
        foreach (($decoded['matches'] ?? []) as $item) {
            $externalId = (string)($item['external_id'] ?? '');
            if ($externalId === '' || !isset($channelByExternalId[$externalId])) continue;
            $channel = $channelByExternalId[$externalId];
            $best = $item['best_match']['account'] ?? [];
            $suggestedCode = trim((string)($item['account_code'] ?? ($best['code'] ?? '')));
            $suggestedName = trim((string)($item['account_name'] ?? ($best['name'] ?? '')));
            $options = [];
            foreach (($item['candidates'] ?? []) as $candidate) {
                $account = $candidate['account'] ?? [];
                $code = trim((string)($account['code'] ?? ''));
                if ($code === '') continue;
                $options[$code] = [
                    'code' => $code,
                    'name' => trim((string)($account['name'] ?? $code)),
                ];
            }
            if ($suggestedCode !== '' && !isset($options[$suggestedCode])) {
                $options = [$suggestedCode => ['code' => $suggestedCode, 'name' => $suggestedName ?: $suggestedCode]] + $options;
            }
            $matches[] = [
                'channel_key' => $channel['channel_key'],
                'channel_name' => $channel['channel_name'],
                'suggested_account_code' => $suggestedCode,
                'suggested_account_name' => $suggestedName,
                'account_options' => array_values($options),
            ];
        }

        return [
            'success' => 1,
            'message' => count($matches) . ' akun kanal berhasil ditarik dari Flowee.',
            'matches' => $matches,
            'response_code' => $apiResult['code'],
        ];
    }

    function saveFloweeOutletConfig($outlet, $payload, $user)
    {
        $this->ensureFloweeTables();
        $outletId = $this->toInt($outlet);
        if ($outletId <= 0) return ['success' => 0, 'message' => 'Outlet tidak valid.'];

        $existingRes = $this->conn->query("SELECT api_key FROM outlet_flowee_config WHERE outlet_id = $outletId LIMIT 1");
        $existing = ($existingRes && $existingRes->num_rows > 0) ? $existingRes->fetch_assoc() : null;
        $replaceApiKey = !empty($payload->replace_api_key);
        $newApiKey = $replaceApiKey ? trim((string)($payload->api_key ?? '')) : '';
        $apiKey = $newApiKey !== '' ? $newApiKey : ($existing['api_key'] ?? '');

        if ($newApiKey !== '') {
            $probe = $this->callFloweeAccountMatchApi([
                'api_base_url' => trim((string)($payload->api_base_url ?? '')) ?: '',
                'api_key' => $newApiKey,
            ], [[
                'external_id' => 'RollRock-config-check',
                'name' => 'Penjualan',
                'type' => 'revenue',
            ]]);
            if (!$probe['ok']) {
                $probeBody = json_decode((string)$probe['body'], true);
                $probeMessage = is_array($probeBody) && isset($probeBody['error']) ? $probeBody['error'] : 'API key Flowee tidak dapat diverifikasi.';
                return ['success' => 0, 'message' => 'API key Flowee ditolak: ' . $probeMessage];
            }
        }

        $apiBaseUrl = trim((string)($payload->api_base_url ?? ''));
        if ($apiBaseUrl === '') $apiBaseUrl = '';
        $apiBaseUrl = rtrim($apiBaseUrl, '/');

        $fields = [
            'api_base_url' => $apiBaseUrl,
            'api_key' => $apiKey,
            'petty_cash_account_code' => trim((string)($payload->petty_cash_account_code ?? '')),
            'grab_fee_account_code' => trim((string)($payload->grab_fee_account_code ?? '')),
            'petty_cash_category_source' => trim((string)($payload->petty_cash_category_source ?? 'operational')) ?: 'operational',
            'grab_fee_category_source' => trim((string)($payload->grab_fee_category_source ?? 'operational')) ?: 'operational',
            'petty_cash_payment_source' => trim((string)($payload->petty_cash_payment_source ?? 'cashflow')) ?: 'cashflow',
            'grab_fee_payment_source' => trim((string)($payload->grab_fee_payment_source ?? 'grab')) ?: 'grab',
            'closing_bank_account_id' => isset($payload->closing_bank_account_id) && $payload->closing_bank_account_id !== '' ? intval($payload->closing_bank_account_id) : 'NULL',
            'is_active' => isset($payload->is_active) ? intval($payload->is_active) : 1,
        ];

        $userEsc = $this->esc($user);
        $now = date('Y-m-d H:i:s');
        $sql = "INSERT INTO outlet_flowee_config (
                    outlet_id, api_base_url, api_key, petty_cash_account_code, grab_fee_account_code,
                    petty_cash_category_source, grab_fee_category_source, petty_cash_payment_source, grab_fee_payment_source, closing_bank_account_id,
                    is_active, created_by, created_at, updated_by, updated_at
                ) VALUES (
                    $outletId,
                    '" . $this->esc($fields['api_base_url']) . "',
                    '" . $this->esc($fields['api_key']) . "',
                    '" . $this->esc($fields['petty_cash_account_code']) . "',
                    '" . $this->esc($fields['grab_fee_account_code']) . "',
                    '" . $this->esc($fields['petty_cash_category_source']) . "',
                    '" . $this->esc($fields['grab_fee_category_source']) . "',
                    '" . $this->esc($fields['petty_cash_payment_source']) . "',
                    '" . $this->esc($fields['grab_fee_payment_source']) . "',
                    " . ($fields['closing_bank_account_id'] === 'NULL' ? 'NULL' : intval($fields['closing_bank_account_id'])) . ",
                    " . intval($fields['is_active']) . ",
                    '$userEsc', '$now', '$userEsc', '$now'
                ) ON DUPLICATE KEY UPDATE
                    api_base_url = VALUES(api_base_url),
                    api_key = VALUES(api_key),
                    petty_cash_account_code = VALUES(petty_cash_account_code),
                    grab_fee_account_code = VALUES(grab_fee_account_code),
                    petty_cash_category_source = VALUES(petty_cash_category_source),
                    grab_fee_category_source = VALUES(grab_fee_category_source),
                    petty_cash_payment_source = VALUES(petty_cash_payment_source),
                    grab_fee_payment_source = VALUES(grab_fee_payment_source),
                    closing_bank_account_id = VALUES(closing_bank_account_id),
                    is_active = VALUES(is_active),
                    updated_by = VALUES(updated_by),
                    updated_at = VALUES(updated_at)";
        $ok = $this->conn->query($sql);
        if ($ok && isset($payload->category_accounts) && is_array($payload->category_accounts)) {
            $this->conn->query("DELETE FROM outlet_flowee_category_account WHERE outlet_id = $outletId");
            foreach ($payload->category_accounts as $mapping) {
                $categoryId = $this->toInt($mapping->category_id ?? 0);
                $accountCode = trim((string)($mapping->account_code ?? ''));
                if ($categoryId <= 0 || $accountCode === '') continue;
                $this->conn->query("INSERT INTO outlet_flowee_category_account (
                        outlet_id, category_id, account_code, created_by, created_at, updated_by, updated_at
                    ) VALUES (
                        $outletId, $categoryId, '" . $this->esc($accountCode) . "', '$userEsc', '$now', '$userEsc', '$now'
                    )");
            }
        }
        if ($ok && isset($payload->channel_accounts) && is_array($payload->channel_accounts)) {
            $this->conn->query("DELETE FROM outlet_flowee_channel_account WHERE outlet_id = $outletId");
            foreach ($payload->channel_accounts as $mapping) {
                $channelKey = trim((string)($mapping->channel_key ?? ''));
                $channelName = trim((string)($mapping->channel_name ?? ''));
                $accountCode = trim((string)($mapping->account_code ?? ''));
                $accountName = trim((string)($mapping->account_name ?? ''));
                if ($channelKey === '' || $channelName === '') continue;
                $this->conn->query("INSERT INTO outlet_flowee_channel_account (
                        outlet_id, channel_key, channel_name, account_code, account_name, created_by, created_at, updated_by, updated_at
                    ) VALUES (
                        $outletId, '" . $this->esc($channelKey) . "', '" . $this->esc($channelName) . "', '" . $this->esc($accountCode) . "', '" . $this->esc($accountName) . "', '$userEsc', '$now', '$userEsc', '$now'
                    ) ON DUPLICATE KEY UPDATE
                        channel_name = VALUES(channel_name),
                        account_code = VALUES(account_code),
                        account_name = VALUES(account_name),
                        updated_by = VALUES(updated_by),
                        updated_at = VALUES(updated_at)");
            }
        }

        return [
            'success' => $ok ? 1 : 0,
            'message' => $ok ? 'Konfigurasi Flowee tersimpan.' : $this->conn->error,
            'config' => $ok ? $this->getFloweeOutletConfig($outletId)['config'] : null,
        ];
    }

    private function getFloweeConfigRow($outletId)
    {
        $this->ensureFloweeTables();
        $res = $this->conn->query("SELECT * FROM outlet_flowee_config WHERE outlet_id = $outletId AND is_active = 1 LIMIT 1");
        return ($res && $res->num_rows > 0) ? $res->fetch_assoc() : null;
    }

    private function getFloweeCategoryAccountMap($outletId)
    {
        $this->ensureFloweeTables();
        $map = [];
        $res = $this->conn->query("SELECT category_id, account_code FROM outlet_flowee_category_account WHERE outlet_id = $outletId");
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                $map[intval($row['category_id'] ?? 0)] = trim((string)($row['account_code'] ?? ''));
            }
        }
        return $map;
    }

    private function getFloweeChannelAccountMap($outletId)
    {
        $this->ensureFloweeTables();
        $map = [];
        $res = $this->conn->query("SELECT channel_key, account_code FROM outlet_flowee_channel_account WHERE outlet_id = $outletId");
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                $channelKey = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)($row['channel_key'] ?? '')));
                if ($channelKey !== '') $map[$channelKey] = trim((string)($row['account_code'] ?? ''));
            }
        }
        return $map;
    }

    private function getOutletName($outletId)
    {
        $res = $this->conn->query("SELECT name FROM outlet WHERE id = $outletId LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return $row['name'] ?? ('Outlet ' . $outletId);
        }
        return 'Outlet ' . $outletId;
    }

    private function getCashFlowTransactionFloweeRows($outletId, $date, $mode, $incomeOnly = false, $expenseOnly = false)
    {
        $dateLike = $this->esc($date) . "%";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');
        $rows = [];
        $sql = "SELECT
                    cfd.cash_id,
                    cfd.cash_date,
                    cfd.ref_no,
                    cfd.category_id,
                    cfd.amount,
                    cfd.remarks,
                    cfd.payment_id,
                    p.payment_name,
                    cat.category_name,
                    cat.type
                FROM $cashFlowTable cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND $activeCashFlow
                  AND cat.type IN ('INCOME', 'EXPENSE')
                  " . ($incomeOnly ? "AND cat.type = 'INCOME' AND cfd.category_id = 1" : ($expenseOnly ? "AND cat.type = 'EXPENSE'" : '')) . "
                  AND COALESCE(cfd.amount, 0) <> 0
                ORDER BY cfd.cash_date ASC, cat.type DESC, cat.category_name ASC, cfd.cash_id ASC";
        $res = $this->conn->query($sql);
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) $rows[] = $row;
        }
        return $rows;
    }

    private function floweeRevenueChannel($paymentId, $paymentName)
    {
        $paymentId = intval($paymentId);
        $name = strtolower(trim((string)$paymentName));
        if ($paymentId === 12 || strpos($name, 'grab') !== false) return 'GrabFood';
        if ($paymentId === 21 || strpos($name, 'ufood') !== false) return 'UFood';
        if ($paymentId === 23 || strpos($name, 'tiktok') !== false) return 'TikTok';
        if ($paymentId === 5 || strpos($name, 'go-food') !== false || strpos($name, 'gofood') !== false) return 'GoFood';
        if ($paymentId === 22 || strpos($name, 'qpon') !== false) return 'Qpon';
        if ($paymentId === 14 || strpos($name, 'shopee-food') !== false || strpos($name, 'shopeefood') !== false) return 'ShopeeFood';
        if ($paymentId === 13 || strpos($name, 'qris') !== false) return 'Dine In (QRIS)';
        if ($paymentId === 2 || $paymentId === 3 || strpos($name, 'debit') !== false) return 'Dine In (Debit)';
        if ($paymentId === 1 || strpos($name, 'cash') !== false) return 'Dine In (Cash)';
        return 'Lainnya';
    }

    private function floweeRevenueAccountCode($channel, $channelAccountMap = [])
    {
        $key = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)$channel));
        $mappedCode = trim((string)($channelAccountMap[$key] ?? ''));
        if ($mappedCode !== '') return $mappedCode;
        $accounts = [
            'gofood' => '4102',
            'grabfood' => '4103',
            'shopeefood' => '4105',
            'ufood' => '4106',
            'tiktok' => '4107',
            'qpon' => '4108',
        ];
        return $accounts[$key] ?? '4101';
    }

    private function floweePayloadFingerprint($payload)
    {
        if (!is_array($payload)) return '';
        $date = (string)($payload['date'] ?? '');
        $description = trim((string)($payload['description'] ?? ''));
        $amount = number_format(floatval($payload['amount'] ?? 0), 2, '.', '');
        $type = strtoupper(trim((string)($payload['transaction_type'] ?? '')));
        $account = trim((string)($payload['account_code'] ?? ''));
        return sha1($date . '|' . $description . '|' . $amount . '|' . $type . '|' . $account);
    }

    private function floweeRowFingerprint($row)
    {
        return $this->floweePayloadFingerprint($this->buildFloweeTransactionPayload($row));
    }

    private function buildFloweeTransactionPayload($row)
    {
        $payload = [
            'source' => 'RollRock',
            'external_id' => $row['external_id'],
            'date' => $row['cash_date'],
            'description' => $row['description'],
            'amount' => round(floatval($row['amount'] ?? 0), 2),
            'transaction_type' => $row['transaction_type'],
            'payment_source' => $row['payment_source'],
            'category' => $row['category'],
        ];
        $accountCode = trim((string)($row['account_code'] ?? ''));
        if ($accountCode !== '') {
            $payload['account_code'] = $accountCode;
        } else {
            $payload['status'] = 'pending';
        }
        $salesChannel = trim((string)($row['sales_channel'] ?? ''));
        if ($salesChannel !== '') {
            $payload['sales_channel'] = $salesChannel;
        }
        return $payload;
    }

    private function floweeLogMatchesCurrentRow($log, $row)
    {
        if (!$log || !is_array($log)) return false;
        $payload = json_decode((string)($log['request_payload'] ?? ''), true);
        if (!is_array($payload)) return false;
        return $this->floweePayloadFingerprint($payload) === $this->floweeRowFingerprint($row);
    }

    private function applyHistoricalFloweeExternalIds($outletId, $period, $type, $rows)
    {
        if (!is_array($rows) || count($rows) === 0) return $rows;
        $fingerprints = [];
        foreach ($rows as $row) {
            $fingerprint = $this->floweeRowFingerprint($row);
            if ($fingerprint !== '') $fingerprints[$fingerprint] = true;
        }
        if (count($fingerprints) === 0) return $rows;

        $historyByFingerprint = [];
        $periodEsc = $this->esc($period);
        $typeEsc = $this->esc($type);
        $logRes = $this->conn->query("SELECT external_id, request_payload, status, response_code, message, sent_at
            FROM flowee_expense_send_log
            WHERE outlet_id = $outletId
              AND period = '$periodEsc'
              AND flowee_type = '$typeEsc'
              AND status IN ('SUCCESS', 'PENDING')");
        if ($logRes) {
            while ($log = $logRes->fetch_assoc()) {
                $payload = json_decode((string)($log['request_payload'] ?? ''), true);
                if (!is_array($payload)) continue;
                $fingerprint = $this->floweePayloadFingerprint($payload);
                if ($fingerprint === '' || !isset($fingerprints[$fingerprint])) continue;
                if (!isset($historyByFingerprint[$fingerprint]) || ($log['status'] ?? '') === 'SUCCESS') {
                    $historyByFingerprint[$fingerprint] = $log;
                }
            }
        }

        if (count($historyByFingerprint) === 0) return $rows;
        foreach ($rows as &$row) {
            $fingerprint = $this->floweeRowFingerprint($row);
            if ($fingerprint === '' || !isset($historyByFingerprint[$fingerprint])) continue;
            $log = $historyByFingerprint[$fingerprint];
            $row['current_external_id'] = $row['external_id'];
            $row['external_id'] = $log['external_id'];
            $row['historical_external_id'] = $log['external_id'];
        }
        unset($row);
        return $rows;
    }

    private function getGrabFeeAmount($outletId, $date, $mode)
    {
        $dateLike = $this->esc($date) . "%";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');
        $sql = "SELECT COALESCE(SUM(cfd.amount), 0) AS amount
                FROM $cashFlowTable cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND $activeCashFlow
                  AND UPPER(TRIM(cat.category_name)) = 'FEE (GRAB)'";
        $res = $this->conn->query($sql);
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return floatval($row['amount'] ?? 0);
        }
        return 0.0;
    }

    private function getGrabFeeFloweeRows($outletId, $date, $mode)
    {
        $dateLike = $this->esc($date) . "%";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');
        $rows = [];
        $sql = "SELECT
                    cfd.cash_id,
                    cfd.cash_date,
                    cfd.ref_no,
                    cfd.category_id,
                    cfd.amount,
                    cfd.remarks,
                    cat.category_name
                FROM $cashFlowTable cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND $activeCashFlow
                  AND UPPER(TRIM(cat.category_name)) = 'FEE (GRAB)'
                ORDER BY cfd.cash_date ASC, cfd.cash_id ASC";
        $res = $this->conn->query($sql);
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) $rows[] = $row;
        }
        return $rows;
    }

    private function callFloweeExpenseApi($config, $payload, $externalId)
    {
        if (!RollRock_external_integrations_enabled()) throw new RuntimeException('Reporting integration is disabled.');
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'body' => 'PHP cURL tidak tersedia.'];
        }

        $url = rtrim((string)$config['api_base_url'], '/') . '/api/external/v1/transactions';
        $body = json_encode($payload);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 45);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $config['api_key'],
            'Idempotency-Key: ' . $externalId,
            'Content-Type: application/json',
        ]);
        $responseBody = curl_exec($ch);
        $error = curl_error($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);

        if ($responseBody === false) $responseBody = $error ?: 'Flowee request gagal.';

        return [
            'ok' => ($code >= 200 && $code < 300),
            'code' => $code,
            'body' => $responseBody,
        ];
    }

    private function callFloweeTransactionsBatchApi($config, $transactions)
    {
        if (!RollRock_external_integrations_enabled()) throw new RuntimeException('Reporting integration is disabled.');
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'body' => 'PHP cURL tidak tersedia.'];
        }
        if (!is_array($transactions) || count($transactions) === 0) {
            return ['ok' => false, 'code' => 0, 'body' => 'Tidak ada transaksi untuk dikirim.'];
        }

        $externalIds = [];
        foreach ($transactions as $transaction) {
            if (isset($transaction['external_id'])) $externalIds[] = (string)$transaction['external_id'];
        }
        $idempotencyKey = 'batch-' . substr(sha1(implode('|', $externalIds)), 0, 32);
        $url = rtrim((string)$config['api_base_url'], '/') . '/api/external/v1/transactions';
        $body = json_encode(['transactions' => $transactions]);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $config['api_key'],
            'Idempotency-Key: ' . $idempotencyKey,
            'Content-Type: application/json',
        ]);
        $responseBody = curl_exec($ch);
        $error = curl_error($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);

        if ($responseBody === false) $responseBody = $error ?: 'Flowee batch request gagal.';

        return [
            'ok' => ($code >= 200 && $code < 300),
            'code' => $code,
            'body' => $responseBody,
        ];
    }

    private function callFloweeClosingSummaryApi($config, $payload, $externalId)
    {
        if (!RollRock_external_integrations_enabled()) throw new RuntimeException('Reporting integration is disabled.');
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'body' => 'PHP cURL tidak tersedia.'];
        }

        $url = rtrim((string)$config['api_base_url'], '/') . '/api/external/v1/closing-summary';
        $body = json_encode($payload);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 45);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $config['api_key'],
            'Idempotency-Key: ' . $externalId,
            'Content-Type: application/json',
        ]);
        $responseBody = curl_exec($ch);
        $error = curl_error($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);

        if ($responseBody === false) $responseBody = $error ?: 'Flowee closing summary request gagal.';

        return [
            'ok' => ($code >= 200 && $code < 300),
            'code' => $code,
            'body' => $responseBody,
        ];
    }

    private function slugifyFloweeText($text)
    {
        $text = strtolower(trim((string)$text));
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim($text, '-');
        return $text !== '' ? $text : 'outlet';
    }

    private function buildFloweeClosingSummaryPayload($outletId, $period, $mode, $config)
    {
        $outletName = $this->getOutletName($outletId);
        $period = substr((string)$period, 0, 7);
        $periodStart = $period . '-01';
        $periodEnd = date('Y-m-t', strtotime($periodStart));
        $recon = $this->getCashFlowEndingReconciliation($outletId, $period, $mode);
        $modeSuffix = $mode === 'adjusted' ? '-adjusted' : '-original';
        $externalId = 'ss-' . $this->slugifyFloweeText($outletName) . '-' . $period . $modeSuffix;

        $metrics = [
            'bank_ending_balance' => round(floatval($recon['bank_ending_balance'] ?? 0), 2),
            'petty_cash_ending_balance' => round(floatval($recon['cash_ending_balance'] ?? 0), 2),
            'unreceived_revenue' => round(floatval($recon['revenue_reconciliation_difference'] ?? 0), 2),
            'unrecorded_bank_expense' => round(floatval($recon['unrecorded_bank_expense'] ?? 0), 2),
            'inventory_ending_balance' => round(floatval($recon['inventory_adjustment'] ?? 0), 2),
            'refund_pending' => round(floatval($recon['so_fhr_refund_difference'] ?? 0), 2),
            'complete_ending_balance' => round(floatval($recon['complete_ending_balance'] ?? 0), 2),
            'cash_flow_ending_balance' => round(floatval($recon['system_ending_balance'] ?? 0), 2),
            'cash_flow_difference' => round(floatval($recon['difference'] ?? 0), 2),
        ];

        $payload = [
            'source' => 'RollRock',
            'external_id' => $externalId,
            'period' => $period,
            'closing_date' => $periodEnd,
            'report_version' => $mode,
            'outlet_id' => $outletId,
            'outlet_name' => $outletName,
            'metrics' => $metrics,
            'balance_targets' => [],
        ];

        if (isset($config['closing_bank_account_id']) && intval($config['closing_bank_account_id']) > 0) {
            $payload['bank_account_id'] = intval($config['closing_bank_account_id']);
        }

        return [
            'external_id' => $externalId,
            'payload' => $payload,
            'reconciliation' => $recon,
        ];
    }

    function getFloweeClosingSummaryStatus($outlet, $date, $mode)
    {
        $this->ensureFloweeTables();
        $outletId = $this->toInt($outlet);
        $period = substr((string)$date, 0, 7);
        $mode = $mode === 'adjusted' ? 'adjusted' : 'original';
        if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }

        $config = $this->getFloweeConfigRow($outletId);
        if (!$config) {
            $config = ['closing_bank_account_id' => null];
        }
        $built = $this->buildFloweeClosingSummaryPayload($outletId, $period, $mode, $config);
        $externalIdEsc = $this->esc($built['external_id']);
        $log = null;
        $logRes = $this->conn->query("SELECT * FROM flowee_expense_send_log
            WHERE outlet_id = $outletId
              AND period = '$period'
              AND flowee_type = 'closing_summary'
              AND external_id = '$externalIdEsc'
            LIMIT 1");
        if ($logRes && $logRes->num_rows > 0) {
            $log = $logRes->fetch_assoc();
        }

        return [
            'success' => 1,
            'external_id' => $built['external_id'],
            'payload' => $built['payload'],
            'reconciliation' => $built['reconciliation'],
            'sync_status' => $log['status'] ?? 'NOT_SYNCED',
            'response_code' => $log['response_code'] ?? null,
            'message' => $log['message'] ?? null,
            'sent_at' => $log['sent_at'] ?? null,
            'response_body' => $log['response_body'] ?? null,
        ];
    }

    function sendFloweeClosingSummary($outlet, $date, $mode, $user, $forceResync = false)
    {
        $this->ensureFloweeTables();
        $outletId = $this->toInt($outlet);
        $period = substr((string)$date, 0, 7);
        $mode = $mode === 'adjusted' ? 'adjusted' : 'original';
        if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }

        $config = $this->getFloweeConfigRow($outletId);
        if (!$config || trim((string)($config['api_key'] ?? '')) === '') {
            return ['success' => 0, 'message' => 'API key Flowee outlet belum diset.'];
        }

        $built = $this->buildFloweeClosingSummaryPayload($outletId, $period, $mode, $config);
        $externalId = $built['external_id'];
        $externalIdEsc = $this->esc($externalId);
        $userEsc = $this->esc($user);
        $now = date('Y-m-d H:i:s');

        if ($forceResync) {
            $this->conn->query("DELETE FROM flowee_expense_send_log WHERE external_id = '$externalIdEsc'");
        }
        $existingRes = $this->conn->query("SELECT id FROM flowee_expense_send_log WHERE external_id = '$externalIdEsc' AND status = 'SUCCESS' LIMIT 1");
        if ($existingRes && $existingRes->num_rows > 0) {
            return [
                'success' => 1,
                'message' => 'Closing summary sudah pernah dikirim ke Flowee.',
                'external_id' => $externalId,
                'sync_status' => 'SUCCESS',
                'skipped' => 1,
            ];
        }

        $payloadJson = json_encode($built['payload']);
        $amount = abs(floatval($built['payload']['metrics']['cash_flow_difference'] ?? 0));
        $this->conn->query("INSERT INTO flowee_expense_send_log (
                outlet_id, period, flowee_type, external_id, amount, account_code, request_payload, status, sent_by, sent_at, created_at
            ) VALUES (
                $outletId, '$period', 'closing_summary', '$externalIdEsc',
                " . floatval($amount) . ", '', '" . $this->esc($payloadJson) . "',
                'PENDING', '$userEsc', '$now', '$now'
            ) ON DUPLICATE KEY UPDATE
                amount = VALUES(amount),
                request_payload = VALUES(request_payload),
                status = 'PENDING',
                sent_by = VALUES(sent_by),
                sent_at = VALUES(sent_at)");

        $apiResult = $this->callFloweeClosingSummaryApi($config, $built['payload'], $externalId);
        $status = $apiResult['ok'] ? 'SUCCESS' : 'FAILED';
        $message = $apiResult['ok'] ? 'Closing summary berhasil dikirim ke Flowee.' : 'Gagal kirim closing summary ke Flowee.';
        $this->conn->query("UPDATE flowee_expense_send_log
            SET response_code = " . intval($apiResult['code']) . ",
                response_body = '" . $this->esc($apiResult['body']) . "',
                status = '$status',
                message = '" . $this->esc($message) . "'
            WHERE external_id = '$externalIdEsc'");

        return [
            'success' => $apiResult['ok'] ? 1 : 0,
            'message' => $message,
            'external_id' => $externalId,
            'sync_status' => $status,
            'response_code' => intval($apiResult['code']),
            'response_body' => $apiResult['body'],
            'payload' => $built['payload'],
        ];
    }

    private function callFloweeDeleteApi($config, $externalId, $reason = '')
    {
        if (!RollRock_external_integrations_enabled()) throw new RuntimeException('Reporting integration is disabled.');
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'body' => 'PHP cURL tidak tersedia.'];
        }

        $url = rtrim((string)$config['api_base_url'], '/') . '/api/external/v1/transactions';
        $payload = [
            'source' => 'RollRock',
            'external_id' => $externalId,
            'reason' => $reason ?: 'Deleted from RollRock sync',
        ];
        $body = json_encode($payload);
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 45);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $config['api_key'],
            'Content-Type: application/json',
        ]);
        $responseBody = curl_exec($ch);
        $error = curl_error($ch);
        $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        curl_close($ch);

        if ($responseBody === false) $responseBody = $error ?: 'Flowee delete gagal.';

        return [
            'ok' => ($code >= 200 && $code < 300),
            'code' => $code,
            'body' => $responseBody,
        ];
    }

    private function buildFloweeExpenseRows($outletId, $period, $type, $mode, $config)
    {
        $revenueOnly = $type === 'revenue';
        $expenseOnly = $type === 'expense';
        $sourceRows = $this->getCashFlowTransactionFloweeRows($outletId, $period, $mode, $revenueOnly, $expenseOnly);
        if ($revenueOnly) {
            $aggregated = [];
            foreach ($sourceRows as $sourceRow) {
                $channel = $this->floweeRevenueChannel($sourceRow['payment_id'] ?? 0, $sourceRow['payment_name'] ?? '');
                $sourceAmount = floatval($sourceRow['amount'] ?? 0);
                $key = strtolower($channel);
                if (!isset($aggregated[$key])) {
                    $sourceRow['sales_channel'] = $channel;
                    $sourceRow['amount'] = 0;
                    $sourceRow['raw_amount'] = 0;
                    $sourceRow['cash_date'] = date('Y-m-t', strtotime($period . '-01'));
                    $sourceRow['ref_no'] = '';
                    $sourceRow['remarks'] = '';
                    $aggregated[$key] = $sourceRow;
                }
                $aggregated[$key]['amount'] += abs($sourceAmount);
                $aggregated[$key]['raw_amount'] += $sourceAmount;
            }
            $sourceRows = array_values($aggregated);
        }
        $categoryAccountMap = $this->getFloweeCategoryAccountMap($outletId);
        $channelAccountMap = $this->getFloweeChannelAccountMap($outletId);
        $defaultAccountCode = trim((string)($config['petty_cash_account_code'] ?? ''));
        $paymentSource = $config['petty_cash_payment_source'] ?: 'cashflow';
        $categorySource = $config['petty_cash_category_source'] ?: 'operational';

        $outletName = $this->getOutletName($outletId);
        $rows = [];
        foreach ($sourceRows as $row) {
            $cashId = intval($row['cash_id'] ?? 0);
            $rawAmount = floatval($row['amount'] ?? 0);
            if ($cashId <= 0 || abs($rawAmount) <= 0) continue;

            $categoryId = intval($row['category_id'] ?? 0);
            $channel = $revenueOnly
                ? ($row['sales_channel'] ?? $this->floweeRevenueChannel($row['payment_id'] ?? 0, $row['payment_name'] ?? ''))
                : '';
            $accountCode = $revenueOnly
                ? $this->floweeRevenueAccountCode($channel, $channelAccountMap)
                : ($categoryAccountMap[$categoryId] ?? $defaultAccountCode);
            $accountCode = trim((string)$accountCode);
            $channelKey = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $channel));
            $externalId = $revenueOnly
                ? "SS-SALES-$outletId-$period-" . trim($channelKey, '-')
                : "SS-TXN-$outletId-$cashId";

            $refNo = trim((string)($row['ref_no'] ?? ''));
            $remarks = trim((string)($row['remarks'] ?? ''));
            $categoryName = trim((string)($row['category_name'] ?? ''));
            $categoryType = strtoupper(trim((string)($row['type'] ?? 'EXPENSE')));
            $transactionType = $categoryType === 'INCOME' ? 'CREDIT' : 'DEBIT';
            if ($rawAmount < 0) {
                $transactionType = $transactionType === 'CREDIT' ? 'DEBIT' : 'CREDIT';
            }
            $amount = abs($rawAmount);
            $descriptionParts = [$revenueOnly ? 'Penjualan' : ($expenseOnly ? 'Expense' : 'Cash flow'), $outletName];
            if ($channel !== '') $descriptionParts[] = $channel;
            if ($categoryName !== '') $descriptionParts[] = $categoryName;
            if ($refNo !== '') $descriptionParts[] = $refNo;
            if ($remarks !== '') $descriptionParts[] = $remarks;

            $rows[] = [
                'cash_id' => $cashId,
                'cash_date' => $row['cash_date'] ?? date('Y-m-t', strtotime($period . '-01')),
                'ref_no' => $row['ref_no'] ?? '',
                'remarks' => $row['remarks'] ?? '',
                'category_id' => $categoryId,
                'category_name' => $row['category_name'] ?? '',
                'category_type' => $categoryType,
                'transaction_type' => $transactionType,
                'raw_amount' => $rawAmount,
                'amount' => $amount,
                'account_code' => $accountCode,
                'payment_source' => $paymentSource,
                'category' => $categorySource,
                'sales_channel' => $channel,
                'external_id' => $externalId,
                'description' => implode(' - ', $descriptionParts),
            ];
        }
        return $this->applyHistoricalFloweeExternalIds($outletId, $period, $type, $rows);
    }

    function getFloweeSyncStatus($outlet, $date, $floweeType, $mode)
    {
        $this->ensureFloweeTables();
        $outletId = $this->toInt($outlet);
        $period = substr((string)$date, 0, 7);
        $type = $this->normalizeFloweeType($floweeType);
        if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }
        if (!in_array($type, ['cashflow', 'revenue', 'expense'], true)) {
            return ['success' => 0, 'message' => 'Tipe sync Flowee tidak valid.'];
        }

        $config = $this->getFloweeConfigRow($outletId);
        if (!$config) {
            $config = [
                'petty_cash_account_code' => '',
                'petty_cash_payment_source' => 'cashflow',
                'petty_cash_category_source' => 'operational',
            ];
        }
        $rows = $this->buildFloweeExpenseRows($outletId, $period, $type, $mode, $config);
        $externalIds = array_map(function ($row) { return $row['external_id']; }, $rows);
        $logByExternalId = [];
        if (count($externalIds) > 0) {
            $escapedIds = array_map(function ($id) { return "'" . $this->esc($id) . "'"; }, $externalIds);
            $logRes = $this->conn->query("SELECT * FROM flowee_expense_send_log WHERE external_id IN (" . implode(',', $escapedIds) . ")");
            if ($logRes && $logRes->num_rows > 0) {
                while ($log = $logRes->fetch_assoc()) {
                    $logByExternalId[$log['external_id']] = $log;
                }
            }
        }

        $summary = ['total_rows' => count($rows), 'success' => 0, 'failed' => 0, 'pending' => 0, 'missing_account' => 0, 'total_amount' => 0];
        foreach ($rows as &$row) {
            $summary['total_amount'] += floatval($row['amount'] ?? 0);
            $log = $logByExternalId[$row['external_id']] ?? null;
            $row['sync_status'] = $log['status'] ?? 'NOT_SYNCED';
            $row['response_code'] = $log['response_code'] ?? null;
            $row['message'] = $log['message'] ?? null;
            $row['sent_at'] = $log['sent_at'] ?? null;
            if ($log && ($log['status'] ?? '') === 'SUCCESS' && !$this->floweeLogMatchesCurrentRow($log, $row)) {
                $row['sync_status'] = 'NEED_RESYNC';
                $row['message'] = 'Data berubah setelah sync. Perlu resync.';
            }
            if (trim((string)$row['account_code']) === '') {
                $summary['missing_account']++;
            } elseif ($row['sync_status'] === 'SUCCESS') {
                $summary['success']++;
            } elseif ($row['sync_status'] === 'FAILED') {
                $summary['failed']++;
            } else {
                $summary['pending']++;
            }
        }
        unset($row);

        return [
            'success' => 1,
            'summary' => $summary,
            'records' => $rows,
        ];
    }

    function sendFloweeExpense($outlet, $date, $floweeType, $mode, $user, $forceResync = false, $externalIds = [])
    {
        $this->ensureFloweeTables();
        $this->ensureAdjustedCashFlowTable();
        $outletId = $this->toInt($outlet);
        $period = substr((string)$date, 0, 7);
        $type = $this->normalizeFloweeType($floweeType);
        if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }
        if (!in_array($type, ['cashflow', 'revenue', 'expense'], true)) {
            return ['success' => 0, 'message' => 'Tipe pengiriman Flowee tidak valid.'];
        }

        $config = $this->getFloweeConfigRow($outletId);
        if (!$config || trim((string)($config['api_key'] ?? '')) === '') {
            return ['success' => 0, 'message' => 'API key Flowee outlet belum diset.'];
        }

        $sourceRows = $this->buildFloweeExpenseRows($outletId, $period, $type, $mode, $config);
        $selectedExternalIds = [];
        if (is_array($externalIds) && count($externalIds) > 0) {
            if (count($externalIds) > 10) {
                $results = [];
                foreach ($externalIds as $externalId) {
                    $externalId = trim((string)$externalId);
                    if ($externalId === '') continue;
                    $results[] = [
                        'external_id' => $externalId,
                        'status' => 'FAILED',
                        'message' => 'Batch terlalu besar. Refresh halaman Flowee Sync lalu coba lagi.',
                        'sent_at' => date('Y-m-d H:i:s'),
                    ];
                }
                return [
                    'success' => 0,
                    'message' => 'Batch terlalu besar. Refresh halaman Flowee Sync supaya memakai batch 10 transaksi.',
                    'sent' => 0,
                    'skipped' => 0,
                    'failed' => count($results),
                    'amount' => 0,
                    'errors' => ['Refresh halaman Flowee Sync supaya memakai batch 10 transaksi.'],
                    'processed' => count($results),
                    'results' => $results,
                ];
            }
            foreach ($externalIds as $externalId) {
                $externalId = trim((string)$externalId);
                if ($externalId !== '') $selectedExternalIds[$externalId] = true;
            }
            if (count($selectedExternalIds) > 0) {
                $sourceRows = array_values(array_filter($sourceRows, function ($row) use ($selectedExternalIds) {
                    return isset($selectedExternalIds[$row['external_id'] ?? '']);
                }));
            }
        }

        if (count($sourceRows) === 0) {
            return ['success' => 0, 'message' => 'Amount yang akan dikirim 0. Tidak ada data untuk periode ini.'];
        }

        $userEsc = $this->esc($user);
        $now = date('Y-m-d H:i:s');
        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $totalAmount = 0.0;
        $errors = [];
        $results = [];
        $transactionsToSend = [];
        $rowsToSend = [];

        foreach ($sourceRows as $row) {
            $cashId = intval($row['cash_id'] ?? 0);
            $amount = floatval($row['amount'] ?? 0);
            if ($cashId <= 0 || $amount <= 0) continue;
            $accountCode = trim((string)($row['account_code'] ?? ''));
            $externalId = $row['external_id'];
            if ($accountCode === '') {
                $failed++;
                $resultMessage = 'Account Flowee belum diset.';
                if (count($errors) < 3) {
                    $categoryId = intval($row['category_id'] ?? 0);
                    $categoryName = trim((string)($row['category_name'] ?? ('kategori ' . $categoryId)));
                    $resultMessage = "Account Flowee belum diset untuk $categoryName.";
                    $errors[] = $resultMessage;
                }
                $results[] = [
                    'external_id' => $externalId,
                    'status' => 'FAILED',
                    'message' => $resultMessage,
                    'sent_at' => $now,
                ];
                continue;
            }

            if ($forceResync) {
                $this->conn->query("DELETE FROM flowee_expense_send_log WHERE external_id = '" . $this->esc($externalId) . "'");
            }
            $existingRes = $this->conn->query("SELECT * FROM flowee_expense_send_log WHERE external_id = '" . $this->esc($externalId) . "' AND status = 'SUCCESS' LIMIT 1");
            if ($existingRes && $existingRes->num_rows > 0) {
                $existingLog = $existingRes->fetch_assoc();
                if ($this->floweeLogMatchesCurrentRow($existingLog, $row)) {
                    $skipped++;
                    $totalAmount += $amount;
                    $results[] = [
                        'external_id' => $externalId,
                        'status' => 'SUCCESS',
                        'message' => 'Data sudah pernah dikirim ke Flowee.',
                        'sent_at' => $now,
                    ];
                    continue;
                }
            }

            $payload = $this->buildFloweeTransactionPayload($row);
            if ($forceResync) {
                $payload['replace_existing'] = true;
            }
            $payloadJson = json_encode($payload);

            $this->conn->query("INSERT INTO flowee_expense_send_log (
                    outlet_id, period, flowee_type, external_id, amount, account_code, request_payload, status, sent_by, sent_at, created_at
                ) VALUES (
                    $outletId, '$period', '" . $this->esc($type) . "', '" . $this->esc($externalId) . "',
                    " . floatval($amount) . ", '" . $this->esc($accountCode) . "', '" . $this->esc($payloadJson) . "',
                    'PENDING', '$userEsc', '$now', '$now'
                ) ON DUPLICATE KEY UPDATE
                    amount = VALUES(amount),
                    account_code = VALUES(account_code),
                    request_payload = VALUES(request_payload),
                    status = 'PENDING',
                    sent_by = VALUES(sent_by),
                    sent_at = VALUES(sent_at)");

            $transactionsToSend[] = $payload;
            $rowsToSend[] = [
                'external_id' => $externalId,
                'account_code' => $accountCode,
                'amount' => $amount,
            ];
            $totalAmount += $amount;
        }

        if (count($transactionsToSend) > 0) {
            $apiResult = $this->callFloweeTransactionsBatchApi($config, $transactionsToSend);
            $apiErrorsByExternalId = [];
            $decodedApiBody = json_decode((string)($apiResult['body'] ?? ''), true);
            if (is_array($decodedApiBody) && isset($decodedApiBody['results']) && is_array($decodedApiBody['results'])) {
                foreach ($decodedApiBody['results'] as $apiRow) {
                    $apiExternalId = trim((string)($apiRow['external_id'] ?? ''));
                    $apiError = trim((string)($apiRow['error'] ?? ($apiRow['message'] ?? '')));
                    if ($apiExternalId !== '' && $apiError !== '') $apiErrorsByExternalId[$apiExternalId] = $apiError;
                }
            }
            foreach ($rowsToSend as $sentRow) {
                $externalId = $sentRow['external_id'];
                $accountCode = trim((string)($sentRow['account_code'] ?? ''));
                $status = $apiResult['ok'] ? ($accountCode === '' ? 'PENDING' : 'SUCCESS') : 'FAILED';
                $message = $apiResult['ok']
                    ? 'Data berhasil dikirim ke Flowee.'
                    : 'Gagal kirim ke Flowee'
                        . (intval($apiResult['code'] ?? 0) > 0 ? ' (HTTP ' . intval($apiResult['code']) . ')' : '')
                        . ': ' . ($apiErrorsByExternalId[$externalId] ?? 'Periksa konfigurasi Flowee.');
                if (!$apiResult['ok']) {
                    $decodedError = json_decode((string)($apiResult['body'] ?? ''), true);
                    $floweeError = is_array($decodedError) && isset($decodedError['error']) ? trim((string)$decodedError['error']) : '';
                    if ($floweeError !== '') $message = 'Gagal kirim ke Flowee (HTTP ' . intval($apiResult['code']) . '): ' . $floweeError;
                }
                $message = substr($message, 0, 250);
                $this->conn->query("UPDATE flowee_expense_send_log
                    SET response_code = " . intval($apiResult['code']) . ",
                        response_body = '" . $this->esc($apiResult['body']) . "',
                        status = '$status',
                        message = '" . $this->esc($message) . "'
                    WHERE external_id = '" . $this->esc($externalId) . "'");

                if ($apiResult['ok']) {
                    $sent++;
                    $results[] = [
                        'external_id' => $externalId,
                        'status' => $status,
                        'message' => $message,
                        'sent_at' => $now,
                    ];
                } else {
                    $failed++;
                    $results[] = [
                        'external_id' => $externalId,
                        'status' => 'FAILED',
                        'message' => $message,
                        'sent_at' => $now,
                    ];
                    if (count($errors) < 3) {
                        $errors[] = $externalId . ': ' . ($floweeError ?? substr((string)$apiResult['body'], 0, 180));
                    }
                }
            }
        }

        $label = $type === 'revenue' ? 'Pendapatan Flowee' : 'Cash Flow Flowee';
        $message = "$label: $sent terkirim, $skipped sudah pernah dikirim, $failed gagal.";

        return [
            'success' => $failed === 0 ? 1 : 0,
            'message' => $message,
            'sent' => $sent,
            'skipped' => $skipped,
            'failed' => $failed,
            'amount' => $totalAmount,
            'errors' => $errors,
            'processed' => $sent + $skipped + $failed,
            'results' => $results,
        ];
    }

    function deleteFloweeExpense($outlet, $date, $floweeType, $user, $externalIds = [], $reason = '')
    {
        $this->ensureFloweeTables();
        $outletId = $this->toInt($outlet);
        $period = substr((string)$date, 0, 7);
        $type = $this->normalizeFloweeType($floweeType);
        if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }
        if (!in_array($type, ['cashflow', 'revenue', 'expense'], true)) {
            return ['success' => 0, 'message' => 'Tipe delete Flowee tidak valid.'];
        }

        $config = $this->getFloweeConfigRow($outletId);
        if (!$config || trim((string)($config['api_key'] ?? '')) === '') {
            return ['success' => 0, 'message' => 'API key Flowee outlet belum diset.'];
        }

        $selectedExternalIds = [];
        if (is_array($externalIds)) {
            foreach ($externalIds as $externalId) {
                $externalId = trim((string)$externalId);
                if ($externalId !== '') $selectedExternalIds[] = $externalId;
            }
        }
        $selectedExternalIds = array_values(array_unique($selectedExternalIds));
        if (count($selectedExternalIds) === 0) {
            return ['success' => 0, 'message' => 'Pilih minimal satu transaksi untuk dihapus dari Flowee.'];
        }

        $deleted = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];
        $userEsc = $this->esc($user);
        $now = date('Y-m-d H:i:s');
        $deleteReason = trim((string)$reason) ?: 'Wrong report version sync';

        foreach ($selectedExternalIds as $externalId) {
            $externalIdEsc = $this->esc($externalId);
            $logRes = $this->conn->query("SELECT id FROM flowee_expense_send_log
                WHERE outlet_id = $outletId
                  AND period = '$period'
                  AND flowee_type = '" . $this->esc($type) . "'
                  AND external_id = '$externalIdEsc'
                LIMIT 1");
            if (!$logRes || $logRes->num_rows === 0) {
                $skipped++;
                continue;
            }

            $apiResult = $this->callFloweeDeleteApi($config, $externalId, $deleteReason);
            if ($apiResult['ok']) {
                $deleted++;
                $this->conn->query("UPDATE flowee_expense_send_log
                    SET response_code = " . intval($apiResult['code']) . ",
                        response_body = '" . $this->esc($apiResult['body']) . "',
                        status = 'DELETED',
                        message = 'Data berhasil dihapus dari Flowee.',
                        sent_by = '$userEsc',
                        sent_at = '$now'
                    WHERE outlet_id = $outletId
                      AND period = '$period'
                      AND flowee_type = '" . $this->esc($type) . "'
                      AND external_id = '$externalIdEsc'");
            } else {
                $failed++;
                $this->conn->query("UPDATE flowee_expense_send_log
                    SET response_code = " . intval($apiResult['code']) . ",
                        response_body = '" . $this->esc($apiResult['body']) . "',
                        status = 'FAILED',
                        message = 'Gagal hapus dari Flowee.',
                        sent_by = '$userEsc',
                        sent_at = '$now'
                    WHERE outlet_id = $outletId
                      AND period = '$period'
                      AND flowee_type = '" . $this->esc($type) . "'
                      AND external_id = '$externalIdEsc'");
                if (count($errors) < 3) {
                    $errors[] = $externalId . ': ' . substr((string)$apiResult['body'], 0, 180);
                }
            }
        }

        return [
            'success' => $failed === 0 ? 1 : 0,
            'message' => "Delete Flowee: $deleted dihapus, $skipped dilewati, $failed gagal.",
            'deleted' => $deleted,
            'skipped' => $skipped,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    function getPettyCashFlowData($outlet, $date, $mode = 'original')
    {
        $this->ensureCashFlowReportExcludeColumn();
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $cashPaymentCondition = "(cfd.payment_id = 1 OR UPPER(COALESCE(p.payment_name, '')) LIKE '%CASH%')";
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');

        $result = [
            'summary' => [
                'total_cash_transaction' => 0,
                'total_expense_cash' => 0,
                'net_cash_flow' => 0,
                'expense_rows' => 0,
                'cash_beginning' => 0,
                'cash_beginning_adjustment' => 0,
                'cash_taken' => 0,
                'cash_put' => 0,
                'calculated_cash_end' => 0,
                'last_cash_end' => 0,
                'last_cash_end_date' => null,
                'cash_difference' => 0,
            ],
            'daily' => [],
            'details' => [],
        ];

        $summarySql = "SELECT
                    COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END), 0) AS total_cash_transaction,
                    COALESCE(SUM(CASE WHEN cat.type = 'EXPENSE' AND cfd.header_id <> 0 THEN cfd.amount ELSE 0 END), 0) AS total_expense_cash,
                    COUNT(CASE WHEN cat.type = 'EXPENSE' AND cfd.header_id <> 0 THEN 1 END) AS expense_rows
                FROM $cashFlowTable cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND $cashPaymentCondition
                  AND $activeCashFlow
                  AND (cfd.category_id = 1 OR cat.type = 'EXPENSE')";
        $summaryRes = $this->conn->query($summarySql);
        if ($summaryRes && $summaryRes->num_rows > 0) {
            $summary = $summaryRes->fetch_assoc();
            $result['summary']['total_cash_transaction'] = floatval($summary['total_cash_transaction'] ?? 0);
            $result['summary']['total_expense_cash'] = floatval($summary['total_expense_cash'] ?? 0);
            $result['summary']['expense_rows'] = intval($summary['expense_rows'] ?? 0);
        }

        $cashHeaderSql = "SELECT
                    COALESCE((SELECT cash_beginning FROM cash_flow_header WHERE outlet_id = $outletId AND cash_date LIKE '$dateLike' ORDER BY cash_date ASC, header_id ASC LIMIT 1), 0) AS cash_beginning,
                    COALESCE((SELECT cash_end FROM cash_flow_header WHERE outlet_id = $outletId AND cash_date LIKE '$dateLike' ORDER BY cash_date DESC, header_id DESC LIMIT 1), 0) AS last_cash_end,
                    (SELECT cash_date FROM cash_flow_header WHERE outlet_id = $outletId AND cash_date LIKE '$dateLike' ORDER BY cash_date DESC, header_id DESC LIMIT 1) AS last_cash_end_date,
                    COALESCE(SUM(cc.cash_taken), 0) AS cash_taken,
                    COALESCE(SUM(cc.cash_put), 0) AS cash_put
                FROM cash_flow_header cfh
                LEFT JOIN cash_count cc ON cc.header_id = cfh.header_id
                WHERE cfh.outlet_id = $outletId
                  AND cfh.cash_date LIKE '$dateLike'";
        $cashHeaderRes = $this->conn->query($cashHeaderSql);
        if ($cashHeaderRes && $cashHeaderRes->num_rows > 0) {
            $cashHeader = $cashHeaderRes->fetch_assoc();
            $result['summary']['cash_beginning'] = floatval($cashHeader['cash_beginning'] ?? 0);
            $result['summary']['cash_taken'] = floatval($cashHeader['cash_taken'] ?? 0);
            $result['summary']['cash_put'] = floatval($cashHeader['cash_put'] ?? 0);
            $result['summary']['last_cash_end'] = floatval($cashHeader['last_cash_end'] ?? 0);
            $result['summary']['last_cash_end_date'] = $cashHeader['last_cash_end_date'] ?? null;
        }

        $dailySql = "SELECT
                    cfd.cash_date,
                    COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END), 0) AS total_cash_transaction,
                    COALESCE(SUM(CASE WHEN cat.type = 'EXPENSE' AND cfd.header_id <> 0 THEN cfd.amount ELSE 0 END), 0) AS total_expense_cash,
                    COUNT(CASE WHEN cat.type = 'EXPENSE' AND cfd.header_id <> 0 THEN 1 END) AS expense_rows
                FROM $cashFlowTable cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND $cashPaymentCondition
                  AND $activeCashFlow
                  AND (cfd.category_id = 1 OR cat.type = 'EXPENSE')
                GROUP BY cfd.cash_date
                ORDER BY cfd.cash_date ASC";
        $dailyRes = $this->conn->query($dailySql);
        $dailyByDate = [];
        if ($dailyRes && $dailyRes->num_rows > 0) {
            while ($row = $dailyRes->fetch_assoc()) {
                $cashTransaction = floatval($row['total_cash_transaction'] ?? 0);
                $expenseCash = floatval($row['total_expense_cash'] ?? 0);
                $dailyByDate[$row['cash_date']] = [
                    'cash_date' => $row['cash_date'],
                    'total_cash_transaction' => $cashTransaction,
                    'total_expense_cash' => $expenseCash,
                    'cash_taken' => 0,
                    'cash_taken_by' => '',
                    'cash_put' => 0,
                    'cash_put_by' => '',
                    'net_cash_flow' => $cashTransaction - $expenseCash,
                    'expense_rows' => intval($row['expense_rows'] ?? 0),
                ];
            }
        }

        $cashMovementSql = "SELECT
                    cfh.cash_date,
                    MAX(cfh.cash_beginning) AS cash_beginning_actual,
                    MAX(cfh.cash_end) AS cash_end_actual,
                    COALESCE(SUM(cc.cash_taken), 0) AS cash_taken,
                    GROUP_CONCAT(NULLIF(cc.taken_by, '') SEPARATOR ', ') AS cash_taken_by,
                    COALESCE(SUM(cc.cash_put), 0) AS cash_put,
                    GROUP_CONCAT(NULLIF(cc.put_by, '') SEPARATOR ', ') AS cash_put_by
                FROM cash_flow_header cfh
                LEFT JOIN cash_count cc ON cc.header_id = cfh.header_id
                WHERE cfh.outlet_id = $outletId
                  AND cfh.cash_date LIKE '$dateLike'
                GROUP BY cfh.cash_date
                ORDER BY cfh.cash_date ASC";
        $cashMovementRes = $this->conn->query($cashMovementSql);
        if ($cashMovementRes && $cashMovementRes->num_rows > 0) {
            while ($row = $cashMovementRes->fetch_assoc()) {
                $cashDate = $row['cash_date'];
                if (!isset($dailyByDate[$cashDate])) {
                    $dailyByDate[$cashDate] = [
                        'cash_date' => $cashDate,
                        'total_cash_transaction' => 0,
                        'total_expense_cash' => 0,
                        'cash_taken' => 0,
                        'cash_taken_by' => '',
                        'cash_put' => 0,
                        'cash_put_by' => '',
                        'cash_beginning_actual' => 0,
                        'cash_end_actual' => 0,
                        'cash_beginning_adjustment' => 0,
                        'net_cash_flow' => 0,
                        'expense_rows' => 0,
                    ];
                }
                $dailyByDate[$cashDate]['cash_beginning_actual'] = floatval($row['cash_beginning_actual'] ?? 0);
                $dailyByDate[$cashDate]['cash_end_actual'] = floatval($row['cash_end_actual'] ?? 0);
                $dailyByDate[$cashDate]['cash_taken'] = floatval($row['cash_taken'] ?? 0);
                $dailyByDate[$cashDate]['cash_taken_by'] = $row['cash_taken_by'] ?? '';
                $dailyByDate[$cashDate]['cash_put'] = floatval($row['cash_put'] ?? 0);
                $dailyByDate[$cashDate]['cash_put_by'] = $row['cash_put_by'] ?? '';
                $dailyByDate[$cashDate]['net_cash_flow'] =
                    floatval($dailyByDate[$cashDate]['total_cash_transaction'] ?? 0)
                    - floatval($dailyByDate[$cashDate]['total_expense_cash'] ?? 0)
                    - floatval($dailyByDate[$cashDate]['cash_taken'] ?? 0)
                    + floatval($dailyByDate[$cashDate]['cash_put'] ?? 0);
            }
        }
        ksort($dailyByDate);
        $runningCashBalance = $result['summary']['cash_beginning'];
        $isFirstCashDate = true;
        foreach ($dailyByDate as $cashDate => $row) {
            $cashBeginningActual = floatval($row['cash_beginning_actual'] ?? 0);
            $cashBeginningAdjustment = 0;
            if ($isFirstCashDate) {
                $cashBeginningActual = $cashBeginningActual > 0 ? $cashBeginningActual : $runningCashBalance;
                $isFirstCashDate = false;
            } elseif ($cashBeginningActual > 0) {
                $cashBeginningAdjustment = $cashBeginningActual - $runningCashBalance;
                $runningCashBalance += $cashBeginningAdjustment;
            }
            $runningCashBalance += floatval($row['net_cash_flow'] ?? 0);
            $dailyByDate[$cashDate]['cash_beginning'] = $cashBeginningActual;
            $dailyByDate[$cashDate]['cash_beginning_adjustment'] = $cashBeginningAdjustment;
            $dailyByDate[$cashDate]['cash_end_actual'] = floatval($row['cash_end_actual'] ?? 0);
            $dailyByDate[$cashDate]['running_cash_balance'] = $runningCashBalance;
            $dailyByDate[$cashDate]['detail_loaded'] = 0;
            $dailyByDate[$cashDate]['detail_loading'] = 0;
            $dailyByDate[$cashDate]['details'] = [];
            $result['summary']['cash_beginning_adjustment'] += $cashBeginningAdjustment;
        }
        $result['daily'] = array_values($dailyByDate);
        $result['summary']['net_cash_flow'] =
            $result['summary']['total_cash_transaction']
            - $result['summary']['total_expense_cash']
            - $result['summary']['cash_taken']
            + $result['summary']['cash_put'];
        $result['summary']['calculated_cash_end'] =
            $result['summary']['cash_beginning']
            + $result['summary']['cash_beginning_adjustment']
            + $result['summary']['net_cash_flow'];
        $result['summary']['cash_difference'] =
            $result['summary']['last_cash_end'] - $result['summary']['calculated_cash_end'];

        return $result;
    }

    function getPettyCashFlowDetails($outlet, $date, $cashDate = '', $mode = 'original')
    {
        $this->ensureCashFlowReportExcludeColumn();
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $cashDateEsc = $this->esc($cashDate);
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $cashPaymentCondition = "(cfd.payment_id = 1 OR UPPER(COALESCE(p.payment_name, '')) LIKE '%CASH%')";
        $dateFilter = $cashDateEsc !== ''
            ? "cfd.cash_date = '$cashDateEsc'"
            : "cfd.cash_date LIKE '$dateLike'";
        $details = [];
        $detailSql = "SELECT
                    cfd.cash_id,
                    cfd.cash_date,
                    cfd.ref_no,
                    cfd.category_id,
                    cfd.payment_id,
                    cat.category_name,
                    cfd.amount,
                    cfd.remarks,
                    cfd.exclude_from_cashflow_profit
                FROM $cashFlowTable cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND $dateFilter
                  AND $cashPaymentCondition
                  AND cat.type = 'EXPENSE'
                  AND cfd.header_id <> 0
                ORDER BY cfd.cash_date ASC, cfd.cash_id ASC";
        $detailRes = $this->conn->query($detailSql);
        if ($detailRes && $detailRes->num_rows > 0) {
            while ($row = $detailRes->fetch_assoc()) {
                $details[] = $row;
            }
        }

        return $details;
    }

    function getCommissionFeeDetailData($outlet, $date)
    {
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $result = [
            'summary' => [
                'total_fee' => 0,
                'total_rows' => 0,
            ],
            'by_category' => [],
            'daily' => [],
            'details' => [],
        ];

        $summarySql = "SELECT COALESCE(SUM(cfd.amount), 0) AS total_fee, COUNT(*) AS total_rows
                FROM cash_flow_daily cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND COALESCE(cat.is_fee, 0) = 1";
        $summaryRes = $this->conn->query($summarySql);
        if ($summaryRes && $summaryRes->num_rows > 0) {
            $summary = $summaryRes->fetch_assoc();
            $result['summary']['total_fee'] = floatval($summary['total_fee'] ?? 0);
            $result['summary']['total_rows'] = intval($summary['total_rows'] ?? 0);
        }

        $categorySql = "SELECT cat.category_name, COALESCE(p.payment_name, '-') AS payment_name, COALESCE(SUM(cfd.amount), 0) AS amount, COUNT(*) AS total_rows
                FROM cash_flow_daily cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND COALESCE(cat.is_fee, 0) = 1
                GROUP BY cat.category_name, p.payment_name
                ORDER BY cat.category_name ASC, p.payment_name ASC";
        $categoryRes = $this->conn->query($categorySql);
        if ($categoryRes && $categoryRes->num_rows > 0) {
            while ($row = $categoryRes->fetch_assoc()) {
                $result['by_category'][] = $row;
            }
        }

        $dailySql = "SELECT cfd.cash_date, COALESCE(SUM(cfd.amount), 0) AS amount, COUNT(*) AS total_rows
                FROM cash_flow_daily cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND COALESCE(cat.is_fee, 0) = 1
                GROUP BY cfd.cash_date
                ORDER BY cfd.cash_date ASC";
        $dailyRes = $this->conn->query($dailySql);
        if ($dailyRes && $dailyRes->num_rows > 0) {
            while ($row = $dailyRes->fetch_assoc()) {
                $result['daily'][] = $row;
            }
        }

        $detailSql = "SELECT cfd.cash_date, cfd.ref_no, cat.category_name, COALESCE(p.payment_name, '-') AS payment_name, cfd.amount, cfd.remarks
                FROM cash_flow_daily cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND COALESCE(cat.is_fee, 0) = 1
                ORDER BY cfd.cash_date ASC, cat.category_name ASC, cfd.cash_id ASC";
        $detailRes = $this->conn->query($detailSql);
        if ($detailRes && $detailRes->num_rows > 0) {
            while ($row = $detailRes->fetch_assoc()) {
                $result['details'][] = $row;
            }
        }

        return $result;
    }

    function getSalesTransactionData($outlet, $dateStart, $dateEnd, $offset, $limit)
    {
        $outletId = $this->toInt($outlet);
        $dateStartEsc = $this->esc($dateStart);
        $dateEndEsc = $this->esc($dateEnd);
        $offsetInt = max(0, $this->toInt($offset));
        $limitInt = max(1, min(100, $this->toInt($limit)));
        $query = "SELECT
                    cfd.cash_id,
                    cfd.header_id,
                    cfd.cash_date,
                    cfd.outlet_id,
                    cfd.category_id,
                    cfd.payment_id,
                    cfd.ref_no,
                    COALESCE(cfd.sub_amount, 0) AS sub_amount,
                    CASE
                        WHEN cfd.category_id = 1 THEN GREATEST(
                            COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0) - COALESCE(cfd.amount, 0),
                            0
                        )
                        ELSE 0
                    END AS discount,
                    COALESCE(cfd.tax, 0) AS tax,
                    COALESCE(cfd.service_charge, 0) AS service_charge,
                    COALESCE(cfd.amount, 0) AS amount,
                    cfd.remarks,
                    cfd.unpaid,
                    cfd.created_by,
                    cfd.created_date,
                    cfd.last_modified_by,
                    cfd.last_modified_date,
                    cat.category_name,
                    cat.type,
                    cat.is_fee,
                    COALESCE(p.payment_name, '-') AS payment_name
                FROM cash_flow_daily cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND (cfd.category_id = 1 OR UPPER(TRIM(c.category_name)) = 'OMZET')
                  AND cfd.cash_date >= '$dateStartEsc'
                  AND cfd.cash_date <= '$dateEndEsc'
                ORDER BY cfd.cash_date ASC, cfd.cash_id ASC
                LIMIT $offsetInt, $limitInt";
        return $this->conn->query($query);
    }

    function getSalesTransactionCount($outlet, $dateStart, $dateEnd)
    {
        $outletId = $this->toInt($outlet);
        $dateStartEsc = $this->esc($dateStart);
        $dateEndEsc = $this->esc($dateEnd);
        $query = "SELECT COUNT(*) AS total
                FROM cash_flow_daily
                WHERE outlet_id = $outletId
                  AND category_id = 1
                  AND cash_date >= '$dateStartEsc'
                  AND cash_date <= '$dateEndEsc'";
        return $this->conn->query($query);
    }


    function getFirstInvestment($outlet, $date)
    {
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $query = "SELECT (a.income - b.expense) as amount from
(select coalesce(sum(amount),0) as income from cash_flow_daily cfd
    left join category c on c.category_id = cfd.category_id
    where c.type = 'INCOME' and cfd.outlet_id = $outletId and cfd.cash_date like '$dateLike') a,
    (select coalesce(sum(amount),0) as expense from cash_flow_daily cfd
    left join category c on c.category_id = cfd.category_id
     where c.type = 'EXPENSE' and cfd.outlet_id = $outletId and cfd.cash_date like '$dateLike') b";
        $res = $this->conn->query($query);
        return $res;
    }

    function getFirstInvestment2($outlet, $date, $date2)
    {
        $outletId = $this->toInt($outlet);
        $dateLike1 = $this->esc($date) . "%";
        $dateLike2 = $this->esc($date2) . "%";
        $query = "SELECT ((a.income - b.expense) + (c.income -d.expense)) as amount from
(select sum(amount) as income from cash_flow_daily cfd
    left join category c on c.category_id = cfd.category_id
    where c.type = 'INCOME' and cfd.outlet_id = $outletId and cfd.cash_date like '$dateLike1') a,
    (select sum(amount) as expense from cash_flow_daily cfd
    left join category c on c.category_id = cfd.category_id
     where c.type = 'EXPENSE' and cfd.outlet_id = $outletId and cfd.cash_date like '$dateLike1') b,
     (select coalesce(sum(amount),0) as income from cash_flow_daily cfd
    left join category c on c.category_id = cfd.category_id
    where c.type = 'INCOME' and cfd.outlet_id = $outletId and cfd.cash_date like '$dateLike2') c,
    (select coalesce(sum(amount),0) as expense from cash_flow_daily cfd
    left join category c on c.category_id = cfd.category_id
     where c.type = 'EXPENSE' and cfd.outlet_id = $outletId and cfd.cash_date like '$dateLike2') d";
        $res = $this->conn->query($query);
        return $res;
    }

    function getSummaryData($outlet, $date, $type, $mode = 'original')
    {
        $this->ensureCashFlowReportExcludeColumn();
        $this->ensureCategoryProfitColumn();
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $typeEsc = $this->esc($type);
        $profitWhere = ($typeEsc === 'EXPENSE') ? " and COALESCE(c.include_in_profit, 1) = 1" : "";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');
        $query = "SELECT cfd.category_id, c.category_name, c.is_fee, c.include_in_profit, sum(cfd.amount) as amount, sum(cfd.tax) as tax, sum(cfd.sub_amount) as sub_amount,
        sum(CASE WHEN COALESCE(cfd.sub_amount, 0) > 0 THEN COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0) ELSE COALESCE(cfd.amount, 0) END) as gross_amount,
        sum(CASE WHEN c.type = 'INCOME' THEN GREATEST(COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0) - COALESCE(cfd.amount, 0), 0) ELSE 0 END) as discount,
        sum(cfd.service_charge) as
            service_charge FROM $cashFlowTable cfd, category c where cfd.category_id = c.category_id
            and cfd.outlet_id = $outletId and cfd.cash_date like '$dateLike'
             and $activeCashFlow
             and c.type = '$typeEsc' and cfd.category_id <> 8 $profitWhere group by cfd.category_id, c.category_name, c.is_fee, c.include_in_profit
             order by c.category_name asc";
        $res = $this->conn->query($query);
        return $res;
    }

    function getSummarySalesChannels($outlet, $date, $mode = 'original')
    {
        $this->ensureCashFlowReportExcludeColumn();
        $outletId = $this->toInt($outlet);
        $dateLike = $this->esc($date) . "%";
        $cashFlowTable = $this->cashFlowSourceTable($mode, $outletId, $date);
        $activeCashFlow = $this->reportModeCashFlowCondition($mode, 'cfd');
        $query = "SELECT
                    MIN(cfd.category_id) AS category_id,
                    c.type,
                    cfd.payment_id,
                    COALESCE(p.payment_name, '') AS payment_name,
                    SUM(cfd.amount) AS amount,
                    SUM(cfd.tax) AS tax,
                    SUM(cfd.sub_amount) AS sub_amount,
                    SUM(CASE WHEN COALESCE(cfd.sub_amount, 0) > 0 THEN COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0) ELSE COALESCE(cfd.amount, 0) END) AS gross_amount,
                    SUM(CASE WHEN cfd.category_id = 1 THEN GREATEST(COALESCE(cfd.sub_amount, 0) + COALESCE(cfd.tax, 0) + COALESCE(cfd.service_charge, 0) - COALESCE(cfd.amount, 0), 0) ELSE 0 END) AS discount,
                    SUM(cfd.service_charge) AS service_charge
                FROM $cashFlowTable cfd
                JOIN category c ON c.category_id = cfd.category_id
                LEFT JOIN payment p ON p.payment_id = cfd.payment_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date LIKE '$dateLike'
                  AND (cfd.category_id = 1 OR UPPER(TRIM(c.category_name)) = 'OMZET')
                  AND c.type = 'INCOME'
                  AND $activeCashFlow
                GROUP BY cfd.payment_id, p.payment_name, c.type
                ORDER BY cfd.payment_id";
        return $this->conn->query($query);
    }

    function getDailyIncome($date, $access)
    {
        $query = "SELECT cfd.outlet_id, o.name, c.category_name, sum(cfd.amount) as amount, cfd.payment_id,
              p.payment_name, c.type FROM cash_flow_daily cfd, category c, payment p, outlet o
              where cfd.category_id = c.category_id and p.payment_id = cfd.payment_id and o.id = cfd.outlet_id
              and cfd.cash_date like '" . $date . "' and ((c.type = 'INCOME' and cfd.category_id <> 8 and c.payment_id = 1) or
              (c.type = 'EXPENSE' and (cfd.category_id = 6 OR cfd.category_id = 25) )) and p.voucher is false ";
        if ($access != "all") {
            $query .= " and cfd.outlet_id = '" . $access . "' ";
        }
        $query .= "
              group by cfd.outlet_id, cfd.category_id, c.category_name, cfd.payment_id
              order by o.name asc, c.type desc";

        $res = $this->conn->query($query);
        return $res;
    }

    function getWeeklyIncome($beginDate, $endDate, $access)
    {
        $query = "SELECT X.OUTLET_ID, X.NAME, X.INCOME, X.EXPENSE, X.TOTAL,
                  (SELECT MAX(BONUS) FROM bonus_scheme WHERE outlet_id = X.OUTLET_ID AND TARGET < X. TOTAL) AS BONUS
                  FROM(SELECT A.OUTLET_ID, A.NAME,
                  A.AMOUNT AS INCOME, B.AMOUNT AS EXPENSE,
                  (A.AMOUNT - B.AMOUNT) AS TOTAL
                  FROM (SELECT cfd.outlet_id, o.name, sum(cfd.amount) as amount, c.type
                        FROM cash_flow_daily cfd, category c, payment p, outlet o
                        where cfd.category_id = c.category_id and p.payment_id = cfd.payment_id and o.id = cfd.outlet_id
                        and cfd.cash_date >= '" . $beginDate . "' and cfd.cash_date <='" . $endDate . "' and c.payment_id = 1
                        and (c.type = 'INCOME' and cfd.category_id <> 8) and p.voucher is false
                        group by cfd.outlet_id) A,
                        (
                          SELECT O.ID as OUTLET_ID, O.NAME, COALESCE(CF.AMOUNT,0) AS AMOUNT
                          FROM outlet O
                          LEFT JOIN (
                              SELECT cfd.outlet_id, sum(cfd.amount) as amount,  c.type
                                FROM cash_flow_daily cfd, category c, payment p
                                where cfd.category_id = c.category_id and p.payment_id = cfd.payment_id
                                and cfd.cash_date >= '" . $beginDate . "'  and cfd.cash_date <='" . $endDate . "'  and
                                (c.type = 'EXPENSE' and (cfd.category_id = 6 OR cfd.category_id = 25) ) and p.voucher is false
                                group by cfd.outlet_id
                                ) CF ON CF.OUTLET_ID = O.ID ) B
                  WHERE A.OUTLET_ID = B.OUTLET_ID ";
        if ($access != "all") {
            $query .= " and A.outlet_id = '" . $access . "' ";
        }
        $query .= " ) X";


        $res = $this->conn->query($query);
        return $res;
    }

    function getRecap($outletId, $cashDate, $paymentId)
    {
        $query = " select cash_date_in,category_name_in, payment_id_in,ifnull(amount_in,0) as amount_in,payment_name_in,type_in,
                    category_name_exp,ifnull(amount_exp,0) as amount_exp,payment_id_exp,payment_name_exp,type_exp,
                    (ifnull(amount_in,0)-ifnull(amount_exp,0)) as amount_net
                 from
                      (SELECT  c.category_name as category_name_in, cfd.cash_date as cash_date_in, sum(cfd.amount) as amount_in, cfd.payment_id as payment_id_in,
                              p.payment_name payment_name_in, c.type as type_in
                            FROM cash_flow_daily cfd, category c, payment p, outlet o
                            where cfd.category_id = c.category_id and p.payment_id = cfd.payment_id and o.id = cfd.outlet_id
                              and cfd.cash_date like '" . $cashDate . "%' and (c.type = 'INCOME' and cfd.category_id <> 8 and c.payment_id = 1) and p.voucher is false
                              and cfd.outlet_id = '" . $outletId . "' and cfd.payment_id = " . $paymentId . "
                            group by cfd.outlet_id, cfd.category_id, c.category_name, cfd.payment_id, cfd.cash_date
                              ) as income left join
                      (SELECT  c.category_name as category_name_exp, cfd.cash_date as cash_date_exp, sum(cfd.amount) as amount_exp, cfd.payment_id payment_id_exp,
                              p.payment_name as payment_name_exp, c.type as type_exp FROM cash_flow_daily cfd, category c, payment p, outlet o
                              where cfd.category_id = c.category_id and p.payment_id = cfd.payment_id and o.id = cfd.outlet_id
                              and cfd.cash_date like '" . $cashDate . "%' and
                              (c.type = 'EXPENSE' and cfd.category_id IN (6, 25,30,31,32,33,34)) and p.voucher is false
                                and cfd.outlet_id = '" . $outletId . "' and cfd.payment_id = " . $paymentId . "
                              group by cfd.outlet_id, cfd.category_id, c.category_name, cfd.payment_id, cfd.cash_date)
                              as outcome on income.cash_date_in = outcome.cash_date_exp
                ";
        $res = $this->conn->query($query);
        return $res;
    }

    function getByCode($outletId, $code)
    {
        $query = "select * from cash_flow_daily where header_id = 0 and outlet_id = $outletId and ref_no = '" . $code . "'";
        $res = $this->conn->query($query);
        return $res;
    }

    function getBonusScheme($outletId)
    {
        $query = "SELECT * FROM rollrock_admin.bonus_scheme where outlet_id = $outletId";
        $res = $this->conn->query($query);
        return $res;
    }

    // Sales dashboard summary (Gross/Nett/Fee/PB1/SC) by day for a date range.
    // Uses cash_flow_daily:
    // - Gross omzet: SUM(amount) for category_id = 1
    // - PB1: SUM(tax) from category_id = 1 rows
    // - Service charge: SUM(service_charge) from category_id = 1 rows
    // - Fee: SUM(amount) where category.is_fee = true
    // Nett = Gross - PB1 - SC - Fee
    function getSalesDashboardRange($dateStart, $dateEnd, $access)
    {
        $startEsc = $this->esc($dateStart);
        $endEsc = $this->esc($dateEnd);

        $outletWhere = "";
        if ($access !== "all") {
            // access can be "1,2,3" or single id string
            $accessStr = trim((string)$access);
            if ($accessStr !== "") {
                $ids = array_filter(array_map('trim', explode(',', $accessStr)), function ($x) { return $x !== ''; });
                $ids = array_map('intval', $ids);
                if (count($ids) > 0) {
                    $outletWhere = " AND cfd.outlet_id IN (" . implode(',', $ids) . ")";
                }
            }
        }

        $query = "
            SELECT
                cfd.cash_date as cash_date,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END),0) as gross_omzet,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.tax ELSE 0 END),0) as pb1,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.service_charge ELSE 0 END),0) as service_charge,
                COALESCE(SUM(CASE WHEN c.is_fee is true THEN cfd.amount ELSE 0 END),0) as fee
            FROM cash_flow_daily cfd
            LEFT JOIN category c ON c.category_id = cfd.category_id
            WHERE cfd.cash_date >= '$startEsc'
              AND cfd.cash_date <= '$endEsc'
              $outletWhere
            GROUP BY cfd.cash_date
            ORDER BY cfd.cash_date ASC
        ";

        return $this->conn->query($query);
    }

    // Monthly aggregates for sales dashboard (gross/pb1/sc/fee) grouped by YYYY-MM over a date range.
    function getSalesDashboardMonthlyRange($dateStart, $dateEnd, $access)
    {
        $startEsc = $this->esc($dateStart);
        $endEsc = $this->esc($dateEnd);

        $outletWhere = "";
        if ($access !== "all") {
            $accessStr = trim((string)$access);
            if ($accessStr !== "") {
                $ids = array_filter(array_map('trim', explode(',', $accessStr)), function ($x) { return $x !== ''; });
                $ids = array_map('intval', $ids);
                if (count($ids) > 0) {
                    $outletWhere = " AND cfd.outlet_id IN (" . implode(',', $ids) . ")";
                }
            }
        }

        $query = "
            SELECT
                DATE_FORMAT(cfd.cash_date, '%Y-%m') as ym,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END),0) as gross_omzet,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.tax ELSE 0 END),0) as pb1,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.service_charge ELSE 0 END),0) as service_charge,
                COALESCE(SUM(CASE WHEN c.is_fee is true THEN cfd.amount ELSE 0 END),0) as fee
            FROM cash_flow_daily cfd
            LEFT JOIN category c ON c.category_id = cfd.category_id
            WHERE cfd.cash_date >= '$startEsc'
              AND cfd.cash_date <= '$endEsc'
              $outletWhere
            GROUP BY DATE_FORMAT(cfd.cash_date, '%Y-%m')
            ORDER BY ym ASC
        ";

        return $this->conn->query($query);
    }

    // Weekly aggregates for a month (Mon-Sun) using YEARWEEK mode 1.
    function getSalesDashboardWeeklyRange($dateStart, $dateEnd, $access)
    {
        $startEsc = $this->esc($dateStart);
        $endEsc = $this->esc($dateEnd);

        $outletWhere = "";
        if ($access !== "all") {
            $accessStr = trim((string)$access);
            if ($accessStr !== "") {
                $ids = array_filter(array_map('trim', explode(',', $accessStr)), function ($x) { return $x !== ''; });
                $ids = array_map('intval', $ids);
                if (count($ids) > 0) {
                    $outletWhere = " AND cfd.outlet_id IN (" . implode(',', $ids) . ")";
                }
            }
        }

        $query = "
            SELECT
                YEARWEEK(cfd.cash_date, 1) as yw,
                MIN(cfd.cash_date) as min_date,
                MAX(cfd.cash_date) as max_date,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END),0) as gross_omzet,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.tax ELSE 0 END),0) as pb1,
                COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.service_charge ELSE 0 END),0) as service_charge,
                COALESCE(SUM(CASE WHEN c.is_fee is true THEN cfd.amount ELSE 0 END),0) as fee
            FROM cash_flow_daily cfd
            LEFT JOIN category c ON c.category_id = cfd.category_id
            WHERE cfd.cash_date >= '$startEsc'
              AND cfd.cash_date <= '$endEsc'
              $outletWhere
            GROUP BY YEARWEEK(cfd.cash_date, 1)
            ORDER BY yw ASC
        ";

        return $this->conn->query($query);
    }

    private function buildAccessWhere($access, $field = 'o.id')
    {
        if ($access === "all") return "";
        $accessStr = trim((string)$access);
        if ($accessStr === '') return "";
        $ids = array_filter(array_map('trim', explode(',', $accessStr)), function ($x) {
            return $x !== '';
        });
        $ids = array_map('intval', $ids);
        if (count($ids) === 0) return "";
        return " AND $field IN (" . implode(',', $ids) . ")";
    }

    private function fetchAllAssoc($query)
    {
        $rows = [];
        $res = $this->conn->query($query);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    private function fetchAssocOrDefault($query, $default = [])
    {
        $res = $this->conn->query($query);
        if ($res && $res->num_rows > 0) {
            return $res->fetch_assoc();
        }
        return $default;
    }

    private function addExpenseAlert(&$alerts, $severity, $code, $title, $message, $meta = [])
    {
        $alerts[] = [
            'severity' => $severity,
            'code' => $code,
            'title' => $title,
            'message' => $message,
            'meta' => $meta,
        ];
    }

    private function expenseAlertWeight($severity)
    {
        if ($severity === 'high') return 25;
        if ($severity === 'medium') return 15;
        return 8;
    }

    private function expenseRiskLabel($score)
    {
        if ($score >= 70) return 'High Risk';
        if ($score >= 35) return 'Medium Risk';
        return 'Low Risk';
    }

    function getExpenseAlertAnalysis($month, $access)
    {
        $month = trim((string)$month);
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            return ['success' => 0, 'error' => 'INVALID_MONTH', 'message' => 'Format bulan harus YYYY-MM'];
        }

        $monthStart = $month . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $historyStart = date('Y-m-01', strtotime($monthStart . ' -3 months'));
        $historyEnd = date('Y-m-d', strtotime($monthStart . ' -1 day'));

        $accessWhere = $this->buildAccessWhere($access, 'o.id');
        $outlets = $this->fetchAllAssoc("
            SELECT o.id, o.name, o.sync_id
            FROM outlet o
            WHERE 1=1 $accessWhere
            ORDER BY o.name ASC
        ");

        $outletResults = [];
        $global = [
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'outlets' => 0,
            'risk_score_total' => 0,
        ];

        foreach ($outlets as $outlet) {
            $outletId = intval($outlet['id'] ?? 0);
            if ($outletId <= 0) continue;

            $summary = $this->fetchAssocOrDefault("
                SELECT
                    COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END),0) as gross_omzet,
                    COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.tax ELSE 0 END),0) as pb1,
                    COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.service_charge ELSE 0 END),0) as service_charge,
                    COALESCE(SUM(CASE WHEN c.is_fee = 1 THEN cfd.amount ELSE 0 END),0) as fee_total,
                    COALESCE(SUM(CASE WHEN c.type = 'EXPENSE' AND (c.is_fee = 0 OR c.is_fee IS NULL) THEN cfd.amount ELSE 0 END),0) as expense_total,
                    COALESCE(SUM(CASE WHEN UPPER(c.category_name) = 'BAHAN BAKU' THEN cfd.amount ELSE 0 END),0) as bahan_baku_total
                FROM cash_flow_daily cfd
                LEFT JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date >= '$monthStart'
                  AND cfd.cash_date <= '$monthEnd'
            ", [
                'gross_omzet' => 0,
                'pb1' => 0,
                'service_charge' => 0,
                'fee_total' => 0,
                'expense_total' => 0,
                'bahan_baku_total' => 0,
            ]);

            $gross = floatval($summary['gross_omzet'] ?? 0);
            $pb1 = floatval($summary['pb1'] ?? 0);
            $sc = floatval($summary['service_charge'] ?? 0);
            $fee = floatval($summary['fee_total'] ?? 0);
            $expenseTotal = floatval($summary['expense_total'] ?? 0);
            $bahanBakuTotal = floatval($summary['bahan_baku_total'] ?? 0);
            $nett = $gross - $pb1 - $sc - $fee;
            $bahanPct = ($nett > 0) ? (($bahanBakuTotal / $nett) * 100) : 0;

            $historyMonthly = $this->fetchAllAssoc("
                SELECT
                    DATE_FORMAT(cfd.cash_date, '%Y-%m') as ym,
                    COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.amount ELSE 0 END),0) as gross_omzet,
                    COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.tax ELSE 0 END),0) as pb1,
                    COALESCE(SUM(CASE WHEN cfd.category_id = 1 THEN cfd.service_charge ELSE 0 END),0) as service_charge,
                    COALESCE(SUM(CASE WHEN c.is_fee = 1 THEN cfd.amount ELSE 0 END),0) as fee_total,
                    COALESCE(SUM(CASE WHEN c.type = 'EXPENSE' AND (c.is_fee = 0 OR c.is_fee IS NULL) THEN cfd.amount ELSE 0 END),0) as expense_total,
                    COALESCE(SUM(CASE WHEN UPPER(c.category_name) = 'BAHAN BAKU' THEN cfd.amount ELSE 0 END),0) as bahan_baku_total
                FROM cash_flow_daily cfd
                LEFT JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date >= '$historyStart'
                  AND cfd.cash_date <= '$historyEnd'
                GROUP BY DATE_FORMAT(cfd.cash_date, '%Y-%m')
                ORDER BY ym ASC
            ");

            $histExpenseAvg = 0;
            $histBahanPctAvg = 0;
            $histMonths = count($historyMonthly);
            if ($histMonths > 0) {
                $sumExpense = 0;
                $sumBahanPct = 0;
                foreach ($historyMonthly as $hm) {
                    $hg = floatval($hm['gross_omzet'] ?? 0);
                    $hp = floatval($hm['pb1'] ?? 0);
                    $hs = floatval($hm['service_charge'] ?? 0);
                    $hf = floatval($hm['fee_total'] ?? 0);
                    $hn = $hg - $hp - $hs - $hf;
                    $hb = floatval($hm['bahan_baku_total'] ?? 0);
                    $sumExpense += floatval($hm['expense_total'] ?? 0);
                    $sumBahanPct += ($hn > 0 ? (($hb / $hn) * 100) : 0);
                }
                $histExpenseAvg = $sumExpense / $histMonths;
                $histBahanPctAvg = $sumBahanPct / $histMonths;
            }

            $alerts = [];

            if ($nett > 0 && $bahanBakuTotal > 0) {
                if ($bahanPct >= max(45, $histBahanPctAvg + 10)) {
                    $this->addExpenseAlert(
                        $alerts,
                        'high',
                        'BAHAN_BAKU_RATIO_HIGH',
                        'Bahan baku terlalu besar dibanding nett omzet',
                        'Porsi bahan baku bulan ini ' . number_format($bahanPct, 1) . '% dari nett omzet, lebih tinggi dari pola historis outlet ini.',
                        [
                            'bahan_baku_total' => $bahanBakuTotal,
                            'nett_omzet' => $nett,
                            'ratio_pct' => $bahanPct,
                            'historical_ratio_pct' => $histBahanPctAvg,
                        ]
                    );
                } else if ($bahanPct >= max(35, $histBahanPctAvg + 5)) {
                    $this->addExpenseAlert(
                        $alerts,
                        'medium',
                        'BAHAN_BAKU_RATIO_UP',
                        'Persentase bahan baku naik',
                        'Porsi bahan baku bulan ini ' . number_format($bahanPct, 1) . '% dari nett omzet dan mulai di atas kebiasaan outlet.',
                        [
                            'bahan_baku_total' => $bahanBakuTotal,
                            'nett_omzet' => $nett,
                            'ratio_pct' => $bahanPct,
                            'historical_ratio_pct' => $histBahanPctAvg,
                        ]
                    );
                }
            }

            if ($histExpenseAvg > 0 && $expenseTotal > ($histExpenseAvg * 1.5) && ($expenseTotal - $histExpenseAvg) > 1000000) {
                $this->addExpenseAlert(
                    $alerts,
                    'medium',
                    'TOTAL_EXPENSE_SPIKE',
                    'Total pengeluaran outlet naik signifikan',
                    'Total pengeluaran non-fee bulan ini lebih besar dari rata-rata 3 bulan sebelumnya.',
                    [
                        'expense_total' => $expenseTotal,
                        'historical_avg' => $histExpenseAvg,
                    ]
                );
            }

            $currentCategories = $this->fetchAllAssoc("
                SELECT
                    c.category_id,
                    c.category_name,
                    COUNT(*) as txn_count,
                    COALESCE(SUM(cfd.amount),0) as amount_total,
                    COALESCE(MAX(cfd.amount),0) as max_amount
                FROM cash_flow_daily cfd
                JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date >= '$monthStart'
                  AND cfd.cash_date <= '$monthEnd'
                  AND c.type = 'EXPENSE'
                  AND (c.is_fee = 0 OR c.is_fee IS NULL)
                GROUP BY c.category_id, c.category_name
                ORDER BY amount_total DESC
            ");

            $histCategoryRows = $this->fetchAllAssoc("
                SELECT
                    c.category_id,
                    DATE_FORMAT(cfd.cash_date, '%Y-%m') as ym,
                    COALESCE(SUM(cfd.amount),0) as amount_total,
                    COUNT(*) as txn_count,
                    COALESCE(AVG(cfd.amount),0) as avg_txn
                FROM cash_flow_daily cfd
                JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date >= '$historyStart'
                  AND cfd.cash_date <= '$historyEnd'
                  AND c.type = 'EXPENSE'
                  AND (c.is_fee = 0 OR c.is_fee IS NULL)
                GROUP BY c.category_id, DATE_FORMAT(cfd.cash_date, '%Y-%m')
            ");

            $histCategoryAgg = [];
            foreach ($histCategoryRows as $row) {
                $cid = intval($row['category_id'] ?? 0);
                if (!isset($histCategoryAgg[$cid])) {
                    $histCategoryAgg[$cid] = ['months' => 0, 'amount_sum' => 0.0, 'count_sum' => 0.0, 'avg_txn_sum' => 0.0];
                }
                $histCategoryAgg[$cid]['months'] += 1;
                $histCategoryAgg[$cid]['amount_sum'] += floatval($row['amount_total'] ?? 0);
                $histCategoryAgg[$cid]['count_sum'] += floatval($row['txn_count'] ?? 0);
                $histCategoryAgg[$cid]['avg_txn_sum'] += floatval($row['avg_txn'] ?? 0);
            }

            foreach ($currentCategories as $cat) {
                $cid = intval($cat['category_id'] ?? 0);
                $catName = trim((string)($cat['category_name'] ?? ''));
                $currentAmount = floatval($cat['amount_total'] ?? 0);
                $currentCount = intval($cat['txn_count'] ?? 0);
                $currentMax = floatval($cat['max_amount'] ?? 0);
                $agg = $histCategoryAgg[$cid] ?? ['months' => 0, 'amount_sum' => 0, 'count_sum' => 0, 'avg_txn_sum' => 0];
                $histAvgAmount = ($agg['months'] > 0) ? ($agg['amount_sum'] / $agg['months']) : 0;
                $histAvgCount = ($agg['months'] > 0) ? ($agg['count_sum'] / $agg['months']) : 0;
                $histAvgTxn = ($agg['months'] > 0) ? ($agg['avg_txn_sum'] / $agg['months']) : 0;

                if ($histAvgAmount > 0 && $currentAmount > ($histAvgAmount * 1.8) && ($currentAmount - $histAvgAmount) > 500000) {
                    $sev = ($currentAmount > ($histAvgAmount * 2.5)) ? 'high' : 'medium';
                    $this->addExpenseAlert(
                        $alerts,
                        $sev,
                        'CATEGORY_SPIKE_' . $cid,
                        'Pengeluaran kategori ' . $catName . ' melonjak',
                        'Nilai kategori ini bulan berjalan jauh di atas rata-rata historis outlet yang sama.',
                        [
                            'category_name' => $catName,
                            'current_amount' => $currentAmount,
                            'historical_avg_amount' => $histAvgAmount,
                            'current_txn_count' => $currentCount,
                            'historical_avg_count' => $histAvgCount,
                            'current_max_amount' => $currentMax,
                            'historical_avg_txn' => $histAvgTxn,
                        ]
                    );
                }
            }

            $duplicateRows = $this->fetchAllAssoc("
                SELECT
                    cfd.cash_date,
                    c.category_name,
                    cfd.amount,
                    COUNT(*) as dup_count,
                    GROUP_CONCAT(COALESCE(NULLIF(cfd.ref_no,''), '-')) as refs
                FROM cash_flow_daily cfd
                JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date >= '$monthStart'
                  AND cfd.cash_date <= '$monthEnd'
                  AND c.type = 'EXPENSE'
                  AND (c.is_fee = 0 OR c.is_fee IS NULL)
                GROUP BY cfd.cash_date, c.category_id, cfd.amount
                HAVING COUNT(*) >= 2
                ORDER BY dup_count DESC, cfd.amount DESC
                LIMIT 5
            ");
            foreach ($duplicateRows as $dup) {
                $this->addExpenseAlert(
                    $alerts,
                    'medium',
                    'DUPLICATE_EXPENSE',
                    'Ada pengeluaran ganda dengan nilai sama',
                    'Ditemukan transaksi expense dengan tanggal, kategori, dan nominal yang sama lebih dari sekali.',
                    [
                        'cash_date' => $dup['cash_date'] ?? '',
                        'category_name' => $dup['category_name'] ?? '',
                        'amount' => floatval($dup['amount'] ?? 0),
                        'duplicate_count' => intval($dup['dup_count'] ?? 0),
                        'refs' => $dup['refs'] ?? '',
                    ]
                );
            }

            $gasAquaCurrent = $this->fetchAssocOrDefault("
                SELECT
                    COUNT(*) as txn_count,
                    COALESCE(SUM(cfd.amount),0) as amount_total
                FROM cash_flow_daily cfd
                JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date >= '$monthStart'
                  AND cfd.cash_date <= '$monthEnd'
                  AND c.type = 'EXPENSE'
                  AND (
                    UPPER(c.category_name) LIKE '%GAS%'
                    OR UPPER(cfd.ref_no) LIKE '%GAS%'
                    OR UPPER(cfd.remarks) LIKE '%GAS%'
                    OR UPPER(c.category_name) LIKE '%AQUA%'
                    OR UPPER(cfd.ref_no) LIKE '%AQUA%'
                    OR UPPER(cfd.remarks) LIKE '%AQUA%'
                    OR UPPER(cfd.ref_no) LIKE '%GALON%'
                    OR UPPER(cfd.remarks) LIKE '%GALON%'
                  )
            ", ['txn_count' => 0, 'amount_total' => 0]);

            $gasAquaHist = $this->fetchAllAssoc("
                SELECT
                    DATE_FORMAT(cfd.cash_date, '%Y-%m') as ym,
                    COUNT(*) as txn_count,
                    COALESCE(SUM(cfd.amount),0) as amount_total
                FROM cash_flow_daily cfd
                JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date >= '$historyStart'
                  AND cfd.cash_date <= '$historyEnd'
                  AND c.type = 'EXPENSE'
                  AND (
                    UPPER(c.category_name) LIKE '%GAS%'
                    OR UPPER(cfd.ref_no) LIKE '%GAS%'
                    OR UPPER(cfd.remarks) LIKE '%GAS%'
                    OR UPPER(c.category_name) LIKE '%AQUA%'
                    OR UPPER(cfd.ref_no) LIKE '%AQUA%'
                    OR UPPER(cfd.remarks) LIKE '%AQUA%'
                    OR UPPER(cfd.ref_no) LIKE '%GALON%'
                    OR UPPER(cfd.remarks) LIKE '%GALON%'
                  )
                GROUP BY DATE_FORMAT(cfd.cash_date, '%Y-%m')
            ");

            $gasHistAvgCount = 0;
            $gasHistAvgAmount = 0;
            if (count($gasAquaHist) > 0) {
                $sumCount = 0;
                $sumAmount = 0;
                foreach ($gasAquaHist as $row) {
                    $sumCount += intval($row['txn_count'] ?? 0);
                    $sumAmount += floatval($row['amount_total'] ?? 0);
                }
                $gasHistAvgCount = $sumCount / count($gasAquaHist);
                $gasHistAvgAmount = $sumAmount / count($gasAquaHist);
            }
            $gasCurrCount = intval($gasAquaCurrent['txn_count'] ?? 0);
            $gasCurrAmount = floatval($gasAquaCurrent['amount_total'] ?? 0);
            if ($gasCurrCount >= max(4, ceil($gasHistAvgCount + 2))) {
                $this->addExpenseAlert(
                    $alerts,
                    'medium',
                    'GAS_AQUA_FREQUENT',
                    'Pembelian gas / aqua terlalu sering',
                    'Frekuensi pembelian gas / aqua bulan ini lebih tinggi dari pola historis outlet.',
                    [
                        'current_count' => $gasCurrCount,
                        'historical_avg_count' => $gasHistAvgCount,
                        'current_amount' => $gasCurrAmount,
                        'historical_avg_amount' => $gasHistAvgAmount,
                    ]
                );
            }

            $singleRows = $this->fetchAllAssoc("
                SELECT
                    cfd.cash_id,
                    cfd.cash_date,
                    c.category_id,
                    c.category_name,
                    cfd.amount,
                    cfd.ref_no,
                    cfd.remarks
                FROM cash_flow_daily cfd
                JOIN category c ON c.category_id = cfd.category_id
                WHERE cfd.outlet_id = $outletId
                  AND cfd.cash_date >= '$monthStart'
                  AND cfd.cash_date <= '$monthEnd'
                  AND c.type = 'EXPENSE'
                  AND (c.is_fee = 0 OR c.is_fee IS NULL)
                ORDER BY cfd.amount DESC
                LIMIT 25
            ");
            foreach ($singleRows as $row) {
                $cid = intval($row['category_id'] ?? 0);
                $amt = floatval($row['amount'] ?? 0);
                if ($cid <= 0 || $amt <= 0) continue;
                $hist = $this->fetchAssocOrDefault("
                    SELECT
                        COALESCE(AVG(cfd.amount),0) as avg_amount,
                        COALESCE(MAX(cfd.amount),0) as max_amount
                    FROM cash_flow_daily cfd
                    JOIN category c ON c.category_id = cfd.category_id
                    WHERE cfd.outlet_id = $outletId
                      AND cfd.cash_date >= '$historyStart'
                      AND cfd.cash_date <= '$historyEnd'
                      AND c.category_id = $cid
                      AND c.type = 'EXPENSE'
                      AND (c.is_fee = 0 OR c.is_fee IS NULL)
                ", ['avg_amount' => 0, 'max_amount' => 0]);
                $histAvg = floatval($hist['avg_amount'] ?? 0);
                $histMax = floatval($hist['max_amount'] ?? 0);
                if ($histAvg > 0 && $amt > ($histAvg * 2.2) && ($amt - $histAvg) > 300000) {
                    $sev = ($histMax > 0 && $amt > ($histMax * 1.5)) ? 'high' : 'medium';
                    $this->addExpenseAlert(
                        $alerts,
                        $sev,
                        'LARGE_SINGLE_TXN_' . intval($row['cash_id'] ?? 0),
                        'Ada transaksi tunggal yang nilainya melonjak',
                        'Satu transaksi expense jauh lebih tinggi dari nominal rata-rata historis pada kategori yang sama.',
                        [
                            'cash_date' => $row['cash_date'] ?? '',
                            'category_name' => $row['category_name'] ?? '',
                            'amount' => $amt,
                            'historical_avg_amount' => $histAvg,
                            'historical_max_amount' => $histMax,
                            'ref_no' => $row['ref_no'] ?? '',
                            'remarks' => $row['remarks'] ?? '',
                        ]
                    );
                }
            }

            $otherToolsCurrent = $this->fetchAssocOrDefault("
                SELECT
                    COUNT(*) as txn_count,
                    COALESCE(SUM(amount),0) as amount_total
                FROM cash_flow_daily
                WHERE outlet_id = $outletId
                  AND cash_date >= '$monthStart'
                  AND cash_date <= '$monthEnd'
                  AND UPPER(ref_no) LIKE 'SO-FHR%OTHER TOOLS%'
            ", ['txn_count' => 0, 'amount_total' => 0]);
            $otherToolsHist = $this->fetchAllAssoc("
                SELECT
                    DATE_FORMAT(cash_date, '%Y-%m') as ym,
                    COALESCE(SUM(amount),0) as amount_total
                FROM cash_flow_daily
                WHERE outlet_id = $outletId
                  AND cash_date >= '$historyStart'
                  AND cash_date <= '$historyEnd'
                  AND UPPER(ref_no) LIKE 'SO-FHR%OTHER TOOLS%'
                GROUP BY DATE_FORMAT(cash_date, '%Y-%m')
            ");
            $otherToolsHistAvg = 0;
            if (count($otherToolsHist) > 0) {
                $sum = 0;
                foreach ($otherToolsHist as $row) $sum += floatval($row['amount_total'] ?? 0);
                $otherToolsHistAvg = $sum / count($otherToolsHist);
            }
            $otherToolsAmt = floatval($otherToolsCurrent['amount_total'] ?? 0);
            if ($otherToolsHistAvg > 0 && $otherToolsAmt > ($otherToolsHistAvg * 1.75) && ($otherToolsAmt - $otherToolsHistAvg) > 250000) {
                $this->addExpenseAlert(
                    $alerts,
                    'medium',
                    'OTHER_TOOLS_SPIKE',
                    'Pembelian SO-FHR Other tools naik tajam',
                    'Nominal pembelian other tools dari SO-FHR lebih tinggi dari rata-rata historis outlet.',
                    [
                        'current_amount' => $otherToolsAmt,
                        'historical_avg_amount' => $otherToolsHistAvg,
                    ]
                );
            }

            $syncId = intval($outlet['sync_id'] ?? 0);
            if ($syncId > 0) {
                $priceJumpRows = $this->fetchAllAssoc("
                    SELECT
                        cur.item_id,
                        cur.item_name,
                        cur.current_avg_unit_nett,
                        cur.current_qty,
                        cur.current_total,
                        COALESCE(hist.hist_avg_unit_nett,0) as hist_avg_unit_nett
                    FROM (
                        SELECT
                            COALESCE(soi.item_id, 0) as item_id,
                            COALESCE(i.name, CONCAT('Item #', soi.item_id)) as item_name,
                            AVG(soi.unit_nett) as current_avg_unit_nett,
                            SUM(soi.quantity_ordered) as current_qty,
                            SUM(soi.quantity_ordered * soi.unit_nett) as current_total
                        FROM rollrock_franchisor.sales_order so
                        JOIN rollrock_franchisor.sales_order_item soi ON soi.order_id = so.id
                        LEFT JOIN rollrock_franchisor.item i ON i.id = soi.item_id
                        WHERE so.outlet_id = $syncId
                          AND so.payment_status = 'finished'
                          AND so.code LIKE 'SO-FHR%'
                          AND so.shipping_date >= '$monthStart'
                          AND so.shipping_date <= '$monthEnd'
                          AND soi.bundle_id IS NULL
                        GROUP BY COALESCE(soi.item_id, 0), COALESCE(i.name, CONCAT('Item #', soi.item_id))
                    ) cur
                    LEFT JOIN (
                        SELECT
                            COALESCE(soi.item_id, 0) as item_id,
                            AVG(soi.unit_nett) as hist_avg_unit_nett
                        FROM rollrock_franchisor.sales_order so
                        JOIN rollrock_franchisor.sales_order_item soi ON soi.order_id = so.id
                        WHERE so.outlet_id = $syncId
                          AND so.payment_status = 'finished'
                          AND so.code LIKE 'SO-FHR%'
                          AND so.shipping_date >= '$historyStart'
                          AND so.shipping_date <= '$historyEnd'
                          AND soi.bundle_id IS NULL
                        GROUP BY COALESCE(soi.item_id, 0)
                    ) hist ON hist.item_id = cur.item_id
                    WHERE COALESCE(hist.hist_avg_unit_nett,0) > 0
                    ORDER BY ((cur.current_avg_unit_nett - hist.hist_avg_unit_nett) / hist.hist_avg_unit_nett) DESC, cur.current_total DESC
                    LIMIT 10
                ");

                foreach ($priceJumpRows as $row) {
                    $currentUnit = floatval($row['current_avg_unit_nett'] ?? 0);
                    $histUnit = floatval($row['hist_avg_unit_nett'] ?? 0);
                    if ($histUnit <= 0) continue;
                    $increasePct = (($currentUnit - $histUnit) / $histUnit) * 100;
                    if ($increasePct >= 25 && ($currentUnit - $histUnit) >= 5000) {
                        $sev = ($increasePct >= 50) ? 'high' : 'medium';
                        $this->addExpenseAlert(
                            $alerts,
                            $sev,
                            'ITEM_PRICE_JUMP_' . intval($row['item_id'] ?? 0),
                            'Harga item pembelian naik drastis',
                            'Ada item SO-FHR yang harga unit-nya naik tajam dibanding histori 3 bulan terakhir.',
                            [
                                'item_name' => $row['item_name'] ?? '',
                                'current_avg_unit_nett' => $currentUnit,
                                'historical_avg_unit_nett' => $histUnit,
                                'increase_pct' => $increasePct,
                                'current_qty' => floatval($row['current_qty'] ?? 0),
                                'current_total' => floatval($row['current_total'] ?? 0),
                            ]
                        );
                    }
                }
            }

            usort($alerts, function ($a, $b) {
                $weights = ['high' => 3, 'medium' => 2, 'low' => 1];
                $wa = $weights[$a['severity']] ?? 0;
                $wb = $weights[$b['severity']] ?? 0;
                if ($wa === $wb) return strcmp($a['title'], $b['title']);
                return ($wa > $wb) ? -1 : 1;
            });

            $severityCounts = ['high' => 0, 'medium' => 0, 'low' => 0];
            $riskScore = 0;
            foreach ($alerts as $alert) {
                $sev = $alert['severity'] ?? 'low';
                if (!isset($severityCounts[$sev])) $severityCounts[$sev] = 0;
                $severityCounts[$sev]++;
                $riskScore += $this->expenseAlertWeight($sev);
            }
            $riskScore = min(100, $riskScore);

            $outletResults[] = [
                'outlet_id' => $outletId,
                'outlet_name' => $outlet['name'] ?? '',
                'month' => $month,
                'summary' => [
                    'gross_omzet' => $gross,
                    'pb1' => $pb1,
                    'service_charge' => $sc,
                    'fee_total' => $fee,
                    'nett_omzet' => $nett,
                    'expense_total' => $expenseTotal,
                    'bahan_baku_total' => $bahanBakuTotal,
                    'bahan_baku_pct' => $bahanPct,
                    'historical_expense_avg' => $histExpenseAvg,
                    'historical_bahan_baku_pct_avg' => $histBahanPctAvg,
                ],
                'risk_score' => $riskScore,
                'risk_label' => $this->expenseRiskLabel($riskScore),
                'severity_counts' => $severityCounts,
                'alerts' => $alerts,
            ];

            $global['outlets']++;
            $global['risk_score_total'] += $riskScore;
            $global['high'] += $severityCounts['high'];
            $global['medium'] += $severityCounts['medium'];
            $global['low'] += $severityCounts['low'];
        }

        usort($outletResults, function ($a, $b) {
            $sa = intval($a['risk_score'] ?? 0);
            $sb = intval($b['risk_score'] ?? 0);
            if ($sa === $sb) return strcmp($a['outlet_name'] ?? '', $b['outlet_name'] ?? '');
            return ($sa > $sb) ? -1 : 1;
        });

        $global['average_risk_score'] = ($global['outlets'] > 0) ? ($global['risk_score_total'] / $global['outlets']) : 0;

        return [
            'success' => 1,
            'month' => $month,
            'range' => ['start' => $monthStart, 'end' => $monthEnd],
            'summary' => $global,
            'outlets' => $outletResults,
        ];
    }
}
