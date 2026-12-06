<?php
/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Supplier{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db){
        $this->conn = $db;
    }

    // read users
    function getSupplierList(){

        $query = "SELECT u.* FROM supplier u order by supplier_name";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    // read users
    function getSupplierDropdown(){

        $query = "SELECT u.supplier_id as id, u.supplier_name as name 
        FROM supplier u order by supplier_name";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }


    function update($field,$val,$id){

        $query = "update supplier set $field = '".$this->conn->real_escape_string($val)."' where supplier_id = '$id' ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function insert($x){

        $query = "INSERT INTO supplier( supplier_name, address, contact_number, contact_person, 
  email, order_by) VALUES ('".$this->conn->real_escape_string($x->supplier_name)."','".$this->conn->real_escape_string($x->address)."','$x->contact_number','$x->contact_person',
  '$x->email', '$x->order_by')";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }


}
?>