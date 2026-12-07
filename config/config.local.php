<?php
/**
 * Deployed-environment overrides. Loaded last by config/config.php and
 * array_replace_recursive'd on top of the defaults.
 *
 * Reads Railway's auto-injected MySQL vars first (MYSQLHOST, MYSQLPORT,
 * MYSQLDATABASE, MYSQLUSER, MYSQLPASSWORD), then falls back to generic
 * DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASS so any other container
 * host (or local XAMPP without this file) keeps working unchanged.
 *
 * On XAMPP locally this file is harmless: every getenv() returns false and
 * the defaults from config/config.php stay in effect.
 */
declare(strict_types=1);

$env = static function (string $key, $default = null) {
    $value = getenv($key);
    return $value === false || $value === '' ? $default : $value;
};

$pick = static function (array $keys, $default = null) use ($env) {
    foreach ($keys as $k) {
        $v = $env($k);
        if ($v !== null) {
            return $v;
        }
    }
    return $default;
};

$overrides = [];

if ($env('APP_ENV') !== null) {
    $overrides['app']['env'] = (string) $env('APP_ENV');
}
if ($env('APP_LGU_NAME') !== null) {
    $overrides['app']['lgu_name'] = (string) $env('APP_LGU_NAME');
}

$host = $pick(['MYSQLHOST', 'DB_HOST']);
if ($host !== null) {
    $overrides['db'] = [
        'host'     => (string) $host,
        'port'     => (int)    $pick(['MYSQLPORT', 'DB_PORT'], 3306),
        'database' => (string) $pick(['MYSQLDATABASE', 'DB_NAME'], 'permit_system'),
        'username' => (string) $pick(['MYSQLUSER', 'DB_USER'], 'root'),
        'password' => (string) $pick(['MYSQLPASSWORD', 'DB_PASS'], ''),
    ];
}

return $overrides;
