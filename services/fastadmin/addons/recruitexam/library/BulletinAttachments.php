<?php

namespace addons\recruitexam\library;

use think\Db;

final class BulletinAttachments
{
    public const MAX_FILES = 5;
    public const MAX_BYTES = 10485760;
    public const TABLE = 'recruitexam_bulletin_asset';

    /** 通知和附件记录在同一事务写入。回滚时由调用方清理已写入的私有文件。 */
    public static function save(array $files, int $bulletinId, int $adminId, array &$stored): void
    {
        if (count($files) > self::MAX_FILES) {
            throw new \InvalidArgumentException('每条通知最多上传 5 个附件');
        }
        $total = 0;
        foreach ($files as $file) {
            $total += max(0, (int) $file->getInfo('size'));
        }
        if ($total > self::MAX_BYTES) {
            throw new \InvalidArgumentException('附件总大小不能超过 10 MB');
        }
        foreach ($files as $file) {
            $stored[] = NoticeAssets::upload($file, 'document', $adminId, 'bulletin', $bulletinId)['storage_key'];
        }
    }

    public static function discard(array $keys): void
    {
        foreach ($keys as $key) {
            if (!preg_match('/^[a-f0-9]{40}$/D', $key)) continue;
            $path = Materials::root() . DIRECTORY_SEPARATOR . 'bulletin-' . $key . '.bin';
            if (is_file($path) && !is_link($path)) @unlink($path);
        }
    }

    public static function forBulletins(array $ids, bool $candidate = false, string $domain = ''): array
    {
        if (!$ids) return [];
        $query = self::linked()->where('a.bulletin_id', 'in', $ids);
        if ($candidate) self::visible($query);
        $grouped = [];
        foreach ($query->field('a.id,a.bulletin_id,a.original_name,a.extension,a.bytes')->order('a.id')->select() as $file) {
            $grouped[$file['bulletin_id']][] = [
                'id' => (int) $file['id'], 'name' => $file['original_name'],
                'extension' => $file['extension'], 'bytes' => (int) $file['bytes'],
                'url' => $candidate ? $domain . '/index.php?s=/api/recruitexam.exam/bulletin_download&id=' . (int) $file['id'] : '',
            ];
        }
        return $grouped;
    }

    public static function download(int $id, string $range, bool $candidate, int $examId = 0)
    {
        $query = self::linked()->where('a.id', $id);
        if ($examId) $query->where('b.exam_id', $examId);
        if ($candidate) self::visible($query);
        $asset = $query->field('a.*')->find();
        return $asset ? NoticeAssets::stream($asset, true, $range, 'bulletin') : response('', 404);
    }

    private static function linked()
    {
        return Db::name(self::TABLE)->alias('a')
            ->join('__RECRUITEXAM_BULLETIN__ b', 'b.id=a.bulletin_id');
    }

    private static function visible($query): void
    {
        $now = time();
        $query->join('__RECRUITEXAM_EXAM__ e', 'e.id=b.exam_id')->where('e.visibility', 'published')
            ->where('b.publish_at', '<=', $now)->where(function ($window) use ($now) {
                $window->where('b.expires_at', 0)->whereOr('b.expires_at', '>', $now);
            });
    }
}
