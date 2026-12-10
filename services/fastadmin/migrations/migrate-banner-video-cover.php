<?php
// 新增可选封面字段。旧视频和图片继续使用空值，不更新既有记录。
$args = getopt('', ['app:', 'database:']);
$app = realpath($args['app'] ?? '');
if (PHP_SAPI !== 'cli' || !$app || !is_file($app . '/thinkphp/base.php')) exit(1);
define('APP_PATH', $app . '/application/');
require $app . '/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== ($args['database'] ?? '') || empty($args['database'])) exit(2);
$table = config('database.prefix') . 'xilujob_banner';
if (!preg_match('/^[a-zA-Z0-9_]+$/D', $table)) exit(3);
if (!\think\Db::query("SHOW COLUMNS FROM $table LIKE 'video_cover'")) {
    \think\Db::execute("ALTER TABLE $table ADD COLUMN video_cover VARCHAR(255) NOT NULL DEFAULT '' COMMENT '视频封面' AFTER image");
}
echo "PASS Banner 视频封面字段\n";
