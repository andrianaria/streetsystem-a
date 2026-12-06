<?php
/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Bonus{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db){
        $this->conn = $db;
    }

    // get Bonus Scheme for specific outlet
    function getBonus($outlet){
        $query = "select target, bonus from rollrock_admin.bonus_scheme where outlet_id = $outlet";
        $res = $this->conn->query($query);
        return $res;
    }
}
?>