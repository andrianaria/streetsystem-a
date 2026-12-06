<?php

/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Outlet
{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db)
    {
        $this->conn = $db;
    }

    private function toInt($value)
    {
        return intval($value);
    }

    private function esc($value)
    {
        return $this->conn->real_escape_string($value ?? '');
    }

    private function getTableColumns($table)
    {
        $tableEsc = $this->esc($table);
        $cols = [];
        $res = $this->conn->query("SHOW COLUMNS FROM $tableEsc");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cols[] = $row["Field"];
            }
        }
        return $cols;
    }

    private function ensureStockCountActivityTable()
    {
        $query = "CREATE TABLE IF NOT EXISTS stock_count_activity (
            activity_id INT AUTO_INCREMENT PRIMARY KEY,
            stock_id INT NOT NULL,
            outlet_id INT NOT NULL,
            activity_type VARCHAR(50) NOT NULL,
            activity_label VARCHAR(255) NOT NULL,
            stock_item_id INT DEFAULT NULL,
            ingredient_id INT DEFAULT NULL,
            product_name VARCHAR(255) DEFAULT NULL,
            stock DECIMAL(18,4) DEFAULT NULL,
            remarks TEXT DEFAULT NULL,
            created_by VARCHAR(100) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_stock_count_activity_stock (stock_id),
            INDEX idx_stock_count_activity_outlet (outlet_id),
            INDEX idx_stock_count_activity_created_at (created_at)
        )";
        return $this->conn->query($query);
    }

    private function logStockCountActivity($stockId, $outletId, $type, $label, $user, $stockItemId = null, $ingredientId = null, $productName = null, $stock = null, $remarks = null)
    {
        if (!$this->ensureStockCountActivityTable()) {
            return false;
        }
        $stockIdInt = $this->toInt($stockId);
        $outletIdInt = $this->toInt($outletId);
        $typeEsc = $this->esc($type);
        $labelEsc = $this->esc($label);
        $userEsc = $this->esc($user);
        $stockItemSql = $stockItemId === null ? "NULL" : $this->toInt($stockItemId);
        $ingredientSql = $ingredientId === null ? "NULL" : $this->toInt($ingredientId);
        $productSql = $productName === null ? "NULL" : "'" . $this->esc($productName) . "'";
        $stockSql = $stock === null || !is_numeric($stock) ? "NULL" : number_format(floatval($stock), 4, '.', '');
        $remarksSql = $remarks === null ? "NULL" : "'" . $this->esc($remarks) . "'";

        $query = "INSERT INTO stock_count_activity
            (stock_id, outlet_id, activity_type, activity_label, stock_item_id, ingredient_id, product_name, stock, remarks, created_by, created_at)
            VALUES
            ($stockIdInt, $outletIdInt, '$typeEsc', '$labelEsc', $stockItemSql, $ingredientSql, $productSql, $stockSql, $remarksSql, '$userEsc', NOW())";
        return $this->conn->query($query);
    }

    private function getSyncOutletId($outletId)
    {
        $outletId = $this->toInt($outletId);
        $res = $this->conn->query("SELECT sync_id AS sync_outlet_id FROM outlet WHERE id = $outletId LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return intval($row['sync_outlet_id'] ?? 0);
        }
        return 0;
    }

    private function getFranchiseeOutletIdByRefId($refId)
    {
        $refId = $this->toInt($refId);
        if (empty($refId)) return 0;
        $res = $this->conn->query("SELECT id FROM rollrock_franchisee.outlet WHERE ref_id = $refId LIMIT 1");
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            return intval($row['id']);
        }
        return 0;
    }

    private function getRawMaterialsForOutlet($outletId)
    {
        $refId = $this->getSyncOutletId($outletId);
        $franchiseeOutletId = $this->getFranchiseeOutletIdByRefId($refId);
        if (empty($franchiseeOutletId)) {
            // If outlet has no franchisee mapping, we cannot resolve franchisee category_outlet.
            return $this->conn->query("SELECT 1 WHERE 1=0");
        }

        $query = "
            WITH RECURSIVE roots AS (
                SELECT DISTINCT c.recipe_id, co.outlet_id
                FROM rollrock_franchisee.category_outlet co
                JOIN rollrock_franchisee.catalog_category cc
                    ON cc.id = co.category_id
                JOIN rollrock_franchisee.catalog c
                    ON c.category_id = cc.id
                WHERE co.outlet_id = $franchiseeOutletId
                    AND c.is_active IS TRUE
                    AND c.is_deleted IS FALSE
                    AND c.recipe_id IS NOT NULL
            ),
            rc_tree AS (
                SELECT
                    r.recipe_id AS root_recipe_id,
                    rc.raw_material_id,
                    rc.recipe_id_component
                FROM roots r
                JOIN rollrock_franchisee.recipe_component rc
                    ON rc.recipe_id = r.recipe_id
                UNION ALL
                SELECT
                    t.root_recipe_id,
                    rc2.raw_material_id,
                    rc2.recipe_id_component
                FROM rc_tree t
                JOIN rollrock_franchisee.recipe_component rc2
                    ON rc2.recipe_id = t.recipe_id_component
            )
            SELECT DISTINCT
                rm.id AS ingredient_id,
                rm.name AS product,
                COALESCE(rm.usage_unit, 'gr') AS unit,
                (rm.unit_price / NULLIF(rm.usable_weight, 0)) AS fraction,
                rm.unit_price AS unit_price,
                '' AS remarks,
                '' AS supplier
            FROM rc_tree
            JOIN rollrock_franchisor.catalog rm
                ON rm.id = rc_tree.raw_material_id
            WHERE rc_tree.raw_material_id IS NOT NULL
            ORDER BY rm.name ASC
        ";
        return $this->conn->query($query);
    }

    // read OUTLET
    function readActive()
    {

        $query = "select *
         from outlet
         where status='ACTIVE'
         order by id asc ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getOutletList()
    {

        $query = "select *
         from outlet
         order by name asc ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function checkCredential($outlet)
    {

        $query = "select *
         from outlet
         where status='ACTIVE'
         and id = $outlet";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getStockList($outlet, $id)
    {

        $query = "SELECT s.stock_item_id as id, ingredient.ingredient_id, ingredient.ingredient_name as product, ingredient.unit, i.remarks,
                    supplier.supplier_name as supplier, s.stock, s.remarks as catatan, ingredient.price
                    from ingredient_general ingredient, ingredient i, supplier, stock_count sc, stock_count_detail s
                    WHERE ingredient.supplier_id = supplier.supplier_id and s.ingredient_id = ingredient.ingredient_id and
                    s.stock_id = sc.stock_id
                    and s.stock_id = $id
                    and ingredient.is_stockable is true
                    and i.ref_ingredient_id = ingredient.ingredient_id
                    and i.outlet_id = $outlet
                    order by ingredient.ingredient_name asc";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getFractionStockList($outlet, $id)
    {
        $outletId = $this->toInt($outlet);
        $stockId = $this->toInt($id);

        // FRACTION stock opname uses raw materials (rollrock_franchisor.catalog) IDs in stock_count_detail.ingredient_id
        $query = "
            SELECT
                s.stock_item_id as id,
                s.ingredient_id,
                rm.name as product,
                COALESCE(rm.usage_unit, 'gr') as unit,
                '' as remarks,
                '' as supplier,
                s.stock,
                s.remarks as catatan,
                1 as fraction,
                (rm.unit_price / NULLIF(rm.usable_weight, 0)) as price,
                s.value,
                s.stock_id
            FROM stock_count_detail s
            JOIN stock_count sc ON sc.stock_id = s.stock_id
            JOIN rollrock_franchisor.catalog rm ON rm.id = s.ingredient_id
            WHERE sc.outlet_id = $outletId
                AND s.stock_id = $stockId
                AND s.type = 'FRACTION'
            ORDER BY rm.name asc
        ";

        $res = $this->conn->query($query);

        return $res;
    }

    function getEmailStockList($outlet, $id)
    {
        $outletId = $this->toInt($outlet);
        $stockId = $this->toInt($id);

        // Determine stock type
        $typeRes = $this->conn->query("SELECT type FROM stock_count WHERE stock_id = $stockId AND outlet_id = $outletId LIMIT 1");
        $type = '';
        if ($typeRes && $typeRes->num_rows > 0) {
            $row = $typeRes->fetch_assoc();
            $type = $row['type'];
        }

	        if ($type === 'FRACTION') {
	            $query = "
	                SELECT
	                    s.stock_item_id as id,
	                    s.ingredient_id,
	                    rm.name as product,
	                    0 as min_stock,
	                    0 as order_stock,
	                    COALESCE(rm.usage_unit, 'PCS') as unit,
	                    '' as supplier,
	                    s.stock,
	                    s.remarks,
	                    0 as supplier_id,
	                    (rm.unit_price / NULLIF(rm.usable_weight, 0)) as price,
	                    s.value
	                FROM stock_count_detail s
	                JOIN stock_count sc ON sc.stock_id = s.stock_id
	                JOIN rollrock_franchisor.catalog rm ON rm.id = s.ingredient_id
	                WHERE s.stock_id = $stockId
	                    AND sc.outlet_id = $outletId
	                    AND s.type = 'FRACTION'
	                ORDER BY rm.name asc
	            ";
	            return $this->conn->query($query);
	        }

	        $query = "SELECT s.stock_item_id as id, ingredient.ingredient_id, ingredient.ingredient_name as product, i.min_stock,
 i.order_stock, ingredient.unit,
	                    supplier.supplier_name as supplier, s.stock, s.remarks, ingredient.supplier_id,
	                    ingredient.price as price,
	                    s.value
	                    from ingredient_general ingredient, ingredient i, supplier, stock_count sc, stock_count_detail s
	                    WHERE ingredient.supplier_id = supplier.supplier_id and s.ingredient_id = ingredient.ingredient_id and
	                    s.stock_id = sc.stock_id
	                    and s.stock_id = $stockId
	                    and ingredient.is_stockable is true
	                    and i.ref_ingredient_id = ingredient.ingredient_id
	                    and i.outlet_id = $outletId
	                    order by ingredient.supplier_id, ingredient.ingredient_name asc";
	        return $this->conn->query($query);
    }

    function getIngredientList($outlet)
    {

        $query = "SELECT ingredient.ingredient_id, ingredient.ingredient_name as product, ingredient.unit, ingredient.remarks,
                    supplier.supplier_name as supplier
                    from ingredient_general ingredient, supplier
                    WHERE ingredient.supplier_id = supplier.supplier_id
                    and ingredient.active is true
                    and ingredient.is_stockable is true
                    -- and i.ref_ingredient_id = ingredient.ingredient_id
                    -- and i.outlet_id = 1
                    order by ingredient.ingredient_name asc";
        $res = $this->conn->query($query);

        return $res;
    }

    function getOrderList($outlet)
    {

        $query = "SELECT ingredient.supplier_id, ingredient.ingredient_id, ingredient.ingredient_name as product, unit, price,
                    supplier.supplier_name as supplier, 0 as quantity
                    from ingredient, suppliers
                    WHERE ingredient.supplier_id = supplier.supplier_id
                    and ingredient.outlet_id = $outlet and ingredient.active is true and supplier.order_by = 'APP'
                    and ingredient.is_stockable is true
                    order by supplier.supplier_id, ingredient_name asc";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function checkToday($outlet, $date)
    {
        // Return latest stock sheet:
        // - prefer the most recent DRAFT (so user can continue editing)
        // - otherwise show the most recent PUBLISHED (do not disappear after sending)
        $outletId = $this->toInt($outlet);
        $query = "SELECT * FROM stock_count
            WHERE stock_id = (
                SELECT COALESCE(
                    (SELECT MAX(stock_id) FROM stock_count WHERE outlet_id = $outletId AND status = 'DRAFT'),
                    (SELECT MAX(stock_id) FROM stock_count WHERE outlet_id = $outletId AND status = 'PUBLISHED'),
                    (SELECT MAX(stock_id) FROM stock_count WHERE outlet_id = $outletId)
                )
            )";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getStockCountHistory($outlet, $dateStart = '', $dateEnd = '', $page = 1, $pageSize = 20)
    {
        $outletId = $this->toInt($outlet);
        $pageInt = max(1, $this->toInt($page));
        $pageSizeInt = max(1, min(100, $this->toInt($pageSize)));
        $offsetInt = ($pageInt - 1) * $pageSizeInt;
        $cols = $this->getTableColumns("stock_count");
        $stockDateExpr = in_array("date_of_stock_taking", $cols)
            ? "COALESCE(sc.date_of_stock_taking, sc.stock_date)"
            : "sc.stock_date";
        $stockTimeExpr = in_array("time_of_stock_taking", $cols)
            ? "COALESCE(sc.time_of_stock_taking, '00:00:00')"
            : "'00:00:00'";
        $lastModifiedByExpr = in_array("last_modified_by", $cols) ? "sc.last_modified_by" : "NULL";
        $lastModifiedDateExpr = in_array("last_modified_date", $cols) ? "sc.last_modified_date" : "NULL";
        $dateWhere = "";
        $dateStartEsc = $this->esc($dateStart);
        $dateEndEsc = $this->esc($dateEnd);
        if ($dateStartEsc !== '') {
            $dateWhere .= " AND $stockDateExpr >= '$dateStartEsc'";
        }
        if ($dateEndEsc !== '') {
            $dateWhere .= " AND $stockDateExpr <= '$dateEndEsc'";
        }

        $query = "SELECT
                sc.stock_id,
                sc.stock_date,
                $stockDateExpr AS date_of_stock_taking,
                $stockTimeExpr AS time_of_stock_taking,
                sc.outlet_id,
                sc.status,
                sc.type,
                COALESCE(sc.total_value, 0) AS total_value,
                sc.created_by,
                COALESCE(uc.name, sc.created_by) AS created_by_name,
                sc.created_date,
                $lastModifiedByExpr AS last_modified_by,
                COALESCE(um.name, $lastModifiedByExpr) AS last_modified_by_name,
                $lastModifiedDateExpr AS last_modified_date,
                COALESCE(items.item_count, 0) AS item_count,
                COALESCE(items.filled_item_count, 0) AS filled_item_count
            FROM stock_count sc
            LEFT JOIN (
                SELECT
                    stock_id,
                    COUNT(stock_item_id) AS item_count,
                    SUM(CASE WHEN COALESCE(stock, 0) <> 0 OR COALESCE(remarks, '') <> '' THEN 1 ELSE 0 END) AS filled_item_count
                FROM stock_count_detail
                GROUP BY stock_id
            ) items ON items.stock_id = sc.stock_id
            LEFT JOIN users uc ON uc.user_id = sc.created_by
            LEFT JOIN users um ON um.user_id = $lastModifiedByExpr
            WHERE sc.outlet_id = $outletId
                $dateWhere
            ORDER BY CONCAT($stockDateExpr, ' ', $stockTimeExpr) DESC, sc.stock_id DESC
            LIMIT $offsetInt, $pageSizeInt";
        return $this->conn->query($query);
    }

    function getStockCountHistoryCount($outlet, $dateStart = '', $dateEnd = '')
    {
        $outletId = $this->toInt($outlet);
        $cols = $this->getTableColumns("stock_count");
        $stockDateExpr = in_array("date_of_stock_taking", $cols)
            ? "COALESCE(date_of_stock_taking, stock_date)"
            : "stock_date";
        $dateWhere = "";
        $dateStartEsc = $this->esc($dateStart);
        $dateEndEsc = $this->esc($dateEnd);
        if ($dateStartEsc !== '') {
            $dateWhere .= " AND $stockDateExpr >= '$dateStartEsc'";
        }
        if ($dateEndEsc !== '') {
            $dateWhere .= " AND $stockDateExpr <= '$dateEndEsc'";
        }
        $query = "SELECT COUNT(*) AS total
            FROM stock_count
            WHERE outlet_id = $outletId
                $dateWhere";
        return $this->conn->query($query);
    }

    function getStockCountActivities($outlet, $stockId)
    {
        $outletId = $this->toInt($outlet);
        $stockIdInt = $this->toInt($stockId);
        $this->ensureStockCountActivityTable();
        $activityCountRes = $this->conn->query("SELECT COUNT(*) AS total
            FROM stock_count_activity
            WHERE outlet_id = $outletId
                AND stock_id = $stockIdInt");
        $activityCount = 0;
        if ($activityCountRes && $activityCountRes->num_rows > 0) {
            $row = $activityCountRes->fetch_assoc();
            $activityCount = intval($row['total'] ?? 0);
        }
        if ($activityCount > 0) {
            $query = "SELECT
                    a.stock_id,
                    a.activity_type,
                    a.activity_label,
                    a.created_by AS user_id,
                    COALESCE(u.name, a.created_by) AS user_name,
                    a.created_at AS activity_date,
                    a.product_name AS product,
                    a.stock,
                    a.remarks
                FROM stock_count_activity a
                LEFT JOIN users u ON u.user_id = a.created_by
                WHERE a.outlet_id = $outletId
                    AND a.stock_id = $stockIdInt
                ORDER BY a.created_at DESC, a.activity_id DESC
                LIMIT 200";
            return $this->conn->query($query);
        }

        $cols = $this->getTableColumns("stock_count");
        $lastModifiedByExpr = in_array("last_modified_by", $cols) ? "sc.last_modified_by" : "NULL";
        $lastModifiedDateExpr = in_array("last_modified_date", $cols) ? "sc.last_modified_date" : "NULL";

        $query = "SELECT *
            FROM (
                SELECT
                    sc.stock_id,
                    'CREATE' AS activity_type,
                    'Membuat draft stock opname' AS activity_label,
                    sc.created_by AS user_id,
                    COALESCE(u.name, sc.created_by) AS user_name,
                    sc.created_date AS activity_date,
                    NULL AS product,
                    NULL AS stock,
                    NULL AS remarks
                FROM stock_count sc
                LEFT JOIN users u ON u.user_id = sc.created_by
                WHERE sc.outlet_id = $outletId
                    AND sc.stock_id = $stockIdInt

                UNION ALL

                SELECT
                    sc.stock_id,
                    'PUBLISH' AS activity_type,
                    'Publish stock opname' AS activity_label,
                    $lastModifiedByExpr AS user_id,
                    COALESCE(u.name, $lastModifiedByExpr) AS user_name,
                    $lastModifiedDateExpr AS activity_date,
                    NULL AS product,
                    NULL AS stock,
                    NULL AS remarks
                FROM stock_count sc
                LEFT JOIN users u ON u.user_id = $lastModifiedByExpr
                WHERE sc.outlet_id = $outletId
                    AND sc.stock_id = $stockIdInt
                    AND sc.status = 'PUBLISHED'
                    AND $lastModifiedDateExpr IS NOT NULL

                UNION ALL

                SELECT
                    sc.stock_id,
                    'ITEM_UPDATE' AS activity_type,
                    'Input / update item stok' AS activity_label,
                    d.last_modified_by AS user_id,
                    COALESCE(u.name, d.last_modified_by) AS user_name,
                    d.last_modified_date AS activity_date,
                    COALESCE(rm.name, ig.ingredient_name, CONCAT('Ingredient #', d.ingredient_id)) AS product,
                    d.stock,
                    d.remarks
                FROM stock_count_detail d
                JOIN stock_count sc ON sc.stock_id = d.stock_id
                LEFT JOIN users u ON u.user_id = d.last_modified_by
                LEFT JOIN ingredient_general ig ON ig.ingredient_id = d.ingredient_id
                LEFT JOIN rollrock_franchisor.catalog rm ON rm.id = d.ingredient_id
                WHERE sc.outlet_id = $outletId
                    AND sc.stock_id = $stockIdInt
                    AND (COALESCE(d.stock, 0) <> 0 OR COALESCE(d.remarks, '') <> '')
            ) activities
            ORDER BY activity_date DESC, activity_type ASC, product ASC
            LIMIT 200";
        return $this->conn->query($query);
    }

    function getStockCountDetail($outlet, $stockId)
    {
        $outletId = $this->toInt($outlet);
        $stockIdInt = $this->toInt($stockId);
        $stock = null;
        $stockRes = $this->conn->query("SELECT stock_id, outlet_id, stock_date, date_of_stock_taking, time_of_stock_taking, status, type, COALESCE(total_value, 0) AS total_value
            FROM stock_count
            WHERE stock_id = $stockIdInt AND outlet_id = $outletId
            LIMIT 1");
        if ($stockRes && $stockRes->num_rows > 0) {
            $stock = $stockRes->fetch_assoc();
        }

        $items = [];
        $itemsRes = $this->getEmailStockList($outletId, $stockIdInt);
        if ($itemsRes && $itemsRes->num_rows > 0) {
            while ($item = $itemsRes->fetch_assoc()) {
                $items[] = $item;
            }
        }
        return ['stock' => $stock, 'items' => $items];
    }

    function create($outlet, $user, $fraction, $dateOfStockTaking = null, $timeOfStockTaking = null)
    {

        //echo "hey";

        $outletId = $this->toInt($outlet);
        $userEsc = $this->esc($user);
        $today = gmdate('Y-m-d');

        $dateOfStockTakingEsc = $this->esc($dateOfStockTaking);
        $timeOfStockTakingEsc = $this->esc($timeOfStockTaking);
        if (empty($dateOfStockTakingEsc)) {
            $dateOfStockTakingEsc = $today;
        }
        if (empty($timeOfStockTakingEsc)) {
            $timeOfStockTakingEsc = gmdate('H:i');
        }

        // Insert with optional columns (older DBs may not have date/time columns yet)
        $colsRes = $this->conn->query("SHOW COLUMNS FROM stock_count");
        $cols = [];
        if ($colsRes) {
            while ($c = $colsRes->fetch_assoc()) {
                $cols[] = $c["Field"];
            }
        }
        $hasDateCol = in_array("date_of_stock_taking", $cols);
        $hasTimeCol = in_array("time_of_stock_taking", $cols);

        // stock_date should follow date_of_stock_taking when provided
        $fields = "stock_date, outlet_id, remarks, created_by, created_date, status, type";
        $values = "'$dateOfStockTakingEsc',$outletId,'','$userEsc','$today','DRAFT','$fraction'";
        if ($hasDateCol) {
            $fields .= ", date_of_stock_taking";
            $values .= ", '$dateOfStockTakingEsc'";
        }
        if ($hasTimeCol) {
            $fields .= ", time_of_stock_taking";
            $values .= ", '$timeOfStockTakingEsc'";
        }

        $query = "INSERT INTO stock_count($fields) VALUES ($values)";
        //echo $query;
        $res = $this->conn->query($query);

        // print_r($res);
        if ($res) {
            $id = $this->conn->insert_id;
            $this->logStockCountActivity($id, $outletId, 'CREATE', 'Membuat draft stock opname', $userEsc);
            if ($fraction == 'FRACTION') {
                $res1 = $this->getRawMaterialsForOutlet($outlet);
            } else {
                $res1 = $this->getIngredientList($outlet);
            }

            if ($res1 && $res1->num_rows > 0) {
                while ($row = $res1->fetch_assoc()) {
                    $query = "INSERT INTO stock_count_detail(stock_id, ingredient_id, stock, remarks,
created_by, created_date, last_modified_by, last_modified_date, type)
VALUES ($id," . $row['ingredient_id'] . ",0,'','$user','" . gmdate('Y-m-d') . "','$user','" . gmdate('Y-m-d') . "', '$fraction')";
                    $this->conn->query($query);
                }
            } else if ($fraction == 'FRACTION') {
                // Avoid creating an empty draft if we can't resolve raw materials
                $this->conn->query("DELETE FROM stock_count WHERE stock_id = $id");
            }
        }

        return $res;
    }

    function publishStockCount($outlet, $id, $user)
    {
        $outletId = $this->toInt($outlet);
        $stockId = $this->toInt($id);
        $userEsc = $this->esc($user);
        $today = gmdate('Y-m-d');
        $colsRes = $this->conn->query("SHOW COLUMNS FROM stock_count");
        $cols = [];
        if ($colsRes) {
            while ($c = $colsRes->fetch_assoc()) {
                $cols[] = $c["Field"];
            }
        }
        $setParts = ["status = 'PUBLISHED'"];
        if (in_array("last_modified_by", $cols)) {
            $setParts[] = "last_modified_by = '$userEsc'";
        }
        if (in_array("last_modified_date", $cols)) {
            $setParts[] = "last_modified_date = '$today'";
        }

        $query = "UPDATE stock_count
            SET " . implode(", ", $setParts) . "
            WHERE stock_id = $stockId
                AND outlet_id = $outletId
                AND status = 'DRAFT'";
        $res = $this->conn->query($query);
        if ($res && $this->conn->affected_rows > 0) {
            $this->logStockCountActivity($stockId, $outletId, 'PUBLISH', 'Publish stock opname', $userEsc);
        }
        return $res;
    }

    function updateStockTakingDateTime($outlet, $id, $dateOfStockTaking, $timeOfStockTaking, $user)
    {
        $outletId = $this->toInt($outlet);
        $stockId = $this->toInt($id);
        $userEsc = $this->esc($user);
        $today = gmdate('Y-m-d');

        $colsRes = $this->conn->query("SHOW COLUMNS FROM stock_count");
        $cols = [];
        if ($colsRes) {
            while ($c = $colsRes->fetch_assoc()) {
                $cols[] = $c["Field"];
            }
        }
        $hasDateCol = in_array("date_of_stock_taking", $cols);
        $hasTimeCol = in_array("time_of_stock_taking", $cols);
        if (!$hasDateCol && !$hasTimeCol) {
            return false;
        }

        $setParts = [];
        // Always align stock_date with the stock taking date
        $dateEscForStockDate = $this->esc($dateOfStockTaking);
        if (!empty($dateEscForStockDate)) {
            $setParts[] = "stock_date = '$dateEscForStockDate'";
        }
        if ($hasDateCol) {
            $dateEsc = $this->esc($dateOfStockTaking);
            $setParts[] = "date_of_stock_taking = '$dateEsc'";
        }
        if ($hasTimeCol) {
            $timeEsc = $this->esc($timeOfStockTaking);
            $setParts[] = "time_of_stock_taking = '$timeEsc'";
        }
        if (in_array("last_modified_by", $cols)) {
            $setParts[] = "last_modified_by = '$userEsc'";
        }
        if (in_array("last_modified_date", $cols)) {
            $setParts[] = "last_modified_date = '$today'";
        }

        $query = "UPDATE stock_count
            SET " . implode(", ", $setParts) . "
            WHERE stock_id = $stockId
                AND outlet_id = $outletId
                AND status = 'DRAFT'";
        $res = $this->conn->query($query);
        if ($res && $this->conn->affected_rows > 0) {
            $this->logStockCountActivity($stockId, $outletId, 'UPDATE_DATETIME', 'Mengubah tanggal/waktu stock opname', $userEsc, null, null, null, null, trim($dateOfStockTaking . ' ' . $timeOfStockTaking));
        }
        return $res;
    }

    function deleteDraftStockCount($outlet, $id, $user = '')
    {
        $outletId = $this->toInt($outlet);
        $stockId = $this->toInt($id);
        // Hard delete draft and its items. Support legacy rows where status may be NULL/empty.
        $this->conn->query("DELETE FROM stock_count_detail WHERE stock_id = $stockId");
        $this->logStockCountActivity($stockId, $outletId, 'DELETE_DRAFT', 'Menghapus draft stock opname', $user);
        return $this->conn->query("DELETE FROM stock_count
            WHERE stock_id = $stockId
                AND outlet_id = $outletId
                AND (status = 'DRAFT' OR status IS NULL OR status = '')");
    }

    function saveStock($user, $id, $stock, $value, $stockId)
    {
        $stockItemId = $this->toInt($id);
        $stockIdInt = $this->toInt($stockId);
        $detailRes = $this->conn->query("SELECT
                sc.outlet_id,
                d.ingredient_id,
                COALESCE(rm.name, ig.ingredient_name, CONCAT('Ingredient #', d.ingredient_id)) AS product_name
            FROM stock_count_detail d
            JOIN stock_count sc ON sc.stock_id = d.stock_id
            LEFT JOIN ingredient_general ig ON ig.ingredient_id = d.ingredient_id
            LEFT JOIN rollrock_franchisor.catalog rm ON rm.id = d.ingredient_id
            WHERE d.stock_item_id = $stockItemId
                AND d.stock_id = $stockIdInt
            LIMIT 1");
        $detail = ($detailRes && $detailRes->num_rows > 0) ? $detailRes->fetch_assoc() : null;
        $query = "UPDATE stock_count_detail SET STOCK = $stock, VALUE = $value, LAST_MODIFIED_BY = '$user', LAST_MODIFIED_DATE = '" . gmdate('Y-m-d') . "'
        WHERE STOCK_ITEM_ID = $id";
        $res = $this->conn->query($query);

        $query = "UPDATE stock_count SET TOTAL_VALUE = (SELECT SUM(VALUE) FROM stock_count_detail WHERE stock_id = $stockId)
        WHERE STOCK_ID = $stockId";
        $res = $this->conn->query($query);
        if ($res && $detail) {
            $this->logStockCountActivity(
                $stockIdInt,
                $detail['outlet_id'],
                'ITEM_STOCK',
                'Input / update stok item',
                $user,
                $stockItemId,
                $detail['ingredient_id'],
                $detail['product_name'],
                $stock
            );
        }
        return $res;
    }

    function saveRemarks($id, $remarks, $user)
    {
        $stockItemId = $this->toInt($id);
        $detailRes = $this->conn->query("SELECT
                sc.stock_id,
                sc.outlet_id,
                d.ingredient_id,
                d.stock,
                COALESCE(rm.name, ig.ingredient_name, CONCAT('Ingredient #', d.ingredient_id)) AS product_name
            FROM stock_count_detail d
            JOIN stock_count sc ON sc.stock_id = d.stock_id
            LEFT JOIN ingredient_general ig ON ig.ingredient_id = d.ingredient_id
            LEFT JOIN rollrock_franchisor.catalog rm ON rm.id = d.ingredient_id
            WHERE d.stock_item_id = $stockItemId
            LIMIT 1");
        $detail = ($detailRes && $detailRes->num_rows > 0) ? $detailRes->fetch_assoc() : null;
        $query = "UPDATE stock_count_detail SET REMARKS = '" . $this->conn->real_escape_string($remarks) . "', LAST_MODIFIED_BY = '$user', LAST_MODIFIED_DATE = '" . gmdate('Y-m-d') . "'
        WHERE STOCK_ITEM_ID = $id";
        $res = $this->conn->query($query);
        if ($res && $detail) {
            $this->logStockCountActivity(
                $detail['stock_id'],
                $detail['outlet_id'],
                'ITEM_REMARKS',
                'Mengubah keterangan item',
                $user,
                $stockItemId,
                $detail['ingredient_id'],
                $detail['product_name'],
                $detail['stock'],
                $remarks
            );
        }
        return $res;
    }

    function updateStatus($outlet, $id, $status)
    {

        $query = "UPDATE stock_count SET STATUS = '$status' WHERE STOCK_ID = $id and OUTLET_ID = $outlet";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function update($field, $val, $id)
    {

        $query = "update outlet set $field = '" . $this->conn->real_escape_string($val) . "' where id = '$id' ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function insert($x)
    {
        $query = "INSERT INTO outlet( name, address, contact_number, contact_person,
  email, remarks,status) VALUES ('" . $this->conn->real_escape_string($x->name) . "','" . $this->conn->real_escape_string($x->address) . "','$x->contact_number','$x->contact_person',
  '$x->email', '" . $this->conn->real_escape_string($x->remarks) . "','$x->status')";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getOutletName($id)
    {
        $query = "select name
         from outlet
         where id = $id ";
        //echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function getSyncId($id)
    {
        $query = "select sync_id
         from outlet
         where id = $id ";
        //echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function getBySyncId($syncId)
    {
        $query = "select *
         from outlet
         where sync_id = $syncId ";
        $res = $this->conn->query($query);
        return $res;
    }

    function getPaymentList()
    {
        $query = "SELECT * FROM rollrock_admin.payment p where payment_id in (select distinct payment_id from fee)";
        $res = $this->conn->query($query);
        return $res;
    }

    function updateElectricityCategory()
    {
        //TODO: check the item is actually token listrik instead hardcoding the price
        $query = "UPDATE rollrock_admin.cash_flow_daily set category_id = 10 where ref_no like '%SO-FHR%'
        and (amount = 102750 or amount = 202750 or amount = 411000 or amount = 505000 or amount = 1005000) and outlet_id <> 14  and outlet_id <> 21
        and category_id = 3";
        $res = $this->conn->query($query);
        return $res;
    }
}
