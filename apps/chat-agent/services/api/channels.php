<?php
namespace chat_agent;
require_once dirname(__DIR__, 2) . '/lib/MetaChannels.php';
require_once dirname(__DIR__, 2) . '/lib/Permissions.php';

trait ChannelIntegration {
    protected function channels() { return new MetaChannels(); }

    private function ensureChannelPermissions($res) {
        try { Permissions::ensure(); return true; }
        catch (\Throwable $error) {
            http_response_code(503);
            $res->SetError('Unable to set up chat access automatically. Check the tenant database permissions, then refresh Chat connections.');
            return false;
        }
    }

    private function requireAdministrator($res) {
        // Do not trust the browser's authData cookie for credential administration.
        $user = class_exists('\\Auth') ? \Auth::Autendicate() : null;
        $group = defined('GROUPID') ? GROUPID : (is_object($user) ? ($user->group ?? '') : '');
        if (!in_array(strtolower((string)$group), array('admin', 'sysadmin'), true)) {
            http_response_code(403); $res->SetError('Administrator access is required.'); return false;
        }
        header('Cache-Control: no-store');
        return true;
    }

    private function settingsCsrf() {
        if (session_status() === PHP_SESSION_NONE && !session_start()) { throw new \RuntimeException('An authenticated session is required for settings.'); }
        $slot = 'chat_settings_csrf_' . substr(hash('sha256', defined('TENANT_RESOURCE_LOCATION') ? TENANT_RESOURCE_LOCATION : __DIR__), 0, 16);
        if (empty($_SESSION[$slot])) { $_SESSION[$slot] = bin2hex(random_bytes(32)); }
        return $_SESSION[$slot];
    }

    private function requireSettingsCsrf($body, $res) {
        if (!isset($body->csrf) || !is_string($body->csrf) || !hash_equals($this->settingsCsrf(), $body->csrf)) {
            http_response_code(403); $res->SetError('Refresh settings before trying again.'); return false;
        }
        return true;
    }

    public function postCheckConnection($req, $res) {
        if (!$this->requireAdministrator($res)) { return null; }
        $body = $this->body($req);
        if (!$this->requireSettingsCsrf($body, $res)) { return null; }
        if (!in_array($body->channel ?? '', array('messenger', 'whatsapp'), true)) { $res->SetError('Select Messenger or WhatsApp.'); return null; }
        try { return $this->channels()->check($body->channel); }
        catch (\Throwable $error) { $res->SetError($error->getMessage()); return null; }
    }

    /** Used by the authorized worker, never by an unsigned inbound request. */
    protected function runChannelQueue() {
        return $this->channels()->run(function (&$job, $checkpoint) { $this->processChannelEvent($job, $checkpoint); });
    }

    protected function channelAskAgent($session, $text, $body) { return $this->askAgent($session, $text, $body); }

    private function channelRows($query) {
        $reply = \SOSSData::Query($this->messageNamespace, $query, null, 'desc', 1, 0, null, false);
        if (!$reply || !$reply->success) { throw new \RuntimeException('Chat messages are unavailable.'); }
        return $reply->result;
    }

    private function channelSessionTarget($session) {
        if (!in_array($session->visitorType ?? '', array('messenger', 'whatsapp'), true)) { return null; }
        if (!preg_match('/^meta-(messenger|whatsapp)-([0-9]{1,40})-([0-9]{1,40})$/D', $session->visitorKey ?? '', $matches) || $matches[1] !== $session->visitorType) { throw new \RuntimeException('Channel session identity is invalid.'); }
        return array('channel' => $matches[1], 'accountId' => $matches[2], 'sender' => $matches[3]);
    }

