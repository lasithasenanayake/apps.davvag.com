<?php
// Offline contract tests: no external provider, auth server, or tenant data is used.
namespace davvag_ai_agent {
    function curl_init($url) { return (object)array("url" => $url, "options" => array()); }
    function curl_setopt($handle, $option, $value) { $handle->options[$option] = $value; return true; }
    function curl_exec($handle) {
        $GLOBALS["agentRequests"][] = $handle;
        return json_encode($GLOBALS["agentProviderResponse"]);
    }
    function curl_error($handle) { return ""; }
    function curl_getinfo($handle, $option) { return $GLOBALS["agentHttpStatus"]; }
}

namespace {
    if (PHP_SAPI !== "cli") { http_response_code(404); exit; }
    $tenantSource = dirname(__DIR__, 3);
    $testRoot = sys_get_temp_dir() . "/aiagent-plugin-" . bin2hex(random_bytes(6));
    mkdir($testRoot . "/data/ai-agent-creator", 0775, true);
    define("TENANT_RESOURCE_LOCATION", $testRoot);
    define("PLUGIN_PATH_LOCAL", dirname(__DIR__, 2));
    require_once dirname(__DIR__) . "/AIAgent.php";

    class SOSSData {
        public static $records = array();
        public static function Insert($namespace, $record) {
            self::$records[$namespace][] = $record;
            return (object)array("success" => true);
        }
        public static function Query($namespace, $query) {
            return (object)array("success" => true, "result" => array((object)array("id" => 9, "catogory" => "AI Agent")));
        }
    }
    class AgentRequest {
        private $input;
        public function __construct($input) { $this->input = $input; }
        public function Body($decode = true) { return $this->input; }
    }
    $checks = 0;
    function expectAgent($condition, $message) {
        global $checks;
        $checks++;
        if (!$condition) { throw new \RuntimeException($message); }
    }
    function privateAgentMethod($object, $name, $args = array()) {
        return (new \ReflectionMethod($object, $name))->invokeArgs($object, $args);
    }
    function requestPayload() {
        $request = end($GLOBALS["agentRequests"]);
        return json_decode($request->options[CURLOPT_POSTFIELDS], true);
    }
    function cleanupAgentTest($path) {
        foreach (new \DirectoryIterator($path) as $entry) {
            if ($entry->isDot()) { continue; }
            if ($entry->isDir()) { cleanupAgentTest($entry->getPathname()); }
            else { unlink($entry->getPathname()); }
        }
        rmdir($path);
    }

