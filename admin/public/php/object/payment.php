<?php
/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Payment{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db){
        $this->conn = $db;
    }

    // read Payment
    function readActive(){

        $query = "select *
         from outlet         
         where status='ACTIVE'
         order by name asc ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getOutletList(){

        $query = "select *
         from outlet                 
         order by name asc ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function checkCredential($outlet){

        $query = "select *
         from outlet         
         where status='ACTIVE'
         and id = $outlet";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getStockList($outlet,$id){

        $query = "SELECT s.stock_item_id as id, ingredient.ingredient_id, ingredient_name as product, unit, ingredient.remarks, 
                    supplier.supplier_name as supplier, s.stock, s.remarks as catatan 
                    from ingredient, supplier, stock_count sc, stock_count_detail s 
                    WHERE ingredient.supplier_id = supplier.supplier_id and s.ingredient_id = ingredient.ingredient_id and 
                    s.stock_id = sc.stock_id and ingredient.outlet_id = sc.outlet_id and ingredient.outlet_id = $outlet
                    and s.stock_id = $id";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getEmailStockList($outlet, $id){

        $query = "SELECT s.stock_item_id as id, ingredient.ingredient_id, ingredient_name as product, ingredient.min_stock,
 ingredient.order_stock, unit, 
                    supplier.supplier_name as supplier, s.stock, s.remarks, ingredient.supplier_id  
                    from ingredient, supplier, stock_count sc, stock_count_detail s 
                    WHERE ingredient.supplier_id = supplier.supplier_id and s.ingredient_id = ingredient.ingredient_id and 
                    s.stock_id = sc.stock_id and ingredient.outlet_id = sc.outlet_id and ingredient.outlet_id = $outlet 
                    and s.stock_id = $id 
                    order by ingredient.supplier_id";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getIngredientList($outlet){

        $query = "SELECT ingredient.ingredient_id, ingredient_name as product, unit, ingredient.remarks, 
                    supplier.supplier_name as supplier
                    from ingredient, supplier
                    WHERE ingredient.supplier_id = supplier.supplier_id  
                    and ingredient.outlet_id = $outlet and ingredient.active is true";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function checkToday($outlet,$date){

        $query = "select * from stock_count where stock_id = (select max(stock_id) from stock_count where outlet_id = $outlet) and 
          stock_date > '$date'";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function create($outlet, $user){

        //echo "hey";

        $query = "INSERT INTO stock_count(stock_date, outlet_id, remarks, created_by, created_date) 
              VALUES ('".gmdate('Y-m-d')."',$outlet,'','$user','".gmdate('Y-m-d')."') ";
        //echo $query;
        $res = $this->conn->query($query);

       // print_r($res);
        if($res) {
            $id = $this->conn->insert_id;
            $res1 = $this->getIngredientList($outlet);
            print_r($res1);

            if ($res1->num_rows > 0) {
                while ($row = $res1->fetch_assoc()) {
                    $query = "INSERT INTO stock_count_detail(stock_id, ingredient_id, stock, remarks, 
created_by, created_date, last_modified_by, last_modified_date) 
VALUES ($id,".$row['ingredient_id'].",0,'','$user','".gmdate('Y-m-d')."','$user','".gmdate('Y-m-d')."')";
                    echo $query;
                    $this->conn->query($query);
                }
            }
        }

        return $res;
    }

    function saveStock( $id, $stock, $user){

        //echo "hey";

        $query = "UPDATE stock_count_detail SET STOCK = $stock, LAST_MODIFIED_BY = '$user', LAST_MODIFIED_DATE = '".gmdate('Y-m-d')."'
        WHERE STOCK_ITEM_ID = $id";
       // echo $query;
        $res = $this->conn->query($query);

        // print_r($res);

        return $res;
    }

    function saveRemarks( $id, $remarks, $user){

        //echo "hey";

        $query = "UPDATE stock_count_detail SET REMARKS = '".$this->conn->real_escape_string($remarks)."', LAST_MODIFIED_BY = '$user', LAST_MODIFIED_DATE = '".gmdate('Y-m-d')."'
        WHERE STOCK_ITEM_ID = $id";
        //echo $query;
        $res = $this->conn->query($query);

        // print_r($res);

        return $res;
    }

    function updateStatus($outlet, $id, $status){

        $query = "UPDATE stock_count SET STATUS = '$status' WHERE STOCK_ID = $id and OUTLET_ID = $outlet";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function update($field,$val,$id){

        $query = "update outlet set $field = '".$this->conn->real_escape_string($val)."' where id = '$id' ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function insert($x){
        $query = "INSERT INTO outlet( name, address, contact_number, contact_person, 
  email, remarks,status) VALUES ('". $this->conn->real_escape_string($x->name)."','".$this->conn->real_escape_string($x->address)."','$x->contact_number','$x->contact_person',
  '$x->email', '".$this->conn->real_escape_string($x->remarks)."','$x->status')";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }



}
?>