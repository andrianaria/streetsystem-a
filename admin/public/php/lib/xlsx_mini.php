<?php
// Lightweight XLSX writer (no external dependencies).
// Supports simple multi-sheet exports, shared strings, styles, formulas, merges, and column widths.

function ss_xml_escape($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function ss_xlsx_col_letter($n) {
    $s = '';
    while ($n > 0) {
        $m = ($n - 1) % 26;
        $s = chr(65 + $m) . $s;
        $n = intval(($n - 1) / 26);
    }
    return $s;
}

function ss_xlsx_style_definitions() {
    $fonts = [
        '<font><sz val="11"/><color rgb="FF1F2937"/><name val="Calibri"/><family val="2"/></font>',
        '<font><b/><sz val="18"/><color rgb="FF0F172A"/><name val="Calibri"/><family val="2"/></font>',
        '<font><b/><sz val="12"/><color rgb="FF0F172A"/><name val="Calibri"/><family val="2"/></font>',
        '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>',
        '<font><b/><sz val="13"/><color rgb="FF0F172A"/><name val="Calibri"/><family val="2"/></font>',
        '<font><b/><sz val="11"/><color rgb="FF2563EB"/><name val="Calibri"/><family val="2"/></font>',
        '<font><i/><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/><family val="2"/></font>',
        '<font><b/><sz val="11"/><color rgb="FF7F1D1D"/><name val="Calibri"/><family val="2"/></font>',
    ];

    $fills = [
        '<fill><patternFill patternType="none"/></fill>',
        '<fill><patternFill patternType="gray125"/></fill>',
        '<fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/><bgColor rgb="FFEFF6FF"/></patternFill></fill>',
        '<fill><patternFill patternType="solid"><fgColor rgb="FF1D4ED8"/><bgColor rgb="FF1D4ED8"/></patternFill></fill>',
        '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor rgb="FFF8FAFC"/></patternFill></fill>',
        '<fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/><bgColor rgb="FFDBEAFE"/></patternFill></fill>',
        '<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/><bgColor rgb="FFFEE2E2"/></patternFill></fill>',
        '<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/><bgColor rgb="FFDCFCE7"/></patternFill></fill>',
        '<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/><bgColor rgb="FFFEF3C7"/></patternFill></fill>',
    ];

    $border = '<border>'
        .'<left style="thin"><color rgb="FFE2E8F0"/></left>'
        .'<right style="thin"><color rgb="FFE2E8F0"/></right>'
        .'<top style="thin"><color rgb="FFE2E8F0"/></top>'
        .'<bottom style="thin"><color rgb="FFE2E8F0"/></bottom>'
        .'<diagonal/>'
        .'</border>';
    $borders = [
        '<border><left/><right/><top/><bottom/><diagonal/></border>',
        $border,
    ];

    $cellXfs = [
        '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>', // 0 default
        '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>', // 1 title
        '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>', // 2 subtitle
        '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>', // 3 label card
        '<xf numFmtId="4" fontId="4" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1"/>', // 4 big currency
        '<xf numFmtId="10" fontId="0" fillId="2" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyNumberFormat="1"/>', // 5 percent card
        '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>', // 6 section
        '<xf numFmtId="0" fontId="2" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>', // 7 table header
        '<xf numFmtId="4" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyNumberFormat="1"/>', // 8 currency
        '<xf numFmtId="10" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyNumberFormat="1"/>', // 9 percent
        '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>', // 10 text bordered
        '<xf numFmtId="0" fontId="2" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>', // 11 total label
        '<xf numFmtId="4" fontId="2" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1"/>', // 12 total currency
        '<xf numFmtId="10" fontId="2" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1"/>', // 13 total percent
        '<xf numFmtId="0" fontId="6" fillId="0" borderId="0" xfId="0" applyFont="1"/>', // 14 note
        '<xf numFmtId="0" fontId="5" fillId="0" borderId="0" xfId="0" applyFont="1"/>', // 15 accent
        '<xf numFmtId="22" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyNumberFormat="1"/>', // 16 datetime
        '<xf numFmtId="0" fontId="7" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"/>', // 17 maroon bordered text
        '<xf numFmtId="167" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyNumberFormat="1"/>', // 18 plain number
        '<xf numFmtId="167" fontId="2" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1"/>', // 19 total plain number
        '<xf numFmtId="0" fontId="7" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>', // 20 restock status
        '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>', // 21 safe status
        '<xf numFmtId="0" fontId="5" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>', // 22 metadata label
    ];

    $styleMap = [
        'default' => 0,
        'title' => 1,
        'subtitle' => 2,
        'card_label' => 3,
        'card_currency' => 4,
        'card_percent' => 5,
        'section' => 6,
        'header' => 7,
        'currency' => 8,
        'percent' => 9,
        'text' => 10,
        'total_label' => 11,
        'total_currency' => 12,
        'total_percent' => 13,
        'note' => 14,
        'accent' => 15,
        'datetime' => 16,
        'maroon' => 17,
        'plain_number' => 18,
        'total_plain_number' => 19,
        'restock' => 20,
        'safe' => 21,
        'metadata' => 22,
    ];

    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<numFmts count="4">'
        .'<numFmt numFmtId="164" formatCode="&quot;Rp.&quot;#,##0.00;[Red](&quot;Rp.&quot;#,##0.00)"/>'
        .'<numFmt numFmtId="165" formatCode="0.00%"/>'
        .'<numFmt numFmtId="166" formatCode="yyyy-mm-dd hh:mm:ss"/>'
        .'<numFmt numFmtId="167" formatCode="#,##0;[Red](#,##0)"/>'
        .'</numFmts>'
        .'<fonts count="'.count($fonts).'">'.implode('', $fonts).'</fonts>'
        .'<fills count="'.count($fills).'">'.implode('', $fills).'</fills>'
        .'<borders count="'.count($borders).'">'.implode('', $borders).'</borders>'
        .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        .'<cellXfs count="'.count($cellXfs).'">'
        .str_replace(['numFmtId="4"', 'numFmtId="10"', 'numFmtId="22"'], ['numFmtId="164"', 'numFmtId="165"', 'numFmtId="166"'], implode('', $cellXfs))
        .'</cellXfs>'
        .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        .'</styleSheet>';

    return [
        'xml' => $stylesXml,
        'map' => $styleMap,
    ];
}

function ss_xlsx_cell_payload($cell) {
    if (is_array($cell)) {
        return [
            'value' => array_key_exists('value', $cell) ? $cell['value'] : '',
            'type' => isset($cell['type']) ? $cell['type'] : null,
            'style' => isset($cell['style']) ? $cell['style'] : 'default',
        ];
    }
    return [
        'value' => $cell,
        'type' => null,
        'style' => 'default',
    ];
}

function ss_xlsx_cell($value, $style = 'default', $type = null) {
    $cell = [
        'value' => $value,
        'style' => $style,
    ];
    if ($type !== null) {
        $cell['type'] = $type;
    }
    return $cell;
}

function ss_xlsx_render_sheet($sheet, &$shared, &$sharedIndex, $styleMap) {
    $addShared = function($val) use (&$shared, &$sharedIndex) {
        $key = (string)$val;
        if (isset($sharedIndex[$key])) return $sharedIndex[$key];
        $idx = count($shared);
        $shared[] = $key;
        $sharedIndex[$key] = $idx;
        return $idx;
    };

    $sheetRowsXml = '';
    $maxCols = 0;
    $rowIndex = 0;
    foreach ($sheet['rows'] as $row) {
        $rowIndex++;
        $cellsXml = '';
        $colIndex = 0;
        $rowCellCount = 0;
        foreach ($row as $cellRaw) {
            $colIndex++;
            $rowCellCount = $colIndex;
            $cell = ss_xlsx_cell_payload($cellRaw);
            $ref = ss_xlsx_col_letter($colIndex) . $rowIndex;
            $styleId = isset($styleMap[$cell['style']]) ? $styleMap[$cell['style']] : 0;
            $styleAttr = $styleId > 0 ? ' s="'.$styleId.'"' : '';
            $value = $cell['value'];
            $type = $cell['type'];
            if ($type === 'formula') {
                $cellsXml .= '<c r="'.$ref.'"'.$styleAttr.'><f>'.ss_xml_escape($value).'</f></c>';
            } else if ($type === 'number' || is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value))) {
                $cellsXml .= '<c r="'.$ref.'"'.$styleAttr.'><v>'.ss_xml_escape($value === '' ? 0 : $value).'</v></c>';
            } else if ($type === 'datetime') {
                $cellsXml .= '<c r="'.$ref.'"'.$styleAttr.'><v>'.ss_xml_escape($value).'</v></c>';
            } else if ($value !== null && $value !== '') {
                $si = $addShared($value);
                $cellsXml .= '<c r="'.$ref.'" t="s"'.$styleAttr.'><v>'.$si.'</v></c>';
            } else if ($styleId > 0) {
                $cellsXml .= '<c r="'.$ref.'"'.$styleAttr.'/>';
            }
        }
        $maxCols = max($maxCols, $rowCellCount);
        $sheetRowsXml .= '<row r="'.$rowIndex.'">'.$cellsXml.'</row>';
    }

    $colsXml = '';
    if (!empty($sheet['cols'])) {
        $colsXml = '<cols>';
        foreach ($sheet['cols'] as $index => $width) {
            $colNo = $index + 1;
            $colsXml .= '<col min="'.$colNo.'" max="'.$colNo.'" width="'.ss_xml_escape($width).'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';
    }

    $mergeXml = '';
    if (!empty($sheet['merges'])) {
        $mergeXml = '<mergeCells count="'.count($sheet['merges']).'">';
        foreach ($sheet['merges'] as $range) {
            $mergeXml .= '<mergeCell ref="'.ss_xml_escape($range).'"/>';
        }
        $mergeXml .= '</mergeCells>';
    }

    $autoFilterXml = '';
    if (!empty($sheet['autofilter'])) {
        $autoFilterXml = '<autoFilter ref="'.ss_xml_escape($sheet['autofilter']).'"/>';
    }

    $freezeXml = '';
    if (!empty($sheet['freeze'])) {
        $freezeXml = '<sheetViews><sheetView workbookViewId="0">'
            .'<pane ySplit="'.intval($sheet['freeze']).'" topLeftCell="A'.(intval($sheet['freeze']) + 1).'" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews>';
    }

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        .$freezeXml
        .$colsXml
        .'<sheetData>'.$sheetRowsXml.'</sheetData>'
        .$autoFilterXml
        .$mergeXml
        .'</worksheet>';
}

