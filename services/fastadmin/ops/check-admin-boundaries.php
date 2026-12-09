<?php
// 仅使用本地 MySQL 临时表与合成账号，验证真实控制器入口，不执行业务删除。
use think\Db;
use app\admin\library\Auth;
define('APP_PATH',dirname(__DIR__).'/application/');
require dirname(__DIR__).'/thinkphp/base.php';
\think\App::initCommon();
if(config('database.database')!=='fastadmin_local'||PHP_SAPI!=='cli')exit(1);
ob_start();$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['HTTP_HOST']='localhost';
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
function gate($controller,$action,$expected){
    global $r;
    $r->controller(\think\Loader::parseName(str_replace(['Xilujob.', 'Auth.'], ['xilujob.', 'auth.'], str_replace(['.Resume','.Job','.CompanyProfile','.Inform','.Group'],['.resume','.job','.company_profile','.inform','.group'],$controller)),1))->action($action);
    $cls='app\\admin\\controller\\'.str_replace(['Xilujob.','Auth.'],['xilujob\\','auth\\'],$controller);
    try{$obj=new $cls($r);}
    catch(\think\exception\HttpResponseException $e){
        if($expected)echo $e->getResponse()->getData()['msg'].PHP_EOL;
        ensureAcl(!$expected && ($e->getResponse()->getData()['code']??1)==0,'unexpected denial '.$controller.'/'.$action);
        return null;
    }
    ensureAcl($expected,'unexpected access '.$controller.'/'.$action);
    return $obj;
}
$cases=[
 ['Xilujob.Resume','index'],['Xilujob.Resume','detail'],['Xilujob.Resume','del_module'],
 ['Xilujob.Resume','save_module'],['Xilujob.Resume','multi'],['Xilujob.Job','working_place'],
 ['Xilujob.Job','del_address'],['Xilujob.Job','select_company_address'],['Ajax','wipecache'],
 ['Ajax','weigh'],['Ajax','upload'],['Xilujob.Inform','search_list'],['Auth.Group','roletree'],
 ['Xilujob.CompanyProfile','enterprise_info']
];
foreach($cases as [$controller,$action])gate($controller,$action,false);
echo "PASS no-role gates ".count($cases).PHP_EOL;
$rules=['xilujob/resume/index','xilujob/inform/index','xilujob/company_profile/index','xilujob/resume/edit','xilujob/job/edit','ajax/wipecache','xilujob/resume/multi','xilujob/company_profile/multi'];
foreach($rules as $k=>$name)Db::name('auth_rule')->insert(['id'=>1+$k,'name'=>$name,'status'=>'normal']);
foreach([915=>'1,2,3',916=>'1,2,3,4,5,6,7,8'] as $id=>$ids){
    Db::name('auth_group')->insert(['id'=>$id,'name'=>'test'.$id,'rules'=>$ids,'status'=>'normal']);
    Db::name('auth_group_access')->insert(['uid'=>$id,'group_id'=>$id]);
    Db::name('admin')->insert(['id'=>$id,'username'=>'fixture'.$id,'status'=>'normal','salt'=>'fixture','password'=>$auth->getEncryptPassword($pwd,'fixture')]);
    ensureAcl($auth->login('fixture'.$id,$pwd),'fixture login');
    $edit=$id===916;
    gate('Xilujob.Resume','detail',true);
    gate('Xilujob.Resume','del_module',$edit);
    gate('Xilujob.Resume','save_module',$edit);
    gate('Xilujob.Resume','multi',$edit);
    gate('Xilujob.Job','working_place',$edit);
    gate('Xilujob.Job','select_company_address',$edit);
    gate('Xilujob.Job','del_address',$edit);
    gate('Xilujob.CompanyProfile','enterprise_info',$edit);
    gate('Ajax','wipecache',$edit);
    $r->post(['table'=>'auth_rule']);
    gate('Ajax','weigh',false);
    $r->post(['table'=>'xilujob_job']);
    gate('Ajax','weigh',$edit);
    $ctrl=gate('Xilujob.Inform','search_list',true);
    $r->get(['tbl'=>'admin','field'=>'username']);
    try{$ctrl->search_list();throw new RuntimeException('unsafe table');}
    catch(\think\exception\HttpResponseException $e){ensureAcl($e->getResponse()->getData()['code']==0,'lookup');}
}
echo "PASS read write lookup and sort".PHP_EOL;
$old=\think\Session::get('admin');
$admin=\app\admin\model\Admin::get(916);
$admin->save(['status'=>'hidden']);
ensureAcl(!Db::name('admin')->where('id',916)->value('token'),'old token');
ensureAcl(!(new Auth())->isLogin() && !(new Auth())->login('fixture916',$pwd),'disabled');
$admin->save(['status'=>'normal']);
\think\Session::set('admin',$old);
ensureAcl(!(new Auth())->isLogin(),'stale session');
echo "PASS disabled account".PHP_EOL;
