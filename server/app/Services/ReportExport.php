<?php

namespace App\Services;

use App\Support\AuthoringInput as Input;
use Dompdf\Dompdf;
use Dompdf\Options;

final class ReportExport
{
    public function render(array $rows, string $format, string $title): array
    {
        $headers = $rows ? array_keys($rows[0]) : ['message'];
        if (! $rows) {
            $rows = [['message' => 'No records in the authorized report.']];
        }
        if (strlen(json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 2000000) {
            Input::fail('report', 'Export exceeds 2 MB of report text; narrow the examination group.');
        }
        if ($format === 'csv') {
            $h = fopen('php://temp', 'w+');
            fputcsv($h, $headers, ',', '"', '');
            foreach ($rows as $r) {
                $cells = [];
                foreach ($headers as $key) {
                    $s = (string) ($r[$key] ?? '');
                    $cells[] = preg_match('/^[=+\-@\t\r\n]/u', $s) ? "'".$s : $s;
                }fputcsv($h, $cells, ',', '"', '');
            }rewind($h);
            $data = "\xEF\xBB\xBF".stream_get_contents($h);
            fclose($h);

            return [$data, 'text/csv; charset=UTF-8'];
        }
        if ($format === 'xlsx') {
            return [$this->xlsx($headers, $rows), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        }
        if ($format !== 'pdf') {
            Input::fail('report', 'The requested export format or report size is unsupported.');
        }
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                if (mb_strlen((string) $cell) > 200 || substr_count((string) $cell, "\n") > 5) {
                    Input::fail('report', 'Long answer text requires CSV or XLSX export; PDF is never silently truncated.');
                }
            }
        }
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isFontSubsettingEnabled', true);
        $options->setChroot([resource_path('fonts')]);
        $cache = storage_path('framework/cache/pdf-fonts');
        if (! is_dir($cache)) {
            mkdir($cache, 0700, true);
        }$options->setFontCache($cache);
        $options->setTempDir($cache);
        $pdf = new Dompdf($options);
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $font = resource_path('fonts/NotoSansEthiopic-Regular.ttf');
        $html = '<html><head><meta charset="UTF-8"><style>@font-face{font-family:Report;src:url("'.$e($font).'")}body{font-family:Report,"DejaVu Sans";font-size:8px}h1{font-size:16px}table{border-collapse:collapse;width:100%;table-layout:fixed}td,th{border:1px solid #bbc;padding:4px;overflow-wrap:break-word}th{background:#eef3ef}thead{display:table-header-group}tr{page-break-inside:avoid}</style></head><body><h1>'.$e($title).'</h1><p>Generated '.gmdate('Y-m-d H:i:s').' UTC. Authorized scope only.</p><table><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>'.$e(str_replace('_', ' ', $h)).'</th>';
        }$html .= '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $html .= '<tr>';
            foreach ($headers as $h) {
                $html .= '<td>'.$e($r[$h] ?? '').'</td>';
            }$html .= '</tr>';
        }$html .= '</tbody></table></body></html>';
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return [$pdf->output(), 'application/pdf'];
    }

    private function xlsx(array $headers, array $rows): string
    {
        // All cells are inline strings, never formulas. Split text over Excel's cell limit explicitly.
        $xml = fn ($s) => htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $out = [array_merge($headers, ['text_part'])];
        foreach ($rows as $row) {
            $parts = 1;
            foreach ($headers as $h) {
                $parts = max($parts, (int) ceil(mb_strlen((string) ($row[$h] ?? '')) / 14000));
            }for ($part = 0; $part < $parts; $part++) {
                $cells = [];
                foreach ($headers as $h) {
                    $cells[] = mb_strlen((string) ($row[$h] ?? '')) <= 14000 ? (string) ($row[$h] ?? '') : mb_substr((string) ($row[$h] ?? ''), $part * 14000, 14000);
                }$out[] = array_merge($cells, [($part + 1).'/'.$parts]);
            }
        }
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($out as $i => $row) {
            $sheet .= '<row r="'.($i + 1).'">';
            foreach ($row as $text) {
                $sheet .= '<c t="inlineStr"><is><t xml:space="preserve">'.$xml($text).'</t></is></c>';
            }$sheet .= '</row>';
        }$sheet .= '</sheetData></worksheet>';
        $file = tempnam(sys_get_temp_dir(), 'wu-xlsx-');
        try {
            $zip = new \ZipArchive;
            $zip->open($file, \ZipArchive::OVERWRITE);
            $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Examination report" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
            $zip->close();

            return file_get_contents($file);
        } finally {
            unlink($file);
        }
    }
}
