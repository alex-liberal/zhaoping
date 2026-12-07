<?php


namespace app\api\controller\xilujob;

use app\common\controller\xilujob\XilujobApi;
use app\common\library\xilujob\MemberPhone;
use app\common\library\xilujob\PcResumeEditor;
use app\common\library\xilujob\PcResumeIdentity;
use app\common\library\xilujob\ResumeLibrary;
use app\common\library\xilujob\TrainingResidence;
use app\common\model\xilujob\Resume;
use app\common\model\xilujob\ResumePersonalInfo;
use think\Db;
use app\common\model\xilujob\TrainEnroll;
use app\common\model\xilujob\TrainInstitution;
use app\common\model\xilujob\TrainIntention;
use app\common\model\xilujob\TrainJob;

class Train extends XilujobApi
{
    protected $noNeedLogin = ['new_jobs', 'index', 'institution_detail', 'jobs', 'job_detail'];
    protected $restrictedActions = ['intention_profile' => [1], 'add_intention' => [1]];

    /**
     * 最新发布
     */
    public function new_jobs(){
        $lists = TrainJob::with(['institution'=>function($q){
                $q->withField(['id','name']);
            }])
            ->where('train_job.status','1')
            ->order("train_job.updatetime",'desc')
            ->limit(1)
            ->select();
        $this->success('',$lists);
    }

    /**
     * 机构列表
     */
    public function index(){
        $pagesize = $this->request->param('pagesize',10);
        $where = [];
        if($pagesize<10){
            $where['weigh'] = [">", 0];
        }
        if($q = $this->request->param('q')){
            $where['name'] = ["LIKE","%$q%"];
        }
        $lists = TrainInstitution::where("status",'normal')
            ->where($where)
            ->order("weigh",'desc')
            ->paginate($pagesize)
            ->each(function ($row){
                $row->relationCount($row,['job'=>function($q){
                    $q->where("status",'1');
                }]);
            });
        $this->success('',$lists);
    }

    /**
     * 机构详情
     */
    public function institution_detail(){
        $instutionId = $this->request->param('institution_id');
        $row = $instutionId ? TrainInstitution::where("status",'normal')
            ->where('id',$instutionId)
            ->find() : null;
        if(!$row){
            $this->error("机构不存在");
        }
        $row->relationQuery(['district'=>function($q){
            $q->withField(['id','name']);
        }]);
        $row->append(['image_text','images_text']);
        $this->success('',$row);
    }

    /**
     * 机构职位
     */
    public function jobs(){
        $enrollStatus = $this->request->param('status');
        $where['train_job.status'] = '1';
        if($enrollStatus){
            $where['train_job.enroll_status'] = $enrollStatus;
        }
        if($institution_id = $this->request->param('institution_id')){
            $where['institution_id'] = $institution_id;
        }
        //分类
        $categoryId = $this->request->param('category_id',-1);
        if($categoryId>0){
            $where['category_id'] = $categoryId;
        }
        //专业
        $majorId = $this->request->param('major_id',-1);
        if($majorId>0){
            $where['major_id'] = $majorId;
        }
        //城市
        $districtId = $this->request->param('district_id',-1);
        if($districtId>0){
            $where['train_job.district_id'] = $districtId;
        }
        if($q = $this->request->param('q')){
            $where['train_job.name|institution.name'] = ["LIKE","%$q%"];
        }
        //等级
        $levelId = $this->request->param('level_id',-1);
        if($levelId>0){
            $where['level_id'] = $levelId;
        }
        $lists = TrainJob::where($where)
            ->with(['category'=>function($q){
                $q->withField(['id','name']);
            },'institution'=>function($q){
                $q->withField(['id','name']);
            }])
            ->order("train_job.updatetime",'desc')
            ->paginate($this->request->param('pagesize',10))
            ->each(function ($row){
                $row->append(['train_start_text','train_end_text']);
            });
        $this->success('',$lists);
    }

    /**
     * 机构职位详情
     */
    public function job_detail(){
        $jobId = $this->request->param('job_id');
        $row = $jobId ? TrainJob::where("status",'1')
            ->where('id',$jobId)
            ->find() : null;
        if(!$row){
            $this->error("培训职位不存在");
        }
        $row->relationQuery(['category'=>function($q){
            $q->withField(['id','name']);
        },'major'=>function($q){
            $q->withField(['id','name']);
        },'level'=>function($q){
            $q->withField(['id','name']);
        },'institution'=>function($q){
            $q->withField(['id','name']);
        }]);
        $row->append(['train_start_text','train_end_text']);
        header('Cache-Control: private, no-store');
        $row['is_enrolled'] = $this->auth->isLogin() && (bool) TrainEnroll::activeForJob((int) $row->id)
            ->where('user_id', $this->auth->id)->value('id');
        $this->success('',$row);
    }

    /** 两个入口均按登录身份取当前简历，忽略客户端传入的用户和简历编号。 */
    private function personal($resume, bool $lock)
    {
        $owner = ['user_id' => $this->auth->id, 'resume_id' => $resume->id];
        if ($lock) {
            $active = Db::name('xilujob_resume')->where(['id' => $resume->id, 'user_id' => $this->auth->id])
                ->whereNull('deletetime')->lock(true)->find();
            if (!$active) throw new \InvalidArgumentException('简历已更新，请重新进入');
        }
        $personal = ResumePersonalInfo::where($owner)->lock($lock)->find();
        if (!$personal) throw new \InvalidArgumentException('未找到简历基本信息');
        PcResumeIdentity::hydrateSelfView($personal, $this->auth->getUser());
        return $personal;
    }

