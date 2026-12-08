<?php
namespace addons\systembackup\library;

class Vault
{
    private $root; private $app; private $package; private $uploads; private $secret; private $offsite; private $materials;
    public static function env($name){$fallback=getenv($name);$key=strtolower(preg_replace('/^SYSTEMBACKUP_/','systembackup.',$name));return class_exists('think\Env')?(string)\think\Env::get($key,$fallback===false?'':$fallback):($fallback===false?'':$fallback);}
    public static function environment(){
        $materials=(string)\think\Env::get('recruitexam.private_path',dirname(rtrim(ROOT_PATH,'/\\')).'/exam-private');
        return new self(ROOT_PATH,self::env('SYSTEMBACKUP_PATH'),self::env('SYSTEMBACKUP_KEY'),self::env('SYSTEMBACKUP_UPLOADS'),self::env('SYSTEMBACKUP_OFFSITE_PATH'),is_dir($materials)?$materials:'');
    }
    public static function norm($p){return rtrim(str_replace('\\','/',$p),'/');}
    public static function inside($p,$base){return stripos(self::norm($p).'/',self::norm($base).'/')===0;}
    /** 每一级路径都拒绝链接和 realpath 别名（Windows junction 同样被拒绝）。存储目录必须由可信运维独占。 */
    public static function safePath($p)
    {
        if(is_string($p))$p=self::norm($p);
        if(!is_string($p)||$p===''||strpos($p,"\0")!==false||preg_match('~(^|[\\/])\.{1,2}([\\/]|$)~',$p)||!preg_match('~^([a-zA-Z]:[\\/]|/)~',$p))throw new \RuntimeException('必须使用无链接的绝对路径');
        $p=self::norm($p);$walk=$p;
        while($walk!==''&&$walk!=='.'){clearstatcache(true,$walk);$real=realpath(preg_match('/^[a-zA-Z]:$/D',$walk)?$walk.'/':$walk);if(is_link($walk)||$real===false||strcasecmp(self::norm($real),self::norm($walk))!==0)throw new \RuntimeException('目录或祖先存在链接、别名或不存在');$parent=self::norm(dirname($walk));if($parent===$walk)break;$walk=$parent;}
        return $p;
    }
    public function __construct($app,$root,$key,$uploads='',$offsite='',$materials='' )
    {
        $this->app=self::safePath($app);$this->root=self::safePath($root);
        if(self::inside($this->root,$this->app)||self::inside($this->app,$this->root)||!is_dir($this->root)||!is_writable($this->root))throw new \RuntimeException('备份目录必须位于应用树外且不能是应用祖先');
        if(DIRECTORY_SEPARATOR!=='\\'){if((fileperms($this->root)&0077)!==0)throw new \RuntimeException('备份目录权限须为 0700');}
        $this->package=new Package($key);$this->secret=$key;$this->offsite=$offsite;
        $this->uploads=$this->app.'/public/uploads';if($uploads!==''){$this->uploads=self::safePath($uploads);if(self::inside($this->uploads,$this->app)||self::inside($this->app,$this->uploads)||self::inside($this->uploads,$this->root)||self::inside($this->root,$this->uploads)||!is_dir($this->uploads))throw new \RuntimeException('自定义上传源必须是 public 外独立真实目录');}
        $this->materials='';if($materials!==''){$this->materials=self::safePath($materials);foreach([$this->app,$this->root,$this->uploads]as$other)if(self::inside($this->materials,$other)||self::inside($other,$this->materials))throw new \RuntimeException('报名材料快照源必须是独立私有目录');}
    }
    private function file($name)
    {
        self::safePath($this->root);if(!preg_match('/^[a-zA-Z0-9_.-]+$/D',$name))throw new \RuntimeException('无效文件标识');$p=$this->root.'/'.$name;if(file_exists($p)||is_link($p))self::safePath($p);return $p;
    }
    private function write($name,$data)
    {
        $p=$this->file($name);$tmp=$this->file('tmp-'.bin2hex(random_bytes(16)));$h=fopen($tmp,'x+b');if(!$h)throw new \RuntimeException('私有写入失败');chmod($tmp,0600);try{if(fwrite($h,$data)!==strlen($data)||!fflush($h))throw new \RuntimeException('磁盘写入失败');}finally{fclose($h);}if(!rename($tmp,$p)){@unlink($tmp);throw new \RuntimeException('无法提交文件');}
    }
    private function read($name){$p=$this->file($name);if(!is_file($p)||filesize($p)>Package::MAX_BYTES*2)throw new \RuntimeException('文件不存在或超限');$data=@file_get_contents($p);if($data===false)throw new \RuntimeException('私有文件读取失败');return $data;}
    private function locked($fn)
    {
        $h=fopen($this->file('task.lock'),'c+b');if(!$h||!flock($h,LOCK_EX|LOCK_NB)){if($h)fclose($h);throw new \RuntimeException('已有任务正在运行');}chmod($this->file('task.lock'),0600);try{return $fn();}finally{flock($h,LOCK_UN);fclose($h);}
    }
    public function audit($action,$state,$id='')
    {
        $entry=['time'=>gmdate('c'),'action'=>$action,'state'=>$state,'id'=>$id];$this->write('status.json',Package::json($entry));$p=$this->file('audit.jsonl');if(file_put_contents($p,Package::json($entry)."\n",FILE_APPEND|LOCK_EX)===false)throw new \RuntimeException('审计写入失败');chmod($p,0600);
    }
    public function settings($v=null)
    {
        if($v!==null){foreach(['hours'=>[1,720],'keep'=>[1,100]] as $k=>$r)if(!isset($v[$k])||!ctype_digit((string)$v[$k])||(int)$v[$k]<$r[0]||(int)$v[$k]>$r[1])throw new \RuntimeException('周期或保留数量超出范围');$this->locked(function()use($v){$this->write('settings.json',Package::json(['hours'=>(int)$v['hours'],'keep'=>(int)$v['keep']]));$this->audit('settings','success');});}
        return is_file($this->file('settings.json'))?json_decode($this->read('settings.json'),true,16,JSON_THROW_ON_ERROR):['hours'=>24,'keep'=>7];
    }
    /** CLI 调用证据，不将一次手工执行误称为已安装宿主计划任务。 */
    public function heartbeat($state=null)
    {
        if($state!==null){if(!in_array($state,['running','success','not-due','failed'],true))throw new \RuntimeException('巡检状态无效');$this->write('heartbeat.json',Package::json(['time'=>gmdate('c'),'state'=>$state]));}
        return is_file($this->file('heartbeat.json'))?json_decode($this->read('heartbeat.json'),true):['time'=>'尚无宿主命令执行记录','state'=>'unverified'];
    }
    public function status(){return is_file($this->file('status.json'))?json_decode($this->read('status.json'),true):['state'=>'尚无任务'];}
    public function listing()
    {
        $rows=[];foreach(glob($this->root.'/*.sbk') as $p){$id=basename($p,'.sbk');if(preg_match('/^[a-f0-9]{32}$/D',$id)){$this->file($id.'.sbk');$rows[]=['id'=>$id,'time'=>gmdate('c',filemtime($p)),'bytes'=>filesize($p),'pinned'=>is_file($this->file($id.'.pin'))];}}usort($rows,function($a,$b){return strcmp($b['time'],$a['time']);});return $rows;
    }
    private function id($id){if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \RuntimeException('无效备份标识');return $id;}
    public function inspect($raw,Database $db){$v=$this->package->decode($raw);$doc=$db->preflight($v['files']['database.json']);return ['sha256'=>hash('sha256',$raw),'tables'=>count($doc['tables']),'files'=>count($v['files']),'说明'=>'只恢复数据库数据；uploads、报名材料与配置仅为加密快照，需 CLI 人工恢复。'];}
    public function verify($id){$v=$this->package->decode($this->read($this->id($id).'.sbk'));$this->audit('verify','success',$id);return ['files'=>count($v['files']),'meta'=>$v['meta']];}
    public function download($id){$id=$this->id($id);$raw=$this->read($id.'.sbk');$this->package->decode($raw);$this->audit('download','success',$id);return $raw;}
    private function source($p)
    {
        self::safePath($p);$before=lstat($p);$h=@fopen($p,'rb');if(!$h)throw new \RuntimeException('快照源读取失败');
        try{$stat=fstat($h);self::safePath($p);$after=lstat($p);if(!$before||!$after||!$stat||$stat['ino']!==$before['ino']||$stat['ino']!==$after['ino']||$stat['size']>Package::MAX_BYTES/2)throw new \RuntimeException('快照源变化或超限');$data=stream_get_contents($h,Package::MAX_BYTES/2+1);self::safePath($p);if($data===false||strlen($data)!==$stat['size'])throw new \RuntimeException('快照源读取不完整');return $data;}finally{fclose($h);}
    }
    private function collect()
    {
        $files=[];$bytes=0;$uploads=$this->uploads;
        if(is_link($uploads))throw new \RuntimeException('默认上传源不得为链接，请设置 systembackup.uploads 为真实外部目录');
        if(is_dir($uploads)){self::safePath($uploads);foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uploads,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $f){self::safePath($f->getPathname());if(!$f->isFile())continue;$name='uploads/'.substr(self::norm($f->getPathname()),strlen($uploads)+1);Package::name($name);$bytes+=$f->getSize();if($bytes>Package::MAX_BYTES||count($files)>=9990)throw new \RuntimeException('上传快照超限，请改用 CLI 人工备份');$files[$name]=$this->source($f->getPathname());}}
        if($this->materials!=='')foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->materials,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST)as$f){self::safePath($f->getPathname());if(!$f->isFile())continue;$name='materials/'.substr(self::norm($f->getPathname()),strlen($this->materials)+1);Package::name($name);$bytes+=$f->getSize();if($bytes>Package::MAX_BYTES||count($files)>=9990)throw new \RuntimeException('上传及材料快照超限，请使用受审计的离线大容量备份');$files[$name]=$this->source($f->getPathname());}
        foreach(['config/database.php'=>$this->app.'/application/database.php','config/env'=>$this->app.'/.env'] as $name=>$p)if(file_exists($p)){self::safePath($p);if(filesize($p)>1048576)throw new \RuntimeException('配置文件超限');$files[$name]=str_ireplace($this->secret,'[SYSTEMBACKUP_KEY_EXCLUDED]',$this->source($p));}return $files;
    }
    public function offsiteStatus()
    {
        if($this->offsite==='')return ['state'=>'unconfigured','time'=>'','message'=>'未配置异地副本；不能视为灾备完成'];
        return is_file($this->file('offsite-status.json'))?json_decode($this->read('offsite-status.json'),true):['state'=>'pending','time'=>'','message'=>'已配置目标，尚无副本验证记录；真实异地挂载仍需运维确认'];
    }
    private function copyOffsite($id,$raw)
    {
        if($this->offsite==='')return;
        $tmp=null;
        try{
            $dir=self::safePath($this->offsite);
            foreach(array_filter([$this->app,$this->root,$this->uploads,$this->materials]) as $other)if(self::inside($dir,$other)||self::inside($other,$dir))throw new \RuntimeException('异地目录必须独立');
            if(!is_dir($dir)||!is_writable($dir)||(DIRECTORY_SEPARATOR!=='\\'&&(fileperms($dir)&0077)!==0))throw new \RuntimeException('异地目录权限不足');
            $dest=$dir.'/'.$id.'.sbk';if(file_exists($dest)||is_link($dest))throw new \RuntimeException('异地目标已存在');
            $tmp=$dir.'/tmp-'.bin2hex(random_bytes(16));$h=fopen($tmp,'x+b');if(!$h)throw new \RuntimeException('异地写入失败');chmod($tmp,0600);
            try{if(fwrite($h,$raw)!==strlen($raw)||!fflush($h))throw new \RuntimeException('异地写入不完整');}finally{fclose($h);}
            self::safePath($tmp);$hash=hash('sha256',$raw);if(!hash_equals($hash,hash_file('sha256',$tmp)))throw new \RuntimeException('异地副本校验失败');
            if(!rename($tmp,$dest))throw new \RuntimeException('异地副本发布失败');$tmp=null;self::safePath($dest);if(!hash_equals($hash,hash_file('sha256',$dest)))throw new \RuntimeException('异地副本发布后校验失败');
            $this->write('offsite-status.json',Package::json(['state'=>'success','time'=>gmdate('c'),'id'=>$id,'sha256'=>$hash,'message'=>'加密包已复制并验证；挂载位置是否真正异地仍须运维确认']));$this->audit('offsite-copy','success',$id);
        }catch(\Throwable $e){if($tmp!==null&&is_file($tmp)&&!is_link($tmp))@unlink($tmp);$this->write('offsite-status.json',Package::json(['state'=>'failed','time'=>gmdate('c'),'id'=>$id,'message'=>'异地复制或校验失败，本地包保留；请检查真实挂载、权限和容量']));$this->audit('offsite-copy','failed',$id);throw new \RuntimeException('异地副本失败，本地备份包保留，任务不能视为全部成功');}
    }
    private function create(Database $db,$action)
    {
        $id=bin2hex(random_bytes(16));$this->audit($action,'running',$id);
        try{$files=$this->collect();$files['database.json']=$db->snapshot();$raw=$this->package->encode($files,['created'=>gmdate('c'),'scope'=>'database-data+uploads+private-materials+private-config','consistency'=>'数据库事务快照；文件需维护窗口保证跨资源一致']);$this->package->decode($raw);$this->write($id.'.sbk',$raw);$this->package->decode($this->read($id.'.sbk'));$this->copyOffsite($id,$raw);$this->audit($action,'success',$id);return $id;}catch(\Throwable $e){$this->audit($action,'failed',$id);throw new \RuntimeException('备份失败，请检查表类型、文件限制、链接和存储环境');}
    }
    public function backup(Database $db,$scheduled=false)
    {
        return $this->locked(function()use($db,$scheduled){$s=$this->settings();$last=$this->file('last-success.json');if($scheduled&&is_file($last)&&time()-(int)json_decode($this->read('last-success.json'),true)['time']<$s['hours']*3600){$this->heartbeat('not-due');return ['state'=>'not-due'];}$id=$this->create($db,'backup');$this->write('last-success.json',Package::json(['time'=>time(),'id'=>$id]));$ordinary=array_values(array_filter($this->listing(),function($row)use($id){return $row['id']!==$id&&!file_exists($this->file($row['id'].'.pin'));}));foreach(array_slice($ordinary,$s['keep']-1) as $old)if(!unlink($this->file($old['id'].'.sbk')))throw new \RuntimeException('保留策略清理失败');if($scheduled)$this->heartbeat('success');return ['state'=>'success','id'=>$id];});
    }
    public function restore($raw,Database $db,$confirmation)
    {
        if($confirmation!=='确认恢复数据库')throw new \RuntimeException('请输入：确认恢复数据库');
        return $this->locked(function()use($raw,$db){$this->inspect($raw,$db);$safety=$this->create($db,'pre-restore');$this->write($safety.'.pin','恢复前保护备份，自动保留策略不得删除');$this->audit('restore','running',$safety);try{$v=$this->package->decode($raw);$db->restore($v['files']['database.json']);$this->audit('restore','success',$safety);return ['safety_backup'=>$safety];}catch(\Throwable $e){$this->audit('restore','failed',$safety);throw new \RuntimeException('恢复失败，已尝试事务回滚；保留恢复前保护备份，请人工核验');}});
    }
    /**
     * 读取最近一次安全扫描和成功备份的摘要。面板轮询不启动扫描、备份或恢复。
     */
    public function monitorSummary(): array
    {
        $readReport = function ($name) {
            return is_file($this->file($name)) ? json_decode($this->read($name), true) : null;
        };
        $scan = $readReport('scan.json');
        $backup = $readReport('last-success.json');
        $scanTime = strtotime((string) ($scan['time'] ?? ''));
        $hasBaseline = ($scan['baseline'] ?? '') === '已存在人工确认基线';
        $findings = (int) ($scan['added'] ?? 0) + (int) ($scan['removed'] ?? 0)
            + (int) ($scan['changed'] ?? 0) + (int) ($scan['upload_risk_count'] ?? 0);
        $backupTime = (int) ($backup['time'] ?? 0);

        return [
            'codeScan' => !$scanTime ? 'pending' : ($hasBaseline && !$findings && $scanTime >= time() - 86400 ? 'ok' : 'warning'),
            'backup' => !$backupTime ? 'pending' : ($backupTime >= time() - ((int) $this->settings()['hours'] + 1) * 3600 ? 'ok' : 'warning'),
        ];
    }

    public function scan($accept=false)
    {
        return $this->locked(function()use($accept){$code=[];$risk=[];$count=0;
            foreach(['application','addons','public/assets','thinkphp','extend'] as $area){$root=$this->app.'/'.$area;if(!is_dir($root))continue;self::safePath($root);foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $f){self::safePath($f->getPathname());if(!$f->isFile())continue;if(++$count>100000)throw new \RuntimeException('扫描文件数量超限');$relative=substr(self::norm($f->getPathname()),strlen($this->app)+1);$code[$relative]=hash_file('sha256',$f->getPathname());}}
            foreach(array_merge(glob($this->app.'/public/*.php'),[$this->app.'/think',$this->app.'/composer.json',$this->app.'/composer.lock']) as $p){if(is_file($p)){self::safePath($p);$relative=substr(self::norm($p),strlen($this->app)+1);$code[$relative]=hash_file('sha256',$p);}}
            $root=$this->uploads;if(is_link($root))throw new \RuntimeException('上传源为链接，请配置真实目录');if(is_dir($root)){self::safePath($root);foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST) as $f){self::safePath($f->getPathname());if($f->isFile()&&preg_match('/(\.(php[0-9]*|phtml|phar|cgi|pl|sh|shtml|asp|aspx)|\.htaccess|\.user\.ini)$/i',$f->getFilename()))$risk[]=substr(self::norm($f->getPathname()),strlen($root)+1);}}
            ksort($code);$baseline=$this->file('baseline.json');$old=[];$established=is_file($baseline);if($established){$envelope=json_decode($this->read('baseline.json'),true);$old=$this->package->decode($envelope['package'])['meta']['baseline'];}
            $result=['time'=>gmdate('c'),'baseline'=>$established?'已存在人工确认基线':'未建立可信基线','added'=>count(array_diff_key($code,$old)),'removed'=>count(array_diff_key($old,$code)),'changed'=>count(array_udiff_assoc(array_intersect_key($code,$old),$old,'strcmp')),'upload_risk_count'=>count($risk),'upload_paths'=>$risk,'added_files'=>array_keys(array_diff_key($code,$old)),'removed_files'=>array_keys(array_diff_key($old,$code)),'changed_files'=>array_keys(array_udiff_assoc(array_intersect_key($code,$old),$old,'strcmp'))];
            if($accept){$this->write('baseline.json',Package::json(['package'=>$this->package->encode(['database.json'=>'{}'],['baseline'=>$code])]));$result['baseline']='已由超级管理员确认当前代码为基线';}$this->write('scan.json',Package::json($result));$this->audit($accept?'baseline':'scan','success');return $result;});
    }
}
