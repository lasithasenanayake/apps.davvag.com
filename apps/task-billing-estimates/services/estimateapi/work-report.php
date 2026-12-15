<?php
namespace task_billing_estimates;
require_once __DIR__ . '/work-report-pdf.php';

trait EstimateWorkReport {
    protected function reportSupplier() {
        require_once PLUGIN_PATH_LOCAL . '/profile/profile.php';
        $reply = \Profile::getProfile(0, 0);
        return $reply->profile ?? new \stdClass();
    }

    protected function renderWorkReport($estimate, $header) {
        return EstimateWorkReportPdf::render($estimate, $header);
    }

    public function postWorkReport($req, $res) {
        try {
            // Access and any invoice reconciliation use the same path as Details.
            $body = $this->body($req);
            $estimate = $this->load($body->estimateId ?? null, $res);
            if (intval($estimate->revision) !== $this->revision($body->revision ?? null)) {
                throw new \InvalidArgumentException('The estimate changed. Reload it before downloading the report.');
            }
            $header = new \stdClass();
            if (!empty($estimate->invoiceNo)) {
                $reply = $this->checked(\SOSSData::Query('orderheader', 'invoiceNo:' . intval($estimate->invoiceNo), null, 'asc', 2, 0, null, false), 'Could not load the invoice header.');
                if (count($reply->result) !== 1) { throw new \RuntimeException('The linked invoice is unavailable. Review it before downloading this report.'); }
                $header = $reply->result[0];
                if (intval($header->billingEstimateId ?? 0) !== intval($estimate->estimateId)
                    || intval($header->profileId ?? 0) !== intval($estimate->customerId)
                    || ($header->currencycode ?? '') !== $estimate->currencyCode) {
                    throw new \RuntimeException('The linked invoice does not match this estimate. Review it before downloading this report.');
                }
            } else {
                $customer = $estimate->snapshot->customer ?? (object) array('id' => $estimate->customerId, 'name' => $estimate->customerName);
                $header->profileId = $estimate->customerId;
                foreach (array('name', 'address', 'city', 'country', 'contactno', 'email') as $field) { $header->$field = $customer->$field ?? ''; }
                $supplier = $this->reportSupplier(); // Same domain supplier as InvoiceSave/SupplierData.
                $header->supplier_profileId = $supplier->id ?? 0;
                foreach (array('name', 'address', 'city', 'country', 'contactno', 'email') as $field) {
                    $key = 'supplier_' . $field; $header->$key = $supplier->$field ?? '';
                }
            }
            $content = $this->renderWorkReport($estimate, $header);
            return (object) array('filename' => 'work-report-estimate-' . intval($estimate->estimateId) . '.pdf',
                'mime' => 'application/pdf', 'content' => base64_encode($content));
        } catch (\Throwable $error) { $res->SetError($error->getMessage()); return null; }
    }
}
