<?php
/** Isolated integration tests: no live database, AI provider or Meta requests. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$framework = $argv[1] ?? dirname(__DIR__, 5);
$fixture = rtrim($framework, '/\\') . '/.tmp/chat-meta-test-' . bin2hex(random_bytes(8));
mkdir($fixture, 0700, true);
session_save_path($fixture);
set_error_handler(function ($severity, $message, $file, $line) { if (error_reporting() & $severity) { throw new ErrorException($message, 0, $severity, $file, $line); } return false; });
define('TENANT_RESOURCE_LOCATION', $fixture);
define('AUTH_DOMAIN', 'chat-test-auth.example');
define('PLUGIN_PATH_LOCAL', $framework . '/davvag-core/localhost/plugins');

class Auth {
    public static $user;
    public static function Autendicate() { return self::$user; }
}
class CacheData {
    public static $cleared = array();
    public static function clearObjects($name) { self::$cleared[] = $name; }
}
class SOSSData {
    public static $tables = array();
    public static $failOutbound = false;
    public static $failPermissions = false;
    public static function Query($table, $query = '', $version = null, $sorting = 'asc', $limit = 500, $offset = 0, $tenant = null, $view = false) {
        if ($table === 'usergroup_permission' && self::$failPermissions) { return (object)array('success' => false); }
        $rows = array_values(self::$tables[$table] ?? array());
        foreach (explode(',', (string)$query) as $condition) {
            if ($condition === '') { continue; }
            list($key, $value) = explode(':', $condition, 2);
            $rows = array_values(array_filter($rows, function ($row) use ($key, $value) { return (string)($row->$key ?? '') === $value; }));
        }
        if (strtolower($sorting) === 'desc') { $rows = array_reverse($rows); }
        return (object)array('success' => true, 'result' => unserialize(serialize(array_slice($rows, $offset, $limit))));
    }
    public static function Insert($table, $row) {
        if (self::$failOutbound && $table === 'chat_agent_message' && $row->direction === 'outbound') { return (object)array('success' => false); }
        $copy = clone $row; $copy->id = !empty(self::$tables[$table]) ? max(array_keys(self::$tables[$table])) + 1 : 1;
        self::$tables[$table][$copy->id] = $copy;
        return (object)array('success' => true, 'result' => (object)array('generatedId' => $copy->id));
    }
    public static function Update($table, $row) {
        if (!isset($row->id)) { return (object)array('success' => false); }
        self::$tables[$table][$row->id] = clone $row;
        return (object)array('success' => true);
    }
}
require_once dirname(__DIR__) . '/services/webhook/service.php';
class TestApi extends \chat_agent\ApiService {
    public $store; public $aiCalls = array(); public $failAi = false;
    protected function channels() { return $this->store; }
    protected function channelAskAgent($session, $text, $body) {
        $this->aiCalls[] = $session->agentCode;
        if ($this->failAi) { return (object)array('success' => false); }
        return (object)array('success' => true, 'response' => 'Reply from ' . $session->agentCode);
    }
    public function work() { return $this->runChannelQueue(); }
}
class TestRequest {
    private $body;
    public function __construct($body) { $this->body = $body; }
    public function Body($json = true, $limit = null) { return $this->body; }
}
function expect($condition, $label) { if (!$condition) { throw new RuntimeException('FAIL: ' . $label); } $GLOBALS['checks']++; }
function rejected($callback, $label) {
    $thrown = false; try { $callback(); } catch (Throwable $error) { $thrown = true; }
    expect($thrown, $label);
}
function messenger($id, $sender = '900', $text = 'Hello', $timestamp = null) {
    return array('object' => 'page', 'entry' => array(array('id' => '100', 'messaging' => array(array('sender' => array('id' => $sender), 'recipient' => array('id' => '100'), 'timestamp' => ($timestamp ?? time()) * 1000, 'message' => array('mid' => $id, 'text' => $text))))));
}
function whatsapp($id, $type = 'text') {
    return array('object' => 'whatsapp_business_account', 'entry' => array(array('id' => '200', 'changes' => array(array('field' => 'messages', 'value' => array('metadata' => array('phone_number_id' => '300'), 'contacts' => array(array('wa_id' => '900', 'profile' => array('name' => 'Test buyer'))), 'messages' => array(array('id' => $id, 'from' => '900', 'timestamp' => (string)time(), 'type' => $type, 'text' => array('body' => 'WhatsApp question')))))))));
}
function accept($store, $channel, $body) {
    $raw = json_encode($body);
    return $store->accept($channel, $raw, 'sha256=' . hash_hmac('sha256', $raw, str_repeat('s', 32)));
}
$checks = 0; $requests = array();
try {
    $serverBefore = $_SERVER;
    try {
        $_SERVER = array('HTTP_HOST' => 'shop.example.test', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/components/index.php');
        expect(\chat_agent\MetaChannels::detectBaseUrl() === 'https://shop.example.test', 'root-domain HTTPS address detected');
        $_SERVER['SCRIPT_NAME'] = '/sales/portal/components/index.php';
        expect(\chat_agent\MetaChannels::detectBaseUrl() === 'https://shop.example.test/sales/portal', 'nested application subfolder detected');
        $_SERVER['HTTPS'] = 'off'; $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        expect(\chat_agent\MetaChannels::detectBaseUrl() === 'http://shop.example.test/sales/portal', 'untrusted forwarded headers do not select callback origin');
        expect(\chat_agent\MetaChannels::detectBaseUrl('https://public.example.test/customer-area') === 'https://public.example.test/customer-area', 'authenticated browser address supports HTTPS proxy and public path prefix');
        $_SERVER['HTTP_HOST'] = 'shop.example.test@evil.example.test';
        expect(\chat_agent\MetaChannels::detectBaseUrl() === '', 'malformed host rejected');
        rejected(function () { \chat_agent\MetaChannels::detectBaseUrl('https://example.test/?secret=bad'); }, 'detected address rejects query strings');
        rejected(function () { \chat_agent\MetaChannels::detectBaseUrl('https://user:password@example.test'); }, 'detected address rejects userinfo');
        $urlStore = new \chat_agent\MetaChannels($fixture . '/url-private');
        $urlSaved = $urlStore->save(array('revision' => 0, 'defaultAgentCode' => 'web-agent', 'baseUrl' => '', 'applicationUrl' => 'https://hosted.example.test/app'), array('web-agent'));
        expect($urlSaved['baseUrl'] === 'https://hosted.example.test/app' && $urlSaved['baseUrlOverride'] === '', 'automatic address does not require manual URL input');
        expect($urlStore->settings()['baseUrl'] === '', 'automatic mode does not pin the current hostname in storage');
        expect($urlSaved['messenger']['webhookUrl'] === 'https://hosted.example.test/app/components/chat-agent/webhook/service/Messenger', 'automatic callback includes deployment folder');
        expect($urlStore->safeSettings('https://moved.example.test/new-folder')['workerUrl'] === 'https://moved.example.test/new-folder/components/chat-agent/webhook/service/Run', 'automatic URLs follow hosting changes');
        $urlSaved = $urlStore->save(array('revision' => 1, 'baseUrl' => 'https://custom.example.test/service', 'applicationUrl' => 'https://hosted.example.test/app'), array('web-agent'));
        expect($urlSaved['baseUrl'] === 'https://custom.example.test/service', 'explicit public address override preserved');
        $urlSaved = $urlStore->save(array('revision' => 2, 'baseUrl' => '', 'applicationUrl' => 'https://hosted.example.test/app'), array('web-agent'));
        expect($urlSaved['baseUrl'] === 'https://hosted.example.test/app', 'clearing override restores automatic address');
        $urlSaved = $urlStore->save(array('revision' => 3, 'applicationUrl' => 'http://localhost:8080/davvag-core'), array('web-agent'));
        expect($urlSaved['baseUrl'] === 'http://localhost:8080/davvag-core', 'paused local configuration can be saved without a public URL');
        rejected(function () use ($urlStore) { $urlStore->save(array('revision' => 4, 'applicationUrl' => 'http://localhost:8080/davvag-core', 'messenger' => array('enabled' => true)), array('web-agent')); }, 'enabling live replies still requires HTTPS');
    } finally { $_SERVER = $serverBefore; }
    $store = new \chat_agent\MetaChannels($fixture . '/private', function ($method, $url, $token, $payload) use (&$requests) {
        $requests[] = compact('method', 'url', 'token', 'payload');
        if ($method === 'GET') { return array('id' => strpos($url, '/100?') !== false ? '100' : '300', 'name' => 'Test account'); }
        return strpos($url, '/100/messages') !== false ? array('message_id' => 'meta-' . count($requests)) : array('messages' => array(array('id' => 'wa-' . count($requests))));
    });
    $channel = array('enabled' => true, 'accountId' => '100', 'agentCode' => 'sales-agent', 'accessToken' => 'fictional-access-token', 'appSecret' => str_repeat('s', 32), 'verifyToken' => 'fictional-verify-token');
    $input = array('revision' => 0, 'defaultAgentCode' => 'web-agent', 'baseUrl' => 'https://example.test/store', 'workerToken' => str_repeat('w', 40), 'messenger' => $channel, 'whatsapp' => array_merge($channel, array('accountId' => '300', 'agentCode' => 'support-agent')));
    $agents = array('web-agent', 'sales-agent', 'support-agent');
    $safe = $store->save($input, $agents);
    expect($safe['revision'] === 1, 'configuration persisted');
    expect($safe['messenger']['webhookUrl'] === 'https://example.test/store/components/chat-agent/webhook/service/Messenger', 'subfolder callback');
    expect(!isset($safe['messenger']['accessToken'], $safe['messenger']['appSecret'], $safe['messenger']['verifyToken'], $safe['workerToken']), 'secrets omitted from response');
    expect(strpos(file_get_contents($fixture . '/private/settings.php'), 'fictional-access-token') === false, 'credentials encrypted at rest');
    expect(substr(file_get_contents($fixture . '/private/settings.php'), 0, strlen(\chat_agent\MetaChannels::GUARD)) === \chat_agent\MetaChannels::GUARD, 'stored file has PHP guard');
    rejected(function () use ($store, $input, $agents) { $store->save($input, $agents); }, 'stale revision rejected');
    $patch = array('revision' => 1, 'messenger' => array('accessToken' => '', 'appSecret' => '', 'verifyToken' => ''));
    $store->save($patch, $agents);
    expect($store->settings()['messenger']['accessToken'] === 'fictional-access-token', 'blank secrets preserved');
    rejected(function () use ($store, $agents) { $store->save(array('revision' => 2, 'messenger' => array('agentCode' => 'unknown')), $agents); }, 'unknown saved agent rejected');
    rejected(function () use ($store, $agents) { $store->save(array('revision' => 2, 'baseUrl' => 'http://example.test'), $agents); }, 'HTTP callback rejected');
    expect($store->verify('messenger', array('hub_mode' => 'subscribe', 'hub_verify_token' => 'fictional-verify-token', 'hub_challenge' => '12345')) === '12345', 'GET verification challenge');
    rejected(function () use ($store) { $store->verify('whatsapp', array('hub_mode' => 'subscribe', 'hub_verify_token' => 'wrong', 'hub_challenge' => '123')); }, 'wrong verification token rejected');
    rejected(function () use ($store) { $store->accept('messenger', json_encode(messenger('unsigned')), 'sha256=invalid'); }, 'forged signatures rejected');
    rejected(function () use ($store) { $store->authorizeWorker('wrong'); }, 'worker requires secret');
    $store->authorizeWorker(str_repeat('w', 40));
    expect($store->check('messenger')['success'], 'saved credential check uses Meta read endpoint');
    expect(strpos($requests[0]['url'], 'fictional-access-token') === false, 'token excluded from Graph URL');
    expect(accept($store, 'messenger', messenger('m1'))['queued'] === 1, 'Messenger incoming text queued');
    expect(accept($store, 'messenger', messenger('m1'))['queued'] === 0, 'duplicate provider message ignored');
    $echo = messenger('echo'); $echo['entry'][0]['messaging'][0]['message']['is_echo'] = true;
    expect(accept($store, 'messenger', $echo)['queued'] === 0, 'Messenger echo ignored');
    $wrong = messenger('wrong-account'); $wrong['entry'][0]['id'] = '999';
    expect(accept($store, 'messenger', $wrong)['queued'] === 0, 'wrong account ignored');
    expect(accept($store, 'whatsapp', whatsapp('w1'))['queued'] === 1, 'WhatsApp incoming text queued');
    $statuses = whatsapp('status'); unset($statuses['entry'][0]['changes'][0]['value']['messages']);
    expect(accept($store, 'whatsapp', $statuses)['queued'] === 0, 'delivery status-only webhook ignored');
    $api = new TestApi(); $api->store = $store;
    expect($api->work()['processed'] === 2, 'worker processes both channels');
    sort($api->aiCalls);
    expect($api->aiCalls === array('sales-agent', 'support-agent'), 'channel-specific saved agents selected');
    expect(count(SOSSData::$tables['chat_agent_session']) === 2, 'sessions separated by channel/account/sender');
    expect(count(SOSSData::$tables['chat_agent_message']) === 4, 'incoming and accepted outgoing stored in inbox');
    expect(count($requests) === 3, 'one provider reply per incoming text');
    expect($api->work()['processed'] === 0 && count($requests) === 3, 'repeated worker does not resend');
    $sends = array_values(array_filter($requests, function ($r) { return $r['method'] === 'POST'; }));
    $messengerSend = array_values(array_filter($sends, function ($r) { return isset($r['payload']['messaging_type']); }))[0];
    $whatsappSend = array_values(array_filter($sends, function ($r) { return isset($r['payload']['messaging_product']); }))[0];
    expect($messengerSend['payload']['messaging_type'] === 'RESPONSE', 'Messenger uses response messaging type');
    expect($whatsappSend['payload']['messaging_product'] === 'whatsapp', 'WhatsApp send envelope');
    accept($store, 'whatsapp', whatsapp('attachment', 'image'));
    $api->work();
    expect(count($api->aiCalls) === 2 && count($requests) === 3, 'unsupported media handed to staff without AI/send');
    $wa = array_values(array_filter(SOSSData::$tables['chat_agent_session'], function ($s) { return $s->visitorType === 'whatsapp'; }))[0];
    expect($wa->needsHumanReview === 'true', 'unsupported message highlighted');
    $ms = array_values(array_filter(SOSSData::$tables['chat_agent_session'], function ($s) { return $s->visitorType === 'messenger'; }))[0];
    $ms->assignedAgentId = 'staff-1'; SOSSData::Update('chat_agent_session', $ms);
    accept($store, 'messenger', messenger('assigned')); $api->work();
    expect(count($api->aiCalls) === 2, 'staff assignment pauses AI');
    accept($store, 'messenger', messenger('old', '901', 'Late event', time() - 90000)); $api->work();
    expect(count($api->aiCalls) === 2, 'stale incoming event does not trigger outbound reply');
    $api->failAi = true; accept($store, 'messenger', messenger('ai-failure', '902')); $api->work();
    $failed = array_values(array_filter(SOSSData::$tables['chat_agent_session'], function ($s) { return strpos($s->visitorKey, '-902') !== false; }))[0];
    expect($failed->needsHumanReview === 'true' && count($requests) === 3, 'AI failure handoff without fabricated reply');
    $api->failAi = false;
    // Accepted send followed by failed database persistence: recover without another send.
    SOSSData::$failOutbound = true; accept($store, 'messenger', messenger('db-failure', '903')); $api->work();
    expect(count($requests) === 4, 'provider accepted before simulated persistence failure');
    SOSSData::$failOutbound = false;
    $reflection = new ReflectionClass($store); $read = $reflection->getMethod('read'); $write = $reflection->getMethod('write');
    foreach (glob($fixture . '/private/event-*.php') as $file) {
        $key = basename($file, '.php'); $job = $read->invoke($store, $key);
        if ($job['id'] === 'db-failure') { $job['availableAt'] = 0; $write->invoke($store, $key, $job); }
    }
    $api->work();
    expect(count($requests) === 4, 'accepted send not repeated during database recovery');
    // A crashed/in-flight send is held for review, not retried.
    accept($store, 'messenger', messenger('uncertain', '904'));
    foreach (glob($fixture . '/private/event-*.php') as $file) {
        $key = basename($file, '.php'); $job = $read->invoke($store, $key);
        if ($job['id'] === 'uncertain') { $job['phase'] = 'sending'; $write->invoke($store, $key, $job); }
    }
    $api->work(); expect(count($requests) === 4, 'uncertain send is not retried');
    mkdir($fixture . '/data/ai-agent-creator', 0700, true);
    file_put_contents($fixture . '/data/ai-agent-creator/agents.json', json_encode(array(
        array('agentCode' => 'web-agent', 'name' => 'Website', 'description' => 'Test agent'),
        array('agentCode' => 'sales-agent', 'name' => 'Sales', 'description' => ''),
        array('agentCode' => 'support-agent', 'name' => 'Support', 'description' => '')
    )));
    Auth::$user = (object)array('group' => 'staff');
    $res = new \chat_agent\ChannelResponse(); $api->postSettings(new TestRequest((object)array()), $res);
    expect($res->error === 'Administrator access is required.', 'staff cannot access connection settings');
    Auth::$user = null; $_COOKIE['authData'] = json_encode(array('group' => 'sysadmin'));
    $res = new \chat_agent\ChannelResponse(); $api->postSettings(new TestRequest((object)array()), $res);
    expect($res->error === 'Administrator access is required.', 'forged authData cookie cannot grant admin');
    expect(empty(SOSSData::$tables['usergroup_permission']), 'non-admin requests never install permissions');
    rejected(function () { \chat_agent\Permissions::ensure(); }, 'permission installer rejects unauthenticated calls');
    Auth::$user = (object)array('group' => 'admin');
    $res = new \chat_agent\ChannelResponse(); $settings = $api->postSettings(new TestRequest((object)array()), $res);
    expect($settings->success && count($settings->agents) === 3 && strlen($settings->csrf) === 64, 'admin loads saved agents and CSRF token');
    expect(count(SOSSData::$tables['usergroup_permission']) === 9, 'opening settings automatically registers all nine route grants');
    $permissions = array_values(SOSSData::$tables['usergroup_permission']);
    expect(count(array_filter($permissions, function ($p) { return $p->domain === AUTH_DOMAIN && $p->appCode === 'chat-agent' && $p->type === 'service'; })) === 9, 'automatic grants stay in the intended app and authentication domain');
    $anonymous = array_values(array_filter($permissions, function ($p) { return $p->groupid === 'anonymous'; }));
    $anonymousOperations = array_map(function ($p) { return $p->code . '/' . $p->operation; }, $anonymous); sort($anonymousOperations);
    expect($anonymousOperations === array('webhook/Messenger', 'webhook/Run', 'webhook/Whatsapp'), 'anonymous receives only signed intake and token-protected worker grants');
    expect(CacheData::$cleared === array('sys_access'), 'new grants invalidate the access cache');
    $firstPermission = reset(SOSSData::$tables['usergroup_permission']);
    $firstPermission->description = 'Preserve this existing note';
    $res = new \chat_agent\ChannelResponse(); $api->postSettings(new TestRequest((object)array()), $res);
    expect(count(SOSSData::$tables['usergroup_permission']) === 9 && count(CacheData::$cleared) === 1, 'repeat settings visits do not duplicate grants or clear unchanged cache');
    expect(SOSSData::$tables['usergroup_permission'][$firstPermission->id]->description === 'Preserve this existing note', 'existing permission data preserved');
    unset(SOSSData::$tables['usergroup_permission'][$anonymous[1]->id]);
    $res = new \chat_agent\ChannelResponse(); $api->postSettings(new TestRequest((object)array()), $res);
    expect(count(SOSSData::$tables['usergroup_permission']) === 9 && count(CacheData::$cleared) === 2, 'missing grant repaired on next settings visit');
    SOSSData::$failPermissions = true;
    $res = new \chat_agent\ChannelResponse(); $unavailable = $api->postSettings(new TestRequest((object)array()), $res);
    expect($unavailable === null && strpos($res->error, 'Unable to set up chat access automatically.') === 0, 'database setup failure gives an actionable settings error');
    SOSSData::$failPermissions = false;
    $res = new \chat_agent\ChannelResponse(); $retried = $api->postSettings(new TestRequest((object)array()), $res);
    expect($retried && $retried->success, 'refresh retries automatic setup after database recovery');
    expect(strpos(json_encode($settings), 'fictional-access-token') === false, 'settings endpoint never exposes credentials');
    $res = new \chat_agent\ChannelResponse(); $api->postSaveSettings(new TestRequest((object)array('defaultAgentCode' => 'web-agent')), $res);
    expect($res->error === 'Refresh settings before trying again.', 'settings mutation requires CSRF');
    $saveBody = (object)array('defaultAgentCode' => 'web-agent', 'csrf' => $settings->csrf, 'revision' => $store->settings()['revision']);
    $res = new \chat_agent\ChannelResponse(); $savedSettings = $api->postSaveSettings(new TestRequest($saveBody), $res);
    expect($savedSettings && $savedSettings->success && $savedSettings->defaultAgentCode === 'web-agent', 'admin settings save uses shared agent catalog');
    $res = new \chat_agent\ChannelResponse(); $checked = $api->postCheckConnection(new TestRequest((object)array('channel' => 'whatsapp', 'csrf' => $settings->csrf)), $res);
    expect($checked && $checked['success'], 'authorized credential check endpoint');
    // A public browser identity cannot reuse a channel session, even if its key is known.
    $find = (new ReflectionClass($api))->getMethod('findOrCreateSession');
    $res = new \chat_agent\ChannelResponse();
    $found = $find->invoke($api, (object)array('sessionKey' => $ms->sessionKey, 'type' => 'anonymous'), 'web-agent', (object)array(), $res);
    expect($found === null && $res->error, 'website identity cannot open channel conversation');
    unset($_COOKIE['authData']);
    Auth::$user = (object)array('group' => 'staff');
    $res = new \chat_agent\ChannelResponse(); $sessions = $api->postListSessions(new TestRequest((object)array()), $res);
    expect(isset($sessions->csrf), 'human inbox receives CSRF token');
    $countBeforeReply = count($requests);
    $res = new \chat_agent\ChannelResponse();
    $humanReply = $api->postHumanReply(new TestRequest((object)array('sessionKey' => $wa->sessionKey, 'message' => 'A staff reply', 'csrf' => $sessions->csrf)), $res);
    expect($humanReply && $humanReply->success && count($requests) === $countBeforeReply + 1, 'human inbox sends reply to originating channel');
    SOSSData::$failOutbound = true;
    $res = new \chat_agent\ChannelResponse();
    $api->postHumanReply(new TestRequest((object)array('sessionKey' => $wa->sessionKey, 'message' => 'Do not send if storage fails', 'csrf' => $sessions->csrf)), $res);
    expect(count($requests) === $countBeforeReply + 1, 'failed message persistence does not send human reply');
    SOSSData::$failOutbound = false;
    $s = $store->settings(); $store->save(array('revision' => $s['revision'], 'messenger' => array('clearCredentials' => true)), $agents);
    $c = $store->settings()['messenger'];
    expect(!$c['enabled'] && !$c['accessToken'] && !$c['appSecret'] && !$c['verifyToken'], 'disconnect clears secrets and disables replies');
    echo 'PASS: ' . $checks . " Meta connection, routing, queue, security and recovery checks.\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
    $base = realpath($fixture); $allowed = realpath($framework . '/.tmp');
    if ($base && $allowed && strpos($base, $allowed . DIRECTORY_SEPARATOR) === 0) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
        rmdir($base);
    }
}
