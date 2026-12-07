<?php

namespace app\admin\controller\recruitexam;

use addons\recruitexam\library\ApplicationBatch;
use addons\recruitexam\library\AnnouncementFeedback;
use addons\recruitexam\library\NoticeAssets;
use addons\recruitexam\library\NoticeMarkup;
use addons\recruitexam\library\NoticeStatus;
use addons\recruitexam\library\Notices;
use addons\recruitexam\library\Positions;
use app\common\controller\Backend;
use think\Db;
use addons\recruitexam\library\Workflow as Flow;

class Exam extends Backend
{
    public function tickets()
    {
        if ($this->request->isPost()) {
            $this->token();
            $id = $this->request->post('id/d');
            $action = $this->request->post('operation/s');
            $reason = trim($this->request->post('reason/s', ''));
            if (!in_array($action,['ban','restore'],true) || $reason === '' || mb_strlen($reason)>500) $this->error('请填写处理原因，最多 500 字');
            Db::transaction(function () use ($id,$action,$reason) {
                $row = Db::name('recruitexam_exam_apply')->where('id',$id)->lock(true)->find();
                if (!$row || !in_array($row['state'],['approved','scored','hired'],true)) $this->error('考生尚未取得准考证资格');
                $banned = $action === 'ban' ? 1 : 0;
                if ((int)$row['ticket_banned'] === $banned) $this->error('状态已变化，请刷新页面');
                Db::name('recruitexam_exam_apply')->where('id',$id)->update(['ticket_banned'=>$banned,'ticket_reason'=>$reason]);
                Db::name('recruitexam_ticket_log')->insert(['application_id'=>$id,'operator_id'=>$this->auth->id,
                    'operation'=>$action,'reason'=>$reason,'created_at'=>time()]);
            });
            $this->success('准考证状态已更新');
        }
        $keyword = trim($this->request->get('keyword/s',''));
        $status = $this->request->get('status/s','');
        $query = Db::name('recruitexam_exam_apply')->alias('a')->join('__RECRUITEXAM_EXAM__ e','a.exam_id=e.id')
            ->where('a.state','in',['approved','scored','hired']);
        if ($keyword !== '') Positions::searchApplications($query, mb_substr($keyword, 0, 100), true);
        if (in_array($status,['0','1'],true)) $query->where('a.ticket_banned',(int)$status);
        $rows = $query->field('a.*,e.title')->fieldRaw(Positions::APPLICATION_LABEL . ' AS position')->order('a.id desc')->paginate(30,false,['query'=>compact('keyword','status')]);
        $rows->each(function ($row) {
            $progress = Flow::progress($row);
            $row['ticket_no'] = $progress['ticket_no'];
            $row['ticket_status'] = Flow::ticketStatus($row,Flow::policy($row['exam_id']),$progress);
            return $row;
        });
        $this->view->assign(compact('rows','keyword','status'));
        return $this->view->fetch();
    }

    public function applications()
    {
        $canManage = $this->auth->check('recruitexam/workflow/process');
        $states = ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '未通过', 'scored' => '已录入综合成绩', 'hired' => '已录用'];
        $examId = $this->request->param('exam_id/d', 0);
        $state = $this->request->param('state/s', '');
        $state = isset($states[$state]) ? $state : '';
        $visibility = $this->request->param('visibility/s', 'visible');
        $visibility = isset(ApplicationBatch::VISIBILITY[$visibility]) && $canManage ? $visibility : 'visible';
        $context = [];
        foreach (['addtabs', 'dialog'] as $flag) {
            if ($this->request->param($flag . '/d', 0) === 1) {
                $context[$flag] = 1;
            }
        }
        $keyword = mb_substr(trim($this->request->param('keyword/s','')),0,100);
        $filters = ['keyword'=>$keyword, 'exam_id' => $examId, 'state' => $state, 'visibility' => $visibility] + $context;
        if ($this->request->isPost()) {
            if (!$canManage) {
                $this->error(__('You have no permission'));
            }
            $this->token();
            try {
                $count = ApplicationBatch::apply(
                    $this->request->post('ids/a', []),
                    $this->request->post('operation/s', ''),
                    trim($this->request->post('reason/s', '')),
                    (int) $this->auth->id,
                    $examId
                );
            } catch (\RuntimeException | \InvalidArgumentException $error) {
                $this->error($error->getMessage());
            }
            $this->success('已处理 ' . $count . ' 条报名', url('recruitexam.exam/applications', $filters));
        }

