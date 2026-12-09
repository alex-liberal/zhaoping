<?php
// 用临时表回归角色勾选、回显、上级撤权和伪造节点。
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

Db::name('auth_group')->insert(['id'=>1,'name'=>'root','rules'=>'*','status'=>'normal']);
Db::name('auth_group_access')->insert(['uid'=>914,'group_id'=>1]);
foreach([1=>['laborarchive/person',0],2=>['laborarchive/person/people',1],3=>['laborarchive/person/index',1],4=>['laborarchive/person/export',1]]as $id=>$spec)
 Db::name('auth_rule')->insert(['id'=>$id,'name'=>$spec[0],'title'=>$spec[0],'pid'=>$spec[1],'ismenu'=>$id===4?0:1,'status'=>'normal']);
function callGroup($action,$id,$rules,$pid=1){
 global $r;
 $r->controller('Auth.Group')->action($action);
 $r->post(['__token__'=>$r->token(),'id'=>$id,'pid'=>$pid,'row'=>['name'=>'fixture'.$pid,'pid'=>$pid,'rules'=>$rules,'status'=>'normal']]);
 try{(new \app\admin\controller\auth\Group($r))->$action($id);}
 catch(\think\exception\HttpResponseException $e){
 $data=$e->getResponse()->getData();
 if(($data['code']??0)!=1)throw new RuntimeException($data['msg']??'failed');
 return $data['data'];
 }
 throw new RuntimeException('unexpected');
}
callGroup('add',0,'1,2');
$id=Db::name('auth_group')->where('pid',1)->value('id');
if(!$id)exit(4);
foreach(['1,2','1,2,3,4','1,3','','1,2'] as $k=>$rules){
 if($k)callGroup('edit',$id,$rules);
 $saved=Db::name('auth_group')->where('id',$id)->value('rules');
 $nodes=callGroup('roletree',$id,'');
 $checked=[];foreach($nodes as $n)if($n['state']['selected'])$checked[]=$n['id'];
 $uid=920+$k;
 Db::name('auth_group_access')->insert(['uid'=>$uid,'group_id'=>$id]);
 $effective=$auth->getRuleIds($uid);
 $leaf=array_diff(explode(',',$rules),['','1']);
 sort($checked);sort($leaf);
 if($rules!==$saved || $checked!=$leaf || $effective!=explode(',',$rules))throw new RuntimeException('round trip mismatch');
}
callGroup('add',0,'1,2,3,4',$id);
if(Db::name('auth_group')->where('pid',$id)->value('rules')!=='1,2')throw new RuntimeException('parent limit');
callGroup('edit',$id,'');
if(Db::name('auth_group')->where('pid',$id)->value('rules')!=='')throw new RuntimeException('child revocation');
foreach(['*','1,999999','1,2,'] as $invalid){
 try{callGroup('edit',$id,$invalid);throw new LogicException('accepted invalid permissions');}catch(RuntimeException $e){}
}
if(Db::name('auth_group')->where('id',$id)->value('rules')!=='')throw new RuntimeException('unexpected change');
echo 'PASS group'.PHP_EOL;
