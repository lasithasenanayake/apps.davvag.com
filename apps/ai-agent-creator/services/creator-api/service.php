<?php
namespace ai_agent_creator;

require_once((defined("PLUGIN_PATH_LOCAL") ? PLUGIN_PATH_LOCAL : dirname(__DIR__, 4) . "/plugins") . "/AIAgent/AIAgent.php");

/** Compatibility HTTP adapter; the reusable plugin owns all agent behavior. */
class CreatorService extends \davvag_ai_agent\Runtime {
    public function getProviders($req, $res) { return $this->providers(); }
    public function getListAgents($req, $res) { return $this->listAgents(); }
    public function postGenerateConfig($req, $res) { return $this->generateConfig($req->Body(true)); }
    public function postSaveAgent($req, $res) { return $this->saveAgent($req->Body(true)); }
    public function postDeleteAgent($req, $res) { return $this->deleteAgent($req->Body(true)); }
    public function postTestAgent($req, $res) { return $this->testAgent($req->Body(true)); }
    public function postClearSession($req, $res) { return $this->clearSession($req->Body(true)); }
    public function postDiscoverModels($req, $res) { return $this->discoverModels($req->Body(true)); }
    public function postRunAgent($req, $res) { return $this->runAgent($req->Body(true)); }
    public function postInteractWithAgent($req, $res) { return $this->interactWithAgent($req->Body(true)); }
}
