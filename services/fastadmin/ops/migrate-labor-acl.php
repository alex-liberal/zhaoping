<?php
// 补登记操作节点，不修改任何角色或账号。
use think\Db;
if (PHP_SAPI !== 'cli') exit(1);
$args = getopt('', ['app:', 'database:']);
$app = realpath($args['app'] ?? '');
if (!$app || !is_file($app.'/thinkphp/base.php')) exit(2);
define('APP_PATH', $app.'/application/');
require $app.'/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== ($args['database'] ?? '')) exit(3);
$pid=Db::name('auth_rule')->where('name','laborarchive/person')->value('id');
if (!$pid) exit(4);
Db::transaction(function () use ($pid) {
    foreach ([
                ['name'=>'laborarchive/person/delete','title'=>'删除劳务人员','ismenu'=>0],
                ['name'=>'laborarchive/person/export','title'=>'导出人员资料','ismenu'=>0],
                ['name'=>'laborarchive/person/file','title'=>'预览及下载已授权模块附件','ismenu'=>0],
                ['name'=>'laborarchive/person/template','title'=>'薪资保险导入及模板','ismenu'=>0],
                ['name'=>'laborarchive/unit/export','title'=>'导出合作单位及合同','ismenu'=>0],
                ['name'=>'laborarchive/unit/trash','title'=>'合作单位移入回收站','ismenu'=>0],
                ['name'=>'laborarchive/unit/restore','title'=>'恢复合作单位','ismenu'=>0],
                ['name'=>'laborarchive/unit/delete','title'=>'永久删除合作单位','ismenu'=>0],
] as $rule) {
        if (!Db::name('auth_rule')->where('name',$rule['name'])->find()) {
            Db::name('auth_rule')->insert($rule+['pid'=>$pid,'type'=>'file','icon'=>'fa fa-circle-o','status'=>'normal','createtime'=>time(),'updatetime'=>time()]);
        }
    }
});
\think\Cache::rm('__menu__');
echo "labor ACL registered".PHP_EOL;
