<?php
namespace app\common\library\xilujob;

use app\common\model\User;
use app\common\model\xilujob\ResumePersonalInfo;
use DateTimeImmutable;
use think\Db;

/** PC 简历缺项回显招聘资料。用户已经单独编辑的简历字段由编辑器优先使用。 */
final class PcResumeIdentity
{
    public const POLITICAL = ['群众', '共青团员', '中共党员', '中共预备党员', '民主党派', '其他', '不便透露'];

    public const PC_JOB_STATES = [
        '离职，随时到岗', '在职，考虑机会', '在校，寻找实习', '应届，正在求职', '暂不求职',
    ];

    private const MINI_STATE_ALIASES = [
        '离职，随时到岗' => '离职，正在找工作',
        '在职，考虑机会' => '在职，看看新机会',
    ];

    /** 只使用已绑定到当前系统用户的微信小程序资料。 */
    public static function recruitmentProfile(int $userId): array
    {
        $raw = Db::name('xilujob_pc_profile')->where('user_id', $userId)->value('details');
        $profile = json_decode((string) $raw, true) ?: [];
        $linked = (bool) Db::name('xilujob_third')->where('user_id', $userId)
            ->where('platform', 'wxmini')->where('openid', '<>', '')->value('id');
        if (!$linked) return ['linked' => false, 'profile' => $profile, 'complete' => (bool) $profile];

        $memberId = Db::name('xilujob_member')->where('user_id', $userId)->whereNull('deletetime')->order('id desc')->value('id');
        $resumeId = $memberId ? (int) Db::name('xilujob_resume')->where('user_id', $userId)->where('member_id', $memberId)
            ->whereNull('deletetime')->order('id desc')->value('id') : 0;
        if ($resumeId) {
            $personal = Db::name('xilujob_resume_personal_info')->where('user_id', $userId)
                ->where('resume_id', $resumeId)->whereNull('deletetime')->order('id desc')->find() ?: [];
            $school = Db::name('xilujob_resume_education')->where('user_id', $userId)->where('resume_id', $resumeId)
                ->whereNull('deletetime')->whereRaw("`end` REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$'")
                ->where('end', '<=', date('Y-m'))->order('education_level_id desc,end desc,id desc')->find() ?: [];
            $details = PcResumeEditor::details($resumeId);
            $identity = $details['identity'] ?? [];
            $stateId = (int) ($personal['current_state_id'] ?? 0);
            $state = $stateId ? (string) Db::name('xilujob_work_state')->where('id', $stateId)->value('name') : '';
            $state = array_search($state, self::MINI_STATE_ALIASES, true) ?: $state;
            $provided = [
                'realname' => mb_substr(trim((string) ($personal['realname'] ?? '')), 0, 20),
                'gender' => [1 => '男', 2 => '女'][(int) ($personal['gender'] ?? 0)] ?? '',
                'birthdate' => self::profileMonth($personal['birthdate'] ?? ''),
                'marital' => [1 => '已婚', 2 => '未婚'][(int) ($personal['marital'] ?? 0)] ?? '',
                'job_status' => in_array($state, self::PC_JOB_STATES, true) ? $state : '',
                'political' => in_array($identity['political'] ?? '', self::POLITICAL, true) ? $identity['political'] : '',
                'telephone' => MemberPhone::number($personal['mobile'] ?? ''),
                'education' => (int) (($personal['education_level_id'] ?? 0) ?: ($school['education_level_id'] ?? 0)),
                'school' => trim((string) ($school['school_name'] ?? '')),
                'graduation' => self::profileMonth($school['end'] ?? ''),
            ];
            foreach (['residence' => $identity['city'] ?? $details['residence_city'] ?? '', 'hukou' => $personal['hukou_city'] ?? ''] as $key => $label) {
                if (empty($profile[$key . '_code']) && $label !== '') {
                    $provided[$key . '_code'] = self::regionCode($label);
                }
            }
            foreach (array_filter($provided) as $field => $value) {
                if (empty($profile[$field])) $profile[$field] = $value;
            }
        }
        $required = ['job_status','realname','gender','birthdate','political','residence_code','hukou_code','education','school','graduation'];
        foreach ($required as $field) {
            if (empty($profile[$field])) return ['linked' => true, 'profile' => $profile, 'complete' => false];
        }
        $complete = $profile['birthdate'] <= date('Y-m') && $profile['graduation'] >= $profile['birthdate'];
        return ['linked' => true, 'profile' => $profile, 'complete' => $complete];
    }

