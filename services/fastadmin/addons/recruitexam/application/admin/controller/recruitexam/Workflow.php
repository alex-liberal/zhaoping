<?php
namespace app\admin\controller\recruitexam;
use addons\recruitexam\library\Workflow as Flow;
use addons\recruitexam\library\Positions;
use addons\recruitexam\library\BulletinBody;
use addons\recruitexam\library\BulletinAttachments;
use think\Db;

/** 可配置考务工作台，审核、成绩更正、材料读取和导出均沿用后台权限并记录操作。 */
class Workflow extends \app\common\controller\Backend
{
 private function exams(){return Db::name('recruitexam_exam')->field('id,title,position')->order('id desc')->select();}

 private function dialogProject(int $examId): ?array
 {
  if (!$examId || !$this->request->get('dialog/d',0)) return null;
  $project = Db::name('recruitexam_exam')->where(['id'=>$examId])->where('visibility','<>','deleted')->field('id,title')->find();
  if (!$project) $this->error('该招考项目已删除或不存在');
  return $project;
 }

 private function noticeFormToken(string $name, bool $readOnly = false): void
 {
  if ($name==='__token__' && !$readOnly) {
   $this->token();
   return;
  }
  $expected=\think\Session::get($name);
  if (!is_string($expected) || !hash_equals($expected,$this->request->post($name.'/s',''))) {
   $this->error(__('Token verification error'));
  }
  // 下载模板只读取数据。保留令牌，让原表单随后仍能提交预览。
  if (!$readOnly) $this->request->token($name);
 }

