<?php
require_once dirname(__DIR__) . '/lib/report_calculations.php';
class StockUsage{
    // database connection and table name
    private $conn;
    private $conn_f;
    private $conn_fe;

    // constructor with $db as database connection
    public function __construct($db, $db_f = null, $db_fe = null){
        $this->conn = $db;
        $this->conn_f = $db_f;
        $this->conn_fe = $db_fe;
    }

    function buildStockUsageQuery($outletId, $date)
    {
        $outletId = intval($outletId);
        $dateEsc = $this->conn->real_escape_string($date);

        // $publishedCondS1 = "(s1.status = 'PUBLISHED' OR s1.status IS NULL OR s1.status = '')";
        // $publishedCondS2 = "(s2.status = 'PUBLISHED' OR s2.status IS NULL OR s2.status = '')";
        // $publishedCondS3 = "(s3.status = 'PUBLISHED' OR s3.status IS NULL OR s3.status = '')";

        return "
        SELECT
            stock1.*,
            CASE
                WHEN (starting_stock + stock_purchase - end_stock) > 0
                    THEN (spoil / (starting_stock + stock_purchase - end_stock))*100
                ELSE 0
            END as spoil_cost,
            CASE
                WHEN gross_omzet > 0
                    THEN ((starting_stock + stock_purchase - end_stock) / gross_omzet)*100
                ELSE 0
            END as stock_usage_gross,
            CASE
                WHEN nett_omzet > 0
                    THEN ((starting_stock + stock_purchase - end_stock) / nett_omzet)*100
                ELSE 0
            END as stock_usage_nett
        FROM (
            SELECT
                stock.*,
                (
                    SELECT COALESCE(SUM(amount),0)
                    FROM rollrock_admin.cash_flow_daily
                    WHERE outlet_id = ".$outletId."
                        AND category_id = 3
                        AND cash_date >= starting_datetime
                        AND cash_date < end_datetime
                ) stock_purchase,
                (
                    (
                        SELECT COALESCE(SUM(amount),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = ".$outletId."
                            AND category_id = 1
                            AND cash_date >= starting_datetime
                            AND cash_date < end_datetime
                    ) -
                    (
                        SELECT COALESCE(SUM(amount),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = ".$outletId."
                            AND category_id IN (select category_id from category where is_fee is true)
                            AND cash_date >= starting_datetime
                            AND cash_date < end_datetime
                    )
                ) as gross_omzet,
                (
                    (
                        (
                            SELECT COALESCE(SUM(amount),0)
                            FROM rollrock_admin.cash_flow_daily
                            WHERE outlet_id = ".$outletId."
                                AND category_id = 1
                                AND cash_date >= starting_datetime
                                AND cash_date < end_datetime
                        ) -
                        (
                            SELECT COALESCE(SUM(amount),0)
                            FROM rollrock_admin.cash_flow_daily
                            WHERE outlet_id = ".$outletId."
                                AND category_id IN (select category_id from category where is_fee is true)
                                AND cash_date >= starting_datetime
                                AND cash_date < end_datetime
                        )
                    ) -
                    (
                        SELECT COALESCE(SUM(tax),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = ".$outletId."
                            AND category_id = 1
                            AND cash_date >= starting_datetime
                            AND cash_date < end_datetime
                    ) -
                    (
                        SELECT COALESCE(SUM(service_charge),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = ".$outletId."
                            AND category_id = 1
                            AND cash_date >= starting_datetime
                            AND cash_date < end_datetime
                    )
                ) as nett_omzet,
                (
                    SELECT COALESCE(SUM(spoil_cost),0)
                    FROM spoil_list
                    WHERE outlet_id = ".$outletId."
                        AND spoil_date >= starting_date
                        AND spoil_date < end_date
                ) as spoil
            FROM (
                SELECT
                    COALESCE(s1.date_of_stock_taking, s1.stock_date) as starting_date,
                    COALESCE(s2.date_of_stock_taking, s2.stock_date) as end_date,
                    CONCAT(
                        COALESCE(s1.date_of_stock_taking, s1.stock_date),
                        ' ',
                        COALESCE(s1.time_of_stock_taking, '00:00:00')
                    ) as starting_datetime,
                    CONCAT(
                        COALESCE(s2.date_of_stock_taking, s2.stock_date),
                        ' ',
                        COALESCE(s2.time_of_stock_taking, '00:00:00')
                    ) as end_datetime,
                    s1.total_value as starting_stock,
                    s2.total_value as end_stock
                FROM rollrock_admin.stock_count s1
                JOIN rollrock_admin.stock_count s2
                    ON s2.outlet_id = s1.outlet_id
                    AND (
                        CONCAT(COALESCE(s2.date_of_stock_taking, s2.stock_date), ' ', COALESCE(s2.time_of_stock_taking,'00:00:00'))
                        >
                        CONCAT(COALESCE(s1.date_of_stock_taking, s1.stock_date), ' ', COALESCE(s1.time_of_stock_taking,'00:00:00'))
                    )
                WHERE s1.outlet_id = ".$outletId."
                    AND COALESCE(s1.date_of_stock_taking, s1.stock_date) like '".$dateEsc."%'
                    AND CONCAT(COALESCE(s2.date_of_stock_taking, s2.stock_date), ' ', COALESCE(s2.time_of_stock_taking,'00:00:00')) = (
                        SELECT MIN(CONCAT(COALESCE(s3.date_of_stock_taking, s3.stock_date), ' ', COALESCE(s3.time_of_stock_taking,'00:00:00')))
                        FROM rollrock_admin.stock_count s3
                        WHERE s3.outlet_id = s1.outlet_id
                            AND CONCAT(COALESCE(s3.date_of_stock_taking, s3.stock_date), ' ', COALESCE(s3.time_of_stock_taking,'00:00:00'))
                                >
                                CONCAT(COALESCE(s1.date_of_stock_taking, s1.stock_date), ' ', COALESCE(s1.time_of_stock_taking,'00:00:00'))
                    )
            ) as stock
        ) as stock1
        ORDER BY starting_datetime";
    }

    function buildStockUsageRangeQuery($outletId, $dateStart, $dateEnd)
    {
        $outletId = intval($outletId);
        $startEsc = $this->conn->real_escape_string($dateStart);
        $endEsc = $this->conn->real_escape_string($dateEnd);

        return "
        SELECT
            stock1.*,
            CASE
                WHEN (starting_stock + stock_purchase - end_stock) > 0
                    THEN (spoil / (starting_stock + stock_purchase - end_stock))*100
                ELSE 0
            END as spoil_cost,
            CASE
                WHEN gross_omzet > 0
                    THEN ((starting_stock + stock_purchase - end_stock) / gross_omzet)*100
                ELSE 0
            END as stock_usage_gross,
            CASE
                WHEN nett_omzet > 0
                    THEN ((starting_stock + stock_purchase - end_stock) / nett_omzet)*100
                ELSE 0
            END as stock_usage_nett
        FROM (
            SELECT
                stock.*,
                (
                    SELECT COALESCE(SUM(amount),0)
                    FROM rollrock_admin.cash_flow_daily
                    WHERE outlet_id = ".$outletId."
                        AND category_id = 3
                        AND cash_date >= starting_datetime
                        AND cash_date < end_datetime
                ) stock_purchase,
                (
                    (
                        SELECT COALESCE(SUM(amount),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = ".$outletId."
                            AND category_id = 1
                            AND cash_date >= starting_datetime
                            AND cash_date < end_datetime
                    ) -
                    (
                        SELECT COALESCE(SUM(amount),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = ".$outletId."
                            AND category_id IN (select category_id from category where is_fee is true)
                            AND cash_date >= starting_datetime
                            AND cash_date < end_datetime
                    )
                ) as gross_omzet,
                (
                    (
                        (
                            SELECT COALESCE(SUM(amount),0)
                            FROM rollrock_admin.cash_flow_daily
                            WHERE outlet_id = ".$outletId."
                                AND category_id = 1
                                AND cash_date >= starting_datetime
                                AND cash_date < end_datetime
                        ) -
                        (
                            SELECT COALESCE(SUM(amount),0)
                            FROM rollrock_admin.cash_flow_daily
                            WHERE outlet_id = ".$outletId."
                                AND category_id IN (select category_id from category where is_fee is true)
                                AND cash_date >= starting_datetime
                                AND cash_date < end_datetime
                        )
                    ) -
                    (
                        SELECT COALESCE(SUM(tax),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = ".$outletId."
                            AND category_id = 1
                            AND cash_date >= starting_datetime
                            AND cash_date < end_datetime
                    ) -
                    (
                        SELECT COALESCE(SUM(service_charge),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = ".$outletId."
                            AND category_id = 1
                            AND cash_date >= starting_datetime
                            AND cash_date < end_datetime
                    )
                ) as nett_omzet,
                (
                    SELECT COALESCE(SUM(spoil_cost),0)
                    FROM spoil_list
                    WHERE outlet_id = ".$outletId."
                        AND spoil_date >= starting_date
                        AND spoil_date < end_date
                ) as spoil
            FROM (
                SELECT
                    COALESCE(s1.date_of_stock_taking, s1.stock_date) as starting_date,
                    COALESCE(s2.date_of_stock_taking, s2.stock_date) as end_date,
                    CONCAT(
                        COALESCE(s1.date_of_stock_taking, s1.stock_date),
                        ' ',
                        COALESCE(s1.time_of_stock_taking, '00:00:00')
                    ) as starting_datetime,
                    CONCAT(
                        COALESCE(s2.date_of_stock_taking, s2.stock_date),
                        ' ',
                        COALESCE(s2.time_of_stock_taking, '00:00:00')
                    ) as end_datetime,
                    s1.total_value as starting_stock,
                    s2.total_value as end_stock
                FROM rollrock_admin.stock_count s1
                JOIN rollrock_admin.stock_count s2
                    ON s2.outlet_id = s1.outlet_id
                    AND (
                        CONCAT(COALESCE(s2.date_of_stock_taking, s2.stock_date), ' ', COALESCE(s2.time_of_stock_taking,'00:00:00'))
                        >
                        CONCAT(COALESCE(s1.date_of_stock_taking, s1.stock_date), ' ', COALESCE(s1.time_of_stock_taking,'00:00:00'))
                    )
                WHERE s1.outlet_id = ".$outletId."
                    AND COALESCE(s1.date_of_stock_taking, s1.stock_date) >= '".$startEsc."'
                    AND COALESCE(s1.date_of_stock_taking, s1.stock_date) <= '".$endEsc."'
                    AND CONCAT(COALESCE(s2.date_of_stock_taking, s2.stock_date), ' ', COALESCE(s2.time_of_stock_taking,'00:00:00')) = (
                        SELECT MIN(CONCAT(COALESCE(s3.date_of_stock_taking, s3.stock_date), ' ', COALESCE(s3.time_of_stock_taking,'00:00:00')))
                        FROM rollrock_admin.stock_count s3
                        WHERE s3.outlet_id = s1.outlet_id
                            AND CONCAT(COALESCE(s3.date_of_stock_taking, s3.stock_date), ' ', COALESCE(s3.time_of_stock_taking,'00:00:00'))
                                >
                                CONCAT(COALESCE(s1.date_of_stock_taking, s1.stock_date), ' ', COALESCE(s1.time_of_stock_taking,'00:00:00'))
                    )
            ) as stock
        ) as stock1
        ORDER BY starting_datetime";
    }

    // get stock usage based on date range
    function getStockUsageData($outletId, $date){
        $query = $this->buildStockUsageQuery($outletId, $date);
        return $this->runStockUsageQueryToArray($outletId, $query);
    }

    function getStockUsageRangeData($outletId, $dateStart, $dateEnd){
        $query = $this->buildStockUsageRangeQuery($outletId, $dateStart, $dateEnd);
        return $this->runStockUsageQueryToArray($outletId, $query);
    }

    private function runStockUsageQueryToArray($outletId, $query)
    {
        $outletId = intval($outletId);
        $res = $this->conn->query($query);
        $rows = [];
        if ($res && $res->num_rows > 0) {
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
        }

        // Enrich with purch breakdown if franchisor DB connection exists
        if ($this->conn_f && count($rows) > 0) {
            $syncId = $this->getOutletSyncId($outletId);
            if ($syncId) {
                foreach ($rows as &$row) {
                    $startDate = isset($row['starting_date']) ? substr($row['starting_date'], 0, 10) : null;
                    $endDate = isset($row['end_date']) ? substr($row['end_date'], 0, 10) : null;
                    $stockEndId = null;
                    // We can approximate stock_end_id by matching end_datetime back to stock_count row
                    if (isset($row['end_datetime'])) {
                        $dtEsc = $this->conn->real_escape_string($row['end_datetime']);
                        $qStockId = "
                            SELECT stock_id FROM stock_count
                            WHERE outlet_id = $outletId
                                AND CONCAT(COALESCE(date_of_stock_taking, stock_date),' ',COALESCE(time_of_stock_taking,'00:00:00')) = '$dtEsc'
                            ORDER BY stock_id DESC
                            LIMIT 1
                        ";
                        $sidRes = $this->conn->query($qStockId);
                        if ($sidRes && $sidRes->num_rows > 0) {
                            $stockEndId = intval($sidRes->fetch_assoc()['stock_id']);
                        }
                    }

                    $break = $this->computePurchasesExtraForWindow($outletId, $syncId, $startDate, $endDate, $stockEndId);
                    $row['pembelian_stock'] = $break['pembelian_stock'];
                    $row['pembelian_operasional_lainnya'] = $break['pembelian_operasional_lainnya'];

                    $pembelianOutlet = 0.0;
                    if (isset($row['starting_datetime']) && isset($row['end_datetime'])) {
                        $pembelianOutlet = $this->computePembelianStockDiOutlet($outletId, $row['starting_datetime'], $row['end_datetime']);
                    }
                    $row['pembelian_stock_di_outlet'] = $pembelianOutlet;

                    // Recompute usage% using:
                    // (Stock Awal + Pembelian Stock + Pembelian Stock di Outlet - Stock Akhir) / omzet
                    $usageBase = floatval($row['starting_stock']) + floatval($row['pembelian_stock']) + floatval($row['pembelian_stock_di_outlet']) - floatval($row['end_stock']);
                    $row['penggunaan_value'] = $usageBase;
                    $row['stock_usage_gross'] = (floatval($row['gross_omzet']) > 0) ? (($usageBase / floatval($row['gross_omzet'])) * 100) : 0;
                    $row['stock_usage_nett'] = (floatval($row['nett_omzet']) > 0) ? (($usageBase / floatval($row['nett_omzet'])) * 100) : 0;
                }
                unset($row);
            }
        }

        return $rows;
    }

    private function computePurchasesExtraForWindow($outletId, $syncId, $startDate, $endDate, $stockEndId)
    {
        $outletId = intval($outletId);
        $syncId = intval($syncId);
        $startDate = $startDate ? $this->conn->real_escape_string($startDate) : null;
        $endDate = $endDate ? $this->conn->real_escape_string($endDate) : null;
        $stockEndId = $stockEndId ? intval($stockEndId) : null;

        if (!$startDate || !$endDate || !$this->conn_f) {
            return ['pembelian_stock' => 0, 'pembelian_operasional_lainnya' => 0];
        }

        // present ids from stock_count_detail if we can resolve stockEndId
        $presentIds = [];
        if ($stockEndId) {
            $pres = $this->conn->query("SELECT ingredient_id FROM stock_count_detail WHERE stock_id = $stockEndId");
            if ($pres) {
                while ($r = $pres->fetch_assoc()) {
                    $presentIds[intval($r['ingredient_id'])] = true;
                }
            }
        }

        $cols = $this->detectFranchisorSalesOrderItemCols();
        $qtyCol = $cols['quantity_delivered'] ? 'soi.quantity_delivered' : 'soi.quantity_ordered';

        if ($cols['catalog_id']) {
            $purchaseSql = "
                SELECT
                    soi.catalog_id as ingredient_id,
                    SUM(($qtyCol * COALESCE(c.usable_weight, 1)) * (COALESCE(c.unit_price,0)/NULLIF(COALESCE(c.usable_weight,0),0))) as value_pembelian
                FROM sales_order so
                JOIN sales_order_item soi ON so.id = soi.order_id
                LEFT JOIN catalog c ON c.id = soi.catalog_id
                WHERE so.outlet_id = $syncId
                    AND so.shipping_date >= '$startDate'
                    AND so.shipping_date < '$endDate'
                GROUP BY soi.catalog_id
            ";
        } else {
            $purchaseSql = "
                SELECT
                    c.id as ingredient_id,
                    SUM(($qtyCol * COALESCE(c.usable_weight, 1)) * (COALESCE(c.unit_price,0)/NULLIF(COALESCE(c.usable_weight,0),0))) as value_pembelian
                FROM sales_order so
                JOIN sales_order_item soi ON so.id = soi.order_id
                LEFT JOIN catalog c ON c.item_id = soi.item_id
                WHERE so.outlet_id = $syncId
                    AND so.shipping_date >= '$startDate'
                    AND so.shipping_date < '$endDate'
                GROUP BY c.id
            ";
        }

        $purchaseRes = $this->conn_f->query($purchaseSql);
        $totIn = 0.0;
        $totOut = 0.0;
        $supplierVal = 0.0;
        $supplierOutside = false;
        if ($purchaseRes) {
            $ids = [];
            $vals = [];
            while ($r = $purchaseRes->fetch_assoc()) {
                $iid = intval($r['ingredient_id']);
                $val = floatval($r['value_pembelian']);
                $vals[$iid] = $val;
                $ids[] = $iid;
                if (!$stockEndId || isset($presentIds[$iid])) $totIn += $val;
                else $totOut += $val;
            }
            if (count($ids) > 0) {
                $idList = implode(',', array_map('intval', $ids));
                $nameRes = $this->conn_f->query("SELECT id, name FROM catalog WHERE id IN ($idList)");
                $nameMap = [];
                if ($nameRes) {
                    while ($nr = $nameRes->fetch_assoc()) {
                        $nameMap[intval($nr['id'])] = $nr['name'];
                    }
                }
                foreach ($vals as $iid => $val) {
                    $n = isset($nameMap[$iid]) ? trim((string)$nameMap[$iid]) : '';
                    if ($n !== '' && stripos($n, 'all varian sayuran') !== false && stripos($n, '/ pcs') !== false) {
                        $supplierVal = $val;
                        $supplierOutside = ($stockEndId && !isset($presentIds[$iid]));
                    }
                }
            }
        }

        $shipSql = "
            SELECT COALESCE(SUM(shipping_charges),0) as shipping_total
            FROM sales_order
            WHERE outlet_id = $syncId
                AND shipping_date >= '$startDate'
                AND shipping_date < '$endDate'
        ";
        $shipRes = $this->conn_f->query($shipSql);
        $ship = 0.0;
        if ($shipRes && $shipRes->num_rows > 0) $ship = floatval($shipRes->fetch_assoc()['shipping_total']);

        $outsideExclSupplier = $supplierOutside ? ($totOut - $supplierVal) : $totOut;
        $pembelianStock = $totIn + $ship + $supplierVal;

        return [
            'pembelian_stock' => $pembelianStock,
            'pembelian_operasional_lainnya' => $outsideExclSupplier,
        ];
    }

    private function computePembelianStockDiOutlet($outletId, $startDatetime, $endDatetime)
    {
        $outletId = intval($outletId);
        $startEsc = $this->conn->real_escape_string($startDatetime);
        $endEsc = $this->conn->real_escape_string($endDatetime);

        // Category "Bahan Baku" is category_id = 3 in this system; exclude SO-FHR references.
        $q = "
            SELECT COALESCE(SUM(amount),0) as amount
            FROM rollrock_admin.cash_flow_daily
            WHERE outlet_id = $outletId
                AND category_id = 3
                AND cash_date >= '$startEsc'
                AND cash_date < '$endEsc'
                AND (
                    (ref_no IS NULL OR ref_no NOT LIKE '%SO-FHR%')
                    AND (remarks IS NULL OR remarks NOT LIKE '%SO-FHR%')
                )
        ";
        $res = $this->conn->query($q);
        if ($res && $res->num_rows > 0) {
            return floatval($res->fetch_assoc()['amount']);
        }
        return 0.0;
    }

    function updateIngredientPrice() {
        $query = "UPDATE rollrock_admin.ingredient_general set price =
         (select c.unit_price from rollrock_franchisor.catalog c
          where c.name = ingredient_name LIMIT 1) where ref_catalog_id is not null";
        $res = $this->conn->query($query);
        return $res;
    }

    function getAllIngredients() {
        $query = "SELECT * from
        (
        SELECT ingredient_id as id, false as is_product, ingredient_name as name, price, fraction_unit as unit, fraction
        FROM rollrock_admin.ingredient_general where active is true
        UNION
        SELECT c.id as id, true as is_product, CONCAT('(Produk) ',name) as name, c.base_price as price, 'PCS' as unit, 1 as fraction
                FROM rollrock_franchisee.catalog c
                where c.is_active is true
        ) ingredient order by name";
        $res = $this->conn->query($query);
        return $res;
    }

    private function getOutletSyncId($outletId)
    {
        $outletId = intval($outletId);
        $res = $this->conn->query("SELECT sync_id FROM outlet WHERE id = $outletId LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return isset($row['sync_id']) ? intval($row['sync_id']) : null;
        }
        return null;
    }

    private function getLastStockIdInRange($outletId, $dateStart, $dateEnd)
    {
        $outletId = intval($outletId);
        $startEsc = $this->conn->real_escape_string($dateStart);
        $endEsc = $this->conn->real_escape_string($dateEnd);

        $q = "
            SELECT sc.stock_id
            FROM stock_count sc
            WHERE sc.outlet_id = $outletId
                AND COALESCE(sc.date_of_stock_taking, sc.stock_date) >= '$startEsc'
                AND COALESCE(sc.date_of_stock_taking, sc.stock_date) <= '$endEsc'
            ORDER BY CONCAT(
                COALESCE(sc.date_of_stock_taking, sc.stock_date),
                ' ',
                COALESCE(sc.time_of_stock_taking, '00:00:00')
            ) DESC
            LIMIT 1
        ";
        $res = $this->conn->query($q);
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return intval($row['stock_id']);
        }
        return null;
    }

    private function getFirstStockIdInRange($outletId, $dateStart, $dateEnd)
    {
        $outletId = intval($outletId);
        $startEsc = $this->conn->real_escape_string($dateStart);
        $endEsc = $this->conn->real_escape_string($dateEnd);

        $q = "
            SELECT sc.stock_id
            FROM stock_count sc
            WHERE sc.outlet_id = $outletId
                AND COALESCE(sc.date_of_stock_taking, sc.stock_date) >= '$startEsc'
                AND COALESCE(sc.date_of_stock_taking, sc.stock_date) <= '$endEsc'
            ORDER BY CONCAT(
                COALESCE(sc.date_of_stock_taking, sc.stock_date),
                ' ',
                COALESCE(sc.time_of_stock_taking, '00:00:00')
            ) ASC
            LIMIT 1
        ";
        $res = $this->conn->query($q);
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return intval($row['stock_id']);
        }
        return null;
    }

    private function getStockEndDateTime($stockId)
    {
        $stockId = intval($stockId);
        $q = "
            SELECT
                CONCAT(
                    COALESCE(date_of_stock_taking, stock_date),
                    ' ',
                    COALESCE(time_of_stock_taking, '00:00:00')
                ) as stock_datetime
            FROM stock_count
            WHERE stock_id = $stockId
            LIMIT 1
        ";
        $res = $this->conn->query($q);
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return $row['stock_datetime'];
        }
        return null;
    }

    private function getStockDateOnly($stockId)
    {
        $stockId = intval($stockId);
        $q = "
            SELECT COALESCE(date_of_stock_taking, stock_date) as stock_date
            FROM stock_count
            WHERE stock_id = $stockId
            LIMIT 1
        ";
        $res = $this->conn->query($q);
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return $row['stock_date'];
        }
        return null;
    }

    private function detectFranchisorSalesOrderItemCols()
    {
        if (!$this->conn_f) return ['catalog_id' => false, 'quantity_delivered' => false];
        $cols = ['catalog_id' => false, 'quantity_delivered' => false];
        $res = $this->conn_f->query("SHOW COLUMNS FROM sales_order_item");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $field = strtolower($row['Field']);
                if ($field === 'catalog_id') $cols['catalog_id'] = true;
                if ($field === 'quantity_delivered') $cols['quantity_delivered'] = true;
            }
        }
        return $cols;
    }

    private function detectFranchiseeSalesOrderItemCols()
    {
        if (!$this->conn_fe) return ['catalog_id' => false, 'quantity' => false, 'quantity_ordered' => false];
        $cols = ['catalog_id' => false, 'quantity' => false, 'quantity_ordered' => false];
        $res = $this->conn_fe->query("SHOW COLUMNS FROM sales_order_item");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $field = strtolower($row['Field']);
                if ($field === 'catalog_id') $cols['catalog_id'] = true;
                if ($field === 'quantity') $cols['quantity'] = true;
                if ($field === 'quantity_ordered') $cols['quantity_ordered'] = true;
            }
        }
        return $cols;
    }

