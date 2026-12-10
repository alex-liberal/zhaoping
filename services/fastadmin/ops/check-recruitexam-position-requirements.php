<?php ob_start();
define('APP_PATH',dirname(__DIR__).'/application/');
require dirname(__DIR__).'/thinkphp/base.php';
\think\App::initCommon();
if(PHP_SAPI!=='cli'||config('database.database')!=='fastadmin_local')exit(1);
use think\Db;
use addons\recruitexam\library\Workflow as Flow;
use addons\recruitexam\library\Positions;
function expect($ok,$scenario){if(!$ok)throw new \RuntimeException($scenario);}
function rejects($input,$positions){
 try { Flow::noticePolicy($input,$positions); }
 catch(\InvalidArgumentException $e){return;}
 throw new \RuntimeException('invalid requirement accepted');
}
try{
 $positions=['岗位甲','岗位乙'];
 $one=hash('sha256',$positions[0]);$two=hash('sha256',$positions[1]);
 $fields=['ethnicity'=>'回族','max_age'=>'35','gender'=>'女','political'=>'中共党员'];
 $input=['fee_yuan'=>'0','position_limits'=>[1,2],'position_subjects'=>['笔试','实践'],
     'position_requirements'=>[$fields,['ethnicity'=>'不限','max_age'=>'','gender'=>'','political'=>'']]];
 $policy=Flow::noticePolicy($input,$positions);
 expect($policy['position_requirements'][$one]['max_age']===35,'valid integer');
 expect($policy['position_requirements'][$two]===Flow::POSITION_REQUIREMENT_DEFAULTS,'unlimited');
 foreach(['max_age'=>'36.5','gender'=>'未知','political'=>'未知','ethnicity'=>str_repeat('族',51)] as $field=>$value) {
  $bad=$input;$bad['position_requirements'][0][$field]=$value;rejects($bad,$positions);
 }
 $bad=$input;unset($bad['position_requirements'][0]);rejects($bad,$positions);
 foreach(['exam','position','policy','exam_apply','progress','audit'] as $suffix) {
  $name=config('database.prefix').'recruitexam_'.$suffix;
  $ddl=Db::query("SHOW CREATE TABLE $name")[0]['Create Table'];
  $ddl=preg_replace('/,\n\s+CONSTRAINT[^\r\n]*/','',$ddl);
  Db::execute(str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$ddl));
 }
 $id=Db::name('recruitexam_exam')->insertGetId(['title'=>'岗位条件测试','position'=>$positions[0],'notice'=>'测试','instructions'=>'测试','written'=>'笔试','interview'=>'面试','opens'=>time()-60,'closes'=>time()+3600]);
 Positions::save($id,$positions);
 $exam=Db::name('recruitexam_exam')->find($id);
 Flow::saveNoticePolicy($exam,$policy,1);
 $saved=Flow::policy($id);
 expect($saved['position_requirements']===$policy['position_requirements'],'round trip');
 expect($saved['position_quotas']===[$one=>1,$two=>2] && $saved['position_subjects'][$one]===['笔试'],'quotas and subjects preserved');
 unset($policy['position_requirements']);
 Flow::saveNoticePolicy($exam,$policy,1);
 expect(Flow::policy($id)['position_requirements']===$saved['position_requirements'],'older form retains existing requirements');
 $input['position_requirements']=[[],[]];
 Flow::saveNoticePolicy($exam,Flow::noticePolicy($input,$positions),1);
 expect(Flow::policy($id)['position_requirements'][$one]===Flow::POSITION_REQUIREMENT_DEFAULTS,'clear existing requirements');
 echo "PASS requirements validation, persistence, backward compatibility, and clear\n";
}catch(\Throwable $e){echo get_class($e).' '.$e->getMessage().PHP_EOL;exit(1);}
