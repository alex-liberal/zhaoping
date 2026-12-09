<?php
// 仅使用本地 MySQL 临时表与合成账号，验证真实控制器入口，不执行业务删除。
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
foreach(['admin','auth_group_access','auth_group','auth_rule']as $table){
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
$plugins=['companycheck','tencentsms','resumewechat','examwechat','systembackup'];
$write = in_array('write',$argv,true);
foreach($plugins as $k=>$plugin) {
    Db::name('auth_rule')->insert(['id'=>$k+1,'name'=>$plugin.'/settings/index','status'=>'normal']);
}
foreach ([915=>'1,2,3,4,5',916=>'1',917=>''] as $id=>$ids) {
    Db::name('auth_group')->insert(['id'=>$id,'name'=>'fixture'.$id,'rules'=>$ids,'status'=>'normal']);
    Db::name('auth_group_access')->insert(['uid'=>$id,'group_id'=>$id]);
    Db::name('admin')->insert(['id'=>$id,'username'=>'fixture'.$id,'status'=>'normal','salt'=>'fixture','password'=>$auth->getEncryptPassword($pwd,'fixture')]);
    ensureAcl($auth->login('fixture'.$id,$pwd),'fixture login');
    ensureAcl(!$auth->isSuperAdmin(),'no wildcard');
    foreach($plugins as $k=>$plugin){
        $expected=in_array($k+1,explode(',',$ids));
        $path=$plugin.'/settings';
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
echo 'PASS '.($write?'POST gate':'GET pages').' full partial empty login sidebar'.PHP_EOL;