    private static function profileMonth($value): string
    {
        $month = substr((string) $value, 0, 7);
        return preg_match('/^(?!0000)\\d{4}-(?:0[1-9]|1[0-2])$/D', $month) ? $month : '';
    }

    private static function regionCode(string $label): string
    {
        $normalize = static function ($value) { return preg_replace('/[\\s\\/／,，]+/u', '', $value); };
        $wanted = $normalize($label);
        if ($wanted === '') return '';
        $regions = Db::name('xilujob_pc_region')->column('name,parent', 'code');
        $parents = array_fill_keys(array_column($regions, 'parent'), true);
        $exact = $short = [];
        foreach ($regions as $code => $region) {
            if (isset($parents[$code])) continue;
            $name = $region['name'];
            $full = $name;
            for ($parent = $region['parent'], $depth = 0; isset($regions[$parent]) && $depth < 3; $depth++) {
                $full = $regions[$parent]['name'] . $full;
                $parent = $regions[$parent]['parent'];
            }
            if ($normalize($full) === $wanted) $exact[] = (string) $code;
            if ($normalize($name) === $wanted) $short[] = (string) $code;
        }
        $matches = $exact ?: $short;
        return count($matches) === 1 ? $matches[0] : '';
    }

    /** 网页资料同步到小程序使用的简历基本信息，其他简历内容独立保存。 */
    public static function syncBasics(int $userId, int $resumeId, array $profile): bool
    {
        $query = Db::name('xilujob_resume_personal_info')
            ->where('user_id', $userId)->where('resume_id', $resumeId)->whereNull('deletetime');
        $personal = $query->lock(true)->find();
        if (!$personal) return false;

        $birth = (string) ($profile['birthdate'] ?? '');
        $state = (string) ($profile['job_status'] ?? '');
        $alias = self::MINI_STATE_ALIASES[$state] ?? '';
        $stateId = self::workStateId($state) ?: self::workStateId($alias);
        $mapped = [
            'realname' => $profile['realname'] ?? '',
            'gender' => ['男' => 1, '女' => 2][$profile['gender'] ?? ''] ?? 0,
            'birthdate' => $birth === substr((string) $personal['birthdate'], 0, 7) ? $personal['birthdate'] : $birth,
            'marital' => ['已婚' => 1, '未婚' => 2][$profile['marital'] ?? ''] ?? 0,
            'education_level_id' => (int) ($profile['education'] ?? 0),
            'current_state_id' => $stateId,
            'hukou_city' => mb_substr((string) ($profile['hukou'] ?? ''), 0, 50),
            'mobile' => MemberPhone::number($profile['telephone'] ?? ''),
        ];
        $changes = array_filter($mapped, static function ($value, $field) use ($personal) {
            return $value !== '' && $value !== 0 && (string) $value !== (string) $personal[$field];
        }, ARRAY_FILTER_USE_BOTH);
        if (!$changes) return false;
        Db::name('xilujob_resume_personal_info')->where('id', $personal['id'])->update($changes + ['updatetime' => time()]);
        return true;
    }

    private static function workStateId(string $name): int
    {
        return $name === '' ? 0 : (int) Db::name('xilujob_work_state')->where('name', $name)->value('id');
    }

