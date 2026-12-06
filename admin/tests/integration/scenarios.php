<?php

$base = $argv[1] ?? '';
if (!preg_match('~^http://127\.0\.0\.1:\d+$~', $base)) {
    throw new RuntimeException('A loopback fixture server is required.');
}

function testSession($role, $outlet = '7')
{
    session_id(bin2hex(random_bytes(16)));
    session_start();
    $_SESSION['login'] = ['id' => 'fixture', 'role_id' => (string)$role, 'outlet_id' => $outlet];
    $cookie = session_name() . '=' . session_id();
    session_write_close();
    return $cookie;
}

function verify($ok, $label)
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}

function request($path, $payload = null, $want = 200, $as = null, $binary = false)
{
    global $cookie, $base;
    $ch = curl_init($base . '/php/' . $path);
    curl_setopt_array($ch, [
        CURLOPT_COOKIE => $as ?? $cookie,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_NOPROXY => '*'
    ]);
    if ($payload !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    if (is_string($payload)) curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($binary && $status === $want && is_string($response)) return $response;
    $data = json_decode($response, true);
    if ($status !== $want || !is_array($data)) {
        throw new RuntimeException("Unexpected HTTP $status for $path: " . substr((string)$response, 0, 1500));
    }
    return $data;
}

function sheetCells($workbook, $sheetNumber)
{
    $file = tempnam(sys_get_temp_dir(), 'RollRock-xlsx-');
    $zip = new ZipArchive();
    try {
        file_put_contents($file, $workbook);
        if ($zip->open($file) !== true) throw new RuntimeException('Response is not an XLSX workbook.');
        try {
            $sharedStrings = simplexml_load_string($zip->getFromName('xl/sharedStrings.xml'));
            $strings = [];
            foreach ($sharedStrings->si as $item) $strings[] = (string)$item->t;
            $sheet = simplexml_load_string($zip->getFromName("xl/worksheets/sheet$sheetNumber.xml"));
            $rows = [];
            foreach ($sheet->sheetData->row as $row) {
                $cells = [];
                foreach ($row->c as $cell) {
                    $column = preg_replace('/\d+$/', '', (string)$cell['r']);
                    $cells[$column] = (string)$cell['t'] === 's' ? $strings[(int)$cell->v] : (string)$cell->v;
                }
                if (isset($cells['C'])) $rows[$cells['C']] = $cells;
            }
            return $rows;
        } finally {
            $zip->close();
        }
    } finally {
        unlink($file);
    }
}

function textPdf($lines)
{
    $text = "BT /F1 12 Tf 14 TL 60 750 Td\n";
    foreach ($lines as $line) $text .= '(' . addcslashes($line, '()\\') . ") Tj T*\n";
    $text .= 'ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>',
        '<< /Length ' . strlen($text) . " >>\nstream\n$text\nendstream"
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n$object\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    foreach ($offsets as $offset) $pdf .= sprintf("%010d 00000 n \n", $offset);
    return $pdf . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

function dailyReport($action, $payload = null, $want = 200)
{
    return request("get_reportdata.php?f=$action&outlet=56&date=2026-10-22&user=fixture", $payload, $want);
}

function dailyPayload($records, $revision)
{
    return [
        'report' => '[]', 'expense' => json_encode($records), 'fees' => '[]', 'revision' => $revision,
        'cash_taken' => '{}', 'spoil' => '[]', 'stock' => '[]'
    ];
}

function bankReport($action, $payload = null, $options = '')
{
    return request("get_reportdata.php?f=$action&outlet=7&date=2026-11&user=fixture" . $options,
        $payload === null ? null : json_encode($payload));
}

function uploadStatement($body, $mode = 'reconciliation', $want = 200, $period = '2026-11')
{
    $csv = "No. rekening : 12345\nTanggal,Keterangan,Cabang,Mutasi,Tipe,Saldo\n" . $body;
    return request('import_bca_csv.php', [
        'file' => new CURLStringFile($csv, 'fixture.csv', 'text/csv'),
        'outlet' => 7, 'period' => $period, 'import_mode' => $mode, 'user' => 'fixture'
    ], $want);
}

$managerCookie = testSession(2);
$financeCookie = testSession(5);
$cookie = testSession(1);
verify(request('get_outlet.php', null, 401, '')['success'] === 0, 'unauthenticated outlet requests are blocked');
verify(array_column(request('get_outlet.php', null, 200, $managerCookie)['records'], 'id') === [7],
    'Manager outlet options stay inside their assignments');
verify(array_column(request('get_outlet.php', null, 200, $financeCookie)['records'], 'id') === [7, 56],
    'FinanceOps receives numeric IDs for all active outlets');
verify(request('get_reportdata.php?f=getExternalData&outlet=7&date=2026-11&mode=adjusted', null, 403, $managerCookie)['success'] === 0,
    'Manager cannot read the adjusted Income/Expense report');

$purchasingUrl = 'get_purchasing_budget.php?month=2026-10';
verify(request($purchasingUrl, null, 403, $managerCookie)['success'] === 0, 'central Purchasing Budget rejects the Outlet Manager role');
verify(request($purchasingUrl, '{"budget_percent":80}', 200, $financeCookie)['success'] === 1,
    'FinanceOps can save the 80% purchasing budget');
$purchasing = request($purchasingUrl, null, 200, $financeCookie);
$total = $purchasing['total'];
verify($purchasing['rows'][0]['previous_week_sales'] === 200000 && $purchasing['rows'][3]['current_sales'] === 400000,
    'Purchasing Budget includes the month-end SO in week 4 and the next month comparison');
verify($total['current_sales'] === 600000 && $total['current_po'] === 240000 && $total['current_po_count'] === 2,
    'Purchasing Budget totals exclude cancelled SO and void PO');
verify($total['current_po_percent_last_month_budget'] === 100
    && $total['current_po_percent_previous_week_budget'] === 75 && $total['budget_status'] === 'Dalam budget 80%',
    'monthly PO uses the respective summed budget targets to report usage and status');

$outletBudgetUrl = 'get_outlet_purchasing_budget.php?outlet_id=7&month=2026-10';
verify(request('get_outlet_purchasing_budget.php?outlet_id=56&month=2026-10', null, 403, $managerCookie)['success'] === 0,
    'Outlet Budget only lets Manager access their assigned outlet');
$outletBudget = request($outletBudgetUrl, null, 200, $managerCookie);
$week4 = $outletBudget['rows'][3];
verify($outletBudget['include_pb1'] === false && $week4['current_sales'] === 95000
    && $week4['last_month_sales'] === 51000 && $outletBudget['rows'][0]['previous_week_sales'] === 51000,
    'Outlet Budget defaults to excluding PB1 and reports sales through the end of each month');
verify($week4['current_spend'] === 9000 && $week4['current_spend_so_fhr'] === 2000
    && $week4['current_spend_count'] === 2 && $week4['current_spend_details'][0]['allocated_date'] === '2026-10-31',
    'Outlet Budget excludes cancelled SO-FHR and allocates valid spend three days ahead');
verify(request($outletBudgetUrl, '{"include_pb1":true,"budget_percent":40}', 200, $managerCookie)['success'] === 1,
    'Manager can save the PB1 option for their assigned outlet');
$withPb1 = request($outletBudgetUrl, null, 200, $managerCookie);
verify($withPb1['rows'][3]['current_sales'] === 105000 && $withPb1['rows'][3]['last_month_sales'] === 57000
    && $withPb1['rows'][0]['previous_week_sales'] === 57000 && $withPb1['rows'][3]['current_spend'] === 9000,
    'enabling PB1 updates current, previous-month and previous-week omzet while spend is unchanged');

$rows = [];
for ($i = 1; $i <= 21; $i++) {
    $rows[] = ['no' => $i, 'ref_no' => $i <= 2 ? 'Bawang putih' : "Belanja $i", 'category_id' => 3, 'amount' => 7500];
}
$rows[20]['proof_file_path'] = 'uploads/expense_proofs/2026/10/fixture.pdf';
$rows[20]['proof_original_name'] = 'fixture.pdf';
$empty = dailyReport('checktoday');
verify(dailyReport('save', dailyPayload($rows, $empty['revision']))['success'] === 1, 'save 21 expense rows');
$first = dailyReport('checktoday');
verify(count($first['records']) === 21 && count($first['header']) === 1, 'all 21 rows are present under one report');
$clean = $first['records'];
foreach ($clean as $index => &$row) $row['no'] = $index + 1;
unset($row);
$clean[20]['proof_file_path'] = $first['proofs'][0]['file_path'];
$clean[20]['proof_original_name'] = $first['proofs'][0]['original_name'];
$clean[1]['ref_no'] = '';
verify(dailyReport('save', dailyPayload($clean, $first['revision']))['success'] === 1, 'clear and save the duplicate');
$after = dailyReport('checktoday');
verify(count($after['records']) === 20 && $after['records'][0]['ref_no'] === 'Bawang putih', 'only the explicitly cleared row is removed');
verify($after['records'][19]['ref_no'] === 'Belanja 21' && $after['proofs'][0]['row_no'] === 20, 'last expense and attached proof keep their association');
verify(dailyReport('save', dailyPayload($first['records'], $first['revision']), 409)['success'] === 0, 'stale tab cannot restore the cleared row');
$repeat = $after['records'];
$repeat[] = $repeat[0];
verify(dailyReport('save', dailyPayload($repeat, $after['revision']), 409)['success'] === 0, 'same cash ID cannot be saved twice');
$invalid = $after['records'];
$invalid[19]['amount'] = -100;
verify(dailyReport('save', dailyPayload($invalid, $after['revision']), 500)['success'] === 0, 'failed write is reported as a failure');
$safe = dailyReport('checktoday');
verify($safe['revision'] === $after['revision'] && count($safe['records']) === 20, 'failed save rolls back all edits and deletions');
$again = $safe['records'];
foreach ($again as $index => &$row) $row['no'] = $index + 1;
unset($row);
$again[19]['proof_file_path'] = $safe['proofs'][0]['file_path'];
verify(dailyReport('save', dailyPayload($again, $safe['revision']))['success'] === 1, 'latest version can be saved again');
verify(count(dailyReport('checktoday')['records']) === 20, 'repeated save leaves 20 rows');

$statement = "01/11/2026,DEBIT ALPHA,0000,12000,DB,88000\n02/11/2026,DEBIT BETA,0000,12000,DB,76000\n02/11/2026,SETORAN,0000,2000,CR,78000\n";
$first = uploadStatement($statement);
verify($first['success'] === 1 && $first['summary']['auto_saved_inserted'] === 2, 'reconciliation imports two debits and keeps credits out of Income/Expense');
$original = bankReport('getExternalData')['records'];
verify(count($original) === 2, 'two original rows can be read');
$a = $original[0];
$id = $a['cash_id'];
$a['category_id'] = 3;
$a['ref_no'] = 'Gaji yang sudah dikoreksi';
$a['amount'] = 12500;
$a['remarks'] = 'Diedit manual';
$a['cash_date'] = '2026-11-03';
$a['unpaid'] = 1;
$saved = bankReport('saveExternal', ['input' => [$a]]);
verify($saved['success'] === 1 && $saved['updated'] === 1 && $saved['inserted'] === 0, 'save updates bank transaction in place');
$original = bankReport('getExternalData')['records'];
$stored = array_column($original, null, 'cash_id')[$id];
verify(count($original) === 2 && $stored['category_id'] === 3 && $stored['amount'] === 12500 && $stored['ref_no'] === $a['ref_no'] && $stored['remarks'] === $a['remarks'] && $stored['cash_date'] === $a['cash_date'] && $stored['unpaid'] === 1, 'original category, amount, date, description, note, and status persist after reload');
$repeat = uploadStatement(str_replace('DEBIT ALPHA,0000', 'DEBIT  ALPHA,0998', $statement));
verify($repeat['summary']['auto_saved_inserted'] === 0 && $repeat['summary']['auto_saved_existing'] === 2 && count(bankReport('getExternalData')['records']) === 2, 're-upload with changed bank description and branch preserves original IDs');
$preview = uploadStatement("04/11/2026,DEBIT BARU,0000,1000,DB,77000\n", 'income_expense');
verify(count($preview['cash_flow_rows']) === 1, 'new debit can be previewed from Income/Expense');
$adjusted = bankReport('getExternalData', null, '&mode=adjusted')['records'];
$edit = array_column($adjusted, null, 'original_cash_id')[$id];
$edit['category_id'] = 2;
$edit['ref_no'] = 'Khusus adjusted';
$edit['amount'] = 11000;
verify(bankReport('saveExternalAdjusted', ['input' => [$edit]])['success'] === 1, 'adjusted edit saves');
$again = array_column(bankReport('getExternalData', null, '&mode=adjusted')['records'], null, 'original_cash_id')[$id];
verify($again['category_id'] === 2 && $again['ref_no'] === 'Khusus adjusted' && $again['amount'] === 11000, 'adjusted edit persists through original-to-adjusted sync');
verify(array_column(bankReport('getExternalData')['records'], null, 'cash_id')[$id]['category_id'] === 3, 'adjusted edit preserves original values');
$delete = $original[0];
$delete['ref_no'] = '';
verify(bankReport('saveExternal', ['input' => [$delete]])['deleted'] === 1, 'clearing an imported row explicitly deletes it');
$repeat = uploadStatement($statement);
verify($repeat['summary']['auto_saved_inserted'] === 0 && count(bankReport('getExternalData')['records']) === 1, 'deleted debit stays excluded on re-upload');
verify(bankReport('setBcaStatementCloseStatus', ['outlet' => 7, 'period' => '2026-11', 'closed' => 1])['closed'] === 1, 'period closes');
verify(uploadStatement($statement, 'reconciliation', 423, '2026-12')['error'] === 'STATEMENT_PERIOD_CLOSED', 'closed rows reject upload even if a different month is selected');
verify(bankReport('saveExternal', ['input' => $preview['cash_flow_rows']])['success'] === 0, 'closing also blocks a previously previewed import');
verify(request('sync_bca_expenses.php?outlet=7&period=2026-11&user=fixture', '{}')['inserted'] === 0, 'automatic backfill skips a closed period');
$a['amount'] = 12600;
verify(bankReport('saveExternal', ['input' => [$a]])['success'] === 1 && bankReport('getExternalData')['records'][0]['amount'] === 12600, 'editing a recorded debit still works after close');

$adjustedIncome = [
    'no' => 2, 'type' => 'INCOME', 'category_id' => 1, 'ref_no' => 'Income adjusted manual',
    'cash_date' => '2026-11-06', 'amount' => 9000, 'remarks' => 'Fixture'
];
$adjustedExpense = [
    'no' => 3, 'type' => 'EXPENSE', 'category_id' => 2, 'ref_no' => 'Expense adjusted manual',
    'cash_date' => '2026-11-07', 'amount' => 7000, 'unpaid' => 1, 'exclude_from_cashflow_profit' => 1
];
$newAdjusted = bankReport('saveExternalAdjusted', ['input' => [$adjustedIncome, $adjustedExpense, ['amount' => 0]]]);
verify($newAdjusted['success'] === 1 && $newAdjusted['inserted'] === 2,
    'manual income and expense can be added to Adjusted even with the BCA statement closed');
$adjustedOnly = array_column(bankReport('getExternalData', null, '&mode=adjusted')['records'], null, 'ref_no');
$incomeRow = $adjustedOnly[$adjustedIncome['ref_no']];
$expenseRow = $adjustedOnly[$adjustedExpense['ref_no']];
verify($incomeRow['original_cash_id'] === null && $incomeRow['amount'] === 9000
    && $incomeRow['sub_amount'] === 9000 && $incomeRow['tax'] === 0 && $incomeRow['service_charge'] === 0,
    'new adjusted omzet reopens with its subtotal and total and no tax or service charge');
verify($expenseRow['original_cash_id'] === null && $expenseRow['amount'] === 7000
    && $expenseRow['unpaid'] === 1 && $expenseRow['exclude_from_cashflow_profit'] === 1,
    'the adjusted expense retains the entered status and exclusion on first save');
verify(count(bankReport('getExternalData')['records']) === 1
    && !in_array($adjustedExpense['ref_no'], array_column(bankReport('getCashFlowData', null, '&mode=adjusted')['records'], 'ref_no'), true),
    'manual adjusted rows are absent in the original data and excluded rows stay out of the adjusted balance');

$editIncome = array_replace($incomeRow, ['amount' => 8000]);
$retryRow = array_replace($adjustedExpense, ['ref_no' => 'Adjusted retry fixture']);
$outsidePeriod = array_replace($adjustedExpense, ['cash_date' => '2026-12-01']);
$rejected = bankReport('saveExternalAdjusted', ['input' => [$editIncome, $retryRow, $outsidePeriod]]);
verify($rejected['success'] === 0 && strpos($rejected['message'], 'periode') !== false,
    'adjusted rows outside the selected month are rejected with a clear error');
$afterRollback = array_column(bankReport('getExternalData', null, '&mode=adjusted')['records'], null, 'ref_no');
verify(!isset($afterRollback[$retryRow['ref_no']]) && $afterRollback[$adjustedIncome['ref_no']]['amount'] === 9000,
    'a failed adjusted batch rolls back both its new rows and its edits');
verify(bankReport('saveExternalAdjusted', ['input' => [$retryRow]])['inserted'] === 1,
    'retrying a corrected batch saves its new row exactly once');

$manual = [
    'ref_no' => 'Omzet manual fixture', 'cash_date' => '2026-08-21',
    'category_id' => 1, 'payment_id' => 1, 'amount' => 20000
];
$periodQuery = '&outlet=7&date=2026-08&user=fixture';
$save = request('get_reportdata.php?f=saveExternal' . $periodQuery, json_encode(['input' => [$manual]]));
verify($save['success'] === 1 && $save['inserted'] === 1, 'manual omzet saves through Income/Expense');
$summary = request('get_reportdata.php?f=getSummaryData' . $periodQuery);
$omzet = array_column($summary['income'], null, 'category_id')[1];
$channels = array_column($summary['sales_channels'], null, 'payment_name');
verify($omzet['gross_amount'] === 135000 && $omzet['sub_amount'] === 120000 && $omzet['amount'] === 130000,
    'manual omzet increases subtotal, gross and paid omzet alongside POS revenue');
verify($omzet['tax'] === 10000 && $omzet['service_charge'] === 5000 && $omzet['discount'] === 5000,
    'manual omzet adds no PB1, service charge or discounts');
verify($channels['GrabFood']['amount'] === 110000 && $channels['CASH']['amount'] === 20000,
    'Profit summary splits GrabFood and manual cash sales into their own channels');
$xlsx = request('get_reportdata.php?f=downloadCashFlow&variant=pb1_sc' . $periodQuery, null, 200, null, true);
$cells = sheetCells($xlsx, 2);
verify($cells['GrabFood']['D'] === '110000' && $cells['Dine In (Cash)']['D'] === '20000',
    'the Profit XLSX keeps the same channel amounts in column D');
verify($cells['FEE (GRAB)']['E'] === '10000' && $cells['OPERASIONAL']['E'] === '8000',
    'the Profit XLSX places platform fees and operating expenses in column E');
verify($cells['NETT OMZET']['D'] === '105000' && $cells['PROFIT']['D'] === '97000',
    'the PB1 + SC XLSX deducts discounts, service charge, PB1, fees and expenses once');

$adjustedQuery = $periodQuery . '&mode=adjusted';
$endingBalanceUrl = 'get_reportdata.php?f=getCashFlowEndingReconciliation';
$balanceBefore = request($endingBalanceUrl . $adjustedQuery)['system_ending_balance'];
$adjustedCash = request('get_reportdata.php?f=getCashFlowData' . $adjustedQuery)['records'];
$expense = array_column($adjustedCash, null, 'ref_no')['Operasional manual'];
$deleteResult = request('get_reportdata.php?f=deleteAdjustedCashFlowItem' . $adjustedQuery, json_encode($expense));
verify($deleteResult['success'] === 1 && $deleteResult['deleted'] === 1, 'Cash Flow removes an expense from Adjusted');
$afterDelete = request('get_reportdata.php?f=getCashFlowData' . $adjustedQuery)['records'];
verify(!in_array('Operasional manual', array_column($afterDelete, 'ref_no'), true),
    'the deleted expense stays out when the adjusted report reloads');
$originalSummary = request('get_reportdata.php?f=getSummaryData' . $periodQuery);
$adjustedSummary = request('get_reportdata.php?f=getSummaryData' . $adjustedQuery);
verify(array_sum(array_column($originalSummary['expense'], 'amount')) === 8000
    && array_sum(array_column($adjustedSummary['expense'], 'amount')) === 0,
    'adjusted totals reflect removal while the original expense stays recorded');
$balanceAfter = request($endingBalanceUrl . $adjustedQuery)['system_ending_balance'];
verify($balanceAfter - $balanceBefore === 8000, 'adjusted ending balance increases by the removed expense amount');

$ingredientPeriod = '&outlet=7&date=2026-10&user=fixture';
$ingredientAdjustedPeriod = $ingredientPeriod . '&mode=adjusted';
$ingredientBalance = request($endingBalanceUrl . $ingredientAdjustedPeriod)['system_ending_balance'];
$adjustment = [
    'type' => 'EXPENSE', 'category_id' => 6, 'ref_no' => 'Koreksi bahan baku fixture',
    'cash_date' => '2026-10-31', 'amount' => '-25000'
];
$adjustmentSave = 'get_reportdata.php?f=saveExternalAdjusted' . $ingredientPeriod;
$saved = request($adjustmentSave, json_encode(['input' => [$adjustment]]));
verify($saved['success'] === 1 && $saved['inserted'] === 1, 'Adjusted saves a new negative raw material expense');
$review = request('get_reportdata.php?f=getExternalData' . $ingredientAdjustedPeriod);
verify(array_column($review['records'], 'amount', 'ref_no')[$adjustment['ref_no']] === -25000,
    'the adjustment retains its minus sign after a reload');
$categorySummary = 'get_reportdata.php?f=getSummaryData';
$ingredients = array_column(request($categorySummary . $ingredientAdjustedPeriod)['expense'], 'amount', 'category_id');
$originalIngredients = array_column(request($categorySummary . $ingredientPeriod)['expense'], 'amount', 'category_id');
verify($ingredients[6] === 75000 && $originalIngredients[6] === 100000,
    'the negative expense reduces BAHAN BAKU only in Adjusted');
verify(request($endingBalanceUrl . $ingredientAdjustedPeriod)['system_ending_balance'] - $ingredientBalance === 25000,
    'the negative expense increases the adjusted ending balance by the correction amount');
foreach ([0, 'invalid'] as $invalidAmount) {
    $invalid = array_replace($adjustment, ['amount' => $invalidAmount]);
    verify(request($adjustmentSave, json_encode(['input' => [$invalid]]))['success'] === 0,
        'the adjusted endpoint still rejects a new expense with invalid quantity ' . $invalidAmount);
}

if (getenv('RollRock_TEST_PDF') === '1') {
    $pdf = textPdf([
        'No. Rekening: 12345',
        'Periode: 01/09/2026 - 30/09/2026',
        '01/09/2026 BELANJA FIXTURE 0000 12,000.00 DB 88,000.00',
        '02/09/2026 SETORAN FIXTURE 0000 2,000.00 CR 90,000.00'
    ]);
    $form = [
        'file' => new CURLStringFile($pdf, 'statement-fixture.pdf', 'application/pdf'),
        'outlet' => 56, 'period' => '2026-09', 'import_mode' => 'reconciliation', 'user' => 'fixture'
    ];
    $pdfImport = request('import_bca_csv.php', $form);
    verify($pdfImport['success'] === 1 && $pdfImport['summary']['auto_saved_inserted'] === 1,
        'a text PDF statement imports its debit and keeps its credit out of Income/Expense');
    verify(request('import_bca_csv.php', $form)['summary']['auto_saved_inserted'] === 0,
        're-uploading the same PDF does not duplicate expenses');
} else {
    echo "SKIP: PDF extraction (set RollRock_TEST_PDF=1 with a PDF extractor installed)\n";
}