    private function detectRecipeComponentQtyColumn()
    {
        if (!$this->conn_fe) return null;
        $res = $this->conn_fe->query("SHOW COLUMNS FROM recipe_component");
        if (!$res) return null;
        $candidates = ['quantity', 'qty', 'amount', 'raw_material_qty', 'raw_material_quantity'];
        $fields = [];
        while ($row = $res->fetch_assoc()) {
            $fields[] = strtolower($row['Field']);
        }
        foreach ($candidates as $c) {
            if (in_array($c, $fields, true)) return $c;
        }
        return null;
    }

    private function detectRecipeTableAndBatchColumn()
    {
        if (!$this->conn_fe) return ['table' => null, 'batch_col' => null];

        $tablesToTry = ['recipe', 'recipes'];
        foreach ($tablesToTry as $table) {
            $res = @$this->conn_fe->query("SHOW COLUMNS FROM $table");
            if (!$res) continue;
            $fields = [];
            while ($row = $res->fetch_assoc()) {
                $fields[] = strtolower($row['Field']);
            }
            $candidates = [
                'batch_quantity',
                'batch_qty',
                'batch_weight',
                'yield_quantity',
                'yield_qty',
                'yield_weight',
                'output_quantity',
                'output_qty',
                'output_weight',
                'total_quantity',
                'total_qty',
                'total_weight',
            ];
            foreach ($candidates as $c) {
                if (in_array($c, $fields, true)) {
                    return ['table' => $table, 'batch_col' => $c];
                }
            }
            // Table exists but no known column
            return ['table' => $table, 'batch_col' => null];
        }

        return ['table' => null, 'batch_col' => null];
    }

