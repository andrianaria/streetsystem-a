<?php
include_once( "inc.func.php" );
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
ini_set ("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/report.php';
include_once 'object/outlet.php';
include_once 'lib/access_control.php';

if (!RollRock_session_is_authenticated($_SESSION)) {
    http_response_code(401);
    echo json_encode(['success' => 0, 'message' => 'Sesi login sudah berakhir.'], JSON_NUMERIC_CHECK);
    exit;
}

$f = proses_input('get', 'f');
$user = proses_input('get', 'user');

$database = new Database();
$db = $database->getConnection();
$list = [];

function ss_is_superadmin_session() {
    return isset($_SESSION['login']['role_id']) && strval($_SESSION['login']['role_id']) === '1';
}

function ss_can_access_adjusted_session() {
    $roleId = isset($_SESSION['login']['role_id']) ? strval($_SESSION['login']['role_id']) : '';
    return $roleId === '1' || $roleId === '5';
}

function ss_can_manage_management_fee_session() {
    return ss_can_access_adjusted_session();
}

function ss_report_mode_from_request() {
    $mode = proses_input('get', 'mode') === 'adjusted' ? 'adjusted' : 'original';
    if ($mode === 'adjusted' && !ss_can_access_adjusted_session()) {
        http_response_code(403);
        echo json_encode(['success' => 0, 'message' => 'Laporan adjusted hanya bisa diakses Super Admin / FinanceOps.'], JSON_NUMERIC_CHECK);
        exit;
    }
    return $mode;
}

function ss_require_superadmin_adjusted() {
    $roleId = isset($_SESSION['login']['role_id']) ? strval($_SESSION['login']['role_id']) : '';
    if ($roleId !== '1' && $roleId !== '5') {
        http_response_code(403);
        echo json_encode(['success' => 0, 'message' => 'Adjustment laporan hanya bisa diubah Super Admin / FinanceOps.'], JSON_NUMERIC_CHECK);
        exit;
    }
}

function ss_require_management_fee_adjusted() {
    if (!ss_can_manage_management_fee_session()) {
        http_response_code(403);
        echo json_encode(['success' => 0, 'message' => 'Management fee hanya bisa dibuat Super Admin / FinanceOps.'], JSON_NUMERIC_CHECK);
        exit;
    }
}

function ss_can_close_bca_statement_session() {
    $roleId = isset($_SESSION['login']['role_id']) ? strval($_SESSION['login']['role_id']) : '';
    return $roleId === '1' || $roleId === '5';
}

function ss_profit_sales_channel_key($paymentName, $paymentId = 0) {
    $paymentId = (int)$paymentId;
    if ($paymentId === 1) return 'dine_cash';
    if ($paymentId === 2 || $paymentId === 13) return 'dine_qris';
    $value = strtoupper(trim((string)$paymentName));
    $value = preg_replace('/\s+/', ' ', $value);
    if (strpos($value, 'GRAB') !== false) return 'grabfood';
    if (strpos($value, 'UFOOD') !== false || strpos($value, 'U-FOOD') !== false) return 'ufood';
    if (strpos($value, 'TIKTOK') !== false || strpos($value, 'TIK TOK') !== false) return 'tiktok';
    if (strpos($value, 'GOFOOD') !== false || strpos($value, 'GO-FOOD') !== false || strpos($value, 'GO-RESTO') !== false || strpos($value, 'DIGIRESTO') !== false) return 'gofood';
    if (strpos($value, 'QPON') !== false) return 'qpon';
    if (strpos($value, 'SHOPEE') !== false) return 'shopeefood';
    if ($value === 'CASH' || strpos($value, 'CASH') !== false) return 'dine_cash';
    if (strpos($value, 'QRIS') !== false || strpos($value, 'QR CODE') !== false) return 'dine_qris';
    return 'other';
}

function ss_dash_escape($conn, $value) {
    return mysqli_real_escape_string($conn, (string)$value);
}

function ss_dash_detect_franchisee_qty_col($connFe) {
    $default = 'soi.quantity';
    if (!$connFe) return $default;
    $res = $connFe->query("SHOW COLUMNS FROM sales_order_item");
    if (!$res) return $default;
    $hasQuantity = false;
    $hasQuantityOrdered = false;
    while ($row = $res->fetch_assoc()) {
        $field = strtolower($row['Field'] ?? '');
        if ($field === 'quantity') $hasQuantity = true;
        if ($field === 'quantity_ordered') $hasQuantityOrdered = true;
    }
    if ($hasQuantity) return 'soi.quantity';
    if ($hasQuantityOrdered) return 'soi.quantity_ordered';
    return null;
}

function ss_dash_get_sync_ids($db, $access) {
    $syncIds = [];
    if ($access === 'all') {
        $res = $db->query("SELECT sync_id FROM outlet WHERE sync_id IS NOT NULL AND sync_id <> 0");
    } else {
        $ids = array_filter(array_map('intval', explode(',', (string)$access)));
        if (count($ids) === 0) return [];
        $res = $db->query("SELECT sync_id FROM outlet WHERE id IN (" . implode(',', $ids) . ") AND sync_id IS NOT NULL AND sync_id <> 0");
    }
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $syncId = intval($row['sync_id'] ?? 0);
            if ($syncId > 0) $syncIds[] = $syncId;
        }
    }
    return array_values(array_unique($syncIds));
}

function ss_dash_get_bahan_baku_total($db, $dateStart, $dateEnd, $access) {
    $startEsc = ss_dash_escape($db, $dateStart);
    $endEsc = ss_dash_escape($db, $dateEnd);
    $outletWhere = "";
    if ($access !== "all") {
        $ids = array_filter(array_map('intval', explode(',', (string)$access)));
        if (count($ids) > 0) {
            $outletWhere = " AND cfd.outlet_id IN (" . implode(',', $ids) . ")";
        }
    }
    $sql = "
        SELECT COALESCE(SUM(cfd.amount), 0) AS total_amount
        FROM cash_flow_daily cfd
        JOIN category c ON c.category_id = cfd.category_id
        WHERE cfd.cash_date >= '$startEsc'
          AND cfd.cash_date <= '$endEsc'
          AND UPPER(TRIM(c.category_name)) = 'BAHAN BAKU'
          $outletWhere
    ";
    $res = $db->query($sql);
    if (!$res || !$res->num_rows) return 0.0;
    $row = $res->fetch_assoc();
    return floatval($row['total_amount'] ?? 0);
}

function ss_dash_fetch_sales_items($dbAdmin, $connFe, $dateStart, $dateEnd, $access) {
    $syncIds = ss_dash_get_sync_ids($dbAdmin, $access);
    if (count($syncIds) === 0) return [];

    $qtyCol = ss_dash_detect_franchisee_qty_col($connFe);
    if (!$qtyCol) return [];

    $startDt = ss_dash_escape($connFe, $dateStart . ' 00:00:00');
    $endObj = new DateTime($dateEnd . ' 00:00:00');
    $endObj->modify('+1 day');
    $endExclusive = ss_dash_escape($connFe, $endObj->format('Y-m-d H:i:s'));
    $syncList = implode(',', array_map('intval', $syncIds));

    $sql = "
        SELECT
            c.id AS menu_item_id,
            c.name AS menu_name,
            COALESCE(cp25.unit_price, cp21.unit_price, 0) AS current_price,
            COALESCE(c.base_price, 0) AS base_price,
            SUM($qtyCol) AS qty_sold,
            SUM($qtyCol * COALESCE(cp25.unit_price, cp21.unit_price, 0)) AS estimated_sales
        FROM sales_order so
        JOIN sales_order_item soi ON soi.order_id = so.id
        LEFT JOIN sales_session ss ON ss.id = so.session_id
        LEFT JOIN outlet o ON o.id = ss.outlet_id
        LEFT JOIN catalog c ON c.id = soi.catalog_id
        LEFT JOIN catalog_pricing cp25 ON cp25.catalog_id = c.id AND cp25.channel_id = 25
        LEFT JOIN catalog_pricing cp21 ON cp21.catalog_id = c.id AND cp21.channel_id = 21
        WHERE o.ref_id IN ($syncList)
          AND so.ordered_at >= '$startDt'
          AND so.ordered_at < '$endExclusive'
          AND (so.status = 'completed' OR so.status = 'finished')
          AND c.id IS NOT NULL
        GROUP BY c.id, c.name, current_price, base_price
        ORDER BY qty_sold DESC, estimated_sales DESC, c.name ASC
    ";

    $items = [];
    $res = $connFe->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $qtySold = floatval($row['qty_sold'] ?? 0);
            $currentPrice = floatval($row['current_price'] ?? 0);
            $basePrice = floatval($row['base_price'] ?? 0);
            $items[] = [
                'menu_item_id' => intval($row['menu_item_id'] ?? 0),
                'menu_name' => $row['menu_name'] ?? '-',
                'qty_sold' => $qtySold,
                'current_price' => $currentPrice,
                'base_price' => $basePrice,
                'estimated_sales' => floatval($row['estimated_sales'] ?? 0),
                'food_cost_pct' => $currentPrice > 0 ? (($basePrice / $currentPrice) * 100) : 0,
            ];
        }
    }
    return $items;
}

function ss_expense_proof_public_base_dir() {
    return realpath(__DIR__ . '/../') . '/uploads/expense_proofs';
}

function ss_expense_proof_public_url($filePath) {
    $path = ltrim((string)$filePath, '/');
    return '/' . $path;
}

function ss_daily_report_revision($headers, $records) {
    $ids = array_map('intval', array_column($headers, 'header_id'));
    $cashIds = array_map('intval', array_column($records, 'cash_id'));
    return hash('sha256', json_encode([$ids, $cashIds]));
}

function ss_daily_expenses_to_save($rows) {
    if (!is_array($rows)) throw new InvalidArgumentException('Data pengeluaran tidak lengkap.');
    return array_filter($rows, function($row) {
        if (!is_object($row)) throw new InvalidArgumentException('Baris pengeluaran tidak valid.');
        if (trim((string)($row->ref_no ?? '')) === '') return false;
        $amount = $row->amount ?? 0;
        if (is_string($amount) && trim($amount) === '') return false;
        if (!is_numeric($amount)) throw new InvalidArgumentException('Nominal pengeluaran tidak valid.');
        return (float)$amount !== 0.0;
    });
}

function ss_daily_stock_to_save($db, $rows) {
    if ($rows === null) return null; // The stock form was left unchanged.
    if (!is_array($rows)) throw new InvalidArgumentException('Data stok harian tidak valid.');
    if (!$rows) return $rows;

    $ids = [];
    foreach ($rows as $row) {
        if (!is_object($row)) throw new InvalidArgumentException('Baris stok harian tidak valid.');
        $ingredientId = (int)($row->ingredient_id ?? 0);
        if ($ingredientId > 0) $ids[$ingredientId] = true;
    }
    $validIds = [];
    if ($ids) {
        $knownIngredients = $db->query('SELECT ingredient_id FROM ingredient_general WHERE ingredient_id IN (' . implode(',', array_keys($ids)) . ')');
        if (!$knownIngredients) throw new RuntimeException($db->error);
        while ($row = $knownIngredients->fetch_assoc()) $validIds[(int)$row['ingredient_id']] = true;
    }

    $hasUnmappedBlanks = false;
    $hasInput = false;
    $validRows = [];
    foreach ($rows as $row) {
        $hasValue = (float)($row->measurement ?? 0) !== 0.0 || trim((string)($row->remarks ?? '')) !== '' || !empty($row->_stockEdited);
        if (isset($validIds[(int)($row->ingredient_id ?? 0)])) {
            $validRows[] = $row;
            $hasInput = $hasInput || $hasValue;
        } elseif ($hasValue) {
            throw new InvalidArgumentException('Ada bahan yang belum terdaftar untuk stok harian. Periksa isian stok sebelum menyimpan.');
        } else {
            $hasUnmappedBlanks = true;
        }
    }
    // Older clients submit the unedited recipe list even on an expense-only save.
    return $hasUnmappedBlanks && !$hasInput ? null : $validRows;
}

function ss_daily_validate_rows($reports, $expenses, $fees) {
    $seen = [];
    foreach ([$reports, $expenses, $fees] as $rows) {
        if (!is_array($rows)) throw new InvalidArgumentException('Data laporan harian tidak lengkap.');
        foreach ($rows as $row) {
            if (!is_object($row)) throw new InvalidArgumentException('Baris laporan harian tidak valid.');
            $cashId = (int)($row->cash_id ?? 0);
            if ($cashId <= 0) continue;
            if (isset($seen[$cashId])) {
                throw new DomainException('Baris yang sama termuat dua kali. Muat ulang laporan sebelum menyimpan.');
            }
            $seen[$cashId] = true;
        }
    }
}

function ss_expense_proof_delete_file_if_unused($report, $filePath) {
    $filePath = trim((string)$filePath);
    if ($filePath === '') return;
    $baseDir = realpath(ss_expense_proof_public_base_dir());
    $absolutePath = realpath(__DIR__ . '/../' . ltrim($filePath, '/'));
    if (!$baseDir || !$absolutePath || strpos($absolutePath, $baseDir . DIRECTORY_SEPARATOR) !== 0) return;
    try {
        if ($report->countExpenseProofByPath($filePath) !== 0) return;
    } catch (Throwable $error) {
        error_log('Expense proof cleanup skipped: ' . $error->getMessage());
        return;
    }
    if (is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

function ss_expense_proof_save_image_as_jpeg($tmpPath, $destPath, $mimeType) {
    if ($mimeType === 'image/jpeg' || $mimeType === 'image/jpg') {
        $src = @imagecreatefromjpeg($tmpPath);
    } else if ($mimeType === 'image/png') {
        $src = @imagecreatefrompng($tmpPath);
    } else {
        return false;
    }
    if (!$src) return false;

    $width = imagesx($src);
    $height = imagesy($src);
    $maxDim = 1600;
    $scale = min(1, $maxDim / max($width, $height));
    $newWidth = max(1, (int)round($width * $scale));
    $newHeight = max(1, (int)round($height * $scale));

    $canvas = imagecreatetruecolor($newWidth, $newHeight);
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);
    imagecopyresampled($canvas, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    $saved = imagejpeg($canvas, $destPath, 78);
    imagedestroy($canvas);
    imagedestroy($src);
    return $saved;
}

function ss_handle_expense_proof_uploads($files, $outletId, $date, &$result) {
    if (!$files) return;

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $baseDir = ss_expense_proof_public_base_dir();
    $monthSegment = date('Y/m', strtotime($date ?: 'now'));
    $targetDir = $baseDir . '/' . $monthSegment;
    if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
        throw new Exception('Gagal membuat folder upload bukti pengeluaran.');
    }

    foreach ($files as $key => $file) {
        if (strpos($key, 'expense_proof_') !== 0) continue;
        $rowNo = intval(substr($key, strlen('expense_proof_')));
        if ($rowNo <= 0) continue;
        if (!isset($file['error']) || intval($file['error']) === UPLOAD_ERR_NO_FILE) continue;
        if (intval($file['error']) !== UPLOAD_ERR_OK) {
            throw new Exception('Upload bukti untuk baris #' . $rowNo . ' gagal.');
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new Exception('File upload untuk baris #' . $rowNo . ' tidak valid.');
        }

        $mimeType = $finfo->file($file['tmp_name']);
        $allowed = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
        if (!in_array($mimeType, $allowed, true)) {
            throw new Exception('Format bukti untuk baris #' . $rowNo . ' harus PDF, JPG, atau PNG.');
        }

        $originalName = basename((string)$file['name']);
        $safeBase = 'outlet' . intval($outletId) . '_' . preg_replace('/[^0-9]/', '', (string)$date) . '_row' . $rowNo . '_' . uniqid();
        if ($mimeType === 'application/pdf') {
            $relativePath = 'uploads/expense_proofs/' . $monthSegment . '/' . $safeBase . '.pdf';
            $absolutePath = realpath(__DIR__ . '/../') . '/' . $relativePath;
            if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
                throw new Exception('Gagal menyimpan PDF bukti untuk baris #' . $rowNo . '.');
            }
            $savedMime = 'application/pdf';
        } else {
            $relativePath = 'uploads/expense_proofs/' . $monthSegment . '/' . $safeBase . '.jpg';
            $absolutePath = realpath(__DIR__ . '/../') . '/' . $relativePath;
            if (!ss_expense_proof_save_image_as_jpeg($file['tmp_name'], $absolutePath, $mimeType)) {
                throw new Exception('Gagal mengompres gambar bukti untuk baris #' . $rowNo . '.');
            }
            $savedMime = 'image/jpeg';
        }

        $result[$rowNo] = [
            'row_no' => $rowNo,
            'file_path' => $relativePath,
            'proof_url' => ss_expense_proof_public_url($relativePath),
            'original_name' => $originalName,
            'mime_type' => $savedMime,
            'file_size' => (is_file($absolutePath) ? filesize($absolutePath) : 0),
        ];
    }

}

