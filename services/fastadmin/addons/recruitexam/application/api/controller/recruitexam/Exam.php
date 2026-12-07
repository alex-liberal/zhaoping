<?php

namespace app\api\controller\recruitexam;

use addons\examwechat\library\ExamApi as Api;
use think\Db;
use addons\recruitexam\library\NoticeAssets;
use addons\recruitexam\library\Notices;
use addons\recruitexam\library\Positions;
use app\common\library\xilujob\SchoolDirectory;

class Exam extends Api
{
    use \addons\recruitexam\library\CandidateActions;
    protected $noNeedLogin = ['public_lists', 'public_detail', 'notice_media'];
    protected $noNeedRight = ['*'];

    /** 登录考生从招考首页提交反馈，当前账号由会话提供。 */
    public function feedback()
    {
        if (!$this->request->isPost()) $this->error('请使用提交按钮发送反馈');
        try {
            \addons\recruitexam\library\AnnouncementFeedback::submit((int)$this->auth->id,
                $this->request->post('content/s','','trim'), $this->request->post('request_key/s',''));
        } catch (\InvalidArgumentException $error) { $this->error($error->getMessage()); }
        $this->success('反馈已提交');
    }

    public function schools()
    {
        if (!$this->request->isGet()) $this->error('请求方式不正确');
        $this->success('', SchoolDirectory::search($this->request->get('keyword/s', '')));
    }

    public function public_lists()
    {
        if (!$this->request->isGet()) $this->error('请求方式不正确');
        return $this->announcementList(false);
    }

    public function lists()
    {
        header('Cache-Control: private, no-store');
        return $this->announcementList(true);
    }

