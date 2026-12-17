<?php
namespace chat_agent;

/** Tenant-local Meta credentials and a durable, deduplicated inbound queue. */
class MetaChannels {
    const GUARD = "<?php http_response_code(404); exit; ?>\n";
    private $root;
    private $transport;

    public function __construct($root = null, $transport = null) {
        $tenant = defined('TENANT_RESOURCE_LOCATION') ? TENANT_RESOURCE_LOCATION : dirname(__DIR__, 3);
        $this->root = $root ?: (getenv('DAVVAG_CHAT_PRIVATE_ROOT') ?: $tenant . '/data/chat-agent/private');
        $this->transport = $transport;
    }

    private function prepare() {
        if (!is_dir($this->root) && !mkdir($this->root, 0700, true)) { throw new \RuntimeException('Private chat storage is unavailable.'); }
        // PHP guards also protect records on hosts which do not honor .htaccess.
        if (!is_file($this->root . '/.htaccess') && file_put_contents($this->root . '/.htaccess', "Require all denied\n") === false) { throw new \RuntimeException('Private chat storage cannot be protected.'); }
    }

    public function locked($name, $callback, $wait = true) {
        $this->prepare();
        $handle = fopen($this->root . '/' . $name . '.lock.php', 'c+');
        if (!$handle) { throw new \RuntimeException('Chat storage is unavailable.'); }
        if (!flock($handle, LOCK_EX | ($wait ? 0 : LOCK_NB))) { fclose($handle); return null; }
        try {
            if (fstat($handle)['size'] === 0) { fwrite($handle, self::GUARD); fflush($handle); }
            return $callback();
        } finally { flock($handle, LOCK_UN); fclose($handle); }
    }

    private function key() {
        $file = $this->root . '/key.php';
        if (!is_file($file)) {
            $this->locked('key', function () use ($file) {
                if (!is_file($file)) { $this->atomic($file, self::GUARD . base64_encode(random_bytes(32))); }
            });
        }
        $raw = file_get_contents($file);
        $key = substr($raw, 0, strlen(self::GUARD)) === self::GUARD ? base64_decode(substr($raw, strlen(self::GUARD)), true) : false;
        if ($key === false || strlen($key) !== 32) { throw new \RuntimeException('Private chat key is unavailable.'); }
        return $key;
    }

    private function atomic($file, $contents) {
        $temp = $this->root . '/tmp-' . bin2hex(random_bytes(12)) . '.php';
        if (file_put_contents($temp, $contents, LOCK_EX) === false) { throw new \RuntimeException('Unable to save chat configuration.'); }
        @chmod($temp, 0600);
        if (!rename($temp, $file)) { @unlink($temp); throw new \RuntimeException('Unable to save chat configuration.'); }
    }

    private function write($name, $value) {
        $this->prepare(); $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt(json_encode($value, JSON_THROW_ON_ERROR), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, $name);
        if ($cipher === false) { throw new \RuntimeException('Unable to protect chat configuration.'); }
        $this->atomic($this->root . '/' . $name . '.php', self::GUARD . base64_encode($iv . $tag . $cipher));
    }

