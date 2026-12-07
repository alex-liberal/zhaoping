<?php

use think\Cache;
use think\Db;

if (PHP_SAPI !== 'cli') exit(1);
$options = getopt('', ['app:', 'database:']);
$app = realpath($options['app'] ?? '');
if (!$app || !is_file($app . '/thinkphp/base.php')) throw new RuntimeException('找不到站点应用');
define('APP_PATH', $app . '/application/');
require $app . '/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== ($options['database'] ?? '')) throw new RuntimeException('数据库目标不符');

// 按一级菜单的显示名称更新现有节点，不触碰同名子菜单或权限字段。
$icons = ['招聘会' => 'fa fa-calendar-check-o', '培训管理' => 'fa fa-graduation-cap', '灵活用工' => 'fa fa-briefcase'];
Db::transaction(function () use ($icons) {
    foreach ($icons as $title => $icon) {
        $matches = Db::name('auth_rule')->where(['pid'=>0,'ismenu'=>1,'title'=>$title])->lock(true)->column('id');
        if (count($matches) !== 1) throw new RuntimeException('无法唯一定位一级菜单：' . $title);
        $id = reset($matches);
        Db::name('auth_rule')->where('id', $id)->update(['icon'=>$icon]);
        if (Db::name('auth_rule')->where('id', $id)->value('icon') !== $icon) {
            throw new RuntimeException('图标写入校验失败：' . $title);
        }
    }
});
Cache::rm('__menu__');
echo "一级菜单图标已更新\n";
