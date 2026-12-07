<?php
namespace addons\recruitexam\library;
use think\Db;

/** 同时供小程序token和招考网页独立会话调用，所有私人记录均按当前账号限定。 */
trait CandidateActions
{
 private function ownedApplication($id)
 {
  $row=Db::name('recruitexam_exam_apply')->where(['id'=>(int)$id,'user_id'=>(int)$this->auth->id])->find();
  if(!$row)throw new \RuntimeException('未找到本人的报名记录');return $row;
 }
 public function draft()
 {
  $owner=['exam_id'=>$this->request->param('id/d'),'user_id'=>(int)$this->auth->id];
  if ($this->request->isPost()) {
   try {
    Db::transaction(function () use ($owner) {
     $exam = Db::name('recruitexam_exam')->where('id', $owner['exam_id'])->lock(true)->find();
     $application = Db::name('recruitexam_exam_apply')->where($owner)->lock(true)->find();
     $stage = $application ? Workflow::progress($application)['stage'] : null;
     if (!$this->canEditApplication($exam, $stage)) throw new \RuntimeException('当前不受理报名或补正');
     $position = $application ? null : Positions::choose($exam, $this->request->post('position_id/d', 0), false);
     $data = ['position_id' => $application['position_id'] ?? $position['id'] ?? 0];
     foreach (['name'=>50,'phone'=>20,'education'=>50,'school'=>100,'major'=>100,'region'=>100] as $field => $max) {
      $data[$field] = mb_substr(trim($this->request->post($field.'/s', '')), 0, $max);
     }
     Db::name('recruitexam_draft')->insert($owner + ['payload'=>json_encode($data, JSON_UNESCAPED_UNICODE), 'updated_at'=>time()], true);
    });
   } catch (\RuntimeException $error) {
    $this->error($error->getMessage());
   }
   $this->success('草稿已保存，尚未提交审核');
  }
  header('Cache-Control: private, no-store');
  $row = Db::name('recruitexam_draft')->where($owner)->find();
  $application = Db::name('recruitexam_exam_apply')->where($owner)->find();
  $exam = Db::name('recruitexam_exam')->find($owner['exam_id']);
  $stage = $application ? Workflow::progress($application)['stage'] : null;
  $data = $row ? json_decode($row['payload'], true) : null;
  if (!$data && $application) {
   $data = ['name' => $application['candidate_name']] + array_intersect_key($application,
       array_flip(['phone','education','school','major','region','position_id']));
  }
  $canEdit = $this->canEditApplication($exam, $stage);
  $history = !$application && $canEdit && $this->request->get('prefill/d', 0) === 1
      ? $this->applicationPrefill($owner) : [];
  $this->success('', [
      'draft' => $data,
      'application' => $application ? [
          'id' => $application['id'], 'stage' => $stage,
          'position_name' => $application['position_name'] ?? $exam['position'],
      ] : null,
      'can_edit' => $canEdit,
  ] + $history);
 }
 private function applicationPrefill(array $owner): array
 {
  // 仅复用本人已提交的报名。旧版已提交记录也可能没有 accepted_at。
  $recent = Db::name('recruitexam_exam_apply')->where('user_id', $owner['user_id'])
      ->where('exam_id', '<>', $owner['exam_id'])->field('candidate_name,phone,education,school,major,region')
      ->order('created_at', 'desc')->order('id', 'desc')->limit(20)->select();
  if (!$recent) return [];

  $latest = $recent[0];
  // 专业和地区仅提供本人历史选项，由考生在新报名中主动选用。
  return [
      'prefill' => ['name' => $latest['candidate_name'], 'phone' => $latest['phone'],
          'education' => $latest['education'], 'school' => $latest['school']],
      'previous_choices' => [
          'major' => array_values(array_unique(array_filter(array_column($recent, 'major'), 'strlen'))),
          'region' => array_values(array_unique(array_filter(array_column($recent, 'region'), 'strlen'))),
      ],
  ];
 }
 private function canEditApplication(?array $exam, ?string $stage): bool
 {
  if (!$exam || ($stage === null ? $exam['visibility'] !== 'published' : $stage !== 'correction')) return false;
  $policy = Workflow::policy($exam['id']);
  $deadline = $stage === 'correction' ? ($policy['correction_closes'] ?: $exam['closes']) : $exam['closes'];
  $now = time();
  return !$policy['cancelled'] && $now >= $exam['opens'] && $now < $deadline;
 }
 private function submitApplication($exam,array $profile,$name,$now,int $positionId)
 {
  return Db::transaction(function()use($exam,$profile,$name,$now,$positionId){
   // 先锁同一考生，再锁场次，防止并发向同一项目的两个岗位同时报名。
   Db::name('user')->where('id',$this->auth->id)->lock(true)->find();
   $current=Db::name('recruitexam_exam')->where('id',$exam['id'])->lock(true)->find();
   $policy=Workflow::policy($exam['id']);if($policy['cancelled'])throw new \RuntimeException('该场次已取消报名');
   if($policy['configured']&&!PersonalProfile::acceptsPhone($this->auth->id,$profile['phone'],(int)$this->auth->login_id))throw new \RuntimeException('请先在个人信息页验证本次报名的联系电话');
   $owner=['exam_id'=>$exam['id'],'user_id'=>(int)$this->auth->id];
   $existing=Db::name('recruitexam_exam_apply')->where($owner)->lock(true)->find();
   if($existing){
    $meta=Workflow::ensureProgress($existing);
    if($meta['stage']!=='correction')throw new \RuntimeException('你已提交该岗位，请查看我的报名；只有退回补正时可修改');
    if (!$this->canEditApplication($current, 'correction')) throw new \RuntimeException('当前不受理补正');
    Db::name('recruitexam_exam_apply')->where('id',$existing['id'])->update($profile+['candidate_name'=>$name,'state'=>'pending','updated_at'=>$now]);
    Db::name('recruitexam_progress')->where('application_id',$existing['id'])->update(['stage'=>'submitted','updated_at'=>$now]);$id=$existing['id'];
   }else{
    if(!$current||$current['visibility']!=='published'||time()<$current['opens']||time()>=$current['closes'])throw new \RuntimeException('该公告已停止受理新报名');
    if($policy['project_code']!==''){
     $others=Db::name('recruitexam_exam_apply')->where('user_id',$owner['user_id'])->where('state','<>','rejected')->select();
     foreach($others as$other){$op=Workflow::policy($other['exam_id']);$meta=Workflow::progress($other);
      if($op['project_code']===$policy['project_code']&&!in_array($meta['stage'],['withdrawn','disqualified'],true))throw new \RuntimeException('同一招考项目仅可报考一个岗位，请先处理原报名');
     }
    }
    // 使用锁定后的岗位清单，避免公告更新时提交到已移除或其他公告的岗位。
    $position = Positions::choose($current, $positionId, true);
    $id = Db::name('recruitexam_exam_apply')->insertGetId($owner + $profile + [
        'candidate_name' => $name, 'created_at' => $now,
        'position_id' => $position['id'] ?: null, 'position_name' => $position['name'],
    ]);
    Workflow::ensureProgress(Db::name('recruitexam_exam_apply')->find($id));
   }
   Workflow::audit($exam['id'],$id,'candidate',$owner['user_id'],'submit','考生确认报名须知并提交资料');
   Db::name('recruitexam_draft')->where($owner)->delete();return $id;
  });
 }
 public function withdraw()
 {
  if(!$this->request->isPost())$this->error('请使用提交操作');
  try{Db::transaction(function(){
   $row=$this->ownedApplication($this->request->post('id/d'));
   $row=Db::name('recruitexam_exam_apply')->where('id',$row['id'])->lock(true)->find();
   $meta=Workflow::ensureProgress($row);$exam=Db::name('recruitexam_exam')->find($row['exam_id']);
   if(time()>=$exam['closes']||!in_array($meta['stage'],['submitted','correction'],true))throw new \RuntimeException('仅报名截止前、初审通过前可撤回');
   if(Db::name('recruitexam_fee')->where('application_id',$row['id'])->count())throw new \RuntimeException('存在缴费订单，请通过退费申请联系招考单位');
   Db::name('recruitexam_progress')->where('application_id',$row['id'])->update(['stage'=>'withdrawn','updated_at'=>time()]);
   Db::name('recruitexam_exam_apply')->where('id',$row['id'])->update(['state'=>'rejected','updated_at'=>time()]);
   Workflow::audit($row['exam_id'],$row['id'],'candidate',$this->auth->id,'withdraw','考生主动撤回');
  });}catch(\RuntimeException$e){$this->error($e->getMessage());}
  $this->success('报名已撤回');
 }
 public function appeal()
 {
  try{$row=$this->ownedApplication($this->request->param('id/d'));}catch(\RuntimeException$e){$this->error($e->getMessage());}
  if($this->request->isPost()){
   $category=$this->request->post('category/s','review');$content=trim($this->request->post('content/s',''));
   if(!in_array($category,['review','score','refund'],true)||mb_strlen($content)<5||mb_strlen($content)>1500)$this->error('请填写5至1500字申请说明');
   try {
    Db::transaction(function()use($row,$category,$content){
     $row=Db::name('recruitexam_exam_apply')->where(['id'=>$row['id'],'user_id'=>$this->auth->id])->lock(true)->find();
     if (!$row) throw new \RuntimeException('报名记录不存在');
     $policy=Workflow::policy($row['exam_id']);
   if($category==='score'&&((!Workflow::scoresVisible($row,$policy)&&!Workflow::writtenVisible($row,$policy))||!$policy['appeal_closes']||time()>=$policy['appeal_closes']))throw new \RuntimeException('当前不在成绩复核受理时段');
   if(Db::name('recruitexam_appeal')->where(['application_id'=>$row['id'],'category'=>$category])->whereIn('state',['pending','score_pending','finance_pending'])->count())throw new \RuntimeException('同类申请正在处理，请勿重复提交');
   Db::name('recruitexam_appeal')->insert(['application_id'=>$row['id'],'user_id'=>$this->auth->id,'category'=>$category,'content'=>$content,'created_at'=>time(),'updated_at'=>time()]);
   Workflow::audit($row['exam_id'],$row['id'],'candidate',$this->auth->id,'appeal',$category.'申请已提交');
    });
   } catch (\RuntimeException $error) { $this->error($error->getMessage()); }
   $this->success('申请已提交，请等待招考单位回复');
  }
  $this->success('',Db::name('recruitexam_appeal')->where(['application_id'=>$row['id'],'user_id'=>$this->auth->id])->order('id desc')->select());
 }
 public function bulletins()
 {
  $query=Db::name('recruitexam_bulletin')->where('publish_at','<=',time())->where(function($q){$q->where('expires_at',0)->whereOr('expires_at','>',time());});
  if($id=$this->request->get('id/d'))$query->where('exam_id',$id);
  if($noticeId=$this->request->get('notice_id/d'))$query->where('id',$noticeId);
  $rows=$query->field('id,exam_id,category,title,content,publish_at')->order('publish_at desc,id desc')->paginate(20);
  $attachments = BulletinAttachments::forBulletins(array_column($rows->items(), 'id'), true, $this->request->domain());
  $rows->each(function ($row) use ($attachments) {
   // 已发布的考生客户端用普通文本组件显示通知，保留段落换行。
   $row['content']=BulletinBody::plainText($row['content']);
   $row['attachments'] = $attachments[$row['id']] ?? [];
   return $row;
  });
  $this->success('',$rows);
 }
 public function bulletin_download()
 {
  if (!$this->request->isGet()) $this->error('请求方式不正确');
  return BulletinAttachments::download($this->request->get('id/d', 0), (string) $this->request->header('range', ''), true);
 }
 public function materials()
 {
  $examId=$this->request->param('id/d');$exam=Db::name('recruitexam_exam')->find($examId);if(!$exam)$this->error('公告不存在');
  if($this->request->isPost()){
   $application=Db::name('recruitexam_exam_apply')->where(['exam_id'=>$examId,'user_id'=>$this->auth->id])->find();
   $policy=Workflow::policy($examId);$deadline=$application&&Workflow::progress($application)['stage']==='correction'?($policy['correction_closes']?:$exam['closes']):$exam['closes'];
   if(time()>=$deadline||$policy['cancelled'])$this->error('材料提交已截止');
   if($application&&!in_array(Workflow::progress($application)['stage'],['correction','submitted'],true))$this->error('资料已锁定，仅补正阶段允许继续上传');
   try{$id=Materials::upload($this->request->file('file'),$examId,$this->auth->id,$this->request->post('label/s','其他证明'));}
   catch(\RuntimeException|\InvalidArgumentException$e){$this->error($e->getMessage());}
   $this->success('材料已提交',['id'=>$id]);
  }
  $this->success('',Db::name('recruitexam_attachment')->where(['exam_id'=>$examId,'user_id'=>$this->auth->id])->field('id,label,mime,bytes,original_name,created_at')->order('id desc')->select());
 }
 public function attachment()
 {
  $row=Db::name('recruitexam_attachment')->where(['id'=>$this->request->get('id/d'),'user_id'=>$this->auth->id])->find();if(!$row)$this->error('未找到本人的材料');
  try{return Materials::download($row, $this->request->get('preview/d', 0) === 1);}catch(\RuntimeException$e){$this->error($e->getMessage());}
 }
 public function pay()
 {
  if(!$this->request->isPost())$this->error('缴费仅接受确认提交');
  try{$result=Fee::start($this->request->post('id/d'),$this->auth->id,$this->request->post('channel/s','native'),$this->auth->login_id,$this->request->post('login_code/s',''));}
  catch(\RuntimeException|\InvalidArgumentException$e){$this->error($e->getMessage());}
  $this->success('',$result);
 }
 public function payment()
 {
  try{$result=Fee::query($this->request->get('id/d'),$this->auth->id);}catch(\RuntimeException|\InvalidArgumentException$e){$this->error($e->getMessage());}
  $this->success('',$result);
 }
 /** 当前账号的招考资料。原 account 接口继续服务已有网页和已发布版本。 */
 public function personal_profile()
 {
    $uid = (int)$this->auth->id;
    header('Cache-Control: private, no-store');
    if ($this->request->isGet()) {
        $this->success('', CandidateProfile::overview($uid, (int)$this->auth->login_id, true));
    }
    if (!$this->request->isPost()) $this->error('请求方式不正确');
    try {
        $operation = $this->request->post('operation/s', '');
        switch ($operation) {
            case 'send_contact':
            case 'save_contact':
                PersonalProfile::contact($uid, $this->request->post('mobile/s',''), $this->request->post('code/s',''), $operation === 'send_contact', (int)$this->auth->login_id);
                break;
            case 'portrait':
                PersonalProfile::portrait($uid, $this->request->file('file'));
                break;
            case 'certificate':
                \app\common\library\xilujob\ResumeCertificate::upload($uid, $this->request->post('name/s','个人证书'), $this->request->file('file'));
                break;
            case 'rename_certificate':
                \app\common\library\xilujob\ResumeCertificate::rename($uid, $this->request->post('id/d',0), $this->request->post('name/s',''));
                break;
            case 'remove_certificate':
                \app\common\library\xilujob\ResumeCertificate::remove($uid, $this->request->post('id/d',0));
                break;
            case 'identity_card':
                $stored = Db::name('xilujob_task_auth')->where('user_id',$uid)->order('id desc')->find();
                if (!$stored || $stored['status'] !== 'passed') throw new \InvalidArgumentException('请先完成实名认证');
                $fields = PersonalProfile::readCard($this->request->file('file'), $stored['username'], $stored['idcard']);
                PersonalProfile::storeCard($uid, $stored['username'], $stored['idcard'], $fields);
                break;
            case 'submit_with_card':
                $name = trim($this->request->post('name/s',''));
                $number = strtoupper(trim($this->request->post('number/s','')));
                $fields = PersonalProfile::readCard($this->request->file('file'), $name, $number);
                Db::transaction(function () use ($uid,$name,$number,$fields) {
                    CandidateProfile::submit($uid, $name, $number);
                    PersonalProfile::storeCard($uid, $name, $number, $fields);
                });
                break;
            default:
                throw new \InvalidArgumentException('无效操作');
        }
    } catch (\InvalidArgumentException | \RuntimeException $e) {
        if ($e instanceof \think\exception\PDOException || $e instanceof \PDOException) $this->error('资料暂未保存，请稍后重试');
        $this->error($e->getMessage());
    }
    $this->success('操作成功');
 }

