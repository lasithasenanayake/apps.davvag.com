<?php
/** One versioned document saves each project's currency, cycle and rates atomically. */
trait TaskManagerBilling {
    private $billingNamespace = "task_manager_billing_settings";

    private function billingCurrencyService() {
        $file = TENANT_RESOURCE_LOCATION . "/apps/currency-configuration/services/currency-configuration-handler/service.php";
        if (!is_file($file)) {
            throw new RuntimeException("Currency Configuration is not installed.");
        }
        require_once $file;
        return new \currency_configuration\CurrencyConfigurationService();
    }

    private function billingProject($body) {
        $id = isset($body->projectId) ? $this->billingPositiveId($body->projectId) : null;
        if ($id === null || !$this->canAccessProject($id)) {
            throw new InvalidArgumentException("Select a project you have access to.");
        }
        $reply = SOSSData::Query($this->projectNamespace, "projectId:" . $id);
        if (!$reply->success || empty($reply->result)) {
            throw new InvalidArgumentException("The project is no longer available.");
        }
        return $reply->result[0];
    }

    private function billingPositiveId($value) {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', strval($value))) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, array("options" => array("min_range" => 1, "max_range" => 2147483647)));
        return $id === false ? null : $id;
    }

    private function readBillingSettings($projectId) {
        return SOSSData::WithServiceNamespaces(array($this->billingNamespace), function () use ($projectId) {
            $reply = SOSSData::Query($this->billingNamespace, "projectId:" . $projectId, null, "asc", 1, 0, null, false);
            if (!$reply->success) {
                throw new RuntimeException("Could not load billing settings. Please retry.");
            }
            if (empty($reply->result)) {
                return (object) array("projectId" => $projectId, "customerId" => 0, "customerName" => "", "currencyCode" => "", "billingCycle" => "monthly", "rates" => array(), "revision" => 0);
            }
            $settings = $reply->result[0];
            $settings->customerId = isset($settings->customerId) ? intval($settings->customerId) : 0;
            $settings->customerName = isset($settings->customerName) ? $settings->customerName : "";
            if (isset($settings->rates) && is_string($settings->rates)) {
                $settings->rates = json_decode($settings->rates);
            }
            if (!isset($settings->rates) || !is_array($settings->rates)) {
                throw new RuntimeException("Saved billing rates could not be read. Contact your administrator.");
            }
            return $settings;
        });
    }

    public function postBillingOptions($req, $res) {
        try {
            $currency = $this->billingCurrencyService();
            return (object) array(
                "currencies" => $currency->activeCurrencies(),
                "defaultCurrencyCode" => $currency->defaultCurrency()->code,
                "taskTypes" => $this->taskTypes(),
                "billingCycles" => array("daily", "monthly", "quarterly", "yearly")
            );
        } catch (Exception $error) {
            $res->SetError($error->getMessage());
            return null;
        }
    }

    public function postProjectBillingSettings($req, $res) {
        try {
            $project = $this->billingProject($this->body($req));
            return $this->readBillingSettings(intval($project->projectId));
        } catch (Exception $error) {
            $res->SetError($error->getMessage());
            return null;
        }
    }

