<?php

function ss_bca_cash_flow_lock($db, $outletId)
{
    $lock = 'RollRock-bca-' . (int)$outletId;
    $result = $db->query("SELECT GET_LOCK('$lock', 5) AS acquired");
    return $result && (int)$result->fetch_assoc()['acquired'] === 1;
}

function ss_bca_cash_flow_unlock($db, $outletId)
{
    $lock = 'RollRock-bca-' . (int)$outletId;
    $db->query("SELECT RELEASE_LOCK('$lock')");
}

function ss_bca_transaction_hash($outletId, $accountNumber, $date, $amount, $type, $balance)
{
    return hash('sha256', implode('|', [
        (int)$outletId,
        trim((string)$accountNumber),
        trim((string)$date),
        number_format((float)$amount, 2, '.', ''),
        strtoupper(trim((string)$type)),
        number_format((float)$balance, 2, '.', ''),
    ]));
}

// Match a linked row first, even when its editable fields no longer match the bank.
// Only claim an unlinked legacy row when the original details identify a single row.
function ss_bca_existing_cash_flow_id($db, $outletId, $hash, $stableHash, $date, $description, $amount)
{
    $outletId = (int)$outletId;
    $hash = $db->real_escape_string($hash);
    $stableHash = $db->real_escape_string($stableHash);
    $date = $db->real_escape_string($date);
    $description = $db->real_escape_string($description);
    $amount = (float)$amount;
    $linked = $db->query("SELECT cash_id, bca_transaction_hash FROM cash_flow_daily
        WHERE outlet_id = $outletId AND header_id = 0 AND is_bca_mutation = 1
          AND bca_transaction_hash IN ('$hash', '$stableHash')
        ORDER BY cash_id LIMIT 1");
    if (!$linked) throw new RuntimeException($db->error);
    $row = $linked->fetch_assoc();
    if (!$row) {
        $legacy = $db->query("SELECT cash_id FROM cash_flow_daily
            WHERE outlet_id = $outletId AND header_id = 0
              AND (is_bca_mutation = 1 OR remarks LIKE 'Import BCA - %')
              AND COALESCE(bca_transaction_hash, '') = ''
              AND cash_date = '$date' AND ref_no = '$description'
              AND (ABS(amount - $amount) < 0.01 OR amount = ROUND($amount))
            LIMIT 2");
        if (!$legacy) throw new RuntimeException($db->error);
        if ($legacy->num_rows !== 1) return 0;
        $row = $legacy->fetch_assoc();
    }
    $cashId = (int)$row['cash_id'];
    if (($row['bca_transaction_hash'] ?? '') !== $hash) {
        $updated = $db->query("UPDATE cash_flow_daily SET is_bca_mutation = 1, bca_transaction_hash = '$hash'
            WHERE cash_id = $cashId AND outlet_id = $outletId");
        if (!$updated) throw new RuntimeException($db->error);
    }
    return $cashId;
}
