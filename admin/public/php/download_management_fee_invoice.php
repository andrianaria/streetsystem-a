<?php
include_once("inc.func.php");

ini_set("display_errors", "1");
ini_set('max_execution_time', 120);
error_reporting(E_ALL);

include_once 'object/database.php';
include_once __DIR__ . '/lib/simple_pdf.php';

function mf_bad_request_pdf($msg) {
    http_response_code(400);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode(['success' => 0, 'error' => 'BAD_REQUEST', 'message' => $msg], JSON_NUMERIC_CHECK);
    exit;
}

function mf_fmt_rp($n) {
    return 'Rp. ' . number_format((float)$n, 2, '.', ',');
}

function mf_pdf_text_width($text, $size) {
    return strlen((string)$text) * ((float)$size * 0.52);
}

function mf_pdf_text_right($pdf, $right, $y, $text, $size = 10) {
    $pdf->text($right - mf_pdf_text_width($text, $size), $y, (string)$text, $size);
}

function mf_pdf_text_center($pdf, $x, $w, $y, $text, $size = 10) {
    $pdf->text($x + (($w - mf_pdf_text_width($text, $size)) / 2), $y, (string)$text, $size);
}

function mf_pdf_label_value($pdf, $labelX, $valueX, $y, $label, $value) {
    $pdf->setFillColor(0.43, 0.47, 0.55);
    $pdf->text($labelX, $y, (string)$label, 8);
    $pdf->setFillColor(0.07, 0.09, 0.13);
    $pdf->text($valueX, $y, (string)$value, 9);
}

$id = intval(proses_input('get', 'id'));
if ($id <= 0) mf_bad_request_pdf('Invoice invalid.');

$database = new Database();
$db = $database->getConnection();
if (!$db) mf_bad_request_pdf('DB connection failed.');