if($db) {
    if($f == 'readPayment') {
        $report = new Report($db);
        $result = $report->readPayment();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else  if($f == 'readExpense') {
        $report = new Report($db);
        $result = $report->readExpense();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else  if($f == 'readIncomeExpense') {
        $report = new Report($db);
        $income = [];
        $expense = [];
        $result = $report->readIncome();
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($income, $row);
            }
        }
        $result = $report->readExpense();
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($expense, $row);
            }
        }
        echo json_encode(['income' => $income, 'expense' => $expense], JSON_NUMERIC_CHECK);
    } else if($f == 'getCategoryList') {
        $report = new Report($db);
        $result = $report->getCategoryList();
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getPaymentAdminList') {
        $report = new Report($db);
        $result = $report->getPaymentAdminList();
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        echo json_encode(['records' => $list], JSON_NUMERIC_CHECK);
    } else  if($f == 'readFee') {
        $outletId = proses_input('get', 'outletId');
        $report = new Report($db);
        $result = $report->readFee($outletId);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        echo json_encode($list,JSON_NUMERIC_CHECK);
    } else if($f == 'getFeeSetupList') {
        $outletId = proses_input('get', 'outletId');
        $report = new Report($db);
        $result = $report->getFeeSetupList($outletId);
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        echo json_encode(['records' => $list], JSON_NUMERIC_CHECK);
    } else  if($f == 'readIncome') {
        $report = new Report($db);
        $result = $report->readIncome();
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'createCategory') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $row = $request->row ?? null;
        $report = new Report($db);
        $id = $report->createCategory($row);
        if ($id) echo json_encode(['success'=>1,'category_id'=>$id], JSON_NUMERIC_CHECK);
        else echo json_encode(['success'=>0,'error'=>'CREATE_FAILED'], JSON_NUMERIC_CHECK);
    } else if($f == 'createPaymentAdmin') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $row = $request->row ?? null;
        $report = new Report($db);
        $id = $report->createPaymentAdmin($row);
        if ($id) echo json_encode(['success'=>1,'payment_id'=>$id], JSON_NUMERIC_CHECK);
        else echo json_encode(['success'=>0,'error'=>'CREATE_FAILED'], JSON_NUMERIC_CHECK);
    } else if($f == 'updatePaymentAdmin') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $row = $request->row ?? null;
        $report = new Report($db);
        $ok = $report->updatePaymentAdmin($row);
        if ($ok) echo json_encode(['success'=>1], JSON_NUMERIC_CHECK);
        else echo json_encode(['success'=>0,'error'=>'UPDATE_FAILED'], JSON_NUMERIC_CHECK);
    } else if($f == 'updateCategory') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $row = $request->row ?? null;
        $report = new Report($db);
        $ok = $report->updateCategory($row);
        if ($ok) echo json_encode(['success'=>1], JSON_NUMERIC_CHECK);
        else echo json_encode(['success'=>0,'error'=>'UPDATE_FAILED'], JSON_NUMERIC_CHECK);
    } else if($f == 'createFeeSetup') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $row = $request->row ?? null;
        $report = new Report($db);
        $id = $report->createFeeSetup($row);
        if ($id) echo json_encode(['success'=>1,'fee_id'=>$id], JSON_NUMERIC_CHECK);
        else echo json_encode(['success'=>0,'error'=>'CREATE_FAILED'], JSON_NUMERIC_CHECK);
    } else if($f == 'updateFeeSetup') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $row = $request->row ?? null;
        $report = new Report($db);
        $ok = $report->updateFeeSetup($row);
        if ($ok) echo json_encode(['success'=>1], JSON_NUMERIC_CHECK);
        else echo json_encode(['success'=>0,'error'=>'UPDATE_FAILED'], JSON_NUMERIC_CHECK);
    } else if($f == 'bulkUpsertFeeSetup') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $row = $request->row ?? null;
        $outletIds = $request->outlet_ids ?? [];
        $report = new Report($db);
        echo json_encode($report->bulkUpsertFeeSetup($row, $outletIds), JSON_NUMERIC_CHECK);
    } else if($f == 'deleteFeeSetup') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $feeId = $request->fee_id ?? null;
        $report = new Report($db);
        $ok = $report->deleteFeeSetup($feeId);
        if ($ok) echo json_encode(['success'=>1], JSON_NUMERIC_CHECK);
        else echo json_encode(['success'=>0,'error'=>'DELETE_FAILED'], JSON_NUMERIC_CHECK);
    } else if($f == 'deleteCategory') {
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        $categoryId = $request->category_id ?? null;
        $report = new Report($db);
        $result = $report->deleteCategory($categoryId);
        if (is_array($result)) {
            echo json_encode($result, JSON_NUMERIC_CHECK);
        } else if ($result) {
            echo json_encode(['success'=>1], JSON_NUMERIC_CHECK);
        } else {
            echo json_encode(['success'=>0,'error'=>'DELETE_FAILED'], JSON_NUMERIC_CHECK);
        }
    } else if($f == 'getRoyaltyReport') {
        $date = proses_input('get', 'date'); // YYYY-MM
        $report = new Report($db);
        $result = $report->getRoyaltyReport($date);
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    }else  if($f == 'getCashBeginning') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $report = new Report($db);
        $result = $report->getCashBeginning($outletId, $date);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'checktoday') {
        $header = [];
        $cashcount = [];
        $proofs = [];
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        $result = $report->checkTodayHeader($outletId, $date);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($header, $row);
                $id = $row["header_id"];
                $detail = $mode === 'adjusted'
                    ? $report->checkTodayAdjustedDetail($outletId, $date)
                    : $report->checkTodayDetail($id);
                if ($detail->num_rows > 0) {
                    while($row1 = $detail->fetch_assoc()) {
                        array_push($list, $row1);
                    }
                }
                $cash = $report->checkCashCount($id);
                if ($cash->num_rows > 0) {
                    while($row1 = $cash->fetch_assoc()) {
                        array_push($cashcount, $row1);
                    }
                }
                $proofRes = $report->getExpenseProofs($id);
                if ($proofRes && $proofRes->num_rows > 0) {
                    while($proofRow = $proofRes->fetch_assoc()) {
                        $proofRow['proof_url'] = ss_expense_proof_public_url($proofRow['file_path']);
                        array_push($proofs, $proofRow);
                    }
                }
            }
        }
        $json = new stdClass();
        $json->records = $list;
        $json->header = $header;
        $json->cashcount = $cashcount;
        $json->proofs = $proofs;
        if ($mode === 'original') $json->revision = ss_daily_report_revision($header, $list);
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'save') {
        $outletId = (int)proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        if ($outletId <= 0 || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$date, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
            http_response_code(400);
            echo json_encode(['success' => 0, 'message' => 'Outlet atau tanggal laporan tidak valid.']);
            exit;
        }
        $reports = [];
        $expense = [];
        $fees = [];
        $cash = 0;
        $cash_count = '{}';
        $total_cash = 0;
        $total_cashcount = 0;
        $cash_taken = 0;
        $taken_by = '';
        $cash_put = 0;
        $put_by = '';
        $spoil = [];
        $stock = null;
        $revision = '';

        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        $isMultipart = strpos($contentType, 'multipart/form-data') !== false;
        if ($isMultipart && empty($_POST)) {
            http_response_code(413);
            echo json_encode([
                'success' => 0,
                'error' => 'REQUEST_TOO_LARGE',
                'message' => 'Ukuran total data atau lampiran melebihi batas upload PHP.',
            ]);
            $db->close();
            exit;
        }
        if ($isMultipart) {
            $reports = json_decode($_POST['report'] ?? 'null');
            $expense = json_decode($_POST['expense'] ?? 'null');
            $fees = json_decode($_POST['fees'] ?? '[]');
            $cash = $_POST['cash'] ?? 0;
            $cash_count = $_POST['cash_count'] ?? '{}';
            $total_cash = $_POST['total_cash'] ?? 0;
            $total_cashcount = $_POST['total_cashcount'] ?? 0;
            $model = json_decode($_POST['cash_taken'] ?? '{}');
            $cash_taken = $model->cash_taken ?? 0;
            $taken_by = $model->taken_by ?? '';
            $cash_put = $model->cash_put ?? 0;
            $put_by = $model->put_by ?? '';
            $spoil = json_decode($_POST['spoil'] ?? '[]');
            $stock = isset($_POST['stock']) ? json_decode($_POST['stock']) : null;
            $revision = (string)($_POST['revision'] ?? '');
        } else {
            $postdata = file_get_contents("php://input");
            $request = json_decode($postdata);
            if (!is_object($request)) {
                http_response_code(400);
                echo json_encode([
                    'success' => 0,
                    'error' => 'INVALID_JSON',
                    'message' => 'Payload laporan harian tidak valid.',
                ]);
                $db->close();
                exit;
            }
            @$reports = $request->report;
            @$expense = $request->expense;
            @$fees = $request->fees;
            @$cash = $request->cash;
            @$cash_count = $request->cash_count;
            @$total_cash = $request->total_cash;
            @$model = $request->cash_taken;
            @$total_cashcount= $request->total_cashcount;
            @$cash_taken = $model->cash_taken;
            @$taken_by = $model->taken_by;
            @$cash_put = $model->cash_put;
            @$put_by = $model->put_by;
            @$spoil = $request->spoil;
            $stock = $request->stock ?? null;
            $revision = (string)($request->revision ?? '');
        }

        $cash = is_numeric($cash) ? floatval($cash) : 0;
        $total_cash = is_numeric($total_cash) ? floatval($total_cash) : 0;
        $total_cashcount = is_numeric($total_cashcount) ? floatval($total_cashcount) : 0;
        $cash_taken = is_numeric($cash_taken) ? floatval($cash_taken) : 0;
        $cash_put = is_numeric($cash_put) ? floatval($cash_put) : 0;
        $report = new Report($db);
        $uploadedProofs = [];
        $existingProofPaths = [];
        $proofRows = [];
        $lockName = "RollRock-daily-$outletId-$date";
        $locked = false;
        $transactionStarted = false;
        $failure = null;
        try {
            $expense = ss_daily_expenses_to_save($expense);
            $stock = ss_daily_stock_to_save($db, $stock);
            ss_daily_validate_rows($reports, $expense, $fees ?? []);
            $lock = $db->query("SELECT GET_LOCK('$lockName', 5) AS acquired");
            if (!$lock || (int)$lock->fetch_assoc()['acquired'] !== 1) {
                throw new DomainException('Laporan ini sedang disimpan. Coba lagi setelah proses selesai.');
            }
            $locked = true;
            if (!$report->ensureExpenseProofTable() || !$db->begin_transaction()) throw new RuntimeException($db->error);
            $transactionStarted = true;

            $headers = $report->checkTodayHeader($outletId, $date);
            if (!$headers) throw new RuntimeException($db->error);
            if ($headers->num_rows > 1) {
                throw new DomainException('Ada lebih dari satu laporan untuk outlet dan tanggal ini. Hubungi admin sebelum menyimpan.');
            }
            $header = $headers->fetch_assoc();
            $id = (int)($header['header_id'] ?? 0);
            if ($revision !== '') {
                $records = [];
                if ($id > 0) {
                    $detail = $report->checkTodayDetail($id);
                    if (!$detail) throw new RuntimeException($db->error);
                    while ($row = $detail->fetch_assoc()) $records[] = $row;
                }
                if (!hash_equals(ss_daily_report_revision($header ? [$header] : [], $records), $revision)) {
                    throw new DomainException('Laporan ini sudah berubah. Muat ulang laporan sebelum menyimpan.');
                }
            }

            if ($isMultipart && !empty($_FILES)) {
                $fileFields = [];
                foreach ($expense as $row) {
                    $fileFields['expense_proof_' . (int)($row->no ?? 0)] = true;
                }
                try {
                    ss_handle_expense_proof_uploads(array_intersect_key($_FILES, $fileFields), $outletId, $date, $uploadedProofs);
                } catch (Exception $error) {
                    throw new InvalidArgumentException($error->getMessage(), 0, $error);
                }
            }
            if ($id > 0) {
                if (!$report->updateHeader($id, $cash, $total_cash)) throw new RuntimeException($db->error);
                $existingProofs = $report->getExpenseProofs($id, false);
                if (!$existingProofs) throw new RuntimeException($db->error);
                while ($proof = $existingProofs->fetch_assoc()) $existingProofPaths[] = $proof['file_path'];
                if (!$report->deleteData($id, $stock !== null)) throw new RuntimeException($db->error);
            } else {
                $id = (int)$report->insertHeader($outletId, $date, $user, $cash, $total_cash);
                if ($id <= 0) throw new RuntimeException($db->error);
            }

            foreach ($reports as $row) {
                if (trim((string)($row->ref_no ?? '')) !== '' && !$report->insertData($id, $row, $outletId, $date, $user)) {
                    throw new RuntimeException($db->error);
                }
            }
            $expensePosition = 0;
            foreach ($expense as $row) {
                if (!$report->insertData($id, $row, $outletId, $date, $user)) throw new RuntimeException($db->error);
                $expensePosition++;
                $upload = $uploadedProofs[(int)($row->no ?? 0)] ?? null;
                $proof = $upload ?: [
                    'file_path' => $row->proof_file_path ?? '',
                    'original_name' => $row->proof_original_name ?? '',
                    'mime_type' => $row->proof_mime_type ?? '',
                    'file_size' => $row->proof_file_size ?? 0,
                ];
                if ($proof['file_path'] !== '') {
                    $proof['row_no'] = $expensePosition;
                    $proofRows[] = $proof;
                }
            }
            if (!$report->replaceExpenseProofs($id, $proofRows, $user)) throw new RuntimeException($db->error);
            foreach ($fees ?? [] as $row) {
                if (trim((string)($row->ref_no ?? '')) !== '' && !$report->insertData($id, $row, $outletId, $date, $user)) {
                    throw new RuntimeException($db->error);
                }
            }
            if (!$report->insertCashCount($id, $cash_count, $total_cash, $total_cashcount, $cash_taken, $taken_by, $date, $user, $cash_put, $put_by)) {
                throw new RuntimeException($db->error);
            }
            foreach ($spoil ?? [] as $row) {
                if (!empty($row->measurement) && !$report->insertSpoil($id, $row, $outletId, $date, $user)) {
                    throw new RuntimeException($db->error);
                }
            }
            foreach ($stock ?? [] as $row) {
                if (!$report->insertStock($id, $row, $outletId, $date, $user)) throw new RuntimeException($db->error);
            }
            if (!$db->commit()) throw new RuntimeException($db->error);
            $transactionStarted = false;
        } catch (DomainException $error) {
            $failure = [409, $error->getMessage()];
        } catch (InvalidArgumentException $error) {
            $failure = [400, $error->getMessage()];
        } catch (Throwable $error) {
            error_log('Daily report save failed: ' . $error->getMessage());
            $failure = [500, 'Laporan gagal disimpan. Data sebelumnya tetap tersimpan.'];
        } finally {
            if ($transactionStarted) $db->rollback();
            if ($locked) $db->query("SELECT RELEASE_LOCK('$lockName')");
        }
        if ($failure) {
            foreach ($uploadedProofs as $proof) ss_expense_proof_delete_file_if_unused($report, $proof['file_path']);
            http_response_code($failure[0]);
            echo json_encode(['success' => 0, 'message' => $failure[1]]);
            exit;
        }
        $newProofPaths = array_map(function($row) { return (string)($row['file_path'] ?? ''); }, $proofRows);
        $unusedProofCandidates = array_merge($existingProofPaths, array_column($uploadedProofs, 'file_path'));
        foreach ($unusedProofCandidates as $oldProofPath) {
            if (!in_array($oldProofPath, $newProofPaths, true)) {
                ss_expense_proof_delete_file_if_unused($report, $oldProofPath);
            }
        }
        try {
            $report->syncManagementFeeAdjustedForDate($outletId, $date, $user);
        } catch (Throwable $error) {
            error_log('Daily report saved, management fee sync failed: ' . $error->getMessage());
        }
        echo json_encode(['success' => 1, 'header_id' => $id], JSON_NUMERIC_CHECK);
    } else if($f == 'saveExternal') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        @$input = $request->input;
        $report = new Report($db);
        $result = $report->saveExternalDataPreservingIds($input, $outletId, $date, $user);
        echo json_encode($result, JSON_NUMERIC_CHECK);
    } else if($f == 'saveExternalAdjusted') {
        ss_require_superadmin_adjusted();
        $outletId = proses_input('get', 'outlet');
        $period = proses_input('get', 'date');
        $request = json_decode(file_get_contents('php://input'));
        $report = new Report($db);
        echo json_encode($report->saveExternalAdjustedData($request->input ?? null, $outletId, $period, $user), JSON_NUMERIC_CHECK);
    } else if($f == 'saveInvestmentWithDelete') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        @$input = $request->input;
        $report = new Report($db);
        // print_r($input);
        $report->deleteInvestment($date, $outletId);
        foreach($input as $val1) {
            if(!empty($val1->ref_no) ) {
                $id = $val1->header_id;
                $date = $val1->cash_date;
                $report->insertData($id, $val1, $outletId, $date, $user);
            } else {
                //echo "empty";
            }
        }
    } else if($f == 'getExternalData') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        $result = $report->getExternalData($outletId, $date, $mode);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                    array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getExternalFhrData') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $report = new Report($db);
        $result = $report->getExternalFhrData($outletId, $date);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getExternalFhrBreakdown') {
        $outletId = intval(proses_input('get', 'outlet'));
        $refNo = trim((string)proses_input('get', 'ref_no'));
        $cashId = intval(proses_input('get', 'cash_id'));

        if ($outletId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => 0, 'error' => 'INVALID_OUTLET'], JSON_NUMERIC_CHECK);
            exit;
        }

        if ($refNo === '' && $cashId > 0) {
            $cid = $cashId;
            $res = $db->query("SELECT ref_no FROM cash_flow_daily WHERE cash_id = $cid AND outlet_id = $outletId AND header_id = 0 LIMIT 1");
            if ($res && $res->num_rows > 0) {
                $refNo = (string)$res->fetch_assoc()['ref_no'];
            }
        }
        if ($refNo === '') {
            http_response_code(400);
            echo json_encode(['success' => 0, 'error' => 'MISSING_REF_NO'], JSON_NUMERIC_CHECK);
            exit;
        }

        // Prefer breakdown stored in rollrock_admin (fast) if available.
        $cashIdLookup = $cashId;
        if ($cashIdLookup <= 0 && $refNo !== '') {
            $refNoEscAdmin = $db->real_escape_string($refNo);
            $cRes = $db->query("SELECT cash_id FROM cash_flow_daily WHERE header_id = 0 AND outlet_id = $outletId AND ref_no = '$refNoEscAdmin' LIMIT 1");
            if ($cRes && $cRes->num_rows > 0) $cashIdLookup = intval($cRes->fetch_assoc()['cash_id']);
        }

        $btRes = $db->query("SHOW TABLES LIKE 'cash_flow_daily_breakdown'");
        $breakdownTableExists = ($btRes && $btRes->num_rows > 0);
        if ($breakdownTableExists && $cashIdLookup > 0) {
            $cid = intval($cashIdLookup);
            $rowsRes = $db->query("SELECT bucket, catalog_id, item_name, qty, unit_nett, line_total FROM cash_flow_daily_breakdown WHERE cash_id = $cid ORDER BY id ASC");
            if ($rowsRes && $rowsRes->num_rows > 0) {
                // Determine bucket from ref_no (more accurate for split rows)
                $bucketFromRef = null;
                $baseCodeFromRef = $refNo;
                if (stripos($refNo, 'SO-FHR') === 0) {
                    if (stripos($refNo, ' - ingredients') !== false) $bucketFromRef = 'ingredients';
                    else if (stripos($refNo, ' - shipping') !== false) $bucketFromRef = 'shipping';
                    else if (stripos($refNo, ' - other tools') !== false) $bucketFromRef = 'other';
                    $pos = strpos($refNo, ' - ');
                    if ($pos !== false) $baseCodeFromRef = substr($refNo, 0, $pos);
                }

                $items = [];
                $total = 0.0;
                $shippingCharges = 0.0;
                while ($r = $rowsRes->fetch_assoc()) {
                    $b = (string)$r['bucket'];
                    $apiBucket = $b;
                    if ($b === 'other_tools') $apiBucket = 'other';
                    if ($bucketFromRef && $apiBucket !== $bucketFromRef) {
                        // In case table has mixed buckets per cash_id (shouldn't happen), keep rows anyway.
                    }
                    $lineTotal = floatval($r['line_total']);
                    $items[] = [
                        'catalog_id' => ($r['catalog_id'] === null ? null : intval($r['catalog_id'])),
                        'item_name' => (string)$r['item_name'],
                        'qty' => floatval($r['qty']),
                        'unit_nett' => floatval($r['unit_nett']),
                        'total' => $lineTotal,
                    ];
                    $total += $lineTotal;
                    if ($apiBucket === 'shipping') $shippingCharges += $lineTotal;
                }

                echo json_encode([
                    'success' => 1,
                    'bucket' => $bucketFromRef ?: 'so',
                    'ref_no' => $refNo,
                    'base_code' => trim((string)$baseCodeFromRef),
                    'shipping_charges' => $shippingCharges,
                    'items' => $items,
                    'total' => $total,
                    'source' => 'cache',
                ], JSON_NUMERIC_CHECK);
                exit;
            }
        }

        include_once 'object/database.php';
        $database = new Database();
        $db_f = $database->getFranchiseConnection(); // rollrock_franchisor
        $db_fe = $database->getFranchiseeConnection(); // rollrock_franchisee
        if (!$db_f || !$db_fe) {
            http_response_code(500);
            echo json_encode(['success' => 0, 'error' => 'DB_CONNECTION_FAILED'], JSON_NUMERIC_CHECK);
            exit;
        }

        // Resolve outlet sync_id (admin -> sync_id)
        $syncRes = $db->query("SELECT sync_id FROM outlet WHERE id = $outletId LIMIT 1");
        $syncId = null;
        if ($syncRes && $syncRes->num_rows > 0) $syncId = intval($syncRes->fetch_assoc()['sync_id']);
        if (!$syncId) {
            http_response_code(400);
            echo json_encode(['success' => 0, 'error' => 'OUTLET_SYNC_ID_MISSING'], JSON_NUMERIC_CHECK);
            exit;
        }

        // Resolve franchisee outlet id by ref_id = sync_id
        $syncIdEscFe = $db_fe->real_escape_string((string)$syncId);
        $foRes = $db_fe->query("SELECT id FROM outlet WHERE ref_id = $syncIdEscFe LIMIT 1");
        $franchiseeOutletId = null;
        if ($foRes && $foRes->num_rows > 0) $franchiseeOutletId = intval($foRes->fetch_assoc()['id']);

        // Identify bucket and base SO code
        $bucket = 'unknown';
        $baseCode = $refNo;
        if (stripos($refNo, 'REFUND - SO-FHR') === 0) {
            $bucket = 'refund';
            $baseCode = trim(substr($refNo, strlen('REFUND - ')));
        } else if (stripos($refNo, 'REFUND SO-FHR') === 0) {
            $bucket = 'refund';
            $baseCode = trim(substr($refNo, strlen('REFUND ')));
        } else if (stripos($refNo, 'SO-FHR') === 0) {
            if (stripos($refNo, ' - ingredients') !== false) $bucket = 'ingredients';
            else if (stripos($refNo, ' - shipping') !== false) $bucket = 'shipping';
            else if (stripos($refNo, ' - other tools') !== false) $bucket = 'other';
            else $bucket = 'so';
            $pos = strpos($refNo, ' - ');
            if ($pos !== false) $baseCode = substr($refNo, 0, $pos);
        }
        $baseCode = trim($baseCode);

        // Refund rows: no detail for now (keep SR implementation unchanged)
        if ($bucket === 'refund') {
            echo json_encode([
                'success' => 1,
                'bucket' => 'refund',
                'ref_no' => $refNo,
                'base_code' => $baseCode,
                'items' => [],
                'total' => 0,
            ], JSON_NUMERIC_CHECK);
            exit;
        }

        // Load derived ingredient ids for this outlet (raw materials used in recipes)
        $derivedIds = [];
        if ($franchiseeOutletId) {
            $deriveSql = "
WITH RECURSIVE roots AS (
    SELECT DISTINCT c.recipe_id
    FROM rollrock_franchisee.category_outlet co
    JOIN rollrock_franchisee.catalog_category cc ON cc.id = co.category_id
    JOIN rollrock_franchisee.catalog c ON c.category_id = cc.id
    WHERE co.outlet_id = $franchiseeOutletId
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
SELECT DISTINCT rc_tree.raw_material_id as ingredient_id
FROM rc_tree
WHERE rc_tree.raw_material_id IS NOT NULL
";
            $dRes = $db->query($deriveSql);
            if ($dRes) {
                while ($r = $dRes->fetch_assoc()) {
                    $derivedIds[intval($r['ingredient_id'])] = true;
                }
            }
        }

        // Detect franchisor schema columns
        $colsRes = $db_f->query("SHOW COLUMNS FROM sales_order_item");
        $soiCols = [];
        if ($colsRes) {
            while ($r = $colsRes->fetch_assoc()) $soiCols[strtolower($r['Field'])] = true;
        }
        $qtyCol = isset($soiCols['quantity_delivered']) ? 'quantity_delivered' : (isset($soiCols['quantity']) ? 'quantity' : (isset($soiCols['quantity_ordered']) ? 'quantity_ordered' : null));
        $unitNettCol = isset($soiCols['unit_nett']) ? 'unit_nett' : (isset($soiCols['unit_price']) ? 'unit_price' : null);
        $catalogIdCol = isset($soiCols['catalog_id']) ? 'catalog_id' : (isset($soiCols['item_id']) ? 'item_id' : null);
        if (!$qtyCol || !$unitNettCol || !$catalogIdCol) {
            http_response_code(500);
            echo json_encode(['success' => 0, 'error' => 'FRANCHISOR_SCHEMA_UNSUPPORTED'], JSON_NUMERIC_CHECK);
            exit;
        }

        // Determine catalog name column
        $catColsRes = $db_f->query("SHOW COLUMNS FROM catalog");
        $catCols = [];
        if ($catColsRes) {
            while ($r = $catColsRes->fetch_assoc()) $catCols[strtolower($r['Field'])] = true;
        }
        $nameCol = isset($catCols['catalog_name']) ? 'catalog_name' : (isset($catCols['name']) ? 'name' : (isset($catCols['title']) ? 'title' : null));
        if (!$nameCol) $nameCol = 'id';

        $baseCodeEsc = $db_f->real_escape_string($baseCode);
        $soRes = $db_f->query("SELECT id, shipping_charges FROM sales_order WHERE code = '$baseCodeEsc' LIMIT 1");
        if (!$soRes || $soRes->num_rows === 0) {
            echo json_encode([
                'success' => 0,
                'error' => 'SALES_ORDER_NOT_FOUND',
                'ref_no' => $refNo,
                'base_code' => $baseCode,
            ], JSON_NUMERIC_CHECK);
            exit;
        }
        $soRow = $soRes->fetch_assoc();
        $soId = intval($soRow['id']);
        $shippingCharges = floatval($soRow['shipping_charges'] ?? 0);

        if ($bucket === 'shipping') {
            echo json_encode([
                'success' => 1,
                'bucket' => $bucket,
                'ref_no' => $refNo,
                'base_code' => $baseCode,
                'shipping_charges' => $shippingCharges,
                'items' => [],
                'total' => $shippingCharges,
            ], JSON_NUMERIC_CHECK);
            exit;
        }

        $items = [];
        $total = 0.0;

        $sqlItems = "
            SELECT soi.$catalogIdCol as catalog_id,
                   soi.$qtyCol as qty,
                   soi.$unitNettCol as unit_nett,
                   c.$nameCol as item_name
            FROM sales_order_item soi
            LEFT JOIN catalog c ON c.id = soi.$catalogIdCol
            WHERE soi.order_id = $soId
        ";
        $itRes = $db_f->query($sqlItems);
        if ($itRes) {
            while ($r = $itRes->fetch_assoc()) {
                $catalogId = intval($r['catalog_id']);
                $qty = floatval($r['qty']);
                $unitNett = floatval($r['unit_nett']);
                $name = (string)($r['item_name'] ?? '');

                $lname = strtolower($name);
                $isSupplierVeg = (strpos($lname, 'all varian sayuran') !== false) && (strpos($lname, '/ pcs') !== false);
                $isDerivedIngredient = isset($derivedIds[$catalogId]);

                $isIngredientBucket = $isDerivedIngredient || $isSupplierVeg;
                $isOtherBucket = !$isIngredientBucket;

                if ($bucket === 'ingredients' && !$isIngredientBucket) continue;
                if ($bucket === 'other' && !$isOtherBucket) continue;

                $lineTotal = $qty * $unitNett;
                $items[] = [
                    'catalog_id' => $catalogId,
                    'item_name' => $name,
                    'qty' => $qty,
                    'unit_nett' => $unitNett,
                    'total' => $lineTotal,
                    'is_supplier_veg' => $isSupplierVeg ? 1 : 0,
                    'is_derived_ingredient' => $isDerivedIngredient ? 1 : 0,
                ];
                $total += $lineTotal;
            }
        }

        echo json_encode([
            'success' => 1,
            'bucket' => $bucket,
            'ref_no' => $refNo,
            'base_code' => $baseCode,
            'sql_items' => $sqlItems,
            'shipping_charges' => $shippingCharges,
            'items' => $items,
            'total' => $total,
        ], JSON_NUMERIC_CHECK);
    } else if($f == 'saveExternalFhrEdits') {
        $outletId = proses_input('get', 'outlet');
        $postdata = file_get_contents("php://input");
        $request = json_decode($postdata);
        @$input = $request->input;
        $report = new Report($db);
        $updated = 0;
        $roleId = isset($_SESSION['login']['role_id']) ? strval($_SESSION['login']['role_id']) : '';
        $canEditAmount = ($roleId === '1' || $roleId === '4' || $roleId === '5');
        foreach($input as $val1) {
            if(!empty($val1->cash_id)) {
                $cashId = $val1->cash_id;
                $cashDate = $val1->cash_date;
                $categoryId = $val1->category_id;
                $amount = isset($val1->amount) ? $val1->amount : null;
                $res = $report->updateExternalFhrRow($cashId, $outletId, $cashDate, $categoryId, $user, $amount, $canEditAmount);
                if($res) {
                    $updated++;
                }
            }
        }
        $json = new stdClass();
        $json->success = 1;
        $json->updated = $updated;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getCashFlowData') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        $result = $report->getCashFlowData($outletId, $date, $mode);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getCashFlowEndingReconciliation') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        echo json_encode($report->getCashFlowEndingReconciliation($outletId, $date, $mode), JSON_NUMERIC_CHECK);
    } else if($f == 'confirmBankMutationReconciled') {
        $outletId = proses_input('get', 'outlet');
        $payload = json_decode(file_get_contents('php://input'));
        $mutationIds = ($payload && isset($payload->ids) && is_array($payload->ids)) ? $payload->ids : null;
        $mutationId = ($payload && isset($payload->id)) ? $payload->id : proses_input('get', 'id');
        $note = ($payload && isset($payload->note)) ? $payload->note : '';
        $report = new Report($db);
        if ($mutationIds !== null) {
            echo json_encode($report->confirmBankMutationsReconciled($mutationIds, $outletId, $user, $note), JSON_NUMERIC_CHECK);
        } else {
            echo json_encode($report->confirmBankMutationReconciled($mutationId, $outletId, $user, $note), JSON_NUMERIC_CHECK);
        }
    } else if($f == 'setCashFlowReportExclusion') {
        $outletId = proses_input('get', 'outlet');
        $mode = ss_report_mode_from_request();
        $payload = json_decode(file_get_contents('php://input'));
        $cashId = ($payload && isset($payload->cash_id)) ? $payload->cash_id : proses_input('get', 'cash_id');
        $excluded = ($payload && isset($payload->excluded)) ? $payload->excluded : proses_input('get', 'excluded');
        $report = new Report($db);
        echo json_encode($report->setCashFlowReportExclusion($cashId, $outletId, $excluded, $user, $mode), JSON_NUMERIC_CHECK);
    } else if($f == 'updateAdjustedCashFlowItem') {
        ss_require_superadmin_adjusted();
        $outletId = proses_input('get', 'outlet');
        $payload = json_decode(file_get_contents('php://input'));
        $report = new Report($db);
        echo json_encode($report->updateAdjustedCashFlowItem($payload, $outletId, $user), JSON_NUMERIC_CHECK);
    } else if($f == 'deleteAdjustedCashFlowItem') {
        ss_require_superadmin_adjusted();
        $outletId = proses_input('get', 'outlet');
        $payload = json_decode(file_get_contents('php://input'));
        $report = new Report($db);
        echo json_encode($report->deleteAdjustedCashFlowItem($payload, $outletId, $user), JSON_NUMERIC_CHECK);
    } else if($f == 'updateCashFlowMetadata') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Edit massal cash flow hanya bisa dilakukan Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $mode = ss_report_mode_from_request();
        $payload = json_decode(file_get_contents('php://input'));
        $report = new Report($db);
        echo json_encode($report->updateCashFlowMetadata($payload, $outletId, $user, $mode), JSON_NUMERIC_CHECK);
    } else if($f == 'insertAdjustedExpenseItem') {
        ss_require_superadmin_adjusted();
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $payload = json_decode(file_get_contents('php://input'));
        $report = new Report($db);
        echo json_encode($report->insertAdjustedExpenseItem($payload, $outletId, $date, $user), JSON_NUMERIC_CHECK);
    } else if($f == 'insertAdjustedCashFlowItem') {
        ss_require_superadmin_adjusted();
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $payload = json_decode(file_get_contents('php://input'));
        $report = new Report($db);
        echo json_encode($report->insertAdjustedCashFlowItem($payload, $outletId, $date, $user), JSON_NUMERIC_CHECK);
    } else if($f == 'saveManagementFeeItem') {
        ss_require_management_fee_adjusted();
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $payload = json_decode(file_get_contents('php://input'));
        $categoryId = intval($payload->category_id ?? 0);
        $categoryRes = $db->query("SELECT category_id FROM category WHERE category_id = $categoryId AND type = 'EXPENSE' AND UPPER(TRIM(category_name)) = 'MANAGEMENT FEE' LIMIT 1");
        if (!$categoryRes || $categoryRes->num_rows === 0) {
            echo json_encode(['success' => 0, 'message' => 'Kategori MANAGEMENT FEE tidak valid.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $report = new Report($db);
        echo json_encode($report->upsertManagementFeeOriginalAndAdjusted($payload, $outletId, $date, $user), JSON_NUMERIC_CHECK);
    } else if($f == 'getManagementFeeBasis') {
        ss_require_management_fee_adjusted();
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = proses_input('get', 'mode') === 'adjusted' ? 'adjusted' : 'original';
        $report = new Report($db);
        echo json_encode($report->getManagementFeeBasis($outletId, $date, $mode), JSON_NUMERIC_CHECK);
    } else if($f == 'saveAdjustedManagementFeeItem') {
        ss_require_management_fee_adjusted();
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $payload = json_decode(file_get_contents('php://input'));
        $categoryId = intval($payload->category_id ?? 0);
        $categoryRes = $db->query("SELECT category_id FROM category WHERE category_id = $categoryId AND type = 'EXPENSE' AND UPPER(TRIM(category_name)) = 'MANAGEMENT FEE' LIMIT 1");
        if (!$categoryRes || $categoryRes->num_rows === 0) {
            echo json_encode(['success' => 0, 'message' => 'Kategori MANAGEMENT FEE tidak valid.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $report = new Report($db);
        if ($payload && isset($payload->cash_id) && intval($payload->cash_id) > 0) {
            $cashId = intval($payload->cash_id);
            $existingMgmtRes = $db->query("SELECT cfd.cash_id
                FROM cash_flow_daily_adjusted cfd
                JOIN category cat ON cat.category_id = cfd.category_id
                WHERE cfd.cash_id = $cashId
                  AND cfd.outlet_id = " . intval($outletId) . "
                  AND UPPER(TRIM(cat.category_name)) = 'MANAGEMENT FEE'
                LIMIT 1");
            if (!$existingMgmtRes || $existingMgmtRes->num_rows === 0) {
                echo json_encode(['success' => 0, 'message' => 'Hanya transaksi MANAGEMENT FEE yang bisa diupdate lewat endpoint ini.'], JSON_NUMERIC_CHECK);
                exit;
            }
            echo json_encode($report->updateAdjustedCashFlowItem($payload, $outletId, $user), JSON_NUMERIC_CHECK);
        } else {
            echo json_encode($report->insertAdjustedExpenseItem($payload, $outletId, $date, $user), JSON_NUMERIC_CHECK);
        }
    } else if($f == 'batchSetAdjustedPettyCashExclusionByCategory') {
        ss_require_superadmin_adjusted();
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $payload = json_decode(file_get_contents('php://input'));
        $categoryId = ($payload && isset($payload->category_id)) ? $payload->category_id : proses_input('get', 'category_id');
        $excluded = ($payload && isset($payload->excluded)) ? $payload->excluded : proses_input('get', 'excluded');
        $report = new Report($db);
        echo json_encode($report->batchSetAdjustedPettyCashExclusionByCategory($outletId, $date, $categoryId, $excluded, $user), JSON_NUMERIC_CHECK);
    } else if($f == 'batchResetAdjustedAmountByCategory') {
        ss_require_superadmin_adjusted();
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $payload = json_decode(file_get_contents('php://input'));
        $categoryId = ($payload && isset($payload->category_id)) ? $payload->category_id : proses_input('get', 'category_id');
        $report = new Report($db);
        echo json_encode($report->batchResetAdjustedAmountByCategory($outletId, $date, $categoryId, $user), JSON_NUMERIC_CHECK);
    } else if($f == 'getFloweeOutletConfig') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Konfigurasi Flowee hanya bisa diakses Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $report = new Report($db);
        echo json_encode($report->getFloweeOutletConfig($outletId), JSON_NUMERIC_CHECK);
    } else if($f == 'saveFloweeOutletConfig') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Konfigurasi Flowee hanya bisa diubah Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $payload = json_decode(file_get_contents('php://input'));
        $report = new Report($db);
        echo json_encode($report->saveFloweeOutletConfig($outletId, $payload ?: new stdClass(), $user), JSON_NUMERIC_CHECK);
    } else if($f == 'matchFloweeChannelAccounts') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Matching akun Flowee hanya bisa dilakukan Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $payload = json_decode(file_get_contents('php://input'));
        $report = new Report($db);
        echo json_encode($report->matchFloweeChannelAccounts($outletId, $payload ?: new stdClass()), JSON_NUMERIC_CHECK);
    } else if($f == 'sendFloweeExpense') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Kirim data ke Flowee hanya bisa dilakukan Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        if (file_exists(__DIR__ . '/flowee_sync_paused.flag')) {
            http_response_code(423);
            echo json_encode(['success' => 0, 'message' => 'Sync Flowee sedang dihentikan sementara.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $payload = json_decode(file_get_contents('php://input'));
        $floweeType = ($payload && isset($payload->flowee_type)) ? $payload->flowee_type : proses_input('get', 'flowee_type');
        if (trim((string)$floweeType) === '') $floweeType = 'cashflow';
        $forceResync = ($payload && isset($payload->force_resync)) ? !!$payload->force_resync : false;
        $externalIds = ($payload && isset($payload->external_ids) && is_array($payload->external_ids)) ? $payload->external_ids : [];
        $report = new Report($db);
        echo json_encode($report->sendFloweeExpense($outletId, $date, $floweeType, $mode, $user, $forceResync, $externalIds), JSON_NUMERIC_CHECK);
    } else if($f == 'deleteFloweeExpense') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Hapus data Flowee hanya bisa dilakukan Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $payload = json_decode(file_get_contents('php://input'));
        $floweeType = ($payload && isset($payload->flowee_type)) ? $payload->flowee_type : proses_input('get', 'flowee_type');
        if (trim((string)$floweeType) === '') $floweeType = 'cashflow';
        $externalIds = ($payload && isset($payload->external_ids) && is_array($payload->external_ids)) ? $payload->external_ids : [];
        $reason = ($payload && isset($payload->reason)) ? $payload->reason : 'Wrong report version sync';
        $report = new Report($db);
        echo json_encode($report->deleteFloweeExpense($outletId, $date, $floweeType, $user, $externalIds, $reason), JSON_NUMERIC_CHECK);
    } else if($f == 'getFloweeSyncStatus') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Status Flowee hanya bisa dilihat Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $floweeType = proses_input('get', 'flowee_type');
        if (trim((string)$floweeType) === '') $floweeType = 'cashflow';
        $report = new Report($db);
        echo json_encode($report->getFloweeSyncStatus($outletId, $date, $floweeType, $mode), JSON_NUMERIC_CHECK);
    } else if($f == 'getFloweeClosingSummaryStatus') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Status closing summary Flowee hanya bisa dilihat Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        echo json_encode($report->getFloweeClosingSummaryStatus($outletId, $date, $mode), JSON_NUMERIC_CHECK);
    } else if($f == 'sendFloweeClosingSummary') {
        if (!ss_is_superadmin_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Kirim closing summary ke Flowee hanya bisa dilakukan Super Admin.'], JSON_NUMERIC_CHECK);
            exit;
        }
        if (file_exists(__DIR__ . '/flowee_sync_paused.flag')) {
            http_response_code(423);
            echo json_encode(['success' => 0, 'message' => 'Sync Flowee sedang dihentikan sementara.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $payload = json_decode(file_get_contents('php://input'));
        $forceResync = ($payload && isset($payload->force_resync)) ? !!$payload->force_resync : false;
        $report = new Report($db);
        echo json_encode($report->sendFloweeClosingSummary($outletId, $date, $mode, $user, $forceResync), JSON_NUMERIC_CHECK);
    } else if($f == 'getPettyCashFlowData') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        echo json_encode($report->getPettyCashFlowData($outletId, $date, $mode), JSON_NUMERIC_CHECK);
    } else if($f == 'getPettyCashFlowDetails') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $cashDate = proses_input('get', 'cash_date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        $json = new stdClass();
        $json->records = $report->getPettyCashFlowDetails($outletId, $date, $cashDate, $mode);
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if($f == 'getCommissionFeeDetailData') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $report = new Report($db);
        echo json_encode($report->getCommissionFeeDetailData($outletId, $date), JSON_NUMERIC_CHECK);
    } else if($f == 'getSalesTransactionData') {
        $outletId = proses_input('get', 'outlet');
        $dateStart = proses_input('get', 'date_start');
        $dateEnd = proses_input('get', 'date_end');
        $page = max(1, intval(proses_input('get', 'page')));
        $pageSize = max(10, min(100, intval(proses_input('get', 'page_size'))));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStart) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateEnd) || $dateStart > $dateEnd) {
            http_response_code(400);
            echo json_encode(['records' => [], 'error' => 'Rentang tanggal tidak valid.']);
            exit;
        }
        $report = new Report($db);
        $total = 0;
        $countResult = $report->getSalesTransactionCount($outletId, $dateStart, $dateEnd);
        if ($countResult && $countResult->num_rows > 0) {
            $total = intval($countResult->fetch_assoc()['total'] ?? 0);
        }
        $totalPages = max(1, intval(ceil($total / $pageSize)));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $pageSize;
        $result = $report->getSalesTransactionData($outletId, $dateStart, $dateEnd, $offset, $pageSize);
        if ($result && $result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        $json->pagination = [
            'page' => $page,
            'page_size' => $pageSize,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'downloadPettyCashFlow') {
        $outletId = intval(proses_input('get', 'outlet'));
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        include_once 'lib/xlsx_mini.php';
        include_once 'lib/generated_file.php';

        $outletName = '';
        $outletRes = $db->query("SELECT name FROM outlet WHERE id = $outletId LIMIT 1");
        if ($outletRes && $outletRes->num_rows > 0) {
            $outletName = $outletRes->fetch_assoc()['name'];
        }

        $data = $report->getPettyCashFlowData($outletId, $date, $mode);
        $data['details'] = $report->getPettyCashFlowDetails($outletId, $date, '', $mode);
        $summary = $data['summary'];
        $monthMap = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];
        $sheetMonth = substr($date, 5, 2);
        $periodLabel = (isset($monthMap[$sheetMonth]) ? $monthMap[$sheetMonth] : $sheetMonth) . ' ' . substr($date, 0, 4);

        $summaryRows = [
            [['value' => 'RollRock Indonesia', 'style' => 'accent'], '', '', '', '', ''],
            [['value' => 'Laporan Petty Cash', 'style' => 'title'], '', '', '', '', ''],
            ['', '', '', '', '', ''],
            [['value' => 'Outlet', 'style' => 'subtitle'], ['value' => $outletName, 'style' => 'text'], '', ['value' => 'Periode', 'style' => 'subtitle'], ['value' => $periodLabel, 'style' => 'text'], ''],
            [['value' => 'Generated', 'style' => 'subtitle'], ['value' => date('Y-m-d H:i:s'), 'style' => 'text'], '', '', '', ''],
            ['', '', '', '', '', ''],
            [['value' => 'TOTAL TRANSAKSI CASH', 'style' => 'card_label'], ['value' => $summary['total_cash_transaction'], 'type' => 'number', 'style' => 'card_currency'], '', ['value' => 'TOTAL EXPENSE CASH', 'style' => 'card_label'], ['value' => $summary['total_expense_cash'], 'type' => 'number', 'style' => 'card_currency'], ''],
            [['value' => 'CASHFLOW PETTY CASH', 'style' => 'card_label'], ['value' => $summary['net_cash_flow'], 'type' => 'number', 'style' => 'card_currency'], '', ['value' => 'JUMLAH TRANSAKSI EXPENSE', 'style' => 'card_label'], ['value' => $summary['expense_rows'], 'type' => 'number', 'style' => 'card_currency'], ''],
            [['value' => 'KAS AWAL', 'style' => 'card_label'], ['value' => $summary['cash_beginning'], 'type' => 'number', 'style' => 'card_currency'], '', ['value' => 'KAS DIAMBIL', 'style' => 'card_label'], ['value' => $summary['cash_taken'], 'type' => 'number', 'style' => 'card_currency'], ''],
            [['value' => 'KAS DITAMBAH', 'style' => 'card_label'], ['value' => $summary['cash_put'], 'type' => 'number', 'style' => 'card_currency'], '', ['value' => 'SALDO KAS TERAKHIR', 'style' => 'card_label'], ['value' => $summary['last_cash_end'], 'type' => 'number', 'style' => 'card_currency'], ''],
            [['value' => 'SALDO MENURUT CASHFLOW', 'style' => 'card_label'], ['value' => $summary['calculated_cash_end'], 'type' => 'number', 'style' => 'card_currency'], '', ['value' => 'SELISIH SALDO KAS', 'style' => 'card_label'], ['value' => $summary['cash_difference'], 'type' => 'number', 'style' => 'card_currency'], ''],
            [['value' => 'PENYESUAIAN KAS AWAL', 'style' => 'card_label'], ['value' => $summary['cash_beginning_adjustment'] ?? 0, 'type' => 'number', 'style' => 'card_currency'], '', '', '', ''],
        ];

        $dailyRows = [
            [['value' => 'No', 'style' => 'header'], ['value' => 'Tanggal', 'style' => 'header'], ['value' => 'Total Transaksi Cash', 'style' => 'header'], ['value' => 'Total Expense Cash', 'style' => 'header'], ['value' => 'Kas Ditambah dari Bank', 'style' => 'header'], ['value' => 'Kas Disetor/Diambil ke Bank', 'style' => 'header'], ['value' => 'Penyesuaian Kas Awal', 'style' => 'header'], ['value' => 'Cashflow Petty Cash', 'style' => 'header'], ['value' => 'Saldo Kas', 'style' => 'header'], ['value' => 'Saldo Kas Tercatat', 'style' => 'header'], ['value' => 'Deskripsi', 'style' => 'header'], ['value' => 'Jumlah Transaksi Expense', 'style' => 'header']],
        ];
        foreach ($data['daily'] as $idx => $row) {
            $description = [];
            if ($idx === 0) {
                $description[] = 'Kas awal: Rp.' . number_format(floatval($row['cash_beginning'] ?? 0), 2, '.', ',');
            }
            if (floatval($row['cash_put'] ?? 0) > 0) {
                $description[] = 'Kas ditambah dari bank' . (!empty($row['cash_put_by']) ? ' oleh ' . $row['cash_put_by'] : '');
            }
            if (floatval($row['cash_taken'] ?? 0) > 0) {
                $description[] = 'Kas disetor/diambil ke bank' . (!empty($row['cash_taken_by']) ? ' oleh ' . $row['cash_taken_by'] : '');
            }
            if (floatval($row['cash_beginning_adjustment'] ?? 0) != 0) {
                $description[] = 'Penyesuaian kas awal: Rp.' . number_format(floatval($row['cash_beginning_adjustment'] ?? 0), 2, '.', ',');
            }
            $dailyRows[] = [
                ['value' => $idx + 1, 'type' => 'number', 'style' => 'text'],
                ['value' => $row['cash_date'], 'style' => 'text'],
                ['value' => $row['total_cash_transaction'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['total_expense_cash'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['cash_put'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['cash_taken'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['cash_beginning_adjustment'] ?? 0, 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['net_cash_flow'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['running_cash_balance'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['cash_end_actual'] ?? 0, 'type' => 'number', 'style' => 'currency'],
                ['value' => implode(' | ', $description), 'style' => 'text'],
                ['value' => $row['expense_rows'], 'type' => 'number', 'style' => 'text'],
            ];
        }
        $dailyRows[] = [
            ['value' => 'TOTAL', 'style' => 'total_label'],
            ['value' => '', 'style' => 'total_label'],
            ['value' => $summary['total_cash_transaction'], 'type' => 'number', 'style' => 'total_currency'],
            ['value' => $summary['total_expense_cash'], 'type' => 'number', 'style' => 'total_currency'],
            ['value' => $summary['cash_put'], 'type' => 'number', 'style' => 'total_currency'],
            ['value' => $summary['cash_taken'], 'type' => 'number', 'style' => 'total_currency'],
            ['value' => $summary['cash_beginning_adjustment'] ?? 0, 'type' => 'number', 'style' => 'total_currency'],
            ['value' => $summary['net_cash_flow'], 'type' => 'number', 'style' => 'total_currency'],
            ['value' => $summary['calculated_cash_end'], 'type' => 'number', 'style' => 'total_currency'],
            ['value' => $summary['last_cash_end'], 'type' => 'number', 'style' => 'total_currency'],
            ['value' => '', 'style' => 'total_label'],
            ['value' => $summary['expense_rows'], 'type' => 'number', 'style' => 'total_label'],
        ];

        $detailRows = [
            [['value' => 'No', 'style' => 'header'], ['value' => 'Tanggal', 'style' => 'header'], ['value' => 'Keterangan', 'style' => 'header'], ['value' => 'Kategori', 'style' => 'header'], ['value' => 'Catatan', 'style' => 'header'], ['value' => 'Amount', 'style' => 'header'], ['value' => 'Status Laporan', 'style' => 'header']],
        ];
        foreach ($data['details'] as $idx => $row) {
            $detailRows[] = [
                ['value' => $idx + 1, 'type' => 'number', 'style' => 'text'],
                ['value' => $row['cash_date'], 'style' => 'text'],
                ['value' => $row['ref_no'], 'style' => 'text'],
                ['value' => $row['category_name'], 'style' => 'text'],
                ['value' => $row['remarks'], 'style' => 'text'],
                ['value' => $row['amount'], 'type' => 'number', 'style' => 'currency'],
                ['value' => intval($row['exclude_from_cashflow_profit'] ?? 0) === 1 ? 'Dikeluarkan dari adjusted' : 'Masuk adjusted', 'style' => 'text'],
            ];
        }

        $downloadFilename = "PettyCash_".$outletId."_".$date."_".$mode.".xlsx";
        $storedName = 'petty_cash_' . $outletId . '_' . $date . '_' . $mode . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_workbook($storedPath, [
            [
                'title' => 'Ringkasan',
                'rows' => $summaryRows,
                'cols' => [24, 22, 4, 24, 22, 4],
                'merges' => ['A1:F1', 'A2:F2'],
            ],
            [
                'title' => 'Per Hari',
                'rows' => $dailyRows,
                'cols' => [8, 16, 20, 20, 22, 24, 22, 20, 20, 20, 48, 24],
                'freeze' => 1,
            ],
            [
                'title' => 'Detail Expense',
                'rows' => $detailRows,
                'cols' => [8, 16, 30, 24, 36, 18, 18],
                'freeze' => 1,
            ],
        ]);
        ss_log_generated_file($db, $user, 'petty_cash_download', $downloadFilename, $storedPath, ['outlet' => $outletId, 'date' => $date, 'mode' => $mode], $outletId);
        $db->close();
        ss_stream_file($storedPath, $downloadFilename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if($f == 'downloadCommissionFeeDetail') {
        $outletId = intval(proses_input('get', 'outlet'));
        $date = proses_input('get', 'date');
        $report = new Report($db);
        include_once 'lib/xlsx_mini.php';
        include_once 'lib/generated_file.php';

        $outletName = '';
        $outletRes = $db->query("SELECT name FROM outlet WHERE id = $outletId LIMIT 1");
        if ($outletRes && $outletRes->num_rows > 0) {
            $outletName = $outletRes->fetch_assoc()['name'];
        }

        $data = $report->getCommissionFeeDetailData($outletId, $date);
        $summary = $data['summary'];
        $monthMap = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];
        $sheetMonth = substr($date, 5, 2);
        $periodLabel = (isset($monthMap[$sheetMonth]) ? $monthMap[$sheetMonth] : $sheetMonth) . ' ' . substr($date, 0, 4);

        $summaryRows = [
            [['value' => 'RollRock Indonesia', 'style' => 'accent'], '', '', '', ''],
            [['value' => 'Detail Fee Komisi', 'style' => 'title'], '', '', '', ''],
            ['', '', '', '', ''],
            [['value' => 'Outlet', 'style' => 'subtitle'], ['value' => $outletName, 'style' => 'text'], '', ['value' => 'Periode', 'style' => 'subtitle'], ['value' => $periodLabel, 'style' => 'text']],
            [['value' => 'Generated', 'style' => 'subtitle'], ['value' => date('Y-m-d H:i:s'), 'style' => 'text'], '', '', ''],
            ['', '', '', '', ''],
            [['value' => 'TOTAL FEE KOMISI', 'style' => 'card_label'], ['value' => $summary['total_fee'], 'type' => 'number', 'style' => 'card_currency'], '', ['value' => 'JUMLAH TRANSAKSI', 'style' => 'card_label'], ['value' => $summary['total_rows'], 'type' => 'number', 'style' => 'card_currency']],
            ['', '', '', '', ''],
            [['value' => 'Kategori Fee', 'style' => 'header'], ['value' => 'Payment', 'style' => 'header'], ['value' => 'Total Fee', 'style' => 'header'], ['value' => 'Jumlah Transaksi', 'style' => 'header'], ''],
        ];
        foreach ($data['by_category'] as $row) {
            $summaryRows[] = [
                ['value' => $row['category_name'], 'style' => 'text'],
                ['value' => $row['payment_name'], 'style' => 'text'],
                ['value' => $row['amount'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['total_rows'], 'type' => 'number', 'style' => 'text'],
                '',
            ];
        }

        $dailyRows = [
            [['value' => 'No', 'style' => 'header'], ['value' => 'Tanggal', 'style' => 'header'], ['value' => 'Total Fee Komisi', 'style' => 'header'], ['value' => 'Jumlah Transaksi', 'style' => 'header']],
        ];
        foreach ($data['daily'] as $idx => $row) {
            $dailyRows[] = [
                ['value' => $idx + 1, 'type' => 'number', 'style' => 'text'],
                ['value' => $row['cash_date'], 'style' => 'text'],
                ['value' => $row['amount'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['total_rows'], 'type' => 'number', 'style' => 'text'],
            ];
        }
        $dailyRows[] = [
            ['value' => 'TOTAL', 'style' => 'total_label'],
            ['value' => '', 'style' => 'total_label'],
            ['value' => $summary['total_fee'], 'type' => 'number', 'style' => 'total_currency'],
            ['value' => $summary['total_rows'], 'type' => 'number', 'style' => 'total_label'],
        ];

        $detailRows = [
            [['value' => 'No', 'style' => 'header'], ['value' => 'Tanggal', 'style' => 'header'], ['value' => 'Keterangan', 'style' => 'header'], ['value' => 'Kategori Fee', 'style' => 'header'], ['value' => 'Payment', 'style' => 'header'], ['value' => 'Amount', 'style' => 'header'], ['value' => 'Catatan', 'style' => 'header']],
        ];
        foreach ($data['details'] as $idx => $row) {
            $detailRows[] = [
                ['value' => $idx + 1, 'type' => 'number', 'style' => 'text'],
                ['value' => $row['cash_date'], 'style' => 'text'],
                ['value' => $row['ref_no'], 'style' => 'text'],
                ['value' => $row['category_name'], 'style' => 'text'],
                ['value' => $row['payment_name'], 'style' => 'text'],
                ['value' => $row['amount'], 'type' => 'number', 'style' => 'currency'],
                ['value' => $row['remarks'], 'style' => 'text'],
            ];
        }

        $downloadFilename = "FeeKomisi_".$outletId."_".$date.".xlsx";
        $storedName = 'fee_komisi_' . $outletId . '_' . $date . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_workbook($storedPath, [
            ['title' => 'Ringkasan', 'rows' => $summaryRows, 'cols' => [28, 24, 18, 18, 8], 'merges' => ['A1:E1', 'A2:E2']],
            ['title' => 'Per Hari', 'rows' => $dailyRows, 'cols' => [8, 16, 20, 18], 'freeze' => 1],
            ['title' => 'Detail Fee', 'rows' => $detailRows, 'cols' => [8, 16, 28, 26, 22, 18, 36], 'freeze' => 1],
        ]);
        ss_log_generated_file($db, $user, 'commission_fee_download', $downloadFilename, $storedPath, ['outlet' => $outletId, 'date' => $date], $outletId);
        $db->close();
        ss_stream_file($storedPath, $downloadFilename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if($f == 'downloadCashFlow') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $variant = proses_input('get', 'variant'); // pb1_sc | sc_only (default pb1_sc)
        if(empty($variant)) {
            $variant = 'pb1_sc';
        }
        $outlet = new Outlet($db);
        $result = $outlet->getOutletName($outletId);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $outletName = $row["name"];
            }
        }
        $report = new Report($db);
        include_once 'lib/xlsx_mini.php';
        include_once 'lib/generated_file.php';

        $gross_omzet = 0;
        $discount = 0;
        $pb1 = 0;
        $service_charge = 0;
        $nett_omzet = 0;
        $total_fee = 0;
        $total_income = 0;
        $total_expense = 0;

        $downloadFilename = "CashFlow_".$outletId."_".$date."_".$variant."_".$mode.".xlsx";
        $templateLabel = ($variant === 'pb1_sc' ? 'PB1 + Service Charge' : 'Service Charge saja');
        $modeLabel = $mode === 'adjusted' ? 'Adjusted' : 'Asli';
        $monthMap = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];
        $sheetMonth = substr($date, 5, 2);
        $periodLabel = isset($monthMap[$sheetMonth]) ? ($monthMap[$sheetMonth] . ' ' . substr($date, 0, 4)) : $date;
        $sheetSuffix = $sheetMonth;

        $result = $report->getSummaryData($outletId, $date, 'INCOME', $mode);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                $rowAmount = floatval($row["amount"] ?? 0);
                $rowTax = floatval($row["tax"] ?? 0);
                $rowServiceCharge = floatval($row["service_charge"] ?? 0);
                $rowGross = floatval($row["sub_amount"] ?? 0);
                $hasGrossAmount = array_key_exists('gross_amount', $row);
                if ($hasGrossAmount) {
                    $rowGross = floatval($row['gross_amount']);
                } elseif ($rowGross <= 0 && $rowAmount > 0) {
                    $rowGross = max($rowAmount - $rowTax - $rowServiceCharge, 0);
                }
                // gross_amount already includes tax and service charge when
                // returned by getSummaryData; only legacy fallback rows need
                // those components added here.
                $gross_omzet += $hasGrossAmount
                    ? $rowGross
                    : ($rowGross + $rowTax + $rowServiceCharge);
                $discount += floatval($row["discount"] ?? 0);
                $pb1 += $row["tax"];
                $service_charge += $row["service_charge"];
            }
        }
        $total_omzet_display = $gross_omzet;

        $salesChannelLabels = [
            'grabfood' => 'GrabFood', 'ufood' => 'UFood', 'tiktok' => 'TikTok',
            'gofood' => 'GoFood', 'qpon' => 'Qpon', 'shopeefood' => 'ShopeeFood',
            'dine_cash' => 'Dine In (Cash)', 'dine_qris' => 'Dine In (QRIS / Debit)', 'other' => 'Lainnya',
        ];
        $salesChannels = array_fill_keys(array_keys($salesChannelLabels), 0.0);
        // Include daily-report sales as well as external rows in the channel totals.
        $channelResult = $report->getSummarySalesChannels($outletId, $date, $mode);
        if ($channelResult && $channelResult->num_rows > 0) {
            while ($channelRow = $channelResult->fetch_assoc()) {
                if ((string)($channelRow['type'] ?? '') !== 'INCOME') continue;
                // Flowee sends the paid amount after line/bill discounts. Keep the
                // exported channel breakdown aligned with the sync payload.
                $channelAmount = (float)($channelRow['amount'] ?? 0);
                $channelKey = ss_profit_sales_channel_key($channelRow['payment_name'] ?? '', $channelRow['payment_id'] ?? 0);
                $salesChannels[$channelKey] += $channelAmount;
            }
        }

        $expenseRows = [];
        $feeRows = [];
        $result = $report->getSummaryData($outletId, $date, 'EXPENSE', $mode);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                if(isset($row["is_fee"]) && intval($row["is_fee"]) === 1) $feeRows[] = $row;
                else $expenseRows[] = $row;
            }
        }

        if (count($feeRows) > 0) {
            foreach($feeRows as $row) {
                $total_fee += $row["amount"];
            }
        }

        if ($variant === 'pb1_sc') {
            $nett_omzet = $total_omzet_display - $discount - $pb1 - $service_charge - $total_fee;
        } else {
            $nett_omzet = $total_omzet_display - $discount - $service_charge - $total_fee;
        }

        $total_income = $nett_omzet;

        $expenseSummaryRows = [];
        if (count($expenseRows) > 0) {
            foreach($expenseRows as $row) {
                $percentage = 0;
                if ($nett_omzet > 0) $percentage = ($row["amount"]/$nett_omzet)*100;
                $total_expense += $row["amount"];
                $expenseSummaryRows[] = [
                    'label' => (string)$row["category_name"],
                    'amount' => floatval($row["amount"]),
                    'percentage' => $percentage / 100,
                ];
            }
        }

        $profit = $total_income - $total_expense;
        $profitMargin = ($nett_omzet > 0 ? ($profit / $nett_omzet) : 0);

        $detailRows = [];
        $result = $report->getCashFlowData($outletId, $date, $mode);
        if ($result->num_rows > 0) {
            $i = 1;
            $saldo = 0;
            while($row = $result->fetch_assoc()) {
                if (intval($row['cash_id'] ?? 0) === 0 && (string)($row['ref_no'] ?? '') === 'SALDO AWAL KAS') {
                    if ($row['type'] == 'INCOME') {
                        $saldo += floatval($row['amount'] ?? 0);
                    }
                    continue;
                }
                $ref_no = $row['ref_no'];
                if($row['type'] == 'INCOME') {
                    $saldo += $row['amount'];
                    if($row['header_id'] != 0) $ref_no = "OMZET ".$row['cash_date'];
                } else if($row['type'] == 'EXPENSE') {
                    $saldo -= $row['amount'];
                }
                $debit = "";
                $kredit = "";
                if($row["type"] == "INCOME") $debit = floatval($row['amount']);
                else $kredit = floatval($row['amount']);
                $detailRows[] = [
                    $i,
                    (string)$row['cash_date'],
                    (string)$ref_no,
                    (string)$row['category_name'],
                    $debit,
                    $kredit,
                    $saldo,
                    (string)$row['remarks'],
                ];
                $i++;
            }
        }

        $highlightRows = [];
        $highlightRows[] = [
            ['value' => 'RollRock Indonesia', 'style' => 'accent'],
            '',
            '',
            '',
            '',
            '',
        ];
        $highlightRows[] = [
            ['value' => 'Laporan Profit Outlet', 'style' => 'title'],
            '',
            '',
            '',
            '',
            '',
        ];
        $highlightRows[] = ['', '', '', '', '', ''];
        $highlightRows[] = [
            ['value' => 'Outlet', 'style' => 'subtitle'],
            ['value' => (string)$outletName, 'style' => 'text'],
            '',
            ['value' => 'Periode', 'style' => 'subtitle'],
            ['value' => $periodLabel, 'style' => 'text'],
            '',
        ];
        $highlightRows[] = [
            ['value' => 'Generated', 'style' => 'subtitle'],
            ['value' => date('Y-m-d H:i:s'), 'style' => 'text'],
            '',
            ['value' => 'Versi', 'style' => 'subtitle'],
            ['value' => $modeLabel, 'style' => 'text'],
            '',
        ];
        $highlightRows[] = [
            ['value' => 'TOTAL OMZET', 'style' => 'card_label'],
            ['value' => $total_omzet_display, 'type' => 'number', 'style' => 'card_currency'],
            '',
            ['value' => 'NETT OMZET', 'style' => 'card_label'],
            ['value' => $nett_omzet, 'type' => 'number', 'style' => 'card_currency'],
            '',
        ];
        $highlightRows[] = [
            ['value' => 'PB1', 'style' => 'card_label'],
            ['value' => ($variant === 'pb1_sc' ? $pb1 : 0), 'type' => 'number', 'style' => 'card_currency'],
            '',
            ['value' => 'DISKON', 'style' => 'card_label'],
            ['value' => $discount, 'type' => 'number', 'style' => 'card_currency'],
            '',
        ];
        $highlightRows[] = [
            ['value' => 'SERVICE CHARGE', 'style' => 'card_label'],
            ['value' => $service_charge, 'type' => 'number', 'style' => 'card_currency'],
            '',
            ['value' => 'TOTAL EXPENSE', 'style' => 'card_label'],
            ['value' => $total_expense, 'type' => 'number', 'style' => 'card_currency'],
            '',
        ];
        $highlightRows[] = [
            ['value' => 'PROFIT', 'style' => 'card_label'],
            ['value' => $profit, 'type' => 'number', 'style' => 'card_currency'],
            '',
            ['value' => 'MARGIN PROFIT', 'style' => 'card_label'],
            ['value' => $profitMargin, 'type' => 'number', 'style' => 'card_percent'],
            '',
        ];
        $cashflowRows = [];
        $cashflowRows[] = ['', '', '', '', '', '', '', ''];
        $cashflowRows[] = ['', '', '', '', '', '', '', ''];
        $cashflowRows[] = [
            '',
            '',
            ['value' => 'LAPORAN PROFIT ' . (string)$outletName, 'style' => 'title'],
            '',
            '',
            '',
            '',
            '',
            '',
        ];
        $cashflowRows[] = ['', '', '', '', '', '', '', ''];
        $cashflowRows[] = ['', '', ['value' => 'TOTAL OMZET', 'style' => 'subtitle'], ['value' => $total_omzet_display, 'type' => 'number', 'style' => 'plain_number'], '', '', '', ''];
        $cashflowRows[] = ['', '', ['value' => 'PENJUALAN PER KANAL (SETELAH DISKON)', 'style' => 'section'], '', '', '', '', ''];
        foreach ($salesChannelLabels as $channelKey => $channelLabel) {
            $cashflowRows[] = ['', '', ['value' => $channelLabel, 'style' => 'text'], ['value' => $salesChannels[$channelKey], 'type' => 'number', 'style' => 'plain_number'], '', '', '', ''];
        }
        $cashflowRows[] = ['', '', ['value' => 'DISKON', 'style' => 'subtitle'], '', ['value' => $discount, 'type' => 'number', 'style' => 'plain_number'], '', '', ''];
        $cashflowRows[] = ['', '', ['value' => 'OMZET SETELAH DISKON', 'style' => 'subtitle'], ['value' => ($total_omzet_display - $discount), 'type' => 'number', 'style' => 'plain_number'], '', '', '', ''];
        $cashflowRows[] = ['', '', ['value' => 'PB1', 'style' => 'subtitle'], '', ['value' => ($variant === 'pb1_sc' ? $pb1 : 0), 'type' => 'number', 'style' => 'plain_number'], '', '', ''];
        $cashflowRows[] = ['', '', ['value' => 'SERVICE CHARGE', 'style' => 'subtitle'], '', ['value' => $service_charge, 'type' => 'number', 'style' => 'plain_number'], '', '', ''];
        foreach($feeRows as $row) {
            $percentage = 0;
            if ($nett_omzet > 0) $percentage = floatval($row["amount"]) / $nett_omzet;
            $cashflowRows[] = [
                '',
                '',
                ['value' => (string)$row["category_name"], 'style' => 'text'],
                '',
                ['value' => floatval($row["amount"]), 'type' => 'number', 'style' => 'plain_number'],
                ['value' => $percentage, 'type' => 'number', 'style' => 'percent'],
                '',
                '',
            ];
        }
        $cashflowRows[] = ['', '', ['value' => 'TOTAL FEE', 'style' => 'subtitle'], '', ['value' => $total_fee, 'type' => 'number', 'style' => 'plain_number'], '', '', ''];
        $cashflowRows[] = ['', '', ['value' => 'NETT OMZET', 'style' => 'total_label'], ['value' => $nett_omzet, 'type' => 'number', 'style' => 'total_plain_number'], '', '', '', ''];
        $cashflowRows[] = ['', '', ['value' => 'Operasional', 'style' => 'section'], '', '', '', '', ''];
        foreach($expenseSummaryRows as $expenseRow) {
            $cashflowRows[] = [
                '',
                '',
                ['value' => $expenseRow['label'], 'style' => 'text'],
                '',
                ['value' => $expenseRow['amount'], 'type' => 'number', 'style' => 'plain_number'],
                ['value' => $expenseRow['percentage'], 'type' => 'number', 'style' => 'percent'],
                '',
                '',
            ];
        }
        $cashflowRows[] = ['', '', ['value' => 'TOTAL EXPENSE', 'style' => 'total_label'], '', ['value' => $total_expense, 'type' => 'number', 'style' => 'total_plain_number'], '', '', ''];
        $cashflowRows[] = ['', '', ['value' => 'PROFIT', 'style' => 'total_label'], ['value' => $profit, 'type' => 'number', 'style' => 'total_plain_number'], ['value' => $profitMargin, 'type' => 'number', 'style' => 'total_percent'], '', '', ''];
        $cashflowRows[] = ['', '', '', '', '', '', '', ''];
        $cashflowRows[] = [['value' => 'Detail transaksi', 'style' => 'section'], '', '', '', '', '', '', '', ''];
        $cashflowRows[] = [['value' => 'No', 'style' => 'header'], ['value' => 'Tanggal', 'style' => 'header'], ['value' => 'Keterangan', 'style' => 'header'], ['value' => 'Kategori', 'style' => 'header'], ['value' => 'Debit', 'style' => 'header'], ['value' => 'Kredit', 'style' => 'header'], ['value' => 'Saldo', 'style' => 'header'], ['value' => 'Catatan', 'style' => 'header']];
        foreach($detailRows as $detailRow) {
            $keteranganStyle = 'text';
            if (stripos($detailRow[2], 'SO-FHR/') !== false) {
                $keteranganStyle = 'maroon';
            }
            $cashflowRows[] = [
                ['value' => $detailRow[0], 'type' => 'number', 'style' => 'text'],
                ['value' => $detailRow[1], 'style' => 'text'],
                ['value' => $detailRow[2], 'style' => $keteranganStyle],
                ['value' => $detailRow[3], 'style' => 'text'],
                ($detailRow[4] === '' ? ['value' => '', 'style' => 'text'] : ['value' => $detailRow[4], 'type' => 'number', 'style' => 'plain_number']),
                ($detailRow[5] === '' ? ['value' => '', 'style' => 'text'] : ['value' => $detailRow[5], 'type' => 'number', 'style' => 'plain_number']),
                ['value' => $detailRow[6], 'type' => 'number', 'style' => 'plain_number'],
                ['value' => $detailRow[7], 'style' => 'text'],
            ];
        }

        $storedName = 'cashflow_' . intval($outletId) . '_' . $date . '_' . $variant . '_' . $mode . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_workbook($storedPath, [
            [
                'title' => 'Highlights ' . $sheetSuffix,
                'rows' => $highlightRows,
                'cols' => [24, 20, 4, 24, 20, 4],
                'merges' => ['A1:F1', 'A2:F2', 'A13:F13'],
            ],
            [
                'title' => 'Cashflow ' . $sheetSuffix,
                'rows' => $cashflowRows,
                'cols' => [8, 16, 28, 26, 16, 16, 16, 36],
                'merges' => ['C3:F3'],
            ],
        ]);
        ss_log_generated_file($db, $user, 'cashflow_download', $downloadFilename, $storedPath, ['outlet' => intval($outletId), 'date' => $date, 'variant' => $variant, 'mode' => $mode], intval($outletId));
        $db->close();
        ss_stream_file($storedPath, $downloadFilename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if($f == 'downloadBizhareReport') {
        $outletId = intval(proses_input('get', 'outlet'));
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        include_once 'lib/xlsx_mini.php';
        include_once 'lib/generated_file.php';

        $monthMap = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];
        $sheetMonth = substr($date, 5, 2);
        $sheetYear = substr($date, 0, 4);
        $periodLabel = (isset($monthMap[$sheetMonth]) ? $monthMap[$sheetMonth] : $sheetMonth) . ' ' . $sheetYear;
        $periodEndDate = date('Y-m-t', strtotime($date . '-01'));
        $periodLong = intval(substr($periodEndDate, 8, 2)) . ' ' . (isset($monthMap[$sheetMonth]) ? $monthMap[$sheetMonth] : $sheetMonth) . ' ' . $sheetYear;

        $outletName = '';
        $outletAddress = '';
        $outletRes = $db->query("SELECT name, address FROM outlet WHERE id = $outletId LIMIT 1");
        if ($outletRes && $outletRes->num_rows > 0) {
            $outletRow = $outletRes->fetch_assoc();
            $outletName = $outletRow['name'];
            $outletAddress = $outletRow['address'];
        }

        $grossOmzet = 0;
        $discount = 0;
        $pb1 = 0;
        $serviceCharge = 0;
        $feeRows = [];
        $expenseRowsRaw = [];
        $totalFee = 0;
        $totalExpense = 0;

        $incomeRes = $report->getSummaryData($outletId, $date, 'INCOME', $mode);
        if ($incomeRes && $incomeRes->num_rows > 0) {
            while($row = $incomeRes->fetch_assoc()) {
                $rowAmount = floatval($row["amount"] ?? 0);
                $rowTax = floatval($row["tax"] ?? 0);
                $rowServiceCharge = floatval($row["service_charge"] ?? 0);
                $rowGross = floatval($row["sub_amount"] ?? 0);
                $hasGrossAmount = array_key_exists('gross_amount', $row);
                if ($hasGrossAmount) {
                    $rowGross = floatval($row['gross_amount']);
                } elseif ($rowGross <= 0 && $rowAmount > 0) {
                    $rowGross = max($rowAmount - $rowTax - $rowServiceCharge, 0);
                }
                $grossOmzet += $hasGrossAmount
                    ? $rowGross
                    : ($rowGross + $rowTax + $rowServiceCharge);
                $discount += floatval($row["discount"] ?? 0);
                $pb1 += floatval($row["tax"]);
                $serviceCharge += floatval($row["service_charge"]);
            }
        }

        $expenseRes = $report->getSummaryData($outletId, $date, 'EXPENSE', $mode);
        if ($expenseRes && $expenseRes->num_rows > 0) {
            while($row = $expenseRes->fetch_assoc()) {
                if (isset($row["is_fee"]) && intval($row["is_fee"]) === 1) {
                    $feeRows[] = $row;
                    $totalFee += floatval($row["amount"]);
                } else {
                    $expenseRowsRaw[] = $row;
                    $totalExpense += floatval($row["amount"]);
                }
            }
        }

        $omzetAfterDiscount = $grossOmzet - $discount;
        $nettOmzet = $omzetAfterDiscount - $pb1 - $serviceCharge - $totalFee;
        $profit = $nettOmzet - $totalExpense;

        $normalizeCategory = function($value) {
            $value = strtoupper(trim((string)$value));
            $value = preg_replace('/\s+/', ' ', $value);
            return $value;
        };

        $expensePool = [];
        foreach ($expenseRowsRaw as $index => $row) {
            $expensePool[$index] = [
                'name' => $normalizeCategory($row['category_name']),
                'amount' => floatval($row['amount']),
            ];
        }
        $assignedExpenseIndexes = [];
        $sumTake = function($matchers) use (&$expensePool, &$assignedExpenseIndexes) {
            $sum = 0;
            foreach ($expensePool as $index => $row) {
                if (isset($assignedExpenseIndexes[$index])) continue;
                $matched = false;
                foreach ($matchers as $matcher) {
                    if (strpos($row['name'], $matcher) !== false) {
                        $matched = true;
                        break;
                    }
                }
                if ($matched) {
                    $sum += $row['amount'];
                    $assignedExpenseIndexes[$index] = true;
                }
            }
            return $sum;
        };
        $sumPeek = function($matchers) use (&$expensePool) {
            $sum = 0;
            foreach ($expensePool as $row) {
                foreach ($matchers as $matcher) {
                    if (strpos($row['name'], $matcher) !== false) {
                        $sum += $row['amount'];
                        break;
                    }
                }
            }
            return $sum;
        };

        $cogs = $sumTake(['BAHAN BAKU']);
        $salary = $sumTake(['GAJI']);
        $thr = $sumTake(['THR']);
        $marketingAds = $sumTake(['IKLAN', 'PROMO']);
        $marketingOther = $sumTake(['MARKETING']);
        $rentBuilding = $sumTake(['SEWA']);
        $cleaningSecurity = $sumTake(['KEBERSIHAN', 'IURAN/SUMBANGAN']);
        $communication = $sumTake(['KOMUNIKASI']);
        $pantry = $sumTake(['PANTRY']);
        $utilities = $sumTake(['LISTRIK', 'PAM', 'GAS']);
        $internet = $sumTake(['INTERNET']);
        $transport = $sumTake(['MOTOR', 'PARKIR', 'TRANSPORT']);
        $repairMaintenance = $sumTake(['RENOVASI', 'EQUIPMENT', 'PERBAIKAN', 'PEMELIHARAAN']);
        $insurance = $sumTake(['ASURANSI']);
        $stationery = $sumTake(['ALAT TULIS', 'ATK']);
        $administration = $sumTake(['OPERASIONAL']);
        $software = $sumTake(['SOFTWARE']);
        $officeSupplies = $sumTake(['PERLENGKAPAN']);
        $printCopy = $sumTake(['FOTOCOPY', 'CETAK']);
        $taxExpenseCategory = $sumTake(['PAJAK', 'TAX']);
        $otherOperating = 0;
        foreach ($expensePool as $index => $row) {
            if (!isset($assignedExpenseIndexes[$index])) {
                $otherOperating += $row['amount'];
            }
        }

        $cashEnd = 0;
        $cashRes = $db->query("SELECT cash_end FROM cash_flow_header WHERE outlet_id = $outletId AND cash_date LIKE '".$db->real_escape_string($date)."-%' ORDER BY cash_date DESC, header_id DESC LIMIT 1");
        if ($cashRes && $cashRes->num_rows > 0) {
            $cashRow = $cashRes->fetch_assoc();
            $cashEnd = floatval($cashRow['cash_end']);
        }
        $inventoryValue = 0;

        $assetBalance = max($cashEnd, $profit, 0);
        $cashBalance = $assetBalance;
        $bankBalance = 0;
        $currentInventory = $inventoryValue;
        if (($cashBalance + $bankBalance + $currentInventory) < $profit) {
            $cashBalance = max($profit - $currentInventory, 0);
            $assetBalance = $cashBalance + $bankBalance + $currentInventory;
        }
        $shareCapital = max(($cashBalance + $bankBalance + $currentInventory) - $profit, 0);
        $retainedEarnings = $profit;
        $totalAssets = $cashBalance + $bankBalance + $currentInventory;
        $totalLiabilities = 0;
        $totalEquity = $shareCapital + $retainedEarnings;

        $cashRows = [];
        $cashRows[] = ['', ['value' => 'Roll&Rock', 'style' => 'accent'], '', '', ''];
        $cashRows[] = ['', ['value' => 'Laporan Arus Kas', 'style' => 'title'], '', '', ''];
        $cashRows[] = ['', ['value' => $periodLong, 'style' => 'subtitle'], '', '', ''];
        $cashRows[] = ['', '', '', '', ''];
        $cashRows[] = ['', ['value' => 'Arus Kas Dari Aktivitas Operasi', 'style' => 'section'], '', '', ''];
        $cashRows[] = ['', ['value' => 'Laba (Rugi) Bersih', 'style' => 'text'], ['value' => $profit, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Penyesuaian untuk:', 'style' => 'text'], '', '', ''];
        $cashRows[] = ['', ['value' => 'Beban Penyusutan', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Beban Bunga', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Beban Lain-Lain Non Operasional', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Kas neto dari aktivitas operasi', 'style' => 'total_label'], ['value' => $cashBalance, 'type' => 'number', 'style' => 'total_currency'], '', ''];
        $cashRows[] = ['', '', '', '', ''];
        $cashRows[] = ['', ['value' => 'Arus Kas Dari Aktivitas Investasi', 'style' => 'section'], '', '', ''];
        $cashRows[] = ['', ['value' => '(Peningkatan) penurunan aset tetap', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => '(Peningkatan) penurunan aset tidak lancar lainnya', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => '(Peningkatan) penurunan investasi', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Kas neto yang digunakan untuk aktivitas investasi', 'style' => 'total_label'], ['value' => 0, 'type' => 'number', 'style' => 'total_currency'], '', ''];
        $cashRows[] = ['', '', '', '', ''];
        $cashRows[] = ['', ['value' => 'Arus Kas Dari Aktivitas Pendanaan', 'style' => 'section'], '', '', ''];
        $cashRows[] = ['', ['value' => 'Peningkatan (penurunan) utang jangka panjang', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Peningkatan (penurunan) modal saham', 'style' => 'text'], ['value' => $shareCapital, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Pembayaran dividen', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Kas neto yang digunakan untuk aktivitas pendanaan', 'style' => 'total_label'], ['value' => $shareCapital, 'type' => 'number', 'style' => 'total_currency'], '', ''];
        $cashRows[] = ['', '', '', '', ''];
        $cashRows[] = ['', ['value' => 'Kenaikan (penurunan) neto kas dan setara kas', 'style' => 'total_label'], ['value' => $cashBalance + $shareCapital, 'type' => 'number', 'style' => 'total_currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Kas dan setara kas pada awal periode', 'style' => 'text'], ['value' => 0, 'type' => 'number', 'style' => 'currency'], '', ''];
        $cashRows[] = ['', ['value' => 'Kas dan setara kas pada akhir periode', 'style' => 'total_label'], ['value' => $cashBalance + $shareCapital, 'type' => 'number', 'style' => 'total_currency'], '', ''];

        $summaryRows = [];
        $summaryRows[] = ['', '', '', ''];
        $summaryRows[] = ['', ['value' => 'Summary Report', 'style' => 'title'], '', ''];
        $summaryRows[] = ['', '', '', ''];
        $summaryRows[] = ['', ['value' => 'Penerbit', 'style' => 'subtitle'], ['value' => 'Roll&Rock', 'style' => 'text'], ''];
        $summaryRows[] = ['', ['value' => 'Outlet', 'style' => 'subtitle'], ['value' => $outletName, 'style' => 'text'], ''];
        $summaryRows[] = ['', ['value' => 'Location', 'style' => 'subtitle'], ['value' => ($outletAddress ?: '-'), 'style' => 'text'], ''];
        $summaryRows[] = ['', ['value' => 'Period', 'style' => 'subtitle'], ['value' => $periodEndDate, 'style' => 'text'], ''];
        $summaryRows[] = ['', ['value' => 'Outlet ID', 'style' => 'subtitle'], ['value' => $outletId, 'type' => 'number', 'style' => 'text'], ''];
        $summaryRows[] = ['', '', '', ''];
        $grossProfit = $omzetAfterDiscount - $cogs;
        $totalSalaryCost = $salary + $thr;
        $totalMarketingCost = $marketingAds + $totalFee + $marketingOther;
        $totalRentCost = $rentBuilding + $serviceCharge;
        $totalUtilitiesCost = $cleaningSecurity + $communication + $pantry + $utilities + $internet + $transport;
        $totalOtherOperatingCost = $repairMaintenance + $insurance + $stationery + $administration + $software + $officeSupplies + $printCopy + 0 + $otherOperating;
        $operatingProfit = $profit + $pb1 + $taxExpenseCategory;

        $summaryRows[] = ['', ['value' => 'Total Omzet', 'style' => 'subtitle'], ['value' => $grossOmzet, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Discount', 'style' => 'subtitle'], ['value' => $discount, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Revenue', 'style' => 'subtitle'], ['value' => $omzetAfterDiscount, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Cost of Sales', 'style' => 'subtitle'], ['value' => $cogs, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Gross Profit', 'style' => 'subtitle'], ['value' => $grossProfit, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Cost of Salary', 'style' => 'subtitle'], ['value' => $totalSalaryCost, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Cost of Marketing', 'style' => 'subtitle'], ['value' => $totalMarketingCost, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Cost of Rent', 'style' => 'subtitle'], ['value' => $totalRentCost, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Cost of Utilities', 'style' => 'subtitle'], ['value' => $totalUtilitiesCost, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Operating Profit', 'style' => 'subtitle'], ['value' => $operatingProfit, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Net Income', 'style' => 'subtitle'], ['value' => $profit, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Cash and Equivalent', 'style' => 'subtitle'], ['value' => $cashBalance + $bankBalance, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Current Asset', 'style' => 'subtitle'], ['value' => $totalAssets, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Asset', 'style' => 'subtitle'], ['value' => $totalAssets, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Current Liabilities', 'style' => 'subtitle'], ['value' => $totalLiabilities, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Liabilities', 'style' => 'subtitle'], ['value' => $totalLiabilities, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', ['value' => 'Total Equity', 'style' => 'subtitle'], ['value' => $totalEquity, 'type' => 'number', 'style' => 'currency'], ''];
        $summaryRows[] = ['', '', '', ''];
        $summaryRows[] = ['', ['value' => 'Email Pengiriman LK', 'style' => 'subtitle'], ['value' => 'Kontak: sesuai konfigurasi penerbit', 'style' => 'text'], ''];

        $labaRows = [];
        $labaRows[] = ['', ['value' => 'Roll&Rock', 'style' => 'accent'], '', '', '', '', ''];
        $labaRows[] = ['', ['value' => 'Laporan Laba Rugi', 'style' => 'title'], '', '', '', '', ''];
        $labaRows[] = ['', ['value' => $periodLong, 'style' => 'subtitle'], '', '', '', '', ''];
        $labaRows[] = ['', '', '', '', '', '', ''];
        $labaRows[] = ['', ['value' => 'Revenue', 'style' => 'section'], '', '', '', '', ''];
        $labaRows[] = ['', '', ['value' => 'Pendapatan Usaha', 'style' => 'text'], '', '', ['value' => $grossOmzet, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Pendapatan Lain-Lain', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', ['value' => 'Total Revenue', 'style' => 'total_label'], '', '', '', ['value' => 'SUM(F6:F7)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', ['value' => 'Cost of Sales', 'style' => 'section'], '', '', '', '', ''];
        $labaRows[] = ['', '', ['value' => 'COGS', 'style' => 'text'], '', '', ['value' => $cogs, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', ['value' => 'Total Cost of Sales', 'style' => 'total_label'], '', '', '', ['value' => 'F10', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', ['value' => 'Total Gross Profit', 'style' => 'total_label'], '', '', '', ['value' => 'F8-F11', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', ['value' => 'Operating Cost', 'style' => 'section'], '', '', '', '', ''];
        $labaRows[] = ['', '', '', ['value' => 'Gaji', 'style' => 'text'], '', ['value' => $salary, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'THR', 'style' => 'text'], '', ['value' => $thr, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Total Cost of Salary', 'style' => 'total_label'], '', '', ['value' => 'SUM(F14:F15)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Iklan & Promosi', 'style' => 'text'], '', ['value' => $marketingAds, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Komisi & Fee', 'style' => 'text'], '', ['value' => $totalFee, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Marketing Lainnya', 'style' => 'text'], '', ['value' => $marketingOther, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Total Cost of Marketing', 'style' => 'total_label'], '', '', ['value' => 'SUM(F17:F19)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Biaya Sewa - Bangunan', 'style' => 'text'], '', ['value' => $rentBuilding, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Service Charge', 'style' => 'text'], '', ['value' => $serviceCharge, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Total Cost of Rent', 'style' => 'total_label'], '', '', ['value' => 'SUM(F21:F22)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Keamanan & Kebersihan', 'style' => 'text'], '', ['value' => $cleaningSecurity, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Komunikasi', 'style' => 'text'], '', ['value' => $communication, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Pantry', 'style' => 'text'], '', ['value' => $pantry, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Utilities', 'style' => 'text'], '', ['value' => $utilities, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Internet', 'style' => 'text'], '', ['value' => $internet, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Transportasi', 'style' => 'text'], '', ['value' => $transport, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Total Cost of Utilities', 'style' => 'total_label'], '', '', ['value' => 'SUM(F24:F29)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Perbaikan & Pemeliharaan', 'style' => 'text'], '', ['value' => $repairMaintenance, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Asuransi', 'style' => 'text'], '', ['value' => $insurance, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Alat Tulis Kantor', 'style' => 'text'], '', ['value' => $stationery, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Administrasi', 'style' => 'text'], '', ['value' => $administration, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Biaya Software', 'style' => 'text'], '', ['value' => $software, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Perlengkapan Kantor', 'style' => 'text'], '', ['value' => $officeSupplies, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Fotocopy & Cetakan', 'style' => 'text'], '', ['value' => $printCopy, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Management Fee', 'style' => 'text'], '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', '', ['value' => 'Beban Operasional Lainnya', 'style' => 'text'], '', ['value' => $otherOperating, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Total Other Operating Cost', 'style' => 'total_label'], '', '', ['value' => 'SUM(F31:F39)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', ['value' => 'Total Biaya Operasional', 'style' => 'total_label'], '', '', '', ['value' => '=-(F16+F20+F23+F30+F40)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', ['value' => 'Total Operating Income (EBITDA)', 'style' => 'total_label'], '', '', '', ['value' => '=SUM(F12,F41)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Biaya Depresiasi', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Biaya Amortisasi', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', ['value' => 'Total Income Before Interest & Tax (EBIT)', 'style' => 'total_label'], '', '', '', ['value' => '=SUM(F42:F43)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Pendapatan Bunga - Bank', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Pendapatan Lain-Lain', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Pajak Bunga', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Beban Bunga', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Beban Administrasi Bank', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Beban Lain-Lain', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', ['value' => 'Total Income Before Tax (EBT)', 'style' => 'total_label'], '', '', '', ['value' => '=SUM(F44:F49)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Beban Pajak', 'style' => 'text'], '', '', ['value' => $taxExpenseCategory + $pb1, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', ['value' => 'Total Net Income (EAT)', 'style' => 'total_label'], '', '', '', ['value' => '=SUM(F50:F51)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $labaRows[] = ['', '', ['value' => 'Add-back biaya penyusutan', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $labaRows[] = ['', ['value' => 'Net Income', 'style' => 'total_label'], '', '', '', ['value' => '=SUM(F52:F53)', 'type' => 'formula', 'style' => 'total_currency'], ''];

        $neracaRows = [];
        $neracaRows[] = ['', ['value' => 'Roll&Rock', 'style' => 'accent'], '', '', '', '', '', ''];
        $neracaRows[] = ['', ['value' => 'Laporan Posisi Keuangan', 'style' => 'title'], '', '', '', '', '', ''];
        $neracaRows[] = ['', ['value' => $periodLong, 'style' => 'subtitle'], '', '', '', '', '', ''];
        $neracaRows[] = ['', '', '', '', '', '', '', ''];
        $neracaRows[] = ['', ['value' => 'Status Neraca', 'style' => 'subtitle'], '', '', '', '', ['value' => '=IF(G27=G42,"Balance","Not Balance")', 'type' => 'formula', 'style' => 'text'], ''];
        $neracaRows[] = ['', ['value' => 'Asset', 'style' => 'section'], '', '', '', '', '', ''];
        $neracaRows[] = ['', ['value' => 'Current Assets', 'style' => 'subtitle'], '', '', '', '', '', ''];
        $neracaRows[] = ['', '', '', ['value' => 'Kas', 'style' => 'text'], '', '', ['value' => $cashBalance, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', '', '', ['value' => 'Bank', 'style' => 'text'], '', '', ['value' => $bankBalance, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', '', '', ['value' => 'Piutang Usaha', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', '', ['value' => 'Total Cash and Equivalent', 'style' => 'total_label'], '', '', '', ['value' => '=SUM(G8:G10)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', '', ['value' => 'Persediaan', 'style' => 'text'], '', '', '', ['value' => $currentInventory, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', '', ['value' => 'Biaya Dibayar Di Muka', 'style' => 'text'], '', '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', '', ['value' => 'Pendapatan yang Belum Diterima', 'style' => 'text'], '', '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Current Assets', 'style' => 'total_label'], '', '', '', '', ['value' => '=SUM(G11:G14)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', ['value' => 'Non Current Assets', 'style' => 'subtitle'], '', '', '', '', '', ''];
        $neracaRows[] = ['', '', '', ['value' => 'Aset Tetap', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', '', '', ['value' => 'Akumulasi Depresiasi', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Net Fixed Assets', 'style' => 'total_label'], '', '', '', '', ['value' => '=SUM(G17:G18)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', ['value' => 'Other Assets', 'style' => 'subtitle'], '', '', '', '', '', ''];
        $neracaRows[] = ['', '', '', ['value' => 'Investasi', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', '', '', ['value' => 'Aset Lainnya', 'style' => 'text'], '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Other Assets', 'style' => 'total_label'], '', '', '', '', ['value' => '=SUM(G21:G22)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Assets', 'style' => 'total_label'], '', '', '', '', ['value' => '=G15+G19+G23', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', ['value' => 'Liabilities', 'style' => 'section'], '', '', '', '', '', ''];
        $neracaRows[] = ['', ['value' => 'Current Liabilities', 'style' => 'subtitle'], '', '', '', '', '', ''];
        $neracaRows[] = ['', '', ['value' => 'Utang Jangka Pendek', 'style' => 'text'], '', '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Current Liabilities', 'style' => 'total_label'], '', '', '', '', ['value' => '=SUM(G27)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', ['value' => 'Long-term Liabilities', 'style' => 'subtitle'], '', '', '', '', '', ''];
        $neracaRows[] = ['', '', ['value' => 'Utang Jangka Panjang', 'style' => 'text'], '', '', '', ['value' => 0, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Long-Term Liabilities', 'style' => 'total_label'], '', '', '', '', ['value' => '=G30', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Liabilities', 'style' => 'total_label'], '', '', '', '', ['value' => '=G28+G31', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', ['value' => 'Equity', 'style' => 'section'], '', '', '', '', '', ''];
        $neracaRows[] = ['', '', ['value' => 'Modal Saham', 'style' => 'text'], '', '', '', ['value' => $shareCapital, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', '', ['value' => 'Saldo Laba (Rugi)', 'style' => 'text'], '', '', '', ['value' => $retainedEarnings, 'type' => 'number', 'style' => 'currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Equity', 'style' => 'total_label'], '', '', '', '', ['value' => '=SUM(G35:G36)', 'type' => 'formula', 'style' => 'total_currency'], ''];
        $neracaRows[] = ['', ['value' => 'Total Liabilities and Equity', 'style' => 'total_label'], '', '', '', '', ['value' => '=SUM(G32,G37)', 'type' => 'formula', 'style' => 'total_currency'], ''];

        $noteRows2 = [
            ['', ['value' => 'CALK 1', 'style' => 'title'], '', '', '', ''],
            ['', ['value' => 'Informasi umum penerbit dapat dilengkapi manual bila diperlukan untuk pengiriman ke Bizhare.', 'style' => 'text'], '', '', '', ''],
        ];
        $noteRows3 = [
            ['', ['value' => 'CALK 2', 'style' => 'title'], '', '', '', ''],
            ['', ['value' => 'Lampiran tambahan dapat disesuaikan dengan kebutuhan laporan keuangan periodik.', 'style' => 'text'], '', '', '', ''],
        ];
        $noteRows4 = [
            ['', ['value' => 'CALK 3', 'style' => 'title'], '', '', '', ''],
            ['', ['value' => 'Ringkasan akun kas, persediaan, dan aset dapat ditambahkan manual jika dibutuhkan.', 'style' => 'text'], '', '', '', ''],
        ];

        $downloadFilename = 'Laporan_Bizhare_' . $outletId . '_' . $date . '_' . $mode . '.xlsx';
        $storedName = 'bizhare_' . intval($outletId) . '_' . $date . '_' . $mode . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
        $storedPath = ss_generated_files_dir() . '/' . $storedName;
        ss_xlsx_write_workbook($storedPath, [
            ['title' => 'Summary', 'rows' => $summaryRows, 'cols' => [4, 26, 26, 4]],
            ['title' => 'Laporan Laba Rugi', 'rows' => $labaRows, 'cols' => [4, 22, 24, 28, 8, 18, 8], 'merges' => ['B1:G1', 'B2:G2']],
            ['title' => 'Laporan Posisi Keuangan', 'rows' => $neracaRows, 'cols' => [4, 24, 26, 24, 8, 10, 18, 8], 'merges' => ['B1:H1', 'B2:H2']],
            ['title' => 'Laporan Arus Kas', 'rows' => $cashRows, 'cols' => [4, 34, 18, 8, 8], 'merges' => ['B1:E1', 'B2:E2']],
            ['title' => 'CALK 1', 'rows' => $noteRows2, 'cols' => [4, 18, 90, 4, 4, 4], 'merges' => ['B1:F1']],
            ['title' => 'CALK 2', 'rows' => $noteRows3, 'cols' => [4, 18, 90, 4, 4, 4], 'merges' => ['B1:F1']],
            ['title' => 'CALK 3', 'rows' => $noteRows4, 'cols' => [4, 18, 90, 4, 4, 4], 'merges' => ['B1:F1']],
        ]);
        ss_log_generated_file($db, $user, 'bizhare_report_download', $downloadFilename, $storedPath, ['outlet' => $outletId, 'date' => $date, 'mode' => $mode], $outletId);
        $db->close();
        ss_stream_file($storedPath, $downloadFilename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } else if($f == 'getSummaryData') {
        $expenseList = [];
        $feeList = [];
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $mode = ss_report_mode_from_request();
        $report = new Report($db);
        $result = $report->getSummaryData($outletId, $date, 'INCOME', $mode);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $result = $report->getSummaryData($outletId, $date, 'EXPENSE', $mode);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                if($row["is_fee"] == 0) {
                    array_push($expenseList, $row);
                } else {
                    array_push($feeList, $row);
                }

            }
        }
        $salesChannels = [];
        $channelResult = $report->getSummarySalesChannels($outletId, $date, $mode);
        if ($channelResult && $channelResult->num_rows > 0) {
            while ($row = $channelResult->fetch_assoc()) {
                $salesChannels[] = $row;
            }
        }
        $json = new stdClass();
        $json->income = $list;
        $json->expense = $expenseList;
        $json->fee = $feeList;
        $json->sales_channels = $salesChannels;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    }  else if($f == 'getFirstInvestment') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $date2 = proses_input('get', 'date');
        $report = new Report($db);
        $result = $report->getFirstInvestment($outletId, $date);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);

            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    }  else if($f == 'getFirstInvestment2') {
        $outletId = proses_input('get', 'outlet');
        $date = proses_input('get', 'date');
        $date2 = proses_input('get', 'date2');
        $report = new Report($db);
        $result = $report->getFirstInvestment2($outletId, $date, $date2);
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                array_push($list, $row);

            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getDashboardDaily') {
        $list = array();
        $date = proses_input('get', 'date');
        $access = proses_input('get', 'access');
        $report = new Report($db);
        $result = $report->getDailyIncome($date, $access);
        $total = 0;
        $index = 0;
        if ($result->num_rows > 0) {
            while($row = $result->fetch_assoc()) {
                if (!isset($list[$row["outlet_id"]])) {
                    if($index > 0) {
                        $totalRow = array();
                        $totalRow["payment_name"] = "TOTAL";
                        $totalRow["amount"] = $total;
                        array_push($list[$prevOutlet], $totalRow);

                        $total = 0;
                    }
                    $list[$row["outlet_id"]] = Array();
                }
                array_push($list[$row["outlet_id"]],$row);
                $prevOutlet = $row["outlet_id"];
                if($row["type"] == "INCOME") {
                    $total += $row["amount"];
                } else {
                    $total -= $row["amount"];
                }
                $index++;
            }
            $totalRow = array();
            $totalRow["payment_name"] = "TOTAL";
            if($row["type"] == "INCOME") {
                $total += $row["amount"];
            } else {
                $total -= $row["amount"];
            }
            $totalRow["amount"] = $total;
            array_push($list[$prevOutlet], $totalRow);
        }
        $json = new stdClass();
        $json->daily = $list;
        echo json_encode($json,JSON_NUMERIC_CHECK);
    } else if($f == 'getBonusScheme') {
        $report = new Report($db);
        $result = $report->getBonusScheme($outletId);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if($f == 'getDashboardWeekly') {
        $beginDate = proses_input('get', 'beginDate');
        $endDate = proses_input('get', 'endDate');
        $access = proses_input('get', 'access');
        $report = new Report($db);
        $result = $report->getWeeklyIncome($beginDate, $endDate, $access);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    } else if($f == 'getSalesDashboard') {
        $dateStart = proses_input('get', 'dateStart');
        $dateEnd = proses_input('get', 'dateEnd');
        $access = proses_input('get', 'access');

        if (empty($dateStart) || empty($dateEnd)) {
            http_response_code(400);
            echo json_encode(['success' => 0, 'error' => 'MISSING_DATE'], JSON_NUMERIC_CHECK);
            $db->close();
            exit;
        }

        $report = new Report($db);
        $rows = [];
        $tot = ['gross_omzet' => 0.0, 'pb1' => 0.0, 'service_charge' => 0.0, 'fee' => 0.0, 'nett_omzet' => 0.0];

        // If dateEnd is in the future, clamp to today so totals/delta are not diluted by future dates.
        $effectiveEnd = $dateEnd;
        try {
            $todayObj = new DateTime(date('Y-m-d'));
            $endObj = new DateTime($dateEnd);
            if ($endObj > $todayObj) {
                $effectiveEnd = $todayObj->format('Y-m-d');
            }
        } catch (Exception $e) {
            $effectiveEnd = $dateEnd;
        }

        $res = $report->getSalesDashboardRange($dateStart, $effectiveEnd, $access);
        if ($res && $res->num_rows > 0) {
            while ($r = $res->fetch_assoc()) {
                $gross = floatval($r['gross_omzet'] ?? 0);
                $pb1 = floatval($r['pb1'] ?? 0);
                $sc = floatval($r['service_charge'] ?? 0);
                $fee = floatval($r['fee'] ?? 0);
                $nett = $gross - $pb1 - $sc - $fee;
                $rows[] = [
                    'cash_date' => $r['cash_date'],
                    'gross_omzet' => $gross,
                    'pb1' => $pb1,
                    'service_charge' => $sc,
                    'fee' => $fee,
                    'nett_omzet' => $nett,
                ];
                $tot['gross_omzet'] += $gross;
                $tot['pb1'] += $pb1;
                $tot['service_charge'] += $sc;
                $tot['fee'] += $fee;
                $tot['nett_omzet'] += $nett;
            }
        }

        // Compare to last month with the same date range (shift -1 month)
        $prevTot = ['gross_omzet' => 0.0, 'pb1' => 0.0, 'service_charge' => 0.0, 'fee' => 0.0, 'nett_omzet' => 0.0];
        try {
            $dtStart = new DateTime($dateStart);
            $dtEnd = new DateTime($effectiveEnd);
            $prevStart = (clone $dtStart)->modify('-1 month')->format('Y-m-d');
            $prevEnd = (clone $dtEnd)->modify('-1 month')->format('Y-m-d');
            $prevRes = $report->getSalesDashboardRange($prevStart, $prevEnd, $access);
            if ($prevRes && $prevRes->num_rows > 0) {
                while ($r = $prevRes->fetch_assoc()) {
                    $gross = floatval($r['gross_omzet'] ?? 0);
                    $pb1 = floatval($r['pb1'] ?? 0);
                    $sc = floatval($r['service_charge'] ?? 0);
                    $fee = floatval($r['fee'] ?? 0);
                    $nett = $gross - $pb1 - $sc - $fee;
                    $prevTot['gross_omzet'] += $gross;
                    $prevTot['pb1'] += $pb1;
                    $prevTot['service_charge'] += $sc;
                    $prevTot['fee'] += $fee;
                    $prevTot['nett_omzet'] += $nett;
                }
            }
        } catch (Exception $e) {
            // keep prevTot as zeros
        }

        // Projection: estimate full-month gross & nett based on month-to-date avg (month of dateEnd)
        $projection = [
            'month_start' => null,
            'month_end' => null,
            'days_elapsed' => 0,
            'days_in_month' => 0,
            'gross_so_far' => 0.0,
            'nett_so_far' => 0.0,
            'gross_projection' => 0.0,
            'nett_projection' => 0.0,
        ];
        try {
            // For projection always use "today" as the last day when filter end is in the future.
            // This prevents projection from using future dates (e.g. filter until end-of-month).
            $today = new DateTime(date('Y-m-d'));
            $dtEnd = new DateTime($effectiveEnd);
            if ($dtEnd > $today) $dtEnd = $today;
            $monthStartObj = new DateTime($dtEnd->format('Y-m-01'));
            $monthEndObj = (clone $monthStartObj)->modify('last day of this month');
            $daysInMonth = intval($monthEndObj->format('j'));
            $daysElapsed = intval($monthStartObj->diff($dtEnd)->days) + 1; // inclusive
            if ($daysElapsed < 1) $daysElapsed = 1;
            if ($daysElapsed > $daysInMonth) $daysElapsed = $daysInMonth;

            $monthStart = $monthStartObj->format('Y-m-d');
            $monthEnd = $monthEndObj->format('Y-m-d');
            $mtdRes = $report->getSalesDashboardRange($monthStart, $dtEnd->format('Y-m-d'), $access);
            $grossSoFar = 0.0;
            $nettSoFar = 0.0;
            if ($mtdRes && $mtdRes->num_rows > 0) {
                while ($r = $mtdRes->fetch_assoc()) {
                    $gross = floatval($r['gross_omzet'] ?? 0);
                    $pb1 = floatval($r['pb1'] ?? 0);
                    $sc = floatval($r['service_charge'] ?? 0);
                    $fee = floatval($r['fee'] ?? 0);
                    $nett = $gross - $pb1 - $sc - $fee;
                    $grossSoFar += $gross;
                    $nettSoFar += $nett;
                }
            }
            $grossProj = ($grossSoFar / $daysElapsed) * $daysInMonth;
            $nettProj = ($nettSoFar / $daysElapsed) * $daysInMonth;

            $projection = [
                'month_start' => $monthStart,
                'month_end' => $monthEnd,
                'days_elapsed' => $daysElapsed,
                'days_in_month' => $daysInMonth,
                'gross_so_far' => $grossSoFar,
                'nett_so_far' => $nettSoFar,
                'gross_projection' => $grossProj,
                'nett_projection' => $nettProj,
            ];
        } catch (Exception $e) {
            // keep defaults
        }

        echo json_encode([
            'success' => 1,
            'records' => $rows,
            'totals' => $tot,
            'prev_totals' => $prevTot,
            'projection' => $projection,
            'effective_end' => $effectiveEnd
        ], JSON_NUMERIC_CHECK);
    } else if($f == 'getSalesDashboardTrends') {
        $anchorDate = proses_input('get', 'anchorDate'); // YYYY-MM-DD (use month of this date)
        $selectedMonth = proses_input('get', 'month');   // optional YYYY-MM
        $access = proses_input('get', 'access');

        if (empty($anchorDate)) {
            http_response_code(400);
            echo json_encode(['success' => 0, 'error' => 'MISSING_ANCHOR_DATE'], JSON_NUMERIC_CHECK);
            $db->close();
            exit;
        }

        $report = new Report($db);
        $monthly = [];
        $weekly = [];

        try {
            $anchor = new DateTime($anchorDate);
            $anchorMonthStart = new DateTime($anchor->format('Y-m-01'));
            $monthlyStartObj = (clone $anchorMonthStart)->modify('-11 months');
            $monthlyEndObj = (clone $anchorMonthStart)->modify('last day of this month');
            $monthlyStart = $monthlyStartObj->format('Y-m-d');
            $monthlyEnd = $monthlyEndObj->format('Y-m-d');

            $mRes = $report->getSalesDashboardMonthlyRange($monthlyStart, $monthlyEnd, $access);
            if ($mRes && $mRes->num_rows > 0) {
                while ($r = $mRes->fetch_assoc()) {
                    $gross = floatval($r['gross_omzet'] ?? 0);
                    $pb1 = floatval($r['pb1'] ?? 0);
                    $sc = floatval($r['service_charge'] ?? 0);
                    $fee = floatval($r['fee'] ?? 0);
                    $nett = $gross - $pb1 - $sc - $fee;
                    $monthly[] = [
                        'ym' => $r['ym'],
                        'gross_omzet' => $gross,
                        'pb1' => $pb1,
                        'service_charge' => $sc,
                        'fee' => $fee,
                        'nett_omzet' => $nett,
                    ];
                }
            }

            $monthStr = $selectedMonth;
            if (empty($monthStr)) $monthStr = $anchorMonthStart->format('Y-m');
            $monthStartObj = new DateTime($monthStr . '-01');
            $monthEndObj = (clone $monthStartObj)->modify('last day of this month');
            $wRes = $report->getSalesDashboardWeeklyRange($monthStartObj->format('Y-m-d'), $monthEndObj->format('Y-m-d'), $access);
            if ($wRes && $wRes->num_rows > 0) {
                while ($r = $wRes->fetch_assoc()) {
                    $gross = floatval($r['gross_omzet'] ?? 0);
                    $pb1 = floatval($r['pb1'] ?? 0);
                    $sc = floatval($r['service_charge'] ?? 0);
                    $fee = floatval($r['fee'] ?? 0);
                    $nett = $gross - $pb1 - $sc - $fee;
                    $weekly[] = [
                        'yw' => $r['yw'],
                        'min_date' => $r['min_date'],
                        'max_date' => $r['max_date'],
                        'gross_omzet' => $gross,
                        'pb1' => $pb1,
                        'service_charge' => $sc,
                        'fee' => $fee,
                        'nett_omzet' => $nett,
                    ];
                }
            }

            echo json_encode([
                'success' => 1,
                'monthly' => $monthly,
                'weekly' => $weekly,
                'month' => $monthStr,
                'monthly_range' => ['start' => $monthlyStart, 'end' => $monthlyEnd]
            ], JSON_NUMERIC_CHECK);
        } catch (Exception $e) {
            echo json_encode(['success' => 0, 'error' => 'INVALID_DATE', 'message' => $e->getMessage()], JSON_NUMERIC_CHECK);
        }
    } else if($f == 'getSalesDashboardAnalysis') {
        $dateStart = proses_input('get', 'dateStart');
        $dateEnd = proses_input('get', 'dateEnd');
        $access = proses_input('get', 'access');
        $targetPct = floatval(proses_input('get', 'targetPct'));

        if (empty($dateStart) || empty($dateEnd)) {
            http_response_code(400);
            echo json_encode(['success' => 0, 'error' => 'MISSING_DATE'], JSON_NUMERIC_CHECK);
            $db->close();
            exit;
        }

        if ($targetPct <= 0) $targetPct = 30;
        if ($targetPct > 100) $targetPct = 100;

        $report = new Report($db);
        $summary = [
            'gross_omzet' => 0.0,
            'pb1' => 0.0,
            'service_charge' => 0.0,
            'fee' => 0.0,
            'nett_omzet' => 0.0,
            'bahan_baku_total' => 0.0,
            'bahan_baku_pct' => 0.0,
            'target_pct' => $targetPct,
            'required_nett_omzet' => 0.0,
            'revenue_gap' => 0.0
        ];

        $totalsRes = $report->getSalesDashboardRange($dateStart, $dateEnd, $access);
        if ($totalsRes && $totalsRes->num_rows > 0) {
            while ($r = $totalsRes->fetch_assoc()) {
                $gross = floatval($r['gross_omzet'] ?? 0);
                $pb1 = floatval($r['pb1'] ?? 0);
                $sc = floatval($r['service_charge'] ?? 0);
                $fee = floatval($r['fee'] ?? 0);
                $summary['gross_omzet'] += $gross;
                $summary['pb1'] += $pb1;
                $summary['service_charge'] += $sc;
                $summary['fee'] += $fee;
                $summary['nett_omzet'] += ($gross - $pb1 - $sc - $fee);
            }
        }

        $summary['bahan_baku_total'] = ss_dash_get_bahan_baku_total($db, $dateStart, $dateEnd, $access);
        $summary['bahan_baku_pct'] = $summary['nett_omzet'] > 0
            ? (($summary['bahan_baku_total'] / $summary['nett_omzet']) * 100)
            : 0;
        $summary['required_nett_omzet'] = ($targetPct > 0)
            ? ($summary['bahan_baku_total'] / ($targetPct / 100))
            : 0;
        $summary['revenue_gap'] = max(0, $summary['required_nett_omzet'] - $summary['nett_omzet']);

        $connFe = $database->getFranchiseeConnection();
        $soldItems = ss_dash_fetch_sales_items($db, $connFe, $dateStart, $dateEnd, $access);
        $topItems = array_slice($soldItems, 0, 15);

        $recommendations = [];
        foreach ($soldItems as $item) {
            $basePrice = floatval($item['base_price'] ?? 0);
            $currentPrice = floatval($item['current_price'] ?? 0);
            $qtySold = floatval($item['qty_sold'] ?? 0);
            if ($basePrice <= 0 || $currentPrice <= 0 || $qtySold <= 0) {
                continue;
            }

            $targetPriceRaw = $basePrice / ($targetPct / 100);
            $suggestedPrice = ceil($targetPriceRaw / 500) * 500;
            if ($suggestedPrice <= $currentPrice) {
                continue;
            }

            $recommendations[] = [
                'menu_item_id' => $item['menu_item_id'],
                'menu_name' => $item['menu_name'],
                'qty_sold' => $qtySold,
                'current_price' => $currentPrice,
                'base_price' => $basePrice,
                'current_food_cost_pct' => floatval($item['food_cost_pct'] ?? 0),
                'suggested_price' => $suggestedPrice,
                'price_increase' => ($suggestedPrice - $currentPrice),
                'potential_uplift' => (($suggestedPrice - $currentPrice) * $qtySold),
            ];
        }

        usort($recommendations, function($a, $b) {
            $cmp = floatval($b['potential_uplift']) <=> floatval($a['potential_uplift']);
            if ($cmp !== 0) return $cmp;
            return floatval($b['qty_sold']) <=> floatval($a['qty_sold']);
        });

        $cumulative = 0.0;
        foreach ($recommendations as &$recommendation) {
            $recommendation['is_priority'] = 0;
            if ($summary['revenue_gap'] > 0 && $cumulative < $summary['revenue_gap']) {
                $recommendation['is_priority'] = 1;
                $cumulative += floatval($recommendation['potential_uplift'] ?? 0);
            }
        }
        unset($recommendation);

        echo json_encode([
            'success' => 1,
            'summary' => $summary,
            'top_items' => $topItems,
            'all_items' => $soldItems,
            'recommendations' => $recommendations,
        ], JSON_NUMERIC_CHECK);
    } else if($f == 'getExpenseAlerts') {
        $month = trim((string)proses_input('get', 'month'));
        $access = trim((string)proses_input('get', 'access'));
        if ($month === '') {
            http_response_code(400);
            echo json_encode(['success' => 0, 'error' => 'MISSING_MONTH'], JSON_NUMERIC_CHECK);
            $db->close();
            exit;
        }
        $report = new Report($db);
        $result = $report->getExpenseAlertAnalysis($month, $access === '' ? 'all' : $access);
        echo json_encode($result, JSON_NUMERIC_CHECK);
    } else if($f == 'getBcaStatementCloseStatus') {
        $outletId = intval(proses_input('get', 'outlet'));
        $period = trim((string)proses_input('get', 'period'));
        $report = new Report($db);
        echo json_encode($report->getBcaStatementCloseStatus($outletId, $period), JSON_NUMERIC_CHECK);
    } else if($f == 'setBcaStatementCloseStatus') {
        if (!ss_can_close_bca_statement_session()) {
            http_response_code(403);
            echo json_encode(['success' => 0, 'message' => 'Hanya Super Admin / FinanceOps yang dapat menutup periode mutasi BCA.'], JSON_NUMERIC_CHECK);
            exit;
        }
        $request = json_decode(file_get_contents('php://input'));
        $outletId = intval($request->outlet ?? 0);
        $period = trim((string)($request->period ?? ''));
        $closed = intval($request->closed ?? 0) === 1 ? 1 : 0;
        $report = new Report($db);
        echo json_encode($report->setBcaStatementCloseStatus($outletId, $period, $closed, $_SESSION['login']['username'] ?? $_SESSION['login']['name'] ?? ''), JSON_NUMERIC_CHECK);
    } else if($f == 'getRecap') {
        $cashDate = proses_input('get', 'cashDate');
        $outletId = proses_input('get', 'outletId');
        $paymentId = proses_input('get', 'paymentId');
        $report = new Report($db);
        $result = $report->getRecap($outletId, $cashDate, $paymentId);
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                array_push($list, $row);
            }
        }
        $json = new stdClass();
        $json->records = $list;
        echo json_encode($json, JSON_NUMERIC_CHECK);
    }
    $db->close();
}
