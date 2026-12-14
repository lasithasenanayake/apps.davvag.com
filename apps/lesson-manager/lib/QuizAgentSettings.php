<?php
namespace lesson_manager;

/** Tenant-owned quiz-generation configuration, separate from the saved agent catalog. */
final class QuizAgentSettings {
    private $path;
    public function __construct($tenantRoot) {
        $this->path = rtrim($tenantRoot, "/\\") . "/data/lesson-manager/quiz-settings.json";
    }
    public function load($agents) {
        $value = array();
        if (is_file($this->path)) {
            $value = json_decode(file_get_contents($this->path), true);
            if (!is_array($value) || !isset($value["agentCode"]) || !is_string($value["agentCode"])) throw new \RuntimeException("The saved quiz-agent mapping could not be read.");
        }
        $code = isset($value["agentCode"]) ? $value["agentCode"] : "";
        return array("agentCode" => $code, "configured" => $code !== "" && $this->exists($code, $agents));
    }
    public function save($code, $agents) {
        if (!is_string($code)) throw new \InvalidArgumentException("Choose a saved quiz agent.");
        $code = trim($code);
        if ($code !== "" && !$this->exists($code, $agents)) throw new \InvalidArgumentException("This agent is unavailable. Choose an agent from the saved list.");
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new \RuntimeException("Quiz settings could not be saved. Check the tenant data folder permissions.");
        $lock = @fopen($this->path . ".lock", "c");
        if (!$lock || !flock($lock, LOCK_EX)) {
            if ($lock) fclose($lock);
            throw new \RuntimeException("Quiz settings are busy. Please try again.");
        }
        $temporary = $this->path . ".tmp." . bin2hex(random_bytes(6));
        try {
            $json = json_encode(array("version" => 1, "agentCode" => $code), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (file_put_contents($temporary, $json, LOCK_EX) === false || !@rename($temporary, $this->path)) throw new \RuntimeException("Quiz settings could not be saved. Your previous mapping is unchanged.");
        } finally {
            if (is_file($temporary)) @unlink($temporary);
            flock($lock, LOCK_UN); fclose($lock);
        }
        return $this->load($agents);
    }
    private function exists($code, $agents) {
        foreach ($agents as $agent) if (isset($agent["agentCode"]) && $agent["agentCode"] === $code) return true;
        return false;
    }
}