 public function index()
 {
  $examId=$this->request->param('exam_id/d');
  if($this->request->isPost()){
   $this->token();$data=[];
   foreach(Flow::DEFAULTS as$field=>$default){
    if ($field==='cancelled') continue;
    if ($field==='exam_ends_at' && !$this->request->has($field,'post')) continue;
    $value=$this->request->post($field.'/s',(string)$default);
    if(in_array($field,['pay_closes','correction_closes','ticket_opens','ticket_closes','exam_ends_at','written_publish_at','score_publish_at','appeal_closes','publication_closes'],true))$value=$value===''?0:strtotime($value);
    $data[$field]=$value;
   }
   $limits=$this->request->post('position_quotas/a',null);
   if (is_array($limits)) $data['position_quotas']=$limits;
   try {
    $feeYuan=$this->request->post('fee_yuan/s',null);
    // 已打开的旧表单仍然提交分，新表单以元填写。
    if ($feeYuan!==null) $data['fee_cents']=Flow::feeCentsFromYuan($feeYuan);
    Flow::savePolicy($examId,$data,$this->auth->id);
   } catch (\RuntimeException|\InvalidArgumentException $error) {
    $this->error($error->getMessage());
   }
   $this->success('场次规则与日程已保存');
  }
  $exam=$examId ? Db::name('recruitexam_exam')->find($examId) : null;
  if ($examId && !$exam) $this->error('场次不存在');
  $policy=Flow::policy($examId);
  $options=$exam ? Flow::positionOptions($exam) : [];
  $positions=[];
  foreach ($options as $key=>$name) {
   $positions[]=['key'=>$key,'name'=>$name,'limit'=>$policy['position_quotas'][$key] ?? (count($options)===1 ? $policy['quota'] : '')];
  }
  $feeYuan=number_format($policy['fee_cents']/100,2,'.','');
  $this->view->assign(['exams'=>$this->exams(),'examId'=>$examId,'policy'=>$policy,'positions'=>$positions,'feeYuan'=>$feeYuan]);return $this->view->fetch();
 }
 public function process()
 {
  if($this->request->isPost()){
   $this->token();$id=$this->request->post('id/d');$reason=trim($this->request->post('reason/s',''));
   try{
    $operation=$this->request->post('operation/s');
    if($operation==='stage')Flow::move($id,$this->request->post('stage/s'),$reason,$this->auth->id);
    elseif($operation==='scores')Flow::saveScores($id,$this->request->post('written_score/s'),$this->request->post('interview_score/s'),$reason,$this->auth->id);
    elseif($operation==='seat' || $operation==='seat_import'){
     if ($operation==='seat_import') {
      $examId=$this->request->post('exam_id/d');
      $assignments=\addons\recruitexam\library\Seats::readCsv($this->request->file('file'));
     } else {
      $examId=Db::name('recruitexam_exam_apply')->where('id',$id)->value('exam_id');
      $assignments=[$id=>$this->request->post('seat/s','')];
     }
     \addons\recruitexam\library\Seats::assign($examId,$assignments,$reason,$this->auth->id);
    }else throw new \InvalidArgumentException('无效操作');
   }catch(\RuntimeException|\InvalidArgumentException$e){$this->error($e->getMessage());}
   $this->success('考务处理已保存并留痕');
  }
  $examId=$this->request->get('exam_id/d');$keyword=trim($this->request->get('keyword/s',''));
  $query=Db::name('recruitexam_exam_apply')->alias('a')->join('__RECRUITEXAM_EXAM__ e','a.exam_id=e.id');
  $queue=$this->request->get('queue/s','');
  if(in_array($queue,['conflict','submitted','correction','unseated','score'],true)){
   $query->join('__RECRUITEXAM_PROGRESS__ p','p.application_id=a.id','LEFT');
   if($queue==='conflict')$query->where(['a.state'=>'approved','p.stage'=>'submitted']);
   elseif($queue==='correction')$query->where('p.stage','correction');
   elseif($queue==='unseated')$query->where('a.state','in',['approved','scored'])->where('a.ticket_banned',0)->where(function($q){$q->whereNull('p.seat')->whereOr('p.seat','');})->where(function($q){$q->whereNull('p.stage')->whereOr('p.stage','<>','submitted');});
   elseif($queue==='score')$query->where(['a.state'=>'approved','a.ticket_banned'=>0,'p.stage'=>'interview']);
   else $query->where('a.state','pending')->where(function($q){$q->whereNull('p.stage')->whereOr('p.stage','submitted');});
  }
  $applicationId=$this->request->get('application_id/d',0);
  if($applicationId)$query->where('a.id',$applicationId);
  if($examId)$query->where('a.exam_id',$examId);
  if ($keyword !== '') Positions::searchApplications($query, mb_substr($keyword, 0, 80));
  $rows=$query->field('a.*,e.title')->fieldRaw(Positions::APPLICATION_LABEL . ' AS position')->order('a.id desc')->paginate(20,false,['query'=>['exam_id'=>$examId,'keyword'=>$keyword,'queue'=>$queue,'application_id'=>$applicationId]]);
  $items=$rows->items();foreach($items as&$row){$row['progress']=Flow::progress($row);$row['policy']=Flow::policy($row['exam_id']);$row['paid']=Flow::isPaid($row['id'],$row['progress']['fee_cents']);$row['stage_label']=Flow::stageLabel($row,$row['progress']);
   $row['needs_review']=Flow::needsReview($row,$row['progress']);
   $row['can_seat']=in_array($row['state'],['approved','scored'],true) && !$row['ticket_banned'] && !$row['policy']['cancelled'] && !$row['needs_review'];
   $row['next']=$row['needs_review'] ? ['qualified'=>'确认历史初审通过','submitted'=>'退回重新初审'] : Flow::nextStages($row['progress']['stage'],$row['policy']['cancelled']);
   $row['written_label']=Flow::scoreLabel($row['written_score'],Flow::writtenVisible($row,$row['policy']));
   $row['interview_label']=Flow::scoreLabel($row['interview_score'],Flow::scoresVisible($row,$row['policy']));
   $row['materials']=Db::name('recruitexam_attachment')->where(['exam_id'=>$row['exam_id'],'user_id'=>$row['user_id']])->field('id,label,original_name')->select();}unset($row);
  $log=Db::name('recruitexam_audit');if($applicationId)$log->where('application_id',$applicationId);if($examId)$log->where('exam_id',$examId);
  $this->view->assign(['rows'=>$rows,'items'=>$items,'queue'=>$queue,'exams'=>$this->exams(),'examId'=>$examId,'keyword'=>$keyword,'stages'=>Flow::STAGES,'logs'=>$log->order('id desc')->limit(50)->select()]);return $this->view->fetch();
 }
 public function bulletins()
 {
  $examId=$this->request->get('exam_id/d',0);
  $project=$this->dialogProject($examId);
  $tokenName=$project ? '__exam_bulletin_'.$examId : '__token__';
  $filters=['exam_id'=>$examId]+($project ? ['dialog'=>1] : []);
  if ($this->request->isGet() && ($attachmentId = $this->request->get('attachment_id/d', 0))) {
   return BulletinAttachments::download($attachmentId, (string) $this->request->header('range', ''), false, $examId);
  }
  if($this->request->isPost()){
   $this->noticeFormToken($tokenName);
   if ($this->request->post('operation/s','')==='delete') {
    $this->deleteBulletin($examId,$filters);
   }
   $postedExamId=$this->request->post('exam_id/d');
   if ($project && $postedExamId!==$examId) $this->error('通知须属于当前招考项目');
   $examId=$postedExamId;$category=$this->request->post('category/s');$title=trim($this->request->post('title/s',''));$content=$this->request->post('content/s','','trim');$publish=strtotime($this->request->post('publish_at/s'));$expires=$this->request->post('expires_at/s','');$expires=$expires===''?0:strtotime($expires);
   if(!Db::name('recruitexam_exam')->find($examId)||!in_array($category,['notice','change','review','interview','medical','publication'],true)||$title===''||mb_strlen($title)>150||!$publish||($expires&&$expires<=$publish))$this->error('请填写有效公告、内容和发布时段');
   $stored = [];
   try {
    $content=BulletinBody::encode($content,$this->request->post('content_format/s','')==='html');
    $files = $this->request->file('bulletin_files') ?: [];
    $errors = (array) ($_FILES['bulletin_files']['error'] ?? []);
    if (array_diff($errors, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE])) {
     throw new \InvalidArgumentException('附件未完整上传，请检查文件大小后重试');
    }
    Db::transaction(function () use ($examId, $category, $title, $content, $publish, $expires, $files, &$stored) {
     $id = (int) Db::name('recruitexam_bulletin')->insertGetId([
      'exam_id'=>$examId,'category'=>$category,'title'=>$title,'content'=>$content,
      'publish_at'=>$publish,'expires_at'=>$expires,'operator_id'=>$this->auth->id,'created_at'=>time(),
     ]);
     BulletinAttachments::save(is_array($files) ? $files : [$files], $id, (int) $this->auth->id, $stored);
     Flow::audit($examId,null,'admin',$this->auth->id,'bulletin',$category.'：'.$title);
    });
   } catch (\InvalidArgumentException $error) {
    BulletinAttachments::discard($stored);
    $this->error($error->getMessage());
   } catch (\Throwable $error) {
    BulletinAttachments::discard($stored);
    $this->error('通知保存失败，请重试');
   }
   $this->success('通知已保存，按发布时间向考生展示',
    url('recruitexam.workflow/bulletins',$filters+($project ? [] : ['addtabs'=>1])).'#bulletin-history');
  }
  $query=Db::name('recruitexam_bulletin');if($examId)$query->where('exam_id',$examId);
  $rows=$query->order('id desc')->paginate(30,false,['query'=>$filters]);
  $attachments = BulletinAttachments::forBulletins(array_column($rows->items(), 'id'));
  $rows->each(function ($row) use ($attachments) {
   $row['body_html']=BulletinBody::html($row['content']);
   $row['attachments'] = $attachments[$row['id']] ?? [];
   return $row;
  });
  $this->view->assign(['exams'=>$project ? [] : $this->exams(),'examId'=>$examId,'rows'=>$rows,'project'=>$project,
   'tokenName'=>$tokenName,'bulletinFilters'=>$filters]);return $this->view->fetch();
 }
 private function deleteBulletin(int $examId,array $filters)
 {
  $id=$this->request->post('bulletin_id/d',0);
  if ($id<=0 || $this->request->post('confirmation/s','')!=='delete') {
   $this->error('请选择要删除的通知并确认');
  }
  try {
   $keys = Db::transaction(function () use ($id,$examId) {
    $query=Db::name('recruitexam_bulletin')->where('id',$id);
    if ($examId) $query->where('exam_id',$examId);
    $row=$query->lock(true)->find();
    if (!$row) throw new \RuntimeException('该通知不存在或已删除，请刷新发布记录');
    $keys = Db::name(BulletinAttachments::TABLE)->where('bulletin_id', $id)->column('storage_key');
    if ($keys) Db::name(BulletinAttachments::TABLE)->where('bulletin_id', $id)->delete();
    Db::name('recruitexam_bulletin')->where('id',$id)->delete();
    Flow::audit($row['exam_id'],null,'admin',$this->auth->id,'bulletin_delete',
     '#'.$row['id'].' '.$row['title']);
    return $keys;
   });
  } catch (\RuntimeException $error) {
   $this->error($error->getMessage());
  }
  BulletinAttachments::discard($keys);
  $this->success('通知已删除',url('recruitexam.workflow/bulletins',$filters+['addtabs'=>1]).'#bulletin-history');
 }

 public function appeals()
 {
  if($this->request->isPost()){
   $this->token();$id=$this->request->post('id/d');$reply=trim($this->request->post('reply/s',''));
   if(mb_strlen($reply)<2||mb_strlen($reply)>1500)$this->error('请填写2至1500字处理答复');
   $decision=$this->request->post('decision/s','replied');
   if (!in_array($decision,['replied','finance_pending','score_pending','score_closed'],true)) $this->error('无效处理结果');
   Db::transaction(function()use($id,$reply,$decision){
    $row=Db::name('recruitexam_appeal')->where('id',$id)->lock(true)->find();if(!$row || $row['state']!==($decision==='score_closed'?'score_pending':'pending'))$this->error('申请状态已变化，请刷新');
    if($decision==='score_closed'){
     if(!$this->auth->check('recruitexam/workflow/process'))$this->error(__('You have no permission'));
     Flow::audit($row['exam_id'] ?? Db::name('recruitexam_exam_apply')->where('id',$row['application_id'])->value('exam_id'),$row['application_id'],'admin',$this->auth->id,'appeal_history',$row['reply']);
    }
    if (($decision==='finance_pending' && $row['category']!=='refund') || ($decision==='score_pending' && $row['category']!=='score')) $this->error('申请类型与转交事项不符');
    Db::name('recruitexam_appeal')->where('id',$id)->update(['reply'=>$reply,'state'=>$decision,'operator_id'=>$this->auth->id,'updated_at'=>time()]);
    $examId=Db::name('recruitexam_exam_apply')->where('id',$row['application_id'])->value('exam_id');Flow::audit($examId,$row['application_id'],'admin',$this->auth->id,'appeal_reply','回复'.$row['category'].'申请#'.$id);
   });$this->success('答复已发送至考生报名记录；不会自动更改成绩或发起退费');
  }
  $pendingOnly=$this->request->get('pending/d',0);
  $appeals=Db::name('recruitexam_appeal')->alias('r')->join('__RECRUITEXAM_EXAM_APPLY__ a','a.id=r.application_id')->field('r.*,a.candidate_name,a.exam_id');
  if($pendingOnly)$appeals->where(['r.state'=>'finance_pending'])->whereNotIn('r.application_id',function($q){$q->name('recruitexam_fee')->field('application_id')->where('state','refunded');});
  $todoState=$this->request->get('todo_state/s','');
  if (in_array($todoState,['pending','score_pending'],true)) $appeals->where('r.state',$todoState);
  $financeExam=$this->request->get('exam_id/d',0);if($financeExam)$appeals->where('a.exam_id',$financeExam);
  $appeals=$appeals->order('r.id desc')->paginate(30,false,['query'=>['exam_id'=>$financeExam,'pending'=>$pendingOnly,'todo_state'=>$todoState]]);
  $appeals->each(function($row){
   $states=['pending'=>'待答复','replied'=>'已答复','finance_pending'=>'待财务办理','score_pending'=>'待成绩复核','score_closed'=>'成绩已复核'];
   $row['handling']=$states[$row['state']] ?? $row['state'];
   if($row['state']==='finance_pending'){
    $status=Db::name('recruitexam_fee')->where('application_id',$row['application_id'])->value('state');
    if($status==='refunding')$row['handling']='退款处理中';
    if($status==='refunded')$row['handling']='已退款到账';
   }
   $row['tone']=in_array($row['state'],['replied','score_closed'],true) || $row['handling']==='已退款到账' ? 'is-ready' : 'is-pending';
   return $row;
  });
  $this->view->assign('canCloseScores',$this->auth->check('recruitexam/workflow/process'));
  $this->view->assign('rows',$appeals);return $this->view->fetch();
 }
 public function attachment()
 {
  $row=Db::name('recruitexam_attachment')->find($this->request->get('id/d'));if(!$row)$this->error('材料不存在');
  Flow::audit($row['exam_id'],null,'admin',$this->auth->id,'material_download','读取材料#'.$row['id']);
  try{return \addons\recruitexam\library\Materials::download($row);}catch(\RuntimeException$e){$this->error($e->getMessage());}
 }
 public function fees()
 {
  $applicationId = $this->request->get('application_id/d',0);
  $feeStates = [''=>'全部','paid'=>'已缴费','pending'=>'待缴费','refunding'=>'待退款','refunded'=>'已退款'];
  $state = $this->request->get('state/s','');
  if (!array_key_exists($state, $feeStates)) $state = '';
  $filters = ['addtabs'=>1,'application_id'=>$applicationId,'state'=>$state];
  if($this->request->isPost()){
   $this->token();$id=$this->request->post('id/d');$row=Db::name('recruitexam_fee')->find($id);if(!$row)$this->error('订单不存在');
   try{
    if($this->request->post('operation/s')==='query')\addons\recruitexam\library\Fee::query($row['application_id']);
    elseif($this->request->post('operation/s')==='refund'){
     if($this->request->post('confirmation/s')!=='确认原路退款')throw new \InvalidArgumentException('请填写“确认原路退款”，此操作会请求真实原路全额退款');
     \addons\recruitexam\library\Fee::refund($id,$this->request->post('reason/s',''),$this->auth->id);
    }else throw new \InvalidArgumentException('无效操作');
   }catch(\RuntimeException|\InvalidArgumentException$e){$this->error($e->getMessage());}
   $this->success('已处理，请查看实际订单状态。退款受理不等于退款到账',url('recruitexam.workflow/fees',$filters));
  }
  // 财务待办和已发起退款都属于「待退款」。按报名号去重，避免多条申请重复显示同一订单。
  $handedOff = Db::name('recruitexam_appeal')->field('application_id')
   ->where(['category'=>'refund','state'=>'finance_pending'])->group('application_id')->buildSql();
  $query=Db::name('recruitexam_fee')->alias('f')
   ->join('__RECRUITEXAM_EXAM_APPLY__ a','a.id=f.application_id')
   ->join([$handedOff=>'r'],'r.application_id=f.application_id','LEFT')
   ->field('f.id,f.application_id,f.trade_no,f.fee_cents,f.state,a.candidate_name,r.application_id AS refund_pending');
  if ($applicationId) $query->where('f.application_id',$applicationId);
  if ($state === 'refunding') {
   $query->where(function ($status) {
    $status->where('f.state','refunding')->whereOr(function ($pending) {
     $pending->where('f.state','paid')->whereNotNull('r.application_id');
    });
   });
  } elseif ($state !== '') {
   $query->where('f.state',$state);
   if ($state === 'paid') $query->whereNull('r.application_id');
  }
  $fees=$query->order('f.id desc')->paginate(30,false,['query'=>$filters]);
  $fees->each(function($row) use ($feeStates){
   $displayState = $row['state'] === 'paid' && $row['refund_pending'] ? 'refunding' : $row['state'];
   $row['state_label']=$feeStates[$displayState] ?? $displayState;
   $row['status_note']=$row['state'] === 'refunding' ? '退款处理中' : '';
   $row['tone']=in_array($displayState,['paid','refunded'],true) ? 'is-ready' : 'is-pending';
   return $row;
  });
  $this->view->assign(['rows'=>$fees,'feeStates'=>$feeStates,'state'=>$state,'applicationId'=>$applicationId,
   'feeUrl'=>url('recruitexam.workflow/fees',$filters)]);
  return $this->view->fetch();
 }
 public function importscores()
 {
  $examId=$this->request->get('exam_id/d',0);
  $project=$this->dialogProject($examId);
  $tokenName=$project ? '__exam_scores_'.$examId : '__token__';
  $key='recruitexam_score_import_'.$this->auth->id.($project ? '_'.$examId : '');
  $preview=\think\Session::get($key);$message='';
  if($this->request->isPost()){
   $operation=$this->request->post('operation/s');
   $this->noticeFormToken($tokenName,$operation==='template');
   try{
    $postedExamId=$this->request->post('exam_id/d',0);
    if ($project && (in_array($operation,['apply','cancel'],true) ? !$preview || (int)$preview['exam_id']!==$examId : $postedExamId!==$examId)) {
     throw new \InvalidArgumentException('成绩导入须属于当前招考项目');
    }
    if (!$project && $postedExamId) $examId=$postedExamId;
    if($operation==='template'){
     if(!Db::name('recruitexam_exam')->find($examId)) throw new \InvalidArgumentException('请选择有效场次');
     $file=fopen('php://temp','w+');fwrite($file,"\xEF\xBB\xBF"); $columns=\addons\recruitexam\library\ScoreImport::headers(Flow::policy($examId)); fputcsv($file,$columns);
     $query=Db::name('recruitexam_exam_apply')->where('exam_id',$examId)->whereIn('state',['approved','scored'])->where('ticket_banned',0);
     $query->chunk(300,function($rows)use($file,$columns){
      foreach($rows as $row) if(in_array(Flow::progress($row)['stage'],['qualified','review','waitlist','interview'],true)) fputcsv($file,array_pad([$row['id'],\addons\recruitexam\library\ScoreImport::csvName($row['candidate_name'])],count($columns),''));
     });
     rewind($file);$csv=stream_get_contents($file);fclose($file);
     return response($csv,200,['Content-Type'=>'text/csv; charset=utf-8','Content-Disposition'=>'attachment; filename="exam-'.$examId.'-scores.csv"','Cache-Control'=>'no-store']);
    }
    if($operation==='preview'){
     $preview=null;\think\Session::delete($key);
     $preview=\addons\recruitexam\library\ScoreImport::preview($this->request->file('file'),$examId,trim($this->request->post('reason/s','')));\think\Session::set($key,$preview);$message='预览完成，尚未写入成绩';
    }elseif($operation==='cancel'){
     if (!$preview || !hash_equals($preview['nonce'],$this->request->post('nonce/s',''))) throw new \InvalidArgumentException('预览已更新，请刷新后重试');
     $examId=$preview['exam_id'];
     \think\Session::delete($key);
     $preview=null;
     $message='已取消导入';
    }elseif($operation==='apply'){
     if(!$preview||!hash_equals($preview['nonce'],$this->request->post('nonce/s',''))||$this->request->post('confirmation/s')!=='确认导入成绩')throw new \InvalidArgumentException('预览无效或未填写“确认导入成绩”');
     $n=\addons\recruitexam\library\ScoreImport::apply($preview,$this->auth->id);\think\Session::delete($key);$preview=null;$message='已导入'.$n.'条成绩并保存日志，考生端仍按发布时间展示';
    }else throw new \InvalidArgumentException('无效操作');
   }catch(\RuntimeException|\InvalidArgumentException$e){$this->error($e->getMessage());}
  }
  $previewTitle=$preview ? Db::name('recruitexam_exam')->where('id',$preview['exam_id'])->value('title') : '';
  // 仅显示事务内保存的批次审计记录，预览和单人录分均不计入导入历史。
  $history = Db::name('recruitexam_audit')->alias('l')
   ->join('__RECRUITEXAM_EXAM__ e','e.id=l.exam_id','LEFT')
   ->join('__ADMIN__ u','u.id=l.actor_id','LEFT')
   ->where(['l.operation'=>'score_import','l.actor_type'=>'admin'])
   ->field('l.id,l.exam_id,l.actor_id,l.created_at,l.detail,e.title,e.position,u.username');
  $historyFilters = ['addtabs'=>1];
  if ($project) {
   $history->where('l.exam_id',$project['id']);
   $historyFilters += ['exam_id'=>$project['id'],'dialog'=>1];
  }
  $history = $history->order('l.id desc')->paginate(20,false,[
   'var_page'=>'history_page','query'=>$historyFilters,'fragment'=>'score-import-history',
  ]);
  $this->view->assign(['previewTitle'=>$previewTitle,'exams'=>$project ? [] : $this->exams(),'preview'=>$preview,'examId'=>$examId,
   'message'=>$message,'project'=>$project,'tokenName'=>$tokenName,'history'=>$history]);return $this->view->fetch();
 }
 public function export()
 {
  if(!$this->request->isPost())$this->error('导出仅接受后台确认提交');$this->token();$examId=$this->request->post('exam_id/d');
  $exam = Db::name('recruitexam_exam')->find($examId);
  if (!$exam) $this->error('请选择一个公告后导出');
  $rows=Db::name('recruitexam_exam_apply')->where('exam_id',$examId)->order('id')->limit(10001)->select();if(count($rows)>10000)$this->error('超过单次一万条导出限制，请联系运维使用受审计的离线导出');
  $out=fopen('php://temp','w+');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['报名号','姓名','电话','学历','学校','专业','地区','审核状态','笔试成绩','面试成绩','综合成绩','考务阶段','报考岗位']);
  $policy=Flow::policy($examId);foreach($rows as$row){$meta=Flow::progress($row);$line=[$row['id'],$row['candidate_name'],$row['phone'],$row['education'],$row['school'],$row['major'],$row['region'],$row['state'],$row['written_score'],$row['interview_score'],Flow::totalScore($row,$policy),Flow::STAGES[$meta['stage']]??$meta['stage'],$row['position_name'] ?? $exam['position']];foreach($line as&$value){$value=(string)$value;if(preg_match('/^[=+@\-\t\r\n]/',$value))$value="'".$value;}unset($value);fputcsv($out,$line);}
  rewind($out);$body=stream_get_contents($out);fclose($out);Flow::audit($examId,null,'admin',$this->auth->id,'export','导出报名数据'.count($rows).'条');
  return response($body,200,['Content-Type'=>'text/csv; charset=utf-8','Content-Disposition'=>'attachment; filename="exam-'.$examId.'-applications.csv"','Cache-Control'=>'no-store']);
 }
}
