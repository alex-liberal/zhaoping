<?php
// 读取本机测试库菜单配置，使用两种合成角色覆盖权限边界。
use app\admin\library\AdminMenuSearch;
use app\admin\library\Auth;
use think\Request;
define('APP_PATH', dirname(__DIR__).'/application/');
require dirname(__DIR__).'/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== 'fastadmin_local') exit(2);
class MenuFixtureAuth extends Auth {
    public $allowed = [];
    public $super = false;
    public function isSuperAdmin(){return $this->super;}
    public function getRuleList($uid = null) { return $this->allowed; }
    public function check($name,$uid='',$relation='or',$mode='url') { return in_array($name,$this->allowed,true); }
}
function expect($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$auth = new MenuFixtureAuth();
$request = Request::instance()->module('admin')->controller('Index')->action('index')->baseFile('/admin-fixture.php');
$html = '<li><a addtabs="9" href="/admin-fixture.php/auth/rule" url="/admin-fixture.php/auth/rule?x=1" py="cdgz" pinyin="caidanguize"><span>菜单规则</span></a></li>'
    .'<li><a addtabs="10" href="/admin-fixture.php/xilujob/dashboard/index" url="/admin-fixture.php/xilujob/dashboard/index" py="kzt" pinyin="kongzhitai"><span>菜单控制台</span></a></li>'
    .'<li><a addtabs="11" href="javascript:;" url="/admin-fixture.php/xilujob/dashboard/index"><span>菜单文件夹</span></a></li>'
    .'<li><a addtabs="12" href="//other.invalid" url="//other.invalid/admin-fixture.php/auth/rule"><span>外部菜单</span></a></li>';
expect(AdminMenuSearch::find($auth,$request,$html,'菜单') === [], '无权限不出现结果');
$auth->allowed = ['xilujob/dashboard/index'];
expect(array_column(AdminMenuSearch::find($auth,$request,$html,'菜单'),'title') === ['菜单控制台'], '低权限角色只能看到控制台');
expect(array_column(AdminMenuSearch::find($auth,$request,$html,'KONGZHITAI'),'title') === ['菜单控制台'], '拼音查询');
$auth->allowed[] = 'auth/rule';
expect(count(AdminMenuSearch::find($auth,$request,$html,'CDGZ')) === 0, '只有文件夹规则的角色不可进入 index');
$auth->allowed[] = 'auth/rule/index';
expect(count(AdminMenuSearch::find($auth,$request,$html,'菜单')) === 1, '普通管理员不能进入超级管理组专属配置');
$auth->super = true;
expect(count(AdminMenuSearch::find($auth,$request,$html,'菜单')) === 2, '允许完整权限，排除目录及站外地址');
\think\Cache::rm('__menu__');
$row = \think\Db::name('auth_rule')->where('name','auth/rule')->field('name,pid,ismenu,status')->find();
if (!$row || !$row['ismenu']) throw new RuntimeException('本地配置缺少菜单规则入口');
$auth->allowed = ['auth/rule','auth/rule/index'];
$pid = $row['pid'];
while ($pid) {
    $parent = \think\Db::name('auth_rule')->where('id',$pid)->field('name,pid')->find();
    $auth->allowed[] = $parent['name'];
    $pid = $parent['pid'];
}
config('fastadmin.multiplenav',false);

$auth->super = false;
expect(strpos($auth->getSidebar([], 'xilujob/dashboard')[0],'菜单规则')===false,'隐藏超级管理组专属配置');
$auth->super = true;
[$menu,$nav]=$auth->getSidebar([], 'xilujob/dashboard');
$results = AdminMenuSearch::find($auth,$request,$menu.$nav,'cdgz');
expect(count($results) === 1, '实际受限角色菜单未返回菜单规则');
echo 'PASS 受限角色、实际菜单、入口权限和拼音搜索'.PHP_EOL;
