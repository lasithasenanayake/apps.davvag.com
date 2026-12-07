<?php
/** Shared, tenant-scoped AI agents. Load once, then call AIAgent::Interact/Run. */
require_once __DIR__ . "/Runtime.php";

class AIAgent {
    public static function Providers() { return self::runtime()->providers(); }
    public static function ListAgents() { return self::runtime()->listAgents(); }
    public static function GenerateConfig($input) { return self::runtime()->generateConfig($input); }
    public static function SaveAgent($input) { return self::runtime()->saveAgent($input); }
    public static function DeleteAgent($input) { return self::runtime()->deleteAgent($input); }
    public static function TestAgent($input) { return self::runtime()->testAgent($input); }
    public static function ClearSession($input) { return self::runtime()->clearSession($input); }
    public static function DiscoverModels($input) { return self::runtime()->discoverModels($input); }

    /** Accept an agent code/message/options or the existing array/object payload. */
    public static function Interact($agent, $message = null, $options = array()) {
        return self::runtime()->interactWithAgent(self::input($agent, $message, $options));
    }

    /** Run with explicit workflow/connector/session context. */
    public static function Run($agent, $message = null, $options = array()) {
        return self::runtime()->runAgent(self::input($agent, $message, $options));
    }

    /** Stateless OpenAI Responses chat with server-owned config and caller history. */
    public static function Chat($config, $input) { return self::runtime()->chat($config, $input); }

    private static function runtime() {
        return new \davvag_ai_agent\Runtime();
    }

    private static function input($agent, $message, $options) {
        if (is_array($agent) || is_object($agent)) {
            return $agent;
        }
        $input = is_array($options) ? $options : (is_object($options) ? get_object_vars($options) : array());
        $input["agentCode"] = (string)$agent;
        $input["message"] = (string)$message;
        return $input;
    }
}
