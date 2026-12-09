<?php
namespace addons\laborarchive;
use think\Db;
trait ArchiveFiles {
 private function requireMaintenance($id){$lease=\think\Session::get('labor_maintain_'.$id);$token=$this->request->post('maintenance_token/s','');if(!is_array($lease)||$lease['expires']<time()||!hash_equals($lease['token'],$token))throw new \InvalidArgumentException('请先点击右上角“信息维护”，再修改资料');}
 protected function privateDirectory(){
  $dir=\think\Env::get('laborarchive.private_path',dirname(ROOT_PATH).'/labor-private');
  if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new \InvalidArgumentException('附件目录不可用');
  $real=realpath($dir);$public=realpath(ROOT_PATH.'public');if(!$real||($public&&strpos(strtolower($real),strtolower($public))===0))throw new \InvalidArgumentException('附件必须存储在站点外');return $real;
 }
 protected function keepAttachment($file,$kind,$person){
  $ext=strtolower(pathinfo($file->getInfo('name'),PATHINFO_EXTENSION));$mime='';$raw=file_get_contents($file->getRealPath());
  if(in_array($ext,['jpg','jpeg','png','gif','bmp','webp','tif','tiff'])){$image=@getimagesize($file->getRealPath());if($image&&$image[0]<=4000&&$image[1]<=4000)$mime=$image['mime'];}
  elseif($ext==='txt'&&mb_check_encoding($raw,'UTF-8')&&strpos($raw,"\0")===false)$mime='text/plain';
  elseif($ext==='pdf'&&substr($raw,0,5)==='%PDF-'&&!preg_match('/\/(JavaScript|JS|Launch|EmbeddedFile)\b/i',$raw))$mime='application/pdf';
  $allowed=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','bmp'=>'image/bmp','webp'=>'image/webp','tif'=>'image/tiff','tiff'=>'image/tiff','pdf'=>'application/pdf','txt'=>'text/plain'];
  // 老版Word为OLE复合文档，同时检查Word正文流标识，拒绝改名的可执行文件和Excel。
  if($ext==='doc'){
   if(substr($raw,0,8)!==hex2bin('d0cf11e0a1b11ae1')||strpos($raw,"W\0o\0r\0d\0D\0o\0c\0u\0m\0e\0n\0t\0")===false)throw new \InvalidArgumentException('DOC内容无效，请上传真正的Word 97—2003文档');
   $mime='application/msword';$allowed['doc']=$mime;
  }
  if($ext==='docx'){$z=new \ZipArchive();if($z->open($file->getRealPath())!==true)throw new \InvalidArgumentException('DOCX无效');$valid=$z->locateName('word/document.xml')!==false;$z->close();if(!$valid)throw new \InvalidArgumentException('DOCX无效');$mime='application/vnd.openxmlformats-officedocument.wordprocessingml.document';}
  elseif(!isset($allowed[$ext])||$allowed[$ext]!==$mime)throw new \InvalidArgumentException('附件内容与格式不符');
  $name=bin2hex(random_bytes(16)).'.bin';$path=$this->privateDirectory().DIRECTORY_SEPARATOR.$name;
  if(!copy($file->getRealPath(),$path))throw new \InvalidArgumentException('附件保存失败');chmod($path,0600);
  try{return Db::name('laborarchive_attachment')->insertGetId(['person_id'=>$person,'kind'=>$kind,'name'=>mb_substr(basename($file->getInfo('name')),0,150),'storage'=>$name,'sha256'=>hash_file('sha256',$path),'mime'=>$mime,'created_at'=>time()]);}catch(\Throwable$e){unlink($path);throw$e;}
 }
 private function extraAction($action){
  if($action==='upload'){
   $id=$this->request->post('person_id/d',0);if($id&&!Db::name('laborarchive_person')->find($id))throw new \InvalidArgumentException('人员不存在');
   if($id)$this->requireMaintenance($id);
   $kind=$this->request->post('kind/s');if(!in_array($kind,['contract','identity_front','identity_back'],true))throw new \InvalidArgumentException('附件类型无效');
   $file=$this->upload($kind==='contract'?['doc','docx','txt','pdf','jpg','jpeg','png','gif','bmp','webp','tif','tiff']:['jpg','jpeg','png','gif','bmp','webp','tif','tiff']);
   $aid=$this->keepAttachment($file,$kind,$id);if(!$id){$pending=\think\Session::get('labor_pending')?:[];$pending[]=$aid;\think\Session::set('labor_pending',array_slice($pending,-30));}$draft=[];$note='附件已上传，请核对资料后保存';
   try{if($kind==='contract')$draft=$this->readContract();elseif($kind==='identity_front')$draft=$this->readIdentity();else $note='身份证反面已保存';}catch(\Throwable$e){$note='附件已保存，未能自动识别，请手动补充资料';}
   return ['draft'=>$draft,'message'=>$note,'attachment_id'=>$aid];
  }
  $ids=$this->request->post('ids/a',[]);$ids=array_values(array_unique(array_map('intval',$ids)));if(!$ids||count($ids)>200)throw new \InvalidArgumentException('请选择1至200名人员');
  if($action==='delete'){
   if($this->request->post('confirmation/s')!=='确认删除')throw new \InvalidArgumentException('请确认删除');
   // 连同明细和附件记录事务删除；私有原件不公开，清理失败不使已删除记录重新出现。
   $files=Db::name('laborarchive_attachment')->where('person_id','in',$ids)->select();
   Db::transaction(function()use($ids){Db::name('laborarchive_component')->where('person_id','in',$ids)->delete();Db::name('laborarchive_attachment')->where('person_id','in',$ids)->delete();Db::name('laborarchive_person')->where('id','in',$ids)->delete();});
   foreach($files as$f)if(preg_match('/^[a-f0-9]{32}\.bin$/D',$f['storage']))@unlink($this->privateDirectory().DIRECTORY_SEPARATOR.$f['storage']);return ['message'=>'所选档案已删除'];
  }
  throw new \InvalidArgumentException('无效操作');
 }
 public function file(){
  if(!$this->auth->check('laborarchive/person/file'))$this->error('无权访问');
  $f=Db::name('laborarchive_attachment')->find($this->request->get('id/d'));if(!$f||!preg_match('/^[a-f0-9]{32}\.bin$/D',$f['storage']))$this->error('附件不存在');
  // 共用下载入口必须同时验证附件归属模块，未保存的附件仅本会话可读。
  $unit=$f['kind']==='cooperation';
  $pending=\think\Session::get($unit?'labor_unit_pending':'labor_pending')?:[];
  if(!$this->auth->check($unit?'laborarchive/unit/index':'laborarchive/person/index')
     || (empty($f[$unit?'unit_id':'person_id']) && !in_array((int)$f['id'],array_map('intval',$pending),true) && !$this->auth->isSuperAdmin())){
      $this->error('无权访问');
  }
  $path=$this->privateDirectory().DIRECTORY_SEPARATOR.$f['storage'];if(is_link($path)||!is_file($path)||!hash_equals($f['sha256'],hash_file('sha256',$path)))$this->error('附件完整性检查失败');
  if($this->request->get('preview/d')&&$f['mime']==='application/vnd.openxmlformats-officedocument.wordprocessingml.document'){
   $zip=new \ZipArchive();if($zip->open($path)!==true)$this->error('无法读取合同');$entry=$zip->statName('word/document.xml');if(!$entry||$entry['size']>2097152){$zip->close();$this->error('合同正文过大');}$xml=$zip->getFromName('word/document.xml');$zip->close();$text=html_entity_decode(strip_tags(str_replace('</w:p>',"\n",$xml)),ENT_QUOTES,'UTF-8');
   return response($text,200,['Content-Type'=>'text/plain; charset=utf-8','Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"sandbox; default-src 'none'"]);
  }
  if($this->request->get('preview/d')&&$f['mime']==='application/msword'){
   try{$text=\addons\laborarchive\Ocr::doc($path);}catch(\Throwable $e){$this->error('无法预览DOC，请下载原件查看');}
   return response($text,200,['Content-Type'=>'text/plain; charset=utf-8','Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"sandbox; default-src 'none'"]);
  }
  if($this->request->get('preview/d')&&in_array($f['mime'],['image/bmp','image/tiff'],true)){
   $image=@imagecreatefromstring(file_get_contents($path));if($image){ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);return response($bytes,200,['Content-Type'=>'image/png','Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff']);}
   $this->error('浏览器不支持该图片预览，请下载原件查看');
  }
  $inline=$this->request->get('preview/d')&&in_array($f['mime'],['image/jpeg','image/png','image/gif','image/webp','application/pdf','text/plain']);
  return response(file_get_contents($path),200,['Content-Type'=>$f['mime'],'Content-Disposition'=>($inline?'inline':'attachment')."; filename*=UTF-8''".rawurlencode($f['name']),'Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"sandbox; default-src 'none'"]);
 }
 public function template(){
  if(!$this->auth->check('laborarchive/person/index')||!$this->auth->check('laborarchive/person/template'))$this->error('无权访问');
  return response("\xEF\xBB\xBF人员编号,月份,项目,金额\r\n001,".date('Y-m').",基本工资,3000.00\r\n",200,['Content-Type'=>'text/csv; charset=utf-8','Content-Disposition'=>'attachment; filename="labor-import-template.csv"']);
 }
 public function export(){
  if(!$this->auth->check('laborarchive/person/people')||!$this->auth->check('laborarchive/person/export')||!$this->request->isPost())$this->error('无权访问');$this->token();
  $ids=array_slice(array_map('intval',$this->request->post('ids/a',[])),0,200);if(!$ids)$this->error('请选择人员');
  $rows=Db::name('laborarchive_person')->where('id','in',$ids)->select();$fp=fopen('php://temp','w+');fwrite($fp,"\xEF\xBB\xBF");fputcsv($fp,['编号','合同编号','姓名','类型','单位','电话','身份证号','户籍地址','现居住地址','签约日期','合同开始','合同到期']);
  foreach($rows as$r){$data=[];foreach(['staff_no','contract_no','name','category','unit','phone','identity_no','registered_address','current_address','signing_date','contract_start','contract_end']as$k){$v=(string)$r[$k];$data[]=preg_match('/^[=+@\-\t\r]/',$v)?"'".$v:$v;}fputcsv($fp,$data);}rewind($fp);$raw=stream_get_contents($fp);fclose($fp);return response($raw,200,['Content-Type'=>'text/csv; charset=utf-8','Content-Disposition'=>'attachment; filename="labor-persons.csv"','Cache-Control'=>'no-store']);
 }
}
