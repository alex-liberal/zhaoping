<?php

namespace addons\laborarchive;

use app\common\library\Menu;
use think\Addons;
use think\Cache;

class Laborarchive extends Addons
{
    public function install()
    {
        Menu::create([[
            'name' => 'laborarchive/person', 'title' => '劳务档案', 'icon' => 'fa fa-id-card', 'ismenu' => 1,
            'sublist' => [['name' => 'laborarchive/person/index', 'title' => '档案新增', 'ismenu' => 1],['name'=>'laborarchive/person/people','title'=>'劳务人员列表','ismenu'=>1],['name'=>'laborarchive/unit/index','title'=>'劳务合作单位','icon'=>'fa fa-building','ismenu'=>1],
                ['name'=>'laborarchive/person/delete','title'=>'删除劳务人员','ismenu'=>0],
                ['name'=>'laborarchive/person/export','title'=>'导出人员资料','ismenu'=>0],
                ['name'=>'laborarchive/person/file','title'=>'预览及下载已授权模块附件','ismenu'=>0],
                ['name'=>'laborarchive/person/template','title'=>'薪资保险导入及模板','ismenu'=>0],
                ['name'=>'laborarchive/unit/export','title'=>'导出合作单位及合同','ismenu'=>0],
                ['name'=>'laborarchive/unit/trash','title'=>'合作单位移入回收站','ismenu'=>0],
                ['name'=>'laborarchive/unit/restore','title'=>'恢复合作单位','ismenu'=>0],
                ['name'=>'laborarchive/unit/delete','title'=>'永久删除合作单位','ismenu'=>0],
            ],
        ]]);
        Cache::rm('__menu__');
        return true;
    }

    public function enable()
    {
        Menu::enable('laborarchive/person');
        Cache::rm('__menu__');
        return true;
    }

    public function disable()
    {
        Menu::disable('laborarchive/person');
        Cache::rm('__menu__');
        return true;
    }

    public function uninstall()
    {
        Menu::delete('laborarchive/person');
        Cache::rm('__menu__');
        return true;
    }
}