    /** 本人查看简历时，两个端使用同一份基本信息与历史资料回填规则。 */
    public static function hydrateSelfView(ResumePersonalInfo $personal, User $account): void
    {
        $data = $personal->getData();
        $userId = (int) $account->id;
        if ((int) $data['user_id'] !== $userId) return;

        $onboarding = self::onboarding($userId, $account);
        $details = PcResumeEditor::details((int) $data['resume_id']);
        $identity = $details['identity'] ?? null;
        $fallback = [
            'realname' => $onboarding['realname'], 'gender' => $onboarding['gender'],
            'education_level_id' => $onboarding['education_level_id'], 'current_state_id' => $onboarding['current_state_id'],
            'marital' => $onboarding['marital'], 'mobile' => $onboarding['mobile'], 'email' => $onboarding['email'],
        ];
        // PC 简历已单独保存过身份信息时，尊重用户对可选字段的清空操作。
        if (!is_array($identity)) {
            $fallback['birthdate'] = $onboarding['birth_month'];
            $fallback['hukou_city'] = $onboarding['hukou_city'];
        }
        foreach ($fallback as $field => $value) {
            if (empty($data[$field]) && $value !== '' && $value !== 0) $personal->setAttr($field, $value);
        }
        $city = $identity['city'] ?? $details['residence_city'] ?? $onboarding['current_address'];
        $district = TrainingResidence::fromLabel($city);
        $personal->setAttr('current_address', $city);
        $personal->setAttr('residence_district_id', (int) ($district['district_id'] ?? 0));
        $personal->setAttr('contact_address', PcResumeEditor::ownerStreet((int) $data['resume_id']));
        $personal->setAttr('contact_idcard', (string) ($data['idcard_no'] ?? ''));
        $personal->setAttr('political', $identity['political'] ?? $onboarding['political']);
        $personal->setAttr('work_since', $identity['work_since'] ?? '');
        $personal->setAttr('occupation', $identity['occupation'] ?? '');
    }

    public static function onboarding(int $userId, ?User $account): array
    {
        $raw = Db::name('xilujob_pc_profile')->where('user_id', $userId)->value('details');
        $profile = json_decode((string) $raw, true) ?: [];
        $phone = MemberPhone::current($userId, (string) ($account ? $account->getData('mobile') : ''));
        $email = (string) ($account ? $account->getData('email') : '');
        $month = (string) ($profile['birthdate'] ?? '');
        $birthMonth = '';
        $age = null;
        if (preg_match('/^[1-2]\d{3}-(?:0[1-9]|1[0-2])$/D', substr($month, 0, 7))) {
            $date = DateTimeImmutable::createFromFormat('!Y-m', substr($month, 0, 7));
            $today = new DateTimeImmutable('today');
            if ($date && $date <= $today) {
                $birthMonth = $date->format('Y-m');
                $age = $date->diff($today)->y;
            }
        }

        $gender = (string) ($profile['gender'] ?? '');
        $genderId = ['男' => 1, '女' => 2, '1' => 1, '2' => 2][$gender] ?? 0;
        $education = (int) ($profile['education'] ?? 0);
        $state = trim((string) ($profile['job_status'] ?? ''));
        $stateId = self::workStateId($state) ?: self::workStateId(self::MINI_STATE_ALIASES[$state] ?? '');

        return [
            'realname' => trim((string) ($profile['realname'] ?? '')),
            'gender' => $genderId,
            'gender_text' => [1 => '男', 2 => '女'][$genderId] ?? '',
            'marital' => ['已婚' => 1, '未婚' => 2][$profile['marital'] ?? ''] ?? 0,
            'birth_month' => $birthMonth, 'age' => $age,
            'mobile' => $phone['mobile'] ?: MemberPhone::number($profile['telephone'] ?? ''),
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '',
            'current_address' => trim((string) ($profile['residence'] ?? '')),
            'hukou_city' => trim((string) ($profile['hukou'] ?? '')),
            'political' => trim((string) ($profile['political'] ?? '')),
            'education_level_id' => $education,
            'education_name' => $education ? (string) Db::name('xilujob_education_level')->where('id', $education)->value('name') : '',
            'school' => trim((string) ($profile['school'] ?? '')),
            'graduation' => substr((string) ($profile['graduation'] ?? ''), 0, 7),
            'current_state_id' => $stateId,
            'current_state' => $state === '' ? null : ['id' => $stateId, 'name' => $state],
        ];
    }
}