    private function read($name, $default = array()) {
        $file = $this->root . '/' . $name . '.php';
        if (!is_file($file)) { return $default; }
        $raw = file_get_contents($file);
        if (substr($raw, 0, strlen(self::GUARD)) !== self::GUARD) { throw new \RuntimeException('Private chat data is invalid.'); }
        $bytes = base64_decode(substr($raw, strlen(self::GUARD)), true);
        if ($bytes === false || strlen($bytes) < 29) { throw new \RuntimeException('Private chat data is invalid.'); }
        if (!is_file($this->root . '/key.php')) { throw new \RuntimeException('Restore the private chat key from backup.'); }
        $json = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), $name);
        if ($json === false) { throw new \RuntimeException('Private chat data cannot be decrypted.'); }
        return json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    }

    public function settings() {
        $channel = array('enabled' => false, 'accountId' => '', 'agentCode' => '', 'accessToken' => '', 'appSecret' => '', 'verifyToken' => '');
        $s = array_replace(array('revision' => 0, 'baseUrl' => '', 'apiVersion' => 'v26.0', 'workerToken' => '', 'defaultAgentCode' => '', 'updatedAt' => ''), $this->read('settings'));
        foreach (array('messenger', 'whatsapp') as $name) { $s[$name] = array_replace($channel, $s[$name] ?? array()); }
        return $s;
    }

    /** Browser-derived addresses are passed only by the authenticated settings handlers. */
    public static function detectBaseUrl($applicationUrl = null) {
        if ($applicationUrl !== null && $applicationUrl !== '') {
            $applicationUrl = self::text($applicationUrl, 300);
            $parts = parse_url($applicationUrl);
            if (!filter_var($applicationUrl, FILTER_VALIDATE_URL) || !in_array($parts['scheme'] ?? '', array('https', 'http'), true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                throw new \InvalidArgumentException('Unable to detect the application address. Refresh the page or use a custom public address.');
            }
            return rtrim($applicationUrl, '/');
        }
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (!is_string($host) || !preg_match('/^(?:[A-Za-z0-9.-]+|\[[A-Fa-f0-9:]+\])(?::[0-9]{1,5})?$/D', $host)) { return ''; }
        $secure = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
        // Do not trust arbitrary forwarded headers. The settings UI supplies the browser's
        // actual public address when HTTPS terminates at a reverse proxy.
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $path = preg_match('#^(.*)/components/index\.php$#D', $script, $match) ? $match[1] : '';
        if (preg_match('/[\x00-\x20?#]/', $path)) { return ''; }
        $url = ($secure ? 'https://' : 'http://') . $host . rtrim($path, '/');
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }

    public function safeSettings($applicationUrl = null) {
        $s = $this->settings(); $s['hasWorkerToken'] = $s['workerToken'] !== ''; unset($s['workerToken']);
        $s['baseUrlOverride'] = $s['baseUrl'];
        $s['detectedBaseUrl'] = self::detectBaseUrl($applicationUrl);
        $s['baseUrl'] = $s['baseUrlOverride'] ?: $s['detectedBaseUrl'];
        foreach (array('messenger', 'whatsapp') as $name) {
            foreach (array('accessToken', 'appSecret', 'verifyToken') as $key) { $s[$name]['has' . ucfirst($key)] = $s[$name][$key] !== ''; unset($s[$name][$key]); }
            $s[$name]['webhookUrl'] = $s['baseUrl'] ? $s['baseUrl'] . '/components/chat-agent/webhook/service/' . ucfirst($name) : '';
        }
        $s['workerUrl'] = $s['baseUrl'] ? $s['baseUrl'] . '/components/chat-agent/webhook/service/Run' : '';
        return $s;
    }

    public function save($input, $agentCodes) {
        return $this->locked('settings', function () use ($input, $agentCodes) {
            $s = $this->settings();
            if (!isset($input['revision']) || !is_int($input['revision']) || $input['revision'] !== $s['revision']) { throw new \InvalidArgumentException('Settings changed. Refresh before saving again.'); }
            foreach (array('defaultAgentCode', 'baseUrl', 'apiVersion', 'workerToken') as $key) {
                if (isset($input[$key])) { $value = self::text($input[$key], $key === 'workerToken' ? 256 : 300); if ($key !== 'workerToken' || $value !== '') { $s[$key] = $value; } }
            }
            if (!in_array($s['defaultAgentCode'], $agentCodes, true)) { throw new \InvalidArgumentException('Select a saved default AI agent.'); }
            if (!preg_match('/^v[0-9]{2,3}\.0$/D', $s['apiVersion'])) { throw new \InvalidArgumentException('Enter a Graph API version such as v26.0.'); }
            $s['baseUrl'] = rtrim($s['baseUrl'], '/'); $url = parse_url($s['baseUrl']);
            if ($s['baseUrl'] !== '' && (!filter_var($s['baseUrl'], FILTER_VALIDATE_URL) || ($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']))) { throw new \InvalidArgumentException('Enter the public HTTPS application base URL, without a query or fragment.'); }
            $applicationUrl = $input['applicationUrl'] ?? null;
            $effectiveBaseUrl = $s['baseUrl'] ?: self::detectBaseUrl($applicationUrl);
            foreach (array('messenger', 'whatsapp') as $name) {
                $patch = $input[$name] ?? array();
                if (!is_array($patch)) { throw new \InvalidArgumentException('Invalid channel settings.'); }
                $c = $s[$name];
                foreach (array('accountId', 'agentCode') as $key) { if (isset($patch[$key])) { $c[$key] = self::text($patch[$key], 80); } }
                if (isset($patch['enabled'])) { if (!is_bool($patch['enabled'])) { throw new \InvalidArgumentException('Invalid channel state.'); } $c['enabled'] = $patch['enabled']; }
                if (!empty($patch['clearCredentials'])) {
                    $c['enabled'] = false; foreach (array('accessToken', 'appSecret', 'verifyToken') as $key) { $c[$key] = ''; }
                } else {
                    foreach (array('accessToken', 'appSecret', 'verifyToken') as $key) {
                        if (isset($patch[$key]) && $patch[$key] !== '') {
                            $c[$key] = self::text($patch[$key], $key === 'accessToken' ? 4096 : 256);
                            if (preg_match('/\s/', $c[$key])) { throw new \InvalidArgumentException('Tokens and app secrets cannot contain whitespace.'); }
                        }
                    }
                }
                if ($c['accountId'] !== '' && !preg_match('/^[0-9]{1,40}$/D', $c['accountId'])) { throw new \InvalidArgumentException('Page and Phone Number IDs must contain digits only.'); }
                if ($c['agentCode'] !== '' && !in_array($c['agentCode'], $agentCodes, true)) { throw new \InvalidArgumentException('Select a saved AI agent for ' . $name . '.'); }
                if ($c['enabled'] && (!$effectiveBaseUrl || parse_url($effectiveBaseUrl, PHP_URL_SCHEME) !== 'https')) { throw new \InvalidArgumentException('Open Chat connections on your public HTTPS website before enabling replies, or set a custom public HTTPS address.'); }
                if ($c['enabled'] && (!$c['accountId'] || !$c['agentCode'] || !$c['accessToken'] || strlen($c['appSecret']) < 16 || strlen($c['verifyToken']) < 16)) { throw new \InvalidArgumentException('Complete the account ID, saved AI agent, access token, app secret and verify token (at least 16 characters) before enabling ' . $name . '.'); }
                $s[$name] = $c;
            }
            if ($s['workerToken'] !== '' && strlen($s['workerToken']) < 32) { throw new \InvalidArgumentException('Worker secret must contain at least 32 characters.'); }
            $s['revision']++; $s['updatedAt'] = gmdate('c'); $this->write('settings', $s);
            return $this->safeSettings($applicationUrl);
        });
    }

    private static function text($value, $max) {
        if (!is_string($value) || strlen($value) > $max || preg_match('/[\x00-\x1F\x7F]/', $value)) { throw new \InvalidArgumentException('Invalid connection field.'); }
        return trim($value);
    }

    public function verify($channel, $query) {
        $c = $this->settings()[$channel];
        $token = $query['hub_verify_token'] ?? $query['hub.verify_token'] ?? '';
        $challenge = $query['hub_challenge'] ?? $query['hub.challenge'] ?? '';
        if (!$c['verifyToken'] || !is_string($token) || !hash_equals($c['verifyToken'], $token) || ($query['hub_mode'] ?? $query['hub.mode'] ?? '') !== 'subscribe' || !is_string($challenge) || !preg_match('/^[0-9]{1,100}$/D', $challenge)) { throw new \InvalidArgumentException('Webhook verification denied.'); }
        return $challenge;
    }

    public function accept($channel, $raw, $signature) {
        $c = $this->settings()[$channel];
        if (!is_string($raw) || strlen($raw) > 1048576) { throw new \InvalidArgumentException('Invalid webhook payload.'); }
        if (!$c['appSecret'] || !is_string($signature) || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $c['appSecret']), $signature)) { throw new \InvalidArgumentException('Webhook signature denied.'); }
        $body = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($body) || ($body['object'] ?? '') !== ($channel === 'messenger' ? 'page' : 'whatsapp_business_account')) { throw new \InvalidArgumentException('Unexpected webhook object.'); }
        if (!$c['enabled']) { return array('accepted' => true, 'queued' => 0); }
        $events = array();
        foreach ($body['entry'] ?? array() as $entry) {
            if ($channel === 'messenger') {
                if ((string)($entry['id'] ?? '') !== $c['accountId']) { continue; }
                foreach ($entry['messaging'] ?? array() as $m) {
                    if (!empty($m['message']['is_echo']) || (string)($m['recipient']['id'] ?? '') !== $c['accountId'] || !isset($m['message']['mid'])) { continue; }
                    $events[] = array('id' => $m['message']['mid'], 'sender' => $m['sender']['id'] ?? '', 'text' => $m['message']['text'] ?? '', 'name' => 'Messenger visitor', 'timestamp' => (int)(($m['timestamp'] ?? 0) / 1000));
                }
            } else {
                foreach ($entry['changes'] ?? array() as $change) {
                    $v = $change['value'] ?? array();
                    if (($change['field'] ?? '') !== 'messages' || (string)($v['metadata']['phone_number_id'] ?? '') !== $c['accountId']) { continue; }
                    foreach ($v['messages'] ?? array() as $m) {
                        $name = 'WhatsApp visitor';
                        foreach ($v['contacts'] ?? array() as $contact) { if (($contact['wa_id'] ?? '') === ($m['from'] ?? '')) { $name = $contact['profile']['name'] ?? $name; } }
                        $events[] = array('id' => $m['id'] ?? '', 'sender' => $m['from'] ?? '', 'text' => ($m['type'] ?? '') === 'text' ? ($m['text']['body'] ?? '') : '', 'name' => $name, 'timestamp' => (int)($m['timestamp'] ?? 0));
                    }
                }
            }
        }
        $count = 0;
        foreach ($events as $event) {
            if (!is_string($event['id']) || !$event['id'] || strlen($event['id']) > 300 || !is_string($event['sender']) || !preg_match('/^[0-9]{1,40}$/D', $event['sender']) || !is_string($event['text']) || strlen($event['text']) > 20000 || !is_string($event['name']) || $event['timestamp'] <= 0 || $event['timestamp'] > time() + 300) { continue; }
            $event['text'] = mb_substr($event['text'], 0, 5000, 'UTF-8'); $event['name'] = mb_substr($event['name'], 0, 255, 'UTF-8');
            $event['channel'] = $channel; $event['accountId'] = $c['accountId'];
            $event['key'] = 'event-' . hash('sha256', $channel . '|' . $c['accountId'] . '|' . $event['id']);
            $queued = $this->locked('intake', function () use ($event) {
                if (is_file($this->root . '/' . $event['key'] . '.php')) { return false; }
                $this->write($event['key'], array_merge($event, array('status' => 'queued', 'phase' => 'received', 'attempts' => 0, 'availableAt' => time(), 'receivedAt' => time())));
                return true;
            });
            if ($queued) { $count++; }
        }
        return array('accepted' => true, 'queued' => $count);
    }

    public function authorizeWorker($token) {
        $expected = $this->settings()['workerToken'];
        if (strlen($expected) < 32 || !is_string($token) || !hash_equals($expected, $token)) { throw new \InvalidArgumentException('Worker authorization denied.'); }
    }

    public function conversationKey($channel, $accountId, $sender) {
        return 'meta-' . hash_hmac('sha256', $channel . '|' . $accountId . '|' . $sender, $this->key());
    }

    public function run($handler, $limit = 10) {
        return $this->locked('worker', function () use ($handler, $limit) {
            $processed = 0; $started = time();
            $jobs = array();
            foreach (glob($this->root . '/event-*.php') as $file) {
                $key = basename($file, '.php'); $job = $this->read($key);
                if (!in_array($job['status'], array('done', 'review'), true) && $job['availableAt'] <= time()) { $jobs[$key] = $job; }
            }
            uasort($jobs, function ($a, $b) { return $a['timestamp'] <=> $b['timestamp']; });
            foreach ($jobs as $key => $job) {
                if ($processed >= $limit || time() - $started >= 40) { break; }
                if ($job['phase'] === 'sending') { $job['status'] = 'review'; $job['lastError'] = 'Delivery uncertain; inspect Meta before replying again.'; $this->write($key, $job); continue; }
                $job['attempts']++; $job['status'] = 'processing'; $this->write($key, $job);
                $checkpoint = function ($phase, $extra = array()) use (&$job, $key) { $job = array_merge($job, $extra, array('phase' => $phase)); $this->write($key, $job); };
                try { $handler($job, $checkpoint); $job['status'] = 'done'; }
                catch (\Throwable $error) {
                    $job['status'] = $job['phase'] === 'sending' || $job['attempts'] >= 3 ? 'review' : 'retry';
                    $job['lastError'] = $job['phase'] === 'sending' ? 'Delivery uncertain; inspect Meta before replying again.' : 'Processing failed; check the inbox, saved agent and provider setup.';
                    $job['availableAt'] = time() + 60 * $job['attempts'];
                }
                $this->write($key, $job); $processed++;
            }
            return array('processed' => $processed);
        }, false) ?: array('processed' => 0, 'busy' => true);
    }

    public function check($channel) {
        $s = $this->settings(); $c = $s[$channel];
        if (!$c['accountId'] || !$c['accessToken']) { throw new \InvalidArgumentException('Save an account ID and access token first.'); }
        $fields = $channel === 'messenger' ? 'id,name' : 'id,display_phone_number,verified_name';
        $result = $this->graph('GET', $s, $c, '?fields=' . rawurlencode($fields));
        if ((string)($result['id'] ?? '') !== $c['accountId']) { throw new \RuntimeException('Meta returned a different account. Check the account ID and token.'); }
        return array('success' => true, 'name' => $result['name'] ?? $result['verified_name'] ?? $result['display_phone_number'] ?? $c['accountId'], 'message' => 'Credentials accepted by Meta. Complete webhook subscriptions and send an inbound message to test replies.');
    }

    public function send($channel, $accountId, $sender, $text) {
        $s = $this->settings(); $c = $s[$channel];
        if (!$c['enabled'] || $c['accountId'] !== $accountId || !preg_match('/^[0-9]{1,40}$/D', $sender)) { throw new \RuntimeException('This channel is disconnected or its account changed.'); }
        $payload = $channel === 'messenger'
            ? array('messaging_type' => 'RESPONSE', 'recipient' => array('id' => $sender), 'message' => array('text' => $text))
            : array('messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $sender, 'type' => 'text', 'text' => array('body' => $text));
        $result = $this->graph('POST', $s, $c, '/messages', $payload);
        $id = $channel === 'messenger' ? ($result['message_id'] ?? '') : ($result['messages'][0]['id'] ?? '');
        if (!is_string($id) || !$id) { throw new \RuntimeException('Meta did not confirm message acceptance.'); }
        return $id;
    }

    private function graph($method, $settings, $channel, $suffix, $payload = null) {
        $url = 'https://graph.facebook.com/' . $settings['apiVersion'] . '/' . $channel['accountId'] . $suffix;
        if ($this->transport) { return call_user_func($this->transport, $method, $url, $channel['accessToken'], $payload); }
        if (!function_exists('curl_init')) { throw new \RuntimeException('PHP cURL is required for Meta connections.'); }
        $curl = curl_init($url);
        curl_setopt_array($curl, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_HTTPHEADER => array('Authorization: Bearer ' . $channel['accessToken'], 'Content-Type: application/json')));
        if ($payload !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR)); }
        $raw = curl_exec($curl); $status = curl_getinfo($curl, CURLINFO_HTTP_CODE); curl_close($curl);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        // Provider bodies and URLs can contain credentials; never return them.
        if ($status < 200 || $status >= 300 || !is_array($data) || isset($data['error'])) { throw new \RuntimeException('Meta request failed. Check the token, account, permissions and API version.'); }
        return $data;
    }
}
