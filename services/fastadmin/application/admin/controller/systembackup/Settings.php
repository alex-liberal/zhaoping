<?php
namespace app\admin\controller\systembackup;

use app\common\controller\Backend;
use addons\systembackup\library\Vault;
use addons\systembackup\library\Database;
use addons\systembackup\library\Package;
use think\Session;

class Settings extends Backend
{
    protected $noNeedRight = [];
    public function index()
    {
        $message='';$report='';$rows=[];$settings=['hours'=>24,'keep'=>7];$status=['state'=>'环境尚未就绪'];$heartbeat=['time'=>'暂无定时任务记录','state'=>'unverified'];$offsite=['state'=>'unconfigured','message'=>'未配置异地备份'];$schedulerEnabled=Vault::env('SYSTEMBACKUP_SCHEDULER_ENABLED')==='1';$ready=false;
        // 所有变更和下载均走 POST，并使用独立随机会话 CSRF；GET 不执行动作。
        $csrf=Session::get('systembackup_csrf');if(!is_string($csrf)||strlen($csrf)!==64){$csrf=bin2hex(random_bytes(32));Session::set('systembackup_csrf',$csrf);}
        $resultAction=$this->request->isPost()?$this->request->post('action/s',''):'';
        $resultSuccess=false;
        try {
            if($this->request->isPost()&&!hash_equals($csrf,$this->request->post('systembackup_token/s',''))) throw new \RuntimeException('安全与备份页面已过期，请刷新后再操作');
            $vault=Vault::environment();$settings=$vault->settings();$rows=$vault->listing();$status=$vault->status();$heartbeat=$vault->heartbeat();$offsite=$vault->offsiteStatus();$ready=true;
            if($this->request->isPost()) {
                $action=$this->request->post('action/s','');
                switch($action){
                    case 'save':$settings=$vault->settings(['hours'=>$this->request->post('hours/s',''),'keep'=>$this->request->post('keep/s','')]);$message='备份周期与保留策略已保存。';break;
                    case 'backup':$report=Package::json($vault->backup(Database::connect()));$message='备份完成并已验证签名和每个文件哈希';break;
                    case 'verify':$report=Package::json($vault->verify($this->request->post('id/s','')));$message='解密、签名与文件哈希校验通过';break;
                    case 'download':
                        $id=$this->request->post('id/s','');$raw=$vault->download($id);
                        return response($raw,200,['Content-Type'=>'application/octet-stream','Content-Disposition'=>'attachment; filename="'.$id.'.sbk"','Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff']);
                    case 'scan':$report=Package::json($vault->scan());$message='扫描完成，仅报告，不删除文件';break;
                    case 'baseline':
                        if($this->request->post('confirmation/s','')!=='确认当前代码可信')throw new \RuntimeException('请输入：确认当前代码可信');
                        $report=Package::json($vault->scan(true));$message='基线已签名保存；请在确认代码来源可信后使用';break;
                    case 'preflight':
                        $raw=$this->uploaded();$db=Database::connect();$result=$vault->inspect($raw,$db);
                        Session::set('systembackup_preflight',['digest'=>hash('sha256',$raw),'expires'=>time()+600]);$report=Package::json($result);$message='预检通过，10 分钟内重新选择同一包并输入确认才能恢复';break;
                    case 'restore':
                        if(Vault::env('SYSTEMBACKUP_MAINTENANCE')!=='1')throw new \RuntimeException('必须由运维先停止业务写入并设置 systembackup.maintenance=1');
                        $raw=$this->uploaded();$pending=Session::get('systembackup_preflight');
                        if(!is_array($pending)||($pending['expires']??0)<time()||!hash_equals($pending['digest']??'',hash('sha256',$raw)))throw new \RuntimeException('预检缺失、过期或不是同一备份包');
                        Session::delete('systembackup_preflight');$report=Package::json($vault->restore($raw,Database::connect(),$this->request->post('confirmation/s','')));$message='数据库数据恢复完成；请人工核验后再恢复业务写入';break;
                    default:throw new \RuntimeException('无效操作');
                }
                $rows=$vault->listing();$status=$vault->status();$heartbeat=$vault->heartbeat();$offsite=$vault->offsiteStatus();
                $resultSuccess=true;
            }
        } catch(\Throwable $e) {
            // 不向页面、日志或 AdminLog 写入 PDO 异常、SQL、文件内容或凭据。
            $message=$e instanceof \RuntimeException && !($e instanceof \PDOException)?$e->getMessage():'操作失败：格式、数据库或环境检查未通过';
            if(isset($vault)&&$this->request->isPost()){try{$vault->audit('request','failed');$status=$vault->status();$offsite=$vault->offsiteStatus();$heartbeat=$vault->heartbeat();}catch(\Throwable $ignored){}}
        }
        $report=$report?json_encode(json_decode($report,true),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES):'';
        $this->view->assign(compact('message','report','rows','settings','status','ready','csrf','heartbeat','offsite','schedulerEnabled','resultAction','resultSuccess'));
        return $this->view->fetch();
    }
    private function uploaded()
    {
        $f=$_FILES['package']??null;
        if(!is_array($f)||($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||$f['size']>Package::MAX_BYTES*2)throw new \RuntimeException('请上传不超过 128 MiB 的本系统 .sbk 签名包；服务器上传限制可能更低');
        $size=filesize($f['tmp_name']);if($size===false||$size>Package::MAX_BYTES*2)throw new \RuntimeException('备份包超限');
        return file_get_contents($f['tmp_name']);
    }
}
