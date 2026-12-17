<?php
namespace chat_agent;
require_once dirname(__DIR__) . '/api/service.php';

class MetaWebhookService extends ApiService {
    public function getMessenger($req, $res) { return $this->challenge('messenger', $res); }
    public function getWhatsapp($req, $res) { return $this->challenge('whatsapp', $res); }
    public function postMessenger($req, $res) { return $this->receive('messenger', $req, $res); }
    public function postWhatsapp($req, $res) { return $this->receive('whatsapp', $req, $res); }

    private function challenge($channel, $res) {
        header('Cache-Control: no-store');
        try { $challenge = $this->channels()->verify($channel, $_GET); header('Content-Type: text/plain; charset=utf-8'); echo $challenge; exit; }
        catch (\Throwable $error) { http_response_code(403); $res->SetError('Webhook verification denied.'); return null; }
    }

    private function receive($channel, $req, $res) {
        header('Cache-Control: no-store');
        try { return $this->channels()->accept($channel, $req->Body(false, 1048576), $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''); }
        catch (\LengthException $error) { http_response_code(413); $res->SetError('Webhook payload too large.'); return null; }
        catch (\InvalidArgumentException $error) { http_response_code(403); $res->SetError('Webhook rejected.'); return null; }
        catch (\JsonException $error) { http_response_code(400); $res->SetError('Invalid webhook JSON.'); return null; }
        catch (\Throwable $error) { http_response_code(503); $res->SetError('Webhook unavailable; retry delivery.'); return null; }
    }

    public function postRun($req, $res) {
        header('Cache-Control: no-store');
        try {
            $this->channels()->authorizeWorker($_SERVER['HTTP_X_CHAT_AGENT_WORKER_TOKEN'] ?? '');
            // Release the PHP session before potentially slow AI/provider calls.
            if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
            return $this->runChannelQueue();
        } catch (\InvalidArgumentException $error) { http_response_code(403); $res->SetError('Worker authorization denied.'); return null; }
        catch (\Throwable $error) { http_response_code(503); $res->SetError('Worker unavailable. Check storage and configuration.'); return null; }
    }
}
