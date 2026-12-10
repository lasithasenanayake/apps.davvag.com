<?php
/** Reusable Asset Library service library. Loading it performs no storage or datastore writes. */
require_once __DIR__.'/Rules.php';
require_once __DIR__.'/Svg.php';
require_once __DIR__.'/Storage.php';
require_once __DIR__.'/Data.php';
require_once __DIR__.'/Library.php';
require_once dirname(__DIR__).'/davvag-credits/davvag-credits.php';

final class DavvagAssetLibrary {
    /** Calling app first authorizes its action. Profile always comes from its authenticated session. */
    public static function Read($profile, $assetId) {
        $profile = \davvag_assets\Rules::profile($profile);
        if (PHP_SAPI !== 'cli') {
            $user = \Auth::Autendicate();
            if (!$user || empty($user->userid) || strtolower($user->group ?? 'anonymous')==='anonymous') throw new \davvag_assets\Fault('Sign in to use assets.',401);
            $stored = \Profile::getUserProfile();
            $current = (int)(($stored->profile ?? $stored)->id ?? 0);
            if ($current !== $profile) throw new \davvag_assets\Fault('The asset profile is outside your permission scope.',403);
        }
        return (new \davvag_assets\Library())->read($profile,$assetId);
    }
    /** Originals can only be read through the authorized library endpoint, never generic uploaders. */
    public static function authorize($store, $name, $method, $action) { return false; }
}
