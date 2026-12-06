<?php
/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class Account{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db){
        $this->conn = $db;
    }

    function getAccountList(){

        $query = "SELECT a.*, b.bank_name FROM account a, bank b 
        WHERE a.bank_id = b.id";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getLastBalance($id, $mo){
        $query = "
                SELECT a.id, o.name, o.account_id, o.sync_id, (a.income - b.expense) as amount from 
                    (select cfd.outlet_id as id, coalesce(sum(amount),0) as income from cash_flow_daily cfd
                    left join category c on c.category_id = cfd.category_id 
                    where c.type = 'INCOME'and cfd.cash_date like '".$mo."%'
                    group by cfd.outlet_id ) a
                LEFT JOIN
                    (select  cfd.outlet_id as id, coalesce(sum(amount),0) as expense from cash_flow_daily cfd
                    left join category c on c.category_id = cfd.category_id 
                     where c.type = 'EXPENSE' and cfd.cash_date like '".$mo."%'
                     group by cfd.outlet_id) b on a.id = b.id
                 LEFT JOIN outlet o on o.id = a.id";
        if($id != 0) {
            $query .=" where o.account_id = $id ";
        }
        $query .=" ORDER BY account_id, o.id";
        //echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function getLastCash($id){
        $query = "
                SELECT o.id, o.name, cash_end FROM rollrock_admin.cash_flow_header, rollrock_admin.outlet o 
where outlet_id = o.id and cash_date = subdate(current_date, 1) ";
        if($id != 0) {
            $query .=" and o.account_id = $id ";
        }
        $query .=" order by o.id";
        //echo $query;
        $res = $this->conn->query($query);
        return $res;
    }

    function getBirthday($id, $startDate, $endDate) {
        $query = "select COALESCE(SUM(so.amount),0) as total from rollrock_admin.cash_flow_daily so, outlet o
                  where so.outlet_id = o.id and so.payment_id IN (17)  and
                  so.cash_date >= '$startDate' and so.cash_date <= '$endDate'
                  AND o.account_id = $id ";
        $res = $this->conn->query($query);
        return $res;
    }
}
?>