function ss_xlsx_write_workbook($destPath, $sheets) {
    $dir = dirname($destPath);
    if (!is_dir($dir) || !is_writable($dir)) {
        if (!function_exists('ss_ensure_directory') || !ss_ensure_directory($dir)) {
            throw new Exception('Failed to prepare writable directory: ' . $dir);
        }
    }

    $zip = null;
    $zipEntries = [];
    $forcePhpZip = getenv('RollRock_FORCE_PHP_ZIP') === '1';
    if (class_exists('ZipArchive') && !$forcePhpZip) {
        $zip = new ZipArchive();
        if ($zip->open($destPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Failed to open zip: ' . $destPath);
        }
    }
    $addEntry = function ($name, $contents) use (&$zip, &$zipEntries) {
        if ($zip instanceof ZipArchive) {
            $zip->addFromString($name, $contents);
        } else {
            $zipEntries[$name] = $contents;
        }
    };

    $styles = ss_xlsx_style_definitions();
    $styleMap = $styles['map'];
    $shared = [];
    $sharedIndex = [];

    $sheetXmlList = [];
    $sheetEntries = [];
    $workbookRels = [];
    $contentTypeOverrides = [
        '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>',
        '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>',
        '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>',
    ];

    $sheetId = 0;
    foreach ($sheets as $sheet) {
        $sheetId++;
        $sheetXmlList[$sheetId] = ss_xlsx_render_sheet($sheet, $shared, $sharedIndex, $styleMap);
        $sheetTitle = isset($sheet['title']) ? $sheet['title'] : ('Sheet ' . $sheetId);
        $sheetEntries[] = '<sheet name="'.ss_xml_escape($sheetTitle).'" sheetId="'.$sheetId.'" r:id="rId'.$sheetId.'"/>';
        $workbookRels[] = '<Relationship Id="rId'.$sheetId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$sheetId.'.xml"/>';
        $contentTypeOverrides[] = '<Override PartName="/xl/worksheets/sheet'.$sheetId.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }

    $sharedStringsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($shared).'" uniqueCount="'.count($shared).'">';
    foreach ($shared as $s) {
        $sharedStringsXml .= '<si><t>'.ss_xml_escape($s).'</t></si>';
    }
    $sharedStringsXml .= '</sst>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        .'<sheets>'.implode('', $sheetEntries).'</sheets>'
        .'</workbook>';

    $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        .'</Relationships>';

    $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        .implode('', $workbookRels)
        .'<Relationship Id="rId'.($sheetId + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
        .'<Relationship Id="rId'.($sheetId + 2).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        .'</Relationships>';

    $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        .'<Default Extension="xml" ContentType="application/xml"/>'
        .implode('', $contentTypeOverrides)
        .'</Types>';

    $addEntry('[Content_Types].xml', $contentTypesXml);
    $addEntry('_rels/.rels', $relsXml);
    $addEntry('xl/workbook.xml', $workbookXml);
    $addEntry('xl/_rels/workbook.xml.rels', $workbookRelsXml);
    foreach ($sheetXmlList as $sheetNo => $sheetXml) {
        $addEntry('xl/worksheets/sheet'.$sheetNo.'.xml', $sheetXml);
    }
    $addEntry('xl/sharedStrings.xml', $sharedStringsXml);
    $addEntry('xl/styles.xml', $styles['xml']);

    if ($zip instanceof ZipArchive) {
        $zip->close();
    } else {
        ss_xlsx_write_zip_without_extension($destPath, $zipEntries);
    }
}

/**
 * Minimal ZIP writer for XLSX exports on hosts without ext-zip.
 * XLSX is an XML package in a ZIP container, so this is enough for the
 * generated workbook parts without adding a third-party dependency.
 */
function ss_xlsx_write_zip_without_extension($destPath, $entries) {
    $handle = @fopen($destPath, 'wb');
    if (!$handle) {
        throw new Exception('Failed to open zip: ' . $destPath);
    }

    $centralDirectory = '';
    $offset = 0;
    $timestamp = getdate();
    $dosTime = (($timestamp['hours'] & 0x1f) << 11) | (($timestamp['minutes'] & 0x3f) << 5) | intdiv($timestamp['seconds'], 2);
    $dosDate = ((max(1980, $timestamp['year']) - 1980) << 9) | (($timestamp['mon'] & 0x0f) << 5) | ($timestamp['mday'] & 0x1f);

    foreach ($entries as $name => $contents) {
        $name = (string)$name;
        $contents = (string)$contents;
        $compressed = function_exists('gzdeflate') ? gzdeflate($contents, 9) : false;
        $method = $compressed === false ? 0 : 8;
        $payload = $compressed === false ? $contents : $compressed;
        $crc = crc32($contents);
        $compressedSize = strlen($payload);
        $uncompressedSize = strlen($contents);
        $nameLength = strlen($name);

        $localHeader = pack(
            'VvvvvvVVVvv',
            0x04034b50, 20, 0, $method, $dosTime, $dosDate,
            $crc, $compressedSize, $uncompressedSize, $nameLength, 0
        );
        fwrite($handle, $localHeader . $name . $payload);

        $centralDirectory .= pack(
            'VvvvvvvVVVvvvvvVV',
            0x02014b50, 20, 20, 0, $method, $dosTime, $dosDate,
            $crc, $compressedSize, $uncompressedSize, $nameLength, 0, 0, 0, 0, 0, $offset
        ) . $name;
        $offset += strlen($localHeader) + $nameLength + $compressedSize;
    }

    $centralOffset = $offset;
    fwrite($handle, $centralDirectory);
    $centralSize = strlen($centralDirectory);
    $entryCount = count($entries);
    fwrite($handle, pack(
        'VvvvvVVv',
        0x06054b50, 0, 0, $entryCount, $entryCount, $centralSize, $centralOffset, 0
    ));
    fclose($handle);
}

function ss_xlsx_write_file($destPath, $sheetName, $rows, $options = []) {
    $sheet = [
        'title' => $sheetName,
        'rows' => $rows,
    ];
    foreach (['cols', 'freeze', 'merges', 'autofilter'] as $option) {
        if (array_key_exists($option, $options)) {
            $sheet[$option] = $options[$option];
        }
    }
    return ss_xlsx_write_workbook($destPath, [
        $sheet
    ]);
}
