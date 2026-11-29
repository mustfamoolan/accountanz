<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Zero-dependency XLSX (with RTL Arabic support) exporter, with CSV fallback.
 */
class SimpleXlsxExporter
{
    /**
     * Download rows as an .xlsx file (or UTF-8 BOM .csv if ZipArchive is unavailable).
     *
     * @param  string  $filenameWithoutExtension
     * @param  string  $sheetName
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float|null>>  $rows
     * @param  array<int, float>  $columnWidths
     */
    public function download(
        string $filenameWithoutExtension,
        string $sheetName,
        array $headers,
        array $rows,
        array $columnWidths = []
    ): BinaryFileResponse|StreamedResponse {
        $safeFilename = preg_replace('/[^\p{L}\p{N}\-_ ]/u', '_', $filenameWithoutExtension) ?: 'export';

        if (!class_exists(ZipArchive::class)) {
            return $this->downloadCsvFallback($safeFilename . '.csv', $headers, $rows);
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tempPath === false) {
            return $this->downloadCsvFallback($safeFilename . '.csv', $headers, $rows);
        }

        $zip = new ZipArchive();
        if ($zip->open($tempPath, ZipArchive::OVERWRITE) !== true) {
            @unlink($tempPath);
            return $this->downloadCsvFallback($safeFilename . '.csv', $headers, $rows);
        }

        $cleanSheetName = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', '-', $sheetName) ?: 'Sheet1', 0, 31);

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($cleanSheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->worksheetXml($headers, $rows, $columnWidths));
        $zip->close();

        return response()->download(
            $tempPath,
            $safeFilename . '.xlsx',
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0',
            ]
        )->deleteFileAfterSend(true);
    }

    protected function downloadCsvFallback(string $filename, array $headers, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Arabic compatibility in Excel
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);
            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn ($v) => $v ?? '', $row));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function escapeXml(string $value): string
    {
        // Strip XML-invalid control chars
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        return htmlspecialchars($cleaned, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function columnLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }

    protected function contentTypesXml(): string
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

    protected function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    protected function workbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="' . $this->escapeXml($sheetName) . '" sheetId="1" r:id="rId1"/>'
            . '</sheets>'
            . '</workbook>';
    }

    protected function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    protected function stylesXml(): string
    {
        // Style 0: default cell, Style 1: bold header with fill, Style 2: numeric formatted cell
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.##"/></numFmts>'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Arial"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    protected function worksheetXml(array $headers, array $rows, array $columnWidths): string
    {
        $colsXml = '';
        if (!empty($columnWidths)) {
            $colsXml .= '<cols>';
            foreach ($columnWidths as $i => $width) {
                $colNum = $i + 1;
                $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$width}\" customWidth=\"1\"/>";
            }
            $colsXml .= '</cols>';
        }

        $sheetData = '<sheetData>';

        // Header row (row 1)
        $sheetData .= '<row r="1" ht="24" customHeight="1">';
        foreach ($headers as $colIdx => $header) {
            $ref = $this->columnLetter($colIdx) . '1';
            $escaped = $this->escapeXml((string) $header);
            $sheetData .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"1\"><is><t>{$escaped}</t></is></c>";
        }
        $sheetData .= '</row>';

        // Data rows
        $rowNum = 2;
        foreach ($rows as $row) {
            $sheetData .= "<row r=\"{$rowNum}\">";
            foreach ($row as $colIdx => $value) {
                $ref = $this->columnLetter($colIdx) . $rowNum;
                if (is_int($value) || is_float($value)) {
                    $sheetData .= "<c r=\"{$ref}\" s=\"2\"><v>{$value}</v></c>";
                } else {
                    $escaped = $this->escapeXml((string) ($value ?? ''));
                    $sheetData .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"0\"><is><t>{$escaped}</t></is></c>";
                }
            }
            $sheetData .= '</row>';
            $rowNum++;
        }

        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0" rightToLeft="1"/></sheetViews>'
            . $colsXml
            . $sheetData
            . '</worksheet>';
    }
}
