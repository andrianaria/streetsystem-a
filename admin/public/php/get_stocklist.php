<?php
include_once( "inc.func.php" );

use GuzzleHttp\Client;

function sendEmailViaResend($toEmails, $subject, $htmlBody)
{
    // Reads from admin/.env via inc.func.php + dotenv
    if (!RollRock_external_integrations_enabled()) throw new RuntimeException('Email integration is disabled.');
    $apiKey = RollRock_env('RESEND_API_KEY');
    $from = RollRock_env('RESEND_FROM');
    $replyTo = $_ENV['RESEND_REPLY_TO'] ?? null;

    if (empty($apiKey) || $from === '') {
        throw new Exception('RESEND_API_KEY is not set');
    }

    $to = $toEmails;
    if (is_string($toEmails)) {
        $to = [$toEmails];
    }

    $payload = [
        'from' => $from,
        'to' => $to,
        'subject' => $subject,
        'html' => $htmlBody,
    ];
    if (!empty($replyTo)) {
        $payload['reply_to'] = $replyTo;
    }

    $client = new Client([
        'base_uri' => 'https://api.resend.com',
        'timeout' => 20,
    ]);

    $res = $client->post('/emails', [
        'headers' => [
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type' => 'application/json',
        ],
        'json' => $payload,
    ]);

    $status = $res->getStatusCode();
    $body = (string) $res->getBody();

    if ($status < 200 || $status >= 300) {
        throw new Exception('Resend API error: HTTP ' . $status . ' ' . $body);
    }

    return $body;
}

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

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

function canViewStockOpnameHistory($db, $userId)
{
    $userEsc = $db->real_escape_string($userId ?? '');
    if ($userEsc === '') return false;
    $res = $db->query("SELECT role_id FROM users WHERE user_id = '$userEsc' LIMIT 1");
    if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        return $row['role_id'] == '1' || $row['role_id'] == '4';
    }
    return false;
}

