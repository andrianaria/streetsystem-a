<?php
include_once("inc.func.php");

ini_set("display_errors", "1");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once 'object/report.php';
include_once __DIR__ . '/lib/simple_pdf.php';

function bad_request($msg) {
    http_response_code(400);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode(['success' => 0, 'error' => 'BAD_REQUEST', 'message' => $msg], JSON_NUMERIC_CHECK);
    exit;
}

$outletId = intval(proses_input('get', 'outlet'));
$monthParam = trim((string)proses_input('get', 'month')); // YYYY-MM
$discount50 = trim((string)proses_input('get', 'discount50'));
$discountApplied = ($discount50 === '1' || strtolower($discount50) === 'true');

if ($outletId <= 0) bad_request('Outlet invalid.');
if ($monthParam === '' || !preg_match('/^(\d{4})-(\d{2})$/', $monthParam, $m)) bad_request('Month invalid (expected YYYY-MM).');

$database = new Database();
$db = $database->getConnection();
if (!$db) {
    http_response_code(500);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode(['success' => 0, 'error' => 'DB_CONNECTION_FAILED'], JSON_NUMERIC_CHECK);
    exit;
}

$report = new Report($db);
$res = $report->getRoyaltyRow($outletId, $monthParam);
if (!$res || $res->num_rows === 0) {
    $db->close();
    bad_request('Data royalty tidak ditemukan untuk outlet/bulan ini.');
}
$row = $res->fetch_assoc();

// Prepare logo as JPEG binary (convert from PNG using GD, flatten on white background to avoid black transparency)
$logoPath = __DIR__ . '/../assets/rollrock-logo.png';
$logoJpeg = null;
$logoW = 0;
$logoH = 0;
if (file_exists($logoPath) && function_exists('imagecreatefrompng')) {
    $img = @imagecreatefrompng($logoPath);
    if ($img) {
        $logoW = imagesx($img);
        $logoH = imagesy($img);

        // Flatten alpha onto white background
        $flat = imagecreatetruecolor($logoW, $logoH);
        $white = imagecolorallocate($flat, 255, 255, 255);
        imagefilledrectangle($flat, 0, 0, $logoW, $logoH, $white);
        imagealphablending($flat, true);
        imagesavealpha($flat, false);
        imagecopy($flat, $img, 0, 0, 0, 0, $logoW, $logoH);

        ob_start();
        imagejpeg($flat, null, 92);
        $logoJpeg = ob_get_clean();

        imagedestroy($flat);
        imagedestroy($img);
    }
}

// Helpers for formatting
function fmt_rp($n) {
    return 'Rp. ' . number_format((float)$n, 2, '.', ',');
}

$monthText = date('F Y', strtotime($monthParam . '-01'));
$invoiceNo = sprintf('ROY-%04d-%s', $outletId, str_replace('-', '', $monthParam));
$issueDate = date('d M Y');

$gross = (float)($row['gross_omzet'] ?? 0);
$pb1 = (float)($row['pb1'] ?? 0);
$sc = (float)($row['service_charge'] ?? 0);
$fee = (float)($row['commission_fee'] ?? 0);
$nett = (float)($row['nett_omzet'] ?? 0);
$royaltyBase = (float)($row['royalty'] ?? 0);
$target = (float)($row['nett_revenue_target'] ?? 20000000);
$royaltyDue = $discountApplied ? ($royaltyBase * 0.5) : $royaltyBase;

