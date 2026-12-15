<?php
namespace task_billing_estimates;

/** Serialize scope checks and reservations across every draft for one project. */
trait EstimateFreeze {
    private $mutexStore = 'task_billing_project_mutex';

    private function projectTransaction($projectId, $callback) {
        return $this->scoped(function () use ($projectId, $callback) {
            $reply = $this->checked(\SOSSData::Query($this->mutexStore, 'projectId:' . intval($projectId), null, 'asc', 1, 0, null, false), 'Could not load the billing lock.');
            if (empty($reply->result)) {
                // Concurrent initialization is safe: projectId is the primary key.
                \SOSSData::Insert($this->mutexStore, (object) array('projectId' => intval($projectId), 'revision' => 0));
            }
            return \SOSSData::Transaction(array($this->mutexStore, $this->store), function () use ($projectId, $callback) {
                $reply = $this->checked(\SOSSData::Query($this->mutexStore, 'projectId:' . intval($projectId), null, 'asc', 1, 0, null, false), 'Could not load the billing lock.');
                if (empty($reply->result)) { throw new \RuntimeException('Could not initialize the project billing lock.'); }
                $guard = $reply->result[0]; $revision = intval($guard->revision);
                if ($revision >= 2147483646) { throw new \RuntimeException('The project billing lock needs maintenance.'); }
                $guard->revision = $revision + 1;
                $updated = \SOSSData::UpdateIf($this->mutexStore, $guard, array('revision' => $revision));
                if (!$updated->success || intval($updated->affectedRows ?? 0) !== 1) {
                    throw new \RuntimeException('Another billing request changed this project. Reload and try again.');
                }
                return $callback();
            });
        });
    }

    private function rawEstimate($id) {
        $reply = $this->scoped(function () use ($id) { return $this->checked(\SOSSData::Query($this->store, 'estimateId:' . intval($id), null, 'asc', 1, 0, null, false), 'Could not load the saved estimate.'); });
        if (empty($reply->result)) { throw new \InvalidArgumentException('Estimate not found.'); }
        $estimate = $reply->result[0];
        if (is_string($estimate->snapshot)) { $estimate->snapshot = json_decode($estimate->snapshot); }
        return $estimate;
    }

    private function frozenRows($projectId, $scope = null) {
        $conditions = array(
            array('column' => 'projectId', 'operator' => '=', 'value' => intval($projectId)),
            array('column' => 'status', 'operator' => 'IN', 'value' => array('invoicing', 'invoiced'))
        );
        if ($scope) {
            $conditions[] = array('column' => 'startDate', 'operator' => '<=', 'value' => $scope->endDate);
            $conditions[] = array('column' => 'endDate', 'operator' => '>=', 'value' => $scope->startDate);
        }
        // A snapshot can be large. Stream one candidate at a time, without
        // truncating the set of existing invoices or loading their snapshots together.
        for ($offset = 0; ; $offset++) {
            $reply = $this->scoped(function () use ($conditions, $offset) {
                return $this->checked(\SOSSData::Query($this->store, array('conditions' => $conditions,
                    'sorting' => array(array('column' => 'estimateId', 'direction' => 'ASC')), 'pageSize' => 1, 'pageFrom' => $offset
                ), null, 'asc', 1, $offset, null, false), 'Could not verify existing project billing.');
            });
            if (empty($reply->result)) { break; }
            yield $reply->result[0];
        }
    }

    public static function scopeOverlaps($left, $right) {
        return intval($left->projectId) === intval($right->projectId)
            && $left->startDate <= $right->endDate && $left->endDate >= $right->startDate
            && (($left->taskType ?? '') === '' || ($right->taskType ?? '') === '' || $left->taskType === $right->taskType);
    }

    private function assertScopeAvailable($scope, $excludeId = 0) {
        foreach ($this->frozenRows($scope->projectId, $scope) as $existing) {
            if (intval($existing->estimateId) === intval($excludeId) || !self::scopeOverlaps($scope, $existing)) { continue; }
            $reference = !empty($existing->invoiceNo) ? 'Invoice #' . $existing->invoiceNo : 'Estimate #' . $existing->estimateId . ' (invoice in progress)';
            throw new \InvalidArgumentException($reference . ' freezes ' . $existing->startDate . ' to ' . $existing->endDate
                . ' for ' . (($existing->taskType ?? '') === '' ? 'all task types' : $existing->taskType)
                . '. Cancel that invoice before estimating or billing overlapping work.');
        }
    }

    private function cancelledStatus($status) {
        return in_array(strtolower(trim(strval($status))), array('cancelled', 'canceled', 'void', 'deleted'), true);
    }

