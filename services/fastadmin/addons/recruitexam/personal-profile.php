<?php
// 插件安装时返回建表语句。发布器以 CLI 直接调用本文件时，在代码切换前执行同一条迁移。
$personalProfileDdl = <<<'SQL'
CREATE TABLE IF NOT EXISTS __PREFIX__recruitexam_personal_profile (
    user_id INT UNSIGNED NOT NULL PRIMARY KEY,
    contact_mobile VARCHAR(11) NOT NULL DEFAULT '',
    card_key CHAR(64) NOT NULL DEFAULT '',
    ethnicity VARCHAR(24) NOT NULL DEFAULT '',
    card_address VARCHAR(255) NOT NULL DEFAULT '',
    portrait_revision CHAR(32) NOT NULL DEFAULT '',
    portrait_mime VARCHAR(24) NOT NULL DEFAULT '',
    portrait MEDIUMBLOB NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) return $personalProfileDdl;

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

\think\Db::execute(str_replace('__PREFIX__', $prefix, $personalProfileDdl));
echo "招考个人资料表已就绪\n";