 /** 只接受会话所属用户的照片索引，图片内容不写入公共缓存。 */
 public function personal_photo()
 {
    if (!$this->request->isGet()) $this->error('请求方式不正确');
    try {
        return PersonalProfile::photo((int)$this->auth->id, $this->request->get('kind/s',''), $this->request->get('key/s',''), $this->request->get('thumb/d',0) === 1);
    } catch (\InvalidArgumentException | \RuntimeException $e) {
        return json(['code'=>404, 'msg'=>'本人照片暂不可用'], 404, ['Cache-Control'=>'private, no-store']);
    }
 }
 public function account()
 {
  if($this->request->isPost()){
   try{if($this->request->post('operation/s')==='send'){Identity::send($this->auth->login_id,$this->request->post('mobile/s',''));$message='验证码已提交发送，请留意短信';}
   elseif($this->request->post('operation/s')==='identity'){CandidateProfile::submit($this->auth->id,trim($this->request->post('name/s','')),strtoupper(trim($this->request->post('number/s',''))));$message='实名认证已提交，等待审核';}
   elseif($this->request->post('operation/s')==='bind'){Identity::bind($this->auth->login_id,$this->request->post('mobile/s',''),$this->request->post('code/s',''));$message='招考手机号已验证，可在其他登录渠道显式绑定同一号码';}
   else throw new \InvalidArgumentException('无效操作');}catch(\RuntimeException|\InvalidArgumentException$e){$this->error($e->getMessage());}$this->success($message);
  }
  header('Cache-Control: private, no-store');
  $this->success('', CandidateProfile::overview((int) $this->auth->id, (int) $this->auth->login_id));
 }
}
