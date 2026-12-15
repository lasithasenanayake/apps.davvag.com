<?php
namespace task_billing_estimates;

class EstimateCalculator {
    public static function calculate($rows, $settings, $currency) {
        $places = intval($currency->decimalPlaces ?? 2);
        if ($places < 0 || $places > 6) { throw new \InvalidArgumentException('Currency decimal places must be between 0 and 6.'); }
        $mappings = array();
        foreach ($settings->rates as $rate) { $mappings[$rate->taskType] = $rate; }
        $groups = array(); $logs = array(); $totalMinutes = 0;
        foreach ($rows as $row) {
            $minutes = max(0, intval($row->durationInMinutes));
            $type = $row->taskType;
            if (!isset($groups[$type])) { $groups[$type] = (object) array('taskType' => $type, 'minutes' => 0, 'logCount' => 0); }
            $groups[$type]->minutes += $minutes; $groups[$type]->logCount++; $totalMinutes += $minutes;
            $logs[] = (object) array('logId' => $row->logId, 'taskId' => $row->taskId, 'taskSubject' => $row->taskSubject,
                'taskType' => $type, 'workDate' => $row->workDate, 'minutes' => $minutes,
                'profileId' => $row->profileId ?? 0, 'profileName' => $row->profileName ?? '',
                'startDate' => $row->startDate ?? null, 'endDate' => $row->endDate ?? null,
                'startTime' => $row->startTime ?? '', 'endTime' => $row->endTime ?? '',
                'comments' => $row->comments ?? '');
        }
        ksort($groups);
        $lines = array(); $warnings = array(); $unpricedMinutes = 0; $totalMinor = 0;
        foreach ($groups as $type => $group) {
            $rate = $mappings[$type] ?? null;
            $line = clone $group;
            $line->productId = $rate ? intval($rate->productId) : 0;
            $line->productName = $rate ? $rate->productName : '';
            $line->unit = $rate ? $rate->unit : '';
            $line->price = $rate ? floatval($rate->price) : null;
            $line->quantity = $rate ? ($rate->unit === 'hour' ? $group->minutes / 60 : $group->minutes) : 0;
            $line->amount = null;
            if ($rate) {
                if (!in_array($rate->unit, array('hour', 'minute'), true) || !is_numeric($rate->price) || !is_finite(floatval($rate->price)) || $rate->price < 0) {
                    throw new \InvalidArgumentException('Invalid saved rate for ' . $type . '. Update Billing Settings first.');
                }
                // Use exact logged minutes, never the reports' rounded decimal hours.
                $minor = self::lineMinor($group->minutes, $rate->price, $rate->unit, $places);
                if ($totalMinor > 9000000000000000 - $minor) {
                    throw new \InvalidArgumentException('Estimate amount exceeds the supported precision. Select a shorter range.');
                }
                $totalMinor += $minor;
                $line->amount = $minor / pow(10, $places);
            } elseif ($group->minutes > 0) {
                $unpricedMinutes += $group->minutes;
                $warnings[] = $type . ': no billing product/rate configured (' . $group->minutes . ' minutes).';
            }
            $lines[] = $line;
        }
        return (object) array('detailVersion' => 2, 'lines' => $lines, 'workLogs' => $logs, 'totalMinutes' => $totalMinutes,
            'unpricedMinutes' => $unpricedMinutes, 'subtotal' => $totalMinor / pow(10, $places),
            'decimalPlaces' => $places, 'warnings' => $warnings, 'logCount' => count($logs));
    }

    private static function lineMinor($minutes, $price, $unit, $places) {
        // Price has six decimal places. Integer quotient/remainder arithmetic
        // avoids binary floating-point ties (for example 1.005 -> 1.01).
        $limit = 9000000000000000;
        if (!is_int($minutes) || $minutes < 0 || $minutes > $limit || $price > 1000000000) {
            throw new \InvalidArgumentException('Estimate amount exceeds the supported precision. Select a shorter range.');
        }
        $micros = intval(str_replace('.', '', number_format(floatval($price), 6, '.', '')));
        $denominator = ($unit === 'hour' ? 60 : 1) * (10 ** (6 - $places));
        $whole = intdiv($micros, $denominator);
        if ($minutes > 0 && $whole > intdiv($limit, $minutes)) {
            throw new \InvalidArgumentException('Estimate amount exceeds the supported precision. Select a shorter range.');
        }
        $remainder = $micros % $denominator;
        $residual = ($minutes % $denominator) * $remainder;
        $fraction = intdiv($minutes, $denominator) * $remainder + intdiv($residual, $denominator);
        $roundUp = ($residual % $denominator) * 2 >= $denominator ? 1 : 0;
        $base = $minutes * $whole;
        if ($fraction > $limit - $base - $roundUp) {
            throw new \InvalidArgumentException('Estimate amount exceeds the supported precision. Select a shorter range.');
        }
        return $base + $fraction + $roundUp;
    }

    public static function invoiceItems($estimate) {
        $items = array();
        foreach ($estimate->snapshot->lines as $line) {
            if ($line->minutes <= 0) { continue; }
            if (!$line->productId || $line->amount === null) { throw new \InvalidArgumentException('Resolve all unpriced task types and regenerate before invoicing.'); }
            if (!in_array($line->unit, array('hour', 'minute'), true)) { throw new \InvalidArgumentException('Invalid saved rate unit. Regenerate this estimate.'); }
            $items[] = (object) array('lineNo' => count($items) + 1, 'itemid' => intval($line->productId), 'name' => $line->productName,
                'taskType' => $line->taskType, 'billingMinutes' => intval($line->minutes),
                'uom' => $line->unit === 'hour' ? 'Hourly' : 'Minutes',
                // Preserve full decimal hours; rounding hours first changes the charge.
                'qty' => $line->unit === 'hour' ? $line->minutes / 60 : intval($line->minutes),
                'price' => floatval($line->price), 'subtotal' => $line->amount, 'discount_percentage' => 0,
                'discount' => 0, 'total' => $line->amount, 'invType' => 'service', 'catogory' => 'Task billing',
                'notes' => 'Estimate #' . $estimate->estimateId . ': ' . $estimate->startDate . ' to ' . $estimate->endDate . '. '
                    . $line->taskType . ': ' . $line->minutes . ' min @ ' . $line->price . '/' . $line->unit . '; ');
        }
        foreach ($items as $item) { $item->notes = substr($item->notes, 0, 255); }
        if (!$items) { throw new \InvalidArgumentException('There is no logged work to invoice in this estimate.'); }
        return array_values($items);
    }

    /** Compatibility projection for orderdetails' legacy (invoiceNo,itemid) key.
     * The complete time/rate lines remain authoritative in orderheader.detailsString.
     */
    public static function productSummaries($items, $places) {
        $products = array();
        foreach ($items as $item) {
            $id = intval($item->itemid);
            if (!isset($products[$id])) { $products[$id] = clone $item; continue; }
            $summary = $products[$id];
            $amount = round($summary->total + $item->total, $places);
            $quantity = $summary->qty + $item->qty;
            if ($summary->uom === $item->uom && $summary->price === $item->price && round($quantity * $item->price, $places) == $amount) {
                $summary->qty = $quantity;
            } else {
                $summary->qty = 1; $summary->price = $amount; $summary->uom = 'Mixed';
            }
            $summary->subtotal = $summary->total = $amount;
            $summary->notes = 'Multiple task-type charges. See the invoice work lines for time, units and rates.';
            unset($summary->taskType, $summary->billingMinutes, $summary->lineNo);
        }
        return array_values($products);
    }
}
