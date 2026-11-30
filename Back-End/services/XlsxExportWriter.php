<?php

class XlsxExportWriter
{
    private const STYLE_TEXT = 0;
    private const STYLE_HEADER = 1;
    private const STYLE_CENTER_TEXT = 2;
    private const STYLE_CURRENCY = 3;
    private const STYLE_DECIMAL = 4;
    private const STYLE_TOTAL_TEXT = 5;
    private const STYLE_TOTAL_CURRENCY = 6;
    private const STYLE_TOTAL_DECIMAL = 7;

    /**
     * Xuất file .xlsx có định dạng cột, tiêu đề, viền bảng, số tiền (#,##0) và freeze header.
     *
     * @param array{
     *   sheetName?: string,
     *   columnFormats?: array<int, string>,
     *   totalsRow?: array<int, mixed>|null
     * } $options
     */
    public function write(string $path, array $headers, array $rows, array $options = []): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Backend cần bật PHP extension zip để xuất file .xlsx');
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Không thể tạo file Excel');
        }

        $sheetName = $this->sanitizeSheetName((string) ($options['sheetName'] ?? 'Sheet1'));
        $columnFormats = $options['columnFormats'] ?? [];
        $totalsRow = $options['totalsRow'] ?? null;

        try {
            $this->addPart($zip, '[Content_Types].xml', $this->contentTypes());
            $this->addPart($zip, '_rels/.rels', $this->rootRelationships());
            $this->addPart($zip, 'xl/workbook.xml', $this->workbook($sheetName));
            $this->addPart($zip, 'xl/_rels/workbook.xml.rels', $this->workbookRelationships());
            $this->addPart($zip, 'xl/styles.xml', $this->styles());
            $this->addPart($zip, 'xl/worksheets/sheet1.xml', $this->worksheet($headers, $rows, $columnFormats, $totalsRow));
        } catch (Throwable $e) {
            $zip->close();
            throw $e;
        }

        if (!$zip->close()) {
            throw new RuntimeException('Không thể hoàn tất file Excel');
        }
    }

    private function addPart(ZipArchive $zip, string $name, string $contents): void
    {
        if (!$zip->addFromString($name, $contents)) {
            throw new RuntimeException("Không thể ghi thành phần Excel: {$name}");
        }
    }

    private function sanitizeSheetName(string $name): string
    {
        $clean = str_replace(['\\', '/', '?', '*', '[', ']', ':'], '-', trim($name));
        if ($clean === '') {
            return 'Sheet1';
        }
        return mb_substr($clean, 0, 31, 'UTF-8');
    }

    private function worksheet(array $headers, array $rows, array $columnFormats, ?array $totalsRow): string
    {
        $headers = array_values($headers);
        $colCount = count($headers);
        $widths = $this->calculateColumnWidths($headers, $rows, $totalsRow, $columnFormats);

        $colsXml = '<cols>';
        foreach ($widths as $idx => $width) {
            $colNum = $idx + 1;
            $colsXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $width . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $xmlRows = [];
        $xmlRows[] = $this->rowXml(1, $headers, $columnFormats, true, false, 26);

        $rowNumber = 2;
        foreach ($rows as $row) {
            $xmlRows[] = $this->rowXml($rowNumber, array_values($row), $columnFormats, false, false, 21);
            $rowNumber++;
        }

        $lastDataRow = max(1, $rowNumber - 1);
        if (is_array($totalsRow) && $totalsRow !== []) {
            $xmlRows[] = $this->rowXml($rowNumber, array_values($totalsRow), $columnFormats, false, true, 23);
        }

        $autoFilter = '';
        if ($colCount > 0) {
            $lastCol = $this->columnName($colCount);
            $autoFilter = '<autoFilter ref="A1:' . $lastCol . $lastDataRow . '"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="1" topLeftCell="A2" activeCell="A2" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . $colsXml
            . '<sheetData>' . implode('', $xmlRows) . '</sheetData>'
            . $autoFilter
            . '</worksheet>';
    }

    private function calculateColumnWidths(array $headers, array $rows, ?array $totalsRow, array $columnFormats): array
    {
        $widths = [];
        foreach ($headers as $idx => $header) {
            $widths[$idx] = mb_strlen((string) $header, 'UTF-8') + 4;
        }

        $allRows = $rows;
        if (is_array($totalsRow) && $totalsRow !== []) {
            $allRows[] = $totalsRow;
        }

        foreach ($allRows as $row) {
            foreach (array_values($row) as $idx => $value) {
                $len = $this->displayLength($value, $columnFormats[$idx] ?? null);
                $widths[$idx] = max($widths[$idx] ?? 12, $len);
            }
        }

        foreach ($widths as $idx => $w) {
            $widths[$idx] = (int) min(44, max(12, $w + 4));
        }
        return $widths;
    }

    private function displayLength($value, ?string $format): int
    {
        if (is_int($value) || is_float($value)) {
            $num = (float) $value;
            if ($format === 'currency' || ($format === null && abs($num) >= 1000)) {
                return strlen(number_format((int) round($num), 0, '.', ','));
            }
            return strlen((string) round($num, 2));
        }
        return mb_strlen((string) $value, 'UTF-8');
    }

    private function rowXml(
        int $rowNumber,
        array $values,
        array $columnFormats,
        bool $isHeader,
        bool $isTotal,
        int $height
    ): string {
        $cells = [];
        foreach ($values as $index => $value) {
            $reference = $this->columnName($index + 1) . $rowNumber;
            $format = $columnFormats[$index] ?? null;
            $style = $this->resolveStyle($value, $format, $isHeader, $isTotal);

            if (!$isHeader && (is_int($value) || is_float($value))) {
                if (!is_finite((float) $value)) {
                    throw new UnexpectedValueException('Không thể xuất giá trị số không hợp lệ vào Excel');
                }
                $cells[] = '<c r="' . $reference . '" s="' . $style . '" t="n"><v>' . (string) $value . '</v></c>';
                continue;
            }

            $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $cells[] = '<c r="' . $reference . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">'
                . $text . '</t></is></c>';
        }

        return '<row r="' . $rowNumber . '" ht="' . $height . '" customHeight="1">' . implode('', $cells) . '</row>';
    }

    private function resolveStyle($value, ?string $format, bool $isHeader, bool $isTotal): int
    {
        if ($isHeader) {
            return self::STYLE_HEADER;
        }
        if ($isTotal) {
            if ($format === 'currency') {
                return self::STYLE_TOTAL_CURRENCY;
            }
            if ($format === 'decimal') {
                return self::STYLE_TOTAL_DECIMAL;
            }
            if (is_int($value) || is_float($value)) {
                return abs((float) $value) >= 1000 ? self::STYLE_TOTAL_CURRENCY : self::STYLE_TOTAL_DECIMAL;
            }
            return self::STYLE_TOTAL_TEXT;
        }
        if ($format === 'currency') {
            return self::STYLE_CURRENCY;
        }
        if ($format === 'decimal') {
            return self::STYLE_DECIMAL;
        }
        if ($format === 'center') {
            return self::STYLE_CENTER_TEXT;
        }
        if ($format === 'text') {
            return self::STYLE_TEXT;
        }
        if (is_int($value) || is_float($value)) {
            return abs((float) $value) >= 1000 ? self::STYLE_CURRENCY : self::STYLE_DECIMAL;
        }
        return self::STYLE_TEXT;
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $name = chr(65 + $remainder) . $name;
            $number = intdiv($number - 1, 26);
        }
        return $name;
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2">'
            . '<numFmt numFmtId="164" formatCode="#,##0"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0.##"/>'
            . '</numFmts>'
            . '<fonts count="3">'
            . '<font><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="3">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FF94A3B8"/></left>'
            . '<right style="thin"><color rgb="FF94A3B8"/></right>'
            . '<top style="thin"><color rgb="FF94A3B8"/></top>'
            . '<bottom style="thin"><color rgb="FF94A3B8"/></bottom>'
            . '<diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="8">'
            // 0: Default text
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 1: Header
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // 2: Center text (codes, bank account numbers)
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 3: Currency (#,##0)
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 4: Decimal (#,##0.##)
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 5: Total text
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 6: Total currency
            . '<xf numFmtId="164" fontId="2" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 7: Total decimal
            . '<xf numFmtId="165" fontId="2" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private function contentTypes(): string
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

    private function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbook(string $sheetName): string
    {
        $escapedName = htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $escapedName . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function workbookRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }
}