// Upsert invoice snapshot (keep PAID status if already paid)
$t = $db->query("SHOW TABLES LIKE 'royalty_invoice'");
if ($t && $t->num_rows > 0) {
    $monthEsc = $db->real_escape_string($monthParam);
    $statusRes = $db->query("SELECT status, paid_at, paid_by, paid_ref FROM royalty_invoice WHERE outlet_id = $outletId AND month = '$monthEsc' LIMIT 1");
    $existingStatus = null;
    $paidAt = null;
    $paidBy = null;
    $paidRef = null;
    if ($statusRes && $statusRes->num_rows > 0) {
        $er = $statusRes->fetch_assoc();
        $existingStatus = $er['status'];
        $paidAt = $er['paid_at'];
        $paidBy = $er['paid_by'];
        $paidRef = $er['paid_ref'];
    }
    $discVal = $discountApplied ? 1 : 0;
    $statusVal = ($existingStatus === 'PAID') ? 'PAID' : 'UNPAID';
    $statusEsc = $db->real_escape_string($statusVal);
    $paidAtSql = ($existingStatus === 'PAID' && $paidAt) ? ("'" . $db->real_escape_string($paidAt) . "'") : "NULL";
    $paidBySql = ($existingStatus === 'PAID' && $paidBy) ? ("'" . $db->real_escape_string($paidBy) . "'") : "NULL";
    $paidRefSql = ($existingStatus === 'PAID' && $paidRef) ? ("'" . $db->real_escape_string($paidRef) . "'") : "NULL";

    $db->query("INSERT INTO royalty_invoice(outlet_id, month, gross_omzet, pb1, service_charge, commission_fee, nett_omzet, nett_revenue_target, discount50, royalty_base, royalty_due, status, paid_at, paid_by, paid_ref)
        VALUES($outletId, '$monthEsc', $gross, $pb1, $sc, $fee, $nett, $target, $discVal, $royaltyBase, $royaltyDue, '$statusEsc', $paidAtSql, $paidBySql, $paidRefSql)
        ON DUPLICATE KEY UPDATE
            gross_omzet = VALUES(gross_omzet),
            pb1 = VALUES(pb1),
            service_charge = VALUES(service_charge),
            commission_fee = VALUES(commission_fee),
            nett_omzet = VALUES(nett_omzet),
            nett_revenue_target = VALUES(nett_revenue_target),
            discount50 = VALUES(discount50),
            royalty_base = VALUES(royalty_base),
            royalty_due = VALUES(royalty_due),
            status = IF(status='PAID', 'PAID', VALUES(status)),
            paid_at = IF(status='PAID', paid_at, VALUES(paid_at)),
            paid_by = IF(status='PAID', paid_by, VALUES(paid_by)),
            paid_ref = IF(status='PAID', paid_ref, VALUES(paid_ref))");
}

$pdf = new SimplePDF();
$pdf->addPage();

// Layout constants
$margin = 40;
$top = $pdf->pageHeight - 60;
$left = $margin;
$right = $pdf->pageWidth - $margin;

// Header
if ($logoJpeg) {
    // place logo at top-left
    $logoWpt = 80;
    $logoHpt = ($logoH > 0) ? ($logoWpt * ($logoH / $logoW)) : 40;
    $pdf->imageJpeg('logo', $logoJpeg, $logoW, $logoH, $left, $top - $logoHpt + 6, $logoWpt, $logoHpt);
}
$pdf->text($left + 100, $top + 10, 'RollRock Indonesia', 14);
$pdf->setFillColor(0, 0, 0);
$pdf->text($left + 100, $top - 8, 'Royalty Invoice', 18);

$metaX1 = $right - 190;
$metaX2 = $right - 95;
$pdf->text($metaX1, $top + 10, 'Invoice No:', 10);
$pdf->text($metaX2, $top + 10, $invoiceNo, 10);
$pdf->text($metaX1, $top - 5, 'Issue Date:', 10);
$pdf->text($metaX2, $top - 5, $issueDate, 10);
$pdf->text($metaX1, $top - 20, 'Period:', 10);
$pdf->text($metaX2, $top - 20, $monthText, 10);

// Bill to box
$boxY = $top - 95;
$pdf->setStrokeColor(0.75, 0.75, 0.75);
$pdf->setLineWidth(0.8);
$pdf->rect($left, $boxY, $right - $left, 55, false, true);
$pdf->text($left + 10, $boxY + 38, 'Bill To:', 10);
$pdf->text($left + 10, $boxY + 22, (string)$row['outlet_name'], 12);

// Table
$tableTop = $boxY - 30;
$col1 = $left;
$col2 = $right - 170;
$col3 = $right;

$rowH = 22;
$pdf->setFillColor(0.95, 0.95, 0.95);
$pdf->rect($col1, $tableTop, $col3 - $col1, $rowH, true, false);
$pdf->setFillColor(0, 0, 0);
$pdf->setStrokeColor(0.8, 0.8, 0.8);
$pdf->rect($col1, $tableTop, $col3 - $col1, $rowH, false, true);
$pdf->text($col1 + 10, $tableTop + 6, 'Description', 10);
$pdf->text($col2 + 10, $tableTop + 6, 'Amount', 10);

// Rows
$lines = [
    ['Gross Omzet', $gross],
    ['PB1', -$pb1],
    ['Service Charge', -$sc],
    ['Commission Fee', -$fee],
];

$y = $tableTop - $rowH;
foreach ($lines as $ln) {
    $pdf->rect($col1, $y, $col3 - $col1, $rowH, false, true);
    $pdf->line($col2, $y, $col2, $y + $rowH);
    $pdf->text($col1 + 10, $y + 6, $ln[0], 10);
    $pdf->text($col2 + 10, $y + 6, fmt_rp($ln[1]), 10);
    $y -= $rowH;
}

// Nett omzet (highlight)
$pdf->setFillColor(0.97, 0.99, 0.97);
$pdf->rect($col1, $y, $col3 - $col1, $rowH, true, true);
$pdf->setFillColor(0, 0, 0);
$pdf->line($col2, $y, $col2, $y + $rowH);
$pdf->text($col1 + 10, $y + 6, 'Nett Omzet', 11);
$pdf->text($col2 + 10, $y + 6, fmt_rp($nett), 11);
$y -= $rowH;

// Royalty (3%) (bold-ish by bigger size)
$pdf->setFillColor(0.99, 0.97, 0.97);
$pdf->rect($col1, $y, $col3 - $col1, $rowH, true, true);
$pdf->setFillColor(0, 0, 0);
$pdf->line($col2, $y, $col2, $y + $rowH);
$royaltyLabel = $discountApplied ? 'Royalty (3% of Nett Omzet) - 50% Disc' : 'Royalty (3% of Nett Omzet)';
$pdf->text($col1 + 10, $y + 6, $royaltyLabel, 11);
$pdf->text($col2 + 10, $y + 6, fmt_rp($royaltyDue), 11);

// Footer note
$pdf->setFillColor(0, 0, 0);
$pdf->setFillColor(0.35, 0.35, 0.35);
$pdf->text($left, 210, 'Note: Royalty is FREE if Nett Omzet is below ' . fmt_rp($target) . '.', 8);
$pdf->setFillColor(0, 0, 0);
$footerTop = 180;
$pdf->text($left, $footerTop, 'DIRECT ALL INQUIRIES TO:', 9);
$pdf->text($left, $footerTop - 14, 'Roll&Rock', 10);
$pdf->text($left, $footerTop - 28, (getenv('INVOICE_CONTACT_EMAIL') ?: ''), 9);

$pdf->text($left, $footerTop - 52, 'TT VIA:', 9);

$colA = $left;
$colB = $left + 265;

$pdf->text($colA, $footerTop - 68, 'Bank Central Asia', 9);
$pdf->text($colA, $footerTop - 82, 'Roll&Rock', 9);
$pdf->text($colA, $footerTop - 96, (getenv('INVOICE_BANK_ACCOUNT') ?: ''), 9);

$pdf->text($colB, $footerTop - 68, 'Bank Mandiri', 9);
$pdf->text($colB, $footerTop - 82, 'Roll&Rock', 9);
$pdf->text($colB, $footerTop - 96, (getenv('INVOICE_BANK_ACCOUNT') ?: ''), 9);

$pdf->setFillColor(0.4, 0.4, 0.4);
$pdf->text($left, 32, 'Generated by Roll&Rock System', 8);

$bin = $pdf->output();
$filename = 'Royalty_Invoice_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$row['outlet_name']) . '_' . $monthParam . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($bin));
echo $bin;

$db->close();
