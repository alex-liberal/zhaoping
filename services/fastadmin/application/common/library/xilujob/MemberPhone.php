<?php
namespace app\common\library\xilujob;

use addons\recruitexam\library\Identity;
use think\Db;
use think\exception\PDOException;

class MemberPhone
{
    public const OCCUPIED = '该手机号已被占用，请使用其他手机号';

    public static function number($value): string
    {
        $value = preg_replace('/[\s()-]+/u', '', trim((string) $value));
        $value = preg_replace('/^\+86(?=1[3-9]\d{9}$)/', '', $value);
        return preg_match('/^1[3-9]\d{9}$/D', $value) ? $value : '';
    }

    public static function current(int $uid, string $accountMobile = ''): array
    {
        $phone = Db::name('xilujob_member_phone')->where('user_id', $uid)->field('mobile,source')->find();
        // 管理后台修改历史未验证号码时，以当前登录号码为准。
        if ($phone && in_array($phone['source'], ['legacy', 'profile'], true) && $accountMobile && $phone['mobile'] !== $accountMobile) {
            return ['mobile' => self::number($accountMobile), 'source' => 'legacy'];
        }
        return $phone ?: ['mobile' => self::number($accountMobile), 'source' => $accountMobile ? 'legacy' : ''];
    }

    /**
     * 历史资料号码只能作为输入原账号密码时的标识，不能用于短信登录或找回密码。
     * 有多个归属或原账号已经设置其他登录号码时，不推断账号身份。
     */
    public static function profilePasswordOwner(string $mobile): int
    {
        if ($mobile === '' || self::number($mobile) !== $mobile) {
            return 0;
        }
        $profiles = Db::name('xilujob_member_phone')->where('mobile', $mobile)
            ->field('user_id,source')->limit(2)->select();
        if (count($profiles) !== 1 || $profiles[0]['source'] !== 'profile') {
            return 0;
        }
        $uid = (int) $profiles[0]['user_id'];
        $user = Db::name('user')->where('id', $uid)->field('id,mobile')->find();
        if (!$user || trim((string) $user['mobile']) !== '') {
            return 0;
        }
        try {
            self::assertAvailable($uid, $mobile);
        } catch (\InvalidArgumentException $error) {
            return 0;
        }
        return $uid;
    }

    /**
     * 数据已通过短信验证码或微信手机号凭据验证后，才可用于关联原账号。
     * 历史简历和人工录入的联系号码不能用于自动关联。
     */
    public static function verifiedLoginOwner(string $mobile): int
    {
        $phone = Db::name('xilujob_member_phone')->where('mobile', $mobile)
            ->where('source', 'sms')->find();
        if (!$phone) {
            return 0;
        }
        $uid = (int) $phone['user_id'];
        $account = Db::name('user')->where('id', $uid)->lock(true)->find();
        $current = self::current($uid, $account['mobile'] ?? '');
        if (!$account || $account['status'] !== 'normal' || $account['mobile'] !== $mobile
            || $current['source'] !== 'sms' || $current['mobile'] !== $mobile
            || Identity::phoneOwner($mobile) !== $uid) {
            throw new \InvalidArgumentException('手机号归属或账号状态需要人工核实');
        }
        self::assertAvailable($uid, $mobile);
        return $uid;
    }

    public static function assertAvailable(int $uid, string $mobile): void
    {
        if (self::number($mobile) !== $mobile || $mobile === '') {
            throw new \InvalidArgumentException('请输入有效的中国大陆手机号');
        }
        $owner = Identity::phoneOwner($mobile);
        if (($owner && $owner !== $uid)
            || Db::name('user')->where('mobile', $mobile)->where('id', '<>', $uid)->value('id')
            || Db::name('xilujob_member_phone')->where('mobile', $mobile)->where('user_id', '<>', $uid)->value('user_id')) {
            throw new \InvalidArgumentException(self::OCCUPIED);
        }
    }

    /** 资料号码只供联系和查重。通过短信或微信授权后，号码才能用于账号登录。 */
    public static function save(int $uid, string $mobile, string $source): array
    {
        try {
            return Db::transaction(function () use ($uid, $mobile, $source) {
                $user = Db::name('user')->where('id', $uid)->lock(true)->find();
                if (!$user || $user['status'] !== 'normal') {
                    throw new \InvalidArgumentException('该账号已停用，请联系管理员');
                }

                $current = self::current($uid, (string) $user['mobile']);
                if ($source === 'profile' && $current['source'] && $current['source'] !== 'profile') {
                    if ($mobile !== $current['mobile']) {
                        throw new \InvalidArgumentException('请先用短信验证码验证新手机号');
                    }
                    return $current;
                }
                if ($source === 'wechat' && ($current['source'] === 'sms' || ($current['source'] === 'legacy' && $current['mobile'] !== $mobile))) {
                    // 绑定微信只关联身份，已经验证的联系号码仍优先使用。
                    return $current;
                }

                self::assertAvailable($uid, $mobile);
                if ($source === 'sms') {
                    $primary = (int) Db::name('recruitexam_account_link')->where('login_id', $uid)->value('user_id');
                    if ($primary && $primary !== $uid) {
                        throw new \InvalidArgumentException('请使用已关联的主账号变更手机号');
                    }
                    Identity::replacePhone($uid, $mobile);
                }

                $data = ['mobile' => $mobile, 'source' => $source, 'updatetime' => time()];
                if (Db::name('xilujob_member_phone')->where('user_id', $uid)->value('user_id')) {
                    Db::name('xilujob_member_phone')->where('user_id', $uid)->update($data);
                } else {
                    Db::name('xilujob_member_phone')->insert(['user_id' => $uid] + $data);
                }

                // 历史同号再次取得微信授权时，只补存授权来源。登录账号及原验证标志沿用原值。
                $sameLegacy = $source === 'wechat' && $current['source'] === 'legacy' && $current['mobile'] === $mobile;
                if ($source !== 'profile' && !$sameLegacy) {
                    $verification = json_decode((string) $user['verification'], true) ?: [];
                    $verification['mobile'] = $source === 'sms' ? 1 : 0;
                    Db::name('user')->where('id', $uid)->update([
                        'mobile' => $mobile, 'verification' => json_encode($verification), 'updatetime' => time(),
                    ]);
                }
                return ['mobile' => $mobile, 'source' => $source];
            });
        } catch (PDOException $e) {
            if ((int) ($e->getData()['PDO Error Info']['Driver Error Code'] ?? 0) === 1062) {
                throw new \InvalidArgumentException(self::OCCUPIED, 0, $e);
            }
            throw $e;
        }
    }
}
