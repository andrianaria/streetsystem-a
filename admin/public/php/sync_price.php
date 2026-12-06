<?php
/**
 * Created by PhpStorm.
 * User: user
 * Date: 5/21/2021
 * Time: 12:03 PM
 */

include_once( "inc.func.php" );

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/franchisor.php';
include_once 'object/stock_usage.php';

$database = new Database();
$db = $database->getConnection();
$db_f = $database->getFranchiseConnection();
$list = [];

if($db && $db_f) {
    $stock = new StockUsage($db);
    $result = $stock->updateIngredientPrice();
}
?>