    private function announcementList(bool $includeApplication)
    {
        $query = Db::name('recruitexam_exam')->alias('e')
            ->join('__RECRUITEXAM_POLICY__ p','p.exam_id=e.id','LEFT')
            ->join('__RECRUITEXAM_NOTICE_REGION__ r','r.exam_id=e.id','LEFT')
            ->where('e.visibility','published')
            ->field('e.id,e.title,e.position,e.published_at,e.opens,e.closes,e.cover_url,r.region,p.settings');
        $keyword = $this->request->get('keyword/s', '');
        if (trim($keyword) !== '') {
            // 公开范围和分类在分页之前生效。LOCATE 按字面包含匹配，% 和 _ 也可正常检索。
            $term = mb_substr(trim($keyword),0,80);
            $positionsTable = Db::name('recruitexam_position')->getTable();
            $query->whereRaw("(
                LOCATE(:announcement_term, CONCAT_WS(CHAR(10),e.title,e.notice,e.position,r.region,CONCAT('公告 #',e.id),
                    JSON_UNQUOTE(JSON_EXTRACT(p.settings,'$.organization'))) COLLATE utf8mb4_general_ci)>0
                OR EXISTS (SELECT 1 FROM {$positionsTable} pos WHERE pos.exam_id=e.id AND LOCATE(:position_term,pos.name)>0)
            )",['announcement_term'=>$term,'position_term'=>$term]);
        }
        $filter=$this->request->get('filter/s','all');
        if($filter==='future')$query->where('opens','>',time());
        elseif($filter==='open')$query->where('opens','<=',time())->where('closes','>',time());
        elseif($filter==='closed')$query->where('closes','<=',time());
        if ($filter !== 'all') $query->whereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.settings,'$.cancelled')),'0') NOT IN ('1','true')");
        // 小程序传入 8，其他入口继续使用默认页长。只查询本页公告的岗位和报名状态。
        $pageSize = max(1, min(20, $this->request->get('pagesize/d', 20)));
        $page = $query->order('e.id desc')->paginate($pageSize)->toArray();
        $drafts = $applications = [];
        $examIds = array_column($page['data'], 'id');
        if ($includeApplication && $examIds && $this->auth->id) {
            $userId = (int) $this->auth->id;
            // 只查询当前考生在本页的记录。提交记录优先于草稿，包括补正时保存的草稿。
            $draftIds = Db::name('recruitexam_draft')->where('user_id', $userId)
                ->whereIn('exam_id', $examIds)->column('exam_id');
            $drafts = array_fill_keys($draftIds, true);
            $applications = Db::name('recruitexam_exam_apply')->alias('a')
                ->join('__RECRUITEXAM_PROGRESS__ p', 'p.application_id = a.id', 'LEFT')
                ->where('a.user_id', $userId)->whereIn('a.exam_id', $examIds)
                ->column('a.id,p.stage', 'a.exam_id');
        }
        $positions = Positions::listing($page['data']);
        foreach ($page['data'] as &$row) {
            $row['position_count'] = count($positions[$row['id']]);
            $settings = json_decode($row['settings'] ?? '',true) ?: [];
            unset($row['settings']);
            $policy = $settings + \addons\recruitexam\library\Workflow::DEFAULTS;
            $row['region'] = (string)$row['region'];
            $row['recruit_count'] = isset($settings['quota']) ? (int)$settings['quota'] : null;
            if (isset($settings['position_quotas'])) {
                // 旧岗位可能为历史报名保留名额，只合计本次仍列出的岗位。
                $total = 0;
                foreach ($positions[$row['id']] as $position) {
                    $key = hash('sha256',$position['name']);
                    if (!isset($settings['position_quotas'][$key])) { $total = null; break; }
                    $total += (int)$settings['position_quotas'][$key];
                }
                $row['recruit_count'] = $total;
            }
            $row['cover_url'] = Notices::publicMedia($row['cover_url'], $this->request->domain());
            $row['cancelled'] = $policy['cancelled'];
            $row['fee_cents'] = $policy['fee_cents'];
            if ($includeApplication) {
                $application = $applications[$row['id']] ?? null;
                $row['application'] = $application;
                $row['has_draft'] = !$application && isset($drafts[$row['id']]);
                $row['is_applied'] = $application && !in_array($application['stage'], ['withdrawn', 'disqualified'], true);
            }
        }
        unset($row);
        $this->success('', $page);
    }

    public function portal()
    {
        $rows = Db::name('recruitexam_exam')->where('visibility', 'published')->field('id,title,published_at,cover_url,video_url')->order('id desc')->limit(10)->select();
        foreach ($rows as &$row) {
            foreach (['cover_url', 'video_url'] as $field) {
                $row[$field] = Notices::publicMedia($row[$field], $this->request->domain());
            }
            $row['schedule'] = (string) \addons\recruitexam\library\Workflow::policy($row['id'])['schedule'];
        }
        unset($row);
        $this->success('', $rows);
    }

    public function public_detail()
    {
        if (!$this->request->isGet()) $this->error('请求方式不正确');
        $exam = Db::name('recruitexam_exam')->where('visibility', 'published')->field('id,title,position,notice,notice_html,published_at,opens,closes,instructions,cover_url,video_url')
            ->find($this->request->get('id/d'));
        if (!$exam) $this->error('公告不存在');
        $policy = \addons\recruitexam\library\Workflow::policy($exam['id']);
        $exam['can_apply'] = !$policy['cancelled'] && time() >= $exam['opens'] && time() < $exam['closes'];
        $this->success('', Notices::detail($exam, $this->request->domain()));
    }

    public function detail()
    {
        $id = $this->request->get('id/d');
        $exam = Db::name('recruitexam_exam')->field('id,title,position,notice,notice_html,published_at,opens,closes,instructions,cover_url,video_url,visibility')->find($id);
        $hasApplication = $exam && $exam['visibility'] !== 'published' && Db::name('recruitexam_exam_apply')
            ->where(['exam_id' => $id, 'user_id' => (int) $this->auth->id])->count();
        if (!$exam || ($exam['visibility'] !== 'published' && !$hasApplication)) {
            $this->error('公告不存在');
        }
        $exam['can_apply'] = $exam['visibility'] === 'published' && time() >= $exam['opens'] && time() < $exam['closes'];
        $exam['policy']=\addons\recruitexam\library\Workflow::policy($exam['id']);
        $exam['can_apply']=$exam['can_apply']&&!$exam['policy']['cancelled'];
        $this->success('', Notices::detail($exam, $this->request->domain()));
    }

    public function notice_media()
    {
        return NoticeAssets::serve($this->request->get('id/d'), false, (string) $this->request->header('range', ''));
    }

    public function notice_download()
    {
        return NoticeAssets::serve($this->request->get('id/d'), true, (string) $this->request->header('range', ''));
    }

    public function apply()
    {
        if (!$this->request->isPost()) {
            $this->error('请提交报名表');
        }
        $id = $this->request->post('id/d');
        $name = trim($this->request->post('name/s', ''));
        $exam = Db::name('recruitexam_exam')->find($id);
        $now = time();
        $existing=Db::name('recruitexam_exam_apply')->where(['exam_id'=>$id,'user_id'=>(int)$this->auth->id])->find();
        if ($exam && $exam['visibility'] !== 'published' && !$existing) $this->error('该公告已停止受理新报名');
        $correction=$existing&&\addons\recruitexam\library\Workflow::progress($existing)['stage']==='correction';
        $deadline=$correction?(\addons\recruitexam\library\Workflow::policy($id)['correction_closes']?:($exam['closes']??0)):($exam['closes']??0);
        if (!$exam || $now < $exam['opens'] || $now >= $deadline || $name === '' || mb_strlen($name) > 50) {
            $this->error('请在报名时间内填写有效姓名');
        }
        if ($this->request->post('accepted/d') !== 1) {
            $this->error('请先阅读并确认报名须知');
        }
        $profile = [];
        foreach (['phone'=>20,'education'=>50,'school'=>100,'major'=>100,'region'=>100] as $field=>$length) {
            $value = trim($this->request->post($field.'/s', ''));
            if ($value === '' || mb_strlen($value)>$length) $this->error('请完整填写联系方式、学历、学校、专业和报考地区');
            $profile[$field] = $value;
        }
        if (!preg_match('/^1[3-9]\d{9}$/D',$profile['phone'])) $this->error('请输入有效手机号');
        $profile['accepted_at'] = $now;
        $owner = ['exam_id' => $id, 'user_id' => (int) $this->auth->id];
        try {
            $this->submitApplication($exam, $profile, $name, $now, $this->request->post('position_id/d', 0));
        } catch (\think\exception\PDOException $error) {
            if (Db::name('recruitexam_exam_apply')->where($owner)->find()) {
                $this->error('你已报名该岗位，请在我的报名查看');
            }
            throw $error;
        } catch (\RuntimeException $error) {
            $this->error($error->getMessage());
        }
        $this->success('报名成功');
    }

    public function mine()
    {
        $query = Db::name('recruitexam_exam_apply')->alias('a')
            ->join('__RECRUITEXAM_EXAM__ e', 'a.exam_id=e.id')
            ->where('a.user_id', (int) $this->auth->id)
            ->field('a.id,a.exam_id,a.candidate_name,a.state,a.ticket_banned,a.ticket_reason,a.written_score,a.interview_score,a.public_code,a.phone,a.education,a.school,a.major,a.region,a.accepted_at,a.created_at,e.title,e.written,e.interview')
            ->fieldRaw(Positions::APPLICATION_LABEL . ' AS position');
        $id = $this->request->get('id/d', 0);
        if ($id) {
            $query->where('a.id', $id);
        }
        $page = $query->order('a.id desc')->paginate(20)->toArray();
        foreach ($page['data'] as &$record) {
            $policy=\addons\recruitexam\library\Workflow::policy($record['exam_id'] ?? Db::name('recruitexam_exam_apply')->where('id',$record['id'])->value('exam_id'));
            $source=Db::name('recruitexam_exam_apply')->find($record['id']);
            $record['progress']=\addons\recruitexam\library\Workflow::progress($source);
            $record['review_required']=\addons\recruitexam\library\Workflow::needsReview($source,$record['progress']);
            if ($record['review_required']) $record['state']='pending';
            $record['policy']=$policy;
            $record['ticket_available']=\addons\recruitexam\library\Workflow::ticketAllowed($source,$policy,$record['progress']);
            $record['fee_paid']=\addons\recruitexam\library\Workflow::isPaid($record['id'],$record['progress']['fee_cents']);
            $finalVisible=\addons\recruitexam\library\Workflow::scoresVisible($source,$policy);
            $writtenVisible=\addons\recruitexam\library\Workflow::writtenVisible($source,$policy);
            $record['score_visible']=$finalVisible || $writtenVisible;
            $record['written_score']=$writtenVisible ? $source['written_score'] : null;
            $record['interview_score']=$finalVisible ? $source['interview_score'] : null;
            $record['total_score']=$finalVisible ? \addons\recruitexam\library\Workflow::totalScore($source,$policy) : null;
            if (!$record['ticket_available']) {
                unset($record['written'], $record['interview']);
            }
        }
        unset($record);
        $this->success('', $page);
    }

    public function results()
    {
        $query = Db::name('recruitexam_exam_apply')->alias('a')
            ->join('__RECRUITEXAM_EXAM__ e', 'a.exam_id=e.id')
            ->join('__RECRUITEXAM_PROGRESS__ p','p.application_id=a.id','LEFT')
            ->where(function($q){$q->where('a.state','hired')->whereOr('p.stage','proposed');})->field('a.public_code,e.title,p.stage')
            ->fieldRaw(Positions::APPLICATION_LABEL . ' AS position');
        $id = $this->request->get('id/d', 0);
        if ($id) {
            $query->where('a.exam_id', $id);
        }
        $this->success('', $query->order('a.id desc')->paginate(20));
    }
}
