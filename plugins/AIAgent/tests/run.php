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
        expectAgent($catalog->agents[0]["configuration"]["parameters"]["maxTokens"] === 100, "saved numeric maxTokens remain visible to the creator UI");
        $masked = privateAgentMethod(new \davvag_ai_agent\Runtime(), "maskSecrets", array(array("apiKey" => "private-key", "accessToken" => "private-access", "maxTokens" => 16384, "maxOutputTokens" => 65536, "maxInputTokens" => null, "unexpectedToken" => "private-token", "nested" => array("maxTokens" => "not-a-numeric-limit"))));
        expectAgent($masked["maxTokens"] === 16384 && $masked["maxOutputTokens"] === 65536 && $masked["maxInputTokens"] === null, "only numeric token limits are unmasked");
        expectAgent($masked["apiKey"] === "********" && $masked["accessToken"] === "********" && $masked["unexpectedToken"] === "********" && $masked["nested"]["maxTokens"] === "********", "credentials and nonnumeric token fields remain masked");
        $googleModel = privateAgentMethod(new \davvag_ai_agent\Runtime(), "modelMetadata", array("google", "gemini-3.5-flash-lite"));
        expectAgent($googleModel["maxOutputTokens"] === 65536, "Gemini 3.5 Flash-Lite advertises its verified output limit");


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

        $svgText = AIAgent::Interact("support-agent", "Draw an SVG", array("task" => "svg-generation"));
        expectAgent($svgText->success && end($GLOBALS["agentRequests"])->options[CURLOPT_TIMEOUT] === 180, "SVG instruction calls allow local model cold starts");
        $ordinary = AIAgent::Run("support-agent", "Normal question");
        expectAgent($ordinary->success && end($GLOBALS["agentRequests"])->options[CURLOPT_TIMEOUT] === 60, "ordinary agent calls keep their original timeout");

        $googleAgent = $agent; $googleAgent["agentCode"] = "google-svg";
        $googleAgent["configuration"]["provider"] = array("type" => "google", "model" => "gemini-3.5-flash-lite");
        $googleAgent["configuration"]["connection"] = array("baseUrl" => "https://generativelanguage.googleapis.com/v1beta", "resource" => "models/gemini-3.5-flash-lite:generateContent", "httpMethod" => "POST", "auth" => array("apiKey" => "AIza-offline-key"));
        $googleAgent["configuration"]["parameters"]["maxTokens"] = 16384;
        file_put_contents($agentFile, json_encode(array("support-agent" => $agent, "google-svg" => $googleAgent)));
        $GLOBALS["agentProviderResponse"] = (object)array("candidates" => array((object)array("finishReason" => "MAX_TOKENS", "content" => (object)array("parts" => array((object)array("thought" => true, "text" => "Internal analysis"), (object)array("text" => '<svg viewBox="0 0 10 10"><path'))))), "usageMetadata" => (object)array("candidatesTokenCount" => 16384));
        $googleRun = AIAgent::Run("google-svg", "Draw an SVG");
        expectAgent($googleRun->success && $googleRun->finishReason === "length" && $googleRun->providerFinishReason === "MAX_TOKENS", "Gemini MAX_TOKENS is normalized for caller truncation checks");
        expectAgent($googleRun->maxOutputTokens === 16384 && requestPayload()["generationConfig"]["maxOutputTokens"] === 16384, "completion metadata reports the actual request cap");
        expectAgent(strpos($googleRun->reply, "Internal analysis") === false && strpos($googleRun->reply, "<svg") === 0, "Google thought parts are excluded from the final reply");
        file_put_contents($agentFile, $originalAgents);
        $GLOBALS["agentProviderResponse"] = (object)array("output_text" => "Offline reply");

        // Unlimited-SVG requires image + short SVG: input, not generic agent chat.
        $vectorAgent = $agent;
        $vectorAgent["agentCode"] = "vector-agent";
        $vectorAgent["configuration"]["provider"] = array("type" => "lmstudio", "model" => "unlimited-svg");
        $vectorAgent["configuration"]["connection"] = array("endpoint" => "http://localhost:1235/v1/chat/completions", "httpMethod" => "POST");
        $vectorAgent["configuration"]["modalities"] = array("input" => array("text"));
        $vectorAgents = json_encode(array("support-agent" => $agent, "vector-agent" => $vectorAgent));
        file_put_contents($agentFile, $vectorAgents);
        $GLOBALS["agentProviderResponse"] = (object)array("choices" => array((object)array("finish_reason" => "stop", "message" => (object)array("content" => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><circle r="4"/></svg>'))));
        $image = array("type" => "image", "url" => "data:image/png;base64," . base64_encode(str_repeat("fixture-image", 6000)), "mimeType" => "image/png", "size" => 1);
        $result = AIAgent::Interact("vector-agent", "Convert to SVG", array("task" => "svg-vectorization", "content" => array($image)));
        expectAgent($result->success && $result->ephemeralSession, "vectorization uses the saved agent runtime");
        $payload = requestPayload();
        expectAgent(count($payload["messages"]) === 1 && $payload["messages"][0]["role"] === "user", "vectorizer receives no system/profile/history prompt");
        expectAgent($payload["messages"][0]["content"][0]["type"] === "image_url" && $payload["messages"][0]["content"][1]["text"] === " SVG:", "image precedes trained SVG task prefix");
        expectAgent(strlen($image["url"]) > 50000 && $payload["messages"][0]["content"][0]["image_url"]["url"] === $image["url"], "image data URLs larger than 50 KB reach the provider without truncation");
        expectAgent($result->session["recentHistory"][0]["attachments"][0]["size"] === strlen(str_repeat("fixture-image", 6000)), "inline attachment bytes are measured rather than trusting declared size");
        $tooLarge = array("type" => "image", "url" => "data:image/png;base64," . base64_encode(str_repeat("x", 10485761)), "mimeType" => "image/png", "size" => 1);
        $invalid = privateAgentMethod(new \davvag_ai_agent\Runtime(), "normalizeRuntimeContent", array(array($tooLarge), "Test"));
        expectAgent(!$invalid->success && strpos($invalid->message, "10 MB") !== false, "declared size cannot bypass the actual attachment byte limit");
        unset($tooLarge);
        expectAgent($payload["max_tokens"] === 12288 && $payload["temperature"] === 0, "vectorizer has bounded long output and deterministic sampling");
        expectAgent(end($GLOBALS["agentRequests"])->options[CURLOPT_TIMEOUT] === 180 && !count($result->skillResults), "long vector conversion skips unrelated agent skills");
        $requestsBefore = count($GLOBALS["agentRequests"]);
        expectAgent(!AIAgent::Interact("vector-agent", "A horse", array("task" => "svg-vectorization"))->success && count($GLOBALS["agentRequests"]) === $requestsBefore, "vectorizer rejects missing image before inference");
        expectAgent(!AIAgent::Interact("vector-agent", "Normal chat", array("content" => array($image)))->success, "specialized image input does not change ordinary agent modality checks");
        expectAgent(file_get_contents($agentFile) === $vectorAgents, "vectorization never rewrites the saved agent configuration");
        file_put_contents($agentFile, $originalAgents);

        expectAgent(AIAgent::DeleteAgent(array("agentCode" => "support-agent"))->success && count(AIAgent::ListAgents()->agents) === 0, "plugin owns deleting saved agents");
        echo $checks . " AIAgent integration checks passed.\n";
    } finally {
        cleanupAgentTest($testRoot);
    }
}
