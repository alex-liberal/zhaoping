<?php
namespace addons\recruitexam\library;

use think\Db;

class Notices
{
    const STATUSES = ['published' => '已发布', 'hidden' => '已隐藏', 'deleted' => '已删除'];

    public static function dateValue($timestamp)
    {
        if (!$timestamp) {
            return '';
        }
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('Asia/Shanghai'))->format('Y-m-d\TH:i');
    }

    public static function dateTimestamp($input)
    {
        $format = 'Y-m-d\TH:i';
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $input, new \DateTimeZone('Asia/Shanghai'));
        return $date && $date->format($format) === $input ? $date->getTimestamp() : 0;
    }

    public static function assets($id)
    {
        return $id ? Db::name('recruitexam_notice_asset')->where('exam_id', $id)->where('slot', '<>', '')->order('sort,id')->select() : [];
    }

    public static function save(array $input, $id, $admin, $draft = false, ?array $policyInput = null)
    {
        $names = Positions::validateNames($input['positions'] ?? [$input['position'] ?? '']);
        $policy = $policyInput === null ? null : Workflow::noticePolicy($policyInput,$names);
        // 旧表单未提交地区时保留历史值。新表单允许清空地区。
        $region = array_key_exists('region',$input) ? $input['region'] : null;
        if ($region !== null && (!is_string($region) || mb_strlen(trim($region)) > 100)) {
            throw new \InvalidArgumentException('所属地区最多填写 100 字');
        }
        $fields = ['position' => $names[0]];
        foreach (['title' => 150, 'written' => 16000, 'interview' => 16000, 'instructions' => 16000] as $key => $max) {
            $value = trim((string) ($input[$key] ?? ''));
            if ($value === '' || mb_strlen($value) > $max) {
                throw new \InvalidArgumentException('请完整填写公告标题、岗位、考试安排和报名须知，并检查内容长度');
            }
            $fields[$key] = $value;
        }
        $fields['opens'] = self::dateTimestamp($input['opens'] ?? '');
        $fields['closes'] = self::dateTimestamp($input['closes'] ?? '');
        if ($fields['opens'] <= 0 || $fields['closes'] <= $fields['opens']) {
            throw new \InvalidArgumentException('报名截止须晚于报名开始');
        }
        $html = (string) ($input['notice_html'] ?? '');
        $media = [];
        $clean = NoticeMarkup::sanitize($html, $media);
        $plain = trim(html_entity_decode(strip_tags(preg_replace('~</(?:div|p|h[1-6]|li|blockquote|pre|tr|caption)>|<br>~', "\n", $clean)), ENT_QUOTES, 'UTF-8'));
        if (trim(str_replace("\xc2\xa0", ' ', $plain)) === '' && !$media) {
            throw new \InvalidArgumentException('请填写公告正文');
        }
        $fields['notice_html'] = $clean;
        $fields['notice'] = mb_strcut($plain, 0, 60000, 'UTF-8');
        $coverId = (int) ($input['cover_asset'] ?? 0);
        $mode = $input['video_mode'] ?? 'link';
        $videoId = $mode === 'upload' ? (int) ($input['video_asset'] ?? 0) : 0;
        $documents = array_map('intval', array_filter(explode(',', (string) ($input['documents'] ?? ''))));
        $requested = $media + array_fill_keys($documents, 'document');
        foreach (['cover' => $coverId, 'video' => $videoId] as $slot => $asset) {
            if ($asset > 0) {
                if (isset($requested[$asset])) {
                    throw new \InvalidArgumentException('请分别选择正文和宣传素材');
                }
                $requested[$asset] = $slot;
            }
        }
        if (count($requested) > 40 || count($documents) !== count(array_unique($documents)) ||
            array_intersect(array_keys($media), $documents)) {
            throw new \InvalidArgumentException('每则公告最多使用 40 个素材，且附件须互不重复');
        }
        if ($mode === 'upload' && !$videoId) {
            throw new \InvalidArgumentException('请选择宣传视频，或切换至视频地址');
        }
        $videoUrl = $mode === 'link' ? trim((string) ($input['video_link'] ?? '')) : '';
        if ($videoUrl !== '' && (strlen($videoUrl) > 500 || !filter_var($videoUrl, FILTER_VALIDATE_URL)
            || strtolower(parse_url($videoUrl, PHP_URL_SCHEME) ?? '') !== 'https' || parse_url($videoUrl, PHP_URL_USER) !== null)) {
            throw new \InvalidArgumentException('请输入有效的 HTTPS 视频地址');
        }

        return Db::transaction(function () use ($fields, $region, $names, $id, $admin, $requested, $coverId, $videoId, $videoUrl, $input, $draft, $policy) {
            $prior = $id ? Db::name('recruitexam_exam')->lock(true)->find($id) : null;
            if ($id && (!$prior || $prior['visibility'] === 'deleted')) {
                throw new \RuntimeException('该公告已删除或不存在');
            }
            if ($id && (int) $prior['notice_revision'] !== (int) ($input['revision'] ?? -1)) {
                throw new \RuntimeException('公告已被其他操作更新，请刷新后重新编辑');
            }
            if ($prior && $policy!==null && array_key_exists('policy_snapshot',$input) &&
                $input['policy_snapshot']!==Workflow::policySnapshot($id)) {
                throw new \RuntimeException('场次规则已被更新，请刷新后重新编辑');
            }
            if ($prior) {
                // 旧版表单只传一个岗位名，保留已配置的多岗位清单。
                $current = Positions::listing([$prior])[$id];
                if (!array_key_exists('positions', $input) && count($current) > 1) {
                    $names = array_column($current, 'name');
                    $fields['position'] = $names[0];
                }
                // 旧报名尚无岗位快照时，先保留修改前的岗位名称。
                Db::name('recruitexam_exam_apply')->where('exam_id', $id)->whereNull('position_name')
                    ->update(['position_name' => $prior['position']]);
            }
            $preserveMedia=$prior && !array_key_exists('video_mode',$input) && !array_key_exists('cover_asset',$input);
            if ($preserveMedia) {
                foreach (self::assets($id) as $asset) {
                    if (!in_array($asset['slot'],['cover','video'],true)) continue;
                    if (isset($requested[$asset['id']])) throw new \InvalidArgumentException('宣传素材与正文素材必须分开');
                    $requested[$asset['id']]=$asset['slot'];
                }
                $videoUrl=$prior['video_url'];
            }
            $rows = $requested ? Db::name('recruitexam_notice_asset')->where('id', 'in', array_keys($requested))->order('id')->lock(true)->select() : [];
            if (count($rows) !== count($requested)) {
                throw new \RuntimeException('部分上传文件已失效，请重新上传');
            }
            foreach ($rows as $row) {
                $slot = $requested[$row['id']];
                $kinds = ['body' => ['image', 'video'], 'cover' => ['image'], 'video' => ['video'], 'document' => ['document']];
                $staged = !$row['exam_id'] && (int) $row['admin_id'] === $admin;
                $attached = $id && (int) $row['exam_id'] === $id;
                if ((!$staged && !$attached) || !in_array($row['kind'], $kinds[$slot], true)) {
                    throw new \RuntimeException('上传文件无法用于当前公告');
                }
            }
            $data = $fields + [
                'cover_url' => $coverId ? NoticeAssets::url($coverId) : (empty($input['clear_cover']) ? ($prior['cover_url'] ?? '') : ''),
                'video_url' => $videoId ? NoticeAssets::url($videoId) : $videoUrl,
                'notice_revision' => (int) ($prior['notice_revision'] ?? 0) + 1,
            ];
            if ($id) {
                $changed = Db::name('recruitexam_exam')->where('id', $id)->update($data);
                if ($changed !== 1) {
                    throw new \RuntimeException('公告写入失败，请重试');
                }
            } else {
                $id = Db::name('recruitexam_exam')->insertGetId($data + ['visibility' => $draft ? 'hidden' : 'published', 'published_at' => $draft ? 0 : time()]);
                if ($policy===null) Workflow::savePolicy($id, Workflow::DEFAULTS, $admin);
            }
            if ($region !== null) {
                Db::name('recruitexam_notice_region')->insert(['exam_id'=>$id,'region'=>trim($region)],true);
            }
            Positions::save((int) $id, $names);
            if ($policy!==null) {
                $updated=Db::name('recruitexam_exam')->where('id',$id)->lock(true)->find();
                Workflow::saveNoticePolicy($updated,$policy,$admin);
            }
            if (!$prior && !$draft) {
                self::requirePublishable(Db::name('recruitexam_exam')->find($id));
            }
            Db::name('recruitexam_notice_asset')->where('exam_id', $id)->update(['slot' => '']);
            $sort = 0;
            foreach ($requested as $asset => $slot) {
                Db::name('recruitexam_notice_asset')->where('id', $asset)->update(['exam_id' => $id, 'slot' => $slot, 'sort' => ++$sort]);
            }
            Workflow::audit($id, 0, 'admin', $admin, $prior ? 'notice_edit' : ($draft ? 'notice_draft' : 'notice_publish'), $fields['title']);
            return $id;
        });
    }

    public static function changeVisibility(array $selected, $status, $admin)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $selected), function ($id) { return $id > 0; })));
        if (!$ids || count($ids) > 30 || !isset(self::STATUSES[$status])) {
            throw new \InvalidArgumentException('请勾选本页公告并选择有效操作');
        }
        return Db::transaction(function () use ($ids, $status, $admin) {
            $rows = Db::name('recruitexam_exam')->where('id', 'in', $ids)->order('id')->lock(true)->select();
            if (count($rows) !== count($ids) || in_array('deleted', array_column($rows, 'visibility'), true)) {
                throw new \RuntimeException('所选公告已有变动，请刷新列表');
            }
            foreach ($rows as $row) {
                $changes = ['visibility' => $status];
                if ($status === 'published' && !$row['published_at']) {
                    self::requirePublishable($row);
                    $changes['published_at'] = time();
                }
                Db::name('recruitexam_exam')->where('id', $row['id'])->update($changes);
                Workflow::audit($row['id'], 0, 'admin', $admin, 'notice_' . $status, $row['title']);
            }
            return count($rows);
        });
    }

    private static function requirePublishable(array $exam): void
    {
        $policy = Workflow::policy($exam['id']);
        $quotas = $policy['position_quotas'] ?? [];
        if ($policy['cancelled'] || !array_sum($quotas) || array_diff_key(Workflow::positionOptions($exam), $quotas)) {
            throw new \RuntimeException('请确认招考规则和岗位名额，至少一个岗位须有招聘名额');
        }
    }

    public static function publicMedia($value, $domain)
    {
        $prefix = '/index.php?s=/api/recruitexam.exam/notice_media&id=';
        return strpos((string) $value, $prefix) === 0 ? $domain . $value : $value;
    }

    public static function detail(array $row, $domain)
    {
        $row['positions'] = Positions::listing([$row])[$row['id']];
        $assets = self::assets($row['id']);
        $body = [];
        $attachments = [];
        foreach ($assets as $asset) {
            if ($asset['slot'] === 'document') {
                $attachments[] = ['name' => $asset['original_name'], 'extension' => $asset['extension'],
                    'bytes' => $asset['bytes'], 'url' => NoticeAssets::url($asset['id'], true, $domain)];
            }
            if ($asset['slot'] === 'body') {
                $body[$asset['id']] = ['kind' => $asset['kind'], 'url' => NoticeAssets::url($asset['id'], false, $domain)];
            }
        }
        $html = $row['notice_html'] ?? '';
        unset($row['notice_html'], $row['visibility']);
        // 已发布的旧公告按纯文本显示。新公告的标记在保存时经过白名单清理。
        $html = $html !== '' ? $html : nl2br(htmlspecialchars($row['notice'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        // 标记可能在任意段落中，切换为块时补齐两侧标签，供小程序 rich-text 与原生播放器交替渲染。
        $blocks = [];
        $row['notice_html'] = NoticeMarkup::render($html, $body, $blocks);
        $row['notice_blocks'] = $blocks;
        $row['attachments'] = $attachments;
        foreach (['cover_url', 'video_url'] as $field) {
            $row[$field] = self::publicMedia($row[$field], $domain);
        }
        return $row;
    }
}
