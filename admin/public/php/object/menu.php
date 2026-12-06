<?php

class Menu
{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db)
    {
        $this->conn = $db;
    }

    // read POS catalog
    function readActive()
    {
        $query = "  SELECT c.*,
                        COALESCE(cp.unit_price, cp21.unit_price) AS unit_price
                    FROM rollrock_franchisee.catalog c
                    LEFT JOIN rollrock_franchisee.catalog_pricing cp ON cp.catalog_id = c.id AND cp.channel_id = 25
                    LEFT JOIN (
                        SELECT catalog_id, unit_price
                        FROM rollrock_franchisee.catalog_pricing
                        WHERE channel_id = 21
                    ) cp21 ON cp21.catalog_id = c.id
                    WHERE type = 'BASIC'
                    AND c.is_active IS TRUE
                    AND c.is_deleted IS FALSE
                    AND brand_id = 3
                    ORDER BY name;";
        //echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function getRecipe($id)
    {
        $query = "SELECT * FROM rollrock_franchisee.catalog_cogs where catalog_id = $id";
        //echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function deleteCogs($id)
    {
        $query = "DELETE FROM rollrock_franchisee.catalog_cogs where catalog_id = $id";
        //echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function insertCogs($id, $val)
    {
        $query = "INSERT INTO `rollrock_franchisee`.`catalog_cogs`
                    (
                    `catalog_id`,
                    `is_product`,
                    `ingredient_id`,
                    `cost`,
                    `measurement`,
                    `remarks`,
                    `unit`)
                    VALUES
                    ( $id,
                    $val->is_product,
                    $val->ingredient_id,
                    $val->cost,
                    $val->measurement,
                    '$val->remarks',
                    '$val->unit')";
        $res = $this->conn->query($query);
        return $query;
    }

    function updateBasePrice($id, $base_price)
    {
        $query = "UPDATE rollrock_franchisee.catalog set base_price = $base_price where id = $id";
        //echo $query;
        $res = $this->conn->query($query);

        //update base_price in other catalog items
        $query = "UPDATE rollrock_franchisee.catalog_cogs set cost = $base_price * measurement where ingredient_id = $id";
        $res = $this->conn->query($query);
        return $res;
    }

    function getMenuCost()
    {
        $query = "SELECT c.name, c.base_price, cp.unit_price, (cp.unit_price - c.base_price) as profit,  (c.base_price/cp.unit_price) as hpp, c.base_price / 0.4 as reccomend_40, c.base_price / 0.3 as reccomend_30,
        (c.base_price / 0.4) *1.35 as reccomend_3pa from rollrock_franchisee.catalog c, rollrock_franchisee.catalog_pricing cp where cp.channel_id = 10 and cp.catalog_id = c.id";
        //echo $query;
        $res = $this->conn->query($query);

        return $res;
    }
}