    private function processChannelEvent(&$job, $checkpoint) {
        $c = $this->channels()->settings()[$job['channel']];
        if (!$c['enabled'] || $c['accountId'] !== $job['accountId']) { $checkpoint('disconnected'); return; }
        if (!$this->ensureStore(new ChannelResponse())) { throw new \RuntimeException('Chat storage is unavailable.'); }
        $key = $this->channels()->conversationKey($job['channel'], $job['accountId'], $job['sender']);
        $res = new ChannelResponse();
        $identity = (object)array('sessionKey' => $key, 'visitorKey' => 'meta-' . $job['channel'] . '-' . $job['accountId'] . '-' . $job['sender'], 'type' => $job['channel'], 'profileId' => '', 'name' => $job['name'], 'email' => '');
        $body = (object)array('visitorName' => $job['name'], 'visitorPhone' => $job['channel'] === 'whatsapp' ? $job['sender'] : '', 'context' => array('channel' => $job['channel']));
        $session = $this->findOrCreateSession($identity, $c['agentCode'], $body, $res);
        if (!$session) { throw new \RuntimeException('Unable to save the channel session.'); }
        try {
            $inboundId = 'meta-in-' . substr($job['key'], 6);
            $inbound = $this->channelRows('messageId:' . $inboundId);
            if (!$inbound) {
                $incoming = $this->insertMessage($key, 'visitor', $job['sender'], $job['name'], $job['text'] !== '' ? $job['text'] : '[Non-text message: reply from the channel app]', 'inbound', 'received', $c['agentCode'], null, $res, $inboundId);
                if (!$incoming) { throw new \RuntimeException('Unable to save the incoming message.'); }
                // Store the provider's inbound time, not processing time, for the reply window.
                $incoming->createdAt = gmdate('Y-m-d H:i:s', $job['timestamp']);
                if (!\SOSSData::Update($this->messageNamespace, $incoming)->success) { throw new \RuntimeException('Unable to save the incoming timestamp.'); }
                $session->humanUnreadCount = intval($session->humanUnreadCount) + 1;
                $session->lastSender = 'visitor'; $session->lastMessagePreview = $this->preview($incoming->body); $session->lastMessageAt = $this->now();
                $session->needsHumanReview = 'true';
                if (!$this->saveSession($session, $res)) { throw new \RuntimeException('Unable to save the incoming session status.'); }
            }
            $checkpoint($job['phase'] === 'accepted' ? 'accepted' : 'inbound_stored');
            // A staff member taking over the conversation pauses automated replies.
            if (!isset($job['providerMessageId']) && ($job['text'] === '' || time() - $job['timestamp'] >= 86400 || $session->assignedAgentId !== '' || $session->status === 'spam')) {
                $session->status = 'waiting_human'; $session->needsHumanReview = 'true';
                if (!$this->saveSession($session, $res)) { throw new \RuntimeException('Unable to save handoff.'); }
                $checkpoint('handoff'); return;
            }
            if (!isset($job['reply'])) {
                $run = $this->channelAskAgent($session, $job['text'], $body);
                $reply = is_object($run) && !empty($run->success) ? trim((string)($run->response ?? $run->reply ?? '')) : '';
                if (!$reply) { throw new \RuntimeException('The selected AI agent could not respond.'); }
                $checkpoint('reply_ready', array('reply' => mb_substr($reply, 0, $job['channel'] === 'messenger' ? 2000 : 4096, 'UTF-8')));
            }
            if (!isset($job['providerMessageId'])) {
                if (time() - $job['timestamp'] >= 86400) {
                    $session->status = 'waiting_human'; $session->needsHumanReview = 'true'; $this->saveSession($session, $res); $checkpoint('expired'); return;
                }
                // Persist before network I/O. Uncertain attempts are never automatically resent.
                $checkpoint('sending');
                $providerId = $this->channels()->send($job['channel'], $job['accountId'], $job['sender'], $job['reply']);
                $checkpoint('accepted', array('providerMessageId' => $providerId));
            }
            $outboundId = 'meta-out-' . substr($job['key'], 6);
            if (!$this->channelRows('messageId:' . $outboundId) && !$this->insertMessage($key, 'ai_agent', $c['agentCode'], 'AI Agent', $job['reply'], 'outbound', 'accepted', $c['agentCode'], null, $res, $outboundId)) { throw new \RuntimeException('Unable to save the AI reply.'); }
            $session->status = 'ai_answered'; $session->needsHumanReview = 'false'; $session->lastSender = 'ai_agent'; $session->lastMessagePreview = $this->preview($job['reply']); $session->updatedAt = $this->now();
            if (!$this->saveSession($session, $res)) { throw new \RuntimeException('Unable to save reply status.'); }
            $checkpoint('complete');
        } catch (\Throwable $error) {
            $session->status = 'waiting_human'; $session->needsHumanReview = 'true'; $this->saveSession($session, $res); throw $error;
        }
    }

    private function validateChannelHumanReply($session, $text) {
        $target = $this->channelSessionTarget($session);
        if (!$target) { return null; }
        $last = $this->channelRows('sessionKey:' . $session->sessionKey . ',direction:inbound');
        if (!$last || time() - strtotime($last[0]->createdAt . ' UTC') >= 86400) { throw new \RuntimeException('The 24-hour reply window has ended. Reply using Meta tools or an approved template.'); }
        $max = $target['channel'] === 'messenger' ? 2000 : 4096;
        if (mb_strlen($text, 'UTF-8') > $max) { throw new \InvalidArgumentException('This channel supports up to ' . $max . ' characters per reply.'); }
        return $target;
    }
}

/** Keep queue errors internal; public webhook responses never include record data. */
class ChannelResponse {
    public $error;
    public function SetError($message) { $this->error = $message; }
}
