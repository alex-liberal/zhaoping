<?php
namespace addons\recruitexam\library;

use think\Db;

/** 招考反馈由工作台统一处理。已读代表已有工作人员确认接收。 */
final class AnnouncementFeedback
{
    private const TABLE = 'recruitexam_feedback';

    public static function submit(int $uid, string $content, string $key): void
    {
        $content = trim($content);
        if (!$uid || !preg_match('/^[a-f0-9]{32}$/D',$key) || $content === '' || mb_strlen($content)>1000) {
            throw new \InvalidArgumentException('请填写 1 至 1000 字的反馈内容');
        }
        Db::transaction(function () use ($uid,$content,$key) {
            // 按账号串行，网络超时后重复提交同一表单只生成一条消息。
            $user = Db::name('user')->where(['id'=>$uid,'status'=>'normal'])->lock(true)->field('id')->find();
            if (!$user) throw new \InvalidArgumentException('请重新登录');
            $row = Db::name(self::TABLE)->where(['user_id'=>$uid,'request_key'=>$key])->field('content')->find();
            if ($row) {
                if ($content !== $row['content']) throw new \InvalidArgumentException('内容已经改变，请重新提交');
                return;
            }
            Db::name(self::TABLE)->insert(['user_id'=>$uid,'content'=>$content,'request_key'=>$key,'created_at'=>time()]);
        });
    }

    public static function unread(): int
    {
        return (int)Db::name(self::TABLE)->where('read_at',0)->count();
    }

    public static function listing(bool $onlyUnread, int $before): array
    {
        $query = Db::name(self::TABLE)->field('id,user_id,content,created_at,read_at');
        if ($onlyUnread) $query->where('read_at',0);
        if ($before > 0) $query->where('id','<',$before);
        $rows = $query->order('id desc')->limit(21)->select();
        $more = count($rows)>20;
        if ($more) array_pop($rows);
        return ['rows'=>$rows,'more'=>$more,'unread'=>self::unread()];
    }

    public static function markRead(int $id, int $operator): void
    {
        if ($id<=0 || !Db::name(self::TABLE)->where('id',$id)->value('id')) throw new \InvalidArgumentException('未找到这条意见反馈');
        Db::name(self::TABLE)->where(['id'=>$id,'read_at'=>0])->update(['read_at'=>time(),'read_by'=>$operator]);
    }
}