    public function postSaveProjectBillingSettings($req, $res) {
        try {
            $body = $this->body($req);
            $project = $this->billingProject($body);
            $customerId = isset($body->customerId) ? $this->billingPositiveId($body->customerId) : null;
            if ($customerId === null) { throw new InvalidArgumentException("Select a billing customer."); }
            $customer = SOSSData::Query("profile", "id:" . $customerId);
            if (!$customer->success || empty($customer->result)) {
                throw new InvalidArgumentException("The selected billing customer is unavailable. Select another customer.");
            }
            $code = isset($body->currencyCode) && is_string($body->currencyCode) ? $body->currencyCode : "";
            $currency = $this->billingCurrencyService()->requireActiveCurrency($code);
            $cycle = isset($body->billingCycle) ? $body->billingCycle : "";
            if (!in_array($cycle, array("daily", "monthly", "quarterly", "yearly"), true)) {
                throw new InvalidArgumentException("Select a valid billing cycle.");
            }
            if (!isset($body->rates) || !is_array($body->rates) || count($body->rates) > count($this->taskTypes())) {
                throw new InvalidArgumentException("Provide at most one rate for each task type.");
            }
            $rates = array();
            $seen = array();
            foreach ($body->rates as $index => $input) {
                $label = "Rate " . ($index + 1) . ": ";
                $type = isset($input->taskType) && is_string($input->taskType) ? $this->canonicalTaskType($input->taskType) : null;
                if ($type === null || isset($seen[$type])) {
                    throw new InvalidArgumentException($label . "select a unique, valid task type.");
                }
                $seen[$type] = true;
                $productId = isset($input->productId) ? $this->billingPositiveId($input->productId) : null;
                if ($productId === null) {
                    throw new InvalidArgumentException($label . "select a product.");
                }
                $product = SOSSData::Query("products", "itemid:" . $productId);
                if (!$product->success || empty($product->result)) {
                    throw new InvalidArgumentException($label . "the selected product is unavailable.");
                }
                $amount = isset($input->price) ? $input->price : null;
                if ((!is_int($amount) && !is_float($amount) && !is_string($amount)) || !is_numeric($amount) || !is_finite(floatval($amount)) || floatval($amount) < 0 || floatval($amount) > 1000000000) {
                    throw new InvalidArgumentException($label . "enter a price from 0 to 1,000,000,000.");
                }
                if (!isset($input->unit) || !in_array($input->unit, array("hour", "minute"), true)) {
                    throw new InvalidArgumentException($label . "choose per hour or per minute.");
                }
                $rates[] = (object) array("taskType" => $type, "productId" => $productId,
                    "productName" => $product->result[0]->name, "price" => round(floatval($amount), 6), "unit" => $input->unit);
            }
            $revision = isset($body->revision) ? filter_var($body->revision, FILTER_VALIDATE_INT, array("options" => array("min_range" => 0, "max_range" => 2147483646))) : false;
            if ($revision === false) {
                throw new InvalidArgumentException("Reload billing settings before saving.");
            }
            $settings = (object) array("projectId" => intval($project->projectId), "currencyCode" => $currency->code,
                "customerId" => $customerId, "customerName" => $customer->result[0]->name,
                "billingCycle" => $cycle, "rates" => $rates, "revision" => $revision + 1);
            SOSSData::WithServiceNamespaces(array($this->billingNamespace), function () use ($settings, $revision) {
                if ($revision === 0) {
                    $reply = SOSSData::Insert($this->billingNamespace, $settings);
                } else {
                    $reply = SOSSData::UpdateIf($this->billingNamespace, $settings, array("revision" => $revision));
                }
                if (!$reply->success || ($revision > 0 && (!isset($reply->affectedRows) || intval($reply->affectedRows) !== 1))) {
                    throw new RuntimeException("Billing settings could not be saved or were changed by another user. Reload and try again.");
                }
            });
            CacheData::clearObjects($this->billingNamespace);
            return $settings;
        } catch (Exception $error) {
            $res->SetError($error->getMessage());
            return null;
        }
    }

    private function deleteProjectBillingSettings($projectId) {
        SOSSData::WithServiceNamespaces(array($this->billingNamespace), function () use ($projectId) {
            // Project access was checked by DeleteProject; settings use that same access scope.
            $reply = SOSSData::Query($this->billingNamespace, "projectId:" . intval($projectId), null, "asc", 1, 0, null, false);
            if ($reply->success && !empty($reply->result)) {
                SOSSData::Delete($this->billingNamespace, $reply->result);
            }
        });
        CacheData::clearObjects($this->billingNamespace);
    }
}
