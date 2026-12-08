<?php

namespace app\admin\library;

use think\Db;

final class OperationsOverview
{
    public static function snapshot(Auth $auth): array
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Asia/Shanghai'));
        return [
            'operationsVisits' => self::visits($today->format('Y-m-d')),
            'operationsQuality' => self::quality($auth),
            'operationsScore' => self::score($today),
        ];
    }

    private static function visits(string $day): array
    {
        try {
            $rows = Db::name('dashboard_home_visits')->where('day',$day)->column('hits','channel');
            $started = Db::name('dashboard_home_visits')->where('channel','setup')->min('day');
            return ['pc'=>(int)($rows['pc'] ?? 0), 'mini'=>(int)($rows['mini'] ?? 0), 'started'=>$started ?: $day, 'available'=>true];
        } catch (\Exception $error) {
            return ['pc'=>0,'mini'=>0,'started'=>'','available'=>false];
        }
    }

    private static function quality(Auth $auth): array
    {
        $quality = [
            'resumeTotal' => null, 'qualified' => null, 'pendingIdentity' => null, 'pendingExam' => null,
            'resumeLink' => '', 'identityLink' => '', 'examLink' => '',
        ];
        if ($auth->check('xilujob/resume/index')) {
            $resumes = Db::name('xilujob_resume')->whereIn('id', function ($query) {
                $query->name('xilujob_resume')->whereNull('deletetime')->field('MAX(id)')->group('user_id');
            });
            $quality['resumeTotal'] = (int)(clone $resumes)->count();
            $quality['qualified'] = (int)$resumes->where('complete_percent','>',60)->count();
            $quality['resumeLink'] = url('xilujob.resume/index', [
                'filter'=>json_encode(['complete_percent'=>60]), 'op'=>json_encode(['complete_percent'=>'>'])
            ]);
        }
        if ($auth->check('xilujob/task_auth/index')) {
            $quality['pendingIdentity'] = (int)Db::name('xilujob_task_auth')->where('status','checked')
                ->whereIn('id',function ($query) {
                    $query->name('xilujob_task_auth')->field('MAX(id)')->group('user_id');
                })->count();
            $quality['identityLink'] = url('xilujob.task_auth/index', [
                'filter'=>json_encode(['status'=>'checked']), 'op'=>json_encode(['status'=>'='])
            ]);
        }
        if ($auth->check('recruitexam/exam/review')) {
            $quality['pendingExam'] = (int)Db::name('recruitexam_exam_apply')->alias('a')
                ->join('__RECRUITEXAM_EXAM__ e','a.exam_id=e.id')->where('a.state','pending')->count();
            $quality['examLink'] = url('recruitexam.exam/review', ['state'=>'pending']);
        }
        $quality['percent'] = $quality['resumeTotal'] ? round(100*$quality['qualified']/$quality['resumeTotal'],1) : null;
        return $quality;
    }

    private static function score(\DateTimeImmutable $today): array
    {
        $split = $today->modify('-7 days');
        $current = self::period($split->getTimestamp(), $today->getTimestamp());
        $prior = self::period($today->modify('-14 days')->getTimestamp(), $split->getTimestamp());

        // 四项各占 25 分。两期持平且有数据时该项得 12.5 分，两期都无记录得 0 分。
        $points = [];
        foreach ($current as $name=>$count) {
            $sum = $count + $prior[$name];
            $points[$name] = $sum ? 25 * $count / $sum : 0;
        }
        return ['value'=>round(array_sum($points),1),'current'=>$current,'prior'=>$prior];
    }

    private static function period(int $from, int $until): array
    {
        $filters = static function ($query, string $field) use ($from,$until) {
            return $query->whereBetween($field,[$from,$until - 1]);
        };
        $users = Db::name('user')->where('status','normal');
        // 此框架的嵌套 OR 查询会复用部分占位符，改用独立绑定的聚合语句。
        $prefix = (string)config('database.prefix');
        if (!preg_match('/^[a-zA-Z0-9_]*$/D',$prefix)) throw new \RuntimeException('表前缀无效');
        $end = $until - 1;
        $active = Db::query("SELECT COUNT(*) AS total FROM `{$prefix}user` WHERE status='normal'
            AND (logintime BETWEEN ? AND ? OR prevtime BETWEEN ? AND ?)", [$from,$end,$from,$end])[0]['total'];
        $articles = Db::query("SELECT COUNT(*) AS total FROM `{$prefix}xilujob_news` WHERE status=1 AND deletetime IS NULL
            AND (createtime BETWEEN ? AND ? OR updatetime BETWEEN ? AND ?)", [$from,$end,$from,$end])[0]['total'];

        return [
            '用户增长' => (int)$filters($users,'jointime')->count(),
            '用户活跃' => (int)$active,
            '用户使用' => (int)$filters(Db::name('xilujob_job_apply'),'createtime')->count()
                + (int)$filters(Db::name('recruitexam_exam_apply'),'created_at')->count(),
            '内容更新' => (int)$articles
                + (int)$filters(Db::name('recruitexam_exam')->where('visibility','published'),'published_at')->count()
                + (int)$filters(Db::name('recruitexam_bulletin'),'publish_at')->count(),
        ];
    }
}
