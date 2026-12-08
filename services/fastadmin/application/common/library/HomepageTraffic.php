<?php

namespace app\common\library;

use think\Db;
use think\Request;

final class HomepageTraffic
{
    /**
     * 统计已成功处理的首页数据请求，按北京时间和渠道原子累加。
     * 不保存访问者标识。来源头用于渠道归类，数据用于运营趋势。
     */
    public static function record(string $channel, Request $request): void
    {
        if (!$request->isGet()) return;
        $source = parse_url((string) $request->header('referer'));
        $host = strtolower($source['host'] ?? '');
        $path = $source['path'] ?? '';
        $isPc = $channel === 'pc' && $host === strtolower($request->host(true)) && strpos($path, '/pc/') === 0;
        $isMini = $channel === 'mini' && $host === 'servicewechat.com' && ($source['scheme'] ?? '') === 'https';

        if (!$isPc && !$isMini) return;
        $day = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Shanghai')))->format('Y-m-d');
        $prefix = (string) config('database.prefix');
        if (!preg_match('/^[a-zA-Z0-9_]*$/D', $prefix)) return;
        try {
            Db::execute("INSERT INTO `{$prefix}dashboard_home_visits` (day,channel,hits) VALUES (?,?,1)
                ON DUPLICATE KEY UPDATE hits=hits+1", [$day,$channel]);
        } catch (\Exception $error) {
            // 统计失败时仍正常返回首页；控制台独立显示统计不可用。
        }
    }
}
