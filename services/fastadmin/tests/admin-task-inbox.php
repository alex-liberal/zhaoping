<?php
// 仅在本机 fastadmin_local 测试库运行，合成反馈写入后回滚。
// 参数为已安装 ThinkPHP 的 FastAdmin 目录。
use think\Db;
use app\admin\library\AdminTaskInbox;

$root = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || !$root || !is_file($root.'/thinkphp/base.php')) exit(2);
define('APP_PATH', $root.'/application/');
require $root.'/thinkphp/base.php';
\think\App::initCommon();
if (config('database.database') !== 'fastadmin_local' || !in_array(config('database.hostname'), ['127.0.0.1','localhost'], true)) exit(2);

class TaskFixtureAuth extends \app\admin\library\Auth {
    public $rules = [];
    public function check($name,$uid='',$relation='or',$mode='url') {
        return $this->rules === '*' || in_array($name,$this->rules,true);
    }
}
function verify($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
$auth = new TaskFixtureAuth();
verify(AdminTaskInbox::snapshot($auth) === ['total'=>0, 'items'=>[], 'partial'=>false], 'restricted admin');
$auth->rules = '*';
$all = AdminTaskInbox::snapshot($auth);
verify(!$all['partial'], json_encode($all['items'], JSON_UNESCAPED_UNICODE));
verify(!array_key_exists('refund',AdminTaskInbox::examQueues(false)) && array_key_exists('refund',AdminTaskInbox::examQueues(true)), 'finance permission');
$auth->rules = ['xilujob/feedback/index'];
Db::startTrans();
try {
    $before = AdminTaskInbox::snapshot($auth);
    Db::name('xilujob_user_feedback')->insert(['content'=>'task inbox fixture','status'=>0]);
    Db::name('xilujob_user_feedback')->insert(['content'=>'task inbox fixture resolved','status'=>1]);
    $after = AdminTaskInbox::snapshot($auth);
    verify($after['total'] === $before['total']+1 && count($after['items']) === 1, 'pending only, permissions applied');
    parse_str(parse_url($after['items'][0]['url'],PHP_URL_QUERY),$query);
    verify(($query['status'] ?? null) === '0', 'decoded filter on target URL');
} finally {
    Db::rollback();
}
echo "PASS local database queries, pending counts, query links and scope restrictions\n";
