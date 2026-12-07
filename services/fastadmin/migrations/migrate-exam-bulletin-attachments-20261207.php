<?php

use think\Db;

if (PHP_SAPI !== 'cli') exit(1);
$options = getopt('', ['app:', 'database:']);
$app = realpath($options['app'] ?? '');
if (!$app || !is_file($app . '/thinkphp/base.php')) throw new RuntimeException('找不到站点应用');
define('APP_PATH', $app . '/application/');
require $app . '/thinkphp/base.php';
\think\App::initCommon();
$prefix = config('database.prefix');
if (config('database.database') !== ($options['database'] ?? '') || !preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) {
    throw new RuntimeException('数据库目标不符');
}

Db::execute('CREATE TABLE IF NOT EXISTS ' . $prefix . "recruitexam_bulletin_asset (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bulletin_id BIGINT UNSIGNED NOT NULL,
    admin_id INT UNSIGNED NOT NULL,
    kind ENUM('document') NOT NULL,
    storage_key CHAR(40) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    extension VARCHAR(5) NOT NULL,
    bytes INT UNSIGNED NOT NULL,
    original_name VARCHAR(180) NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY storage_key (storage_key),
    KEY bulletin_assets (bulletin_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "通知附件表已就绪\n";
