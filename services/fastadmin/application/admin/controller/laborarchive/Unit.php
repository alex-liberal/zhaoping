<?php
namespace app\admin\controller\laborarchive;
use think\Db;
use think\Session;
use app\admin\model\AdminLog;

/** 合作单位与合同原件独立管理，回收站保留原件，永久删除前必须再次确认。 */
class Unit extends Person
{
 public function index(){
  if(!$this->auth->check('laborarchive/unit/index'))$this->error('无权访问');
  AdminLog::setContent('劳务合作单位管理');
  if($this->request->isPost()){
   $action=$this->request->post('action/s');
   if(!in_array($action,['save','upload'],true) &&
      (!in_array($action,['trash','restore','delete'],true) || !$this->auth->check('laborarchive/unit/'.$action))){
       $this->error('无权访问');
   }
   $this->token();
   try{$data=$this->operate();return json(['code'=>1,'msg'=>$data['message']??'操作成功','data'=>$data+['__token__'=>$this->request->token()]]);}
   catch(\InvalidArgumentException $e){return json(['code'=>0,'msg'=>$e->getMessage(),'data'=>['__token__'=>$this->request->token()]]);}
   catch(\Throwable $e){return json(['code'=>0,'msg'=>'操作失败，请检查输入或文件后重试','data'=>['__token__'=>$this->request->token()]]);}
  }
  $trash=$this->request->get('trash/d',0)===1;$query=Db::name('laborarchive_unit')->where('deleted_at',$trash?'>':'=',0);
  $id=$this->request->get('id/d',0);$draft=$id?Db::name('laborarchive_unit')->where('deleted_at',0)->find($id):[];
  $this->view->assign(['records'=>$query->order('id desc')->paginate(20,false,['query'=>['trash'=>$trash?1:0]]),'trash'=>$trash,'draft'=>($draft?:[])+array_fill_keys(['id','name','signed_on','starts_on','ends_on','contact','phone','address'],''),'attachments'=>$draft?Db::name('laborarchive_attachment')->where('unit_id',$id)->select():[],'today'=>date('Y-m-d'),'soon'=>date('Y-m-d',strtotime('+30 days'))]);
  return $this->view->fetch('laborarchive/unit/index');
 }
 private function operate(){
  $action=$this->request->post('action/s');AdminLog::setContent('劳务合作单位操作：'.$action);
  if($action==='save'){
   $id=$this->request->post('id/d',0);if($id&&!Db::name('laborarchive_unit')->where('deleted_at',0)->find($id))throw new \InvalidArgumentException('单位不存在或已移入回收站');
   $data=[];foreach(['name'=>150,'contact'=>60,'phone'=>30,'address'=>255]as$k=>$len){$data[$k]=trim($this->request->post($k.'/s',''));if(mb_strlen($data[$k])>$len)throw new \InvalidArgumentException('输入内容过长');}if(!$data['name'])throw new \InvalidArgumentException('请填写单位名称');
   foreach(['signed_on','starts_on','ends_on']as$k){$v=$this->request->post($k.'/s','');if($v&&!$this->dateValue($v))throw new \InvalidArgumentException('日期格式有误');$data[$k]=$v?:null;}
   if(!$data['signed_on']||!$data['starts_on']||!$data['ends_on'])throw new \InvalidArgumentException('请填写签约日期和合作起止日期');
   if($data['starts_on']>$data['ends_on'])throw new \InvalidArgumentException('合作结束日期不能早于开始日期');
   $pending=Session::get('labor_unit_pending')?:[];$ids=array_intersect(array_map('intval',$this->request->post('attachment_ids/a',[])),$pending);
   Db::transaction(function()use(&$id,$data,$ids){if($id)Db::name('laborarchive_unit')->where('id',$id)->update($data+['updated_at'=>time()]);else $id=Db::name('laborarchive_unit')->insertGetId($data+['created_at'=>time(),'updated_at'=>time(),'deleted_at'=>0]);if($ids)Db::name('laborarchive_attachment')->where('id','in',$ids)->where('unit_id',0)->where('kind','cooperation')->update(['unit_id'=>$id]);});
   Session::set('labor_unit_pending',array_values(array_diff($pending,$ids)));return ['message'=>'合作单位已保存','id'=>$id];
  }
  if($action==='upload'){
   $id=$this->request->post('unit_id/d',0);if($id&&!Db::name('laborarchive_unit')->where('deleted_at',0)->find($id))throw new \InvalidArgumentException('单位不存在');
   $file=$this->upload(['doc','docx','txt','pdf','jpg','jpeg','png','gif','bmp','webp','tif','tiff']);$aid=$this->keepAttachment($file,'cooperation',0);Db::name('laborarchive_attachment')->where('id',$aid)->update(['unit_id'=>$id]);
   if(!$id){$pending=Session::get('labor_unit_pending')?:[];$pending[]=$aid;Session::set('labor_unit_pending',array_slice($pending,-30));}
   $draft=[];$message='合同已上传，请核对识别结果';
   try{$parsed=$this->readContract();foreach(['unit'=>'name','signing_date'=>'signed_on','contract_start'=>'starts_on','contract_end'=>'ends_on']as$from=>$to)if(!empty($parsed[$from]))$draft[$to]=$parsed[$from];}catch(\Throwable $e){$message='合同已保存，请手动填写未识别的信息';}
   return ['attachment_id'=>$aid,'name'=>$file->getInfo('name'),'draft'=>$draft,'message'=>$message];
  }
  $ids=array_values(array_unique(array_filter(array_map('intval',$this->request->post('ids/a',[])))));if(!$ids||count($ids)>200)throw new \InvalidArgumentException('请选择1至200家单位');
  if($action==='trash'){Db::name('laborarchive_unit')->where('id','in',$ids)->where('deleted_at',0)->update(['deleted_at'=>time()]);return ['message'=>'所选单位已移入回收站'];}
  if($action==='restore'){Db::name('laborarchive_unit')->where('id','in',$ids)->where('deleted_at','>',0)->update(['deleted_at'=>0]);return ['message'=>'所选单位已恢复'];}
  if($action==='delete'){
   if($this->request->post('confirmation/s')!=='确认永久删除')throw new \InvalidArgumentException('请确认永久删除');
   $actual=Db::name('laborarchive_unit')->where('id','in',$ids)->where('deleted_at','>',0)->column('id');if(count($actual)!==count($ids))throw new \InvalidArgumentException('请先将单位移入回收站');
   $files=Db::name('laborarchive_attachment')->where('unit_id','in',$ids)->select();Db::transaction(function()use($ids){Db::name('laborarchive_attachment')->where('unit_id','in',$ids)->delete();Db::name('laborarchive_unit')->where('id','in',$ids)->delete();});foreach($files as$f)if(preg_match('/^[a-f0-9]{32}\.bin$/D',$f['storage']))@unlink($this->privateDirectory().DIRECTORY_SEPARATOR.$f['storage']);return ['message'=>'所选单位已永久删除'];
  }
  throw new \InvalidArgumentException('无效操作');
 }
 public function export(){
  if(!$this->auth->check('laborarchive/unit/index')||!$this->auth->check('laborarchive/unit/export')||!$this->request->isPost())$this->error('无权访问');$this->token();$ids=array_values(array_unique(array_filter(array_map('intval',$this->request->post('ids/a',[])))));if(!$ids||count($ids)>200)$this->error('请选择1至200家单位');
  $rows=Db::name('laborarchive_unit')->where('id','in',$ids)->select();$fp=fopen('php://temp','w+');fwrite($fp,"\xEF\xBB\xBF");fputcsv($fp,['单位名称','签约日期','合作开始','合作结束','联系人','电话','地址','状态']);foreach($rows as$r){$line=[];foreach(['name','signed_on','starts_on','ends_on','contact','phone','address']as$k){$v=(string)$r[$k];$line[]=preg_match('/^[=+@\-\t\r]/',$v)?"'".$v:$v;}$line[]=$r['deleted_at']?'回收站':'正常';fputcsv($fp,$line);}rewind($fp);$csv=stream_get_contents($fp);fclose($fp);
  $path=tempnam($this->privateDirectory(),'unit-export-');try{$zip=new \ZipArchive();if($zip->open($path,\ZipArchive::OVERWRITE)!==true)throw new \RuntimeException();$zip->addFromString('合作单位.csv',$csv);$total=0;foreach(Db::name('laborarchive_attachment')->where('unit_id','in',$ids)->select()as$f){if(!preg_match('/^[a-f0-9]{32}\.bin$/D',$f['storage']))continue;$source=$this->privateDirectory().DIRECTORY_SEPARATOR.$f['storage'];if(!is_file($source)||!hash_equals($f['sha256'],hash_file('sha256',$source)))throw new \RuntimeException('合同完整性检查失败');$total+=filesize($source);if($total>33554432)throw new \RuntimeException('所选附件超过32MB，请分批下载');$ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));$zip->addFile($source,'contracts/'.$f['unit_id'].'/'.$f['id'].'.'.$ext);}$zip->close();return response(file_get_contents($path),200,['Content-Type'=>'application/zip','Content-Disposition'=>'attachment; filename="labor-units.zip"','Cache-Control'=>'no-store']);}finally{if(is_file($path))unlink($path);}
 }
}
