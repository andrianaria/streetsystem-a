<?php
/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Order{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db){
        $this->conn = $db;
    }


    function getSupplierData($supplier_id) {
        $query = "SELECT * from supplier where supplier_id = $supplier_id";
        $res = $this->conn->query($query);

        return $res;
    }

    function getCreateOrderList($outlet){

        $query = "SELECT ingredient.supplier_id, ingredient.ingredient_id, ingredient_name as product, unit, price, 
                    supplier.supplier_name as supplier, 0 as quantity
                    from ingredient, supplier
                    WHERE ingredient.supplier_id = supplier.supplier_id  
                    and ingredient.outlet_id = $outlet and ingredient.active is true and supplier.order_by = 'APP'
                    order by supplier.supplier_id";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getOrderList($outlet) {
        $query = "SELECT s.supplier_name, u.name, o.* , date_format(o.created_date, '%d %M %Y') as order_date
                    FROM order_parent o, supplier s, users u 
                    WHERE o.supplier_id = s.supplier_id and u.user_id = o.created_by
          and o.outlet_id = $outlet
          order by created_date desc";
        $res = $this->conn->query($query);

        return $res;
    }

    function getOrderParent($id) {
        $query = "SELECT s.supplier_name, u.name, o.* , date_format(o.created_date, '%d %M %Y') as order_date
                    FROM order_parent o, supplier s, users u 
                    WHERE o.supplier_id = s.supplier_id and u.user_id = o.created_by
          and o.order_id = $id";
        $res = $this->conn->query($query);

        return $res;
    }

    function getOrderDetails($id) {
        $query = "SELECT o.*, i.ingredient_name from order_product o, ingredient i where i.ingredient_id = o.ingredient_id and order_id = $id";
        $res = $this->conn->query($query);

        return $res;
    }

    function insertData($val, $outlet, $date, $user, $total, $supplier){
        $number = 'SS'.$date.rand(100,999).'00'.rand(0,10);
        $y= $number;
        $id = 1;
        $query = "SELECT MAX(order_id) as id from order_parent";
        $res = $this->conn->query($query);
        if ($res) {
            if ($res->num_rows > 0) {
                while ($row = $res->fetch_assoc()) {
                    $id = $row['id'] + 1;
                }
            }
        }
        $query = "INSERT INTO order_parent(order_id, outlet_id, created_by, created_date, number, 
subtotal, total, delivery_total, delivery_subtotal, remarks, supplier_id, is_delivered, is_paid, status) VALUES 
              ($id, $outlet,'$user','$date','$number',$total,$total,$total,$total,'',$supplier,false,false, 'new')";

        $this->conn->query($query);

        foreach($val as $product) {
            if(!empty($product->quantity) ) {
                $total_amount = $product->quantity * $product->price;
                $query = "INSERT INTO order_product( order_id, ingredient_id, quantity, delivery_quantity, unit_price, delivery_price,
 unit, subtotal, total, delivery_total) VALUES 
($id,$product->ingredient_id,$product->quantity,$product->quantity,$product->price,$product->price,'$product->unit',$total_amount,$total_amount, $total_amount)";
                $this->conn->query($query);
            }
        }
        return $number;
    }

    function update($field,$val,$id, $string){
        if(!$string) {
            $query = "update order_parent set $field = $val where order_id = $id ";
        } else {
            $query = "update order_parent set $field = '$val' where order_id = $id ";
        }
        $res = $this->conn->query($query);

        $update = false;
        if($field == 'is_paid') {
            $field_update = 'paid_date';
            $update = true;
        } else if($field == 'is_delivered') {
            $field_update = 'shipping_date';
            $update = true;
        }

        if($update) {
            $query = "update order_parent set $field_update = now() where order_id = $id ";
            $res = $this->conn->query($query);
        }

        return $res;
    }

    function updateFromNumber($field,$val,$id, $string){
        if(!$string) {
            $query = "update order_parent set $field = $val where number = '$id' ";
        } else {
            $query = "update order_parent set $field = '$val' where number = '$id' ";
        }
        $res = $this->conn->query($query);
        return $res;
    }

    function updateDetail($field,$val,$id, $string){
        if(!$string) {
            $query = "update order_product set $field = $val where id = $id ";
        } else {
            $query = "update order_product set $field = '$val' where id = $id ";
        }
        echo $query;
        $res = $this->conn->query($query);

        return $res;
    }
}
?>