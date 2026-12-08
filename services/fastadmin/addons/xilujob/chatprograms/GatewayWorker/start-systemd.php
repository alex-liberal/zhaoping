<?php

use GatewayWorker\BusinessWorker;
use GatewayWorker\Gateway;
use GatewayWorker\Register;
use Workerman\Connection\TcpConnection;
use Workerman\Worker;

// 由 systemd 前台运行，所有端口只绑定本机，由 Nginx 终结 TLS。
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$app = dirname(__DIR__, 4);
define('APP_PATH', $app . '/application/');
require $app . '/thinkphp/base.php';
\think\App::initCommon();

$vendor = __DIR__ . '/vendor/';
require $vendor . 'autoload.php';

// 兼容现网旧版 Workerman 在 PHP 8.3 上的弃用提示，其余错误继续交给 ThinkPHP。
$previousHandler = set_error_handler(static function ($severity, $message, $file, $line) use (&$previousHandler, $vendor) {
    if ($severity === E_DEPRECATED && strpos($file, $vendor . 'workerman/') === 0) {
        return true;
    }
    return $previousHandler ? $previousHandler($severity, $message, $file, $line) : false;
});

$runtime = getenv('RUNTIME_DIRECTORY') ?: '';
if ($runtime === '' || !is_dir($runtime) || !is_writable($runtime)) {
    fwrite(STDERR, "Chat runtime directory unavailable\n");
    exit(1);
}
Worker::$pidFile = $runtime . '/worker.pid';
Worker::$logFile = $runtime . '/worker.log';
TcpConnection::$defaultMaxPackageSize = 65536;
TcpConnection::$defaultMaxSendBufferSize = 262144;

$registerAddress = '127.0.0.1:1255';
$register = new Register('text://' . $registerAddress);
$gateway = new Gateway('websocket://127.0.0.1:8282');
$gateway->name = 'ZhidaChatGateway';
$gateway->count = 1;
$gateway->registerAddress = $registerAddress;
$gateway->lanIp = '127.0.0.1';
$gateway->startPort = 4000;
$gateway->pingInterval = 30;
$gateway->pingNotResponseLimit = 2;
$gateway->pingData = '';

$business = new BusinessWorker();
$business->name = 'ZhidaChatBusiness';
$business->count = 1;
$business->registerAddress = $registerAddress;
$business->eventHandler = \addons\xilujob\chatprograms\GatewayWorker\Applications\YourApp\MyEvents::class;

Worker::runAll();
