<?php
// 安装或升级时创建独立扩展表。CLI 发布先校验目标数据库，再执行相同的幂等迁移。
$createDeskTables = static function () {
    $prefix = (string)config('database.prefix');
    if (!preg_match('/^[a-zA-Z0-9_]*$/D',$prefix)) throw new RuntimeException('无效的数据库表前缀');
    \think\Db::execute("CREATE TABLE IF NOT EXISTS {$prefix}recruitexam_notice_region (
        exam_id INT UNSIGNED PRIMARY KEY, region VARCHAR(100) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    \think\Db::execute("CREATE TABLE IF NOT EXISTS {$prefix}recruitexam_feedback (
        id INT UNSIGNED PRIMARY KEY AUTO_INCREMENT, user_id INT UNSIGNED NOT NULL,
        request_key CHAR(32) NOT NULL, content VARCHAR(1000) NOT NULL, created_at INT UNSIGNED NOT NULL,
        read_at INT UNSIGNED NOT NULL DEFAULT 0, read_by INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY one_submission(user_id,request_key), KEY unread_list(read_at,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) return $createDeskTables;
$options = getopt('', ['app:', 'database:']);
$app = realpath($options['app'] ?? '');
if (!$app || !is_file($app.'/thinkphp/base.php')) throw new RuntimeException('找不到应用');
define('APP_PATH',$app.'/application/');
require $app.'/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== ($options['database'] ?? '')) throw new RuntimeException('目标数据库不符');
$createDeskTables();
echo "公告地区与招考反馈表已就绪\n";
