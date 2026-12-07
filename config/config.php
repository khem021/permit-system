<?php
/**
 * Application configuration.
 *
 * Copy to config.local.php to override on a given machine; config.local.php is
 * loaded last and wins. Never commit real credentials here.
 */
declare(strict_types=1);

$config = [
    'app' => [
        'name'     => 'Permit and Licensing System',
        'lgu_name' => 'City Government',
        'env'      => 'development',
        'timezone' => 'Asia/Manila',
    ],
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'permit_system',
        'username' => 'root',
        'password' => '',
    ],
    'paths' => [
        'root'    => dirname(__DIR__),
        'views'   => dirname(__DIR__) . '/app/Views',
        'uploads' => dirname(__DIR__) . '/storage/uploads',
        'logs'    => dirname(__DIR__) . '/storage/logs',
    ],
    'uploads' => [
        'max_bytes' => 5 * 1024 * 1024,
        // extension => allowed MIME types, checked against the real file
        'allowed'   => [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
        ],
    ],
    'pagination' => ['per_page' => 20],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