    try {
        $GLOBALS["agentRequests"] = array();
        $GLOBALS["agentHttpStatus"] = 200;
        $GLOBALS["agentProviderResponse"] = (object)array(
            "id" => "response-offline", "model" => "offline-model", "output_text" => "Offline reply",
            "usage" => (object)array("input_tokens" => 10, "output_tokens" => 5, "total_tokens" => 15)
        );
        // This fixture uses the pre-plugin saved format, including real unmasked server secrets.
        $agent = array(
            "agentCode" => "support-agent", "name" => "Support", "description" => "Contract fixture",
            "skills" => array(array("code" => "facts", "name" => "Facts", "type" => "data_query", "enabled" => true, "runMode" => "always", "source" => "json_file", "dataFile" => "plugin-facts.json", "queryFields" => array("text"), "limit" => 5)), "configuration" => array(
                "agent" => array("name" => "Support", "startupPrompt" => "Be helpful"),
                "provider" => array("type" => "openai", "model" => "offline-model", "apiMode" => "responses"),
                "connection" => array("endpoint" => "https://api.openai.com/v1/responses", "httpMethod" => "POST", "auth" => array("apiKey" => "sk-offline-secret")),
                "parameters" => array("maxTokens" => 100),
                "systemUser" => array("password" => "private-agent-password")
            )
        );
        $agentFile = $testRoot . "/data/ai-agent-creator/agents.json";
        file_put_contents($testRoot . "/data/plugin-facts.json", json_encode(array(array("text" => "First question answer"))));
        $originalAgents = json_encode(array("support-agent" => $agent));
        file_put_contents($agentFile, $originalAgents);
        expectAgent(AIAgent::Providers()->success, "provider catalog is available without the creator app");
        expectAgent(!class_exists("ai_agent_creator\\CreatorService", false), "plugin must not load the creator app");
        $catalog = AIAgent::ListAgents();
        expectAgent(count($catalog->agents) === 1 && $catalog->agents[0]["agentCode"] === "support-agent", "legacy saved agent is listed");
        expectAgent(strpos(json_encode($catalog), "sk-offline-secret") === false && strpos(json_encode($catalog), "private-agent-password") === false, "agent catalog masks API keys and passwords");
        expectAgent(file_get_contents($agentFile) === $originalAgents, "listing does not rewrite existing agent storage");

        $options = array("appCode" => "plugin-test", "profile" => array("profileId" => "customer-1"), "conversationKey" => "ticket-1", "context" => array("ticketId" => 1));
        $first = AIAgent::Interact("support-agent", "First question", $options);
        expectAgent($first->success && $first->reply === "Offline reply" && $first->response === $first->reply, "simple static interaction returns the existing reply contract");
        expectAgent($first->billingLogged && $first->usage["totalTokens"] === 15, "usage is logged through SOSSData");
        expectAgent($first->skillResults[0]["status"] === "success" && count($first->skillResults[0]["data"]["matches"]) === 1, "saved data-query skills still resolve tenant data and execute");
        $lastRequest = end($GLOBALS["agentRequests"]);
        expectAgent(in_array("Authorization: Bearer sk-offline-secret", $lastRequest->options[CURLOPT_HTTPHEADER], true), "masked listing does not replace the server credential");
        $second = AIAgent::Interact(array_merge($options, array("agentCode" => "support-agent", "message" => "Second question")));
        expectAgent($second->success && $second->session["sessionId"] === $first->session["sessionId"], "array input continues the same app conversation");
        expectAgent(count($second->session["recentHistory"]) === 4, "saved conversation history survives separate facade calls");
        $other = AIAgent::Interact("support-agent", "Separate question", array_merge($options, array("appCode" => "other-app")));
        expectAgent($other->session["sessionId"] !== $first->session["sessionId"] && count($other->session["recentHistory"]) === 2, "different apps keep separate session histories");
        $sessionsFile = $testRoot . "/data/ai-agent-creator/sessions.json";
        $sessionsBefore = file_get_contents($sessionsFile);
        $ephemeral = AIAgent::Run("support-agent", "Anonymous question");
        expectAgent($ephemeral->success && $ephemeral->ephemeralSession && file_get_contents($sessionsFile) === $sessionsBefore, "anonymous runs do not persist sessions");
        $cleared = AIAgent::ClearSession(array("agentCode" => "support-agent", "profileId" => "customer-1", "sessionId" => $first->session["sessionId"]));
        expectAgent($cleared->success && $cleared->cleared, "static session clearing uses existing storage");
        expectAgent(!AIAgent::Run("missing-agent", "Question")->success, "missing agents return a structured failure");
        expectAgent(!empty(SOSSData::$records["ai_agent_error_log"]), "runtime failures retain error logging");

        if (isset($argv[1])) {
            require_once $argv[1];
            $workflow = SavedAgentWorkflow::run((object)array(
                "agentCode" => "support-agent", "message" => "Workflow question",
                "sessionId" => "workflow-test", "profile" => array("profileId" => "customer-1"),
                "flow" => array("flowCode" => "lesson-manager-generate-quiz"),
                "connector" => array("code" => "lesson-manager")
            ));
            expectAgent($workflow->success && $workflow->session["context"]["lastFlow"]["flowCode"] === "lesson-manager-generate-quiz", "global saved-agent workflow preserves flow context through the plugin");
            $thrown = false;
            try { SavedAgentWorkflow::run(array("agentCode" => "missing-agent", "message" => "Question")); }
            catch (\Exception $error) { $thrown = true; }
            expectAgent($thrown, "workflow executor preserves its exception contract");
            expectAgent(!class_exists("ai_agent_creator\\CreatorService", false), "workflow execution does not load the creator app");
        }

        $chatConfig = array("apiKey" => "sk-chat-secret", "model" => "offline-model", "instructions" => "Chat instructions", "temperature" => 0.4, "maxOutputTokens" => 120);
        $chat = AIAgent::Chat((object)$chatConfig, array(array("role" => "user", "content" => "Hello")));
        $payload = requestPayload();
        expectAgent($chat->success && $chat->responseId === "response-offline" && $chat->usage->total_tokens === 15, "stateless chat retains raw usage and response id");
        expectAgent($payload["instructions"] === "Chat instructions" && $payload["max_output_tokens"] === 120 && $payload["temperature"] === 0.4, "chat settings retain their Responses payload");
        $GLOBALS["agentProviderResponse"] = (object)array("output" => array((object)array("content" => array((object)array("type" => "refusal", "refusal" => "Cannot answer")))));
        expectAgent(AIAgent::Chat($chatConfig, "Hello")->reply === "Cannot answer", "chat retains refusal text");
        $GLOBALS["agentHttpStatus"] = 401;
        $GLOBALS["agentProviderResponse"] = (object)array("error" => (object)array("message" => "Authorization: Bearer sk-secret-provider-value"));
        $error = AIAgent::Chat($chatConfig, "Hello");
        expectAgent(!$error->success && strpos($error->message, "secret-provider-value") === false, "shared transport masks provider credential errors");
        $GLOBALS["agentHttpStatus"] = 200;
        $GLOBALS["agentProviderResponse"] = (object)array("id" => "response-offline", "output_text" => "Offline reply");

        // The UI adapters and migrated callers must retain the same contract.
        require_once $tenantSource . "/apps/ai-agent-creator/services/creator-api/service.php";
        $creator = new \ai_agent_creator\CreatorService();
        expectAgent($creator->getProviders(null, null)->providers === AIAgent::Providers()->providers, "legacy provider endpoint delegates to the shared catalog");
        expectAgent($creator->postRunAgent(new AgentRequest((object)array("agentCode" => "support-agent", "message" => "Legacy run")), null)->success, "legacy RunAgent endpoint still works");
        expectAgent($creator->interactWithAgent(array_merge($options, array("agentCode" => "support-agent", "message" => "Legacy direct call")))->success, "legacy direct PHP interaction still works");
        require_once $tenantSource . "/apps/chat-agent/services/api/service.php";
        $chatService = new \chat_agent\ApiService();
        expectAgent(count(privateAgentMethod($chatService, "savedAgentsForSettings")->agents) === 1, "chat settings list agents through the plugin");
        $answer = privateAgentMethod($chatService, "askAgent", array((object)array("agentCode" => "support-agent", "visitorId" => "customer-1", "sessionKey" => "chat-1"), "Chat question", new \stdClass()));
        expectAgent($answer->success && $answer->response === "Offline reply", "chat agent calls the shared interaction runtime");
        require_once $tenantSource . "/apps/davvag-agent-flow/services/flow-api/service.php";
        $flowService = new \davvag_agent_flow\FlowService();
        expectAgent(isset(privateAgentMethod($flowService, "loadAgents")["support-agent"]), "flow agent catalog retains code-indexed lookup");
        // The ChatGPT service keeps its existing per-app config and history format.
        mkdir($testRoot . "/data/ai-chatgpt-agent", 0775, true);
        file_put_contents($testRoot . "/data/ai-chatgpt-agent/config.json", json_encode(array_merge($chatConfig, array("profileId" => 9))));
        require_once $tenantSource . "/apps/ai-chatgpt-agent/services/agent-api/service.php";
        $chatService = new \ai_chatgpt_agent\AgentService();
        $answer = $chatService->postChat(new AgentRequest((object)array("message" => "Current question", "history" => array((object)array("role" => "assistant", "content" => "Earlier answer")))), null);
        expectAgent($answer->success && $answer->responseId === "response-offline" && count(requestPayload()["input"]) === 2, "ChatGPT endpoint shares transport and preserves client history");

        expectAgent(AIAgent::DeleteAgent(array("agentCode" => "support-agent"))->success && count(AIAgent::ListAgents()->agents) === 0, "plugin owns deleting saved agents");
        echo $checks . " AIAgent integration checks passed.\n";
    } finally {
        cleanupAgentTest($testRoot);
    }
}
