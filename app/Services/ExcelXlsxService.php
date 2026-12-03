<?php

namespace App\Services;

use InvalidArgumentException;
use ZipArchive;

class ExcelXlsxService
{
    /**
     * Build a real OpenXML Excel (.xlsx) workbook binary with frozen styled header row
     * and optional QC PASS/ERROR row highlighting.
     */
    public function generateWorkbookBinary(array $headers, array $rows, array $options = []): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('PHP ZipArchive extension is required for Excel generation.');
        }

        $sheetName = preg_replace('/[\\\\\/\?\*\[\]:]/', '-', (string) ($options['sheet_name'] ?? 'Catalog Template'));
        $sheetName = mb_substr(trim($sheetName) ?: 'Catalog', 0, 31);

        $tmpFile = tempnam(sys_get_temp_dir(), 'rl_xlsx_');
        @unlink($tmpFile);
        $xlsxPath = $tmpFile . '.xlsx';

        $zip = new ZipArchive();
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new InvalidArgumentException('Could not initialize Excel workbook archive.');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($sheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->buildSheetXml(
            $headers,
            $rows,
            is_array($options['error_cells_by_row'] ?? null) ? $options['error_cells_by_row'] : null
        ));
        $zip->close();

        $binary = (string) @file_get_contents($xlsxPath);
        @unlink($xlsxPath);

        return $binary;
    }

    /**
     * Parse and strictly validate a genuine .xlsx Excel workbook.
     * Rejects non-zip files, renamed CSVs/PDFs, or missing worksheet XMLs.
     *
     * @return array{headers: array<int, string>, source_columns: array<int, string>, rows: array<int, array{row_number: int, data: array<string, string>}>}
     */
    public function parseWorkbookRows(string $filePath): array
    {
        if (! is_readable($filePath) || filesize($filePath) < 30) {
            throw new InvalidArgumentException('Invalid or empty Excel (.xlsx) file.');
        }

        $sig = @file_get_contents($filePath, false, null, 0, 4);
        if ($sig !== "PK\x03\x04") {
            throw new InvalidArgumentException('Only genuine Excel (.xlsx) files are allowed. Other formats (CSV, TXT, PDF, etc.) are not permitted.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new InvalidArgumentException('Unable to open Excel (.xlsx) workbook. Please upload a valid .xlsx file.');
        }

        try {
            $contentTypes = $zip->getFromName('[Content_Types].xml');
            $workbookXmlStr = $zip->getFromName('xl/workbook.xml');
            if ($contentTypes === false || $workbookXmlStr === false) {
                throw new InvalidArgumentException('Invalid Excel structure: missing OOXML workbook metadata. Only .xlsx format is allowed.');
            }

            $sharedStrings = $this->parseSharedStrings($zip->getFromName('xl/sharedStrings.xml'));
            $sheetPath = $this->resolveFirstWorksheetPath($zip, $workbookXmlStr);
            $sheetXmlStr = $zip->getFromName($sheetPath);
            if ($sheetXmlStr === false) {
                throw new InvalidArgumentException('Invalid Excel workbook: worksheet data could not be found.');
            }

            $sheetXml = @simplexml_load_string($sheetXmlStr);
            if ($sheetXml === false) {
                throw new InvalidArgumentException('Corrupted Excel worksheet XML.');
            }

            $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $sheetXml->registerXPathNamespace('m', $ns);
            $sheetData = $sheetXml->children($ns)->sheetData ?? $sheetXml->sheetData;
            if (! $sheetData) {
                throw new InvalidArgumentException('Uploaded Excel sheet has no data rows.');
            }

            $headerRow = null;
            $rawRows = [];

            foreach ($sheetData->row as $rowEl) {
                $rowAttrs = $rowEl->attributes();
                $rowNum = isset($rowAttrs['r']) ? (int) $rowAttrs['r'] : ($headerRow === null ? 1 : count($rawRows) + 2);

                $cellsByCol = [];
                $fallbackColIdx = 0;
                foreach ($rowEl->c as $cellEl) {
                    $cAttrs = $cellEl->attributes();
                    $ref = (string) ($cAttrs['r'] ?? '');
                    $colIdx = $ref !== '' ? $this->columnLettersToIndex($ref) : $fallbackColIdx;
                    $fallbackColIdx = $colIdx + 1;

                    $cellsByCol[$colIdx] = $this->extractCellValue($cellEl, (string) ($cAttrs['t'] ?? ''), $sharedStrings);
                }

                if ($headerRow === null) {
                    if (empty($cellsByCol)) {
                        continue;
                    }
                    $maxCol = max(array_keys($cellsByCol));
                    $headerRow = [];
                    for ($c = 0; $c <= $maxCol; $c++) {
                        $h = trim((string) ($cellsByCol[$c] ?? ''));
                        $h = preg_replace('/^\xEF\xBB\xBF/', '', $h);
                        $headerRow[$c] = strtolower($h);
                    }
                    continue;
                }

                $assoc = [];
                $hasAnyData = false;
                foreach ($headerRow as $colIdx => $colKey) {
                    if ($colKey === '' || in_array($colKey, ['qc_status', 'qc_error_cells', 'qc_errors'], true)) {
                        continue;
                    }
                    $val = trim((string) ($cellsByCol[$colIdx] ?? ''));
                    $assoc[$colKey] = $val;
                    if ($val !== '') {
                        $hasAnyData = true;
                    }
                }

                if ($hasAnyData) {
                    $rawRows[] = [
                        'row_number' => $rowNum,
                        'data' => $assoc,
                    ];
                }
            }

            if ($headerRow === null) {
                throw new InvalidArgumentException('Uploaded Excel workbook has no header row.');
            }

            $sourceColumns = array_values(array_filter(
                $headerRow,
                fn (string $k) => $k !== '' && ! in_array($k, ['qc_status', 'qc_error_cells', 'qc_errors'], true)
            ));

            return [
                'headers' => array_values($headerRow),
                'source_columns' => $sourceColumns,
                'rows' => $rawRows,
            ];
        } finally {
            $zip->close();
        }
    }

    protected function resolveFirstWorksheetPath(ZipArchive $zip, string $workbookXmlStr): string
    {
        $wb = @simplexml_load_string($workbookXmlStr);
        if ($wb !== false) {
            $wb->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $wb->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $sheets = $wb->xpath('//m:sheets/m:sheet');
            if ($sheets && isset($sheets[0])) {
                $rAttrs = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $rid = (string) ($rAttrs['id'] ?? '');
                $relsStr = $zip->getFromName('xl/_rels/workbook.xml.rels');
                if ($rid !== '' && $relsStr !== false) {
                    $relsXml = @simplexml_load_string($relsStr);
                    if ($relsXml !== false) {
                        foreach ($relsXml->Relationship as $rel) {
                            $attrs = $rel->attributes();
                            if ((string) ($attrs['Id'] ?? '') === $rid) {
                                $target = ltrim((string) ($attrs['Target'] ?? ''), '/');
                                if (! str_starts_with($target, 'xl/')) {
                                    $target = 'xl/' . $target;
                                }

                                return $target;
                            }
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    protected function parseSharedStrings(string|false $xmlStr): array
    {
        if ($xmlStr === false || $xmlStr === '') {
            return [];
        }
        $xml = @simplexml_load_string($xmlStr);
        if ($xml === false) {
            return [];
        }
        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $combined = '';
                foreach ($si->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }
                $strings[] = $combined;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    protected function extractCellValue(\SimpleXMLElement $cellEl, string $type, array $sharedStrings): string
    {
        if ($type === 'inlineStr') {
            if (isset($cellEl->is->t)) {
                return (string) $cellEl->is->t;
            }
            if (isset($cellEl->is->r)) {
                $combined = '';
                foreach ($cellEl->is->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }

                return $combined;
            }

            return '';
        }

        if ($type === 's') {
            $idx = (int) ((string) ($cellEl->v ?? -1));

            return (string) ($sharedStrings[$idx] ?? '');
        }

        if ($type === 'b') {
            return ((string) ($cellEl->v ?? '0')) === '1' ? 'yes' : 'no';
        }

        return (string) ($cellEl->v ?? '');
    }

    protected function columnLettersToIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Za-z]+)/', $cellRef, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    public function columnLetterForIndex(int $index): string
    {
        return $this->indexToColumnLetters($index);
    }

    protected function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem) . $letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }

    protected function xmlEscape(string $val): string
    {
        // Remove XML 1.0 invalid control characters
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $val) ?? $val;

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    protected function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    protected function buildWorkbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $this->xmlEscape($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    protected function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    protected function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF065F46"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="5">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF2E4F3E"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFD9CBB8"/></left><right style="thin"><color rgb="FFD9CBB8"/></right><top style="thin"><color rgb="FFD9CBB8"/></top><bottom style="thin"><color rgb="FFD9CBB8"/></bottom></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    protected function buildSheetXml(array $headers, array $rows, ?array $errorCellsByRow = null): string
    {
        $colXml = '<cols>';
        foreach ($headers as $cIdx => $h) {
            $key = strtolower(trim((string) $h));
            $width = match (true) {
                str_contains($key, 'error'), str_contains($key, 'description'), str_contains($key, 'url') => 38,
                in_array($key, ['name', 'highlights', 'shipping_info'], true) => 28,
                in_array($key, ['sku', 'client_sku', 'brand_name', 'qc_status'], true) => 18,
                default => 14,
            };
            $colNum = $cIdx + 1;
            $colXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $width . '" customWidth="1"/>';
        }
        $colXml .= '</cols>';

        $xmlRows = '';

        // Row 1: Header row (style 1)
        $xmlRows .= '<row r="1" ht="24" customHeight="1">';
        foreach ($headers as $cIdx => $h) {
            $ref = $this->indexToColumnLetters($cIdx) . '1';
            $xmlRows .= '<c r="' . $ref . '" s="1" t="inlineStr"><is><t xml:space="preserve">'
                . $this->xmlEscape((string) $h)
                . '</t></is></c>';
        }
        $xmlRows .= '</row>';

        $normalizedHeaders = array_map(fn ($h) => strtolower(trim((string) $h)), $headers);
        $qcStatusColIdx = array_search('qc_status', $normalizedHeaders, true);
        $qcErrorCellsColIdx = array_search('qc_error_cells', $normalizedHeaders, true);
        $qcErrorsColIdx = array_search('qc_errors', $normalizedHeaders, true);

        foreach ($rows as $rIdx => $rowValues) {
            $rowNum = $rIdx + 2;
            $isErrorRow = $qcStatusColIdx !== false && strtoupper((string) ($rowValues[$qcStatusColIdx] ?? '')) === 'ERROR';
            $isPassRow = $qcStatusColIdx !== false && strtoupper((string) ($rowValues[$qcStatusColIdx] ?? '')) === 'PASS';
            $rowErrorKeys = is_array($errorCellsByRow[$rIdx] ?? null)
                ? array_map(fn ($k) => strtolower(trim((string) $k)), $errorCellsByRow[$rIdx])
                : null;

            $xmlRows .= '<row r="' . $rowNum . '">';
            foreach ($headers as $cIdx => $h) {
                $hKey = $normalizedHeaders[$cIdx] ?? '';
                $ref = $this->indexToColumnLetters($cIdx) . $rowNum;
                $rawVal = $rowValues[$cIdx] ?? '';
                $style = '0';
                $isQcMetaCol = ($cIdx === $qcStatusColIdx || $cIdx === $qcErrorCellsColIdx || $cIdx === $qcErrorsColIdx);
                if ($isErrorRow) {
                    if ($rowErrorKeys === null) {
                        $style = '2';
                    } elseif ($isQcMetaCol || in_array($hKey, $rowErrorKeys, true)) {
                        $style = '2';
                    }
                } elseif ($isPassRow && $isQcMetaCol) {
                    $style = '3';
                }

                if ($rawVal !== '' && $rawVal !== null && (is_int($rawVal) || is_float($rawVal))) {
                    $xmlRows .= '<c r="' . $ref . '" s="' . $style . '" t="n"><v>' . $rawVal . '</v></c>';
                } else {
                    $str = (string) ($rawVal ?? '');
                    $xmlRows .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
                        . $this->xmlEscape($str)
                        . '</t></is></c>';
                }
            }
            $xmlRows .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . $colXml
            . '<sheetData>' . $xmlRows . '</sheetData>'
            . '</worksheet>';
    }
}
