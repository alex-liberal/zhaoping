<?php
// 只在本机验收库执行，临时表遮盖原表，缓存放到测试进程自己的目录。
use think\Db;
if (PHP_SAPI !== 'cli') exit(1);
define('APP_PATH',getcwd().'/application/');
define('RUNTIME_PATH',sys_get_temp_dir().'/zhida-board-'.bin2hex(random_bytes(8)).'/');
mkdir(RUNTIME_PATH,0700);
require getcwd().'/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== 'fastadmin_local') exit(1);
function verifyBoard($ok,$message) { if (!$ok) throw new RuntimeException($message); }
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$_SERVER['REQUEST_METHOD']='POST';
$board=new \app\api\controller\Board();
verifyBoard($board->snapshot()->getCode()===405,'写入应被拒绝');
$_SERVER['REQUEST_METHOD']='GET';
$prefix=config('database.prefix');
Db::execute("SET SESSION sql_mode=''");
foreach (['xilujob_job','xilujob_company_profile','xilujob_enterprise_info','xilujob_area','xilujob_education_level','recruitexam_exam','recruitexam_policy','recruitexam_notice_region','xilujob_job_fairs','xilujob_featured_company'] as $name) {
    $table=$prefix.$name;
    $ddl=Db::query("SHOW CREATE TABLE $table")[0]['Create Table'];
    Db::execute(str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$ddl));
}
$now=time();
foreach ([1,0] as $on) {
    Db::name('xilujob_job')->insert(['job_name'=>'测试职位','black'=>0,'status'=>$on,'publisher_id'=>1]);
    Db::name('xilujob_job_fairs')->insert(['name'=>'测试招聘会','status'=>$on?'normal':'hidden','start_date'=>$now+600,'contact_mobile'=>'private']);
    Db::name('recruitexam_exam')->insert(['title'=>'测试招考','visibility'=>'published','opens'=>$now-600,'closes'=>$now+($on?600:-10)]);
    Db::name('xilujob_featured_company')->insert(['name'=>'测试单位'.$on,'status'=>$on,'company_id'=>1+$on]);
}
$data=$board->snapshot()->getData()['data'];
foreach (['jobs'=>'job_name,type,district,city,degree,salary_text,company','fairs'=>'name,address,start_date','exams'=>'title,closes,region','firms'=>'name'] as $k=>$fields) {
    $feed=$data[$k];
    verifyBoard($feed && $feed['total']===1 && count($feed['items'])===1,$k.' 公开筛选');
    $keys=array_keys($feed['items'][0]);
    $allowed=explode(',',$fields);
    sort($keys);sort($allowed);
    verifyBoard($keys===$allowed,$k.' 字段白名单');
}
Db::name('xilujob_job')->where('status',1)->update(['status'=>0]);
verifyBoard($board->snapshot()->getData()['data']===$data,'缓存命中');
touch(RUNTIME_PATH.'board-v1-feeds.json');
file_put_contents(RUNTIME_PATH.'board-v1-feeds.json','{}');
verifyBoard($board->snapshot()->getData()['data']['jobs']['total']===0,'缓存重建');
for ($i=0;$i<245;$i++) {
    $code=$board->snapshot()->getCode();
    if ($code===429) break;
}
verifyBoard($code===429,'请求频率');
$_SERVER['REMOTE_ADDR']='127.0.0.2';
verifyBoard($board->snapshot()->getCode()===200,'独立来源');
echo "PASS board read-only, public filters, fields, cache, rate\n";
