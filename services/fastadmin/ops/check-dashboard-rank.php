<?php ob_start();
define('APP_PATH',dirname(__DIR__).'/application/');
require dirname(__DIR__).'/thinkphp/base.php';
\think\App::initCommon();
if(config('database.database')!=='fastadmin_local')exit(1);
class DashboardProbe extends \app\admin\library\Auth {
 public $grant = true;
 public function check($name,$uid='',$relation='or',$mode='url'){return $this->grant;}
 public function isSuperAdmin(){return true;}
}
$probe=new DashboardProbe();
foreach(['regions','admins'] as $fn){
 $method=new ReflectionMethod(\app\admin\library\OperationsOverview::class,$fn);
 $method->setAccessible(true);
 $probe->grant=false;
 if($method->invoke(null,$probe)!==null) throw new Exception('scope');
 $probe->grant=true;
 $rows=$method->invoke(null,$probe);
 echo $fn.' count='.count($rows).PHP_EOL;
}

foreach(['member','resume','pc_resume_details','pc_profile'] as $suffix){
 $tab=config('database.prefix').'xilujob_'.$suffix;
 \think\Db::execute("CREATE TEMPORARY TABLE $tab (id int, user_id int, resume_id int, deletetime int, details text)");
}
for($k=1;$k<=7;$k++){
 \think\Db::name('xilujob_member')->insert(['user_id'=>$k]);
 \think\Db::name('xilujob_pc_profile')->insert(['user_id'=>$k,'details'=>json_encode(['residence'=>'区域'.$k])]);
}
\think\Db::name('xilujob_member')->insert(['user_id'=>1]);
\think\Db::name('xilujob_resume')->insert(['user_id'=>1,'id'=>1]);
\think\Db::name('xilujob_pc_resume_details')->insert(['resume_id'=>1,'details'=>json_encode(['identity'=>['city'=>'区域2']])]);
$ref=new ReflectionMethod(\app\admin\library\OperationsOverview::class,'regions');
$ref->setAccessible(true);
$list=$ref->invoke(null,$probe);
if(count($list)!==5 || $list[0]['place']!=='区域2' || $list[0]['amount']!=2)throw new Exception('ranking');
echo 'PASS ranking';
