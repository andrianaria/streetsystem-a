<?php
include_once('inc.func.php');
include_once 'object/database.php';

header('Content-Type: application/json; charset=UTF-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

function reconciliation_response($status, $payload)
{
    http_response_code($status);
    echo json_encode($payload, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);
    exit;
}

function reconciliation_normalize($value)
{
    $value = strtoupper(trim((string)$value));
    return trim(preg_replace('/\s+/', ' ', $value));
}

function reconciliation_system_platform($paymentName, $categoryName = '')
{
    $value = reconciliation_normalize($paymentName . ' ' . $categoryName);
    if (strpos($value, 'GRAB') !== false) return 'grab';
    if (strpos($value, 'GO-FOOD') !== false || strpos($value, 'GO FOOD') !== false || strpos($value, 'GOFOOD') !== false || strpos($value, 'GO-RESTO') !== false || strpos($value, 'DIGIRESTO') !== false) return 'gofood';
    if (strpos($value, 'SHOPEE') !== false) return 'shopee';
    if (strpos($value, 'UFOOD') !== false || strpos($value, 'U-FOOD') !== false) return 'ufood';
    if (strpos($value, 'TIKTOK') !== false || strpos($value, 'TIK TOK') !== false) return 'tiktok';
    if (strpos($value, 'JITOO') !== false) return 'jitoo';
    if (strpos($value, 'BIRTHDAY') !== false) return 'birthday';
    if (strpos($value, 'QPON') !== false) return 'qpon';
    if (strpos($value, 'QRIS') !== false || strpos($value, 'QR CODE') !== false || strpos($value, 'DEBIT') !== false || strpos($value, 'CREDIT CARD') !== false || strpos($value, 'KARTU KREDIT') !== false) return 'bank_merchant';
    return null;
}

function reconciliation_bank_platform($description)
{
    $value = reconciliation_normalize($description);
    // KTSS refunds from Roll&Rock are TikTok settlements.
    if (strpos($value, 'REFUND') !== false
        && strpos($value, 'KTSS') !== false
        && strpos($value, 'ROLLROCK') !== false) return 'tiktok';
    if (strpos($value, 'VISIONET INTERNASI') !== false) return 'grab';
    if (strpos($value, 'DOMPET ANAK BANGSA') !== false) return 'gofood';
    if (strpos($value, 'AIRPAY') !== false) return 'shopee';
    if (strpos($value, 'UFOOD') !== false || strpos($value, 'U-FOOD') !== false) return 'ufood';
    if (strpos($value, 'TIKTOK') !== false || strpos($value, 'TIK TOK') !== false) return 'tiktok';
    if (strpos($value, 'ATURKULINER') !== false || strpos($value, 'ATUR KULINER') !== false || strpos($value, 'SINAR DIGITAL') !== false) return 'jitoo';
    if (strpos($value, 'BIRTHDAY') !== false) return 'birthday';
    if (strpos($value, 'ROLLROCK') !== false) return null;
    if (strpos($value, 'QPON INDONESIA') !== false || strpos($value, 'QPON') !== false) return 'qpon';
    if (strpos($value, 'MERCHANT') !== false || strpos($value, 'KR OTOMATIS') !== false || strpos($value, 'KARTU KREDIT') !== false || strpos($value, 'CREDIT CARD') !== false) return 'bank_merchant';
    return 'other';
}

function reconciliation_ensure_cash_deposit_column($db)
{
    $columnResult = $db->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE 'is_cash_deposit'");
    if (!$columnResult || $columnResult->num_rows === 0) {
        $db->query("ALTER TABLE bca_bank_transaction_import ADD COLUMN is_cash_deposit TINYINT(1) NOT NULL DEFAULT 0 AFTER is_so_fhr");
    }
}

function reconciliation_ensure_manual_columns($db)
{
    $columns = [
        'manual_reconciled' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled TINYINT(1) NOT NULL DEFAULT 0 AFTER reconciliation_status",
        'manual_reconciled_by' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_by VARCHAR(100) DEFAULT NULL AFTER manual_reconciled",
        'manual_reconciled_at' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_at DATETIME DEFAULT NULL AFTER manual_reconciled_by",
        'manual_reconciled_note' => "ALTER TABLE bca_bank_transaction_import ADD COLUMN manual_reconciled_note VARCHAR(255) DEFAULT NULL AFTER manual_reconciled_at",
    ];
    foreach ($columns as $column => $alterSql) {
        $columnResult = $db->query("SHOW COLUMNS FROM bca_bank_transaction_import LIKE '$column'");
        if (!$columnResult || $columnResult->num_rows === 0) {
            $db->query($alterSql);
        }
    }
}

function reconciliation_existing_cash_id($note)
{
    if (preg_match('/BANK_REVENUE_CASH_ID:(\d+)/', (string)$note, $match)) {
        return (int)$match[1];
    }
    return 0;
}

function reconciliation_payment_id($db)
{
    $result = $db->query("SELECT payment_id FROM payment WHERE UPPER(payment_name) LIKE '%TRANSFER%' ORDER BY payment_id ASC LIMIT 1");
    if ($result && $result->num_rows > 0) {
        return (int)$result->fetch_assoc()['payment_id'];
    }
    return 1;
}

function reconciliation_investment_category_id($db)
{
    $result = $db->query("SELECT category_id FROM category WHERE UPPER(TRIM(category_name)) = 'INVESTMENT' AND type = 'INCOME' LIMIT 1");
    if ($result && $result->num_rows > 0) {
        return (int)$result->fetch_assoc()['category_id'];
    }
    return 0;
}

function reconciliation_mark_cashflow_from_bank($db, $bankRow, $payload, $outletId)
{
    $action = trim((string)($payload['action'] ?? ''));
    $user = trim((string)($payload['user'] ?? get_session_value('user', 'id')));
    if ($user === '') $user = 'system';

    $amount = abs((float)($bankRow['amount'] ?? 0));
    $cashDate = (string)($bankRow['transaction_date'] ?? '');
    $description = trim((string)($bankRow['description'] ?? ''));
    $paymentId = reconciliation_payment_id($db);
    $categoryId = 0;
    $cashAmount = $amount;
    $refNo = $description;
    $remarksPrefix = '';
    $noteLabel = '';

    if ($action === 'topup_investment') {
        $categoryId = reconciliation_investment_category_id($db);
        $cashAmount = $amount;
        $remarksPrefix = 'Topup investment dari mutasi bank';
        $noteLabel = 'TOPUP_INVESTMENT';
    } elseif ($action === 'refund_negative_expense') {
        $categoryId = (int)($payload['category_id'] ?? 0);
        if ($categoryId <= 0) {
            reconciliation_response(400, ['success' => 0, 'error' => 'INVALID_CATEGORY', 'message' => 'Kategori refund wajib dipilih.']);
        }
        $categoryStatement = $db->prepare("SELECT category_id FROM category WHERE category_id = ? AND type = 'EXPENSE' LIMIT 1");
        $categoryStatement->bind_param('i', $categoryId);
        $categoryStatement->execute();
        $categoryRow = $categoryStatement->get_result()->fetch_assoc();
        $categoryStatement->close();
        if (!$categoryRow) {
            reconciliation_response(400, ['success' => 0, 'error' => 'INVALID_CATEGORY', 'message' => 'Kategori refund harus kategori expense.']);
        }
        $cashAmount = -1 * $amount;
        $refNo = 'REFUND - ' . $description;
        $remarksPrefix = 'Refund dari mutasi bank';
        $noteLabel = 'REFUND_NEGATIVE_EXPENSE';
    } else {
        reconciliation_response(400, ['success' => 0, 'error' => 'INVALID_ACTION', 'message' => 'Aksi pendapatan bank tidak valid.']);
    }

    if ($categoryId <= 0 || $amount <= 0 || $cashDate === '') {
        reconciliation_response(400, ['success' => 0, 'error' => 'INVALID_TRANSACTION', 'message' => 'Data transaksi bank tidak lengkap.']);
    }

    $existingCashId = reconciliation_existing_cash_id($bankRow['manual_reconciled_note'] ?? '');
    $refNo = substr($refNo, 0, 100);
    $remarks = substr($remarksPrefix . ' #' . (int)$bankRow['id'], 0, 500);

    if ($existingCashId > 0) {
        $updateStatement = $db->prepare("UPDATE cash_flow_daily
            SET header_id = 0,
                cash_date = ?,
                outlet_id = ?,
                category_id = ?,
                payment_id = ?,
                ref_no = ?,
                sub_amount = 0,
                tax = 0,
                service_charge = 0,
                amount = ?,
                remarks = ?,
                unpaid = 0,
                last_modified_by = ?,
                last_modified_date = NOW()
            WHERE cash_id = ? AND outlet_id = ?");
        $updateStatement->bind_param('siiisdssii', $cashDate, $outletId, $categoryId, $paymentId, $refNo, $cashAmount, $remarks, $user, $existingCashId, $outletId);
        $updateStatement->execute();
        $affected = $updateStatement->affected_rows;
        $updateStatement->close();
        $cashId = $affected >= 0 ? $existingCashId : 0;
    } else {
        $insertStatement = $db->prepare("INSERT INTO cash_flow_daily
            (header_id, cash_date, outlet_id, category_id, payment_id, ref_no, sub_amount, tax, service_charge, amount, remarks, unpaid, created_by, created_date, last_modified_by, last_modified_date)
            VALUES (0, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, 0, ?, NOW(), ?, NOW())");
        $insertStatement->bind_param('siiisdsss', $cashDate, $outletId, $categoryId, $paymentId, $refNo, $cashAmount, $remarks, $user, $user);
        $insertStatement->execute();
        $cashId = (int)$db->insert_id;
        $insertStatement->close();
    }

    if ($cashId <= 0) {
        reconciliation_response(500, ['success' => 0, 'error' => 'SAVE_CASHFLOW_FAILED', 'message' => $db->error ?: 'Gagal membuat cash flow.']);
    }

    $note = $noteLabel . ' BANK_REVENUE_CASH_ID:' . $cashId;
    $transactionId = (int)$bankRow['id'];
    $manualStatement = $db->prepare("UPDATE bca_bank_transaction_import
        SET is_cash_deposit = 1,
            manual_reconciled = 1,
            manual_reconciled_by = ?,
            manual_reconciled_at = NOW(),
            manual_reconciled_note = ?
        WHERE id = ? AND outlet_id = ?");
    $manualStatement->bind_param('ssii', $user, $note, $transactionId, $outletId);
    $manualStatement->execute();
    $manualStatement->close();

    return [
        'success' => 1,
        'id' => $transactionId,
        'cash_id' => $cashId,
        'category_id' => $categoryId,
        'amount' => $cashAmount,
        'action' => $action,
        'message' => $action === 'topup_investment'
            ? 'Topup investment berhasil dibuat di cash flow.'
            : 'Refund berhasil dibuat sebagai expense minus di cash flow.',
    ];
}

function reconciliation_clear_bank_revenue_mark($db, $bankRow, $outletId)
{
    $cashId = reconciliation_existing_cash_id($bankRow['manual_reconciled_note'] ?? '');
    if ($cashId > 0) {
        $deleteStatement = $db->prepare("DELETE FROM cash_flow_daily WHERE cash_id = ? AND outlet_id = ? AND header_id = 0");
        $deleteStatement->bind_param('ii', $cashId, $outletId);
        $deleteStatement->execute();
        $deleteStatement->close();

        $deleteAdjustedStatement = $db->prepare("DELETE FROM cash_flow_daily_adjusted WHERE original_cash_id = ?");
        $deleteAdjustedStatement->bind_param('i', $cashId);
        $deleteAdjustedStatement->execute();
        $deleteAdjustedStatement->close();
    }

    $transactionId = (int)$bankRow['id'];
    $clearStatement = $db->prepare("UPDATE bca_bank_transaction_import
        SET is_cash_deposit = 0,
            manual_reconciled = 0,
            manual_reconciled_by = NULL,
            manual_reconciled_at = NULL,
            manual_reconciled_note = NULL
        WHERE id = ? AND outlet_id = ?");
    $clearStatement->bind_param('ii', $transactionId, $outletId);
    $clearStatement->execute();
    $clearStatement->close();

    return [
        'success' => 1,
        'id' => $transactionId,
        'cash_id' => $cashId,
        'is_cash_deposit' => 0,
        'message' => 'Penanda transaksi dibatalkan.',
    ];
}

function reconciliation_mark_cash_deposit($db, $bankRow, $outletId, $user)
{
    $transactionId = (int)$bankRow['id'];
    $note = 'SETORAN_KAS';
    $statement = $db->prepare("UPDATE bca_bank_transaction_import
        SET is_cash_deposit = 1,
            manual_reconciled = 1,
            manual_reconciled_by = ?,
            manual_reconciled_at = NOW(),
            manual_reconciled_note = ?
        WHERE id = ? AND outlet_id = ?");
    $statement->bind_param('ssii', $user, $note, $transactionId, $outletId);
    $statement->execute();
    $statement->close();

    return [
        'success' => 1,
        'id' => $transactionId,
        'is_cash_deposit' => 1,
        'action' => 'setoran_kas',
        'message' => 'Transaksi berhasil ditandai sebagai setoran kas.',
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $payload = json_decode(file_get_contents('php://input'), true);
        if (!is_array($payload)) $payload = $_POST;
        $transactionId = (int)($payload['id'] ?? 0);
        $postOutletId = (int)($payload['outlet'] ?? 0);
        $action = trim((string)($payload['action'] ?? 'cash_deposit'));
        $isCashDeposit = !empty($payload['is_cash_deposit']) ? 1 : 0;
        if ($transactionId <= 0 || $postOutletId <= 0) {
            reconciliation_response(400, ['success' => 0, 'error' => 'INVALID_TRANSACTION', 'message' => 'Transaksi bank tidak valid.']);
        }

        $database = new Database();
        $db = $database->getConnection();
        reconciliation_ensure_cash_deposit_column($db);
        reconciliation_ensure_manual_columns($db);
        $rowStatement = $db->prepare("SELECT id, transaction_date, description, amount, manual_reconciled_note
            FROM bca_bank_transaction_import
            WHERE id = ? AND outlet_id = ? AND transaction_type = 'CR' AND COALESCE(is_so_fhr, 0) = 0
            LIMIT 1");
        $rowStatement->bind_param('ii', $transactionId, $postOutletId);
        $rowStatement->execute();
        $row = $rowStatement->get_result()->fetch_assoc();
        $rowStatement->close();
        if (!$row || reconciliation_bank_platform($row['description'] ?? '') !== 'other') {
            reconciliation_response(404, ['success' => 0, 'error' => 'TRANSACTION_NOT_FOUND', 'message' => 'Transaksi pendapatan lain-lain tidak ditemukan.']);
        }

        if ($action === 'topup_investment' || $action === 'refund_negative_expense') {
            reconciliation_response(200, reconciliation_mark_cashflow_from_bank($db, $row, $payload, $postOutletId));
        }

        if ($action === 'setoran_kas') {
            $user = trim((string)($payload['user'] ?? get_session_value('user', 'id')));
            if ($user === '') $user = 'system';
            reconciliation_response(200, reconciliation_mark_cash_deposit($db, $row, $postOutletId, $user));
        }

        if ($action === 'cash_deposit' && !$isCashDeposit) {
            reconciliation_response(200, reconciliation_clear_bank_revenue_mark($db, $row, $postOutletId));
        }

        $updateStatement = $db->prepare("UPDATE bca_bank_transaction_import SET is_cash_deposit = ? WHERE id = ? AND outlet_id = ?");
        $updateStatement->bind_param('iii', $isCashDeposit, $transactionId, $postOutletId);
        $updateStatement->execute();
        $updateStatement->close();
        reconciliation_response(200, ['success' => 1, 'id' => $transactionId, 'is_cash_deposit' => $isCashDeposit]);
    } catch (Throwable $exception) {
        reconciliation_response(500, ['success' => 0, 'error' => 'UPDATE_FAILED', 'message' => $exception->getMessage()]);
    }
}

$outletId = isset($_GET['outlet']) ? (int)$_GET['outlet'] : 0;
$month = trim((string)($_GET['month'] ?? ''));
if ($outletId <= 0) {
    reconciliation_response(400, ['success' => 0, 'error' => 'INVALID_OUTLET', 'message' => 'Outlet wajib dipilih.']);
}
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    reconciliation_response(400, ['success' => 0, 'error' => 'INVALID_MONTH', 'message' => 'Periode bulan tidak valid.']);
}

try {
    $salesStart = new DateTimeImmutable($month . '-01');
    $salesEnd = $salesStart->modify('last day of this month');
    $bankStart = $salesStart->modify('+1 day');
    $bankEnd = $salesEnd->modify('+1 day');

    $database = new Database();
    $db = $database->getConnection();
    $platforms = [
        'grab' => ['key' => 'grab', 'name' => 'Grab', 'bank_source' => 'Visionet Internasi', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'gofood' => ['key' => 'gofood', 'name' => 'GoFood', 'bank_source' => 'Dompet Anak Bangsa', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'shopee' => ['key' => 'shopee', 'name' => 'ShopeeFood', 'bank_source' => 'Airpay', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'ufood' => ['key' => 'ufood', 'name' => 'UFood', 'bank_source' => 'UFood', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'tiktok' => ['key' => 'tiktok', 'name' => 'TikTok', 'bank_source' => 'Roll&Rock (Refund TikTok)', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'jitoo' => ['key' => 'jitoo', 'name' => 'JITOO', 'bank_source' => 'Aturkuliner / Sinar Digital Tren', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'birthday' => ['key' => 'birthday', 'name' => 'Birthday', 'bank_source' => 'Transfer Birthday', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'qpon' => ['key' => 'qpon', 'name' => 'QPON', 'bank_source' => 'QPON Indonesia', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'bank_merchant' => ['key' => 'bank_merchant', 'name' => 'Bank Merchant', 'bank_source' => 'Transfer Merchant Bank', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
        'other' => ['key' => 'other', 'name' => 'Pendapatan Lain-lain', 'bank_source' => 'Transfer CR lainnya', 'sales' => 0.0, 'fee' => 0.0, 'bank_transfer' => 0.0, 'bank_transactions' => 0, 'system_transactions' => [], 'bank_transaction_details' => []],
    ];
    $otherTransactions = [];
    $otherSystemSales = [];
    $cashDepositTotal = 0.0;
    $cashDepositTransactions = 0;
    $cashSales = 0.0;
    $bankDataMaxDate = null;
    $bankEndDateUploaded = false;

    $systemStatement = $db->prepare("SELECT
            cfd.category_id,
            p.payment_name,
            c.category_name,
            c.is_fee,
            SUM(cfd.amount) AS amount
        FROM cash_flow_daily cfd
        JOIN category c ON c.category_id = cfd.category_id
        LEFT JOIN payment p ON p.payment_id = cfd.payment_id
        WHERE cfd.outlet_id = ?
          AND cfd.cash_date >= ?
          AND cfd.cash_date <= ?
          AND (cfd.category_id = 1 OR c.is_fee = 1)
        GROUP BY cfd.category_id, p.payment_name, c.category_name, c.is_fee");
    $salesStartValue = $salesStart->format('Y-m-d');
    $salesEndValue = $salesEnd->format('Y-m-d');
    $systemStatement->bind_param('iss', $outletId, $salesStartValue, $salesEndValue);
    $systemStatement->execute();
    $systemResult = $systemStatement->get_result();
    while ($row = $systemResult->fetch_assoc()) {
        $paymentName = (string)($row['payment_name'] ?? '');
        $categoryName = (string)($row['category_name'] ?? '');
        $amount = (float)($row['amount'] ?? 0);
        $isSales = (int)$row['category_id'] === 1;
        if ($isSales && strpos(reconciliation_normalize($paymentName), 'CASH') !== false) {
            $cashSales += $amount;
            continue;
        }
        $platform = reconciliation_system_platform($paymentName, $categoryName);
        if (!$platform) $platform = 'other';
        if ((int)($row['is_fee'] ?? 0) === 1) $platforms[$platform]['fee'] += $amount;
        elseif ($isSales) $platforms[$platform]['sales'] += $amount;
    }
    $systemStatement->close();

    $systemDetailStatement = $db->prepare("SELECT
            cfd.cash_id,
            cfd.cash_date,
            cfd.category_id,
            COALESCE(p.payment_name, '') AS payment_name,
            c.category_name,
            c.is_fee,
            COALESCE(cfd.ref_no, '') AS ref_no,
            COALESCE(cfd.remarks, '') AS remarks,
            cfd.amount
        FROM cash_flow_daily cfd
        JOIN category c ON c.category_id = cfd.category_id
        LEFT JOIN payment p ON p.payment_id = cfd.payment_id
        WHERE cfd.outlet_id = ?
          AND cfd.cash_date >= ?
          AND cfd.cash_date <= ?
          AND (cfd.category_id = 1 OR c.is_fee = 1)
        ORDER BY cfd.cash_date ASC, p.payment_name ASC, c.category_name ASC, cfd.cash_id ASC");
    $systemDetailStatement->bind_param('iss', $outletId, $salesStartValue, $salesEndValue);
    $systemDetailStatement->execute();
    $systemDetailResult = $systemDetailStatement->get_result();
    while ($row = $systemDetailResult->fetch_assoc()) {
        $paymentName = (string)($row['payment_name'] ?? '');
        $categoryName = (string)($row['category_name'] ?? '');
        $isSales = (int)$row['category_id'] === 1;
        if ($isSales && strpos(reconciliation_normalize($paymentName), 'CASH') !== false) continue;
        $platform = reconciliation_system_platform($paymentName, $categoryName);
        if (!$platform) $platform = 'other';
        $platforms[$platform]['system_transactions'][] = [
            'cash_id' => (int)($row['cash_id'] ?? 0),
            'cash_date' => (string)($row['cash_date'] ?? ''),
            'type' => ((int)($row['is_fee'] ?? 0) === 1) ? 'Fee' : 'Sales',
            'payment_name' => $paymentName !== '' ? $paymentName : '-',
            'category_name' => $categoryName,
            'ref_no' => (string)($row['ref_no'] ?? ''),
            'remarks' => (string)($row['remarks'] ?? ''),
            'amount' => (float)($row['amount'] ?? 0),
        ];
    }
    $systemDetailStatement->close();

    $otherSystemStatement = $db->prepare("SELECT
            cfd.cash_date,
            c.category_name,
            c.type AS category_type,
            COALESCE(p.payment_name, '') AS payment_name,
            COALESCE(cfd.ref_no, '') AS ref_no,
            COALESCE(cfd.remarks, '') AS remarks,
            cfd.amount
        FROM cash_flow_daily cfd
        JOIN category c ON c.category_id = cfd.category_id
        LEFT JOIN payment p ON p.payment_id = cfd.payment_id
        WHERE cfd.outlet_id = ?
          AND cfd.cash_date >= ?
          AND cfd.cash_date <= ?
          AND (
              cfd.category_id = 1
              OR (c.type = 'EXPENSE' AND cfd.amount < 0 AND COALESCE(cfd.remarks, '') LIKE 'Refund dari mutasi bank #%')
              OR (c.type = 'INCOME' AND UPPER(TRIM(c.category_name)) = 'INVESTMENT' AND COALESCE(cfd.remarks, '') LIKE 'Topup investment dari mutasi bank #%')
          )
        ORDER BY cfd.cash_date ASC, p.payment_name ASC, cfd.cash_id ASC");
    $otherSystemStatement->bind_param('iss', $outletId, $salesStartValue, $salesEndValue);
    $otherSystemStatement->execute();
    $otherSystemResult = $otherSystemStatement->get_result();
    while ($row = $otherSystemResult->fetch_assoc()) {
        $paymentName = (string)($row['payment_name'] ?? '');
        $isManualBankRevenueAction = strpos((string)($row['remarks'] ?? ''), 'Refund dari mutasi bank #') === 0
            || strpos((string)($row['remarks'] ?? ''), 'Topup investment dari mutasi bank #') === 0;
        if (!$isManualBankRevenueAction && strpos(reconciliation_normalize($paymentName), 'CASH') !== false) continue;
        if (!$isManualBankRevenueAction && reconciliation_system_platform($paymentName, '') !== null) continue;
        $otherSystemSales[] = [
            'cash_date' => (string)($row['cash_date'] ?? ''),
            'category_name' => (string)($row['category_name'] ?? ''),
            'category_type' => (string)($row['category_type'] ?? ''),
            'payment_name' => $paymentName !== '' ? $paymentName : '-',
            'ref_no' => (string)($row['ref_no'] ?? ''),
            'remarks' => (string)($row['remarks'] ?? ''),
            'amount' => (float)($row['amount'] ?? 0),
        ];
    }
    $otherSystemStatement->close();

    $tableResult = $db->query("SHOW TABLES LIKE 'bca_bank_transaction_import'");
    if ($tableResult && $tableResult->num_rows > 0) {
        reconciliation_ensure_cash_deposit_column($db);
        reconciliation_ensure_manual_columns($db);
        $maxDateStatement = $db->prepare("SELECT MAX(transaction_date) AS max_date FROM bca_bank_transaction_import WHERE outlet_id = ?");
        $maxDateStatement->bind_param('i', $outletId);
        $maxDateStatement->execute();
        $maxDateRow = $maxDateStatement->get_result()->fetch_assoc();
        $bankDataMaxDate = $maxDateRow['max_date'] ?? null;
        $maxDateStatement->close();

        $bankEndValue = $bankEnd->format('Y-m-d');
        $bankEndDateStatement = $db->prepare("SELECT COUNT(*) AS total_rows FROM bca_bank_transaction_import WHERE outlet_id = ? AND transaction_date = ?");
        $bankEndDateStatement->bind_param('is', $outletId, $bankEndValue);
        $bankEndDateStatement->execute();
        $bankEndDateRow = $bankEndDateStatement->get_result()->fetch_assoc();
        $bankEndDateUploaded = (int)($bankEndDateRow['total_rows'] ?? 0) > 0;
        $bankEndDateStatement->close();

        $bankStatement = $db->prepare("SELECT id, transaction_date, description, amount, is_cash_deposit,
                COALESCE(manual_reconciled_note, '') AS manual_reconciled_note
            FROM bca_bank_transaction_import
            WHERE outlet_id = ?
              AND transaction_type = 'CR'
              AND COALESCE(is_so_fhr, 0) = 0
              AND transaction_date >= ?
              AND transaction_date <= ?");
        $bankStartValue = $bankStart->format('Y-m-d');
        $bankStatement->bind_param('iss', $outletId, $bankStartValue, $bankEndValue);
        $bankStatement->execute();
        $bankResult = $bankStatement->get_result();
        while ($row = $bankResult->fetch_assoc()) {
            if (stripos((string)($row['description'] ?? ''), 'SO-FHR') !== false) continue;
            $platform = reconciliation_bank_platform($row['description'] ?? '');
            if (!$platform) continue;
            $isCashDeposit = (int)($row['is_cash_deposit'] ?? 0) === 1;
            if ($platform === 'other') {
                $otherTransactions[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'transaction_date' => (string)($row['transaction_date'] ?? ''),
                    'description' => (string)($row['description'] ?? ''),
                    'amount' => (float)($row['amount'] ?? 0),
                    'is_cash_deposit' => $isCashDeposit,
                    'manual_reconciled_note' => (string)($row['manual_reconciled_note'] ?? ''),
                    'cashflow_action' => strpos((string)($row['manual_reconciled_note'] ?? ''), 'TOPUP_INVESTMENT') !== false
                        ? 'TOPUP_INVESTMENT'
                        : (strpos((string)($row['manual_reconciled_note'] ?? ''), 'REFUND_NEGATIVE_EXPENSE') !== false
                            ? 'REFUND_NEGATIVE_EXPENSE'
                            : (strpos((string)($row['manual_reconciled_note'] ?? ''), 'SETORAN_KAS') !== false ? 'SETORAN_KAS' : '')),
                    'cash_id' => reconciliation_existing_cash_id($row['manual_reconciled_note'] ?? ''),
                ];
            }
            $platforms[$platform]['bank_transaction_details'][] = [
                'id' => (int)($row['id'] ?? 0),
                'transaction_date' => (string)($row['transaction_date'] ?? ''),
                'description' => (string)($row['description'] ?? ''),
                'amount' => (float)($row['amount'] ?? 0),
                'is_cash_deposit' => $isCashDeposit,
            ];
            if ($isCashDeposit) {
                $cashDepositTotal += (float)($row['amount'] ?? 0);
                $cashDepositTransactions++;
                continue;
            }
            $platforms[$platform]['bank_transfer'] += (float)($row['amount'] ?? 0);
            $platforms[$platform]['bank_transactions']++;
        }
        $bankStatement->close();
    }

    $totalSales = 0.0;
    $totalFee = 0.0;
    $totalExpected = 0.0;
    $totalBank = 0.0;
    foreach ($platforms as &$platform) {
        $platform['expected_transfer'] = $platform['sales'] - $platform['fee'];
        $platform['difference'] = $platform['bank_transfer'] - $platform['expected_transfer'];
        $platform['status'] = abs($platform['difference']) < 1 ? 'MATCHED' : 'MISMATCH';
        $totalSales += $platform['sales'];
        $totalFee += $platform['fee'];
        $totalExpected += $platform['expected_transfer'];
        $totalBank += $platform['bank_transfer'];
    }
    unset($platform);

    reconciliation_response(200, [
        'success' => 1,
        'period' => [
            'sales_start' => $salesStartValue,
            'sales_end' => $salesEndValue,
            'bank_start' => $bankStart->format('Y-m-d'),
            'bank_end' => $bankEnd->format('Y-m-d'),
        ],
        'bank_import' => [
            'max_date' => $bankDataMaxDate,
            'period_complete' => $bankDataMaxDate !== null && $bankDataMaxDate >= $bankEnd->format('Y-m-d'),
            'bank_end_date_uploaded' => $bankEndDateUploaded,
        ],
        'cash_sales' => $cashSales,
        'platforms' => array_values($platforms),
        'other_system_sales' => $otherSystemSales,
        'other_transactions' => $otherTransactions,
        'cash_deposits' => [
            'amount' => $cashDepositTotal,
            'transactions' => $cashDepositTransactions,
        ],
        'totals' => [
            'sales' => $totalSales,
            'fee' => $totalFee,
            'expected_transfer' => $totalExpected,
            'bank_transfer' => $totalBank,
            'difference' => $totalBank - $totalExpected,
        ],
    ]);
} catch (Throwable $exception) {
    reconciliation_response(500, ['success' => 0, 'error' => 'RECONCILIATION_FAILED', 'message' => $exception->getMessage()]);
}
