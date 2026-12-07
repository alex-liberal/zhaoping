<?php

namespace addons\recruitexam;

use app\common\library\Menu;
use think\Addons;
use think\Cache;

class Recruitexam extends Addons
{
    public function install()
    {
        $this->workflowMigration();
        Menu::create($this->menu());
        Cache::rm('__menu__');
        return true;
    }

    public function upgrade()
    {
        $this->workflowMigration();
        $columns = [
            'recruitexam_exam'=>['instructions'=>"TEXT NULL",'cover_url'=>"VARCHAR(500) NOT NULL DEFAULT ''",'video_url'=>"VARCHAR(500) NOT NULL DEFAULT ''"],
            'recruitexam_exam_apply'=>['phone'=>"VARCHAR(20) NOT NULL DEFAULT ''",'education'=>"VARCHAR(50) NOT NULL DEFAULT ''",
                'school'=>"VARCHAR(100) NOT NULL DEFAULT ''",'major'=>"VARCHAR(100) NOT NULL DEFAULT ''",'region'=>"VARCHAR(100) NOT NULL DEFAULT ''",'accepted_at'=>"BIGINT UNSIGNED NULL",
                'ticket_banned'=>"TINYINT UNSIGNED NOT NULL DEFAULT 0",'ticket_reason'=>"VARCHAR(500) NOT NULL DEFAULT ''"],
        ];
        foreach ($columns as $table=>$fields) {
            $name = config('database.prefix').$table;
            $existing = array_column(\think\Db::query("SHOW COLUMNS FROM `$name`"),'Field');
            foreach ($fields as $field=>$definition) {
                if (!in_array($field,$existing,true)) \think\Db::execute("ALTER TABLE `$name` ADD COLUMN `$field` $definition");
            }
        }
        Menu::upgrade('recruitexam', $this->menu());
        \think\addons\Service::importsql('recruitexam');
        Cache::rm('__menu__');
        return true;
    }

    private function workflowMigration()
    {
        (require __DIR__.'/announcement-desk.php')();
        $sql=preg_replace('/^\s*--[^\r\n]*(?:\r?\n|$)/m','',file_get_contents(__DIR__.'/workflow.sql'));
        $sql .= "\n" . (require __DIR__.'/personal-profile.php');
        foreach(explode(';',$sql) as $statement) if(trim($statement)!=='') \think\Db::execute(str_replace('__PREFIX__',config('database.prefix'),$statement));
    }

    private function menu()
    {
        return [[
            'name' => 'recruitexam/exam',
            'title' => '招考管理',
            'icon' => 'fa fa-pencil-square-o',
            'ismenu' => 1,
            'sublist' => [[
                'name' => 'recruitexam/exam/index',
                'title' => '公告与考务',
                'ismenu' => 1,
            ], [
                'name' => 'recruitexam/exam/review',
                'title' => '审核与公示',
                'icon' => 'fa fa-check-square-o',
                'ismenu' => 1,
            ], [
                'name' => 'recruitexam/exam/routes',
                'title' => '小程序页面路径',
                'ismenu' => 1,
            ], [
                'name' => 'recruitexam/exam/applications',
                'title' => '报名与考务管理',
                'ismenu' => 1,
            ], [
                'name' => 'recruitexam/exam/document',
                'title' => '报名表与准考证打印',
                'ismenu' => 0,
            ], [
                'name' => 'recruitexam/exam/tickets',
                'title' => '准考证管理',
                'ismenu' => 1,
            ], [
                'name'=>'recruitexam/workflow/index','title'=>'场次规则与日程','ismenu'=>1,
            ], [
                'name'=>'recruitexam/workflow/process','title'=>'分阶段考务','ismenu'=>0,
            ], [
                'name'=>'recruitexam/workflow/bulletins','title'=>'招考通知管理','ismenu'=>1,
            ], [
                'name'=>'recruitexam/workflow/appeals','title'=>'复核与退费申请','ismenu'=>1,
            ], [
                'name'=>'recruitexam/workflow/fees','title'=>'报名缴费与退款','ismenu'=>1,
            ], [
                'name'=>'recruitexam/workflow/importscores','title'=>'成绩批量导入','ismenu'=>1,
            ], [
                'name'=>'recruitexam/workflow/export','title'=>'报名数据导出','ismenu'=>0,
            ], [
                'name'=>'recruitexam/workflow/attachment','title'=>'私有报名材料','ismenu'=>0,
            ]],
        ]];
    }

    public function enable()
    {
        Menu::enable('recruitexam/exam');
        Cache::rm('__menu__');
        return true;
    }

    public function disable()
    {
        Menu::disable('recruitexam/exam');
        Cache::rm('__menu__');
        return true;
    }

    public function uninstall()
    {
        Menu::delete('recruitexam/exam');
        Cache::rm('__menu__');
        return true;
    }
}
