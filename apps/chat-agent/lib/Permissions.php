<?php
namespace chat_agent;

/** Install only this app's connection routes, inside the selected auth domain. */
final class Permissions {
    public static function ensure() {
        $user = class_exists('\\Auth') ? \Auth::Autendicate() : null;
        $group = defined('GROUPID') ? GROUPID : (is_object($user) ? ($user->group ?? '') : '');
        if (!in_array(strtolower((string)$group), array('admin', 'sysadmin'), true)) {
            throw new \RuntimeException('Administrator access is required.');
        }
        return self::install();
    }

    /** Retained for compatibility with the optional, CLI-only installer. */
    public static function installForOperator() {
        if (PHP_SAPI !== 'cli') { throw new \RuntimeException('CLI access is required.'); }
        return self::install();
    }

    private static function install() {
        if (!defined('AUTH_DOMAIN') || !class_exists('\\SOSSData')) { throw new \RuntimeException('Tenant authentication storage is unavailable.'); }
        $grants = array('anonymous' => array('webhook' => array('Messenger', 'Whatsapp', 'Run')));
        foreach (array('admin', 'sysadmin') as $group) { $grants[$group] = array('api' => array('Settings', 'SaveSettings', 'CheckConnection')); }
        $created = 0;
        try {
            foreach ($grants as $group => $components) {
                foreach ($components as $component => $operations) {
                    foreach ($operations as $operation) {
                        $query = 'domain:' . AUTH_DOMAIN . ',groupid:' . $group . ',appCode:chat-agent,type:service,code:' . $component . ',operation:' . $operation;
                        if (self::existing($query)) { continue; }
                        $permission = (object)array(
                            'keyid' => md5($group . '-' . AUTH_DOMAIN . '-chat-agent--service-' . $component . '-' . $operation),
                            'groupid' => $group, 'domain' => AUTH_DOMAIN, 'appCode' => 'chat-agent',
                            'type' => 'service', 'code' => $component, 'operation' => $operation,
                            'description' => 'Chat Agent Meta connection access', 'uri' => ''
                        );
                        $saved = \SOSSData::Insert('usergroup_permission', $permission, AUTH_DOMAIN);
                        // A simultaneous admin request may have inserted the same primary key.
                        if (!$saved || !$saved->success) {
                            if (!self::existing($query)) { throw new \RuntimeException('Unable to install chat permissions.'); }
                        } else { $created++; }
                    }
                }
            }
        } finally {
            if ($created > 0 && class_exists('\\CacheData')) { \CacheData::clearObjects('sys_access'); }
        }
        return $created;
    }

    private static function existing($query) {
        $found = \SOSSData::Query('usergroup_permission', $query, null, 'asc', 1, 0, AUTH_DOMAIN, false);
        if (!$found || !$found->success) { throw new \RuntimeException('Unable to inspect chat permissions.'); }
        return !empty($found->result);
    }
}
