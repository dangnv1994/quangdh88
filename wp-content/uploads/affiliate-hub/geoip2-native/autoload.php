<?php
/**
 * Auto-generated autoloader for GeoIP2 library
 * Created by AffiliateHub Auto-installer
 * Replaces Composer autoloader to avoid missing composer/autoload_real.php errors
 */

// Prevent loading if this is being called incorrectly (e.g., old Composer autoloader still exists)
if (defined('FRUMBIK_GEOIP2_AUTOLOADER_LOADED')) {
    return;
}
define('FRUMBIK_GEOIP2_AUTOLOADER_LOADED', true);

spl_autoload_register(function ($class) {
    $base_dir = __DIR__ . '/';

    // Only handle GeoIP2 and MaxMind classes
    if (strpos($class, 'GeoIp2\\') !== 0 && strpos($class, 'MaxMind\\') !== 0) {
        return false;
    }

    $prefix_map = array(
        'GeoIp2\\' => $base_dir . 'geoip2/geoip2/src/',
        'MaxMind\\Db\\' => $base_dir . 'maxmind-db/reader/src/MaxMind/Db/'
    );

    foreach ($prefix_map as $prefix => $dir) {
        if (strpos($class, $prefix) === 0) {
            $relative_class = substr($class, strlen($prefix));
            $file = $dir . str_replace('\\', '/', $relative_class) . '.php';

            if (file_exists($file)) {
                require_once $file;
                return true;
            }
        }
    }

    return false;
});
