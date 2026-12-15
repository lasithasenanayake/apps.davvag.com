<?php
namespace task_billing_estimates;

/** All content is escaped; report data never supplies HTML, paths, or remote URLs. */
class EstimateWorkReportPdf {
    private static function e($text) { return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function duration($minutes) { return intdiv(intval($minutes), 60) . ':' . str_pad((string) (intval($minutes) % 60), 2, '0', STR_PAD_LEFT); }
    private static function money($value, $places) { return $value === null ? 'Unpriced' : number_format((float) $value, $places, '.', ','); }
    private static function address($header, $prefix) {
        $html = '';
        foreach (array('name', 'address', 'city', 'country', 'contactno', 'email') as $field) {
            $value = $header->{$prefix . $field} ?? '';
            if ($value !== '') { $html .= nl2br(self::e($value)) . '<br>'; }
        }
        return $html;
    }

    private static function logo($header) {
        if (!defined('MEDIA_FOLDER') || !defined('DATASTORE_DOMAIN')) { return ''; }
        $folder = MEDIA_FOLDER . '/' . DATASTORE_DOMAIN . '/profile/';
        $path = $folder . max(0, intval($header->supplier_profileId ?? 0));
        if (!is_file($path)) { $path = $folder . '0'; }
        if (!is_file($path) || filesize($path) > 5 * 1024 * 1024) { return ''; }
        $info = @getimagesize($path);
        if (!$info || !in_array($info['mime'], array('image/png', 'image/jpeg', 'image/gif'), true)) { return ''; }
        if (!extension_loaded('gd')) { throw new \RuntimeException('Enable the PHP GD extension to include the invoice supplier logo in PDF reports.'); }
        return '<img width="90" src="data:' . $info['mime'] . ';base64,' . base64_encode(file_get_contents($path)) . '">';
    }

    public static function styles() {
        return 'body{font-family:dejavusans;font-size:10pt;color:#202b3b;line-height:1.45}h1{font-size:22pt;margin:0 0 4mm}h2{font-size:14pt;margin:5mm 0 3mm}h3{font-size:11pt;margin:4mm 0 2mm}p{margin:2mm 0 4mm}table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{padding:2.5mm;vertical-align:top}th{background:#edf1f6;text-align:left;font-size:9pt}.grid td{border-bottom:1px solid #dde3eb;font-size:9pt}.right{text-align:right}.muted{color:#596579;font-size:9pt}.parties td{width:50%;padding:0 0 4mm}.meta{background:#f2f5f9;padding:3mm}.notice{border-left:3px solid #b76b16;background:#fff6e8;padding:3mm}.total{font-size:12pt;text-align:right;margin:4mm 0}.log{border-top:1px solid #ccd5e1;margin-top:4mm}.log td{font-size:9pt;padding:2mm 1mm}.notes{margin:1mm 0 5mm;overflow-wrap:break-word}.small{font-size:8pt}';
    }

    public static function introduction($estimate, $header) {
        $s = $estimate->snapshot; $places = intval($s->decimalPlaces); $currency = self::e($estimate->currencyCode);
        $html = '<table><tr><td style="padding:0"><h1>Detailed work report</h1><strong>Estimate #' . intval($estimate->estimateId) . '</strong>';
        if (!empty($estimate->invoiceNo)) { $html .= ' &nbsp; | &nbsp; Invoice #' . intval($estimate->invoiceNo); }
        $html .= '<p class="muted">Status: ' . self::e($estimate->status) . '</p></td><td class="right" style="width:30%;padding:0">' . self::logo($header) . '</td></tr></table><hr>';
        $html .= '<table class="parties"><tr><td><strong>Billed To:</strong><br>ID: ' . intval($header->profileId ?? $estimate->customerId) . '<br>' . self::address($header, '')
            . '</td><td class="right"><strong>Invoiced By:</strong><br>' . self::address($header, 'supplier_');
        if (!empty($header->invoiceDate)) { $html .= '<br><strong>Order Date:</strong><br>' . self::e($header->invoiceDate); }
        $html .= '</td></tr></table><div class="meta"><strong>' . self::e($estimate->projectName) . '</strong><br>Period: '
            . self::e($estimate->startDate) . ' to ' . self::e($estimate->endDate) . ' (inclusive)<br>Task scope: '
            . self::e($estimate->taskType ?: 'All task types') . ' &nbsp; | &nbsp; Currency: ' . $currency
            . '<br>Billing cycle: ' . self::e($estimate->billingCycle) . ' &nbsp; | &nbsp; Rate revision: ' . intval($estimate->configRevision)
            . '<br>Snapshot generated: ' . self::e($estimate->generatedAt) . '</div>';
        if ($estimate->status === 'cancelled') { $html .= '<p class="notice"><strong>Cancelled invoice.</strong> This report is retained for reference and does not represent an active bill.</p>'; }
        elseif ($estimate->status !== 'invoiced') { $html .= '<p class="notice">' . ($estimate->status === 'draft' ? 'Draft estimate. Amounts are estimates before invoice tax.' : 'Invoice creation is in progress. This report does not confirm a completed bill.') . '</p>'; }
        foreach ($s->warnings ?? array() as $warning) { $html .= '<p class="notice">' . self::e($warning) . '</p>'; }
        if (intval($s->detailVersion ?? 1) < 2) {
            $html .= '<p class="notice">This older snapshot contains task titles and minutes only. Work notes, staff and times were not saved. Regenerate a draft to capture those details; historical invoiced estimates retain their original snapshot.</p>';
        }
        $html .= '<h2>Billing summary</h2><table class="grid"><thead><tr><th style="width:43%">Task type / product</th><th class="right" style="width:14%">Minutes</th><th class="right" style="width:23%">Rate (' . $currency . ')</th><th class="right" style="width:20%">Amount</th></tr></thead><tbody>';
        foreach ($s->lines as $line) {
            $rate = $line->price === null ? 'Not configured' : rtrim(rtrim(number_format((float) $line->price, 6, '.', ','), '0'), '.') . ' / ' . self::e($line->unit);
            $html .= '<tr><td><strong>' . self::e($line->taskType) . '</strong><br><span class="muted">' . self::e($line->productId ? $line->productName . ' (#' . $line->productId . ')' : 'No product mapping')
                . '</span></td><td class="right">' . intval($line->minutes) . '</td><td class="right">' . $rate . '</td><td class="right">' . self::money($line->amount, $places) . '</td></tr>';
        }
        if (!$s->lines) { $html .= '<tr><td colspan="4">No work logs matched this period.</td></tr>'; }
        $html .= '</tbody></table><p class="total"><strong>' . ($s->unpricedMinutes ? 'Priced subtotal' : 'Work subtotal') . ': ' . $currency . ' ' . self::money($s->subtotal, $places) . '</strong></p>';
        if (!empty($estimate->invoiceNo) && isset($header->total)) {
            $html .= '<p class="right">Invoice discount: ' . self::money($header->discount ?? 0, $places) . '<br>Invoice tax: ' . self::money($header->taxamount ?? 0, $places) . '<br><strong>Invoice total: ' . $currency . ' ' . self::money($header->total, $places) . '</strong></p>';
        }
        return $html . '<p class="muted">Logged work: ' . self::duration($s->totalMinutes) . ' HH:MM (' . intval($s->totalMinutes) . ' minutes) across ' . count($s->workLogs) . ' work logs. '
            . intval($s->unpricedMinutes) . ' unpriced minutes. Amounts are rounded per task type at currency precision.</p>'
            . (count($s->workLogs) ? '<pagebreak />' : '')
            . '<h2>Work performed</h2><p class="muted">Saved work entries in date order. Notes and time ranges describe the work; exact logged minutes determine billing. Amounts are grouped by task type above.</p>';
    }

    public static function logHtml($log) {
        $html = '<table class="log"><tr><td style="width:72%"><strong>' . self::e($log->workDate) . ' &nbsp; | &nbsp; #' . intval($log->taskId) . ' ' . self::e($log->taskSubject)
            . '</strong><br>' . self::e($log->taskType) . ' &nbsp; | &nbsp; Log #' . intval($log->logId) . '</td><td class="right" style="width:28%"><strong>' . self::duration($log->minutes) . ' HH:MM</strong><br>' . intval($log->minutes) . ' minutes</td></tr></table>';
        if (!empty($log->profileName) || !empty($log->startTime) || !empty($log->endTime)) {
            $html .= '<p class="muted">' . self::e($log->profileName ?? '') . ' &nbsp; | &nbsp; ' . self::e($log->startDate ?? $log->startTime ?? '') . ' to ' . self::e($log->endDate ?? $log->endTime ?? '') . '</p>';
        }
        // Paragraphs can flow across pages; a long note is never squeezed into a table row.
        $notes = trim((string) ($log->comments ?? ''));
        return $html . '<p class="notes">' . ($notes !== '' ? nl2br(self::e($notes)) : '<span class="muted">No work note saved in this snapshot.</span>') . '</p>';
    }

    public static function render($estimate, $header) {
        require_once PLUGIN_PATH . '/mpdf/vendor/autoload.php';
        $temp = sys_get_temp_dir() . '/davvag-estimate-mpdf';
        if (!is_dir($temp) && !mkdir($temp, 0700, true) && !is_dir($temp)) { throw new \RuntimeException('PDF temporary storage is unavailable.'); }
        $pdf = new \Mpdf\Mpdf(array('tempDir' => $temp, 'format' => 'A4', 'default_font' => 'dejavusans',
            'margin_left' => 15, 'margin_right' => 15, 'margin_top' => 20, 'margin_bottom' => 20));
        $pdf->showImageErrors = true;
        $pdf->SetTitle('Work report - Estimate #' . intval($estimate->estimateId));
        $pdf->SetAuthor((string) ($header->supplier_name ?? ''));
        $pdf->SetHTMLHeader('<div style="font-size:8pt;color:#596579;text-align:right">' . self::e($header->supplier_name ?? '') . ' | Work report | Estimate #' . intval($estimate->estimateId) . '</div>');
        $pdf->SetHTMLFooter('<table style="font-size:8pt;color:#596579"><tr><td>Estimate #' . intval($estimate->estimateId) . ' | ' . self::e($estimate->startDate) . ' to ' . self::e($estimate->endDate) . '</td><td style="text-align:right">Page {PAGENO} of {nbpg}</td></tr></table>');
        $pdf->WriteHTML(self::styles(), \Mpdf\HTMLParserMode::HEADER_CSS);
        $pdf->WriteHTML(self::introduction($estimate, $header));
        $logs = $estimate->snapshot->workLogs;
        usort($logs, function ($a, $b) { return array($a->workDate, $a->startDate ?? '', intval($a->logId)) <=> array($b->workDate, $b->startDate ?? '', intval($b->logId)); });
        foreach ($logs as $log) {
            // Keep each entry's title, staff/times and opening note together.
            if ($pdf->y > $pdf->h - $pdf->bMargin - 40) { $pdf->AddPage(); }
            $pdf->WriteHTML(self::logHtml($log));
        }
        if (!$logs) { $pdf->WriteHTML('<p>No saved work entries for this period.</p>'); }
        return $pdf->Output('', 'S');
    }
}
