<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$host = $argv[1] ?? '';
$framework = $argv[2] ?? '';
if (!preg_match('/^[A-Za-z0-9.-]+$/D', $host) || !$framework || !is_file(rtrim($framework, '/\\') . '/configloader.php')) {
    fwrite(STDERR, "Usage: php install-permissions.php <tenant-host> <framework-root>\n"); exit(2);
}
$_SERVER['HTTP_HOST'] = $host; $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1'; $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['SCRIPT_NAME'] = '/components/index.php';
try {
    require rtrim($framework, '/\\') . '/configloader.php';
    if (realpath(TENANT_RESOURCE_LOCATION . '/apps/chat-agent') !== realpath(dirname(__DIR__))) { throw new RuntimeException('Selected tenant does not match this chat app.'); }
    require_once PLUGIN_PATH . '/sossdata/SOSSData.php';
    require_once PLUGIN_PATH . '/phpcache/cache.php';
    $grants = array('anonymous' => array('webhook' => array('Messenger', 'Whatsapp', 'Run')));
    foreach (array('admin', 'sysadmin') as $group) { $grants[$group] = array('api' => array('Settings', 'SaveSettings', 'CheckConnection')); }
    foreach ($grants as $group => $services) {
        foreach ($services as $component => $operations) {
            foreach ($operations as $operation) {
                $query = 'domain:' . AUTH_DOMAIN . ',groupid:' . $group . ',appCode:chat-agent,type:service,code:' . $component . ',operation:' . $operation;
                $found = SOSSData::Query('usergroup_permission', $query, null, 'asc', 1, 0, AUTH_DOMAIN, false);
                if (!$found || !$found->success) { throw new RuntimeException('Unable to inspect chat permissions.'); }
                if ($found->result) { continue; }
                $permission = (object)array('keyid' => md5($group . '-' . AUTH_DOMAIN . '-chat-agent--service-' . $component . '-' . $operation), 'groupid' => $group, 'domain' => AUTH_DOMAIN, 'appCode' => 'chat-agent', 'type' => 'service', 'code' => $component, 'operation' => $operation, 'description' => 'Chat Agent Meta connection access', 'uri' => '');
                $saved = SOSSData::Insert('usergroup_permission', $permission, AUTH_DOMAIN);
                if (!$saved || !$saved->success) { throw new RuntimeException('Unable to install a chat permission.'); }
            }
        }
    }
    CacheData::clearObjects('sys_access');
    echo "Chat connection permissions installed. Webhook requests still require signatures; the worker requires its secret.\n";
} catch (Throwable $error) { fwrite(STDERR, 'Installation failed: ' . $error->getMessage() . "\n"); exit(1); }
