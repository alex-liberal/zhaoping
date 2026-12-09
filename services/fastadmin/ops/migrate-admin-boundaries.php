<?php
// 仅补登记独立操作。保留所有角色的原始勾选值。
use think\Db;
if (PHP_SAPI !== 'cli') exit(1);
$args = getopt('', ['app:', 'database:']);
$app = realpath($args['app'] ?? '');
if (!$app || !is_file($app.'/thinkphp/base.php')) exit(2);
define('APP_PATH', $app.'/application/');
require $app.'/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== ($args['database'] ?? '')) exit(3);

Db::transaction(function () {
    foreach ([
        ['systemops','ajax/wipecache','清除后台缓存'],
        ['xilujob/company_profile','xilujob/company_profile/enterprise_info','企业工商核查'],
    ] as [$parent,$name,$title]) {
        $pid = Db::name('auth_rule')->where('name',$parent)->value('id');
        if (!$pid) throw new RuntimeException('权限父节点不存在 '.$parent);
        if (!Db::name('auth_rule')->where('name',$name)->find()) {
            Db::name('auth_rule')->insert(['name'=>$name,'title'=>$title,'pid'=>$pid,'type'=>'file','ismenu'=>0,
                'icon'=>'fa fa-circle-o','status'=>'normal','createtime'=>time(),'updatetime'=>time()]);
        }
    }
});
\think\Cache::rm('__menu__');
echo "PASS ACL nodes".PHP_EOL;
