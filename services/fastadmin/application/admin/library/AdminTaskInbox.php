<?php

namespace app\admin\library;

use addons\recruitexam\library\AnnouncementFeedback;
use think\Db;

final class AdminTaskInbox
{
    /** 待办只按业务队列汇总。每个队列独立校验入口权限，响应不包含用户或报名资料。 */
    public static function snapshot(Auth $auth): array
    {
        $items = [];
        $total = 0;
        $partial = false;
        $add = static function ($rule,$title,$group,$route,array $params,callable $read) use ($auth,&$items,&$total,&$partial) {
            if (!$auth->check($rule)) return;
            try {
                $count = (int)$read();
            } catch (\Exception $error) {
                // 个别模块未安装或不可用时保留其他队列，不将错误显示成零条。
                $count = null;
                $partial = true;
            }
            if ($count === 0) return;
            $total += $count ?? 0;
            $target = url($route);
            if ($params) {
                $target .= (strpos($target, '?') === false ? '?' : '&') . http_build_query($params);
            }
            $items[] = ['title'=>$title,'group'=>$group,'url'=>$target,'count'=>$count];
        };

        $tables = [
            ['company_profile','企业资质待审核','招聘', 'xilujob_company_profile','audit_status',2,true],
            ['company_profile','企业经办人待审核','招聘', 'xilujob_company_profile','personal_audit_status',2,true],
            ['job','职位待审核','招聘', 'xilujob_job','status',2,true],
            ['inform','职位举报待处理','招聘', 'xilujob_inform','deal_status',0,false],
            ['task_auth','个人实名待审核','用户', 'xilujob_task_auth','status','checked',false],
            ['feedback','用户反馈待处理','用户', 'xilujob_user_feedback','status',0,false],
            ['train_enroll','培训报名待处理','培训', 'xilujob_train_enroll','status',0,false],
            ['task_enroll','灵活用工报名待处理','灵活用工', 'xilujob_task_enroll','status',0,false],
        ];
        foreach ($tables as [$controller,$title,$group,$table,$field,$value,$softDelete]) {
            // FastAdmin 的通用搜索以列名参数填入表单，并在 AJAX 请求中生成 filter/op。
            $add("xilujob/$controller/index", $title, $group, "xilujob.$controller/index", [$field=>$value], static function () use ($table, $field, $value, $softDelete) {
                $query=Db::name($table)->where($field,$value);
                if ($softDelete) $query->whereNull('deletetime');
                return $query->count();
            });
        }

        $titles = [
            'submitted'=>'报考资格待初审','correction'=>'报考待补正',
            'conflict'=>'历史初审结果待核对','unseated'=>'准考证待排座',
            'score'=>'招考成绩待录入','refund'=>'招考待退款',
        ];
        if ($auth->check('recruitexam/exam/review')) {
            $canFinance = $auth->check('recruitexam/workflow/appeals');
            foreach (self::examQueues($canFinance) as $key=>$filter) {
                $add('recruitexam/exam/review',$titles[$key],'招考','recruitexam.exam/review',['queue'=>$key],static function () use ($filter) {
                    $query = Db::name('recruitexam_exam_apply')->alias('a')
                        ->join('__RECRUITEXAM_EXAM__ e','a.exam_id=e.id')
                        ->join('__RECRUITEXAM_PROGRESS__ p','p.application_id=a.id','LEFT');
                    $filter($query);
                    return $query->count();
                });
            }
        }
        $add('recruitexam/exam/review','招考未读反馈','招考','recruitexam.exam/review',['open_feedback'=>1],static function () {
            return AnnouncementFeedback::unread();
        });
        foreach (['pending'=>'招考申请待答复','score_pending'=>'成绩申诉待复核'] as $state=>$title) {
            $add('recruitexam/workflow/appeals',$title,'招考','recruitexam.workflow/appeals',['todo_state'=>$state],static function () use ($state) {
                return Db::name('recruitexam_appeal')->alias('r')->join('__RECRUITEXAM_EXAM_APPLY__ a','a.id=r.application_id')
                    ->where('r.state',$state)->count();
            });
        }
        return ['total'=>$total,'items'=>$items,'partial'=>$partial];
    }

    /** 招考工作台与待办菜单共用队列条件，确保计数与点击后看到的名单一致。 */
    public static function examQueues(bool $canFinance): array
    {
        $queues = [
            'submitted'=>static function($q){ $q->where('a.state','pending')->where(function($q){$q->whereNull('p.stage')->whereOr('p.stage','submitted');}); },
            'correction'=>static function($q){ $q->where('p.stage','correction'); },
            'conflict'=>static function($q){ $q->where(['a.state'=>'approved','p.stage'=>'submitted']); },
            'unseated'=>static function($q){ $q->whereIn('a.state',['approved','scored'])->where('a.ticket_banned',0)->where(function($q){$q->whereNull('p.seat')->whereOr('p.seat','');})->where(function($q){$q->whereNull('p.stage')->whereOr('p.stage','<>','submitted');}); },
            'score'=>static function($q){ $q->where(['a.state'=>'approved','a.ticket_banned'=>0,'p.stage'=>'interview']); },
        ];
        if ($canFinance) {
            $queues['refund']=static function($q){
                $q->whereIn('a.id',function($requests){
                    $requests->name('recruitexam_appeal')->field('application_id')->where('state','finance_pending')
                        ->whereNotIn('application_id',function($fees){$fees->name('recruitexam_fee')->field('application_id')->where('state','refunded');});
                });
            };
        }
        return $queues;
    }
}
