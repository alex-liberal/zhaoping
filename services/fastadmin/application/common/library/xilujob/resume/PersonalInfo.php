<?php
namespace app\common\library\xilujob\resume;


use app\common\library\xilujob\ResumeLibrary;
use app\common\model\xilujob\Resume;
use app\common\model\xilujob\ResumePersonalInfo;
use app\common\model\xilujob\WorkExperience;

class PersonalInfo extends BaseModule {

    protected $name = ResumeLibrary::MODULE_PERSONAL_INFO;

    public function onCreateResume(Resume $resume) {
        $personalInfo = new ResumePersonalInfo(['user_id'=>$resume->user_id, 'resume_id'=>$resume->id,'avatar'=>$resume->user->avatar]);
        $ret = $personalInfo->save();
        if(!$ret) {
            throw new ModuleException($personalInfo->getError());
        }
    }

    /** 基本信息页可修改所有资料。旧客户端缺少新字段时保留原值。 */
    public function edit($data) {
        $resumeId = (int) $this->resume->id;
        $owner = (int) $this->resume->user_id;
        \think\Db::name('xilujob_resume')->where(['id'=>$resumeId, 'user_id'=>$owner])->lock(true)->find();
        $record = parent::edit($data);
        $residence = [];
        if (array_key_exists('residence_district_id', $data)) {
            $district = \app\common\library\xilujob\TrainingResidence::fromId((int) $data['residence_district_id']);
            $residence['city'] = \app\common\library\xilujob\TrainingResidence::label($district);
        }
        if (array_key_exists('contact_address', $data)) {
            $street = trim((string) $data['contact_address']);
            if (mb_strlen($street) > 50) throw new ModuleException('详细地址最多50字');
            $residence['address'] = $street;
        }
        if (array_key_exists('contact_idcard', $data)) {
            $card = strtoupper(trim((string) $data['contact_idcard']));
            if ($card !== '' && !preg_match('/^\d{17}[\dX]$/D', $card)) throw new ModuleException('请填写18位身份证号');
            $record->save(['idcard_no' => $card]);
        }
        \app\common\library\xilujob\PcResumeEditor::saveResidence($resumeId, $residence);
        \app\common\library\xilujob\PcResumeIdentity::hydrateSelfView($record, \app\common\model\User::get($owner));
        return $record;
    }

    public function add($data) {
        throw new ModuleException("Module '{$this->name}' does not support add method");
    }

    public function del($id) {
        throw new ModuleException("Module '{$this->name}' does not support del method");
    }

    /**
     * 获取所有字段的key
     */
    protected function keys() {
        return ['avatar','realname','gender','birthdate','education_level_id','work_experience_id','hukou_city','current_state_id','email','mobile','marital'];
    }

    /**
     * 获取验证规则
     * @return array
     */
    protected function getRules() {
        return [
            'realname' => 'length:1,20',
            'gender' => 'in:0,1,2',
            // PC 简历可只填写出生年月，其他入口仍可保存具体日期。
            'birthdate' => function ($value) {
                if ($value === null || $value === '') return true;
                if (preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $value)) {
                    return true;
                }
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                return ($date && $date->format('Y-m-d') === $value) ? true : '出生日期格式不正确';
            },
            'hukou_city' => 'length:1,50',
            'email' => 'email',
            'marital' => 'in:0,1,2',
            'mobile' => 'regex:^1[3456789]\d{9}$',
            'work_experience_id' => function($value, $data) {
                if($value==-1) {
                    return true;
                }
                $value = intval($value);
                if($value<1)
                    return '工作经验选择错误';
                $count = WorkExperience::where('id',$value)->count();
                if($count<1)
                    return '工作经验选择错误';
                return true;
            },
        ];
    }

    /**
     * 获得Model实例
     */
    protected function getModel() {
        return new ResumePersonalInfo();
    }

    /**
     * @return array score: 当前分数， max: 满分
     */
    public function getCompleteScore() {
        $personalInfo = $this->getModel()->where('resume_id', $this->resume->id)->find();
        $total = $complete = 0;
        foreach ($this->keys() as $key) {
            if($key==='idcard_no')
                continue;
            $total++;
            if($personalInfo->$key) {
                $complete++;
            }
        }
        // 整个模块基础分20
        $complete = $complete / $total * 20;
        $total = 20;

        return ['score'=>$complete, 'max'=>$total];
    }

}