    private function cancelLinkedEstimate($estimateId, $invoiceNo, $projectId) {
        return $this->projectTransaction($projectId, function () use ($estimateId, $invoiceNo, $projectId) {
            $current = $this->rawEstimate($estimateId);
            if (intval($current->projectId) !== intval($projectId)) { throw new \InvalidArgumentException('Invoice project does not match the estimate.'); }
            if ($current->status === 'cancelled' && intval($current->invoiceNo) === intval($invoiceNo)) { return $current; }
            if (!in_array($current->status, array('invoicing', 'invoiced'), true)
                || (!empty($current->invoiceNo) && intval($current->invoiceNo) !== intval($invoiceNo))) {
                throw new \InvalidArgumentException('Invoice does not match the frozen estimate.');
            }
            $oldStatus = $current->status; $current->status = 'cancelled'; $current->invoiceNo = intval($invoiceNo);
            return $this->update($current, intval($current->revision), $oldStatus);
        });
    }

    /** Called only after the invoice cancellation workflow has persisted cancellation. */
    public function invoiceCancelled($invoiceNo) {
        $invoiceNo = $this->id($invoiceNo, 'invoice');
        $reply = $this->checked(\SOSSData::Query('orderheader', 'invoiceNo:' . $invoiceNo, null, 'asc', 1, 0, null, false), 'Could not verify invoice cancellation.');
        $invoice = $reply->result[0] ?? null;
        if (!$invoice || !$this->cancelledStatus($invoice->status ?? '')) { throw new \InvalidArgumentException('The invoice has not been cancelled.'); }
        if (empty($invoice->billingEstimateId)) { return null; }
        $estimate = $this->rawEstimate($invoice->billingEstimateId);
        return $this->cancelLinkedEstimate($estimate->estimateId, $invoiceNo, $estimate->projectId);
    }

    private function reconcileProjectCancellations($projectId) {
        $cancelled = array();
        foreach ($this->frozenRows($projectId) as $estimate) {
            $query = !empty($estimate->invoiceNo) ? 'invoiceNo:' . intval($estimate->invoiceNo) : 'billingEstimateId:' . intval($estimate->estimateId);
            $reply = $this->checked(\SOSSData::Query('orderheader', $query, null, 'asc', 2, 0, null, false), 'Could not verify the linked invoice status.');
            if (count($reply->result) !== 1) { continue; } // Missing or ambiguous invoices stay locked.
            $invoice = $reply->result[0];
            if (intval($invoice->billingEstimateId ?? 0) === intval($estimate->estimateId) && $this->cancelledStatus($invoice->status ?? '')) {
                $cancelled[] = array($estimate->estimateId, $invoice->invoiceNo);
            }
        }
        // Do not mutate a paginated candidate set while iterating it.
        foreach ($cancelled as $link) { $this->cancelLinkedEstimate($link[0], $link[1], $projectId); }
    }

    public function postCompleteInvoice($req, $res) {
        try {
            $body = $this->body($req); $estimate = $this->load($body->estimateId ?? null, $res);
            $invoiceNo = $this->id($body->invoiceNo ?? null, 'invoice');
            $reply = $this->checked(\SOSSData::Query('orderheader', 'invoiceNo:' . $invoiceNo, null, 'asc', 1, 0, null, false), 'Could not verify the saved invoice.');
            $invoice = $reply->result[0] ?? null;
            if (!$invoice || intval($invoice->billingEstimateId ?? 0) !== intval($estimate->estimateId)
                || intval($invoice->profileId ?? 0) !== intval($estimate->customerId) || ($invoice->currencycode ?? '') !== $estimate->currencyCode) {
                throw new \InvalidArgumentException('The completed invoice does not belong to this estimate.');
            }
            if ($this->cancelledStatus($invoice->status ?? '')) { return $this->invoiceCancelled($invoiceNo); }
            if ($estimate->status === 'invoiced' && intval($estimate->invoiceNo) === $invoiceNo) { return $estimate; }
            if ($estimate->status !== 'invoicing') { throw new \InvalidArgumentException('This estimate is not waiting for invoice completion.'); }
            $details = $this->checked(\SOSSData::Query('orderdetails', 'invoiceNo:' . $invoiceNo, null, 'asc', 1000, 0, null, false), 'Could not verify invoice lines.');
            $expected = EstimateCalculator::productSummaries(EstimateCalculator::invoiceItems($estimate), $estimate->snapshot->decimalPlaces);
            if (count($details->result) !== count($expected)) { throw new \InvalidArgumentException('The saved invoice is incomplete. Review it before continuing.'); }
            return $this->finishInvoice($estimate, $invoiceNo);
        } catch (\Exception $error) { $res->SetError($error->getMessage()); return null; }
    }
}
