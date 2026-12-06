<?php

include_once( "inc.func.php" );

// These must be at the top of your script, not inside a function
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$folder = '/admin';

require  $_SERVER['DOCUMENT_ROOT'] .$folder.'/vendor/autoload.php';
include_once  $_SERVER['DOCUMENT_ROOT'] .$folder.'/vendor/phpmailer/phpmailer/src/Exception.php';
include_once  $_SERVER['DOCUMENT_ROOT'] .$folder.'/vendor/phpmailer/phpmailer/src/PHPMailer.php';
include_once  $_SERVER['DOCUMENT_ROOT'] .$folder.'/vendor/phpmailer/phpmailer/src/SMTP.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/order.php';
include_once 'object/outlet.php';

$outletId = proses_input('get', 'outlet');
$id = proses_input('get', 'id');
$f = proses_input('get', 'f');

$user = proses_input('get', 'user');
$database = new Database();
$db = $database->getConnection();
$list = [];

if($db) {
    $order = new Order($db);
    $outlet  = new Outlet($db);
    if($f == 'submitOrder') {
        $date = proses_input('get', 'date');

        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);

        @$orders = $request->order;
        @$total = $request->total;
        @$remarks = $request->remarks;

        $message = "";


        foreach($orders as $val1) {
            if(!empty($val1[0]->supplier_id) ) {
                $supplier_id = $val1[0]->supplier_id;
                $supplier = $order->getSupplierData($supplier_id);
                if($supplier) {
                    $result = $outlet->checkCredential($outletId);
                    if ($result->num_rows > 0) {
                        while($row = $result->fetch_assoc()) {
                            $outlet_email = $row['primary_email'];
                            $outlet_name = $row['name'];
                            $outlet_pic = $row['contact_person'];
                            $outlet_address = $row['address'];
                            $outlet_number = $row['contact_number'];
                        }
                    }
                    if ($supplier->num_rows > 0) {
                        while($row = $supplier->fetch_assoc()) {
                            $email = $row['email'];
                            $name = $row['supplier_name'];
                            $cc_email = $row['cc_email'];
                            $pic = $row['contact_person'];
                        }
                    }
                    $html = "Dear ".$pic." (".$name."), <br>";
                    $html .= "Anda mendapatkan order baru dari Outlet ".$outlet_name." <br>";
                    $html .= "<p><table style='border:0px'>";
                    $html .= "<tr><td>Nama Outlet:</td><td>".$outlet_name."</td></tr>";
                    $html .= "<tr><td>Alamat:</td><td>".$outlet_address."</td></tr>";
                    $html .= "<tr><td>Email:</td><td>".$outlet_email."</td></tr>";
                    $html .= "<tr><td>Kontak Person:</td><td>".$outlet_pic."</td></tr>";
                    $html .= "<tr><td>Nomor Telp.:</td><td>".$outlet_number."</td></tr>";
                    $html .= "</table></p>";
                    $html .= "<br><table style='border:1px solid' width='100%'>";
                    $html .= "<tr style='padding-top: 12px;
                    padding-bottom: 12px;
                    text-align: left;
                    background-color: #4CAF50;
                    color: white; border:1px solid black'>";
                    $html .= "<td>No</td><td>Produk</td><td>Qty</td><td>Unit</td>";
                    $html .= "</tr>";
                    foreach($total as $tot) {
                        if($tot->supplier_id == $supplier_id ) {
                            $total_amount = $tot->total_amount;
                        }
                    }
                    $i = 1;
                    foreach($val1 as $product) {
                        if(!empty($product->quantity) ) {
                            $amount = $product->quantity * $product->price;
                            $html .= "<tr style='padding-top: 12px;
                                       padding-bottom: 12px;
                                        text-align: left;
                                        background-color: #f2f2f2;
                                        color: black; border:1px solid black'>";
                            $html .= "<td>".$i."</td>
                                        <td>".$product->product."</td>
                                        <td>".$product->quantity."</td>
                                        <td>".$product->unit."</td>";
                            $html .= "</tr>";
                            $i++;
                        }
                    }
                    $html .= "</table><br>";
                    $html .= "<br><table style='border:0px'>";
                    $html .= "<tr><td>Keterangan: </td><td>$remarks</td></tr>";
                    $html .= "</table><br>";
                    $html .= "Warmest Regards, <br>";
                    $html .= "Roll&Rock Management";


                    try {
                        $number = $order->insertData($val1, $outletId, $date, $user, $total_amount, $supplier_id);
                        try {
                            sendEmail($html, $email, $cc_email, $outlet_email, $outlet_name, 'Order baru No. '.$number . ' dari '.$outlet_name);
                            $order->updateFromNumber('status','sent', $number, true);
                        } catch (Exception $e) {
                            $message .= "Error ketika mengirim email, ".$e;
                        }
                    } catch (Exception $e) {
                        $message .= "Error ketika menyimpan data order, ".$e;
                    }
                }
            } else {
                $message .= "Data order tidak valid";
            }
        }
        return $message;
    } else if($f== 'getOrderList') {
        $result = $order->getCreateOrderList($outletId);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f== 'getOrder') {
        $result = $order->getOrderList($outletId);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f== 'getOrderParent') {
        $result = $order->getOrderParent($id);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f== 'getOrderDetails') {
        $result = $order->getOrderDetails($id);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'save') {
        $field = proses_input('get', 'field');
        $val = proses_input('get', 'val');
        $result = $order->update($field, $val, $id, false);
    } else if($f == 'saveDetail') {
        $field = proses_input('get', 'field');
        $val = proses_input('get', 'val');
        $result = $order->updateDetail($field, $val, $id, false);
    } else if($f == 'void') {
        $result = $order->getOrderParent($id);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $outletId = $row['outlet_id'];
                $supplierId = $row['supplier_id'];
                $number = $row['number'];
                $remarks = $row['remarks'];
                $total_amount = $row['total'];
            }
        }
        $result = $outlet->checkCredential($outletId);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                $outlet_email = $row['primary_email'];
                $outlet_name = $row['name'];
                $outlet_pic = $row['contact_person'];
                $outlet_address = $row['address'];
                $outlet_number = $row['contact_number'];
            }
        }
        $supplier = $order->getSupplierData($supplierId);
        if ($supplier->num_rows > 0) {
            while($row = $supplier->fetch_assoc()) {
                $email = $row['email'];
                $name = $row['supplier_name'];
                $cc_email = $row['cc_email'];
            }
        }
        $details = $order->getOrderDetails($id);
        $html = "Dear ".$name.", <br>";
        $html .= "Order dari Outlet ".$outlet_name." dengan nomor Order ".$number." telah dibatalkan. Mohon tidak mengirimkan order ini <br>";
        $html .= "<p><table style='border:0px'>";
        $html .= "<tr><td>Nama Outlet:</td><td>".$outlet_name."</td></tr>";
        $html .= "<tr><td>Alamat:</td><td>".$outlet_address."</td></tr>";
        $html .= "<tr><td>Email:</td><td>".$outlet_email."</td></tr>";
        $html .= "<tr><td>Kontak Person:</td><td>".$outlet_pic."</td></tr>";
        $html .= "<tr><td>Nomor Telp.:</td><td>".$outlet_number."</td></tr>";
        $html .= "</table></p>";
        $html .= "<br><table style='border:1px solid' width='100%'>";
        $html .= "<tr style='padding-top: 12px;
                    padding-bottom: 12px;
                    text-align: left;
                    background-color: #4CAF50;
                    color: white; border:1px solid black'>";
        $html .= "<td>No</td><td>Produk</td><td>Qty</td><td>Unit</td><td>Harga</td>
                    <td>Total</td>";
        $html .= "</tr>";

        $i = 1;
        if ($details->num_rows > 0) {
            while($row = $details->fetch_assoc()) {
                $html .= "<tr style='padding-top: 12px;
                                       padding-bottom: 12px;
                                        text-align: left;
                                        background-color: #f2f2f2;
                                        color: black; border:1px solid black'>";
                $html .= "<td>".$i."</td>
                                        <td>".$row['ingredient_name']."</td>
                                        <td>".$row['quantity']."</td>
                                        <td>".$row['unit']."</td>
                                        <td  style='text-align: right'>Rp.".number_format($row['unit_price'],0)."</td>
                                        <td  style='text-align: right'>Rp.".number_format($row['total'],2)."</td>";
                $html .= "</tr>";
                $i++;
            }
        }
        $html .= "<tr><td colspan='5' style='text-align: right'>TOTAL:</td><td  style='text-align: right'>Rp.".number_format($total_amount,2)."</td></tr>";
        $html .= "</table><br>";
        $html .= "<br><table style='border:0px'>";
        $html .= "<tr><td>Keterangan: </td><td>$remarks</td></tr>";
        $html .= "</table><br>";
        $html .= "Warmest Regards, <br>";
        $html .= "Roll&Rock Management";

        try {
            sendEmail($html, $email, $cc_email, $outlet_email, $outlet_name, "Order No. ".$number." dibatalkan dari ".$outlet_name);
            $order->update('status','void', $id, true);
        } catch (Exception $e) {
            $message .= "Error ketika mengirim email, ".$e;
        }
    }
    $db->close();
}

