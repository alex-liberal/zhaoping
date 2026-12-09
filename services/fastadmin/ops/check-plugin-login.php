<?php
// 仅读取本地已安装菜单，合成账号、角色及关联全部使用连接级临时表。POST 只检查入口，不提交配置。
use think\Db;
use app\admin\library\Auth;
define('APP_PATH',dirname(__DIR__).'/application/');
require dirname(__DIR__).'/thinkphp/base.php';
\think\App::initCommon();
if(config('database.database')!=='fastadmin_local'||PHP_SAPI!=='cli')exit(1);
ob_start();$_SERVER['REQUEST_METHOD']=in_array('write',$argv,true)?'POST':'GET';
if(in_array('write',$argv,true)) $_SERVER['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';
else $_SERVER['HTTP_SEC_FETCH_DEST']='document';
$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['HTTP_HOST']='localhost';
$r=\think\Request::instance()->module('admin')->controller('Xilujob.Inform')->action('search_list')->baseFile('/audit.php');
$prefix=config('database.prefix');
foreach(['admin','auth_group_access','auth_group']as $table){
 $t=$prefix.$table;
 $ddl=Db::query("SHOW CREATE TABLE $t")[0]['Create Table'];
 Db::execute(str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$ddl));
}
\think\Session::start();
$pwd=bin2hex(random_bytes(12));
$auth=new Auth();
Db::name('admin')->insert(['id'=>914,'username'=>'auditfixture','status'=>'normal','salt'=>'fixture','password'=>$auth->getEncryptPassword($pwd,'fixture')]);
if(!$auth->login('auditfixture',$pwd))exit(2);

function ensureAcl($pass,$message){if(!$pass)throw new RuntimeException($message);}

use app\admin\library\AdminMenuSearch;
use app\admin\library\AdminAccess;
\think\App::$modulePath=APP_PATH.'admin'.DS;

// 自动发现新增配置控制器。必须使用安装或迁移生成的实际规则，不能在测试中替缺失的节点补权。
$plugins=[];
$rules=Db::name('auth_rule')->where('status','normal')->column('id,name,pid,ismenu,title','id');
$byName=array_column($rules,null,'name');
foreach(glob(APP_PATH.'admin/controller/*/Settings.php') as $file){
    $plugin=basename(dirname($file));
    $path=$plugin.'/settings';
    $menu=$byName[$path]??null;
    $action=$byName[$path.'/index']??null;
    ensureAcl($menu && $menu['ismenu'] && $action && !$action['ismenu']
        && $action['pid']==$menu['id'],'菜单或下级权限缺失 '.$path);
    // 新增公开动作必须有独立规则。框架钩子与继承方法不作为插件动作。
    $class=new ReflectionClass('app\\admin\\controller\\'.$plugin.'\\Settings');
    foreach($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method){
        if($method->getDeclaringClass()->name!==$class->name || $method->name==='_initialize')continue;
        $route=$path.'/'.strtolower($method->name);
        ensureAcl(isset($byName[$route]),'公开动作缺少权限规则 '.$route);
    }
    $plugins[$plugin]=[$action['id']];
    $node=$menu;
    while($node){
        ensureAcl(!in_array($node['id'],$plugins[$plugin]),'菜单循环 '.$path);
        $plugins[$plugin][]=$node['id'];
        if(!$node['pid'])break;
        ensureAcl(isset($rules[$node['pid']]),'父级菜单缺失 '.$path);
        $node=$rules[$node['pid']];
    }
}
ensureAcl(count($plugins)>0,'没有发现插件配置页');
$write=in_array('write',$argv,true);
config('fastadmin.multiplenav',false);
\think\Cache::rm('__menu__');
// 全选、每次只选一个、只保留父菜单、无授权。每个角色单独登录，避免权限缓存干扰。
$all=array_unique(array_merge(...array_values($plugins)));
$parents=array_diff($all,array_column($plugins,0));
$cases=array_merge([$all],array_values($plugins),[$parents,[]]);
foreach ($cases as $case=>$grants) {
    $id=915+$case;
    $ids=implode(',',$grants);
    Db::name('auth_group')->insert(['id'=>$id,'name'=>'fixture'.$id,'rules'=>$ids,'status'=>'normal']);
    Db::name('auth_group_access')->insert(['uid'=>$id,'group_id'=>$id]);
    Db::name('admin')->insert(['id'=>$id,'username'=>'fixture'.$id,'status'=>'normal','salt'=>'fixture','password'=>$auth->getEncryptPassword($pwd,'fixture')]);
    ensureAcl($auth->login('fixture'.$id,$pwd),'fixture login');
    ensureAcl(!$auth->isSuperAdmin(),'no wildcard');
    $r->controller('Index')->action('index');
    [$sidebar,$nav]=$auth->getSidebar([], 'xilujob/dashboard');
    foreach($plugins as $plugin=>$required){
        $expected=!array_diff($required,$grants);
        $path=$plugin.'/settings';
        $visible=strpos($sidebar,$path)!==false;
        ensureAcl($visible===$expected,'sidebar '.$plugin.' case '.$case);
        $hits=AdminMenuSearch::find($auth,$r,$sidebar.$nav,$byName[$path]['title']);
        $found=false;
        foreach($hits as $hit)if(strpos($hit['url'],$path)!==false)$found=true;
        ensureAcl($found===$expected,'search '.$plugin.' case '.$case);
        $url='/audit.php/'.$path.'?ref=addtabs';
        $r->controller(ucfirst($plugin).'.settings')->action('index');
        ensureAcl(AdminMenuSearch::canOpen($auth,$r,$url)===$expected,'menu '.$plugin);
        ensureAcl(AdminMenuSearch::loginTarget($auth,$r,$url)===($expected?$url:'index/index'),'login '.$plugin);
        ensureAcl(AdminAccess::allows($auth,$path.'/index',$r)===$expected,'access '.$plugin);
        $cls='app\\admin\\controller\\'.$plugin.'\\Settings';
        try {
            $controller=new $cls($r);
            ensureAcl($expected,'unexpected entry '.$plugin);
            if(!$write) {
                $html=$controller->index();
                ensureAcl(!empty($html),'empty page '.$plugin);
            }
        } catch(\think\exception\HttpResponseException $e) {
            ensureAcl(!$expected,'unexpected denial '.$plugin);
            if ($write) ensureAcl(($e->getResponse()->getData()['code']??1)==0,'POST denial');
            else ensureAcl($e->getResponse()->getCode()===302 && strpos($e->getResponse()->getTargetUrl(),'index/index')!==false,'redirect');
        }
    }
    foreach(['//example.invalid','/audit.php/index/logout','/audit.php/auth/rule','/other.php/companycheck/settings','/audit.php/../companycheck/settings'] as $url) {
        ensureAcl(AdminMenuSearch::loginTarget($auth,$r,$url)==='index/index','invalid target');
    }
}
echo 'PASS '.($write?'POST gate':'GET pages').' full single parent empty login sidebar search'.PHP_EOL;