    private function profileFields(ResumePersonalInfo $personal): array
    {
        return [
            'username' => trim((string) $personal->realname), 'gender' => (int) $personal->gender,
            'mobile' => trim((string) $personal->mobile), 'idcard' => trim((string) $personal->contact_idcard),
            'district_id' => (int) $personal->residence_district_id, 'address' => trim((string) $personal->contact_address),
        ];
    }

    /** 本人的培训表单只需要证件尾号；提交时服务端直接使用简历里的原值。 */
    public function intention_profile()
    {
        header('Cache-Control: private, no-store');
        $resume = Resume::getUserResume($this->auth->id);
        $personal = $this->personal($resume, false);
        $fields = $this->profileFields($personal);
        if ($fields['idcard'] !== '') $fields['idcard'] = '**************' . substr($fields['idcard'], -4);
        $this->success('', ['fields' => $fields, 'district_label' => $fields['district_id'] ? $personal->current_address : '']);
    }

    /** 保存意愿时重新读取已锁定的简历；培训记录和简历补写在一次事务中提交。 */
    public function add_intention()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST 请求', null, 405);
        $post = $this->request->post();
        $resume = Resume::getUserResume($this->auth->id);
        try {
            Db::transaction(function () use ($resume, $post) {
                $personal = $this->personal($resume, true);
                $saved = $this->profileFields($personal);
                $data = array_intersect_key($post, array_flip(['category_id', 'major_id', 'place']));
                foreach ($saved as $field => $value) {
                    $data[$field] = ($value !== '' && $value !== 0) ? $value : ($post[$field] ?? '');
                    if (!is_scalar($data[$field])) throw new \InvalidArgumentException('资料格式有误');
                }
                $validator = new \app\common\validate\xilujob\TrainIntention();
                if (!$validator->check($data)) throw new \InvalidArgumentException($validator->getError());
                if (!MemberPhone::number($data['mobile']) || mb_strlen($data['username']) > 20 || mb_strlen($data['address']) > 50) {
                    throw new \InvalidArgumentException('请核对联系电话、姓名（最多20字）和详细地址（最多50字）');
                }
                if (!$saved['idcard'] && !preg_match('/^\d{17}[\dX]$/iD', (string) $data['idcard'])) {
                    throw new \InvalidArgumentException('请填写18位身份证号');
                }
                $data['idcard'] = strtoupper($data['idcard']);
                $district = TrainingResidence::fromId((int) $data['district_id']);
                $data['city_id'] = $district['city_id'];
                $data['province_id'] = $district['province_id'];
                $data['user_id'] = $this->auth->id;
                $changes = [];
                foreach (['username'=>'realname', 'gender'=>'gender', 'mobile'=>'mobile', 'idcard'=>'idcard_no'] as $key => $column) {
                    if (!$saved[$key]) $changes[$column] = $data[$key];
                }
                if ($changes) {
                    Db::name('xilujob_resume_personal_info')->where(['id'=>$personal->id, 'user_id'=>$this->auth->id])
                        ->update($changes + ['updatetime'=>time()]);
                    ResumeLibrary::getResumeLibrary($resume)->updateResumeCompleteProgress();
                }
                $residence = [];
                if (!$saved['address']) $residence['address'] = $data['address'];
                if (!$saved['district_id']) $residence['city'] = TrainingResidence::label($district);
                PcResumeEditor::saveResidence((int) $resume->id, $residence);
                $intention = TrainIntention::where('user_id', $this->auth->id)->find() ?: new TrainIntention();
                if ($intention->save($data) === false) throw new \RuntimeException('保存培训意愿失败');
            });
        } catch (\InvalidArgumentException $error) {
            $this->error($error->getMessage());
        }
        $this->success('培训意向保存成功');
    }

    /**
     * 职位报名
     */
    public function job_enroll()
    {
        if (!$this->request->isPost()) $this->error('请使用 POST 请求', null, 405);
        if (!$this->auth->isLogin()) $this->error('请先登录', null, 401);

        $userId = (int) $this->auth->id;
        $intentionId = (int) TrainIntention::where('user_id', $userId)->value('id');
        if (!$intentionId) $this->error('请先填写培训意愿', null, -2);

        try {
            $result = TrainEnroll::enroll($userId, $this->request->post('job_id/d', 0), $intentionId);
        } catch (\DomainException $error) {
            $this->error($error->getMessage());
        }
        if ($result['already_enrolled']) $this->error('职位已报名');
        $this->success('报名成功');
    }

    /**
     * 我的培训
     * @throws \think\exception\DbException
     */
    public function my_train(){
        $trainJob = new TrainJob();
        $trainEnroll = new TrainEnroll();
        $status = $this->request->param('status','ing');
        $statusWhere = [
            'ing'=>['train_end'=>[">=",strtotime(date("Y-m-d"))]],
            'finish'=>['train_end'=>["<",strtotime(date("Y-m-d"))]]
        ];
        $where = isset($statusWhere[$status])? $statusWhere[$status] :[];
        $paginator = $trainJob->alias("train_job")
            ->join($trainEnroll->getTable().' enroll','train_job.id=enroll.train_job_id')
            ->where('enroll.user_id', $this->auth->id)
            ->where($where)
            ->order('enroll.createtime','desc')
            ->field('train_job.*, enroll.createtime')
            ->paginate()
            ->each(function ($row){
                $row->relationQuery(['category'=>function($q){
                    $q->withField(['id','name']);
                },'institution'=>function($q){
                    $q->withField(['id','name']);
                }]);
                $row->append(['train_start_text','train_end_text']);
            });
        $this->success('查询成功',$paginator);
    }

}
