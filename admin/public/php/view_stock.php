<?php
include_once( "inc.func.php" );

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/outlet.php';

$outletId = proses_input('get', 'outlet');
$f = proses_input('get', 'f');
$user = proses_input('get', 'user');
$database = new Database();
$db = $database->getConnection();

$list = [];
if($db) {
     if($f == 'viewRekomendasi') {
        $id = proses_input('get', 'id');
        $outlet = new Outlet($db);
        $result = $outlet->checkCredential($outletId);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                $email = $row['email'];
                $name = $row['name'];
                $pic = $row['contact_person'];
            }
        }

        $html = "Dear ".$pic.", <br>";
        $html .= "Berikut adalah laporan stok terbaru untuk anda untuk Outlet ".$name." <br>";
        $html .= "<p><table style='border:1px solid'>";
        $html .= "<tr style='padding-top: 12px;
                    padding-bottom: 12px;
                    text-align: left;
                    background-color: #4CAF50;
                    color: white; border:1px solid black'>";
        $html .= "<td>No</td><td>Supplier</td><td>Produk</td><td>Unit</td><td>Minimal Stok</td><td>Kebutuhan Per Minggu</td>
                    <td>Stok Sekarang</td><td>Catatan</td>";

        $html .= "</tr>";
        $result = $outlet->getEmailStockList($outletId, $id);
        if ($result->num_rows > 0) {
            $i = 1;
            while($row = $result->fetch_assoc()) {
                $stock = $row['stock'];
                $min_stock = $row['min_stock'];
                $ord_stock = $row['order_stock'];
                if($stock < $min_stock) {
                    $color =  'red';
                } else if($stock < $ord_stock) {
                    $color =  'orange';
                } else {
                    $color = 'black';
                }
                $html .= "<tr style='padding-top: 12px;
                    padding-bottom: 12px;
                    text-align: left;
                    background-color: #f2f2f2;
                    color: black; border:1px solid black'>";
                $html .= "<td>".$i."</td>
                    <td>".$row['supplier']."</td>
                    <td>".$row['product']."</td>
                    <td>".$row['unit']."</td>
                    <td>".$row['min_stock']."</td><td>".$row['order_stock']."</td>
                    <td style='color:".$color.";font-weight:bold'>".$row['stock']."</td><td>".$row['remarks']."</td>";
                $html .= "</tr>";
                $i++;
            }
        }
        $html .= "</table></p>";

        $result = $outlet->getEmailStockList($outletId, $id);
        if ($result->num_rows > 0) {
            $html .= "Rekomendasi Order Anda<br>";

            $i = 1;
            $supplier_id = "";
            while ($row = $result->fetch_assoc()) {
                $supp = $row['supplier_id'];
                $stock = $row['stock'];
                $min_stock = $row['min_stock'];
                $ord_stock = $row['order_stock'];
                $must_order = round($ord_stock - $stock);
                if($supp != $supplier_id) {
                    if($supplier_id !="") {
                        if($i == 1) {
                            $html .= "<tr style='padding-top: 12px;
                                padding-bottom: 12px;            
                                text-align: left;            
                                background-color: #f2f2f2;           
                                color: black; border:1px solid black'>";
                            $html .= "<td> Tidak ada produk untuk diorder</td>";
                            $html .= "</tr>";
                        }
                        $html .= "</table></p>";
                    }
                    $html .= "<b>Supplier : ".$row['supplier']."</b><br>";
                    $html .= "<p><table style='border:1px solid'>";
                    $html .= "<tr style='padding-top: 12px;
                    padding-bottom: 12px;
                    text-align: left;
                    background-color: #4CAF50;
                    color: white; border:1px solid black'>";
                    $html .= "<td>No</td><td>Supplier</td><td>Produk</td><td>Unit</td>
                    <td>Stok Sekarang</td><td>Rekomendasi Order (Kebutuhan per minggu)</td></tr>";
                    $supplier_id = $supp;
                    $i = 1;
                }

                if($must_order > 0) {
                    $html .= "<tr style='padding-top: 12px;
                    padding-bottom: 12px;
                    text-align: left;
                    background-color: #f2f2f2;
                    color: black; border:1px solid black'>";
                    $html .= "<td>" . $i . "</td>
                    <td>" . $row['supplier'] . "</td>
                    <td>" . $row['product'] . "</td>
                    <td>" . $row['unit'] . "</td>
                    <td>" . $row['stock'] . "</td><td>" . $must_order . " " . $row['unit'] . "</td>";
                    $html .= "</tr>";
                    $i++;
                }
            }
        }
        if($i != 1) {
            $html .= "</table></p>";
        }
        $html .= "Warmest Regards, <br>";
        $html .= "Roll&Rock Management";
        print_r($html);
    }
    $db->close();
}
?>