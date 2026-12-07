<?php
/**
 * Front controller. Everything enters here; nothing else in the project is
 * reachable from the web.
 */
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;

$root = dirname(__DIR__);

// --- autoloader: App\Foo\Bar -> app/Foo/Bar.php
spl_autoload_register(static function (string $class) use ($root): void {
    if (strpos($class, 'App\\') !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, 4));
    $file = $root . '/app/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

Config::load($root . '/config/config.php');
require $root . '/app/Core/helpers.php';

date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Manila'));
$isDev = Config::get('app.env') === 'development';
ini_set('display_errors', $isDev ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', (string) Config::get('paths.logs') . '/php-error.log');
error_reporting(E_ALL);

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

Session::start();
$request = Request::capture();
View::setBasePath($request->basePath);

// values a redrawn form needs, read once
$GLOBALS['__old']    = Session::takeOld();
$GLOBALS['__errors'] = Session::takeErrors();
$GLOBALS['__flash']  = Session::takeFlash();

$router = new Router();
require $root . '/config/routes.php';

try {
    $router->dispatch($request);
} catch (HttpException $e) {
    http_response_code($e->status());
    echo View::capture('errors/http', [
        'title'   => 'Error ' . $e->status(),
        'status'  => $e->status(),
        'message' => $e->getMessage(),
        'content' => '',
    ]);
} catch (\Throwable $e) {
    error_log((string) $e);
    http_response_code(500);
    echo View::capture('errors/http', [
        'title'   => 'Error 500',
        'status'  => 500,
        'message' => $isDev ? $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()
                            : 'Something went wrong on our side.',
        'content' => '',
    ]);
}
