<?php

namespace App\Services;

use RuntimeException;
use XMLWriter;
use ZipArchive;

class XlsxExportService
{
    /**
     * Build a multi-sheet .xlsx temporary file from the report payload and return its path.
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $filters
     */
    public function generateTempFile(string $tab, array $report, array $filters): string
    {
        $sheets = $this->buildSheetsForReport($tab, $report, $filters);

        $tempPath = tempnam(sys_get_temp_dir(), 'medipro_report_');
        if ($tempPath === false) {
            throw new RuntimeException('Unable to allocate temporary file for Excel export.');
        }

        $xlsxPath = $tempPath.'.xlsx';
        @unlink($tempPath);

        $zip = new ZipArchive;
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create XLSX archive.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml(count($sheets)));
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($sheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml(count($sheets)));
        $zip->addFromString('xl/styles.xml', $this->stylesXml());

        foreach ($sheets as $index => $sheet) {
            $sheetNumber = $index + 1;
            $zip->addFromString("xl/worksheets/sheet{$sheetNumber}.xml", $this->worksheetXml($sheet['rows']));
        }

        $zip->close();

        return $xlsxPath;
    }

    /**
     * Build structured sheet definitions for a given report module.
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $filters
     * @return array<int, array{name: string, rows: array<int, array<int, string|int|float>>}>
     */
    private function buildSheetsForReport(string $tab, array $report, array $filters): array
    {
        $metaRows = $this->metaHeaderRows($report, $filters);

        if ($tab === 'revenue') {
            $summaryRows = array_merge($metaRows, [
                ['Doctor', 'Department / Specialty', 'Paid Settled (INR)', 'Partial Collected (INR)', 'Partial Balance Due (INR)', 'Pending Receivables (INR)', 'Lost Value (INR)', 'Total Collected (INR)', 'Total Cases', 'Active Appointments'],
            ]);

            foreach ($report['doctorSummary'] ?? [] as $doc) {
                $summaryRows[] = [
                    $doc['name'].(! ($doc['is_active'] ?? true) ? ' (Inactive)' : ''),
                    $doc['specialty'],
                    (float) $doc['paidValue'],
                    (float) $doc['partially_paidValue'],
                    (float) $doc['balanceDue'],
                    (float) $doc['pendingValue'],
                    (float) $doc['lostValue'],
                    (float) $doc['totalCollected'],
                    (int) $doc['totalCases'],
                    (int) $doc['appointmentsCount'],
                ];
            }

            $sheets = [
                ['name' => 'Doctor Summary', 'rows' => $summaryRows],
            ];

            $paymentTabs = $report['paymentTabs'] ?? [];
            foreach (['paid' => 'Paid', 'partially_paid' => 'Partially Paid', 'pending' => 'Pending', 'lost' => 'Lost'] as $key => $sheetTitle) {
                $tabData = $paymentTabs[$key] ?? ['records' => []];
                $rows = [
                    ['Lead ID', 'Patient Name', 'Phone', 'Email', 'Department', 'Doctor', 'Service', 'Stage', 'Payment Status', 'Total Value (INR)', 'Paid Amount (INR)', 'Balance Due (INR)', 'Source', 'Created Date'],
                ];

                foreach ($tabData['records'] ?? [] as $rec) {
                    $rows[] = [
                        (int) $rec['id'],
                        $rec['patientName'],
                        $rec['phone'],
                        $rec['email'],
                        $rec['department'],
                        $rec['doctorName'],
                        $rec['service'],
                        $rec['status'],
                        $rec['paymentStatus'],
                        (float) $rec['totalValue'],
                        (float) $rec['paidAmount'],
                        (float) $rec['balanceDue'],
                        $rec['source'],
                        $rec['createdAt'],
                    ];
                }

                $sheets[] = ['name' => $sheetTitle, 'rows' => $rows];
            }

            return $sheets;
        }

        if ($tab === 'appointments') {
            $summaryRows = array_merge($metaRows, [
                ['Doctor', 'Department', 'Room', 'Total', 'Confirmed / Active', 'Pending / Awaiting', 'Cancelled', 'Confirmation %', 'Scheduled Hours'],
            ]);
            foreach ($report['doctorBreakdown'] ?? [] as $row) {
                $summaryRows[] = [
                    $row['name'],
                    $row['specialty'],
                    $row['room'],
                    (int) $row['total'],
                    (int) $row['confirmed'],
                    (int) $row['pending'],
                    (int) $row['cancelled'],
                    (float) $row['confirmationRate'],
                    (float) $row['hours'],
                ];
            }

            $detailRows = [
                ['ID', 'Patient', 'Phone', 'Doctor', 'Department', 'Service', 'Date', 'Time', 'Status', 'Confirmation', 'Type', 'Room', 'Duration', 'Source'],
            ];
            foreach ($report['records'] ?? [] as $rec) {
                $detailRows[] = [
                    (int) $rec['id'],
                    $rec['patientName'],
                    $rec['patientPhone'],
                    $rec['doctorName'],
                    $rec['department'],
                    $rec['service'],
                    $rec['resolvedDate'],
                    $rec['time'],
                    $rec['status'],
                    $rec['confirmationStatus'],
                    $rec['type'],
                    $rec['room'],
                    $rec['duration'],
                    $rec['source'],
                ];
            }

            return [
                ['name' => 'Schedule Summary', 'rows' => $summaryRows],
                ['name' => 'Appointments', 'rows' => $detailRows],
            ];
        }

        if ($tab === 'pipeline') {
            $stageRows = array_merge($metaRows, [
                ['Normalized Stage', 'Leads Count', 'Share %', 'Total Value (INR)'],
            ]);
            foreach ($report['stageBreakdown'] ?? [] as $row) {
                $stageRows[] = [$row['stage'], (int) $row['count'], (float) $row['sharePercent'], (float) $row['value']];
            }

            $sourceRows = [
                ['Referral Source', 'Total Leads', 'Confirmed Leads', 'Lost Leads', 'Conversion %', 'Confirmed Value (INR)', 'Pipeline Value (INR)'],
            ];
            foreach ($report['sourceBreakdown'] ?? [] as $row) {
                $sourceRows[] = [$row['source'], (int) $row['leadsCount'], (int) $row['wonCount'], (int) $row['lostCount'], (float) $row['conversionRate'], (float) $row['wonValue'], (float) $row['pipelineValue']];
            }

            $leadRows = [
                ['Lead ID', 'Patient', 'Service', 'Doctor', 'Department', 'Stage', 'Priority', 'Source', 'Value (INR)', 'Payment Status', 'Created Date'],
            ];
            foreach ($report['records'] ?? [] as $rec) {
                $leadRows[] = [(int) $rec['id'], $rec['patientName'], $rec['service'], $rec['doctorName'], $rec['department'], $rec['stage'], $rec['priority'], $rec['source'], (float) $rec['value'], $rec['paymentStatus'], $rec['createdAt']];
            }

            return [
                ['name' => 'Pipeline Stages', 'rows' => $stageRows],
                ['name' => 'Referral Sources', 'rows' => $sourceRows],
                ['name' => 'Lead Details', 'rows' => $leadRows],
            ];
        }

        if ($tab === 'documents') {
            $summaryRows = array_merge($metaRows, [
                ['Category', 'Document Count', 'Share %', 'Total Size'],
            ]);
            foreach ($report['categoryBreakdown'] ?? [] as $row) {
                $summaryRows[] = [$row['category'], (int) $row['count'], (float) $row['sharePercent'], $row['formattedSize']];
            }

            $docRows = [
                ['Doc ID', 'Lead ID', 'Patient', 'Doctor', 'Department', 'Category', 'File Name', 'MIME Type', 'Size', 'Status', 'Uploaded By', 'Voided By', 'Voided Reason', 'Uploaded At'],
            ];
            foreach ($report['records'] ?? [] as $rec) {
                $docRows[] = [(int) $rec['id'], (int) $rec['leadId'], $rec['patientName'], $rec['doctorName'], $rec['department'], $rec['category'], $rec['originalName'], $rec['mimeType'], $rec['formattedSize'], $rec['status'], $rec['uploadedBy'], $rec['voidedBy'] ?? '', $rec['voidedReason'] ?? '', $rec['createdAt']];
            }

            return [
                ['name' => 'Category Summary', 'rows' => $summaryRows],
                ['name' => 'Clinical Documents', 'rows' => $docRows],
            ];
        }

        if ($tab === 'demographics') {
            $summaryRows = array_merge($metaRows, [
                ['Age Bracket', 'Patient Count', 'Share %'],
            ]);
            foreach ($report['ageBreakdown'] ?? [] as $row) {
                $summaryRows[] = [$row['label'], (int) $row['count'], (float) $row['sharePercent']];
            }
            $summaryRows[] = [];
            $summaryRows[] = ['Blood Group', 'Patient Count', 'Share %'];
            foreach ($report['bloodBreakdown'] ?? [] as $row) {
                $summaryRows[] = [$row['label'], (int) $row['count'], (float) $row['sharePercent']];
            }

            $intakeRows = [
                ['Lead ID', 'Patient', 'Age', 'Age Bracket', 'Blood Group', 'Service', 'Doctor', 'Department', 'Custom Intake Responses', 'Created Date'],
            ];
            foreach ($report['records'] ?? [] as $rec) {
                $intakeRows[] = [(int) $rec['id'], $rec['patientName'], $rec['age'], $rec['ageBracket'], $rec['bloodGroup'], $rec['service'], $rec['doctorName'], $rec['department'], $rec['customFieldsSummary'], $rec['createdAt']];
            }

            return [
                ['name' => 'Demographics Summary', 'rows' => $summaryRows],
                ['name' => 'Patient Intake', 'rows' => $intakeRows],
            ];
        }

        if ($tab === 'inventory') {
            $stockRows = array_merge($metaRows, [
                ['SKU', 'Item Name', 'Category', 'Available Stock', 'Available Base Units', 'Reorder Level', 'Low Stock', 'Earliest Expiry', 'Cost Valuation (INR)', 'Retail Valuation (INR)'],
            ]);
            foreach ($report['stockSummary'] ?? [] as $row) {
                $stockRows[] = [
                    $row['sku'],
                    $row['name'],
                    $row['category'],
                    $row['formattedAvailable'],
                    (int) $row['availableBase'],
                    (int) $row['reorderLevelBase'],
                    $row['isLowStock'] ? 'Yes' : 'No',
                    $row['earliestExpiry'],
                    (float) $row['costValuation'],
                    (float) $row['retailValuation'],
                ];
            }

            $txRows = [
                ['Receipt #', 'Type', 'Patient / Room', 'Doctor', 'Issued By', 'Items', 'Payment Status', 'Status', 'Total (INR)', 'Paid (INR)', 'Balance Due (INR)', 'Cost Est (INR)', 'Timestamp'],
            ];
            foreach ($report['records'] ?? [] as $rec) {
                $txRows[] = [
                    $rec['receiptNumber'],
                    $rec['type'],
                    $rec['patientName'],
                    $rec['doctorName'],
                    $rec['dispensedBy'],
                    $rec['itemsSummary'],
                    $rec['paymentStatus'],
                    $rec['status'],
                    (float) $rec['totalAmount'],
                    (float) $rec['paidAmount'],
                    (float) $rec['balanceDue'],
                    (float) $rec['costEstimate'],
                    $rec['createdAt'],
                ];
            }

            $movementRows = [
                ['ID', 'SKU', 'Item', 'Batch', 'Type', 'Delta Base', 'Balance After', 'Reason', 'Performed By', 'Approved By', 'Timestamp'],
            ];
            foreach ($report['movements'] ?? [] as $mov) {
                $movementRows[] = [
                    (int) $mov['id'],
                    $mov['sku'],
                    $mov['itemName'],
                    $mov['batchNumber'],
                    $mov['movementType'],
                    (int) $mov['qtyDelta'],
                    (int) $mov['balanceAfter'],
                    $mov['reason'],
                    $mov['performedBy'],
                    $mov['approvedBy'],
                    $mov['createdAt'],
                ];
            }

            return [
                ['name' => 'Stock & Expiry', 'rows' => $stockRows],
                ['name' => 'Dispensary Receipts', 'rows' => $txRows],
                ['name' => 'Movement Ledger', 'rows' => $movementRows],
            ];
        }

        // Staff Activity Audit
        $summaryRows = array_merge($metaRows, [
            ['Event Type', 'Count', 'Share %'],
        ]);
        foreach ($report['typeBreakdown'] ?? [] as $row) {
            $summaryRows[] = [$row['label'], (int) $row['count'], (float) $row['sharePercent']];
        }

        $auditRows = [
            ['Event ID', 'Lead ID', 'Patient', 'Doctor', 'Department', 'Event Type', 'Title', 'Description', 'Actor', 'Attribution Source', 'Timestamp'],
        ];
        foreach ($report['records'] ?? [] as $rec) {
            $auditRows[] = [$rec['id'], (int) $rec['leadId'], $rec['patientName'], $rec['doctorName'], $rec['department'], $rec['type'], $rec['title'], $rec['description'], $rec['actor'], $rec['actorAttribution'], $rec['timestamp']];
        }

        return [
            ['name' => 'Activity Summary', 'rows' => $summaryRows],
            ['name' => 'Audit Log', 'rows' => $auditRows],
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $filters
     * @return array<int, array<int, string|int|float>>
     */
    private function metaHeaderRows(array $report, array $filters): array
    {
        $rows = [
            ['Smart Tech Medical Clinic — '.($report['title'] ?? 'Clinic Report')],
            ['Generated At', now()->format('Y-m-d H:i'), 'Date Range', ($filters['from'] ?? 'All').' to '.($filters['to'] ?? 'All')],
            ['Doctor Filter', $filters['doctor_id'] ?? 'All Specialists', 'Department Filter', $filters['department'] ?? 'All Departments'],
            [],
        ];

        foreach ($report['summary'] ?? [] as $kpi) {
            $rows[] = [$kpi['label'], $kpi['value'], $kpi['subtext'] ?? ''];
        }
        $rows[] = [];

        return $rows;
    }

    private function contentTypesXml(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  array<int, array{name: string, rows: array<int, array<int, mixed>>}>  $sheets
     */
    private function workbookXml(array $sheets): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('workbook');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $xml->startElement('sheets');

        foreach ($sheets as $index => $sheet) {
            $safeName = substr(preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $sheet['name']) ?: 'Sheet', 0, 31);
            $xml->startElement('sheet');
            $xml->writeAttribute('name', $safeName);
            $xml->writeAttribute('sheetId', (string) ($index + 1));
            $xml->writeAttribute('r:id', 'rId'.($index + 1));
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endElement();

        return $xml->outputMemory();
    }

    private function workbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $stylesId = $sheetCount + 1;
        $rels .= '<Relationship Id="rId'.$stylesId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF3F4F6"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  array<int, array<int, string|int|float|null>>  $rows
     */
    private function worksheetXml(array $rows): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->startElement('sheetData');

        foreach ($rows as $rowIndex => $cells) {
            $rowNumber = $rowIndex + 1;
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $rowNumber);

            $isHeader = $rowIndex === 0 || (count($cells) > 2 && isset($rows[$rowIndex - 1]) && $rows[$rowIndex - 1] === []);

            foreach (array_values($cells) as $colIndex => $value) {
                $colRef = $this->columnLetters($colIndex).$rowNumber;
                $xml->startElement('c');
                $xml->writeAttribute('r', $colRef);
                if ($isHeader) {
                    $xml->writeAttribute('s', '1');
                }

                if (is_int($value) || is_float($value)) {
                    $xml->writeAttribute('t', 'n');
                    $xml->writeElement('v', (string) $value);
                } else {
                    $xml->writeAttribute('t', 'inlineStr');
                    $xml->startElement('is');
                    $xml->writeElement('t', $this->sanitizeString((string) ($value ?? '')));
                    $xml->endElement();
                }

                $xml->endElement();
            }

            $xml->endElement();
        }

        $xml->endElement();
        $xml->endElement();

        return $xml->outputMemory();
    }

    private function columnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    /**
     * Prevent Excel formula injection on string cells.
     */
    private function sanitizeString(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
