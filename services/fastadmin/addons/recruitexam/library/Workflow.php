<?php
namespace addons\recruitexam\library;
use think\Db;

/** 招考通用流程：只约束工作流，不根据年龄、学历等敏感资料自动决定录用。 */
class Workflow
{
 const DEFAULTS=['project_code'=>'','organization'=>'','quota'=>1,'fee_cents'=>0,'pay_closes'=>0,'correction_closes'=>0,
  'ticket_opens'=>0,'ticket_closes'=>0,'exam_ends_at'=>0,'written_publish_at'=>0,'score_publish_at'=>0,'appeal_closes'=>0,'publication_closes'=>0,
  'written_weight'=>50,'interview_weight'=>50,'written_max'=>100,'interview_max'=>100,
  'contact'=>'','supervision'=>'','materials'=>'','schedule'=>'','cancelled'=>0];
 const STAGES=['submitted'=>'待资格初审','correction'=>'待补正','rejected'=>'初审未通过','qualified'=>'初审通过','waitlist'=>'候补/递补待复审',
  'review'=>'资格复审','interview'=>'面试','medical'=>'体检','inspection'=>'考察','proposed'=>'拟聘公示',
  'hired'=>'已聘用','withdrawn'=>'已撤回','disqualified'=>'已取消资格'];
 const NEXT=['submitted'=>['correction','rejected','qualified'],'correction'=>['rejected'], 'qualified'=>['review','waitlist'],
    'review'=>['interview','rejected','waitlist'],'interview'=>['medical','waitlist'],'waitlist'=>['review'],'medical'=>['inspection'],'inspection'=>['proposed'],'proposed'=>['hired']];
 public static function positionOptions(array $exam)
 {
  $names = array_column(Positions::listing([$exam])[$exam['id']], 'name');
  // 已撤下的岗位仍可能有报名，保留名额以便办理这些考生。
  $historical = Db::name('recruitexam_exam_apply')->where('exam_id',$exam['id'])->distinct(true)->column('position_name');
  $options = [];
  foreach (array_unique(array_merge($names, $historical)) as $name) {
   $name = $name ?: $exam['position'];
   $options[hash('sha256',$name)] = $name;
  }
  return $options;
 }
 private static function hiredCounts(array $exam)
 {
  $counts = [];
  $groups = Db::name('recruitexam_exam_apply')->where(['exam_id'=>$exam['id'],'state'=>'hired'])
      ->field('position_name,COUNT(*) AS hired_count')->group('position_name')->select();
  foreach ($groups as $group) {
   $key = hash('sha256',$group['position_name'] ?: $exam['position']);
   $counts[$key] = ($counts[$key] ?? 0) + (int)$group['hired_count'];
  }
  return $counts;
 }
 public static function needsReview(array $row,array $meta)
 {
  return $row['state']==='approved' && $meta['stage']==='submitted';
 }
 public static function stageLabel(array $row,array $meta)
 {
  return self::needsReview($row,$meta) ? '历史初审结果待核对' : self::STAGES[$meta['stage']];
 }
 public static function nextStages($stage,$cancelled)
 {
  if (in_array($stage,['withdrawn','disqualified','hired'],true)) return [];
  $targets=$cancelled ? [] : (self::NEXT[$stage] ?? []);
  $targets[]='disqualified';
  return array_intersect_key(self::STAGES,array_flip($targets));
 }
 public static function policy($examId)
 {
  $row=Db::name('recruitexam_policy')->find($examId);
  $settings=json_decode($row['settings']??'{}',true)?:[];
  return array_merge(self::DEFAULTS,$settings,['configured'=>(bool)$row && empty($settings['status_only'])]);
 }
 public static function policySnapshot($examId): string
 {
  return hash('sha256',json_encode(self::policy($examId),JSON_UNESCAPED_UNICODE));
 }
 public static function feeCentsFromYuan(string $amount): int
 {
  if (!preg_match('/^([0-9]{1,4})(?:\.([0-9]{1,2}))?$/D',trim($amount),$parts)) {
   throw new \InvalidArgumentException('报名费请输入 0 至 1000 元，最多保留两位小数');
  }
  $cents=(int)$parts[1]*100+(int)str_pad($parts[2]??'',2,'0');
  if ($cents>100000) {
   throw new \InvalidArgumentException('报名费不得超过 1000 元');
  }
  return $cents;
 }
 public const POSITION_REQUIREMENT_DEFAULTS=['ethnicity'=>'','max_age'=>'','gender'=>'','political'=>''];

