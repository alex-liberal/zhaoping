<?php
namespace app\api\controller;

use app\common\model\xilujob\Job;
use think\Db;

/**
 * 匿名展厅快照。仅提供固定的全市公开列表，不读取用户、请求筛选或管理端数据。
 * 直接返回 JSON，不经过登录态初始化或按用户个性化的职位搜索。
 */
final class Board
{
    public function snapshot()
    {
        $headers = ['Cache-Control'=>'no-store', 'X-Content-Type-Options'=>'nosniff',
            'Content-Security-Policy'=>"default-src 'none'; frame-ancestors 'none'"];
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            return json(['code'=>0], 405, $headers + ['Allow'=>'GET']);
        }
        try {
            if (!$this->allowRequest()) {
                return json(['code'=>0], 429, $headers + ['Retry-After'=>'60']);
            }
            $data = $this->snapshotData();
            if (array_filter($data)) {
                return json(['code'=>1, 'data'=>$data], 200, $headers);
            }
        } catch (\Throwable $error) {
            // 不向匿名请求返回服务器路径、数据库错误或调用栈。
            error_log('board: snapshot unavailable');
        }
        return json(['code'=>0], 503, $headers + ['Retry-After'=>'60']);
    }

    // 固定数量的文件放在站点公开目录外。进程间互斥，避免同时刷新时重复查库。
    private function locked($key, callable $update)
    {
        $handle = fopen(RUNTIME_PATH . 'board-v1-' . $key . '.json', 'c+');
        if (!$handle) throw new \RuntimeException();
        try {
            if (!flock($handle, LOCK_EX)) throw new \RuntimeException();
            $old = json_decode(stream_get_contents($handle), true);
            $state = is_array($old) ? $old : [];
            $result = $update($state);
            if ($state !== $old) {
                $raw = json_encode($state, JSON_UNESCAPED_UNICODE);
                if ($raw === false || !rewind($handle) || !ftruncate($handle, 0)
                    || fwrite($handle, $raw) !== strlen($raw) || !fflush($handle)) {
                    throw new \RuntimeException();
                }
            }
            return $result;
        } finally {
            fclose($handle);
        }
    }

    // 只按服务器识别的来源计数，忽略客户端自报的转发头。按分钟轮换，不存原始地址。
    private function allowRequest()
    {
        $minute = intdiv(time(), 60);
        $id = hash('sha256', $minute . ':' . ($_SERVER['REMOTE_ADDR'] ?? 'local'));
        return $this->locked('rate-' . $id[0], function (&$state) use ($id, $minute) {
            if (($state['minute'] ?? null) !== $minute) $state = ['minute'=>$minute, 'counts'=>[]];
            $count = $state['counts'][$id] ?? 0;
            if ($count >= 120 || (!$count && count($state['counts']) >= 2048)) return false;
            $state['counts'][$id] = $count + 1;
            return true;
        });
    }

    private function snapshotData()
    {
        return $this->locked('feeds', function (&$state) {
            $now = time();
            if (($state['until'] ?? 0) > $now) return $state['data'];
            $data = [];
            foreach (['jobs','exams','fairs','firms'] as $name) {
                try {
                    $data[$name] = $this->$name($now);
                } catch (\Throwable $error) {
                    // 一个来源失败不覆盖其他来源，前端只短期沿用该栏上次的值。
                    error_log('board: unavailable feed ' . $name);
                    $data[$name] = null;
                }
            }
            $state = ['until'=>$now + 45, 'data'=>$data];
            return $data;
        });
    }

    private function listing($query, $order, $limit)
    {
        $page = $query->order($order)->paginate($limit, false, ['page'=>1, 'path'=>'/']);
        return ['total'=>(int)$page->total(),'items'=>array_values($page->items())];
    }

    // 与公开职位列表相同的上架、黑名单、企业审核与软删除条件。薪资使用原模型格式。
    private function jobs($now)
    {
        $query = Db::name('xilujob_job')->alias('j')
            ->join('__XILUJOB_COMPANY_PROFILE__ p','p.id=j.publisher_id','LEFT')
            ->join('__XILUJOB_ENTERPRISE_INFO__ e','e.company_id=j.publisher_id AND e.deletetime IS NULL','LEFT')
            ->join('__XILUJOB_AREA__ d','d.id=j.district_id','LEFT')
            ->join('__XILUJOB_AREA__ c','c.id=j.city_id','LEFT')
            ->join('__XILUJOB_EDUCATION_LEVEL__ l','l.id=j.education_level_id','LEFT')
            ->whereNull('j.deletetime')->where('j.status', Job::STATUS_ENABLED)->where('j.black',0)
            ->whereRaw('(p.id IS NULL OR p.audit_status=1)')
            ->field('j.job_name,j.type,j.salary_type,j.salary_min,j.salary_max,d.shortname AS district,c.shortname AS city,l.name AS degree,e.company_name,e.full_name');
        $list = $this->listing($query,'j.top desc,j.refresh_date desc,j.apply_count desc,j.id desc',30);
        foreach ($list['items'] as &$row) {
            $row['salary_text'] = (new Job($row))->salary_text;
            $row['company'] = trim((string)$row['company_name']) ?: $row['full_name'];
            unset($row['salary_type'],$row['salary_min'],$row['salary_max'],$row['company_name'],$row['full_name']);
        }
        return $list;
    }

    private function exams($now)
    {
        $query = Db::name('recruitexam_exam')->alias('e')
            ->join('__RECRUITEXAM_POLICY__ p','p.exam_id=e.id','LEFT')
            ->join('__RECRUITEXAM_NOTICE_REGION__ r','r.exam_id=e.id','LEFT')
            ->where('e.visibility','published')->where('e.opens','<=',$now)->where('e.closes','>',$now)
            ->whereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.settings,'$.cancelled')),'0') NOT IN ('1','true')")
            ->field('e.title,e.closes,r.region');
        return $this->listing($query,'e.id desc',12);
    }

    private function fairs($now)
    {
        $query = Db::name('xilujob_job_fairs')->whereNull('deletetime')
            ->where('status','normal')->where('start_date','>',$now)->field('name,address,start_date');
        return $this->listing($query,'end_date desc,id desc',12);
    }

    private function firms($now)
    {
        $rows = Db::name('xilujob_featured_company')->where('status',1)
            ->field('name')->order('weigh desc,id desc')->limit(50)->select();
        return ['total'=>count($rows),'items'=>array_values($rows)];
    }
}
