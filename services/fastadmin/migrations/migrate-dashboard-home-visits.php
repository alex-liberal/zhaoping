<?php
// 发布工具指定应用和目标数据库。只创建按日期和渠道汇总的表，重复执行不会清空数据。
if (PHP_SAPI !== 'cli') exit(1);
$options = getopt('', ['app:', 'database:']);
$app = realpath($options['app'] ?? '');
if (!$app || !is_file($app.'/thinkphp/base.php')) throw new RuntimeException('找不到应用');
define('APP_PATH', $app.'/application/');
require $app.'/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== ($options['database'] ?? '')) throw new RuntimeException('目标数据库不符');
$prefix = (string) config('database.prefix');
if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) throw new RuntimeException('表前缀无效');
\think\Db::execute("CREATE TABLE IF NOT EXISTS `{$prefix}dashboard_home_visits` (
    day DATE NOT NULL, channel VARCHAR(10) NOT NULL, hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (day,channel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$day = (new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d');
\think\Db::execute("INSERT IGNORE INTO `{$prefix}dashboard_home_visits` (day,channel,hits) VALUES (?,'setup',0)", [$day]);
echo "首页访问汇总表已就绪\n";
