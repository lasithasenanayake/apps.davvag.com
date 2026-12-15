<?php
namespace task_billing_estimates;
require_once PLUGIN_PATH . '/sossdata/SOSSData.php';
require_once PLUGIN_PATH . '/phpcache/cache.php';
require_once TENANT_RESOURCE_LOCATION . '/apps/task-tracker/services/taskapi/service.php';
require_once TENANT_RESOURCE_LOCATION . '/apps/currency-configuration/services/currency-configuration-handler/service.php';
require_once __DIR__ . '/calculator.php';
require_once __DIR__ . '/freeze.php';
require_once __DIR__ . '/work-report.php';

class EstimateRequest {
    private $data;
    public function __construct($data) { $this->data = $data; }
    public function Body($decode = true) { return $this->data; }
}

class EstimateService {
    use EstimateFreeze;
    use EstimateWorkReport;
    private $store = 'task_billing_estimate_temp';
    protected function tracker() { return new \TaskManagerService(); }
    protected function currencies() { return new \currency_configuration\CurrencyConfigurationService(); }
    private function body($req) { $body = $req->Body(true); return is_object($body) ? $body : new \stdClass(); }
    private function id($value, $label) {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', strval($value)) || intval($value) > 2147483647) {
            throw new \InvalidArgumentException('Select a valid ' . $label . '.');
        }
        return intval($value);
    }
    private function revision($value) {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit(strval($value)) || intval($value) > 2147483646) {
            throw new \InvalidArgumentException('Reload the estimate before continuing.');
        }
        return intval($value);
    }
    private function scoped($callback) { return \SOSSData::WithServiceNamespaces(array($this->store, $this->mutexStore), $callback); }
    private function checked($reply, $message) {
        if (!isset($reply->success) || !$reply->success) { throw new \RuntimeException($message); }
        return $reply;
    }
    private function project($id, $res) {
        $details = $this->tracker()->postProjectDetails(new EstimateRequest((object) array('projectId' => $id)), $res);
        if (!$details || !$details->project) { throw new \InvalidArgumentException('The project is unavailable or you do not have access to it.'); }
        return $details->project;
    }
    private function customer($id) {
        $id = $this->id($id, 'billing customer');
        $reply = $this->checked(\SOSSData::Query('profile', 'id:' . $id), 'Could not load the billing customer.');
        if (empty($reply->result)) { throw new \InvalidArgumentException('The billing customer is no longer available.'); }
        $p = $reply->result[0];
        return (object) array('id' => $id, 'name' => $p->name ?? '', 'email' => $p->email ?? '', 'contactno' => $p->contactno ?? '',
            'address' => $p->address ?? '', 'city' => $p->city ?? '', 'country' => $p->country ?? '');
    }
    private function configuredCustomer($projectId, $res, $settings = null) {
        if ($settings === null) {
            $settings = $this->tracker()->postProjectBillingSettings(new EstimateRequest((object) array('projectId' => $projectId)), $res);
        }
        if (!$settings || empty($settings->customerId)) {
            throw new \InvalidArgumentException('Map a customer in this project\'s Billing Settings before generating or invoicing an estimate.');
        }
        return $this->customer($settings->customerId);
    }
    private function load($id, $res) {
        $id = $this->id($id, 'estimate');
        $reply = $this->scoped(function () use ($id) { return $this->checked(\SOSSData::Query($this->store, 'estimateId:' . $id, null, 'asc', 1, 0, null, false), 'Could not load the saved estimate.'); });
        if (empty($reply->result)) { throw new \InvalidArgumentException('Estimate not found.'); }
        $estimate = $reply->result[0];
        $this->project($estimate->projectId, $res);
        $this->reconcileProjectCancellations($estimate->projectId);
        $estimate = $this->rawEstimate($id);
        if (is_string($estimate->snapshot)) { $estimate->snapshot = json_decode($estimate->snapshot); }
        if (!is_object($estimate->snapshot) || !isset($estimate->snapshot->lines)) { throw new \RuntimeException('The saved estimate snapshot is unreadable.'); }
        // Recover a completed invoice if its response/link update was interrupted.
        // Never unlock an in-flight draft automatically: that could bill the work twice.
        if ($estimate->status === 'invoicing') {
            $headers = $this->checked(\SOSSData::Query('orderheader', 'billingEstimateId:' . $id, null, 'asc', 2, 0, null, false), 'Could not verify the invoice status.');
            if (count($headers->result) === 1) {
                $header = $headers->result[0];
                if (intval($header->profileId ?? 0) !== intval($estimate->customerId) || ($header->currencycode ?? '') !== $estimate->currencyCode) {
                    throw new \RuntimeException('The linked invoice customer or currency does not match this estimate. Review the invoice before continuing.');
                }
                $details = $this->checked(\SOSSData::Query('orderdetails', 'invoiceNo:' . intval($header->invoiceNo), null, 'asc', 1000, 0, null, false), 'Could not verify saved invoice lines.');
                $expectedDetails = EstimateCalculator::productSummaries(EstimateCalculator::invoiceItems($estimate), $estimate->snapshot->decimalPlaces);
                if (count($details->result) === count($expectedDetails)) {
                    $estimate = $this->finishInvoice($estimate, $header->invoiceNo);
                } else {
                    $estimate->invoiceNo = intval($header->invoiceNo);
                }
            }
        }
        return $estimate;
    }
    private function update($estimate, $revision, $status = 'draft') {
        $estimate->revision = $revision + 1;
        $reply = $this->scoped(function () use ($estimate, $revision, $status) {
            return \SOSSData::UpdateIf($this->store, $estimate, array('revision' => $revision, 'status' => $status));
        });
        if (!$reply->success || !isset($reply->affectedRows) || intval($reply->affectedRows) !== 1) {
            throw new \RuntimeException('The estimate changed in another session. Reload it before continuing.');
        }
        \CacheData::clearObjects($this->store);
        return $estimate;
    }
    public function postOptions($req, $res) {
        $projects = $this->tracker()->postListProjects(new EstimateRequest(new \stdClass()), $res);
        return (object) array('projects' => array_map(function ($p) { return (object) array('projectId' => $p->projectId, 'name' => $p->name, 'status' => $p->status); }, $projects),
            'taskTypes' => $this->tracker()->postListTaskTypes($req, $res));
    }
    public function postList($req, $res) {
        try {
            $body = $this->body($req); $id = $this->id($body->projectId ?? null, 'project'); $this->project($id, $res);
            $this->reconcileProjectCancellations($id);
            $page = max(0, intval($body->page ?? 0));
            $reply = $this->scoped(function () use ($id, $page) { return $this->checked(\SOSSData::Query($this->store, array(
                'conditions' => array(array('column' => 'projectId', 'operator' => '=', 'value' => $id)),
                'sorting' => array(array('column' => 'estimateId', 'direction' => 'DESC')), 'pageSize' => 25, 'pageFrom' => $page * 25
            ), null, 'desc', 25, $page * 25, null, false), 'Could not load saved estimates.'); });
            return array_map(function ($item) { unset($item->snapshot); return $item; }, $reply->result);
        } catch (\Exception $error) { $res->SetError($error->getMessage()); return null; }
    }
    public function postDetails($req, $res) {
        try { return $this->load($this->body($req)->estimateId ?? null, $res); }
        catch (\Exception $error) { $res->SetError($error->getMessage()); return null; }
    }
    public function postGenerate($req, $res) {
        try {
            $body = $this->body($req); $previous = null;
            if (!empty($body->estimateId)) {
                $previous = $this->load($body->estimateId, $res);
                if ($previous->status !== 'draft') { throw new \InvalidArgumentException('Only draft estimates can be regenerated.'); }
                if ($this->revision($body->revision ?? null) !== intval($previous->revision)) { throw new \InvalidArgumentException('Reload the estimate before regenerating.'); }
                // Regeneration always uses the saved scope, never unrelated edited filters.
                $body = (object) array('projectId' => $previous->projectId, 'period' => 'specific', 'startDate' => $previous->startDate,
                    'endDate' => $previous->endDate, 'taskType' => $previous->taskType);
            }
            $id = $this->id($body->projectId ?? null, 'project'); $project = $this->project($id, $res);
            $this->reconcileProjectCancellations($id);
            foreach (array('period', 'startDate', 'endDate', 'taskType') as $field) {
                if (isset($body->$field) && !is_string($body->$field)) { throw new \InvalidArgumentException('Invalid estimate filter: ' . $field . '.'); }
            }
            $settings = $this->tracker()->postProjectBillingSettings(new EstimateRequest((object) array('projectId' => $id)), $res);
            if (!$settings) { return null; }
            if (intval($settings->revision) === 0) { throw new \InvalidArgumentException('Save Billing Settings for this project before generating an estimate.'); }
            $customer = $this->configuredCustomer($id, $res, $settings);
            $currency = $this->currencies()->requireActiveCurrency($settings->currencyCode);
            $report = $this->tracker()->postWorkLogDetailed(new EstimateRequest((object) array('projectId' => $id, 'period' => $body->period ?? 'specific',
                'startDate' => $body->startDate ?? '', 'endDate' => $body->endDate ?? '', 'taskType' => $body->taskType ?? '')), $res);
            if (!$report) { return null; }
            if (count($report->rows) > 50000) { throw new \InvalidArgumentException('Select a shorter range: more than 50,000 work logs matched.'); }
            $estimate = (object) array('projectId' => $id, 'projectName' => $project->name, 'startDate' => $report->filters->startDate,
                'endDate' => $report->filters->endDate, 'taskType' => $report->filters->taskType, 'currencyCode' => $currency->code,
                'billingCycle' => $settings->billingCycle, 'configRevision' => intval($settings->revision), 'generatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
                'status' => 'draft', 'invoiceNo' => 0, 'customerId' => $customer ? $customer->id : 0,
                'customerName' => $customer ? $customer->name : '', 'snapshot' => EstimateCalculator::calculate($report->rows, $settings, $currency), 'revision' => 1);
            $estimate->snapshot->customer = $customer;
            return $this->projectTransaction($id, function () use ($estimate, $previous) {
                $this->assertScopeAvailable($estimate, $previous ? $previous->estimateId : 0);
                if ($previous) { $estimate->estimateId = $previous->estimateId; return $this->update($estimate, intval($previous->revision)); }
                $reply = $this->checked(\SOSSData::Insert($this->store, $estimate), 'Could not save the estimate draft.');
                if (!isset($reply->result->generatedId)) { throw new \RuntimeException('The datastore did not return an estimate ID.'); }
                $estimate->estimateId = intval($reply->result->generatedId); \CacheData::clearObjects($this->store); return $estimate;
            });
        } catch (\Exception $error) { $res->SetError($error->getMessage()); return null; }
    }
    public function postInvoiceDraft($req, $res) {
        try {
            $body = $this->body($req); $estimate = $this->load($body->estimateId ?? null, $res);
            if ($estimate->status !== 'draft' || intval($estimate->revision) !== $this->revision($body->revision ?? null)) {
                throw new \InvalidArgumentException('Reload this draft before opening the invoice. It may already be invoiced.');
            }
            $customer = $this->configuredCustomer($estimate->projectId, $res);
            $currency = $this->currencies()->requireActiveCurrency($estimate->currencyCode);
            $items = EstimateCalculator::invoiceItems($estimate);
            foreach ($items as $item) {
                $reply = $this->checked(\SOSSData::Query('products', 'itemid:' . $item->itemid), 'Could not validate invoice products.');
                if (empty($reply->result)) { throw new \InvalidArgumentException('A billing product is no longer available. Update the configuration and regenerate.'); }
            }
            $estimate->customerId = $customer->id; $estimate->customerName = $customer->name;
            $estimate->snapshot->customer = $customer;
            $estimate = $this->projectTransaction($estimate->projectId, function () use ($estimate) {
                $this->assertScopeAvailable($estimate, $estimate->estimateId);
                return $this->update($estimate, intval($estimate->revision));
            });
            return (object) array('estimate' => $estimate, 'input' => (object) array('mode' => 'create', 'profileId' => $customer->id,
                'profile' => $customer, 'currencyCode' => $currency->code, 'currency' => $currency, 'InvoiceItems' => $items,
                'billingEstimateId' => $estimate->estimateId, 'billingEstimateRevision' => $estimate->revision));
        } catch (\Exception $error) { $res->SetError($error->getMessage()); return null; }
    }

    /** Server-only invoice hooks. No generic CRUD or browser-supplied total is trusted. */
    public function claimInvoice($transaction, $res) {
        $estimate = $this->load($transaction->billingEstimateId ?? null, $res);
        if ($estimate->status !== 'draft' || intval($estimate->revision) !== $this->revision($transaction->billingEstimateRevision ?? null)) {
            throw new \InvalidArgumentException('This estimate changed or is already being invoiced. Reload it.');
        }
        $customer = $this->configuredCustomer($estimate->projectId, $res);
        if (intval($estimate->customerId) !== $customer->id) {
            throw new \InvalidArgumentException('The project billing customer changed. Close this invoice and reopen it from the estimate.');
        }
        if (intval($transaction->profileId ?? 0) !== $customer->id) { throw new \InvalidArgumentException('Invoice customer must match the estimate customer.'); }
        $this->currencies()->requireActiveCurrency($estimate->currencyCode);
        $transaction->InvoiceItems = EstimateCalculator::invoiceItems($estimate);
        foreach ($transaction->InvoiceItems as $item) {
            $product = $this->checked(\SOSSData::Query('products', 'itemid:' . $item->itemid), 'Could not validate invoice products.');
            if (empty($product->result)) { throw new \InvalidArgumentException('A billing product is no longer available. Update the configuration and regenerate.'); }
        }
        $transaction->detailsString = json_encode($transaction->InvoiceItems);
        $transaction->currencycode = $estimate->currencyCode;
        $transaction->subtotal = $estimate->snapshot->subtotal;
        $transaction->discount = 0;
        $taxRate = 0; $taxId = intval($transaction->taxid ?? 0);
        $transaction->taxcode = 'NO_TAX'; $transaction->taxname = 'No Tax';
        if ($taxId > 0) {
            $reply = $this->checked(\SOSSData::Query('tax_master', 'id:' . $taxId), 'Could not validate invoice tax.');
            $tax = $reply->result[0] ?? null;
            if (!$tax || strtolower($tax->status ?? 'active') !== 'active' || !in_array(strtolower($tax->applyTo ?? 'invoice'), array('invoice', 'all'), true)) {
                throw new \InvalidArgumentException('Select an active invoice tax.');
            }
            $taxRate = floatval($tax->rate);
            if (!is_finite($taxRate) || $taxRate < 0 || $taxRate > 100) { throw new \InvalidArgumentException('Invoice tax rate must be between 0 and 100.'); }
            $transaction->taxcode = $tax->code; $transaction->taxname = $tax->name;
        }
        $transaction->tax = $taxRate;
        $transaction->taxamount = round($transaction->subtotal * $taxRate / 100, $estimate->snapshot->decimalPlaces);
        $transaction->total = round($transaction->subtotal + $transaction->taxamount, $estimate->snapshot->decimalPlaces);
        foreach (array('name', 'email', 'contactno', 'address', 'city', 'country') as $field) { $transaction->$field = $customer->$field; }
        $estimate->status = 'invoicing';
        return $this->projectTransaction($estimate->projectId, function () use ($estimate) {
            $this->assertScopeAvailable($estimate, $estimate->estimateId);
            return $this->update($estimate, intval($estimate->revision));
        });
    }
    public function finishInvoice($claim, $invoiceNo) {
        $invoiceNo = $this->id($invoiceNo, 'invoice');
        return $this->projectTransaction($claim->projectId, function () use ($claim, $invoiceNo) {
            $current = $this->rawEstimate($claim->estimateId);
            if (in_array($current->status, array('invoiced', 'cancelled'), true) && intval($current->invoiceNo) === $invoiceNo) { return $current; }
            if ($current->status !== 'invoicing' || intval($current->revision) !== intval($claim->revision)) {
                throw new \InvalidArgumentException('The estimate is no longer waiting for this invoice.');
            }
            $current->status = 'invoiced'; $current->invoiceNo = $invoiceNo;
            return $this->update($current, intval($current->revision), 'invoicing');
        });
    }
    public function releaseInvoice($claim) {
        return $this->projectTransaction($claim->projectId, function () use ($claim) {
            $current = $this->rawEstimate($claim->estimateId);
            if ($current->status !== 'invoicing' || intval($current->revision) !== intval($claim->revision)) {
                throw new \InvalidArgumentException('The invoice reservation changed. Reload the estimate.');
            }
            $current->status = 'draft';
            return $this->update($current, intval($current->revision), 'invoicing');
        });
    }
}
