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
    require_once dirname(__DIR__) . '/lib/Permissions.php';
    \chat_agent\Permissions::installForOperator();
    echo "Chat connection permissions installed. Webhook requests still require signatures; the worker requires its secret.\n";
} catch (Throwable $error) { fwrite(STDERR, 'Installation failed: ' . $error->getMessage() . "\n"); exit(1); }
