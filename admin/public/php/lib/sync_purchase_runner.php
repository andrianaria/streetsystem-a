<?php

include_once __DIR__ . '/../object/database.php';
include_once __DIR__ . '/../object/report.php';

if (!function_exists('sync_purchase_ensure_breakdown_table')) {
    function sync_purchase_ensure_breakdown_table($db) {
        if (!$db) return false;
        $sql = "CREATE TABLE IF NOT EXISTS cash_flow_daily_breakdown (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            cash_id BIGINT NOT NULL,
            bucket VARCHAR(32) NOT NULL,
            catalog_id BIGINT NULL,
            item_name VARCHAR(255) NOT NULL,
            qty DECIMAL(18,4) NOT NULL DEFAULT 0,
            unit_nett DECIMAL(18,4) NOT NULL DEFAULT 0,
            line_total DECIMAL(18,4) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_cfd_breakdown_cash (cash_id),
            KEY idx_cfd_breakdown_cash_bucket (cash_id, bucket)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        return $db->query($sql) === true;
    }
}

if (!function_exists('sync_purchase_upsert_cashflow')) {
    function sync_purchase_upsert_cashflow($db, $outletId, $refNo, $categoryId, $amount, $date, $remarks) {
        $outletId = intval($outletId);
        $categoryId = intval($categoryId);
        $amount = floatval($amount);
        $refNoEsc = $db->real_escape_string($refNo);
        $dateEsc = $db->real_escape_string($date);
        $remarksEsc = $db->real_escape_string($remarks);
        $exists = $db->query("SELECT cash_id, cash_date, amount, category_id, remarks, last_modified_by FROM cash_flow_daily WHERE header_id = 0 AND outlet_id = $outletId AND ref_no = '$refNoEsc' LIMIT 1");
        if (abs($amount) < 0.00001) {
            if ($exists && $exists->num_rows > 0) {
                $row = $exists->fetch_assoc();
                $cid = intval($row['cash_id']);
                return ['action' => 'preserved', 'cash_id' => $cid, 'reason' => 'existing_row_zero_amount'];
            }
            return ['action' => 'skipped', 'cash_id' => null];
        }
        if ($exists && $exists->num_rows > 0) {
            $row = $exists->fetch_assoc();
            $cid = intval($row['cash_id']);
            $existingDate = trim((string)($row['cash_date'] ?? ''));
            $existingCategoryId = intval($row['category_id'] ?? 0);
            $existingRemarks = trim((string)($row['remarks'] ?? ''));
            $lastModifiedBy = strtolower(trim((string)($row['last_modified_by'] ?? '')));

            if ($existingDate !== '' && $existingDate !== $date) {
                return ['action' => 'preserved', 'cash_id' => $cid, 'reason' => 'manual_date_override'];
            }
            if ($existingCategoryId > 0 && $existingCategoryId !== $categoryId) {
                return ['action' => 'preserved', 'cash_id' => $cid, 'reason' => 'manual_category_override'];
            }
            if ($existingRemarks !== '' && $existingRemarks !== $remarks && $lastModifiedBy !== '' && $lastModifiedBy !== 'system') {
                return ['action' => 'preserved', 'cash_id' => $cid, 'reason' => 'manual_remarks_override'];
            }

            return ['action' => 'preserved', 'cash_id' => $cid, 'reason' => 'existing_row_preserved'];
        }
        $db->query("INSERT INTO cash_flow_daily(header_id, cash_date, outlet_id, category_id, payment_id, ref_no, amount, tax, sub_amount, service_charge, remarks, unpaid, created_by, created_date)
            VALUES(0,'$dateEsc',$outletId,$categoryId,1,'$refNoEsc',$amount,0,0,0,'$remarksEsc',0,'system','" . gmdate('Y-m-d') . "')");
        return ['action' => 'inserted', 'cash_id' => $db->insert_id];
    }
}

if (!function_exists('sync_purchase_delete_breakdown_for_cash')) {
    function sync_purchase_delete_breakdown_for_cash($db, $cashId) {
        $cid = intval($cashId);
        if ($cid <= 0) return;
        $db->query("DELETE FROM cash_flow_daily_breakdown WHERE cash_id = $cid");
    }
}

if (!function_exists('sync_purchase_replace_breakdown_rows')) {
    function sync_purchase_replace_breakdown_rows($db, $cashId, $bucket, $rows) {
        $cid = intval($cashId);
        if ($cid <= 0) return;
        $bucketEsc = $db->real_escape_string($bucket);
        $db->query("DELETE FROM cash_flow_daily_breakdown WHERE cash_id = $cid AND bucket = '$bucketEsc'");
        foreach ($rows as $r) {
            $catalogId = isset($r['catalog_id']) ? intval($r['catalog_id']) : 'NULL';
            $nameEsc = $db->real_escape_string((string)($r['item_name'] ?? ''));
            $qty = floatval($r['qty'] ?? 0);
            $unitNett = floatval($r['unit_nett'] ?? 0);
            $lineTotal = floatval($r['line_total'] ?? ($qty * $unitNett));
            $db->query("INSERT INTO cash_flow_daily_breakdown(cash_id, bucket, catalog_id, item_name, qty, unit_nett, line_total)
                VALUES($cid, '$bucketEsc', " . ($catalogId === 0 ? "NULL" : $catalogId) . ", '$nameEsc', $qty, $unitNett, $lineTotal)");
        }
    }
}

if (!function_exists('sync_purchase_run')) {
    function sync_purchase_run($outletId, $monthParam, $debug = false, callable $progressCb = null) {
        $outletId = intval($outletId);
        $monthParam = trim((string)$monthParam);
        if ($outletId <= 0) {
            return ['success' => 0, 'error' => 'INVALID_OUTLET', 'message' => 'Outlet invalid.'];
        }
        if ($monthParam === '' || !preg_match('/^(\d{4})-(\d{2})$/', $monthParam, $m)) {
            return ['success' => 0, 'error' => 'INVALID_MONTH', 'message' => 'Month invalid (expected YYYY-MM).'];
        }

        $year = intval($m[1]);
        $mo = intval($m[2]);
        if ($mo < 1 || $mo > 12) {
            return ['success' => 0, 'error' => 'INVALID_MONTH', 'message' => 'Month invalid (01..12).'];
        }

        $prevMo = $mo - 1;
        $prevYear = $year;
        if ($prevMo === 0) { $prevMo = 12; $prevYear = $year - 1; }
        $endYear = $year;
        $nextMo = $mo + 1;
        if ($mo === 12) { $nextMo = 1; $endYear = $year + 1; }
        $dtStart = sprintf('%04d-%02d-25', $prevYear, $prevMo);
        $dtEnd = sprintf('%04d-%02d-01', $endYear, $nextMo);

        $database = new Database();
        $db = $database->getConnection();
        $db_f = $database->getFranchiseConnection();
        $db_fe = $database->getFranchiseeConnection();

        if (!$db || !$db_f || !$db_fe) {
            return ['success' => 0, 'error' => 'DB_CONNECTION_FAILED', 'message' => 'Database connection failed.'];
        }

        // Keep SO-FHR item details available for reconciliation and reporting.
        sync_purchase_ensure_breakdown_table($db);

        $emit = function($payload) use ($progressCb) {
            if ($progressCb) {
                $progressCb($payload);
            }
        };

        $syncRes = $db->query("SELECT sync_id FROM outlet WHERE id = $outletId LIMIT 1");
        $syncId = null;
        if ($syncRes && $syncRes->num_rows > 0) $syncId = intval($syncRes->fetch_assoc()['sync_id']);
        if (!$syncId) return ['success' => 0, 'error' => 'OUTLET_SYNC_ID_MISSING', 'message' => 'Outlet sync_id kosong.'];

        $syncIdEscFe = $db_fe->real_escape_string((string)$syncId);
        $foRes = $db_fe->query("SELECT id FROM outlet WHERE ref_id = $syncIdEscFe LIMIT 1");
        $franchiseeOutletId = null;
        if ($foRes && $foRes->num_rows > 0) $franchiseeOutletId = intval($foRes->fetch_assoc()['id']);
        if (!$franchiseeOutletId) return ['success' => 0, 'error' => 'FRANCHISEE_OUTLET_NOT_FOUND', 'message' => 'Franchisee outlet tidak ditemukan untuk ref_id ini.'];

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
        $derivedIds = [];
        $dRes = $db->query($deriveSql);
        if ($dRes) {
            while ($r = $dRes->fetch_assoc()) {
                $derivedIds[intval($r['ingredient_id'])] = true;
            }
        }

        $colsRes = $db_f->query("SHOW COLUMNS FROM sales_order_item");
        $soiCols = [];
        if ($colsRes) {
            while ($r = $colsRes->fetch_assoc()) $soiCols[strtolower($r['Field'])] = true;
        }
        $qtyCol = isset($soiCols['quantity_ordered']) ? 'quantity_ordered' : (isset($soiCols['quantity_delivered']) ? 'quantity_delivered' : null);
        $unitNettCol = isset($soiCols['unit_nett']) ? 'unit_nett' : (isset($soiCols['unit_price']) ? 'unit_price' : null);
        $lineTotalCol = null;
        foreach (['total_nett','subtotal','sub_total','line_total','total_price','amount','total'] as $c) {
            if (isset($soiCols[$c])) { $lineTotalCol = $c; break; }
        }
        $bundleIdCol = isset($soiCols['bundle_id']) ? 'bundle_id' : null;
        $catalogIdCol = isset($soiCols['catalog_id']) ? 'catalog_id' : null;
        $itemIdCol = isset($soiCols['item_id']) ? 'item_id' : null;
        if (!$qtyCol || !$unitNettCol) {
            return ['success' => 0, 'error' => 'FRANCHISOR_SCHEMA_UNSUPPORTED', 'message' => 'sales_order_item missing qty/unit_nett columns.'];
        }

        $catColsRes = $db_f->query("SHOW COLUMNS FROM catalog");
        $catCols = [];
        if ($catColsRes) {
            while ($r = $catColsRes->fetch_assoc()) $catCols[strtolower($r['Field'])] = true;
        }
        $catalogNameCol = isset($catCols['catalog_name']) ? 'catalog_name' : (isset($catCols['name']) ? 'name' : (isset($catCols['title']) ? 'title' : null));
        if (!$catalogNameCol) $catalogNameCol = 'id';

        $bahanBakuCategoryId = 3;
        $operasionalCategoryId = null;
        $catRes = $db->query("SELECT category_id FROM category WHERE UPPER(category_name) = 'OPERASIONAL' LIMIT 1");
        if ($catRes && $catRes->num_rows > 0) $operasionalCategoryId = intval($catRes->fetch_assoc()['category_id']);
        if (!$operasionalCategoryId) {
            $catRes = $db->query("SELECT category_id FROM category WHERE UPPER(category_name) LIKE '%OPERASIONAL%' LIMIT 1");
            if ($catRes && $catRes->num_rows > 0) $operasionalCategoryId = intval($catRes->fetch_assoc()['category_id']);
        }
        if (!$operasionalCategoryId) {
            return ['success' => 0, 'error' => 'OPERASIONAL_CATEGORY_NOT_FOUND', 'message' => 'Kategori OPERASIONAL tidak ditemukan.'];
        }

        $dtStartEscF = $db_f->real_escape_string($dtStart);
        $dtEndEscF = $db_f->real_escape_string($dtEnd);
        $soSql = "
    SELECT id, code, outlet_id, shipping_date, shipping_charges
    FROM sales_order
    WHERE outlet_id = $syncId
      AND payment_status = 'finished'
      AND LOWER(COALESCE(order_status, '')) <> 'cancelled'
      AND ordered_at >= '$dtStartEscF'
      AND ordered_at <= '$dtEndEscF'
      AND code LIKE 'SO-FHR%'
";
        $soRes = $db_f->query($soSql);

        $stats = ['orders' => 0, 'rows_inserted' => 0, 'rows_updated' => 0, 'rows_deleted' => 0, 'legacy_deleted' => 0];
        $details_so = [];
        $details_sr = [];

        $breakdownTableExists = sync_purchase_ensure_breakdown_table($db);

        $emit(['type' => 'start', 'outlet_id' => $outletId, 'month' => $monthParam, 'dtStart' => $dtStart, 'dtEnd' => $dtEnd]);

        if ($soRes && $soRes->num_rows > 0) {
            while ($so = $soRes->fetch_assoc()) {
                $stats['orders']++;
                $orderId = intval($so['id']);
                $code = $so['code'];
                $shipDate = $so['shipping_date'];
                $shippingCharges = floatval($so['shipping_charges']);

                $lineTotalSelect = $lineTotalCol ? (", soi.$lineTotalCol as line_total") : "";
                $bundleWhere = $bundleIdCol ? " AND soi.$bundleIdCol IS NULL" : "";
                if ($catalogIdCol) {
                    $itemSql = "
                SELECT soi.$catalogIdCol as catalog_id, soi.$qtyCol as qty, soi.$unitNettCol as unit_nett $lineTotalSelect,
                       COALESCE(c.$catalogNameCol,'') as name
                FROM sales_order_item soi
                LEFT JOIN catalog c ON c.id = soi.$catalogIdCol
                WHERE soi.order_id = $orderId $bundleWhere
            ";
                } else {
                    $itemSql = "
                SELECT c.id as catalog_id, soi.$qtyCol as qty, soi.$unitNettCol as unit_nett $lineTotalSelect,
                       COALESCE(c.$catalogNameCol,'') as name
                FROM sales_order_item soi
                LEFT JOIN catalog c ON c.item_id = soi.$itemIdCol
                WHERE soi.order_id = $orderId $bundleWhere
            ";
                }
                $itemRes = $db_f->query($itemSql);

                $ingredientsVal = 0.0;
                $supplierVal = 0.0;
                $otherVal = 0.0;
                $itemsVal = 0.0;
                $breakdownIngredients = [];
                $breakdownOther = [];

                if ($itemRes) {
                    while ($it = $itemRes->fetch_assoc()) {
                        $cid = intval($it['catalog_id']);
                        $qty = floatval($it['qty']);
                        $unitNett = floatval($it['unit_nett']);
                        $val = isset($it['line_total']) ? floatval($it['line_total']) : ($qty * $unitNett);
                        $itemsVal += $val;

                        $name = trim((string)$it['name']);
                        $isSupplierAllVarian = ($name !== '' && stripos($name, 'all varian sayuran') !== false && stripos($name, '/ pcs') !== false);
                        $nameForPromo = ltrim($name, " \t\n\r\0\x0B\"'!");
                        $isPromo = ($nameForPromo !== '' && stripos($nameForPromo, 'PROMO') === 0);

                        if ($isSupplierAllVarian || $isPromo) {
                            $supplierVal += $val;
                            $ingredientsVal += $val;
                            $breakdownIngredients[] = ['catalog_id' => $cid, 'item_name' => $name, 'qty' => $qty, 'unit_nett' => $unitNett, 'line_total' => $val];
                        } else if (isset($derivedIds[$cid])) {
                            $ingredientsVal += $val;
                            $breakdownIngredients[] = ['catalog_id' => $cid, 'item_name' => $name, 'qty' => $qty, 'unit_nett' => $unitNett, 'line_total' => $val];
                        } else {
                            $otherVal += $val;
                            $breakdownOther[] = ['catalog_id' => $cid, 'item_name' => $name, 'qty' => $qty, 'unit_nett' => $unitNett, 'line_total' => $val];
                        }
                    }
                }

                $refIngredients = $code . " - Ingredients";
                $refShipping = $code . " - Shipping";
                $refOther = $code . " - Other tools";
                $codeEsc = $db->real_escape_string($code);
                $legacyVariants = [$codeEsc, $db->real_escape_string($code . " -"), $db->real_escape_string($code . " - ")];
                foreach ($legacyVariants as $lv) {
                    $delRes = $db->query("DELETE FROM cash_flow_daily WHERE header_id = 0 AND outlet_id = $outletId AND ref_no = '$lv'");
                    if ($delRes) $stats['legacy_deleted'] += $db->affected_rows;
                }

                $remarksBase = "SO-FHR Sync $monthParam";
                $r1 = sync_purchase_upsert_cashflow($db, $outletId, $refIngredients, $bahanBakuCategoryId, $ingredientsVal, $shipDate, $remarksBase);
                $r2 = sync_purchase_upsert_cashflow($db, $outletId, $refShipping, $bahanBakuCategoryId, $shippingCharges, $shipDate, $remarksBase);
                $r3 = sync_purchase_upsert_cashflow($db, $outletId, $refOther, $operasionalCategoryId, $otherVal, $shipDate, $remarksBase);

                foreach ([$r1,$r2,$r3] as $rr) {
                    if ($rr['action'] === 'inserted') $stats['rows_inserted']++;
                    if ($rr['action'] === 'updated') $stats['rows_updated']++;
                    if ($rr['action'] === 'deleted') $stats['rows_deleted']++;
                }

                if ($breakdownTableExists) {
                    if ($r1['action'] === 'deleted' && $r1['cash_id']) sync_purchase_delete_breakdown_for_cash($db, $r1['cash_id']);
                    if (($r1['action'] === 'inserted' || $r1['action'] === 'updated') && $r1['cash_id']) {
                        sync_purchase_replace_breakdown_rows($db, $r1['cash_id'], 'ingredients', $breakdownIngredients);
                    }

                    if ($r2['action'] === 'deleted' && $r2['cash_id']) sync_purchase_delete_breakdown_for_cash($db, $r2['cash_id']);
                    if (($r2['action'] === 'inserted' || $r2['action'] === 'updated') && $r2['cash_id']) {
                        $shippingRows = [];
                        if (abs($shippingCharges) >= 0.00001) {
                            $shippingRows[] = ['catalog_id' => null, 'item_name' => 'Shipping charges', 'qty' => 1, 'unit_nett' => $shippingCharges, 'line_total' => $shippingCharges];
                        }
                        sync_purchase_replace_breakdown_rows($db, $r2['cash_id'], 'shipping', $shippingRows);
                    }

                    if ($r3['action'] === 'deleted' && $r3['cash_id']) sync_purchase_delete_breakdown_for_cash($db, $r3['cash_id']);
                    if (($r3['action'] === 'inserted' || $r3['action'] === 'updated') && $r3['cash_id']) {
                        sync_purchase_replace_breakdown_rows($db, $r3['cash_id'], 'other_tools', $breakdownOther);
                    }
                }

                $details_so[] = [
                    'code' => $code,
                    'shipping_date' => $shipDate,
                    'items_total' => $itemsVal,
                    'ingredients_total' => $ingredientsVal,
                    'shipping_charges' => $shippingCharges,
                    'other_total' => $otherVal,
                    'cash_ids' => ['ingredients' => $r1['cash_id'], 'shipping' => $r2['cash_id'], 'other' => $r3['cash_id']],
                ];

                $emit([
                    'type' => 'so',
                    'code' => $code,
                    'shipping_date' => $shipDate,
                    'ingredients_total' => $ingredientsVal,
                    'shipping_charges' => $shippingCharges,
                    'other_total' => $otherVal,
                    'actions' => [$r1['action'], $r2['action'], $r3['action']],
                ]);
            }
        }

        $srSql = "
    SELECT
        CONCAT('REFUND - ', UPPER(so.code)) as code,
        (sr.total * -1) as total_bill,
        sr.shipping_date
    FROM sales_order so
    JOIN sales_return sr ON so.id = sr.sales_order_id
    WHERE so.order_status = 'finished'
      AND so.outlet_id = $syncId
      AND so.ordered_at >= '$dtStartEscF'
      AND so.ordered_at <= '$dtEndEscF'
      AND so.code LIKE 'SO-FHR%'
";
        $srRes = $db_f->query($srSql);
        if ($srRes && $srRes->num_rows > 0) {
            while ($sr = $srRes->fetch_assoc()) {
                $code = $sr['code'];
                $amount = floatval($sr['total_bill']);
                $shipDate = $sr['shipping_date'];
                $r = sync_purchase_upsert_cashflow($db, $outletId, $code, $bahanBakuCategoryId, $amount, $shipDate, "SR Sync $monthParam");
                if ($r['action'] === 'inserted') $stats['rows_inserted']++;
                if ($r['action'] === 'updated') $stats['rows_updated']++;
                if ($r['action'] === 'deleted') $stats['rows_deleted']++;
                $details_sr[] = ['code' => $code, 'shipping_date' => $shipDate, 'amount' => $amount, 'action' => $r['action']];
                $emit(['type' => 'sr', 'code' => $code, 'shipping_date' => $shipDate, 'amount' => $amount, 'action' => $r['action']]);
            }
        }

        $emit(['type' => 'done', 'stats' => $stats]);

        $db_f->close();
        $db_fe->close();
        $db->close();

        return [
            'success' => 1,
            'outlet_id' => $outletId,
            'sync_id' => $syncId,
            'month' => $monthParam,
            'dtStart' => $dtStart,
            'dtEnd' => $dtEnd,
            'stats' => $stats,
            'debug' => ($debug ? ['so_sql' => $soSql, 'sr_sql' => $srSql, 'derive_sql' => $deriveSql] : null),
            'details' => [
                'so' => $details_so,
                'sr' => $details_sr,
            ],
        ];
    }
}
