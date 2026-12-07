<?php
namespace addons\recruitexam\library;

use addons\laborarchive\Ocr;
use app\common\library\Sms;
use app\common\library\xilujob\MemberPhone;
use app\common\library\xilujob\PcResumeDocument;
use app\common\library\xilujob\ResumeCertificate;
use think\Db;

/** 招考资料归属当前招考账号。联系号码仅用于联系，证件和照片均按本人身份读取。 */
final class PersonalProfile
{
    private const TABLE = 'recruitexam_personal_profile';

    private static function save(int $uid, array $values): void
    {
        Db::transaction(function () use ($uid, $values) {
            Db::name('user')->where('id', $uid)->lock(true)->find();
            if (Db::name(self::TABLE)->where('user_id', $uid)->field('user_id')->lock(true)->find()) {
                Db::name(self::TABLE)->where('user_id', $uid)->update($values);
            } else {
                Db::name(self::TABLE)->insert(['user_id' => $uid] + $values);
            }
        });
    }

    private static function cardKey(array $identity): string
    {
        return hash_hmac('sha256', $identity['idcard'] . ':' . $identity['username'], (string)config('token.key'));
    }

    /** 只回传本人需要展示的字段。个人证书与 PC 的个人证书库使用同一份记录。 */
    public static function display(int $uid, int $loginId, array $identity, array $phone, array $overview, ?int $age): array
    {
        $extra = Db::name(self::TABLE)->where('user_id', $uid)
            ->field('contact_mobile,card_key,ethnicity,card_address,portrait_revision')->find() ?: [];
        $passed = ($identity['status'] ?? '') === 'passed';
        $card = $passed && hash_equals(self::cardKey($identity), (string)($extra['card_key'] ?? ''));
        $contact = $extra['contact_mobile'] ?? '';
        $verifiedLogin = self::verifiedPhone($uid, $loginId, $phone);
        $number = $contact ?: ($verifiedLogin ?: $overview['phone_number']);
        $portrait = $extra['portrait_revision'] ?? '';
        if (!$portrait) {
            $resumeId = Db::name('xilujob_resume')->where('user_id', $uid)->whereNull('deletetime')->order('id desc')->value('id');
            $doc = $resumeId ? Db::name('xilujob_pc_resume_document')->where(['user_id'=>$uid, 'resume_id'=>$resumeId, 'kind'=>'avatar'])->order('id desc')->value('id') : 0;
            if ($doc) $portrait = 'resume-' . (int)$doc;
        }
        return array_merge($overview, [
            'age' => $passed ? $age : null,
            'gender' => $passed && $age !== null ? ((int)$identity['idcard'][16] % 2 ? '男' : '女') : '',
            'ethnicity' => $card ? $extra['ethnicity'] : '',
            'registered_address' => $card ? $extra['card_address'] : '',
            'phone_number' => $number, 'verified_login_phone' => $verifiedLogin, 'bound' => (bool)($contact || $verifiedLogin || $overview['bound']),
            'portrait' => $portrait, 'certificates' => ResumeCertificate::library($uid),
        ]);
    }

    /** 旧版招考账号可能与实际登录账号不同。只读取会话已关联到当前用户的号码凭据。 */
    private static function verifiedPhone(int $uid, int $loginId, array $primary): string
    {
        if ($loginId && $uid !== $loginId && Identity::canonical($loginId) === $uid) {
            $mobile = (string)Db::name('user')->where('id',$loginId)->value('mobile');
            $login = MemberPhone::current($loginId,$mobile);
            if ($login['mobile'] !== '' && in_array($login['source'], ['sms','wechat'], true)) return $login['mobile'];
        }
        return in_array($primary['source'], ['sms','wechat'], true) ? $primary['mobile'] : '';
    }

    /** 报名也接受已经验证的独立联系电话或微信授权号码，不创建账号关联。 */
    public static function acceptsPhone(int $uid, string $mobile, int $loginId = 0): bool
    {
        if (!preg_match('/^1[3-9]\d{9}$/D', $mobile)) return false;
        if (Identity::matches($uid, $mobile)) return true;
        $phone = MemberPhone::current($uid, (string)Db::name('user')->where('id',$uid)->value('mobile'));
        if (self::verifiedPhone($uid, $loginId, $phone) === $mobile) return true;
        return Db::name(self::TABLE)->where(['user_id'=>$uid,'contact_mobile'=>$mobile])->count() > 0;
    }

    public static function contact(int $uid, string $mobile, string $code, bool $send, int $loginId = 0): void
    {
        if (!preg_match('/^1[3-9]\d{9}$/D', $mobile)) throw new \InvalidArgumentException('请输入有效的手机号码');
        if (!self::acceptsPhone($uid, $mobile, $loginId)) {
            $event = 'exam_contact_' . $uid;
            if ($send) {
                Identity::reserveSms($mobile, request()->ip());
                if (!Sms::send($mobile, null, $event)) throw new \RuntimeException('短信发送失败，请稍后重试');
                return;
            }
            if (!Sms::check($mobile, $code, $event, true)) throw new \InvalidArgumentException('验证码无效或已过期');
        } elseif ($send) {
            throw new \InvalidArgumentException('此号码已验证，可直接保存');
        }
        self::save($uid, ['contact_mobile' => $mobile]);
    }