 public static function positionPoliticalOptions(): array
 {
  return \app\common\library\xilujob\PcResumeIdentity::POLITICAL;
 }

 public static function noticePolicy(array $input, array $positions): array
 {
  $data=array_intersect_key($input,self::DEFAULTS);
  unset($data['cancelled']);
  foreach ($data as $value) {
   if (!is_scalar($value)) throw new \InvalidArgumentException('请检查场次配置格式');
  }
  if (!isset($input['fee_yuan']) || !is_scalar($input['fee_yuan'])) {
   throw new \InvalidArgumentException('请填写报名费');
  }
  $data['fee_cents']=self::feeCentsFromYuan((string)($input['fee_yuan']??''));
  foreach (['pay_closes','correction_closes','ticket_opens','ticket_closes','exam_ends_at','written_publish_at','score_publish_at',
             'appeal_closes','publication_closes'] as $field) {
   if ($field==='exam_ends_at' && !array_key_exists($field,$data)) continue;
   $value=$data[$field]??'';
   $data[$field]=$value==='' ? 0 : Notices::dateTimestamp($value);
   if ($value!=='' && !$data[$field]) throw new \InvalidArgumentException('请检查场次规则与分阶段考务中的日期时间');
  }
  $limits=$input['position_limits']??[];
  if (!is_array($limits) || array_keys($limits)!==array_keys($positions)) {
   throw new \InvalidArgumentException('请为每个岗位填写招聘名额');
  }
  $subjects=$input['position_subjects']??null;
  if ($subjects!==null && (!is_array($subjects) || array_keys($subjects)!==array_keys($positions))) {
   throw new \InvalidArgumentException('岗位与考试科目不匹配，请刷新后重试');
  }
  if (array_key_exists('position_requirements',$input)) {
   $rows=$input['position_requirements'];
   if (!is_array($rows) || array_keys($rows)!==array_keys($positions)) {
    throw new \InvalidArgumentException('岗位与报考条件不匹配，请刷新后重试');
   }
   foreach ($positions as $index=>$name) {
    $data['position_requirements'][hash('sha256',$name)]=self::cleanPositionRequirements($rows[$index]);
   }
  }
  foreach ($positions as $index=>$name) {
   $key=hash('sha256',$name);
   $data['position_quotas'][$key]=$limits[$index];
   if ($subjects===null) continue;
   if (!is_string($subjects[$index]) || mb_strlen($subjects[$index])>1650) {
    throw new \InvalidArgumentException($name.'的考试科目内容过长或格式有误');
   }
   $lines=array_filter(array_map('trim',preg_split('/\R/u',$subjects[$index])),static function($line){ return $line!==''; });
   $names=array_values(array_unique($lines));
   if (count($names)>20 || array_filter($names,static function($subject){return mb_strlen($subject)>80;})) {
    throw new \InvalidArgumentException($name.'最多可设置20门考试科目，每门不超过80字');
   }
   $data['position_subjects'][$key]=$names;
  }
  return $data;
 }

