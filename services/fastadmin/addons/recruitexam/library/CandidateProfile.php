<?php
namespace addons\recruitexam\library;

use addons\examwechat\library\Settings;
use app\common\library\xilujob\MemberPhone;
use think\Db;

class CandidateProfile
{
    public static function submit($userId, $name, $number)
    {
        if (!preg_match('/^[\p{L}· ]{2,30}$/uD', $name) || !self::validIdCard($number)) {
            throw new \InvalidArgumentException('请填写真实姓名和有效的 18 位身份证号码');
        }
        Db::transaction(function () use ($userId, $name, $number) {
            $user = Db::name('user')->where(['id' => $userId, 'status' => 'normal'])->lock(true)->find();
            if (!$user) {
                throw new \InvalidArgumentException('账号暂时无法提交认证');
            }
            $record = Db::name('xilujob_task_auth')->where('user_id', $userId)->order('id', 'desc')->lock(true)->find();
            if ($record && $record['status'] !== 'failed') {
                throw new \InvalidArgumentException($record['status'] === 'passed' ? '该账号已通过实名认证' : '实名认证正在审核');
            }
            $values = [
                'username' => $name, 'idcard' => $number, 'mobile' => (string) $user['mobile'],
                'gender' => (int) $number[16] % 2 ? 1 : 2, 'status' => 'checked', 'updatetime' => time(),
            ];
            if ($record) {
                Db::name('xilujob_task_auth')->where('id', $record['id'])->update($values);
            } else {
                Db::name('xilujob_task_auth')->insert($values + ['user_id' => $userId, 'createtime' => time()]);
            }
        });
    }

    public static function overview(int $userId, int $loginId, bool $personalPage = false): array
    {
        $member = Db::name('user')->where('id', $userId)->field('nickname,birthday,mobile')->find() ?: [];
        $profile = json_decode((string) Db::name('xilujob_pc_profile')->where('user_id', $userId)->value('details'), true) ?: [];
        $resume = Db::name('xilujob_resume_personal_info')->alias('p')
            ->join('xilujob_resume r', 'r.id = p.resume_id AND r.user_id = p.user_id')
            ->where('p.user_id', $userId)->whereNull('p.deletetime')->whereNull('r.deletetime')
            ->order('r.id', 'desc')->order('p.id', 'desc')->field('p.realname,p.birthdate,p.mobile')->find() ?: [];
        $identity = Db::name('xilujob_task_auth')->where('user_id', $userId)
            ->field('username,status,idcard')->order('id', 'desc')->find() ?: [];
        $identityStatus = $identity['status'] ?? '';
        $verifiedName = $identityStatus === 'passed' ? (string) $identity['username'] : '';
        $verifiedBirth = '';
        if ($verifiedName !== '' && self::validIdCard((string) $identity['idcard'])) {
            $verifiedBirth = substr($identity['idcard'], 6, 4) . '-' . substr($identity['idcard'], 10, 2)
                . '-' . substr($identity['idcard'], 12, 2);
        }

        $phone = MemberPhone::current($userId, (string) ($member['mobile'] ?? ''));
        $number = $phone['mobile'] ?: MemberPhone::number($profile['telephone'] ?? '') ?: MemberPhone::number($resume['mobile'] ?? '');
        $contact = Db::name('recruitexam_contact')->where('user_id', $userId)->field('phone_mask')->find();
        // 招考验证按号码匹配。资料中的号码不同或已删除时，展示实际验证过的号码尾号。
        if ($contact && ($number === '' || !Identity::matches($userId, $number))) $number = $contact['phone_mask'];

        $identities = array_unique([$userId, $loginId]);
        $wechat = Db::name('examwechat_identity')->where('user_id', 'in', $identities)->count();
        $miniWechat = Db::name('xilujob_third')->where('user_id', 'in', $identities)
            ->where('platform', 'wxmini')->where('openid', '<>', '')->field('openname')->order('id', 'desc')->find();
        $config = Settings::read();

        $overview = [
            'name' => $verifiedName ?: ($profile['realname'] ?? '') ?: ($resume['realname'] ?? '') ?: ($member['nickname'] ?? ''),
            'age' => self::age($verifiedBirth) ?? self::age($profile['birthdate'] ?? '')
                ?? self::age($resume['birthdate'] ?? '') ?? self::age($member['birthday'] ?? ''),
            'phone_number' => $number,
            'bound' => (bool) $contact,
            'phone_mask' => $contact['phone_mask'] ?? '',
            'identity_status' => $identityStatus,
            'real_name' => $verifiedName,
            'wechat_bound' => (bool) ($wechat || $miniWechat),
            'wechat_name' => $miniWechat['openname'] ?? '',
            'wechat_available' => !empty($config['web_appid']) || !empty($config['mp_appid']),
        ];
        return $personalPage ? PersonalProfile::display($userId, $loginId, $identity, $phone, $overview, self::age($verifiedBirth)) : $overview;
    }

    private static function age($birthdate): ?int
    {
        if (!preg_match('/^(\d{4})-(\d{2})(?:-(\d{2}))?$/D', (string) $birthdate, $parts)
            || !checkdate((int) $parts[2], (int) ($parts[3] ?? 1), (int) $parts[1])) {
            return null;
        }
        // 历史 PC 资料只采集出生年月，按月计算周岁。
        $timezone = new \DateTimeZone('Asia/Shanghai');
        $day = new \DateTimeImmutable($parts[1] . '-' . $parts[2] . '-' . ($parts[3] ?? '01'), $timezone);
        $today = new \DateTimeImmutable('today', $timezone);
        return $day <= $today ? $day->diff($today)->y : null;
    }

    private static function validIdCard($number)
    {
        if (!preg_match('/^[1-9][0-9]{16}[0-9X]$/D', $number)
            || !checkdate((int) substr($number, 10, 2), (int) substr($number, 12, 2), (int) substr($number, 6, 4))
            || substr($number, 6, 8) > date('Ymd')) {
            return false;
        }
        $weights = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
        $sum = 0;
        foreach ($weights as $index => $weight) {
            $sum += (int) $number[$index] * $weight;
        }
        return $number[17] === '10X98765432'[$sum % 11];
    }

}