    private function getRecipeBatchQty($recipeId, $recipeBatchInfo, &$batchMemo)
    {
        $recipeId = intval($recipeId);
        if ($recipeId <= 0) return 1.0;
        if (isset($batchMemo[$recipeId])) return $batchMemo[$recipeId];

        $table = $recipeBatchInfo['table'];
        $col = $recipeBatchInfo['batch_col'];
        if (!$table || !$col) {
            $batchMemo[$recipeId] = 1.0;
            return 1.0;
        }

        $res = @$this->conn_fe->query("SELECT $col as batch_qty FROM $table WHERE id = $recipeId LIMIT 1");
        $val = 1.0;
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            if (isset($row['batch_qty']) && floatval($row['batch_qty']) > 0) {
                $val = floatval($row['batch_qty']);
            }
        }
        $batchMemo[$recipeId] = $val;
        return $val;
    }

    private function fetchMenuSalesCounts($syncId, $startDt, $endDt)
    {
        if (!$this->conn_fe) return [];
        $syncId = intval($syncId);
        $startEsc = $this->conn_fe->real_escape_string($startDt);
        $endEsc = $this->conn_fe->real_escape_string($endDt);

        $cols = $this->detectFranchiseeSalesOrderItemCols();
        if (!$cols['catalog_id']) return [];
        $qtyCol = $cols['quantity'] ? 'soi.quantity' : ($cols['quantity_ordered'] ? 'soi.quantity_ordered' : null);
        if (!$qtyCol) return [];

        $q = "
            SELECT
                soi.catalog_id as menu_item_id,
                SUM($qtyCol) as menu_qty
            FROM sales_order so
            JOIN sales_order_item soi ON soi.order_id = so.id
            LEFT JOIN sales_session ss ON ss.id = so.session_id
            LEFT JOIN outlet o ON o.id = ss.outlet_id
            WHERE o.ref_id = $syncId
                AND so.ordered_at >= '$startEsc'
                AND so.ordered_at < '$endEsc'
                AND (so.status = 'completed' OR so.status = 'finished')
            GROUP BY soi.catalog_id
        ";
        $res = $this->conn_fe->query($q);
        $map = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $map[intval($row['menu_item_id'])] = floatval($row['menu_qty']);
            }
        }
        return $map;
    }

    private function fetchMenuSalesCountsWithNames($syncId, $startDt, $endDt)
    {
        if (!$this->conn_fe) return [];
        $syncId = intval($syncId);
        $startEsc = $this->conn_fe->real_escape_string($startDt);
        $endEsc = $this->conn_fe->real_escape_string($endDt);

        $cols = $this->detectFranchiseeSalesOrderItemCols();
        if (!$cols['catalog_id']) return [];
        $qtyCol = $cols['quantity'] ? 'soi.quantity' : ($cols['quantity_ordered'] ? 'soi.quantity_ordered' : null);
        if (!$qtyCol) return [];

        $q = "
            SELECT
                soi.catalog_id as menu_item_id,
                SUM($qtyCol) as menu_qty
            FROM sales_order so
            JOIN sales_order_item soi ON soi.order_id = so.id
            LEFT JOIN sales_session ss ON ss.id = so.session_id
            LEFT JOIN outlet o ON o.id = ss.outlet_id
            WHERE o.ref_id = $syncId
                AND so.ordered_at >= '$startEsc'
                AND so.ordered_at < '$endEsc'
                AND (so.status = 'completed' OR so.status = 'finished')
            GROUP BY soi.catalog_id
        ";
        $res = $this->conn_fe->query($q);
        $rows = [];
        $ids = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $mid = intval($row['menu_item_id']);
                $rows[$mid] = [
                    'menu_item_id' => $mid,
                    'menu_qty' => floatval($row['menu_qty']),
                    'menu_name' => '',
                ];
                $ids[] = $mid;
            }
        }
        if (count($ids) > 0) {
            $idList = implode(',', array_map('intval', $ids));
            $cRes = $this->conn_fe->query("SELECT id, name FROM catalog WHERE id IN ($idList)");
            if ($cRes) {
                while ($r = $cRes->fetch_assoc()) {
                    $mid = intval($r['id']);
                    if (isset($rows[$mid])) $rows[$mid]['menu_name'] = $r['name'];
                }
            }
        }
        return array_values($rows);
    }

    private function fetchMenuRecipeLinks($menuItemIds)
    {
        if (!$this->conn_fe) return [];
        $ids = array_values(array_unique(array_map('intval', $menuItemIds)));
        if (count($ids) === 0) return [];

        $idList = implode(',', $ids);
        $map = [];

        // We take recipe_id directly from rollrock_franchisee.catalog (no recipe_menu_link needed)
        $q = "SELECT id as menu_item_id, recipe_id FROM catalog WHERE id IN ($idList) AND recipe_id IS NOT NULL";
        $res = $this->conn_fe->query($q);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $map[intval($row['menu_item_id'])] = intval($row['recipe_id']);
            }
        }

        return $map;
    }

    private function computeRecipeRawMaterialsPerUnit($recipeId, $qtyCol, $recipeBatchInfo, &$batchMemo, &$memo, &$visiting)
    {
        $recipeId = intval($recipeId);
        if ($recipeId <= 0) return [];
        if (isset($memo[$recipeId])) return $memo[$recipeId];
        if (isset($visiting[$recipeId])) return []; // prevent cycles
        $visiting[$recipeId] = true;

        $q = "SELECT raw_material_id, recipe_id_component" . ($qtyCol ? ", $qtyCol as qty" : "") . " FROM recipe_component WHERE recipe_id = $recipeId";
        $res = $this->conn_fe->query($q);
        $out = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $mult = 1.0;
                if ($qtyCol && isset($row['qty'])) $mult = floatval($row['qty']);

                if (!empty($row['raw_material_id'])) {
                    $rid = intval($row['raw_material_id']);
                    if (!isset($out[$rid])) $out[$rid] = 0.0;
                    $out[$rid] += $mult;
                } else if (!empty($row['recipe_id_component'])) {
                    $child = intval($row['recipe_id_component']);
                    $childMap = $this->computeRecipeRawMaterialsPerUnit($child, $qtyCol, $recipeBatchInfo, $batchMemo, $memo, $visiting);
                    $childBatch = $this->getRecipeBatchQty($child, $recipeBatchInfo, $batchMemo);
                    foreach ($childMap as $rid => $qty) {
                        if (!isset($out[$rid])) $out[$rid] = 0.0;
                        // Normalize semi-finished: qty_in_child is for 1 batch, divide by child batch yield, then multiply by amount used in parent ($mult)
                        $out[$rid] += (($qty / max($childBatch, 1.0)) * $mult);
                    }
                }
            }
        }

        unset($visiting[$recipeId]);
        $memo[$recipeId] = $out;
        return $out;
    }

    private function getStockWindowForOutletRange($outletId, $dateStart, $dateEnd)
    {
        $outletId = intval($outletId);
        $stockIdStart = $this->getFirstStockIdInRange($outletId, $dateStart, $dateEnd);
        $stockIdEnd = $this->getLastStockIdInRange($outletId, $dateStart, $dateEnd);
        if (!$stockIdStart || !$stockIdEnd) return null;

        $stockStartDt = $this->getStockEndDateTime($stockIdStart);
        $stockEndDt = $this->getStockEndDateTime($stockIdEnd);
        if (!$stockStartDt || !$stockEndDt) return null;

        return [
            'stock_id_start' => $stockIdStart,
            'stock_id_end' => $stockIdEnd,
            'stock_start_datetime' => $stockStartDt,
            'stock_end_datetime' => $stockEndDt,
            'stock_start_date' => $this->getStockDateOnly($stockIdStart),
            'stock_end_date' => $this->getStockDateOnly($stockIdEnd),
        ];
    }

    function getOmzetForWindow($outletId, $startDatetime, $endDatetime)
    {
        $outletId = intval($outletId);
        $startEsc = $this->conn->real_escape_string($startDatetime);
        $endEsc = $this->conn->real_escape_string($endDatetime);

        $grossSql = "
            (
                (
                    SELECT COALESCE(SUM(amount),0)
                    FROM rollrock_admin.cash_flow_daily
                    WHERE outlet_id = $outletId
                        AND category_id = 1
                        AND cash_date >= '$startEsc'
                        AND cash_date < '$endEsc'
                ) -
                (
                    SELECT COALESCE(SUM(amount),0)
                    FROM rollrock_admin.cash_flow_daily
                    WHERE outlet_id = $outletId
                        AND category_id IN (select category_id from category where is_fee is true)
                        AND cash_date >= '$startEsc'
                        AND cash_date < '$endEsc'
                )
            )
        ";

        $query = "
            SELECT
                $grossSql as gross_omzet,
                (
                    $grossSql
                    -
                    (
                        SELECT COALESCE(SUM(tax),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = $outletId
                            AND category_id = 1
                            AND cash_date >= '$startEsc'
                            AND cash_date < '$endEsc'
                    )
                    -
                    (
                        SELECT COALESCE(SUM(service_charge),0)
                        FROM rollrock_admin.cash_flow_daily
                        WHERE outlet_id = $outletId
                            AND category_id = 1
                            AND cash_date >= '$startEsc'
                            AND cash_date < '$endEsc'
                    )
                ) as nett_omzet
        ";

        $res = $this->conn->query($query);
        if ($res && $res->num_rows > 0) {
            return $res->fetch_assoc();
        }
        return ['gross_omzet' => 0, 'nett_omzet' => 0];
    }

    function getPurchaseSummary($outletId, $dateStart, $dateEnd, $excludeRecentDays = 0)
    {
        $outletId = intval($outletId);
        $dateStart = trim((string)$dateStart);
        $dateEnd = trim((string)$dateEnd);
        if ($outletId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStart) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateEnd)) {
            return ['success' => 0, 'message' => 'Outlet atau periode tidak valid.'];
        }

        $startEsc = $this->conn->real_escape_string($dateStart);
        $endEsc = $this->conn->real_escape_string($dateEnd);
        $excludeRecentDays = intval($excludeRecentDays) > 0 ? 5 : 0;
        $recentRawCondition = $excludeRecentDays > 0 ? RollRock_recent_purchase_sql_condition('c.cash_date', $dateEnd, $excludeRecentDays) : '';
        $baseWhere = "c.outlet_id = $outletId AND c.cash_date >= '$startEsc' AND c.cash_date <= '$endEsc'";
        $soFhrCondition = "(
            UPPER(COALESCE(c.ref_no, '')) LIKE '%SO-FHR%'
            OR UPPER(COALESCE(c.remarks, '')) LIKE '%SO-FHR%'
        )";
        $notSoFhrCondition = "(
            UPPER(COALESCE(c.ref_no, '')) NOT LIKE '%SO-FHR%'
            AND UPPER(COALESCE(c.remarks, '')) NOT LIKE '%SO-FHR%'
        )";
        $fetchTotal = function($where) use ($baseWhere) {
            $query = "SELECT COALESCE(SUM(c.amount), 0) AS total
                FROM cash_flow_daily c
                JOIN category cat ON cat.category_id = c.category_id
                WHERE $baseWhere AND $where";
            $res = $this->conn->query($query);
            if (!$res || $res->num_rows === 0) return 0.0;
            return floatval($res->fetch_assoc()['total'] ?? 0);
        };
        $fetchFieldTotal = function($field, $where) use ($baseWhere) {
            $allowedFields = ['tax', 'service_charge'];
            if (!in_array($field, $allowedFields, true)) return 0.0;
            $query = "SELECT COALESCE(SUM(c.$field), 0) AS total
                FROM cash_flow_daily c
                JOIN category cat ON cat.category_id = c.category_id
                WHERE $baseWhere AND $where";
            $res = $this->conn->query($query);
            if (!$res || $res->num_rows === 0) return 0.0;
            return floatval($res->fetch_assoc()['total'] ?? 0);
        };

        // Build the sales base after discount, PB1, and service charge using
        // the same fields as the profit report, then deduct platform fees.
        $salesBaseQuery = "SELECT COALESCE(SUM(c.amount), 0) AS total
            FROM cash_flow_daily c
            JOIN category cat ON cat.category_id = c.category_id
            WHERE $baseWhere AND cat.category_id = 1 AND cat.type = 'INCOME'";
        $salesBaseRes = $this->conn->query($salesBaseQuery);
        $salesBase = ($salesBaseRes && $salesBaseRes->num_rows > 0) ? floatval($salesBaseRes->fetch_assoc()['total'] ?? 0) : 0.0;
        $salesGrossQuery = "SELECT COALESCE(SUM(
                COALESCE(c.sub_amount, 0) + COALESCE(c.tax, 0) + COALESCE(c.service_charge, 0)
            ), 0) AS total
            FROM cash_flow_daily c
            JOIN category cat ON cat.category_id = c.category_id
            WHERE $baseWhere AND cat.category_id = 1 AND cat.type = 'INCOME'";
        $salesGrossRes = $this->conn->query($salesGrossQuery);
        $omzet = ($salesGrossRes && $salesGrossRes->num_rows > 0) ? floatval($salesGrossRes->fetch_assoc()['total'] ?? 0) : 0.0;
        $pb1 = $fetchFieldTotal('tax', "cat.category_id = 1");
        $serviceCharge = $fetchFieldTotal('service_charge', "cat.category_id = 1");
        $fee = $fetchTotal("cat.is_fee = 1");
        $nettOmzet = RollRock_calculate_nett_omzet($salesBase, $pb1, $serviceCharge, $fee);

        // Bahan baku SO-FHR is the Ingredients line only. Shipping and refunds
        // stay out of this component so it matches the expandable SO list.
        $centralKitchenBahanBaku = $fetchTotal("cat.type = 'EXPENSE' AND cat.category_id = 3 AND $soFhrCondition
            AND UPPER(COALESCE(c.ref_no, '')) LIKE '% - INGREDIENTS' $recentRawCondition");
        $centralKitchenOperasional = $fetchTotal("cat.type = 'EXPENSE' AND cat.category_id <> 3 AND $soFhrCondition");
        $cashBahanBaku = $fetchTotal("cat.type = 'EXPENSE' AND cat.category_id = 3 AND c.payment_id = 1 AND $notSoFhrCondition $recentRawCondition");

        $cashBahanBakuTransactions = [];
        $cashBahanSql = "SELECT c.cash_id, c.cash_date, c.ref_no, c.remarks, c.amount
            FROM cash_flow_daily c
            JOIN category cat ON cat.category_id = c.category_id
            WHERE $baseWhere
              AND cat.type = 'EXPENSE'
              AND cat.category_id = 3
              AND c.payment_id = 1
              AND $notSoFhrCondition $recentRawCondition
            ORDER BY c.cash_date DESC, c.cash_id DESC";
        $cashBahanRes = $this->conn->query($cashBahanSql);
        if ($cashBahanRes) {
            while ($row = $cashBahanRes->fetch_assoc()) {
                $description = trim((string)($row['remarks'] ?? ''));
                if ($description === '') $description = trim((string)($row['ref_no'] ?? ''));
                if ($description === '') $description = 'Transaksi bahan baku';
                $cashBahanBakuTransactions[] = [
                    'id' => intval($row['cash_id'] ?? 0),
                    'date' => $row['cash_date'] ?? null,
                    'description' => $description,
                    'amount' => floatval($row['amount'] ?? 0),
                ];
            }
        }

        // Use the synced cashflow rows so existing SO-FHR data is also expandable,
        // even when the optional item breakdown was not created yet.
        $centralKitchenOrders = [];
        $ingredientsSql = "SELECT c.cash_id, c.cash_date, c.ref_no, c.amount AS total
            FROM cash_flow_daily c
            JOIN category cat ON cat.category_id = c.category_id
            WHERE $baseWhere
              AND cat.type = 'EXPENSE'
              AND cat.category_id = 3
              AND $soFhrCondition
              AND UPPER(COALESCE(c.ref_no, '')) LIKE '% - INGREDIENTS' $recentRawCondition
            ORDER BY c.cash_date DESC, c.ref_no DESC";
        $ingredientsRes = $this->conn->query($ingredientsSql);
        if ($ingredientsRes) {
            while ($row = $ingredientsRes->fetch_assoc()) {
                $refNo = trim((string)($row['ref_no'] ?? ''));
                $soCode = preg_replace('/\s+-\s+Ingredients\s*$/i', '', $refNo);
                if ($soCode === '') $soCode = $refNo;
                $orderKey = $soCode . '|' . (string)($row['cash_date'] ?? '');
                $centralKitchenOrders[$orderKey] = [
                    'so_no' => $soCode,
                    'date' => $row['cash_date'] ?? null,
                    'total' => floatval($row['total'] ?? 0),
                ];
            }
        }

        $centralKitchenOperationalOrders = [];
        $operationalSql = "SELECT c.cash_id, c.cash_date, c.ref_no, c.amount AS total
            FROM cash_flow_daily c
            JOIN category cat ON cat.category_id = c.category_id
            WHERE $baseWhere
              AND cat.type = 'EXPENSE'
              AND cat.category_id <> 3
              AND $soFhrCondition
              AND UPPER(COALESCE(c.ref_no, '')) LIKE '% - OTHER TOOLS'
            ORDER BY c.cash_date DESC, c.ref_no DESC";
        $operationalRes = $this->conn->query($operationalSql);
        if ($operationalRes) {
            while ($row = $operationalRes->fetch_assoc()) {
                $refNo = trim((string)($row['ref_no'] ?? ''));
                $soCode = preg_replace('/\s+-\s+Other tools\s*$/i', '', $refNo);
                if ($soCode === '') $soCode = $refNo;
                $orderKey = $soCode . '|' . (string)($row['cash_date'] ?? '');
                $centralKitchenOperationalOrders[$orderKey] = [
                    'so_no' => $soCode,
                    'date' => $row['cash_date'] ?? null,
                    'total' => floatval($row['total'] ?? 0),
                ];
            }
        }

        $cashOther = [];
        $cashOtherDetails = [];
        $otherSql = "SELECT c.category_id, cat.category_name,
                COALESCE(SUM(c.amount), 0) AS total, COUNT(*) AS transaction_count
            FROM cash_flow_daily c
            JOIN category cat ON cat.category_id = c.category_id
            WHERE $baseWhere
              AND cat.type = 'EXPENSE'
              AND cat.category_id <> 3
              AND c.payment_id = 1
              AND $notSoFhrCondition
            GROUP BY c.category_id, cat.category_name
            ORDER BY total DESC, cat.category_name ASC";
        $otherRes = $this->conn->query($otherSql);
        if ($otherRes) {
            while ($row = $otherRes->fetch_assoc()) {
                $cashOther[] = [
                    'category_id' => intval($row['category_id'] ?? 0),
                    'category_name' => $row['category_name'] ?? 'Lainnya',
                    'total' => floatval($row['total'] ?? 0),
                    'transaction_count' => intval($row['transaction_count'] ?? 0),
                    'transactions' => [],
                ];
            }
        }
        $cashOtherDetailSql = "SELECT c.cash_id, c.category_id, c.cash_date, c.ref_no, c.remarks, c.amount
            FROM cash_flow_daily c
            JOIN category cat ON cat.category_id = c.category_id
            WHERE $baseWhere
              AND cat.type = 'EXPENSE'
              AND cat.category_id <> 3
              AND c.payment_id = 1
              AND $notSoFhrCondition
            ORDER BY c.category_id, c.cash_date DESC, c.cash_id DESC";
        $cashOtherDetailRes = $this->conn->query($cashOtherDetailSql);
        if ($cashOtherDetailRes) {
            while ($row = $cashOtherDetailRes->fetch_assoc()) {
                $categoryId = intval($row['category_id'] ?? 0);
                $description = trim((string)($row['remarks'] ?? ''));
                if ($description === '') $description = trim((string)($row['ref_no'] ?? ''));
                if ($description === '') $description = 'Transaksi operasional';
                $cashOtherDetails[$categoryId][] = [
                    'id' => intval($row['cash_id'] ?? 0),
                    'date' => $row['cash_date'] ?? null,
                    'description' => $description,
                    'amount' => floatval($row['amount'] ?? 0),
                ];
            }
        }
        foreach ($cashOther as &$category) {
            $category['transactions'] = $cashOtherDetails[intval($category['category_id'])] ?? [];
        }
        unset($category);
        $cashOtherTotal = 0.0;
        foreach ($cashOther as $row) $cashOtherTotal += floatval($row['total']);

        $percent = function($amount) use ($nettOmzet) {
            return RollRock_percentage_of($amount, $nettOmzet);
        };
        $items = [
            ['key' => 'central_kitchen_bahan_baku', 'label' => 'Central Kitchen - Bahan Baku (SO-FHR)', 'amount' => $centralKitchenBahanBaku],
            ['key' => 'central_kitchen_operasional', 'label' => 'Central Kitchen - Operasional (SO-FHR)', 'amount' => $centralKitchenOperasional],
            ['key' => 'cash_bahan_baku', 'label' => 'Bahan Baku dari Kas', 'amount' => $cashBahanBaku, 'expandable' => count($cashBahanBakuTransactions) > 0],
            ['key' => 'cash_other', 'label' => 'Pengeluaran Lain dari Kas', 'amount' => $cashOtherTotal, 'expandable' => true],
        ];
        foreach ($items as &$item) $item['percent_nett_omzet'] = $percent($item['amount']);
        unset($item);

        return [
            'success' => 1,
            'period' => ['date_start' => $dateStart, 'date_end' => $dateEnd],
            'nett_omzet' => $nettOmzet,
            'nett_omzet_components' => ['omzet' => $omzet, 'pb1' => $pb1, 'service_charge' => $serviceCharge, 'fee' => $fee],
            'items' => $items,
            'cash_other_by_category' => $cashOther,
            'cash_bahan_baku_transactions' => $cashBahanBakuTransactions,
            'exclude_recent_days' => $excludeRecentDays,
            'central_kitchen_bahan_baku_orders' => array_values($centralKitchenOrders),
            'central_kitchen_operasional_orders' => array_values($centralKitchenOperationalOrders),
        ];
    }

    // Aggregate the manager overview in one query instead of one request per outlet.
    function getPurchaseOverview($outletIds, $dateStart, $dateEnd, $excludeRecentDays = 0)
    {
        $ids = [];
        foreach ((array)$outletIds as $id) {
            $id = intval($id);
            if ($id > 0) $ids[$id] = $id;
        }
        $ids = array_values($ids);
        if (!$ids || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dateStart) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dateEnd)) {
            return ['success' => 0, 'rows' => []];
        }

        $idList = implode(',', $ids);
        $start = $this->conn->real_escape_string($dateStart);
        $end = $this->conn->real_escape_string($dateEnd);
        $excludeRecentDays = intval($excludeRecentDays) > 0 ? 5 : 0;
        $recentRawCondition = $excludeRecentDays > 0 ? RollRock_recent_purchase_sql_condition('c.cash_date', $dateEnd, $excludeRecentDays) : '';
        $so = "(UPPER(COALESCE(c.ref_no, '')) LIKE '%SO-FHR%' OR UPPER(COALESCE(c.remarks, '')) LIKE '%SO-FHR%')";
        $notSo = "(UPPER(COALESCE(c.ref_no, '')) NOT LIKE '%SO-FHR%' AND UPPER(COALESCE(c.remarks, '')) NOT LIKE '%SO-FHR%')";
        $sql = "SELECT c.outlet_id,
            COALESCE(SUM(CASE WHEN cat.category_id = 1 AND cat.type = 'INCOME' THEN c.amount ELSE 0 END), 0) AS sales_base,
            COALESCE(SUM(CASE WHEN cat.category_id = 1 AND cat.type = 'INCOME' THEN COALESCE(c.sub_amount, 0) + COALESCE(c.tax, 0) + COALESCE(c.service_charge, 0) ELSE 0 END), 0) AS omzet,
            COALESCE(SUM(CASE WHEN cat.category_id = 1 THEN c.tax ELSE 0 END), 0) AS pb1,
            COALESCE(SUM(CASE WHEN cat.category_id = 1 THEN c.service_charge ELSE 0 END), 0) AS service_charge,
            COALESCE(SUM(CASE WHEN cat.is_fee = 1 THEN c.amount ELSE 0 END), 0) AS fee,
            COALESCE(SUM(CASE WHEN cat.type = 'EXPENSE' AND cat.category_id = 3 AND c.payment_id = 1 AND $notSo $recentRawCondition THEN c.amount ELSE 0 END), 0) AS cash_raw,
            COALESCE(SUM(CASE WHEN cat.type = 'EXPENSE' AND cat.category_id = 3 AND $so AND UPPER(COALESCE(c.ref_no, '')) LIKE '% - INGREDIENTS' $recentRawCondition THEN c.amount ELSE 0 END), 0) AS central_raw,
            COALESCE(SUM(CASE WHEN cat.type = 'EXPENSE' AND cat.category_id <> 3 AND $so THEN c.amount ELSE 0 END), 0) AS central_operational,
            COALESCE(SUM(CASE WHEN cat.type = 'EXPENSE' AND c.payment_id = 1 AND cat.category_id <> 3 AND $notSo THEN c.amount ELSE 0 END), 0) AS cash_other
            FROM cash_flow_daily c
            JOIN category cat ON cat.category_id = c.category_id
            WHERE c.outlet_id IN ($idList) AND c.cash_date >= '$start' AND c.cash_date <= '$end'
            GROUP BY c.outlet_id";
        $res = $this->conn->query($sql);
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $nett = RollRock_calculate_nett_omzet($row['sales_base'], $row['pb1'], $row['service_charge'], $row['fee']);
                $raw = floatval($row['central_raw']) + floatval($row['cash_raw']);
                $operational = floatval($row['central_operational']) + floatval($row['cash_other']);
                $rows[] = [
                    'outlet_id' => intval($row['outlet_id']),
                    'nett_omzet' => $nett,
                    'raw' => $raw,
                    'operational' => $operational,
                    'raw_percent' => RollRock_percentage_of($raw, $nett),
                    'operational_percent' => RollRock_percentage_of($operational, $nett),
                ];
            }
        }
        return ['success' => 1, 'period' => ['date_start' => $dateStart, 'date_end' => $dateEnd], 'exclude_recent_days' => $excludeRecentDays, 'rows' => $rows];
    }

    function getPurchaseStockAudit($outletId, $dateStart, $dateEnd, $effectiveEnd = null)
    {
        $outletId = intval($outletId);
        $dateStart = trim((string)$dateStart);
        $dateEnd = trim((string)$dateEnd);
        $effectiveEnd = trim((string)($effectiveEnd ?: $dateEnd));
        if ($effectiveEnd < $dateStart || $effectiveEnd > $dateEnd) $effectiveEnd = $dateEnd;

        $empty = [
            'success' => 1,
            'available' => 0,
            'effective_end' => $effectiveEnd,
            'message' => 'Belum ada stok opname pada periode ini.',
        ];
        if (!$this->conn_f || !$this->conn_fe) return $empty;

        $result = $this->getStockUsageDetailRange($outletId, $dateStart, $effectiveEnd);
        if (!$result || $result->num_rows === 0) return $empty;

        $totals = [
            'stok_awal_value' => 0.0,
            'pembelian_value' => 0.0,
            'stok_akhir_value' => 0.0,
            'penggunaan_value' => 0.0,
            'aktual_value' => 0.0,
            'selisih_value' => 0.0,
        ];
        $stockStartDate = null;
        $stockEndDate = null;
        while ($row = $result->fetch_assoc()) {
            $cost = floatval($row['cost_per_unit'] ?? 0);
            $totals['stok_awal_value'] += floatval($row['stok_awal'] ?? 0) * $cost;
            $totals['pembelian_value'] += floatval($row['qty_pembelian'] ?? 0) * $cost;
            $totals['stok_akhir_value'] += floatval($row['stok_akhir'] ?? 0) * $cost;
            $totals['penggunaan_value'] += floatval($row['penggunaan_value'] ?? 0);
            $totals['aktual_value'] += floatval($row['aktual_value'] ?? 0);
            $totals['selisih_value'] += floatval($row['selisih_value'] ?? 0);
            if ($stockStartDate === null && !empty($row['tanggal_stok_awal'])) $stockStartDate = $row['tanggal_stok_awal'];
            if (!empty($row['tanggal_stok_akhir'])) $stockEndDate = $row['tanggal_stok_akhir'];
        }

        $nett = $this->getPurchaseSummary($outletId, $dateStart, $dateEnd);
        $nettOmzet = floatval($nett['nett_omzet'] ?? 0);
        $actualValue = $totals['aktual_value'];
        return [
            'success' => 1,
            'available' => 1,
            'effective_end' => $effectiveEnd,
            'stock_start_date' => $stockStartDate,
            'stock_end_date' => $stockEndDate,
            'totals' => $totals,
            'selisih_percent_actual' => $actualValue != 0 ? ($totals['selisih_value'] / abs($actualValue)) * 100 : 0,
            'selisih_percent_nett_omzet' => $nettOmzet != 0 ? ($totals['selisih_value'] / abs($nettOmzet)) * 100 : 0,
        ];
    }

    function getStockUsageDetailMeta($outletId, $dateStart, $dateEnd)
    {
        $window = $this->getStockWindowForOutletRange($outletId, $dateStart, $dateEnd);
        if (!$window) return null;
        $omz = $this->getOmzetForWindow($outletId, $window['stock_start_datetime'], $window['stock_end_datetime']);
        return [
            'stock_start_datetime' => $window['stock_start_datetime'],
            'stock_end_datetime' => $window['stock_end_datetime'],
            'gross_omzet' => isset($omz['gross_omzet']) ? floatval($omz['gross_omzet']) : 0,
            'nett_omzet' => isset($omz['nett_omzet']) ? floatval($omz['nett_omzet']) : 0,
        ];
    }

    function getStockUsageDetailExtra($outletId, $dateStart, $dateEnd)
    {
        $outletId = intval($outletId);
        if (!$this->conn_f) return null;

        $window = $this->getStockWindowForOutletRange($outletId, $dateStart, $dateEnd);
        $hasStockWindow = ($window != null);

        $syncId = $this->getOutletSyncId($outletId);
        if (!$syncId) return null;

        $startEsc = $this->conn->real_escape_string($dateStart);
        $endDateEsc = $this->conn->real_escape_string($dateEnd);

        $windowStartDt = $hasStockWindow ? $window['stock_start_datetime'] : ($dateStart . " 00:00:00");
        $windowEndDt = $hasStockWindow ? $window['stock_end_datetime'] : ($dateEnd . " 23:59:59");
        $stockEndDtEsc = $this->conn_f->real_escape_string($windowEndDt);

        // Ingredient IDs present on detail table are based on last stock opname within range.
        $stockIdEnd = $hasStockWindow ? intval($window['stock_id_end']) : null;
        $presentIds = [];
        if ($stockIdEnd) {
            $presentRes = $this->conn->query("SELECT ingredient_id FROM stock_count_detail WHERE stock_id = $stockIdEnd");
            if ($presentRes) {
                while ($r = $presentRes->fetch_assoc()) {
                    $presentIds[intval($r['ingredient_id'])] = true;
                }
            }
        }

        // When no stock window exists, "missing" should mean items NOT in recipe-derived ingredients for this outlet.
        $derivedIds = [];
        if (!$stockIdEnd) {
            if ($this->conn_fe) {
                $syncIdEscFe = $this->conn_fe->real_escape_string((string)$syncId);
                $foRes = $this->conn_fe->query("SELECT id FROM outlet WHERE ref_id = $syncIdEscFe LIMIT 1");
                $franchiseeOutletId = null;
                if ($foRes && $foRes->num_rows > 0) $franchiseeOutletId = intval($foRes->fetch_assoc()['id']);

                if ($franchiseeOutletId) {
                    $deriveSql = "
WITH RECURSIVE roots AS (
    SELECT DISTINCT c.recipe_id
    FROM rollrock_franchisee.category_outlet co
    JOIN rollrock_franchisee.catalog_category cc ON cc.id = co.category_id
    JOIN rollrock_franchisee.catalog c ON c.category_id = cc.id
    WHERE co.outlet_id = $franchiseeOutletId
      AND c.is_active IS TRUE
      AND c.is_deleted IS FALSE
      AND c.recipe_id IS NOT NULL
),
rc_tree AS (
    SELECT r.recipe_id AS root_recipe_id, rc.raw_material_id, rc.recipe_id_component
    FROM roots r
    JOIN rollrock_franchisee.recipe_component rc ON rc.recipe_id = r.recipe_id
    UNION ALL
    SELECT t.root_recipe_id, rc2.raw_material_id, rc2.recipe_id_component
    FROM rc_tree t
    JOIN rollrock_franchisee.recipe_component rc2 ON rc2.recipe_id = t.recipe_id_component
)
SELECT DISTINCT rc_tree.raw_material_id as ingredient_id
FROM rc_tree
WHERE rc_tree.raw_material_id IS NOT NULL
";
                    $dRes = $this->conn->query($deriveSql);
                    if ($dRes) {
                        while ($r = $dRes->fetch_assoc()) {
                            $derivedIds[intval($r['ingredient_id'])] = true;
                        }
                    }
                }
            }
        }

        // Purchases map from franchisor sales_order_item (same logic as detail)
        $cols = $this->detectFranchisorSalesOrderItemCols();
        $qtyCol = $cols['quantity_delivered'] ? 'soi.quantity_delivered' : 'soi.quantity_ordered';

        if ($cols['catalog_id']) {
            $purchaseSql = "
                SELECT
                    soi.catalog_id as ingredient_id,
                    SUM($qtyCol * COALESCE(c.usable_weight, 1)) as qty_pembelian,
                    SUM(($qtyCol * COALESCE(c.usable_weight, 1)) * (COALESCE(c.unit_price,0)/NULLIF(COALESCE(c.usable_weight,0),0))) as value_pembelian
                FROM sales_order so
                JOIN sales_order_item soi ON so.id = soi.order_id
                LEFT JOIN catalog c ON c.id = soi.catalog_id
                WHERE so.outlet_id = $syncId
                    AND so.shipping_date >= '$startEsc'
                    AND so.shipping_date <= '$endDateEsc'
                GROUP BY soi.catalog_id
            ";
        } else {
            $purchaseSql = "
                SELECT
                    c.id as ingredient_id,
                    SUM($qtyCol * COALESCE(c.usable_weight, 1)) as qty_pembelian,
                    SUM(($qtyCol * COALESCE(c.usable_weight, 1)) * (COALESCE(c.unit_price,0)/NULLIF(COALESCE(c.usable_weight,0),0))) as value_pembelian
                FROM sales_order so
                JOIN sales_order_item soi ON so.id = soi.order_id
                LEFT JOIN catalog c ON c.item_id = soi.item_id
                WHERE so.outlet_id = $syncId
                    AND so.shipping_date >= '$startEsc'
                    AND so.shipping_date <= '$endDateEsc'
                GROUP BY c.id
            ";
        }

        $purchaseRes = $this->conn_f->query($purchaseSql);
        $missing = [];
        $totIn = 0.0;
        $totOut = 0.0;
        if ($purchaseRes) {
            $ids = [];
            $rows = [];
            while ($r = $purchaseRes->fetch_assoc()) {
                $iid = intval($r['ingredient_id']);
                $qty = floatval($r['qty_pembelian']);
                $val = floatval($r['value_pembelian']);
                $rows[$iid] = ['ingredient_id' => $iid, 'qty_pembelian' => $qty, 'value_pembelian' => $val, 'ingredient_name' => ''];
                $ids[] = $iid;
                if ($stockIdEnd) {
                    if (isset($presentIds[$iid])) $totIn += $val;
                    else $totOut += $val;
                } else {
                    if (isset($derivedIds[$iid])) $totIn += $val;
                    else $totOut += $val;
                }
            }
            if (count($ids) > 0) {
                $idList = implode(',', array_map('intval', $ids));
                $nameRes = $this->conn_f->query("SELECT id, name FROM catalog WHERE id IN ($idList)");
                $nameMap = [];
                if ($nameRes) {
                    while ($nr = $nameRes->fetch_assoc()) {
                        $nameMap[intval($nr['id'])] = $nr['name'];
                    }
                }
                $supplierAllVarianValue = 0.0;
                $supplierAllVarianIsOutside = false;
                $supplierAllVarianId = null;
                $supplierAllVarianName = null;
                foreach ($rows as $iid => $row) {
                    $row['ingredient_name'] = isset($nameMap[$iid]) ? $nameMap[$iid] : '';
                    $n = trim((string)$row['ingredient_name']);
                    // Match loosely to avoid naming variance
                    if ($n !== '' && stripos($n, 'all varian sayuran') !== false && stripos($n, '/ pcs') !== false) {
                        $supplierAllVarianId = $iid;
                        $supplierAllVarianValue = floatval($row['value_pembelian']);
                        if ($stockIdEnd) {
                            $supplierAllVarianIsOutside = !isset($presentIds[$iid]);
                        } else {
                            // treat supplier item as part of "ingredients bucket" when no stock table exists
                            $supplierAllVarianIsOutside = false;
                            if (!isset($derivedIds[$iid])) {
                                $totIn += $supplierAllVarianValue;
                                $totOut -= $supplierAllVarianValue;
                            }
                        }
                        $supplierAllVarianName = $n;
                    }
                    if ($stockIdEnd) {
                        if (!isset($presentIds[$iid])) $missing[] = $row;
                    } else {
                        $isSupplier = ($supplierAllVarianId !== null && intval($supplierAllVarianId) === intval($iid));
                        if (!$isSupplier && !isset($derivedIds[$iid])) $missing[] = $row;
                    }
                }
            }
        }

        // Shipping charges total for those sales orders
        $shipSql = "
            SELECT COALESCE(SUM(shipping_charges),0) as shipping_total
            FROM sales_order
            WHERE outlet_id = $syncId
                AND shipping_date >= '$startEsc'
                AND shipping_date <= '$endDateEsc'
        ";
        $shipRes = $this->conn_f->query($shipSql);
        $shippingTotal = 0.0;
        if ($shipRes && $shipRes->num_rows > 0) {
            $shippingTotal = floatval($shipRes->fetch_assoc()['shipping_total']);
        }

        // Purchases recorded in outlet cashflow (Bahan Baku category, excluding SO-FHR)
        $pembelianOutlet = $this->computePembelianStockDiOutlet($outletId, $windowStartDt, $windowEndDt);

        // Sort missing by value desc
        usort($missing, function($a, $b) {
            if ($a['value_pembelian'] == $b['value_pembelian']) return 0;
            return ($a['value_pembelian'] < $b['value_pembelian']) ? 1 : -1;
        });

        return [
            'sql' => [
                'purchase_sql' => $purchaseSql,
                'shipping_sql' => $shipSql,
            ],
            'window' => [
                'mode' => $hasStockWindow ? 'stock_window' : 'filter_range',
                'start_datetime' => $windowStartDt,
                'end_datetime' => $windowEndDt,
            ],
            'totals' => [
                'purchases_value_in_table' => $totIn,
                'purchases_value_outside_table' => $totOut,
                'supplier_all_varian_value' => isset($supplierAllVarianValue) ? $supplierAllVarianValue : 0,
                'supplier_all_varian_is_outside' => isset($supplierAllVarianIsOutside) ? $supplierAllVarianIsOutside : false,
                'supplier_all_varian_name' => isset($supplierAllVarianName) ? $supplierAllVarianName : null,
                'purchases_value_outside_excl_supplier' => isset($supplierAllVarianIsOutside) && $supplierAllVarianIsOutside ? ($totOut - $supplierAllVarianValue) : $totOut,
                'shipping_charges_total' => $shippingTotal,
                'pembelian_stock_di_outlet' => $pembelianOutlet,
            ],
            'missing_purchases' => $missing,
        ];
    }

    function getIngredientUsageBreakdown($outletId, $dateStart, $dateEnd, $ingredientId)
    {
        if (!$this->conn_fe) return $this->conn->query("SELECT 0 as id WHERE 1=0");

        $outletId = intval($outletId);
        $ingredientId = intval($ingredientId);
        $ingredientName = null;
        if (func_num_args() >= 5) {
            $ingredientName = func_get_arg(4);
        }

        if ($ingredientId <= 0 && $ingredientName) {
            if ($this->conn_f) {
                $nameEsc = $this->conn_f->real_escape_string($ingredientName);
                $res = $this->conn_f->query("SELECT id FROM catalog WHERE name = '$nameEsc' LIMIT 1");
                if ($res && $res->num_rows > 0) {
                    $row = $res->fetch_assoc();
                    $ingredientId = intval($row['id']);
                }
            }
        }
        if ($ingredientId <= 0) return $this->conn->query("SELECT 0 as id WHERE 1=0");

        $syncId = $this->getOutletSyncId($outletId);
        if (!$syncId) return $this->conn->query("SELECT 0 as id WHERE 1=0");

        $window = $this->getStockWindowForOutletRange($outletId, $dateStart, $dateEnd);
        if (!$window) return $this->conn->query("SELECT 0 as id WHERE 1=0");

        $menuRows = $this->fetchMenuSalesCountsWithNames($syncId, $window['stock_start_datetime'], $window['stock_end_datetime']);
        $qtyCol = $this->detectRecipeComponentQtyColumn();
        $recipeBatchInfo = $this->detectRecipeTableAndBatchColumn();
        $batchMemo = [];
        $memo = [];
        $visiting = [];

        $outRows = [];
        foreach ($menuRows as $row) {
            $menuItemId = intval($row['menu_item_id']);
            $menuQty = floatval($row['menu_qty']);
            if ($menuQty <= 0) continue;

            $recipeMap = $this->fetchMenuRecipeLinks([$menuItemId]);
            if (!isset($recipeMap[$menuItemId]) || !$recipeMap[$menuItemId]) continue;
            $recipeId = intval($recipeMap[$menuItemId]);

            $perUnit = $this->computeRecipeRawMaterialsPerUnit($recipeId, $qtyCol, $recipeBatchInfo, $batchMemo, $memo, $visiting);
            $qtyPerMenu = isset($perUnit[$ingredientId]) ? floatval($perUnit[$ingredientId]) : 0.0;
            if ($qtyPerMenu == 0.0) continue;

            $outRows[] = [
                'menu_item_id' => $menuItemId,
                'menu_name' => $this->conn->real_escape_string($row['menu_name']),
                'menu_qty' => $menuQty,
                'recipe_id' => $recipeId,
                'ingredient_id' => $ingredientId,
                'qty_per_menu' => $qtyPerMenu,
                'total_used' => $qtyPerMenu * $menuQty,
                'stock_start_datetime' => $this->conn->real_escape_string($window['stock_start_datetime']),
                'stock_end_datetime' => $this->conn->real_escape_string($window['stock_end_datetime']),
            ];
        }

        if (count($outRows) === 0) {
            return $this->conn->query("SELECT 0 as id WHERE 1=0");
        }

        $union = [];
        foreach ($outRows as $r) {
            $union[] = "SELECT ".$r['menu_item_id']." as menu_item_id, '".$r['menu_name']."' as menu_name, ".floatval($r['menu_qty'])." as menu_qty, ".$r['recipe_id']." as recipe_id, ".$r['ingredient_id']." as ingredient_id, ".floatval($r['qty_per_menu'])." as qty_per_menu, ".floatval($r['total_used'])." as total_used, '".$r['stock_start_datetime']."' as stock_start_datetime, '".$r['stock_end_datetime']."' as stock_end_datetime";
        }
        $sql = implode(" UNION ALL ", $union) . " ORDER BY total_used DESC";
        return $this->conn->query($sql);
    }

    function debugIngredientUsageBreakdown($outletId, $dateStart, $dateEnd, $ingredientId, $asText = false)
    {
        $outletId = intval($outletId);
        $ingredientId = intval($ingredientId);

        $dbg = [
            'success' => 1,
            'outlet_id' => $outletId,
            'ingredient_id' => $ingredientId,
            'date_start' => $dateStart,
            'date_end' => $dateEnd,
            'context' => [],
            'counts' => [],
            'sql' => [],
        ];

        if (!$this->conn_fe) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_FRANCHISEE_CONNECTION';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        $syncId = $this->getOutletSyncId($outletId);
        $dbg['context']['sync_id'] = $syncId;
        if (!$syncId) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_SYNC_ID';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        $window = $this->getStockWindowForOutletRange($outletId, $dateStart, $dateEnd);
        $dbg['context']['stock_window'] = $window;
        if (!$window) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_STOCK_WINDOW';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        $cols = $this->detectFranchiseeSalesOrderItemCols();
        $dbg['context']['franchisee_sales_order_item_cols'] = $cols;
        $qtyCol = $cols['quantity'] ? 'soi.quantity' : ($cols['quantity_ordered'] ? 'soi.quantity_ordered' : null);
        $dbg['context']['franchisee_qty_col'] = $qtyCol;

        $startEsc = $this->conn_fe->real_escape_string($window['stock_start_datetime']);
        $endEsc = $this->conn_fe->real_escape_string($window['stock_end_datetime']);
        $dbg['sql']['menu_sales'] = "
            SELECT soi.catalog_id as menu_item_id, SUM($qtyCol) as menu_qty
            FROM sales_order so
            JOIN sales_order_item soi ON soi.order_id = so.id
            LEFT JOIN sales_session ss ON ss.id = so.session_id
            LEFT JOIN outlet o ON o.id = ss.outlet_id
            WHERE o.ref_id = $syncId
                AND so.ordered_at >= '$startEsc'
                AND so.ordered_at < '$endEsc'
                AND (so.status = 'completed' OR so.status = 'finished')
            GROUP BY soi.catalog_id
        ";

        $dbg['sql']['recipe_links_catalog'] = "SELECT id as menu_item_id, recipe_id FROM catalog WHERE id IN (<MENU_IDS>) AND recipe_id IS NOT NULL";
        $dbg['sql']['recipe_components_per_recipe'] = "SELECT raw_material_id, recipe_id_component, <qty_col> as qty FROM recipe_component WHERE recipe_id = <RECIPE_ID>";

        $rcQtyCol = $this->detectRecipeComponentQtyColumn();
        $dbg['context']['recipe_component_qty_col'] = $rcQtyCol;

        if ($asText) {
            $lines = [];
            $lines[] = "=== context ===";
            $lines[] = json_encode($dbg['context'], JSON_PRETTY_PRINT);
            $lines[] = "=== sql ===";
            foreach ($dbg['sql'] as $k => $v) {
                $lines[] = "\n-- $k --\n" . trim($v) . "\n";
            }
            return implode("\n", $lines);
        }

        return $dbg;
    }

    function getMenuIngredientUsage($outletId, $dateStart, $dateEnd)
    {
        if (!$this->conn_fe) return [];

        $outletId = intval($outletId);
        $syncId = $this->getOutletSyncId($outletId);
        if (!$syncId) return [];

        $window = $this->getStockWindowForOutletRange($outletId, $dateStart, $dateEnd);
        if (!$window) return [];

        $menuRows = $this->fetchMenuSalesCountsWithNames($syncId, $window['stock_start_datetime'], $window['stock_end_datetime']);
        if (count($menuRows) === 0) return [];

        // Map menu -> recipe_id (catalog.recipe_id)
        $menuIds = array_map(function($r){ return intval($r['menu_item_id']); }, $menuRows);
        $menuToRecipe = $this->fetchMenuRecipeLinks($menuIds);

        $rcQtyCol = $this->detectRecipeComponentQtyColumn();
        $recipeBatchInfo = $this->detectRecipeTableAndBatchColumn();
        $batchMemo = [];
        $memo = [];
        $visiting = [];

        $menusOut = [];
        $allIngredientIds = [];

        foreach ($menuRows as $row) {
            $menuItemId = intval($row['menu_item_id']);
            $menuQty = floatval($row['menu_qty']);
            if ($menuQty <= 0) continue;

            $recipeId = isset($menuToRecipe[$menuItemId]) ? intval($menuToRecipe[$menuItemId]) : 0;
            $ingredients = [];
            $missingReason = null;

            if (!$recipeId) {
                $missingReason = 'NO_RECIPE_ID';
            } else {
                $perUnit = $this->computeRecipeRawMaterialsPerUnit($recipeId, $rcQtyCol, $recipeBatchInfo, $batchMemo, $memo, $visiting);
                if (count($perUnit) === 0) {
                    $missingReason = 'NO_INGREDIENTS_DERIVED';
                } else {
                    foreach ($perUnit as $rid => $qtyPerMenu) {
                        $rid = intval($rid);
                        $totalUsed = floatval($qtyPerMenu) * $menuQty;
                        $ingredients[$rid] = [
                            'ingredient_id' => $rid,
                            'ingredient_name' => '',
                            'qty_used' => $totalUsed,
                        ];
                        $allIngredientIds[$rid] = true;
                    }
                }
            }

            $menusOut[] = [
                'menu_item_id' => $menuItemId,
                'menu_name' => $row['menu_name'],
                'qty_sold' => $menuQty,
                'recipe_id' => $recipeId,
                'ingredients' => array_values($ingredients),
                'missing_reason' => $missingReason,
            ];
        }

        // Fill ingredient names from rollrock_franchisor.catalog if available, else franchisee.catalog
        $nameMap = [];
        $ingredientIds = array_keys($allIngredientIds);
        if (count($ingredientIds) > 0) {
            $idList = implode(',', array_map('intval', $ingredientIds));
            if ($this->conn_f) {
                $res = $this->conn_f->query("SELECT id, name FROM catalog WHERE id IN ($idList)");
                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        $nameMap[intval($r['id'])] = $r['name'];
                    }
                }
            }
            if (count($nameMap) === 0) {
                $res = $this->conn_fe->query("SELECT id, name FROM catalog WHERE id IN ($idList)");
                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        $nameMap[intval($r['id'])] = $r['name'];
                    }
                }
            }
        }

        foreach ($menusOut as &$m) {
            foreach ($m['ingredients'] as &$ing) {
                $iid = intval($ing['ingredient_id']);
                if (isset($nameMap[$iid])) $ing['ingredient_name'] = $nameMap[$iid];
            }
            unset($ing);
        }
        unset($m);

        // Sort menus by qty_sold desc
        usort($menusOut, function($a, $b){
            if ($a['qty_sold'] == $b['qty_sold']) return 0;
            return ($a['qty_sold'] < $b['qty_sold']) ? 1 : -1;
        });

        return $menusOut;
    }

    function debugMenuIngredientUsage($outletId, $dateStart, $dateEnd, $asText = false)
    {
        $outletId = intval($outletId);
        $dbg = [
            'success' => 1,
            'outlet_id' => $outletId,
            'date_start' => $dateStart,
            'date_end' => $dateEnd,
            'context' => [],
            'counts' => [],
            'sql' => [],
        ];

        if (!$this->conn_fe) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_FRANCHISEE_CONNECTION';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        $syncId = $this->getOutletSyncId($outletId);
        $dbg['context']['sync_id'] = $syncId;
        if (!$syncId) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_SYNC_ID';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        $window = $this->getStockWindowForOutletRange($outletId, $dateStart, $dateEnd);
        $dbg['context']['stock_window'] = $window;
        if (!$window) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_STOCK_WINDOW';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        $cols = $this->detectFranchiseeSalesOrderItemCols();
        $dbg['context']['franchisee_sales_order_item_cols'] = $cols;
        $qtyCol = $cols['quantity'] ? 'soi.quantity' : ($cols['quantity_ordered'] ? 'soi.quantity_ordered' : null);
        $dbg['context']['franchisee_qty_col'] = $qtyCol;

        $startEsc = $this->conn_fe->real_escape_string($window['stock_start_datetime']);
        $endEsc = $this->conn_fe->real_escape_string($window['stock_end_datetime']);
        $dbg['sql']['menu_sales'] = "
            SELECT soi.catalog_id as menu_item_id, SUM($qtyCol) as menu_qty
            FROM sales_order so
            JOIN sales_order_item soi ON soi.order_id = so.id
            LEFT JOIN sales_session ss ON ss.id = so.session_id
            LEFT JOIN outlet o ON o.id = ss.outlet_id
            WHERE o.ref_id = $syncId
                AND so.ordered_at >= '$startEsc'
                AND so.ordered_at < '$endEsc'
                AND (so.status = 'completed' OR so.status = 'finished')
            GROUP BY soi.catalog_id
        ";
        $dbg['sql']['menu_recipe_ids'] = "SELECT id as menu_item_id, recipe_id FROM catalog WHERE id IN (<MENU_IDS>) AND recipe_id IS NOT NULL";
        $dbg['sql']['recipe_components_per_recipe'] = "SELECT raw_material_id, recipe_id_component, <qty_col> as qty FROM recipe_component WHERE recipe_id = <RECIPE_ID>";

        $dbg['context']['recipe_component_qty_col'] = $this->detectRecipeComponentQtyColumn();

        if ($asText) {
            $lines = [];
            $lines[] = "=== context ===";
            $lines[] = json_encode($dbg['context'], JSON_PRETTY_PRINT);
            $lines[] = "=== sql ===";
            foreach ($dbg['sql'] as $k => $v) {
                $lines[] = "\n-- $k --\n" . trim($v) . "\n";
            }
            return implode("\n", $lines);
        }

        return $dbg;
    }

    function getStockUsageDetailRange($outletId, $dateStart, $dateEnd)
    {
        if (!$this->conn_f || !$this->conn_fe) {
            return $this->conn->query("SELECT 0 as id WHERE 1=0");
        }

        $outletId = intval($outletId);
        $startEsc = $this->conn->real_escape_string($dateStart);
        $endEsc = $this->conn->real_escape_string($dateEnd);

        $stockIdEnd = $this->getLastStockIdInRange($outletId, $dateStart, $dateEnd);
        $stockIdStart = $this->getFirstStockIdInRange($outletId, $dateStart, $dateEnd);
        if (!$stockIdEnd || !$stockIdStart) {
            return $this->conn->query("SELECT 0 as id WHERE 1=0");
        }

        $stockEndDt = $this->getStockEndDateTime($stockIdEnd);
        if (!$stockEndDt) {
            return $this->conn->query("SELECT 0 as id WHERE 1=0");
        }
        $stockStartDt = $this->getStockEndDateTime($stockIdStart);
        if (!$stockStartDt) {
            return $this->conn->query("SELECT 0 as id WHERE 1=0");
        }
        $stockEndDtEsc = $this->conn_f->real_escape_string($stockEndDt);
        $stockStartDate = $this->getStockDateOnly($stockIdStart);
        $stockEndDate = $this->getStockDateOnly($stockIdEnd);

        $syncId = $this->getOutletSyncId($outletId);
        if (!$syncId) {
            return $this->conn->query("SELECT 0 as id WHERE 1=0");
        }

        // Actual usage by recipe (based on franchisee sales + recipe components)
        $actualByRecipe = [];
        $menuSales = $this->fetchMenuSalesCounts($syncId, $stockStartDt, $stockEndDt);
        if (count($menuSales) > 0) {
            $menuToRecipe = $this->fetchMenuRecipeLinks(array_keys($menuSales));
            $qtyCol = $this->detectRecipeComponentQtyColumn();
            $recipeBatchInfo = $this->detectRecipeTableAndBatchColumn();
            $batchMemo = [];
            $memo = [];
            $visiting = [];
            foreach ($menuSales as $menuItemId => $menuQty) {
                if (!isset($menuToRecipe[$menuItemId])) continue;
                $recipeId = $menuToRecipe[$menuItemId];
                if (!$recipeId) continue;
                $perUnit = $this->computeRecipeRawMaterialsPerUnit($recipeId, $qtyCol, $recipeBatchInfo, $batchMemo, $memo, $visiting);
                foreach ($perUnit as $rid => $qtyPerMenu) {
                    if (!isset($actualByRecipe[$rid])) $actualByRecipe[$rid] = 0.0;
                    $actualByRecipe[$rid] += ($qtyPerMenu * $menuQty);
                }
            }
        }

        $cols = $this->detectFranchisorSalesOrderItemCols();
        $qtyCol = $cols['quantity_delivered'] ? 'soi.quantity_delivered' : 'soi.quantity_ordered';

        // Build purchase subquery (in franchisor DB)
        if ($cols['catalog_id']) {
            $purchaseSub = "
                SELECT
                    soi.catalog_id as ingredient_id,
                    SUM($qtyCol * COALESCE(c.usable_weight, 1)) as qty_pembelian
                FROM sales_order so
                JOIN sales_order_item soi ON so.id = soi.order_id
                LEFT JOIN catalog c ON c.id = soi.catalog_id
                WHERE so.outlet_id = $syncId
                    AND so.shipping_date >= '$startEsc'
                    AND so.shipping_date <= '$stockEndDtEsc'
                GROUP BY soi.catalog_id
            ";
        } else {
            // Fallback: use item_id -> catalog.item_id mapping
            $purchaseSub = "
                SELECT
                    c.id as ingredient_id,
                    SUM($qtyCol * COALESCE(c.usable_weight, 1)) as qty_pembelian
                FROM sales_order so
                JOIN sales_order_item soi ON so.id = soi.order_id
                LEFT JOIN catalog c ON c.item_id = soi.item_id
                WHERE so.outlet_id = $syncId
                    AND so.shipping_date >= '$startEsc'
                    AND so.shipping_date <= '$stockEndDtEsc'
                GROUP BY c.id
            ";
        }

        // Materialize purchases in admin connection using a temp table-like subquery via fetch + insert is heavy;
        // simplest: fetch ending stock rows from admin DB and enrich purchases with a second query in franchisor DB.
        // Here: do it in PHP for now (still returns a mysqli_result-compatible in-memory table via UNION ALL).

        $endRes = $this->conn->query("
            SELECT
                d.ingredient_id,
                d.stock as stok_akhir
            FROM stock_count_detail d
            WHERE d.stock_id = ".intval($stockIdEnd)."
        ");
        $startRes = $this->conn->query("
            SELECT
                d.ingredient_id,
                d.stock as stok_awal
            FROM stock_count_detail d
            WHERE d.stock_id = ".intval($stockIdStart)."
        ");

        $startStockMap = [];
        if ($startRes) {
            while ($r = $startRes->fetch_assoc()) {
                $startStockMap[intval($r['ingredient_id'])] = floatval($r['stok_awal']);
            }
        }

        $purchaseMap = [];
        $pRes = $this->conn_f->query($purchaseSub);
        if ($pRes) {
            while ($r = $pRes->fetch_assoc()) {
                $purchaseMap[intval($r['ingredient_id'])] = floatval($r['qty_pembelian']);
            }
        }

        $ids = [];
        if ($endRes) {
            while ($r = $endRes->fetch_assoc()) {
                $ids[] = intval($r['ingredient_id']);
            }
            $endRes->data_seek(0);
        }

        $nameMap = [];
        $costMap = [];
        if (count($ids) > 0) {
            $idList = implode(',', array_map('intval', $ids));
            $cRes = $this->conn_f->query("SELECT id, name, unit_price, usable_weight FROM catalog WHERE id IN ($idList)");
            if ($cRes) {
                while ($r = $cRes->fetch_assoc()) {
                    $cid = intval($r['id']);
                    $nameMap[$cid] = $r['name'];
                    $unitPrice = isset($r['unit_price']) ? floatval($r['unit_price']) : 0.0;
                    $usableWeight = isset($r['usable_weight']) ? floatval($r['usable_weight']) : 0.0;
                    // cost per fraction unit (e.g. per gram) when usable_weight available; fallback to unit_price
                    $costMap[$cid] = ($usableWeight > 0) ? ($unitPrice / $usableWeight) : $unitPrice;
                }
            }
        }

        $rows = [];
        if ($endRes) {
            while ($r = $endRes->fetch_assoc()) {
                $iid = intval($r['ingredient_id']);
                $stokAwal = isset($startStockMap[$iid]) ? floatval($startStockMap[$iid]) : 0.0;
                $qtyPembelian = isset($purchaseMap[$iid]) ? floatval($purchaseMap[$iid]) : 0.0;
                $stokAkhir = isset($r['stok_akhir']) ? floatval($r['stok_akhir']) : floatval($r['stok_akhir']);
                $aktualResep = isset($actualByRecipe[$iid]) ? floatval($actualByRecipe[$iid]) : 0.0;
                $penggunaanQty = $stokAwal + $qtyPembelian - $stokAkhir;
                $selisihQty = $penggunaanQty - $aktualResep;
                $costPerUnit = isset($costMap[$iid]) ? floatval($costMap[$iid]) : 0.0;

                $rows[] = [
                    'ingredient_id' => $iid,
                    'ingredient_name' => isset($nameMap[$iid]) ? $this->conn->real_escape_string($nameMap[$iid]) : '',
                    'qty_pembelian' => $qtyPembelian,
                    'stok_awal' => $stokAwal,
                    'stok_akhir' => $stokAkhir,
                    'aktual_resep' => $aktualResep,
                    'penggunaan_qty' => $penggunaanQty,
                    'selisih_qty' => $selisihQty,
                    'cost_per_unit' => $costPerUnit,
                    'penggunaan_value' => $penggunaanQty * $costPerUnit,
                    'aktual_value' => $aktualResep * $costPerUnit,
                    'selisih_value' => $selisihQty * $costPerUnit,
                    'tanggal_stok_awal' => $stockStartDate ? $this->conn->real_escape_string($stockStartDate) : '',
                    'tanggal_stok_akhir' => $stockEndDate ? $this->conn->real_escape_string($stockEndDate) : '',
                ];
            }
        }

        if (count($rows) === 0) {
            return $this->conn->query("SELECT 0 as id WHERE 1=0");
        }

        $unionParts = [];
        foreach ($rows as $row) {
            $unionParts[] = "SELECT ".$row['ingredient_id']." as ingredient_id, '".$row['ingredient_name']."' as ingredient_name, '".($row['tanggal_stok_awal'])."' as tanggal_stok_awal, ".floatval($row['stok_awal'])." as stok_awal, '".($row['tanggal_stok_akhir'])."' as tanggal_stok_akhir, ".floatval($row['qty_pembelian'])." as qty_pembelian, ".floatval($row['stok_akhir'])." as stok_akhir, ".floatval($row['aktual_resep'])." as aktual_resep, ".floatval($row['penggunaan_qty'])." as penggunaan_qty, ".floatval($row['selisih_qty'])." as selisih_qty, ".floatval($row['cost_per_unit'])." as cost_per_unit, ".floatval($row['penggunaan_value'])." as penggunaan_value, ".floatval($row['aktual_value'])." as aktual_value, ".floatval($row['selisih_value'])." as selisih_value";
        }
        $sql = implode(" UNION ALL ", $unionParts) . " ORDER BY ingredient_name";
        return $this->conn->query($sql);
    }

    function debugStockUsageDetailRange($outletId, $dateStart, $dateEnd, $asText = false)
    {
        $outletId = intval($outletId);

        $dbg = [
            'success' => 1,
            'outlet_id' => $outletId,
            'date_start' => $dateStart,
            'date_end' => $dateEnd,
            'context' => [],
            'counts' => [],
            'sql' => [],
            'warnings' => [],
        ];

        if (!$this->conn_f) $dbg['warnings'][] = 'NO_FRANCHISOR_CONNECTION';
        if (!$this->conn_fe) $dbg['warnings'][] = 'NO_FRANCHISEE_CONNECTION';
        if (!$this->conn_f || !$this->conn_fe) {
            $dbg['success'] = 0;
            $dbg['error'] = 'MISSING_CONNECTION';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        // Resolve outlet sync_id
        $dbg['sql']['outlet_sync'] = "SELECT sync_id FROM outlet WHERE id = $outletId LIMIT 1";
        $syncId = $this->getOutletSyncId($outletId);
        $dbg['context']['sync_id'] = $syncId;
        if (!$syncId) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_SYNC_ID';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        // Stock start/end ids
        $dbg['sql']['stock_start_id'] = "SELECT stock_id FROM stock_count WHERE outlet_id=$outletId AND COALESCE(date_of_stock_taking, stock_date) >= '".$this->conn->real_escape_string($dateStart)."' AND COALESCE(date_of_stock_taking, stock_date) <= '".$this->conn->real_escape_string($dateEnd)."' ORDER BY CONCAT(COALESCE(date_of_stock_taking, stock_date),' ',COALESCE(time_of_stock_taking,'00:00:00')) ASC LIMIT 1";
        $dbg['sql']['stock_end_id'] = "SELECT stock_id FROM stock_count WHERE outlet_id=$outletId AND COALESCE(date_of_stock_taking, stock_date) >= '".$this->conn->real_escape_string($dateStart)."' AND COALESCE(date_of_stock_taking, stock_date) <= '".$this->conn->real_escape_string($dateEnd)."' ORDER BY CONCAT(COALESCE(date_of_stock_taking, stock_date),' ',COALESCE(time_of_stock_taking,'00:00:00')) DESC LIMIT 1";

        $stockIdStart = $this->getFirstStockIdInRange($outletId, $dateStart, $dateEnd);
        $stockIdEnd = $this->getLastStockIdInRange($outletId, $dateStart, $dateEnd);
        $dbg['context']['stock_id_start'] = $stockIdStart;
        $dbg['context']['stock_id_end'] = $stockIdEnd;
        if (!$stockIdStart || !$stockIdEnd) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_STOCK_IN_RANGE';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        // Stock datetimes
        $dbg['sql']['stock_start_dt'] = "SELECT CONCAT(COALESCE(date_of_stock_taking, stock_date),' ',COALESCE(time_of_stock_taking,'00:00:00')) as stock_datetime FROM stock_count WHERE stock_id=$stockIdStart LIMIT 1";
        $dbg['sql']['stock_end_dt'] = "SELECT CONCAT(COALESCE(date_of_stock_taking, stock_date),' ',COALESCE(time_of_stock_taking,'00:00:00')) as stock_datetime FROM stock_count WHERE stock_id=$stockIdEnd LIMIT 1";
        $stockStartDt = $this->getStockEndDateTime($stockIdStart);
        $stockEndDt = $this->getStockEndDateTime($stockIdEnd);
        $dbg['context']['stock_start_datetime'] = $stockStartDt;
        $dbg['context']['stock_end_datetime'] = $stockEndDt;
        if (!$stockStartDt || !$stockEndDt) {
            $dbg['success'] = 0;
            $dbg['error'] = 'NO_STOCK_DATETIME';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        // Franchisee sales order item columns + qty col
        $soiCols = $this->detectFranchiseeSalesOrderItemCols();
        $dbg['context']['franchisee_sales_order_item_cols'] = $soiCols;
        $qtyCol = $soiCols['quantity'] ? 'soi.quantity' : ($soiCols['quantity_ordered'] ? 'soi.quantity_ordered' : null);
        $dbg['context']['franchisee_qty_col'] = $qtyCol;
        if (!$soiCols['catalog_id'] || !$qtyCol) {
            $dbg['success'] = 0;
            $dbg['error'] = 'FRANCHISEE_SALES_ORDER_ITEM_SCHEMA_UNSUPPORTED';
            return $asText ? print_r($dbg, true) : $dbg;
        }

        // Sales aggregation query
        $startEsc = $this->conn_fe->real_escape_string($stockStartDt);
        $endEsc = $this->conn_fe->real_escape_string($stockEndDt);
        $dbg['sql']['menu_sales'] = "
            SELECT soi.catalog_id as menu_item_id, SUM($qtyCol) as menu_qty
            FROM sales_order so
            JOIN sales_order_item soi ON soi.order_id = so.id
            LEFT JOIN sales_session ss ON ss.id = so.session_id
            LEFT JOIN outlet o ON o.id = ss.outlet_id
            WHERE o.ref_id = $syncId
                AND so.ordered_at >= '$startEsc'
                AND so.ordered_at < '$endEsc'
                AND (so.status = 'completed' OR so.status = 'finished')
            GROUP BY soi.catalog_id
        ";
        $menuSales = $this->fetchMenuSalesCounts($syncId, $stockStartDt, $stockEndDt);
        $dbg['counts']['menu_items_sold'] = count($menuSales);

        // Recipe link query (catalog -> recipe_id)
        $dbg['sql']['recipe_links_catalog'] = (count($menuSales) > 0)
            ? ("SELECT id as menu_item_id, recipe_id FROM catalog WHERE id IN (" . implode(',', array_map('intval', array_keys($menuSales))) . ") AND recipe_id IS NOT NULL")
            : null;
        $menuToRecipe = $this->fetchMenuRecipeLinks(array_keys($menuSales));
        $dbg['counts']['menu_recipe_links'] = count($menuToRecipe);

        // Recipe component qty column detection
        $rcQtyCol = $this->detectRecipeComponentQtyColumn();
        $dbg['context']['recipe_component_qty_col'] = $rcQtyCol;
        $recipeBatchInfo = $this->detectRecipeTableAndBatchColumn();
        $dbg['context']['recipe_batch_info'] = $recipeBatchInfo;
        $dbg['sql']['recipe_batch_lookup'] = ($recipeBatchInfo['table'] && $recipeBatchInfo['batch_col'])
            ? ("SELECT ".$recipeBatchInfo['batch_col']." as batch_qty FROM ".$recipeBatchInfo['table']." WHERE id = <RECIPE_ID> LIMIT 1")
            : null;

        // Compute actual map counts
        $actualByRecipe = [];
        if (count($menuSales) > 0 && count($menuToRecipe) > 0) {
            $batchMemo = [];
            $memo = [];
            $visiting = [];
            foreach ($menuSales as $menuItemId => $menuQty) {
                if (!isset($menuToRecipe[$menuItemId])) continue;
                $recipeId = $menuToRecipe[$menuItemId];
                if (!$recipeId) continue;
                $perUnit = $this->computeRecipeRawMaterialsPerUnit($recipeId, $rcQtyCol, $recipeBatchInfo, $batchMemo, $memo, $visiting);
                foreach ($perUnit as $rid => $qtyPerMenu) {
                    if (!isset($actualByRecipe[$rid])) $actualByRecipe[$rid] = 0.0;
                    $actualByRecipe[$rid] += ($qtyPerMenu * $menuQty);
                }
            }
        }
        $dbg['counts']['actual_ingredients_derived'] = count($actualByRecipe);

        // Show sample keys to verify matching with stock ingredient_id
        $dbg['context']['actual_sample_ids'] = array_slice(array_map('intval', array_keys($actualByRecipe)), 0, 25);

        if ($asText) {
            $lines = [];
            $lines[] = "=== context ===";
            $lines[] = json_encode($dbg['context'], JSON_PRETTY_PRINT);
            $lines[] = "=== counts ===";
            $lines[] = json_encode($dbg['counts'], JSON_PRETTY_PRINT);
            $lines[] = "=== sql ===";
            foreach ($dbg['sql'] as $k => $v) {
                if ($v === null) continue;
                $lines[] = "\n-- $k --\n" . trim($v) . "\n";
            }
            if (count($dbg['warnings']) > 0) {
                $lines[] = "=== warnings ===";
                $lines[] = json_encode($dbg['warnings'], JSON_PRETTY_PRINT);
            }
            if (isset($dbg['error'])) {
                $lines[] = "=== error ===";
                $lines[] = $dbg['error'];
            }
            return implode("\n", $lines);
        }

        return $dbg;
    }
}
?>