$res = $db->query("SELECT mfi.*, o.name as outlet_name
    FROM management_fee_invoice mfi
    JOIN outlet o ON o.id = mfi.outlet_id
    WHERE mfi.id = $id
    LIMIT 1");
if (!$res || $res->num_rows === 0) {
    $db->close();
    mf_bad_request_pdf('Invoice management fee tidak ditemukan.');
}
$row = $res->fetch_assoc();

$logoPath = __DIR__ . '/../assets/rollrock-logo.png';
$logoJpeg = null;
$logoW = 0;
$logoH = 0;
if (file_exists($logoPath) && function_exists('imagecreatefrompng')) {
    $img = @imagecreatefrompng($logoPath);
    if ($img) {
        $logoW = imagesx($img);
        $logoH = imagesy($img);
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

$pdf = new SimplePDF();
$pdf->addPage();
$pdf->setFillColor(1, 1, 1);
$pdf->rect(0, 0, $pdf->pageWidth, $pdf->pageHeight, true, false);

$margin = 46;
$top = $pdf->pageHeight - 54;
$left = $margin;
$right = $pdf->pageWidth - $margin;
$pageBottom = 54;

$status = strtoupper((string)$row['status']);
$statusPaid = $status === 'PAID';
$invoiceDate = date('d M Y', strtotime($row['invoice_date']));
$issueDate = date('d M Y');
$percentage = number_format((float)$row['percentage'], 2, '.', ',');

if ($logoJpeg) {
    $logoWpt = 70;
    $logoHpt = ($logoH > 0) ? ($logoWpt * ($logoH / $logoW)) : 40;
    $pdf->imageJpeg('logo', $logoJpeg, $logoW, $logoH, $left, $top - $logoHpt + 2, $logoWpt, $logoHpt);
}

$pdf->setFillColor(0.07, 0.09, 0.13);
$pdf->text($left + 90, $top + 4, 'RollRock Indonesia', 13);
$pdf->text($left + 90, $top - 17, 'Management Fee Invoice', 17);
$pdf->setFillColor(0.43, 0.47, 0.55);
$pdf->text($left + 90, $top - 34, 'Monthly management service fee', 9);

$cardW = 205;
$cardH = 78;
$cardX = $right - $cardW;
$cardY = $top - 50;
$pdf->setFillColor(0.97, 0.98, 1.00);
$pdf->setStrokeColor(0.82, 0.86, 0.92);
$pdf->setLineWidth(0.7);
$pdf->rect($cardX, $cardY, $cardW, $cardH, true, true);
mf_pdf_label_value($pdf, $cardX + 14, $cardX + 78, $cardY + 55, 'INVOICE NO', (string)$row['invoice_no']);
mf_pdf_label_value($pdf, $cardX + 14, $cardX + 78, $cardY + 38, 'ISSUE DATE', $issueDate);
mf_pdf_label_value($pdf, $cardX + 14, $cardX + 78, $cardY + 21, 'PERIOD END', $invoiceDate);

$badgeW = 54;
$badgeH = 17;
$badgeX = $cardX + $cardW - $badgeW - 12;
$badgeY = $cardY + 8;
if ($statusPaid) {
    $pdf->setFillColor(0.88, 0.96, 0.90);
    $pdf->setStrokeColor(0.36, 0.70, 0.43);
} else {
    $pdf->setFillColor(1.00, 0.94, 0.82);
    $pdf->setStrokeColor(0.87, 0.53, 0.12);
}
$pdf->rect($badgeX, $badgeY, $badgeW, $badgeH, true, true);
$pdf->setFillColor($statusPaid ? 0.08 : 0.62, $statusPaid ? 0.42 : 0.33, $statusPaid ? 0.16 : 0.05);
mf_pdf_text_center($pdf, $badgeX, $badgeW, $badgeY + 5, $status, 8);

$pdf->setStrokeColor(0.87, 0.89, 0.93);
$pdf->line($left, $top - 67, $right, $top - 67);

$boxY = $top - 146;
$boxH = 56;
$halfW = (($right - $left) - 14) / 2;
$pdf->setFillColor(1, 1, 1);
$pdf->setStrokeColor(0.82, 0.86, 0.92);
$pdf->rect($left, $boxY, $halfW, $boxH, false, true);
$pdf->rect($left + $halfW + 14, $boxY, $halfW, $boxH, false, true);
$pdf->setFillColor(0.43, 0.47, 0.55);
$pdf->text($left + 12, $boxY + 36, 'BILL TO', 8);
$pdf->text($left + $halfW + 26, $boxY + 36, 'FROM', 8);
$pdf->setFillColor(0.07, 0.09, 0.13);
$pdf->text($left + 12, $boxY + 19, (string)$row['outlet_name'], 13);
$pdf->text($left + $halfW + 26, $boxY + 19, 'RollRock Indonesia', 13);

$tableTop = $boxY - 42;
$col1 = $left;
$col2 = $right - 165;
$col3 = $right;
$rowH = 30;

$pdf->setFillColor(0.10, 0.13, 0.20);
$pdf->setStrokeColor(0.10, 0.13, 0.20);
$pdf->rect($col1, $tableTop, $col3 - $col1, $rowH, true, true);
$pdf->setFillColor(1, 1, 1);
$pdf->text($col1 + 13, $tableTop + 10, 'Description', 10);
$pdf->text($col2 + 13, $tableTop + 10, 'Amount', 10);

$y = $tableTop - $rowH;
$lines = [
    ['Basis Nett Omzet', (float)$row['basis_amount']],
    ['Management Fee (' . $percentage . '%)', (float)$row['amount']],
];
$rowIndex = 0;
foreach ($lines as $ln) {
    if ($rowIndex % 2 === 0) {
        $pdf->setFillColor(0.99, 0.995, 1.00);
        $pdf->rect($col1, $y, $col3 - $col1, $rowH, true, false);
    }
    $pdf->setStrokeColor(0.86, 0.88, 0.92);
    $pdf->rect($col1, $y, $col3 - $col1, $rowH, false, true);
    $pdf->line($col2, $y, $col2, $y + $rowH);
    $pdf->setFillColor(0.07, 0.09, 0.13);
    $pdf->text($col1 + 13, $y + 11, $ln[0], 10);
    mf_pdf_text_right($pdf, $col3 - 13, $y + 11, mf_fmt_rp($ln[1]), 10);
    $y -= $rowH;
    $rowIndex++;
}

$totalH = 38;
$pdf->setFillColor(0.96, 0.98, 1.00);
$pdf->setStrokeColor(0.70, 0.78, 0.90);
$pdf->rect($col2 - 80, $y - 6, $right - ($col2 - 80), $totalH, true, true);
$pdf->setFillColor(0.07, 0.09, 0.13);
$pdf->text($col2 - 66, $y + 8, 'TOTAL DUE', 11);
mf_pdf_text_right($pdf, $right - 14, $y + 8, mf_fmt_rp($row['amount']), 13);

$noteY = $y - 58;
$pdf->setFillColor(0.43, 0.47, 0.55);
$pdf->text($left, $noteY, 'Reference', 8);
$pdf->setFillColor(0.07, 0.09, 0.13);
$pdf->text($left, $noteY - 15, (string)$row['ref_no'], 10);

if ($statusPaid && $row['paid_at']) {
    $pdf->setFillColor(0.43, 0.47, 0.55);
    $pdf->text($left, $noteY - 38, 'Payment', 8);
    $pdf->setFillColor(0.07, 0.09, 0.13);
    $pdf->text($left, $noteY - 53, 'Paid at: ' . date('d M Y H:i', strtotime($row['paid_at'])), 9);
    if (!empty($row['paid_ref'])) {
        $pdf->text($left, $noteY - 67, 'Payment ref: ' . (string)$row['paid_ref'], 9);
    }
} else {
    $pdf->setFillColor(0.43, 0.47, 0.55);
    $pdf->text($left, $noteY - 38, 'Payment Status', 8);
    $pdf->setFillColor(0.62, 0.33, 0.05);
    $pdf->text($left, $noteY - 53, 'Awaiting payment confirmation', 9);
}

$pdf->setStrokeColor(0.87, 0.89, 0.93);
$pdf->line($left, $pageBottom + 24, $right, $pageBottom + 24);
$pdf->setFillColor(0.43, 0.47, 0.55);
$pdf->text($left, $pageBottom + 8, 'Generated by Roll&Rock System', 8);
mf_pdf_text_right($pdf, $right, $pageBottom + 8, 'Page 1 of 1', 8);

$filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)$row['invoice_no']) . '.pdf';
$bin = $pdf->output();
$db->close();

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($bin));
echo $bin;
?>