 private static function cleanPositionRequirements($row): array
 {
  if (!is_array($row)) throw new \InvalidArgumentException('岗位报考条件格式有误');
  $result=self::POSITION_REQUIREMENT_DEFAULTS;
  foreach ($result as $field=>$default) {
   $value=$row[$field]??'';
   if (!is_string($value) && !is_int($value)) throw new \InvalidArgumentException('岗位报考条件格式有误');
   $value=trim((string)$value);
   $result[$field]=$value==='不限' ? '' : $value;
  }
  if (mb_strlen($result['ethnicity'])>50) throw new \InvalidArgumentException('民族要求最多填写50字');
  if ($result['max_age']!=='') {
   $age=filter_var($result['max_age'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>120]]);
   if ($age===false) throw new \InvalidArgumentException('年龄上限须填写1至120的整数');
   $result['max_age']=$age;
  }
  if (!in_array($result['gender'],['','男','女'],true)) throw new \InvalidArgumentException('请选择有效的性别要求');
  if ($result['political']!=='' && !in_array($result['political'],self::positionPoliticalOptions(),true)) {
   throw new \InvalidArgumentException('请选择有效的政治面貌');
  }
  return $result;
 }

 public static function saveNoticePolicy(array $exam, array $policy, $operator)
 {
  // 已下架但仍有报名的岗位，保留原名额和已聘人数。
  $old=self::policy($exam['id']);
  foreach (['materials','schedule'] as $field) {
   $policy[$field]=$policy[$field]??$old[$field];
  }
  $counts=self::hiredCounts($exam);
  foreach (array_diff_key(self::positionOptions($exam),$policy['position_quotas']) as $key=>$name) {
   $policy['position_quotas'][$key]=$old['position_quotas'][$key]??($counts[$key]??0);
  }
  self::savePolicy($exam['id'],$policy,$operator);
 }

 public static function validatePolicy(array $data)
 {
  $result=self::DEFAULTS;
  foreach (self::DEFAULTS as $field=>$default) {
   if (is_int($default)) {
    $value=$data[$field]??$default;
    if (filter_var($value,FILTER_VALIDATE_INT)===false || $value<0) throw new \InvalidArgumentException('数值配置须为非负整数：'.$field);
    $result[$field]=(int)$value;
   } else $result[$field]=trim((string)($data[$field]??''));
  }
  if ($result['written_weight']+$result['interview_weight']!==100 || $result['written_max']<1 || $result['interview_max']<1 || $result['written_max']>999 || $result['interview_max']>999) throw new \InvalidArgumentException('笔试与面试权重合计应为100，单科满分在1至999之间');
  if ((!isset($data['position_quotas']) && ($result['quota']<1 || $result['quota']>100000)) || $result['fee_cents']>100000 || $result['cancelled']>1) throw new \InvalidArgumentException('请检查招聘名额、报名费用和项目状态');
  if ($result['fee_cents']>0 && !$result['pay_closes']) throw new \InvalidArgumentException('收费场次必须设置缴费截止时间');
  if (($result['ticket_opens']||$result['ticket_closes']) && $result['ticket_closes']<=$result['ticket_opens']) throw new \InvalidArgumentException('准考证开放结束时间须晚于开始时间');
  foreach (['project_code'=>50,'organization'=>150,'contact'=>200,'supervision'=>200,'materials'=>2000,'schedule'=>4000] as $field=>$max) if (mb_strlen($result[$field])>$max) throw new \InvalidArgumentException('配置内容过长：'.$field);
  if ($result['project_code']!==''&&!preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$result['project_code'])) throw new \InvalidArgumentException('项目代码仅允许字母、数字、下划线和横线');
  return $result;
 }
 public static function audit($examId,$applicationId,$actorType,$actorId,$operation,$detail)
 {
  Db::name('recruitexam_audit')->insert(['exam_id'=>$examId,'application_id'=>$applicationId,'actor_type'=>$actorType,'actor_id'=>$actorId,'operation'=>$operation,'detail'=>mb_substr((string)$detail,0,4000),'created_at'=>time()]);
 }
 public static function savePolicy($examId,array $data,$operator)
 {
  $policy=self::validatePolicy($data);
  Db::transaction(function()use($examId,$policy,$operator,$data){
   $exam = Db::name('recruitexam_exam')->where('id',$examId)->lock(true)->find();
   if (!$exam) throw new \RuntimeException('公告不存在');
   $old=self::policy($examId);
   if (!array_key_exists('exam_ends_at',$data)) $policy['exam_ends_at']=$old['exam_ends_at'];
   if ($policy['exam_ends_at'] && $policy['exam_ends_at'] <= $exam['closes']) throw new \InvalidArgumentException('考试结束时间须晚于报名截止');
   $policy['cancelled']=array_key_exists('cancelled',$data) ? $policy['cancelled'] : $old['cancelled'];
   $subjects=array_replace($old['position_subjects']??[],$data['position_subjects']??[]);
   if ($subjects) $policy['position_subjects']=array_intersect_key($subjects,self::positionOptions($exam));
   // 只保存岗位说明，原有报名审核逻辑仍由既有规则处理。旧表单未传字段时保留原值。
   $requirements=$old['position_requirements']??[];
   foreach ($data['position_requirements']??[] as $key=>$row) {
    $requirements[$key]=self::cleanPositionRequirements($row);
   }
   if ($requirements) $policy['position_requirements']=array_intersect_key($requirements,self::positionOptions($exam));
   if (isset($data['position_quotas'])) {
    $limits = $data['position_quotas'];
    $options = self::positionOptions($exam);
    if (!is_array($limits) || array_diff_key($limits,$options) || array_diff_key($options,$limits))
     throw new \InvalidArgumentException('岗位清单已变化，请重新读取规则');
    $counts = self::hiredCounts($exam);
    foreach ($limits as $key=>$limit) {
     if (filter_var($limit,FILTER_VALIDATE_INT) === false || $limit < 0 || $limit > 100000 || $limit < ($counts[$key] ?? 0))
      throw new \InvalidArgumentException($options[$key].'的名额须为非负整数，并覆盖已聘人数');
     $limits[$key] = (int)$limit;
    }
    $policy['position_quotas'] = $limits;
    $policy['quota'] = array_sum($limits);
   } elseif (isset($old['position_quotas'])) {
    $policy['position_quotas']=$old['position_quotas'];
    $policy['quota']=array_sum($old['position_quotas']);
   }
   if (Db::name('recruitexam_exam_apply')->where('exam_id',$examId)->count() &&
       ($policy['fee_cents']!==$old['fee_cents']||$policy['project_code']!==$old['project_code'])) throw new \RuntimeException('已有报名后不能修改费用或项目代码；请使用新公告并安排原报名处理');
   if(Db::name('recruitexam_exam_apply')->where('exam_id',$examId)->where(function($q){$q->whereNotNull('written_score')->whereNotNull('interview_score','OR');})->count())foreach(['written_weight','interview_weight','written_max','interview_max']as$field)if($policy[$field]!==$old[$field])throw new \RuntimeException('已有成绩后不能修改满分或权重，防止改变已录入结果');
   Db::name('recruitexam_policy')->insert(['exam_id'=>$examId,'settings'=>json_encode($policy,JSON_UNESCAPED_UNICODE),'updated_at'=>time(),'operator_id'=>$operator],true);
   self::audit($examId,null,'admin',$operator,'policy','更新招考规则、日程与发布时段');
  });
 }
 public static function changeSessionStatus(array $selected, bool $cancelled, int $operator): int
 {
  $ids=array_values(array_unique(array_filter(array_map('intval',$selected),static function($id){return $id>0;})));
  if (!$ids || count($ids)>30) throw new \InvalidArgumentException('请勾选本页公告');
  return Db::transaction(function () use ($ids,$cancelled,$operator) {
   $exams=Db::name('recruitexam_exam')->whereIn('id',$ids)->order('id')->lock(true)->select();
   if (count($exams)!==count($ids) || in_array('deleted',array_column($exams,'visibility'),true)) {
    throw new \RuntimeException('所选公告已变动，请刷新列表');
   }
   $count=0;
   foreach ($exams as $exam) {
    $stored=Db::name('recruitexam_policy')->where('exam_id',$exam['id'])->lock(true)->find();
    $settings=json_decode($stored['settings']??'{}',true)?:[];
    if ((bool)($settings['cancelled']??0)===$cancelled) continue;
    if (!$stored) $settings['status_only']=true;
    if (!$cancelled && !empty($settings['status_only'])) {
     Db::name('recruitexam_policy')->where('exam_id',$exam['id'])->delete();
    } else {
     $settings['cancelled']=$cancelled ? 1 : 0;
     Db::name('recruitexam_policy')->insert([
      'exam_id'=>$exam['id'],'settings'=>json_encode($settings,JSON_UNESCAPED_UNICODE),'updated_at'=>time(),'operator_id'=>$operator
     ],true);
    }
    self::audit($exam['id'],null,'admin',$operator,'session_status',$cancelled?'取消场次':'恢复场次');
    $count++;
   }
   return $count;
  });
 }
 public static function progress(array $row)
 {
  $meta=Db::name('recruitexam_progress')->find($row['id']);
  return $meta?:['application_id'=>$row['id'],'stage'=>['pending'=>'submitted','approved'=>'qualified','rejected'=>'rejected','scored'=>'interview','hired'=>'hired'][$row['state']],'review_note'=>'','fee_cents'=>self::policy($row['exam_id'])['fee_cents'],'seat'=>'','ticket_no'=>'QJ'.str_pad((string)$row['id'],10,'0',STR_PAD_LEFT),'updated_at'=>$row['updated_at']??$row['created_at']];
 }
 public static function ensureProgress(array $row)
 {
  if (!Db::name('recruitexam_progress')->find($row['id'])) Db::name('recruitexam_progress')->insert(self::progress($row));
  return self::progress($row);
 }
 public static function isPaid($applicationId,$amount)
 {
  return !$amount || Db::name('recruitexam_fee')->where(['application_id'=>$applicationId,'state'=>'paid','fee_cents'=>$amount])->count()>0;
 }
 public static function ticketAllowed(array $row,array $policy,array $meta,$now=null)
 {
  return self::ticketStatus($row,$policy,$meta,$now)==='可打印';
 }
 public static function ticketStatus(array $row,array $policy,array $meta,$now=null)
 {
  $now=$now??time();
  if ($policy['cancelled']) return '场次已取消';
  if ($row['ticket_banned']) return '已停用';
  if (!in_array($row['state'],['approved','scored','hired'],true) ||
      !in_array($meta['stage'],['qualified','review','waitlist','interview','medical','inspection','proposed','hired'],true)) return '资格待核对';
  if ($policy['ticket_closes'] && $now >= $policy['ticket_closes']) return '打印已截止';
  if (!self::isPaid($row['id'],$meta['fee_cents'])) return '待缴费';
  if ($policy['ticket_opens'] && $now < $policy['ticket_opens']) return '尚未开放';
  return '可打印';
 }
 public static function scoresVisible(array $row,array $policy,$now=null)
 {
  return in_array($row['state'],['scored','hired'],true) && (!$policy['configured'] || ($policy['score_publish_at']>0 && ($now??time())>=$policy['score_publish_at']));
 }
 public static function writtenVisible(array $row,array $policy,$now=null)
 {
  if (!is_numeric($row['written_score'])) return false;
  if (self::scoresVisible($row,$policy,$now)) return true;
  return in_array($row['state'],['approved','scored','hired'],true) && !empty($policy['written_publish_at'])
      && ($now??time()) >= $policy['written_publish_at'];
 }
 public static function scoreLabel($score,$visible)
 {
  return $score===null ? '未录入' : ($visible ? '考生可查' : '待发布');
 }
 public static function totalScore(array $row,array $policy)
 {
  if (($policy['written_weight'] && !is_numeric($row['written_score'])) || ($policy['interview_weight'] && !is_numeric($row['interview_score']))) return null;
  return number_format($row['written_score']/$policy['written_max']*$policy['written_weight'] + $row['interview_score']/$policy['interview_max']*$policy['interview_weight'],2,'.','');
 }
 public static function move($id,$target,$reason,$operator,$extra=[])
 {
  if (!isset(self::STAGES[$target])||trim($reason)===''||mb_strlen($reason)>1000) throw new \InvalidArgumentException('请选择阶段并填写处理原因（最多1000字）');
  return Db::transaction(function()use($id,$target,$reason,$operator,$extra){
   $initial=Db::name('recruitexam_exam_apply')->find($id);if(!$initial)throw new \RuntimeException('报名不存在');
   Db::name('recruitexam_exam')->where('id',$initial['exam_id'])->lock(true)->find();
   $row=Db::name('recruitexam_exam_apply')->where('id',$id)->lock(true)->find();
   $meta=self::ensureProgress($row);$policy=self::policy($row['exam_id']);
   if(self::needsReview($row,$meta) && $target==='submitted'){
    Db::name('recruitexam_exam_apply')->where('id',$id)->update(['state'=>'pending','operator_id'=>$operator,'updated_at'=>time()]);
    Db::name('recruitexam_progress')->where('application_id',$id)->update(['review_note'=>$reason,'updated_at'=>time()]);
    self::audit($row['exam_id'],$id,'admin',$operator,'reconcile','原初审结果不一致，退回重新初审：'.$reason);
    return $target;
   }
   if (self::needsReview($row,$meta) && $target!=='qualified')
    throw new \RuntimeException('请先核对历史初审通过记录并填写依据');
   if($policy['cancelled']&&$target!=='disqualified')throw new \RuntimeException('场次已取消，不能继续推进考务阶段');
   if ($target!=='disqualified'&&!in_array($target,self::NEXT[$meta['stage']]??[],true)) throw new \RuntimeException('当前阶段不允许该操作，禁止跳过复审、体检或考察');
   if (in_array($meta['stage'],['hired','withdrawn','disqualified'],true)) throw new \RuntimeException('已结束的报名不可再次推进');
   if (in_array($target,['review','interview','medical','inspection','proposed','hired'],true)&&!self::isPaid($id,$meta['fee_cents']))throw new \RuntimeException('该收费报名尚未完成缴费');
   if ($target==='medical'&&($row['state']!=='scored'||!self::scoresVisible($row,$policy))) throw new \RuntimeException('请先录入并按配置发布成绩');
   if ($target==='hired') {
    if (!$policy['publication_closes']||time()<$policy['publication_closes'])throw new \RuntimeException('请设置拟聘公示结束时间，并在公示结束后确认聘用');
    $exam = Db::name('recruitexam_exam')->find($row['exam_id']);
    $counts = self::hiredCounts($exam);
    $key = hash('sha256',$row['position_name'] ?: $exam['position']);
    // 未经确认不拆分历史项目的总名额。
    $hasLimits = isset($policy['position_quotas']);
    $used = $hasLimits ? ($counts[$key] ?? 0) : array_sum($counts);
    $capacity = $hasLimits ? ($policy['position_quotas'][$key] ?? 0) : $policy['quota'];
    if($used >= $capacity)throw new \RuntimeException('已达到招聘名额，不能继续确认聘用');
   }
   $update=['operator_id'=>$operator,'updated_at'=>time()];
   if(in_array($target,['rejected','disqualified'],true))$update['state']='rejected';
   elseif($target==='qualified')$update['state']='approved';
   elseif(in_array($target,['proposed','hired'],true)){$update['public_code']=$row['public_code']?:strtoupper(bin2hex(random_bytes(6)));if($target==='hired')$update['state']='hired';}
   Db::name('recruitexam_exam_apply')->where('id',$id)->update($update);
   Db::name('recruitexam_progress')->where('application_id',$id)->update(['stage'=>$target,'review_note'=>$reason,'updated_at'=>time()]);
   self::audit($row['exam_id'],$id,'admin',$operator,'stage',$meta['stage'].' -> '.$target.'：'.$reason);
   return $target;
  });
 }
 public static function saveScores($id,$written,$interview,$reason,$operator)
 {
  if(trim($reason)===''||mb_strlen($reason)>1000)throw new \InvalidArgumentException('录入或更正成绩必须填写依据');
  Db::transaction(function()use($id,$written,$interview,$reason,$operator){
   $examId=Db::name('recruitexam_exam_apply')->where('id',$id)->value('exam_id');
   if (!$examId) throw new \RuntimeException('报名不存在');
   Db::name('recruitexam_exam')->where('id',$examId)->lock(true)->find();
   $row=Db::name('recruitexam_exam_apply')->where('id',$id)->lock(true)->find();if(!$row)throw new \RuntimeException('报名不存在');
   $meta=self::ensureProgress($row);$policy=self::policy($row['exam_id']);
   if($policy['cancelled'])throw new \RuntimeException('场次已取消，不能继续录入成绩');
   $changes = self::scoreChanges($row,$meta,$policy,$written,$interview);
   $updated = array_replace($row,$changes);
   if (self::totalScore($updated,$policy)!==null && $meta['stage']==='interview') $changes['state']='scored';
   Db::name('recruitexam_exam_apply')->where('id',$id)->update($changes+['operator_id'=>$operator,'updated_at'=>time()]);
   $detail=[];
   foreach (['written_score'=>'笔试','interview_score'=>'面试'] as $field=>$label) {
    if (isset($changes[$field])) $detail[]=$label.' '.$row[$field].'→'.$changes[$field];
   }
   self::audit($row['exam_id'],$id,'admin',$operator,'scores',implode('；',$detail).'；依据：'.$reason);
  });
 }
 public static function scoreChanges(array $row,array $meta,array $policy,$written,$interview)
 {
  if ($policy['cancelled'] || $row['ticket_banned'] || !in_array($row['state'],['approved','scored'],true))
   throw new \RuntimeException('当前报名无法录入成绩');
  $changes=[];
  foreach (['written_score'=>[$written,$policy['written_max']],'interview_score'=>[$interview,$policy['interview_max']]] as $field=>[$value,$max]) {
   if ($value===null || $value==='') continue;
   $stages=$field==='written_score' ? ['qualified','review','waitlist','interview'] : ['interview'];
   if (!in_array($meta['stage'],$stages,true)) throw new \RuntimeException('当前阶段不能录入该科成绩');
   if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D',(string)$value) || $value>$max)
    throw new \InvalidArgumentException('成绩须在该科满分范围内，最多两位小数');
   $changes[$field]=$value;
  }
  if (!$changes) throw new \InvalidArgumentException('请至少填写一科成绩');
  return $changes;
 }
}