    private static function uploadInfo($file): array
    {
        $info = $file instanceof \think\File ? $file->getInfo() : [];
        if (($info['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($info['tmp_name'])
            || $info['size'] < 1 || $info['size'] > 5 * 1024 * 1024) throw new \InvalidArgumentException('请选择 5 MB 以内的图片');
        $image = @getimagesize($info['tmp_name']);
        if (!in_array($image['mime'] ?? '', ['image/jpeg','image/png'], true) || $image[0] * $image[1] > 16000000) {
            throw new \InvalidArgumentException('请上传 JPG 或 PNG 照片，分辨率不超过 1600 万像素');
        }
        return [$info['tmp_name'], $image['mime']];
    }

    public static function portrait(int $uid, $file): void
    {
        [$path, $mime] = self::uploadInfo($file);
        $bytes = file_get_contents($path);
        if ($bytes === false) throw new \RuntimeException('照片暂时无法读取');
        self::save($uid, ['portrait_revision'=>bin2hex(random_bytes(16)), 'portrait_mime'=>$mime, 'portrait'=>$bytes]);
    }

    /** 身份证只在本机临时读取。姓名和证号必须同时与已提交的身份相符。 */
    public static function readCard($file, string $name, string $number): array
    {
        [$path] = self::uploadInfo($file);
        return self::cardFields(Ocr::image($path), $name, $number);
    }

    public static function cardFields(string $raw, string $name, string $number): array
    {
        $text = preg_replace('/\s+/u', '', $raw);
        if (!preg_match('/姓名[:：]?([\p{Han}·]{2,30})(?=性别)/u', $text, $names)
            || $names[1] !== preg_replace('/\s+/u','',$name)
            || !preg_match('/(?:公民)?身份(?:证)?号码?[:：]?(\d{17}[\dXx])/', $text, $ids)
            || strtoupper($ids[1]) !== $number) throw new \InvalidArgumentException('识别的姓名或证号与认证资料不符，请重拍身份证人像面');
        if (!preg_match('/民族[:：]?([\p{Han}]{1,15}?)(?=出生|\d{4}年)/u', $text, $nation)
            || !preg_match('/住址[:：]?(.+?)(?=(?:公民)?身份(?:证)?号码?)/u', $text, $address)
            || mb_strlen($address[1]) > 255) throw new \InvalidArgumentException('未完整识别民族和住址，请重拍清晰、完整的人像面');
        return ['ethnicity'=>$nation[1], 'card_address'=>$address[1]];
    }

    public static function storeCard(int $uid, string $name, string $number, array $fields): void
    {
        self::save($uid, $fields + ['card_key'=>self::cardKey(['username'=>$name,'idcard'=>$number])]);
    }

    public static function photo(int $uid, string $kind, string $key, bool $thumbnail = false)
    {
        if ($kind === 'certificate') {
            $row = Db::name('xilujob_pc_certificate')->where(['id'=>(int)$key,'user_id'=>$uid])->find();
            if ($row) {
                $image = ResumeCertificate::image($row);
                if (!$thumbnail || !function_exists('imagecreatefromstring')) return $image;
                $bytes = $image->getData();
                $size = getimagesizefromstring($bytes);
                // 老证书可达 4000 万像素，超出当前缩图内存预算时交给客户端等比显示。
                if (!$size || $size[0] * $size[1] > 12000000) return $image;
                $source = @imagecreatefromstring($bytes);
                if (!$source) return $image;
                $ratio = min(1, 240 / max($size[0],$size[1]));
                $width = max(1, (int)round($size[0] * $ratio));
                $height = max(1, (int)round($size[1] * $ratio));
                $thumb = imagecreatetruecolor($width,$height);
                imagefill($thumb,0,0,imagecolorallocate($thumb,255,255,255));
                imagecopyresampled($thumb,$source,0,0,0,0,$width,$height,$size[0],$size[1]);
                ob_start();
                imagejpeg($thumb,null,80);
                $small = ob_get_clean();
                imagedestroy($source);
                imagedestroy($thumb);
                return response($small,200,['Content-Type'=>'image/jpeg','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
            }
        } elseif ($kind === 'portrait') {
            if (preg_match('/^resume-([0-9]+)$/D', $key, $parts)) {
                $resumeId = Db::name('xilujob_resume')->where('user_id',$uid)->whereNull('deletetime')->order('id desc')->value('id');
                $doc = $resumeId ? PcResumeDocument::find((int)$parts[1], $uid, $resumeId) : null;
                if ($doc && $doc['kind']==='avatar') return PcResumeDocument::serve($doc, false);
            } elseif (preg_match('/^[a-f0-9]{32}$/D', $key)) {
                $row = Db::name(self::TABLE)->where(['user_id'=>$uid,'portrait_revision'=>$key])->field('portrait,portrait_mime')->find();
                if ($row) return response($row['portrait'],200,['Content-Type'=>$row['portrait_mime'],'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>'sandbox']);
            }
        }
        throw new \InvalidArgumentException('未找到本人的照片');
    }
}