function sendEmail($html, $email, $cc, $outlet_email, $outlet_name, $subject) {
    if (!RollRock_external_integrations_enabled()) throw new RuntimeException('Email integration is disabled.');
    $mail = new PHPMailer(true);                              // Passing `true` enables exceptions

    //Server settings
    //$mail->SMTPDebug = 2;                                 // Enable verbose debug output
    $mail->isSMTP();                                      // Set mailer to use SMTP
    $mail->Host = RollRock_env('SMTP_HOST');  // Specify main and backup SMTP servers
    $mail->SMTPAuth = true;                               // Enable SMTP authentication
    $mail->Username = RollRock_env('SMTP_USERNAME');                 // SMTP username
    $mail->Password = RollRock_env('SMTP_PASSWORD');                           // SMTP password
    $mail->SMTPSecure = 'tls';                            // Enable TLS encryption, `ssl` also accepted

    $mail->Port = 587;                                    // TCP port to connect to

    //Recipients

    $mail->setFrom(RollRock_env('MAIL_FROM'), 'Roll&Rock');
    $mail->addAddress($email);     // Add a recipient
    $mail->addAddress($outlet_email, $outlet_name);
    if($cc) {
        $mail->addCC($email);
    }

    $mail->addReplyTo(RollRock_env('MAIL_FROM'), 'Roll&Rock');

    //Attachments
    //$mail->addAttachment('/var/tmp/file.tar.gz');         // Add attachments
    //$mail->addAttachment('/tmp/image.jpg', 'new.jpg');    // Optional name

    //Content
    $mail->isHTML(true);                                  // Set email format to HTML
    $mail->Subject = $subject;
    $mail->Body    = $html;
    $mail->send();
}
?>
