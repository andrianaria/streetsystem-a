<?php
/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Product{
    // database connection and table name
    private $conn;
    public $lastQuery = null;
    public $lastError = null;

    // constructor with $db as database connection
    public function __construct($db){
        $this->conn = $db;
    }

    function getProductList($outlet){

        $query = "SELECT
                    i.outlet_id,
                    i.ingredient_name,
                    g.unit, g.price,
                    i.min_stock,
                    i.order_stock,
                    i.remarks,
                    i.active,
                    i.ref_ingredient_id,
                    s.supplier_id,
                    s.supplier_name
                    FROM ingredient i, ingredient_general g, supplier s
                    where i.outlet_id = $outlet
                    and g.supplier_id = s.supplier_id
                    and i.ref_ingredient_id = g.ingredient_id
                    order by i.ingredient_name asc";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }


    function update($field,$val,$id){

        if($field != 'min_stock' && $field != 'order_stock') {
            $query = "update ingredient set $field = '".$this->conn->real_escape_string($val)."' where ingredient_id = $id ";
        } else {
            $query = "update ingredient set $field = $val where ingredient_id = $id ";
        }//echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function insert($x, $user, $outlet){

        $query = "INSERT INTO ingredient(outlet_id, ingredient_name, supplier_id, unit,
price, min_stock, order_stock, remarks, created_by, created_date, last_modified_by, last_modified_date)
 VALUES ($outlet,'".$this->conn->real_escape_string($x->ingredient_name)."',$x->supplier_id,'".$this->conn->real_escape_string($x->unit)."','$x->price',
 $x->min_stock,$x->order_stock,'".$this->conn->real_escape_string($x->remarks)."', '$user', '".gmDate('Y-m-d')."', '$user', '".gmDate('Y-m-d')."')";
       // echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getSpoilList(){

        $query = "SELECT
                    i.*
                    FROM ingredient_general i where is_spoil is true order by ingredient_name";

        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getSpoilToday($outlet, $dateToday){

        $query = "select * from spoil_list where outlet_id = $outlet and spoil_date = '$dateToday'";

        //echo $query;

        $res = $this->conn->query($query);
        return $res;
    }

    function getLastStock($outletId = null) {
        // When outlet is provided, derive ingredient list from menus (recipes) used by the outlet.
        // Missing outlet context returns no ingredients.
        if(intval($outletId) <= 0) {
            $query = "SELECT * FROM ingredient_general WHERE 1 = 0 ORDER BY ingredient_name";
            $this->lastQuery = $query;
            $res = $this->conn->query($query);
            $this->lastError = $res ? null : $this->conn->error;
            return $res;
        }

        $outletId = intval($outletId);
        $franchiseeOutletId = 0;
        // Note: connection DB is the admin DB already; don't hardcode schema prefix here.
        $syncRes = $this->conn->query("SELECT sync_id FROM outlet WHERE id = $outletId LIMIT 1");
        if ($syncRes && $syncRes->num_rows > 0) {
            $row = $syncRes->fetch_assoc();
            $refId = intval($row["sync_id"] ?? 0);
            if (!empty($refId)) {
                $fo = $this->conn->query("SELECT id FROM rollrock_franchisee.outlet WHERE ref_id = $refId LIMIT 1");
                if ($fo && $fo->num_rows > 0) {
                    $row2 = $fo->fetch_assoc();
                    $franchiseeOutletId = intval($row2["id"]);
                }
            }
        }
        if (empty($franchiseeOutletId)) {
            // cannot resolve franchisee outlet id; return empty
            return $this->conn->query("SELECT 1 WHERE 1=0");
        }

        // Get all raw materials used by catalogs available for this outlet's categories.
        // Expected output keys used by frontend: ingredient_id, ingredient_name, remarks, price, fraction, fraction_unit.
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
                rm.name AS ingredient_name,
                '' AS remarks,
                rm.unit_price AS price,
                (rm.unit_price / NULLIF(rm.usable_weight, 0)) AS fraction,
                COALESCE(rm.usage_unit, 'PCS') AS fraction_unit
            FROM rc_tree
            JOIN rollrock_franchisor.catalog rm
                ON rm.id = rc_tree.raw_material_id
            WHERE rc_tree.raw_material_id IS NOT NULL
            ORDER BY rm.name ASC
        ";
        $this->lastQuery = $query;
        $res = $this->conn->query($query);
        $this->lastError = $res ? null : $this->conn->error;
        return $res;
    }

    function getStockToday($outlet, $dateToday){
        $query = "select s.*, i.ingredient_name, i.fraction_unit from stock_list s, ingredient_general i where s.outlet_id = $outlet and s.stock_date = '$dateToday' and i.ingredient_id = s.ingredient_id";
        $res = $this->conn->query($query);
        return $res;
    }
}
?>
