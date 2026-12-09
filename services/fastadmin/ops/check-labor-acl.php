<?php
// 只在本机测试库验证页面渲染，写操作在令牌校验之前截断。
define('APP_PATH', dirname(__DIR__).'/application/');
require dirname(__DIR__).'/thinkphp/base.php';
\think\App::initCommon();
if(PHP_SAPI!=='cli'||config('database.database')!=='fastadmin_local')exit(2);
define('IS_DIALOG',false);
config('template.view_path',APP_PATH.'admin/view/');
config('template.tpl_cache',false);
class LaborFixture extends \app\admin\library\Auth {
 public $allowed=[];
 public function getRuleList($uid=null){return $this->allowed;}
 public function check($name,$uid='',$relation='or',$mode='url'){return in_array($name,$this->allowed,true);}
 public function isSuperAdmin(){return false;}
}
trait FixtureSetup {
 public function _initialize(){
    $this->auth=$GLOBALS['acl'];
    $this->view->assign('auth',$this->auth);
 }
 protected function token(){throw new RuntimeException('token');}
}
class PersonFixture extends \app\admin\controller\laborarchive\Person {use FixtureSetup;}
class UnitFixture extends \app\admin\controller\laborarchive\Unit {use FixtureSetup;}
function verifyAcl($pass,$note){if(!$pass)throw new RuntimeException($note);}
$acl=new LaborFixture();
$r=\think\Request::instance()->module('admin')->controller('Laborarchive.Person')->action('people')->baseFile('/admin-fixture.php');
$acl->allowed=['laborarchive/person'];
verifyAcl(strpos($acl->getSidebar([],'xilujob/dashboard')[0],'劳务档案')===false,'空目录');
$acl->allowed[]='laborarchive/person/people';
[$menu,,$first]=$acl->getSidebar([],'xilujob/dashboard');
verifyAcl(strpos($menu,'劳务人员列表')!==false && strpos($menu,'合作单位')===false && $first['name']==='laborarchive/person/people','列表角色');
$person=new PersonFixture($r);
$list=$person->people();
verifyAcl(strpos($list,'劳务人员列表')!==false && strpos($list,'js-delete-persons')===false && strpos($list,'导出')===false,'只读列表');
$acl->allowed[]='laborarchive/person/index';
$r->action('index');
verifyAcl(strpos($person->index(),'archive-editor')!==false,'新增');
$r->controller('Laborarchive.Unit');
$unit=new UnitFixture($r);
$acl->allowed[]='laborarchive/unit/index';
$html=$unit->index();
verifyAcl(strpos($html,'unit-files')!==false && strpos($html,'data-action="trash"')===false,'单位');
foreach([[$person,'people','save',false],[$person,'people','delete',false],[$person,'index','salary',false],[$person,'index','save',true],[$unit,'index','trash',false],[$unit,'index','save',true],[$unit,'export','',false],[$person,'export','',false]] as [$obj,$route,$action,$allow]){
 $r->action($route);
 $method=new ReflectionProperty($r,'method');
 $method->setAccessible(true);
 $method->setValue($r,'POST');
 $r->post(['action'=>$action]);
 try{$obj->$route();throw new LogicException('未拦截'.$route.$action);}
 catch(\think\exception\HttpResponseException $e){verifyAcl(!$allow,$route.$action);}
 catch(RuntimeException $e){verifyAcl($allow && $e->getMessage()==='token',$route.$action);}
}
echo "PASS labor ACL".PHP_EOL;
