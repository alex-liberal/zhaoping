<?php
// 仅在专用的本机 MariaDB 实例运行，创建随机数据库，以合成资料测试实际控制器和数据库事务。
use think\Db;
use app\common\model\User;
use app\common\model\xilujob\Resume;
use app\common\model\xilujob\ResumePersonalInfo;
use app\common\library\xilujob\PcResumeEditor;
use app\common\library\xilujob\resume\PersonalInfo;
use app\api\controller\xilujob\Train;

if (PHP_SAPI !== 'cli' || !getenv('TRAIN_TEST_PORT')) exit(1);
$root = realpath($argv[1]);
$db = 'train_fixture_' . bin2hex(random_bytes(5));
$port = (int) getenv('TRAIN_TEST_PORT');
$password = getenv('TRAIN_TEST_PASSWORD');
$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE DATABASE $db CHARACTER SET utf8mb4");
try {
    $pdo->exec("USE $db");
    $pdo->exec("SET SESSION sql_mode=''");
    $ddl = file_get_contents($root.'/addons/xilujob/install.sql');
    foreach (['member','resume','resume_schema','resume_personal_info','train_intention','area','work_state','work_experience','education_level'] as $name) {
        if (!preg_match('/CREATE TABLE IF NOT EXISTS \x60__PREFIX__xilujob_'. $name .'\x60 \([\s\S]+?ENGINE=InnoDB[^;]*;/i', $ddl, $match)) throw new Exception('缺少测试表 '.$name);
        $pdo->exec(str_replace('__PREFIX__','t_', $match[0]));
    }
    // 站点已使用会员维度的简历，基础安装脚本早于该字段。
    $pdo->exec('ALTER TABLE t_xilujob_resume ADD COLUMN IF NOT EXISTS member_id INT NOT NULL DEFAULT 0');
    $pdo->exec("CREATE TABLE t_user(id int PRIMARY KEY, mobile varchar(20) DEFAULT '', email varchar(50) DEFAULT '', avatar varchar(80) DEFAULT '')");
    $pdo->exec('CREATE TABLE t_xilujob_member_phone(user_id int PRIMARY KEY, mobile varchar(20), source varchar(16))');
    $pdo->exec('CREATE TABLE t_xilujob_pc_profile(user_id int PRIMARY KEY, details text)');
    $pdo->exec('CREATE TABLE t_xilujob_pc_resume_details(resume_id int PRIMARY KEY, details text)');
    $pdo->exec("INSERT INTO t_user(id) VALUES (1),(2)");
    $pdo->exec("INSERT INTO t_xilujob_member(id,user_id) VALUES (11,1),(22,2)");
    $pdo->exec("INSERT INTO t_xilujob_resume(id,user_id,member_id) VALUES (31,1,11),(32,2,22)");
    $pdo->exec("INSERT INTO t_xilujob_resume_personal_info(id,user_id,resume_id,realname,gender) VALUES (41,1,31,'测试甲',2),(42,2,32,'',0)");
    $pdo->exec("INSERT INTO t_xilujob_resume_schema(modules,schema_name) VALUES ('personal','personal_info')");
    $pdo->exec("INSERT INTO t_xilujob_area(id,pid,level,name) VALUES(1,0,1,'测试省'),(2,1,2,'甲市'),(3,2,3,'同名区'),(4,1,2,'乙市'),(5,4,3,'同名区')");
    $pdo->exec("INSERT INTO t_xilujob_pc_profile VALUES(1,'{\"residence\":\"测试省 / 甲市 / 同名区\"}')");
    define('APP_PATH', $root.'/application/');
    define('RUNTIME_PATH', sys_get_temp_dir().'/'.$db.'/');
    require $root.'/thinkphp/base.php';
    \think\App::initCommon();
    class_exists(\fast\Form::class);
    \think\Config::set('database', array_merge(config('database'), ['hostname'=>'127.0.0.1','database'=>$db,'hostport'=>$port,'username'=>'root','password'=>$password,'prefix'=>'t_']));
    class FixtureResult extends RuntimeException { public $payload; }
    class TrainFixture extends Train {
        public function __construct($id, $post = []) {
            $this->auth = new class($id) {
                public $id;
                public function __construct($id) { $this->id=$id; }
                public function getUser() { return User::get($this->id); }
            };
            $this->request = new class($post) {
                private $data;
                public function __construct($post) { $this->data=$post; }
                public function isPost() { return true; }
                public function post() { return $this->data; }
            };
        }
        protected function success($msg='', $data=null, $code=1, $type=null, array $header=[]) {
            $out = new FixtureResult($msg, $code); $out->payload=$data; throw $out;
        }
        protected function error($msg='', $data=null, $code=0, $type=null, array $header=[]) { throw new FixtureResult($msg,$code); }
    }
    function callTrain($id,$method,$data=[],$ok=true) {
        try { (new TrainFixture($id,$data))->$method(); }
        catch (FixtureResult $result) {
            if (($result->getCode()===1) !== $ok) throw new Exception('请求结果异常：'.$method.' '.$result->getMessage());
            return $result->payload;
        }
        throw new Exception('缺少响应');
    }
    function verify($condition, $case) { if (!$condition) throw new Exception($case); }
    $fields=callTrain(1,'intention_profile')['fields'];
    verify($fields['username']==='测试甲' && $fields['gender']===2 && $fields['district_id']===3 && $fields['address']==='', '部分简历字段');
    $entry=['username'=>'覆盖测试','gender'=>1,'district_id'=>5,'address'=>'合成地址','idcard'=>str_repeat('0',17).'X','mobile'=>'13800000000','category_id'=>1,'major_id'=>1,'place'=>'测试点','user_id'=>2,'resume_id'=>32];
    callTrain(1,'add_intention',$entry);
    $snapshot=Db::name('xilujob_train_intention')->where('user_id',1)->find();
    verify($snapshot['username']==='测试甲' && $snapshot['gender']==2 && $snapshot['district_id']==3 && $snapshot['city_id']==2, '请求不能覆盖简历或改变归属');
    $fields=callTrain(1,'intention_profile')['fields'];
    verify($fields['address']==='合成地址' && $fields['mobile']===$entry['mobile'] && $fields['idcard']!==$entry['idcard'] && substr($fields['idcard'],-4)==='000X','同步与证件遮罩');
    $personal=ResumePersonalInfo::get(41);
    verify(!isset($personal->toArray()['idcard_no']) && !isset(PcResumeEditor::details(31)['private_street']), '公开简历不返回证件与门牌');
    $edit=new PersonalInfo(Resume::get(31));
    $self=Db::transaction(function() use ($edit) { return $edit->edit(['id'=>41,'work_experience_id'=>-1,'realname'=>'测试乙','residence_district_id'=>5,'contact_address'=>'新地址','contact_idcard'=>'']); });
    verify($self->contact_idcard==='' && $self->contact_address==='新地址' && $self->residence_district_id==5, '简历可编辑并清空证件');
    $next=callTrain(1,'intention_profile')['fields'];
    verify($next['username']==='测试乙' && $next['district_id']===5 && $next['address']==='新地址' && $next['idcard']==='', '回到培训表单读取新值');
    $empty=callTrain(2,'intention_profile')['fields'];
    verify(!array_filter($empty), '另一账号保持空白');
    callTrain(2,'add_intention',array_merge($entry,['district_id'=>999]),false);
    verify(!Db::name('xilujob_train_intention')->where('user_id',2)->count() && ResumePersonalInfo::get(42)->realname==='', '无效地区不产生部分保存');
    // 模拟最后一步存培训记录失败，前面补写到简历的姓名、证件及地址也必须一起回滚。
    $pdo->exec("CREATE TRIGGER fixture_fail BEFORE INSERT ON t_xilujob_train_intention FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture rollback'");
    $failedWrite=false;
    try { callTrain(2,'add_intention',$entry); } catch (\think\exception\PDOException $expected) { $failedWrite=true; }
    verify($failedWrite && !array_filter(callTrain(2,'intention_profile')['fields']), '两份资料应原子保存');
    $pdo->exec('DROP TRIGGER fixture_fail');
    callTrain(2,'add_intention',$entry);
    callTrain(2,'add_intention',array_intersect_key($entry,array_flip(['category_id','major_id','place'])));
    verify(Db::name('xilujob_train_intention')->where('user_id',2)->count()===1,'重试复用同一意愿');
    $out=PcResumeEditor::change(1,31,'identity','','save',['realname'=>'测试乙','gender'=>2,'city'=>'测试省 / 甲市 / 同名区']);
    verify(!isset($out['private_street']) && callTrain(1,'intention_profile')['fields']['address']==='新地址', 'PC 编辑保留本人地址且不公开');
    verify(callTrain(1,'intention_profile')['fields']['district_id']===3, '培训页优先使用 PC 用户刚修改的区县');
    verify(\app\common\library\xilujob\TrainingResidence::fromLabel('同名区')===[],'重名区县保持可选');
    echo "通过：逐项回填、补写、简历编辑、同名区县、本人归属、公开视图与幂等重试。\n";
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).' '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    $failed = true;
} finally {
    $pdo->exec("DROP DATABASE $db");
}
exit(empty($failed) ? 0 : 1);