        $query = ApplicationBatch::listQuery($examId, $visibility)
            ->join('__RECRUITEXAM_EXAM__ e', 'a.exam_id=e.id');
        if ($keyword !== '') Positions::searchApplications($query,$keyword,true);
        $summaryQuery = clone $query;
        if ($state !== '') {
            $query->where('a.state', $state);
        }
        $rows = $query->field('a.*,e.title,v.reason AS list_reason')->fieldRaw(Positions::APPLICATION_LABEL . ' AS position')
            ->order('a.id', 'desc')->paginate(30, false, ['query' => $filters]);
        $rows->each(function ($row) {
            $meta = Flow::progress($row);
            $policy = Flow::policy($row['exam_id']);
            $row['stage_label'] = Flow::stageLabel($row,$meta);
            $row['written_label'] = Flow::scoreLabel($row['written_score'],Flow::writtenVisible($row,$policy));
            $row['interview_label'] = Flow::scoreLabel($row['interview_score'],Flow::scoresVisible($row,$policy));
            $row['ticket_available'] = Flow::ticketAllowed($row,$policy,$meta);
            return $row;
        });
        $this->view->assign(compact('keyword', 'rows', 'canManage', 'examId', 'state', 'states', 'visibility', 'context', 'filters'));
        $this->view->assign('exams', Db::name('recruitexam_exam')->field('id,title')->order('id', 'desc')->select());
        $this->view->assign('visibilityOptions', ApplicationBatch::VISIBILITY);
        $this->view->assign('summary', $summaryQuery
            ->group('a.state')->column('COUNT(*)', 'a.state'));
        return $this->fetch();
    }

    public function document()
    {
        $row = Db::name('recruitexam_exam_apply')->alias('a')->join('__RECRUITEXAM_EXAM__ e','a.exam_id=e.id')
            ->where('a.id',$this->request->get('id/d'))->field('a.*,e.title,e.written,e.interview')->fieldRaw(Positions::APPLICATION_LABEL . ' AS position')->find();
        if (!$row) $this->error('报名记录不存在');
        $ticket = $this->request->get('type/s') === 'ticket';
        if ($ticket && !in_array($row['state'],['approved','scored','hired'],true)) $this->error('资格审核通过后可生成准考证');
        if ($ticket && $row['ticket_banned']) $this->error('该准考证已封禁，禁止下载和打印');
        if ($ticket && !\addons\recruitexam\library\Workflow::ticketAllowed($row,\addons\recruitexam\library\Workflow::policy($row['exam_id']),\addons\recruitexam\library\Workflow::progress($row))) $this->error('准考证尚未开放、缴费未完成或报考资格已失效');
        $meta=\addons\recruitexam\library\Workflow::progress($row);$row['ticket_no']=$meta['ticket_no'];$row['seat']=$meta['seat'];
        $this->view->assign(compact('row','ticket'));
        return $this->view->fetch();
    }

    public function routes()
    {
        return $this->view->fetch();
    }

    public function index()
    {
        $keyword = mb_substr(trim($this->request->get('keyword/s', '')), 0, 100);
        $visibility = $this->request->get('visibility/s', '');
        $filters = ['keyword' => $keyword, 'visibility' => $visibility, 'addtabs' => 1, 'section' => 'list'];
        $canConfigure = $this->auth->check('recruitexam/workflow/index');
        if ($this->request->isPost()) {
            $action = $this->request->post('action/s', '');
            if ($action === 'preview_html') {
                $this->token();
                try {
                    $html = NoticeMarkup::sanitize($this->request->post('notice_html/s', '', 'trim'));
                } catch (\InvalidArgumentException $error) {
                    $this->error($error->getMessage(), '', ['__token__' => $this->request->token()]);
                }
                $this->success('HTML 已应用', '', ['html' => $html, '__token__' => $this->request->token()]);
            }
            if ($action === 'upload_asset') {
                $this->token();
                try {
                    $asset = NoticeAssets::upload($this->request->file('asset'), $this->request->post('kind/s', ''), (int) $this->auth->id);
                } catch (\RuntimeException | \InvalidArgumentException $error) {
                    $this->error($error->getMessage(), '', ['__token__' => $this->request->token()]);
                }
                $this->success('上传成功', '', ['asset' => $asset, '__token__' => $this->request->token()]);
            }
            if ($action === '' && $this->request->post('state/s', '') !== '') {
                return $this->review();
            }
            $this->token();
            $savedId = 0;
            $publishNow = $action === 'publish' && $this->request->post('publish_now/d',0) === 1;
            try {
                if ($action === 'publish' || $action === 'update') {
                    $id = $action === 'update' ? $this->request->post('exam_id/d', 0) : 0;
                    if ($action === 'update' && !$id) {
                        throw new \InvalidArgumentException('请选择要编辑的公告');
                    }
                    $post = $this->request->post('', [], 'trim');
                    if ($action === 'publish' && !isset($post['notice_html']) && isset($post['notice'])) {
                        $post['notice_html'] = nl2br(htmlspecialchars($post['notice'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                    }
                    $policyInput = $post['policy'] ?? null;
                    if ($policyInput !== null && (!$canConfigure || !is_array($policyInput))) {
                        throw new \RuntimeException('没有修改场次规则的权限，或配置格式有误');
                    }
                    if ($publishNow && $policyInput === null) {
                        throw new \RuntimeException('直接发布前须配置场次规则和岗位名额');
                    }
                    if ($policyInput !== null) {
                        $policyInput['position_limits'] = $this->request->post('position_limits/a',[]);
                        if (array_key_exists('position_subjects',$post)) $policyInput['position_subjects']=$this->request->post('position_subjects/a',[]);
                    }
                    $savedId = Notices::save($post, $id, (int) $this->auth->id, !$id && !$publishNow, $policyInput);
                    $message = $publishNow ? '招考公告已发布'
                        : ($id ? '公告修改已保存' : '草稿已保存，可在公告管理中发布');
                } elseif ($action === 'visibility') {
                    $status = $this->request->post('status/s', '');
                    $ids=$this->request->post('ids/a',[]);
                    if (in_array($status,['session_cancel','session_resume'],true)) {
                        if (!$canConfigure) $this->error(__('You have no permission'));
                        $count=Flow::changeSessionStatus($ids,$status==='session_cancel',(int)$this->auth->id);
                    } else {
                        $count=Notices::changeVisibility($ids,$status,(int)$this->auth->id);
                    }
                    $message = '已处理 ' . $count . ' 条公告';
                } else {
                    throw new \InvalidArgumentException('请选择有效的公告操作');
                }
            } catch (\RuntimeException | \InvalidArgumentException $error) {
                $data = in_array($action,['publish','update'],true) && $this->request->isAjax()
                    ? ['__token__' => $this->request->token()] : '';
                $this->error($error->getMessage(), null, $data);
            }
            $listUrl = url('recruitexam.exam/index', $filters) . '#notice-list';
            if (in_array($action,['publish','update'],true) && $this->request->isAjax()) {
                // Notices::save 的事务已经提交，只有成功响应才让编辑页显示确认弹窗。
                $this->success($message, $listUrl, [
                    'saved_exam_id' => (int) $savedId,
                    'published_now' => $publishNow,
                    'list_url' => $listUrl,
                    '__token__' => $this->request->token(),
                ]);
            }
            $this->success($message, $listUrl);
        }

        $detailId = $this->request->get('detail_id/d', 0);
        if ($detailId) return $this->noticeDetail($detailId);
        $editId = $this->request->get('edit_id/d', 0);
        if (!$editId && $this->request->get('section/s','') === 'list') {
            return $this->noticeList($filters,$canConfigure);
        }
        return $this->noticeEditor($editId,$filters,$canConfigure);
    }

    private function noticeList(array $filters, bool $canConfigure)
    {
        $keyword=$filters['keyword'];
        $visibility=$filters['visibility'];
        $query = Db::name('recruitexam_exam')->field('id,title,position,published_at,opens,closes,visibility');
        if ($keyword !== '') {
            Positions::search($query, $keyword);
        }
        if (isset(Notices::STATUSES[$visibility])) {
            $query->where('visibility', $visibility);
        } else {
            $query->where('visibility', '<>', 'deleted');
        }
        $exams = $query->order('id desc')->paginate(20, false, ['query' => $filters, 'fragment' => 'notice-list']);
        $ids = array_column($exams->items(), 'id');
        $counts = [];
        $publications = [];
        $now = time();
        if ($ids) {
            $rows = Db::name('recruitexam_exam_apply')->alias('a')
                ->join('__RECRUITEXAM_PROGRESS__ p', 'a.id=p.application_id', 'LEFT')
                ->whereIn('a.exam_id', $ids)->field('a.exam_id,a.state,COUNT(*) AS total')
                ->fieldRaw("SUM(CASE WHEN p.stage='proposed' THEN 1 ELSE 0 END) AS nominees")
                ->fieldRaw("SUM(CASE WHEN p.stage IN ('rejected','withdrawn','disqualified','hired')
                    OR (p.stage IS NULL AND a.state IN ('rejected','hired')) THEN 0 ELSE 1 END) AS outstanding")
                ->group('a.exam_id,a.state')->select();
            foreach ($rows as $row) {
                $id = $row['exam_id'];
                $counts[$id] = $counts[$id] ?? ['total' => 0, 'pending' => 0, 'approved' => 0, 'scored' => 0, 'hired' => 0, 'rejected' => 0, 'nominees' => 0, 'outstanding' => 0];
                $counts[$id]['total'] += (int) $row['total'];
                $counts[$id]['nominees'] += (int) $row['nominees'];
                $counts[$id]['outstanding'] += (int) $row['outstanding'];
                $counts[$id][$row['state']] = (int) $row['total'];
            }
            foreach (Db::name('recruitexam_bulletin')->whereIn('exam_id',$ids)->where('category','publication')
                ->field('exam_id,publish_at,expires_at')->select() as $bulletin) {
                $publications[$bulletin['exam_id']][] = $bulletin;
            }
        }
        $exams->each(function ($exam) use ($counts, $publications, $now) {
            $id = $exam['id'];
            $policy = Flow::policy($id);
            $exam['cancelled'] = !empty($policy['cancelled']);
            $exam['recruit_status'] = NoticeStatus::resolve($exam, $policy, $counts[$id] ?? [], $publications[$id] ?? [], $now);
            return $exam;
        });
        $canViewApplications = $this->auth->check('recruitexam/exam/applications');
        $canWriteBulletins = $this->auth->check('recruitexam/workflow/bulletins');
        $canImportScores = $this->auth->check('recruitexam/workflow/importscores');
        $this->view->assign(['statuses'=>Notices::STATUSES]+compact('keyword','visibility','filters','exams','counts',
            'canConfigure','canViewApplications','canWriteBulletins','canImportScores'));
        return $this->fetch('notice_list');
    }

    private function noticeDetail(int $id)
    {
        $exam = Db::name('recruitexam_exam')->find($id);
        if (!$exam) $this->error('该公告不存在');
        $assetId = $this->request->get('asset_id/d',0);
        if ($assetId) {
            $asset = Db::name('recruitexam_notice_asset')->where(['id'=>$assetId,'exam_id'=>$id])
                ->whereIn('slot',['body','document','cover','video'])->find();
            return $asset ? NoticeAssets::stream($asset, $asset['slot']==='document', $this->request->header('range','')) : response('', 404);
        }
        $policy = Flow::policy($id);
        $positions = Positions::listing([$exam])[$id];
        foreach ($positions as &$position) {
            $key = hash('sha256', $position['name']);
            $position['quota'] = $policy['position_quotas'][$key] ?? (count($positions) === 1 ? $policy['quota'] : '—');
            $position['subjects'] = implode('、', $policy['position_subjects'][$key] ?? []);
        }
        unset($position);
        $html = !empty($exam['notice_html'])
            ? $exam['notice_html']
            : nl2br(htmlspecialchars($exam['notice'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $media = $documents = [];
        $cover = '';
        $video = preg_match('~^https://~i', $exam['video_url'] ?? '') ? $exam['video_url'] : '';
        foreach (Notices::assets($id) as $asset) {
            $url = url('recruitexam.exam/index',['detail_id'=>$id,'asset_id'=>$asset['id'],'dialog'=>1]);
            switch ($asset['slot']) {
                case 'body': $media[$asset['id']] = ['kind'=>$asset['kind'],'url'=>$url]; break;
                case 'document': $documents[] = ['name'=>$asset['original_name'],'url'=>$url]; break;
                case 'cover': $cover = $url; break;
                case 'video': $video = $url; break;
            }
        }
        $blocks = [];
        $body = NoticeMarkup::render($html, $media, $blocks);
        $feeYuan = number_format($policy['fee_cents']/100,2,'.','');
        $this->view->assign(compact('exam','policy','positions','body','documents','cover','video','feeYuan'));
        return $this->fetch('notice_detail');
    }

    private function noticeEditor(int $editId, array $filters, bool $canConfigure)
    {
        $edit = $editId ? Db::name('recruitexam_exam')->where('visibility', '<>', 'deleted')->find($editId) : null;
        if ($editId && !$edit) {
            $this->error('该公告已删除或不存在');
        }
        $form = $edit ?: array_fill_keys(['title', 'position', 'written', 'interview', 'instructions', 'opens', 'closes', 'notice', 'cover_url', 'video_url', 'notice_html'], '');
        $form['region'] = $editId ? (string)Db::name('recruitexam_notice_region')->where('exam_id',$editId)->value('region') : '';
        $form['positions'] = $edit ? array_column(Positions::listing([$edit])[$editId], 'name') : [''];
        $policy=Flow::policy($editId);
        $policySnapshot=$editId ? Flow::policySnapshot($editId) : '';
        $feeYuan=number_format($policy['fee_cents']/100,2,'.','');
        $positionLimits=[];
        $positionSubjects=[];
        foreach ($form['positions'] as $position) {
            $positionSubjects[]=implode("\n",$policy['position_subjects'][hash('sha256',$position)]??[]);
            $positionLimits[]=$policy['position_quotas'][hash('sha256',$position)] ??
                (count($form['positions'])===1 && !isset($policy['position_quotas']) ? $policy['quota'] : '');
        }
        $form['id'] = $editId;
        $form['notice_revision'] = $edit['notice_revision'] ?? 0;
        $form['opens'] = Notices::dateValue($form['opens']);
        $form['closes'] = Notices::dateValue($form['closes']);
        $form['notice_html'] = $form['notice_html']
            ? NoticeMarkup::sanitize($form['notice_html'])
            : nl2br(htmlspecialchars($form['notice'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $assets = ['body' => [], 'document' => [], 'cover' => null, 'video' => null];
        foreach (Notices::assets($editId) as $asset) {
            $item = ['id' => $asset['id'], 'kind' => $asset['kind'], 'name' => $asset['original_name']];
            if (in_array($asset['slot'], ['body', 'document'], true)) {
                $assets[$asset['slot']][] = $item;
            } else {
                $assets[$asset['slot']] = $item;
            }
        }
        $assetJson = json_encode($assets, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        $this->view->assign([
            'editorLabel' => '公告及报考条件',
            'editorHtml' => $form['notice_html'],
            'editorPlaceholder' => '填写报考资格、材料要求和注意事项',
        ]);
        $this->view->assign(compact('form','editId','filters','assetJson','canConfigure','policy','feeYuan','policySnapshot','positionLimits','positionSubjects'));
        return $this->fetch('index');
    }

    /** 复用工作台访问权限，只有有办理权限的管理员可以确认已读。查询不消费表单令牌。 */
    private function feedbackMessages(string $mode)
    {
        if (!$this->auth->check('recruitexam/exam/review')) $this->error(__('You have no permission'));
        header('Cache-Control: private, no-store');
        if ($this->request->isGet() && $mode==='count') return json(['unread'=>AnnouncementFeedback::unread()]);
        if ($this->request->isGet() && $mode==='list') {
            return json(AnnouncementFeedback::listing($this->request->get('unread/d',0)===1,$this->request->get('before/d',0)));
        }
        if (!$this->request->isPost() || $mode!=='read') $this->error('无效的反馈操作');
        if (!$this->auth->check('recruitexam/workflow/process')) $this->error(__('You have no permission'));
        $token = (string)\think\Session::get('exam_feedback_csrf');
        if ($token==='' || !hash_equals($token,$this->request->post('csrf/s',''))) $this->error('页面已过期，请刷新重试');
        try { AnnouncementFeedback::markRead($this->request->post('id/d',0),(int)$this->auth->id); }
        catch (\InvalidArgumentException $error) { $this->error($error->getMessage()); }
        return json(['unread'=>AnnouncementFeedback::unread()]);
    }

    public function review()
    {
        $mode = $this->request->get('feedback/s','');
        if ($mode !== '') return $this->feedbackMessages($mode);
        $examId = $this->request->get('exam_id/d',0);
        $state = $this->request->get('state/s','');
        $keyword = mb_substr(trim($this->request->get('keyword/s','')),0,150);
        $canManage = $this->auth->check('recruitexam/workflow/process');
        $queue = $this->request->get('queue/s','');
        $canFinance=$this->auth->check('recruitexam/workflow/appeals');
        $queues = [
            'submitted'=>function($q){ $q->where('a.state','pending')->where(function($q){$q->whereNull('p.stage')->whereOr('p.stage','submitted');}); },
            'correction'=>function($q){ $q->where('p.stage','correction'); },
            'conflict'=>function($q){ $q->where(['a.state'=>'approved','p.stage'=>'submitted']); },
            'unseated'=>function($q){ $q->whereIn('a.state',['approved','scored'])->where('a.ticket_banned',0)->where(function($q){$q->whereNull('p.seat')->whereOr('p.seat','');})->where(function($q){$q->whereNull('p.stage')->whereOr('p.stage','<>','submitted');}); },
            'score'=>function($q){ $q->where(['a.state'=>'approved','a.ticket_banned'=>0,'p.stage'=>'interview']); },
        ];
        if ($canFinance) {
            $queues['refund']=function($q){
                $q->whereIn('a.id',function($requests){
                    $requests->name('recruitexam_appeal')->field('application_id')->where('state','finance_pending')
                        ->whereNotIn('application_id',function($fees){$fees->name('recruitexam_fee')->field('application_id')->where('state','refunded');});
                });
            };
        }
        if (!isset($queues[$queue])) $queue='';
        $filterQuery = compact('state','queue')+['exam_id'=>$examId,'addtabs'=>1];
        $pageQuery = $filterQuery+compact('keyword');
        if ($this->request->isPost()) {
            if (!$canManage) $this->error(__('You have no permission'));
            $this->token();
            try {
                $count = ApplicationBatch::review(
                    $this->request->post('ids/a',[]),
                    $this->request->post('operation/s',''),
                    trim($this->request->post('reason/s','')),
                    (int)$this->auth->id,
                    $examId
                );
            } catch (\RuntimeException | \InvalidArgumentException $error) {
                $this->error($error->getMessage());
            }
            $this->success('已批量办理 '.$count.' 条报名',url('recruitexam.exam/review',$pageQuery));
        }
        $applications = Db::name('recruitexam_exam_apply')->alias('a')
            ->join('__RECRUITEXAM_EXAM__ e','a.exam_id=e.id')
            ->field('a.*,e.title')->fieldRaw(Positions::APPLICATION_LABEL . ' AS position');
        if ($examId) $applications->where('a.exam_id',$examId);
        $applications->join('__RECRUITEXAM_PROGRESS__ p','p.application_id=a.id','LEFT');
        $counts=[];
        foreach ($queues as $key=>$applyFilter) {
            $countQuery=clone $applications;
            $applyFilter($countQuery);
            $counts[$key]=$countQuery->field('')->count();
        }
        if ($queue!=='') $queues[$queue]($applications);
        if (in_array($state,['pending','approved','rejected','scored','hired'],true)) $applications->where('a.state',$state);
        if ($keyword !== '') {
            $applications->where(function ($filter) use ($keyword) {
                $filter->where('a.candidate_name|a.position_name','=',$keyword)
                    ->whereOr(function ($legacy) use ($keyword) {
                        $legacy->whereNull('a.position_name')->where('e.position','=',$keyword);
                    });
                if (ctype_digit($keyword) && (int)$keyword > 0 && (int)$keyword <= 4294967295) {
                    $filter->whereOr('a.id',(int)$keyword);
                }
            });
        }
        $applications=$applications->order('a.id desc')->paginate(30,false,['query'=>$pageQuery]);
        $applications->each(function($row) use ($canManage) {
            $progress=Flow::progress($row);
            $row['stage_label']=Flow::stageLabel($row,$progress);
            $row['batch_actions']='';
            if ($canManage && !Db::name('recruitexam_application_list_state')->where('application_id',$row['id'])->count()) {
                $row['batch_actions']=implode(',',ApplicationBatch::reviewActions($row,$progress,Flow::policy($row['exam_id'])));
            }
            return $row;
        });
        $exams=Db::name('recruitexam_exam')->field('id,title,closes')->order('id desc')->select();
        $deadline='';
        if($examId){
            $exam=Db::name('recruitexam_exam')->find($examId);
            if($exam){
                $policy=Flow::policy($examId);
                $upcoming=[];
                foreach(['closes'=>'报名截止','pay_closes'=>'缴费截止','correction_closes'=>'补正截止','ticket_opens'=>'开放打印','ticket_closes'=>'打印截止','written_publish_at'=>'笔试成绩发布','score_publish_at'=>'综合成绩发布','appeal_closes'=>'复核截止','publication_closes'=>'公示截止'] as $key=>$label){
                    $time=$key==='closes'?$exam['closes']:$policy[$key];
                    if($time>time())$upcoming[$label]=$time;
                }
                asort($upcoming);
                if($upcoming)$deadline=key($upcoming).' · '.date('Y-m-d H:i',current($upcoming));
            }
        }
        $feedbackCsrf = \think\Session::get('exam_feedback_csrf');
        if (!$feedbackCsrf) {
            $feedbackCsrf = bin2hex(random_bytes(24));
            \think\Session::set('exam_feedback_csrf',$feedbackCsrf);
        }
        $feedbackUnread = AnnouncementFeedback::unread();
        $this->view->assign(compact('feedbackCsrf','feedbackUnread','queue','counts','canFinance','deadline'));
        $this->view->assign(compact('examId','exams','state','applications'));
        $this->view->assign(['canManage'=>$canManage,'batchActions'=>ApplicationBatch::REVIEW_ACTIONS,
            'reasonActions'=>ApplicationBatch::REVIEW_REASON_REQUIRED]+compact('keyword','pageQuery','filterQuery'));
        return $this->view->fetch('review');
    }
}
