<?php

namespace app\admin\controller\xilujob;

use app\admin\library\xilujob\MemberDirectory;
use app\admin\model\AdminLog;
use app\admin\model\User;
use app\admin\model\xilujob\XilujobUser;
use app\common\controller\Backend;
use app\common\library\xilujob\MemberFreeze;
use app\admin\model\User AS UserModel;
use app\common\model\xilujob\EnterpriseInfo;
use app\common\model\xilujob\ResumeJobIntention;
use app\common\model\xilujob\ResumePersonalInfo;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use think\Db;
use think\Exception;
use think\exception\PDOException;
use think\Loader;
use think\Validate;

/**
 * 会员管理
 *
 * @icon fa fa-circle-o
 */
class Member extends Backend
{
    protected $noNeedRight = ['exist', 'detail', 'export', 'freeze'];
    /**
     * XilujobUser模型对象
     * @var \app\admin\model\xilujob\Member
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        if ($this->request->action() === 'index') {
            $site = $this->view->config['site'];
            $site['version'] = ($site['version'] ?? '') . '-member-phone-freeze-20261201';
            $this->assignconfig('site', $site);
        }
        $this->model = new \app\admin\model\xilujob\Member;
        $this->view->assign("sourceList", $this->model->getSourceList());
    }

    /**
     * 默认生成的控制器所继承的父类中有index/add/edit/del/multi五个基础方法、destroy/restore/recyclebin三个回收站方法
     * 因此在当前控制器中可不用编写增删改查的代码,除非需要自己控制这部分逻辑
     * 需要将application/admin/library/traits/Backend.php中对应的方法复制到当前控制器,然后进行修改
     */
    /**
     * 查看
     */
    public function index()
    {
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            //如果发送的来源是Selectpage，则转发到Selectpage
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $list = $this->directoryQuery()->where($where)->order($sort, $order)->paginate($limit ?: 20);
            $rows = $list->items();
            $this->fillDirectoryRows($rows);
            $result = ['total' => $list->total(), 'rows' => $rows];

            return json($result);
        }
        return $this->view->fetch();
    }

    public function freeze()
    {
        if (!$this->auth->check('xilujob/member/multi') || !$this->request->isPost()) {
            $this->error(__('You have no permission'));
        }
        $key = 'member_freeze_token';
        $provided = $this->request->post($key . '/s', '');
        $valid = Validate::make()->check([$key => $provided], [$key => 'require|token:' . $key]);
        $data = ['token' => $this->request->token($key)];
        if (!$valid) {
            $this->error('页面校验已更新，请重新操作', '', $data);
        }
        $action = $this->request->post('action/s', '');
        $selected = $this->request->post('ids/a', []);
        foreach ($selected as $id) {
            if (!is_scalar($id) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id)) {
                $this->error('所选会员无效，请重新勾选', '', $data);
            }
        }
        $ids = array_values(array_unique(array_map('intval', $selected)));
        if (!$ids || count($ids) > 100 || !in_array($action, ['freeze', 'unfreeze'], true)) {
            $this->error('请选择 1 至 100 条会员并指定操作', '', $data);
        }
        $query = $this->directoryQuery()->whereIn('member.id', $ids);
        $adminIds = $this->getDataLimitAdminIds();
        if (is_array($adminIds)) {
            $query->where('member.' . $this->dataLimitField, 'in', $adminIds);
        }
        $rows = $query->select();
        if (count($rows) !== count($ids)) {
            $this->error('部分会员已不在列表中，请刷新后重试', '', $data);
        }
        $userIds = array_map(function ($row) { return (int) $row->user_id; }, $rows);
        $freeze = $action === 'freeze';
        try {
            $changed = MemberFreeze::change(array_unique($userIds), $freeze);
        } catch (\Exception $e) {
            \think\Log::error('会员冻结状态更新失败，管理员 ID ' . $this->auth->id);
            $this->error('会员状态更新失败，请重试', '', $data);
        }
        $label = $freeze ? '冻结' : '解冻';
        $message = $changed ? '已' . $label . ' ' . $changed . ' 个账号' : '所选账号没有符合条件的记录';
        $this->success($message, '', $data);
    }

    public function export()
    {
        // 导出只读取会员列表可见的字段，详情权限和回收站记录不参与导出。
        if (!$this->auth->check('xilujob/member/index') || !$this->request->isPost()) {
            $this->error(__('You have no permission'));
        }

        $key = 'member_export_token';
        $provided = $this->request->post($key . '/s', '');
        $valid = Validate::make()->check([$key => $provided], [$key => 'require|token:' . $key]);
        $token = $this->request->token($key);
        if (!$valid) {
            $this->error('页面校验已更新，请重新点击导出', '', ['token' => $token]);
        }

        $selected = $this->request->post('ids/a', []);
        foreach ($selected as $id) {
            if (!is_scalar($id) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id)) {
                $this->error('所选会员无效，请重新勾选', '', ['token' => $token]);
            }
        }
        // 每页最多 100 条。去重后保留页面上选中行的顺序。
        $ids = array_values(array_unique(array_map('intval', $selected)));
        if (!$ids || count($ids) > 100) {
            $this->error('请选择 1 至 100 条会员记录', '', ['token' => $token]);
        }

        $records = $this->directoryQuery()->whereIn('member.id', $ids)->select();
        if (count($records) !== count($ids)) {
            $this->error('部分会员已不在列表中，请刷新后重新勾选', '', ['token' => $token]);
        }
        $this->fillDirectoryRows($records);
        $byId = [];
        foreach ($records as $row) {
            $byId[$row->id] = $row;
        }

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('会员列表');
        $sheet->fromArray(['用户名', '手机号', 'ID', '用户属性', '关联招聘企业', '直属人', '间属人', '注册时间', '用户状态'], null, 'A1');
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        foreach (['A' => 26, 'B' => 18, 'C' => 9, 'D' => 25, 'E' => 16, 'F' => 23, 'G' => 23, 'H' => 23, 'I' => 12] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $statusLabels = ['normal' => __('User.status normal'), 'hidden' => __('User.status hidden'), 'frozen' => '已冻结'];
        foreach ($ids as $index => $id) {
            $row = $byId[$id];
            $summary = $row->summary;
            $channels = [];
            if ($summary['pc']) {
                $channels[] = 'PC';
            }
            if ($summary['wechat']) {
                $channels[] = '微信小程序';
            }
            $line = [
                $summary['name'], $summary['mobile'], $row->id, implode(' / ', $channels) ?: '未记录',
                $summary['enterprise'] ? '是' : '否', $row->xilujobuser->first_nickname ?? '',
                $row->xilujobuser->second_nickname ?? '', $row->createtime ? date('Y-m-d H:i:s', $row->createtime) : '',
                $statusLabels[$row->user->status] ?? $row->user->status,
            ];
            foreach ($line as $column => $value) {
                // 以文本写入手机号和用户填写的内容，保留前导零并避免被 Excel 识别为公式。
                $sheet->setCellValueExplicit(chr(65 + $column) . ($index + 2), (string) $value, DataType::TYPE_STRING);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'member-export-');
        if ($path === false) {
            $this->error('暂时无法生成导出文件，请稍后重试', '', ['token' => $token]);
        }
        try {
            (new Xlsx($book))->save($path);
            $content = file_get_contents($path);
        } catch (\Exception $error) {
            $this->error('暂时无法生成导出文件，请稍后重试', '', ['token' => $token]);
        } finally {
            unlink($path);
            $book->disconnectWorksheets();
        }
        if (!$content) {
            $this->error('导出文件为空，请重新尝试', '', ['token' => $token]);
        }

        AdminLog::setTitle('会员管理 / 导出所选会员');
        AdminLog::setContent('导出 ' . count($ids) . ' 条会员记录');
        $filename = '会员列表-' . date('Ymd-His') . '.xlsx';
        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="members.xlsx"; filename*=UTF-8' . "''" . rawurlencode($filename),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Member-Export-Token' => $token,
        ]);
    }

    private function directoryQuery()
    {
        return $this->model->with(['user' => function ($query) {
            $query->withField(['id', 'username', 'status', 'nickname', 'mobile', 'avatar']);
        }, 'xilujobuser'])->whereIn('xilujobuser.source', [XilujobUser::SOURCE_REGISTER, XilujobUser::SOURCE_BACKEND]);
    }

    private function fillDirectoryRows(array $rows)
    {
        $data = MemberDirectory::lookup(array_map(function ($row) {
            return (int) $row->user_id;
        }, $rows));
        foreach ($rows as $row) {
            if ($row->user) {
                $row->summary = MemberDirectory::summarize($data[$row->user_id], $row->user);
            }
            if ($row->xilujobuser) {
                foreach (['first', 'second'] as $level) {
                    $parentId = $row->xilujobuser->{$level . '_pid'};
                    if ($parentId) {
                        $name = User::where('id', $parentId)->value('nickname');
                        $company = EnterpriseInfo::where('user_id', $parentId)->value('company_name');
                        $row->xilujobuser->{$level . '_nickname'} = $company ? $name . '(' . $company . ')' : $name;
                    }
                }
            }
        }
    }


    public function detail($ids)
    {
        // 此入口沿用会员列表权限，子模块另外检查各自的查看权限。
        if (!$this->auth->check('xilujob/member/index')) {
            $this->error(__('You have no permission'));
        }
        $member = $this->model->get($ids);
        if (!$member || !$member->user || !$member->xilujobuser
            || !in_array((string) $member->xilujobuser->source, [XilujobUser::SOURCE_REGISTER, XilujobUser::SOURCE_BACKEND], true)) {
            $this->error(__('No Results were found'));
        }

        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        $user = $member->user;
        $userId = (int) $member->user_id;
        $source = MemberDirectory::lookup([$userId])[$userId];
        $summary = MemberDirectory::summarize($source, $user);
        $profile = $this->formatPcProfile($source['pc_profile']);

        $canResume = $this->auth->check('xilujob/resume/index');
        $canOpenResume = $canResume;
        $canApply = $this->auth->check('xilujob/job_apply/index');
        $canCompany = $this->auth->check('xilujob/company_profile/index');
        $canOpenCompany = $canCompany;

        $identity = Db::name('xilujob_task_auth')->where('user_id', $userId)->order('id', 'desc')
            ->field('username,idcard,status')->find();
        if (!$identity) {
            $resumeIdentity = Db::name('xilujob_resume_personal_info')->where('user_id', $userId)
                ->whereNull('deletetime')->where('idcard_no', '<>', '')
                ->order('id', 'desc')->field('realname AS username,idcard_no AS idcard')->find();
            if ($resumeIdentity) {
                $identity = $resumeIdentity + ['status' => 'declared'];
            }
        }
        if ($identity && !$this->auth->check('xilujob/task_auth/edit')) {
            $number = $identity['idcard'];
            $identity['idcard'] = $number === '' ? '' : str_repeat('*', max(4, strlen($number) - 4)) . substr($number, -4);
        }

        $companies = [];
        if ($canCompany && $summary['enterprise']) {
            $companies = Db::name('xilujob_company_profile')->alias('p')
                ->join('xilujob_enterprise_info e', 'e.company_id=p.id AND e.user_id=p.user_id', 'LEFT')
                ->join('xilujob_industry_category i', 'i.id=e.industry_category_id', 'LEFT')
                ->where('p.user_id', $userId)->whereNull('p.deletetime')
                ->field('p.id,p.audit_status,e.full_name,e.company_name,i.name AS industry,e.address,e.contact_person,e.contact_phone')
                ->select();
        }

        $resumes = $canResume ? Db::name('xilujob_resume')->where('user_id', $userId)->whereNull('deletetime')
            ->order('id', 'desc')->field('id,complete_percent,updatetime')->select() : [];
        $personal = $resumes ? ResumePersonalInfo::where(['user_id' => $userId, 'resume_id' => $resumes[0]['id']])
            ->order('id', 'desc')->find() : null;
        $pc = $source['pc_profile'];
        $gender = $pc['gender'] ?? '';
        if (!in_array($gender, ['男', '女'], true)) $gender = $personal ? $personal->gender_text : '';
        $age = $this->memberAge($pc['birthdate'] ?? '') ?? $this->memberAge($personal ? $personal->birthdate : '');
        if ($age === null) $age = $this->memberAge($user->getData('birthday'));
        $experience = $personal ? ($personal->work_experience->name ?? '') : '';
        $intentions = $this->jobIntentions($userId, $resumes, $pc, $personal);
        $files = $canResume ? Db::name('xilujob_resume_file')->where('user_id', $userId)
            ->order('id', 'desc')->field('id,resume_id,name,file,file_ext,createtime')->select() : [];
        foreach ($files as &$file) {
            $link = trim($file['file']);
            // 仅开放现有简历附件支持的站内资源路径及 HTTPS 文件地址。
            $file['url'] = preg_match('~^/(?!/)[^\\\\\x00-\x20]+$~D', $link)
                || (filter_var($link, FILTER_VALIDATE_URL) && parse_url($link, PHP_URL_SCHEME) === 'https') ? $link : '';
        }
        unset($file);

        $applications = $canApply ? $this->memberActivity('xilujob_job_apply', $userId, 'apply_page',
            'a.id,a.resume_id,a.status,a.createtime,j.job_name,e.full_name,e.company_name') : null;
        $interviews = $canApply ? $this->memberActivity('xilujob_job_interview', $userId, 'interview_page',
            'a.id,a.status,a.interview_time,a.address,j.job_name,e.full_name,e.company_name') : null;

        $this->assign([
            'member' => $member,
            'user' => $user,
            'summary' => $summary,
            'avatar' => (string) $user->getData('avatar'),
            'profileFields' => $profile,
            'genderText' => $gender,
            'ageText' => $age === null ? '' : $age . ' 岁',
            'experience' => $experience,
            'intentions' => $intentions,
            'identity' => $identity,
            'identityStatus' => ['passed' => '已认证', 'checked' => '待审核', 'failed' => '未通过', 'declared' => '简历自填'],
            'companies' => $companies,
            'companyStatus' => [0 => '未审核', 1 => '已审核', 2 => '待审核', 3 => '未通过'],
            'canOpenCompany' => $canOpenCompany,
            'canResume' => $canResume,
            'canOpenResume' => $canOpenResume,
            'resumes' => $resumes,
            'files' => $files,
            'canApply' => $canApply,
            'applications' => $applications,
            'interviews' => $interviews,
            'applyStatus' => ['已投递', '投递未通过', '已发面试邀请', '已拒绝面试', '已接受面试', '面试未通过', '已录用', '已拒绝录用'],
            'interviewStatus' => ['待确认', '已拒绝', '已接受', '未通过', '已通过'],
        ]);
        return $this->fetch();
    }

    private function memberAge($value): ?int
    {
        $value = trim((string) $value);
        if (!preg_match('/^(\d{4})-(\d{2})(?:-(\d{2}))?$/D', $value, $parts)
            || !checkdate((int) $parts[2], (int) ($parts[3] ?? 1), (int) $parts[1])) {
            return null;
        }
        // PC 只采集出生年月。计算到月份，避免把缺失的日期当作精确生日。
        $date = new \DateTimeImmutable(strlen($value) === 7 ? $value . '-01' : $value);
        $today = new \DateTimeImmutable('today');
        return $date <= $today ? $date->diff($today)->y : null;
    }

    private function jobIntentions(int $userId, array $resumes, array $pc, $personal): array
    {
        $state = $pc['job_status'] ?? '';
        $resumeState = $personal ? ($personal->current_state->name ?? '') : '';
        $arrival = preg_match('/随时到岗|立即到岗/', $state . ' ' . $resumeState, $match) ? $match[0] : '';
        $result = [];
        if ($resumes) {
            $rows = ResumeJobIntention::where('user_id', $userId)->whereIn('resume_id', array_column($resumes, 'id'))
                ->order('id', 'desc')->select();
            foreach ($rows as $entry) {
                $result[] = [
                    'role' => $entry->fav_category->name ?? '',
                    'salary' => $entry->expect_salary->name ?? '',
                    'city' => $entry->fav_city->name ?? '',
                    'arrival' => $arrival,
                ];
            }
        }
        if (!$result && $arrival) {
            $result[] = ['role' => '', 'salary' => '', 'city' => '', 'arrival' => $arrival];
        }
        return $result;
    }

    private function memberActivity($table, int $userId, $page, $fields)
    {
        return Db::name($table)->alias('a')
            ->join('xilujob_job j', 'j.id=a.job_id', 'LEFT')
            ->join('xilujob_enterprise_info e', 'e.company_id=a.company_id', 'LEFT')
            ->where('a.user_id', $userId)->field($fields)->order('a.id', 'desc')
            ->paginate(20, false, ['var_page' => $page, 'query' => $this->request->get()]);
    }

    private function formatPcProfile(array $profile): array
    {
        if (!$profile) {
            return [];
        }
        $profile['education'] = Db::name('xilujob_education_level')->where('id', (int) ($profile['education'] ?? 0))->value('name');
        $fields = [];
        foreach ([
            'job_status' => '求职状态', 'realname' => '姓名', 'gender' => '性别', 'birthdate' => '出生年月',
            'political' => '政治面貌', 'residence' => '现居住地', 'hukou' => '户口所在地',
            'telephone' => '电话号码', 'education' => '最高学历', 'graduation' => '毕业时间', 'school' => '毕业院校',
        ] as $key => $label) {
            $fields[$label] = $profile[$key] ?? '';
        }
        return $fields;
    }

    /**
     * 添加用户
     */
    public function add() {
        if($this->request->isPost()) {
            $userData = $this->request->post("user/a");
            //$userData['city_id'] = $this->siteCity->city_id;
            $groupData = $this->request->post('member/a');
            if($userData['mobile']) {
                $user = User::where('mobile', $userData['mobile'])->find();
            }
            if(!$user && $userData['email']){
                $user = User::where('email', $userData['email'])->find();
            }

            Db::startTrans();
            try {
                $member = XilujobUser::add_user(1, $userData, $groupData,[],$user??[]);
            }catch (Exception $exception){
                Db::rollback();
                $this->error($exception->getMessage());
            }
            Db::commit();
            $this->success();
        }
        return $this->view->fetch();
    }

    /**
     * 编辑
     */
    public function edit($ids = NULL)
    {

        $member = $this->model->get($ids);
        if (!$member) {
            $this->error(__('No Results were found'));
        }
        $user = $member->user;
        if($this->request->isPost()) {
            $userData = $this->request->post("user/a");
            $groupData = $this->request->post('member/a');
            Db::startTrans();
            try {
                $member = XilujobUser::edit_user($user->id, 1, $userData, $groupData);
            }catch (Exception $exception){
                Db::rollback();
                $this->error($exception->getMessage());
            }
            Db::commit();

            $this->success();
        }
//        if($user){
//            $user->mobile = preg_replace('/(\d{3})\d{4}(\d{4})/', '$1****$2', $user->mobile);
//            if(preg_match("/^1[345789]\d{9}$/", $user->username)){
//                $user->username = preg_replace('/(\d{3})\d{4}(\d{4})/', '$1****$2', $user->mobile);
//            }
//
//        }

        $profile = $user ? Db::name('xilujob_pc_profile')->where('user_id', $user->id)->value('details') : null;
        $profile = $profile ? json_decode($profile, true) : [];
        $this->assign('pcProfileFields', $this->formatPcProfile($profile ?: []));
        $this->assign('member', $member);
        $this->assign('user', $user);
        return $this->fetch();

    }



    public function exist() {
        $type = $this->request->param('type','member');
        $mobile = $this->request->post('user.mobile');
        $email = $this->request->post('user.email');
        $username = $this->request->post('user.username');
        if($mobile) {
            $count = UserModel::where('mobile', $mobile);
        }else if($email){
            $count = UserModel::where('email', $email);
        }else if($username){
            $count = UserModel::where('username', $username);
        }else {
            $this->error('参数错误');
        }
        $id = $this->request->post('id');
        if($id) {
            $count->where('id','<>',$id);
        }
        $count = $count->select();
        if($type == 'company' && count($count) > 0){
            $count = \app\admin\model\xilujob\CompanyProfile::where('user_id',$count[0]['id'])->count();
        }else{
            $count = count($count);
        }
        if($count) {
            $this->error('账号已注册');
        }else {
            $this->success('可以使用');
        }
    }


    public function multi($ids = "")
    {
        $ids = $ids ? $ids : $this->request->param("ids");
        if ($ids) {
            $members = $this->directoryQuery()->where('member.id', 'in', $ids)->select();
            $ids = array_map(function ($member) { return (int) $member->user_id; }, $members);
            if ($this->request->has('params')) {
                parse_str($this->request->post("params"), $values);

                $values = array_intersect_key($values, ['status' => true]);
                if (!in_array($values['status'] ?? '', ['normal', 'hidden'], true)) {
                    $this->error('请选择有效的用户状态');
                }
                if ($values || $this->auth->isSuperAdmin()) {
                    $adminIds = $this->getDataLimitAdminIds();
                    if (is_array($adminIds)) {
                        $this->model->where($this->dataLimitField, 'in', $adminIds);
                    }
                    $count = 0;
                    Db::startTrans();
                    try {
                        $list = User::where('id', 'in', $ids)->where('status', '<>', 'frozen')->lock(true)->select();
                        foreach ($list as $index => $item) {
                            $count += $item->allowField(true)->isUpdate(true)->save($values);
                        }
                        Db::commit();
                    } catch (PDOException $e) {
                        Db::rollback();
                        $this->error($e->getMessage());
                    } catch (Exception $e) {
                        Db::rollback();
                        $this->error($e->getMessage());
                    }
                    if ($count) {
                        $this->success();
                    } else {
                        $this->error(__('No rows were updated'));
                    }
                } else {
                    $this->error(__('You have no permission'));
                }
            }
        }
        $this->error(__('Parameter %s can not be empty', 'ids'));
    }

    /**
     * 生成查询所需要的条件,排序方式
     * @param mixed   $searchfields   快速查询的字段
     * @param boolean $relationSearch 是否关联查询
     * @return array
     */
    protected function buildparams($searchfields = null, $relationSearch = null)
    {
        $searchfields = is_null($searchfields) ? $this->searchFields : $searchfields;
        $relationSearch = is_null($relationSearch) ? $this->relationSearch : $relationSearch;
        $search = $this->request->get("search", '');
        $filter = $this->request->get("filter", '');
        $op = $this->request->get("op", '', 'trim');
        $sort = $this->request->get("sort", !empty($this->model) && $this->model->getPk() ? $this->model->getPk() : 'id');
        $order = $this->request->get("order", "DESC");
        $offset = $this->request->get("offset/d", 0);
        $limit = $this->request->get("limit/d", 20);
        //新增自动计算页码
        $page = $limit ? intval($offset / $limit) + 1 : 1;
        if ($this->request->has("page")) {
            $page = $this->request->get("page/d", 1);
        }
        $this->request->get([config('paginate.var_page') => $page]);
        $filter = (array)json_decode($filter, true);
        $op = (array)json_decode($op, true);
        $filter = $filter ? $filter : [];
        $where = [];
        $alias = [];
        $bind = [];
        $name = '';
        $aliasName = '';
        if (!empty($this->model) && $relationSearch) {
            $name = $this->model->getTable();
            $alias[$name] = Loader::parseName(basename(str_replace('\\', '/', get_class($this->model))));
            $aliasName = $alias[$name] . '.';
        }
        $sortArr = explode(',', $sort);
        foreach ($sortArr as $index => & $item) {
            $item = stripos($item, ".") === false ? $aliasName . trim($item) : $item;
        }
        unset($item);
        $sort = implode(',', $sortArr);
        $adminIds = $this->getDataLimitAdminIds();
        if (is_array($adminIds)) {
            $where[] = [$aliasName . $this->dataLimitField, 'in', $adminIds];
        }
        if ($search) {
            $searcharr = is_array($searchfields) ? $searchfields : explode(',', $searchfields);
            foreach ($searcharr as $k => &$v) {
                $v = stripos($v, ".") === false ? $aliasName . $v : $v;
            }
            unset($v);
            $where[] = [implode("|", $searcharr), "LIKE", "%{$search}%"];
        }
        $index = 0;
        foreach ($filter as $k => $v) {
            if (!preg_match('/^[a-zA-Z0-9_\-\.]+$/', $k)) {
                continue;
            }
            $sym = $op[$k] ?? '=';
            if (stripos($k, ".") === false) {
                $k = $aliasName . $k;
            }
            $v = !is_array($v) ? trim($v) : $v;
            $sym = strtoupper($op[$k] ?? $sym);
            //null和空字符串特殊处理
            if (!is_array($v)) {
                if (in_array(strtoupper($v), ['NULL', 'NOT NULL'])) {
                    $sym = strtoupper($v);
                }
                if (in_array($v, ['""', "''"])) {
                    $v = '';
                    $sym = '=';
                }
            }
            if ($k === 'user.mobile' && is_string($v) && preg_match('/^\d{1,11}$/D', $v)) {
                $phoneIds = Db::name('xilujob_member_phone')->whereLike('mobile', '%' . $v . '%')->column('user_id');
                $accountIds = Db::name('user')->whereLike('mobile', '%' . $v . '%')->column('id');
                $where[] = ['member.user_id', 'in', array_unique(array_merge($phoneIds, $accountIds)) ?: [0]];
                continue;
            }
            if($k == 'xilujobuser.first_nickname'){
                $user_ids = User::whereLike("nickname","%$v%")->column('id')?:[0];
                $user_ids = \app\common\model\xilujob\XilujobUser::whereIn('first_pid',$user_ids)->column('user_id')?:[0];
                $where[] = ['member.user_id','in',$user_ids];
                continue;
            }
            if($k == 'xilujobuser.second_nickname'){
                $user_ids2 = User::whereLike("nickname","%$v%")->column('id')?:[0];
                $user_ids2 = XilujobUser::whereIn('second_pid',$user_ids2)->column('user_id')?:[0];
                $where[] = ['member.user_id','in',$user_ids2];
                continue;
            }

            switch ($sym) {
                case '=':
                case '<>':
                    $where[] = [$k, $sym, (string)$v];
                    break;
                case 'LIKE':
                case 'NOT LIKE':
                case 'LIKE %...%':
                case 'NOT LIKE %...%':
                    $where[] = [$k, trim(str_replace('%...%', '', $sym)), "%{$v}%"];
                    break;
                case '>':
                case '>=':
                case '<':
                case '<=':
                    $where[] = [$k, $sym, intval($v)];
                    break;
                case 'FINDIN':
                case 'FINDINSET':
                case 'FIND_IN_SET':
                    $v = is_array($v) ? $v : explode(',', str_replace(' ', ',', $v));
                    $findArr = array_values($v);
                    foreach ($findArr as $idx => $item) {
                        $bindName = "item_" . $index . "_" . $idx;
                        $bind[$bindName] = $item;
                        $where[] = "FIND_IN_SET(:{$bindName}, `" . str_replace('.', '`.`', $k) . "`)";
                    }
                    break;
                case 'IN':
                case 'IN(...)':
                case 'NOT IN':
                case 'NOT IN(...)':
                    $where[] = [$k, str_replace('(...)', '', $sym), is_array($v) ? $v : explode(',', $v)];
                    break;
                case 'BETWEEN':
                case 'NOT BETWEEN':
                    $arr = array_slice(explode(',', $v), 0, 2);
                    if (stripos($v, ',') === false || !array_filter($arr, function ($v) {
                            return $v != '' && $v !== false && $v !== null;
                        })) {
                        continue 2;
                    }
                    //当出现一边为空时改变操作符
                    if ($arr[0] === '') {
                        $sym = $sym == 'BETWEEN' ? '<=' : '>';
                        $arr = $arr[1];
                    } elseif ($arr[1] === '') {
                        $sym = $sym == 'BETWEEN' ? '>=' : '<';
                        $arr = $arr[0];
                    }
                    $where[] = [$k, $sym, $arr];
                    break;
                case 'RANGE':
                case 'NOT RANGE':
                    $v = str_replace(' - ', ',', $v);
                    $arr = array_slice(explode(',', $v), 0, 2);
                    if (stripos($v, ',') === false || !array_filter($arr)) {
                        continue 2;
                    }
                    //当出现一边为空时改变操作符
                    if ($arr[0] === '') {
                        $sym = $sym == 'RANGE' ? '<=' : '>';
                        $arr = $arr[1];
                    } elseif ($arr[1] === '') {
                        $sym = $sym == 'RANGE' ? '>=' : '<';
                        $arr = $arr[0];
                    }
                    $tableArr = explode('.', $k);
                    if (count($tableArr) > 1 && $tableArr[0] != $name && !in_array($tableArr[0], $alias)
                        && !empty($this->model) && $this->relationSearch) {
                        //修复关联模型下时间无法搜索的BUG
                        $relation = Loader::parseName($tableArr[0], 1, false);
                        $alias[$this->model->$relation()->getTable()] = $tableArr[0];
                    }
                    $where[] = [$k, str_replace('RANGE', 'BETWEEN', $sym) . ' TIME', $arr];
                    break;
                case 'NULL':
                case 'IS NULL':
                case 'NOT NULL':
                case 'IS NOT NULL':
                    $where[] = [$k, strtolower(str_replace('IS ', '', $sym))];
                    break;
                default:
                    break;
            }
            $index++;
        }
        if (!empty($this->model)) {
            $this->model->alias($alias);
        }
        $model = $this->model;
        $where = function ($query) use ($where, $alias, $bind, &$model) {
            if (!empty($model)) {
                $model->alias($alias);
                $model->bind($bind);
            }
            foreach ($where as $k => $v) {
                if (is_array($v)) {
                    call_user_func_array([$query, 'where'], $v);
                } else {
                    $query->where($v);
                }
            }
        };
        return [$where, $sort, $order, $offset, $limit, $page, $alias, $bind];
    }

}