if($db) {
    if($f == 'checktoday') {
        $date = proses_input('get', 'date');
        $outlet = new Outlet($db);
        $result = $outlet->checkToday($outletId, $date);

        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
	    } else if ($f == 'create') {
	        $fraction = proses_input('get', 'fraction');
	        $debugFlag = proses_input('get', 'debug');
	        $dateOfStockTaking = proses_input('get', 'date_of_stock_taking');
	        $timeOfStockTaking = proses_input('get', 'time_of_stock_taking');
	        if($fraction == 'true' || $fraction == 'FRACTION' || $fraction == 'fraction') {
	            $type = 'FRACTION';
	        }
	        else {
	            $type = '';
	        }
	        $outlet = new Outlet($db);
	        $json = new stdClass();
	        $json->success = 0;

	        // Debug helpers (only included when debug=1)
	        $debug = [];
	        if($debugFlag == '1' || $debugFlag == 'true') {
	            $debug["errors"] = [];
	            $debug["outlet_id"] = $outletId;
	            $syncRes = $db->query("SELECT sync_id FROM outlet WHERE id = ".intval($outletId)." LIMIT 1");
	            $syncId = null;
	            if($syncRes && $syncRes->num_rows > 0) {
	                $row = $syncRes->fetch_assoc();
	                $syncId = $row["sync_id"];
	            }
	            $debug["sync_id"] = $syncId;
	            $franchiseeOutletId = null;
	            if(!empty($syncId)) {
	                $fo = $db->query("SELECT id FROM rollrock_franchisee.outlet WHERE ref_id = ".intval($syncId)." LIMIT 1");
	                if($fo && $fo->num_rows > 0) {
	                    $row = $fo->fetch_assoc();
	                    $franchiseeOutletId = $row["id"];
	                }
	            }
	            $debug["franchisee_outlet_id"] = $franchiseeOutletId;

	            if(!empty($franchiseeOutletId)) {
	                $franchiseeOutletIdInt = intval($franchiseeOutletId);
	                $counts = [];
		                // Catalog selection rule: catalogs are filtered by category_id (from catalog_category/category_outlet)
		                if(!isset($debug["sql"])) $debug["sql"] = [];
		                $debug["sql"]["catalog_by_category"] = "SELECT DISTINCT c.id, c.name, c.recipe_id, c.category_id
FROM rollrock_franchisee.category_outlet co
JOIN rollrock_franchisee.catalog_category cc ON cc.id = co.category_id
JOIN rollrock_franchisee.catalog c ON c.category_id = cc.id
WHERE co.outlet_id = $franchiseeOutletIdInt
  AND c.is_active IS TRUE AND c.is_deleted IS FALSE
LIMIT 50";

		                $sqlCategoryOutlet = "SELECT COUNT(*) as c FROM rollrock_franchisee.category_outlet WHERE outlet_id = $franchiseeOutletIdInt";
		                $r = $db->query($sqlCategoryOutlet);
		                if(!$r) $debug["errors"]["category_outlet_count"] = $db->error;
		                $counts["category_outlet_rows"] = ($r && ($x=$r->fetch_assoc())) ? intval($x["c"]) : null;
		                $sqlCatalogs = "SELECT COUNT(DISTINCT c.id) as c
		                    FROM rollrock_franchisee.category_outlet co
		                    JOIN rollrock_franchisee.catalog_category cc ON cc.id = co.category_id
		                    JOIN rollrock_franchisee.catalog c ON c.category_id = cc.id
		                    WHERE co.outlet_id = $franchiseeOutletIdInt";
		                $r = $db->query($sqlCatalogs);
		                if(!$r) $debug["errors"]["catalogs_count"] = $db->error;
		                $counts["catalog_category_catalogs"] = ($r && ($x=$r->fetch_assoc())) ? intval($x["c"]) : null;
		                $sqlActiveCatalogs = "SELECT COUNT(DISTINCT c.id) as c
		                    FROM rollrock_franchisee.category_outlet co
		                    JOIN rollrock_franchisee.catalog_category cc ON cc.id = co.category_id
		                    JOIN rollrock_franchisee.catalog c ON c.category_id = cc.id
		                    WHERE co.outlet_id = $franchiseeOutletIdInt AND c.is_active IS TRUE AND c.is_deleted IS FALSE";
		                $r = $db->query($sqlActiveCatalogs);
		                if(!$r) $debug["errors"]["active_catalogs_count"] = $db->error;
		                $counts["active_catalogs"] = ($r && ($x=$r->fetch_assoc())) ? intval($x["c"]) : null;
			                $sqlRawMaterialCount = "WITH RECURSIVE roots AS (
			                    SELECT DISTINCT c.recipe_id
			                    FROM rollrock_franchisee.category_outlet co
			                    JOIN rollrock_franchisee.catalog_category cc ON cc.id = co.category_id
			                    JOIN rollrock_franchisee.catalog c ON c.category_id = cc.id
			                    WHERE co.outlet_id = $franchiseeOutletIdInt AND c.is_active IS TRUE AND c.is_deleted IS FALSE AND c.recipe_id IS NOT NULL
			                ),
			                rc_tree AS (
			                    SELECT r.recipe_id AS root_recipe_id, rc.raw_material_id, rc.recipe_id_component
			                    FROM roots r
			                    JOIN rollrock_franchisee.recipe_component rc ON rc.recipe_id = r.recipe_id
			                    UNION ALL
			                    SELECT t.root_recipe_id, rc2.raw_material_id, rc2.recipe_id_component
			                    FROM rc_tree t
			                    JOIN rollrock_franchisee.recipe_component rc2 ON rc2.recipe_id = t.recipe_id_component
			                )
			                SELECT COUNT(DISTINCT rc_tree.raw_material_id) as c
			                FROM rc_tree
			                WHERE rc_tree.raw_material_id IS NOT NULL";
		                $r = $db->query($sqlRawMaterialCount);
		                if(!$r) $debug["errors"]["raw_materials_count"] = $db->error;
		                $counts["distinct_raw_materials"] = ($r && ($x=$r->fetch_assoc())) ? intval($x["c"]) : null;
		                $debug["counts"] = $counts;

		                // Also include the actual derive SQL used for stock creation (copy/paste friendly)
		                if(true) {
			                    $sqlDeriveIngredients = "
WITH RECURSIVE roots AS (
    SELECT DISTINCT c.recipe_id
    FROM rollrock_franchisee.category_outlet co
    JOIN rollrock_franchisee.catalog_category cc ON cc.id = co.category_id
    JOIN rollrock_franchisee.catalog c ON c.category_id = cc.id
    WHERE co.outlet_id = $franchiseeOutletIdInt
      AND c.is_active IS TRUE
      AND c.is_deleted IS FALSE
      AND c.recipe_id IS NOT NULL
),
rc_tree AS (
    SELECT r.recipe_id AS root_recipe_id, rc.raw_material_id, rc.recipe_id_component
    FROM roots r
    JOIN rollrock_franchisee.recipe_component rc ON rc.recipe_id = r.recipe_id
    UNION ALL
    SELECT t.root_recipe_id, rc2.raw_material_id, rc2.recipe_id_component
    FROM rc_tree t
    JOIN rollrock_franchisee.recipe_component rc2 ON rc2.recipe_id = t.recipe_id_component
)
SELECT DISTINCT
    rm.id AS ingredient_id,
    rm.name AS product,
    COALESCE(rm.usage_unit, 'gr') AS unit,
    (rm.unit_price / NULLIF(rm.usable_weight, 0)) AS cost_per_fraction_unit,
    rm.unit_price AS unit_price,
    rm.usable_weight AS usable_weight
FROM rc_tree
JOIN rollrock_franchisor.catalog rm ON rm.id = rc_tree.raw_material_id
WHERE rc_tree.raw_material_id IS NOT NULL
ORDER BY rm.name ASC
";
			                }

		                $debug["sql"] = [
		                    "category_outlet_count" => $sqlCategoryOutlet,
		                    "catalogs_count" => $sqlCatalogs,
		                    "active_catalogs_count" => $sqlActiveCatalogs,
		                    "raw_materials_count" => $sqlRawMaterialCount,
		                    "derive_ingredients" => $sqlDeriveIngredients,
		                ];
		            }
		        }

	        // Validate mapping for FRACTION mode
	        if($type === 'FRACTION') {
	            $syncRes = $db->query("SELECT sync_id FROM outlet WHERE id = ".intval($outletId)." LIMIT 1");
	            $syncId = null;
	            if($syncRes && $syncRes->num_rows > 0) {
	                $row = $syncRes->fetch_assoc();
	                $syncId = $row["sync_id"];
	            }
	            if(empty($syncId)) {
	                $json->error = "OUTLET_SYNC_ID_MISSING";
	                $json->message = "Outlet sync_id kosong, tidak bisa derive ingredients dari menu/recipe.";
	                if(!empty($debug)) $json->debug = $debug;
	                echo json_encode($json,JSON_NUMERIC_CHECK);
	                $db->close();
	                exit;
	            }
	            $fo = $db->query("SELECT id FROM rollrock_franchisee.outlet WHERE ref_id = ".intval($syncId)." LIMIT 1");
	            if(!$fo || $fo->num_rows === 0) {
	                $json->error = "FRANCHISEE_OUTLET_NOT_FOUND";
	                $json->message = "Tidak menemukan rollrock_franchisee.outlet untuk ref_id = sync_id outlet ini.";
	                if(!empty($debug)) $json->debug = $debug;
	                echo json_encode($json,JSON_NUMERIC_CHECK);
	                $db->close();
	                exit;
	            }
	        }

	        $result = $outlet->create($outletId, $user, $type, $dateOfStockTaking, $timeOfStockTaking);

	        // Check if details were created
	        $createdStockId = null;
	        $detailCount = 0;
	        $r = $db->query("SELECT max(stock_id) as id FROM stock_count WHERE outlet_id = ".intval($outletId)." AND status='DRAFT'");
	        if($r && $r->num_rows > 0) {
	            $row = $r->fetch_assoc();
	            $createdStockId = $row["id"];
	        }
	        if(!empty($createdStockId)) {
	            $r = $db->query("SELECT COUNT(*) as c FROM stock_count_detail WHERE stock_id = ".intval($createdStockId));
	            if($r && $r->num_rows > 0) {
	                $row = $r->fetch_assoc();
	                $detailCount = intval($row["c"]);
	            }
	        }

	        if($createdStockId && $detailCount > 0) {
	            $json->success = 1;
	            $json->stock_id = intval($createdStockId);
	            $json->detail_count = $detailCount;
	        } else {
	            $json->error = ($type === 'FRACTION') ? "NO_INGREDIENTS_DERIVED" : "NO_INGREDIENTS";
	            $json->message = ($type === 'FRACTION')
	                ? "Tidak ada ingredients (raw materials) yang ter-derive dari menu/recipe untuk outlet ini."
	                : "Tidak ada ingredient untuk outlet ini.";
	            $json->stock_id = $createdStockId ? intval($createdStockId) : null;
	            $json->detail_count = $detailCount;
	        }

	        if(!empty($debug)) $json->debug = $debug;
	        echo json_encode($json,JSON_NUMERIC_CHECK);
	    } else if ($f == 'publish') {
	        $id = proses_input('get', 'id');
	        $outlet = new Outlet($db);
	        $result = $outlet->publishStockCount($outletId, $id, $user);
	        $json = new stdClass();
	        $json->success = $result ? 1 : 0;
	        echo json_encode($json,JSON_NUMERIC_CHECK);
	    } else if ($f == 'saveStockTakingDateTime') {
	        $id = proses_input('get', 'id');
	        $dateOfStockTaking = proses_input('get', 'date_of_stock_taking');
	        $timeOfStockTaking = proses_input('get', 'time_of_stock_taking');
	        $outlet = new Outlet($db);
	        $result = $outlet->updateStockTakingDateTime($outletId, $id, $dateOfStockTaking, $timeOfStockTaking, $user);
	        $json = new stdClass();
	        $json->success = $result ? 1 : 0;
	        if(!$result) {
	            $json->error = $db->error ? $db->error : "Update failed (maybe not DRAFT or missing columns)";
	        }
	        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if ($f == 'deleteDraft') {
	        $id = proses_input('get', 'id');
	        $outlet = new Outlet($db);
	        $result = $outlet->deleteDraftStockCount($outletId, $id, $user);
	        $json = new stdClass();
	        $json->success = $result ? 1 : 0;
	        $json->affected_rows = $db->affected_rows;
	        echo json_encode($json,JSON_NUMERIC_CHECK);
	    } else if ($f == 'history') {
	        if (!canViewStockOpnameHistory($db, $user)) {
	            http_response_code(403);
	            echo json_encode(['success' => 0, 'message' => 'Tidak punya akses history stock opname.'], JSON_NUMERIC_CHECK);
	            $db->close();
	            exit;
	        }
	        $dateStart = proses_input('get', 'date_start');
	        $dateEnd = proses_input('get', 'date_end');
	        $page = proses_input('get', 'page');
	        $pageSize = proses_input('get', 'page_size');
	        $outlet = new Outlet($db);
	        $result = $outlet->getStockCountHistory($outletId, $dateStart, $dateEnd, $page ? $page : 1, $pageSize ? $pageSize : 20);
	        if ($result && $result->num_rows > 0) {
	            while ($row = $result->fetch_assoc()) {
	                array_push($list, $row);
	            }
	        }
	        $total = 0;
	        $countResult = $outlet->getStockCountHistoryCount($outletId, $dateStart, $dateEnd);
	        if ($countResult && $countResult->num_rows > 0) {
	            $countRow = $countResult->fetch_assoc();
	            $total = intval($countRow['total'] ?? 0);
	        }
	        $json = new stdClass();
	        $json->records = $list;
	        $json->total = $total;
	        $json->page = intval($page ? $page : 1);
	        $json->page_size = intval($pageSize ? $pageSize : 20);
	        echo json_encode($json,JSON_NUMERIC_CHECK);
	    } else if ($f == 'activities') {
	        if (!canViewStockOpnameHistory($db, $user)) {
	            http_response_code(403);
	            echo json_encode(['success' => 0, 'message' => 'Tidak punya akses activity stock opname.'], JSON_NUMERIC_CHECK);
	            $db->close();
	            exit;
	        }
	        $id = proses_input('get', 'id');
	        $outlet = new Outlet($db);
	        $result = $outlet->getStockCountActivities($outletId, $id);
	        if ($result && $result->num_rows > 0) {
	            while ($row = $result->fetch_assoc()) {
	                array_push($list, $row);
	            }
	        }
	        $json = new stdClass();
	        $json->records = $list;
	        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if ($f == 'detail') {
        if (!canViewStockOpnameHistory($db, $user)) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Tidak punya akses detail stock opname.'], JSON_NUMERIC_CHECK);
            $db->close();
            exit;
        }
        $id = proses_input('get', 'id');
        $outlet = new Outlet($db);
        $detail = $outlet->getStockCountDetail($outletId, $id);
        if (!$detail['stock']) {
            http_response_code(404);
            echo json_encode(['success' => 0, 'message' => 'Stock opname tidak ditemukan.'], JSON_NUMERIC_CHECK);
            $db->close();
            exit;
        }
        echo json_encode(['success' => 1, 'stock' => $detail['stock'], 'items' => $detail['items']], JSON_NUMERIC_CHECK);
    } else  if ($f == 'saveStock'){
        $id = proses_input('get', 'id');
        $stock = proses_input('get', 'stock');
        $stockId = proses_input('get', 'stockid');
        $value = proses_input('get', 'value');
        $outlet = new Outlet($db);
        $result = $outlet->saveStock($user, $id, $stock, $value, $stockId);
        $json = new stdClass();
        $json->records = $list;

        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else  if ($f == 'saveRemarks'){
        $id = proses_input('get', 'id');
        $remarks = proses_input('get', 'remarks');
        $outlet = new Outlet($db);
        $result = $outlet->saveRemarks($id, $remarks, $user);
        $json = new stdClass();
        $json->records = $list;

        echo json_encode($json,JSON_NUMERIC_CHECK);
	    } else if($f == 'emailOwner') {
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
	        $html .= "<td>No</td><td>Produk</td><td>Unit</td><td>Minimal Stok</td><td>Kebutuhan Per Minggu</td>
	                    <td>Stok Sekarang</td><td>Harga</td><td>Value</td><td>Catatan</td>";
	        $html .= "</tr>";
	        $result = $outlet->getEmailStockList($outletId, $id);
	        $grandTotal = 0;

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
	                $value = isset($row['value']) ? floatval($row['value']) : 0;
	                $grandTotal += $value;
	                $html .= "<td>".$i."</td>
	                    <td>".$row['product']."</td>
	                    <td>".$row['unit']."</td>
	                    <td>".$row['min_stock']."</td><td>".$row['order_stock']."</td>
	                    <td style='color:".$color.";font-weight:bold'>".$row['stock']."</td>
	                    <td>Rp.".number_format($row['price'],0)."</td>
	                    <td>Rp.".number_format($value,0)."</td>
	                    <td>".$row['remarks']."</td>";
	                $html .= "</tr>";
	                $i++;
	            }
	        }

	        $html .= "</table></p>";
	        $html .= "<p><b>Total Inventory Value: Rp.".number_format($grandTotal,0)."</b></p>";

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
                    <td>" . $row['stock'] . "</td><td>" . $must_order . " " . $row['unit'] . "</td>
                    ";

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
        try {
            $subject = 'Stock Update '.gmdate('d/m/Y') . ' for '.$name;
            $emailArray = array_filter(array_map('trim', explode(",", $email)));
            sendEmailViaResend($emailArray, $subject, $html);
            // Keep legacy behavior but map to new status.
            $result = $outlet->updateStatus($outletId, $id, 'PUBLISHED');
            echo 1;
        } catch (Throwable $e) {
            // Avoid leaking secrets; return simple error code
            echo 2;
        }
    } else if($f == 'emailIssue') {
        $issue = proses_input('get', 'issue');
        $outletId = proses_input('get', 'outlet');
        $user = proses_input('get', 'user');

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
        $html .= "Berikut adalah laporan issue dari ".$user. " untuk anda pada Outlet ".$name." <br>";
        $html .= "<p>".$issue."</p>";
        $html .= "<p> Warmest Regards, <br>";
        $html .= "Roll&Rock Management </p>";

        try {
            $subject = 'Lapor Issue '.gmdate('d/m/Y') . ' for '.$name;
            $emailArray = array_filter(array_map('trim', explode(",", $email)));
            sendEmailViaResend($emailArray, $subject, $html);
            echo 1;
        } catch (Throwable $e) {
            echo 2;
        }
    } else if($f== 'getInternal') {
        $id = proses_input('get', 'id');
        $outlet = new Outlet($db);
        $result = $outlet->getStockList($outletId, $id);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f== 'getFraction') {
        $id = proses_input('get', 'id');
        $outlet = new Outlet($db);
        $result = $outlet->getFractionStockList($outletId, $id);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else {
        $id = proses_input('get', 'id');
        $outlet = new Outlet($db);
        $result = $outlet->getStockList($outletId, $id);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    }
    $db->close();
}
?>
