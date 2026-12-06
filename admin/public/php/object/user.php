<?php
/**
 * Created by PhpStorm.
 * User: Ria
 * Date: 19/08/2016
 * Time: 14:38
 */

class User{
    // database connection and table name
    private $conn;

    // constructor with $db as database connection
    public function __construct($db){
        $this->conn = $db;
    }

    // read users
    function getUserList(){

        $query = "SELECT u.*,
            IF(u.role_id IN ('1','2','3','5'), u.role_id, '3') as effective_role_id,
            GROUP_CONCAT(o.name ORDER BY o.name SEPARATOR ', ') as outlet_name,
            COALESCE(r.role_name, 'Staff') as role_name
        FROM users u
        LEFT JOIN outlet o ON FIND_IN_SET(o.id, u.outlet_id)
        LEFT JOIN roles r ON r.role_id = IF(u.role_id IN ('1','2','3','5'), u.role_id, '3')
        GROUP BY u.user_id, u.user_password, u.outlet_id, u.name, u.role_id, u.active, r.role_name";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function getRoleList(){

        $query = "select role_id as id, role_name as name
         from roles
         where role_id in (1,2,3,5)
         order by role_id asc
         ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function update($field,$val,$id){

        $allowed = ['user_password', 'outlet_id', 'name', 'role_id', 'active'];
        if (!in_array($field, $allowed)) return false;
        if ($field === 'role_id' && !in_array((string)$val, ['1', '2', '3', '5'])) {
            $val = '3';
        }
        $query = "update users set $field = '".$this->conn->real_escape_string($val)."' where user_id = '".$this->conn->real_escape_string($id)."' ";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }

    function insert($x){

        $outletId = $this->conn->real_escape_string((string)($x->outlet_id ?? ''));
        if (is_array($x->outlet_id ?? null)) {
            $outletId = $this->conn->real_escape_string(implode(',', $x->outlet_id));
        }
        $roleId = (string)($x->role_id ?? '3');
        if (!in_array($roleId, ['1', '2', '3', '5'])) {
            $roleId = '3';
        }
        $password = (string)($x->user_password ?? '');
        $passwordHash = preg_match('/^[a-f0-9]{32}$/i', $password) ? $password : md5($password);
        $query = "INSERT INTO users(user_id, user_password, outlet_id, name, role_id) 
                    VALUES ('".$this->conn->real_escape_string($x->user_id)."', '".$this->conn->real_escape_string($passwordHash)."','$outletId', '".$this->conn->real_escape_string($x->name)."', ".$this->conn->real_escape_string($roleId).")";
        //echo $query;

        $res = $this->conn->query($query);

        return $res;
    }


}
?>
