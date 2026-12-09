<?php
namespace app\admin\library;

/**
 * 后台辅助接口归属表。普通动作仍按完整路由鉴权。
 * 新增免检声明不会自动放行，必须在这里明确所属业务。
 */
final class AdminAccess
{
    public static function allows(Auth $auth, string $path, $request): bool
    {
        $path = strtolower($path);
        if (in_array($path, ['index/index','index/logout'], true)) {
            return true; // 外层已验证登录，包含按本人权限生成的导航。
        }
        if (in_array($path, ['ajax/wipecache','ajax/weigh','xilujob/job/del_address',
            'xilujob/resume/save_module','xilujob/resume/del_module','xilujob/resume/multi'], true)
            && !$request->isPost()) {
            return false;
        }
        $rules = [
            'auth/group/roletree' => $request->post('id/d') ? 'auth/group/edit' : 'auth/group/add',
            'general/attachment/classify' => 'general/attachment/edit',
            'addon/get_table_list' => 'addon/index',
            'companycheck/settings/review' => 'xilujob/company_profile/enterprise_info',
            'xilujob/company_profile/detail' => 'xilujob/company_profile/index',
            'xilujob/company_profile/personal_info' => 'xilujob/company_profile/index',
            'xilujob/company_profile/enterprise_info' => $request->isPost() ? 'xilujob/company_profile/multi' : 'xilujob/company_profile/index',
            'xilujob/inform/search_list' => 'xilujob/inform/index',
            'xilujob/feedback/user_selectpage' => 'xilujob/feedback/edit,xilujob/inform/edit',
            'xilujob/resume/detail' => 'xilujob/resume/index',
            'xilujob/resume/save_module' => 'xilujob/resume/edit',
            'xilujob/resume/del_module' => 'xilujob/resume/edit',
            'xilujob/member/detail' => 'xilujob/member/index',
            'xilujob/member/export' => 'xilujob/member/index',
            'xilujob/member/freeze' => 'xilujob/member/multi',
            'xilujob/member/exist' => 'xilujob/member/add,xilujob/member/edit,xilujob/company_profile/add,xilujob/company_profile/edit',
            'xilujob/user_recommend_job/search_job' => 'xilujob/user_recommend_job/add',
            'xilujob/job/del_address' => 'xilujob/job/edit',
            'xilujob/job/working_place' => 'xilujob/job/add,xilujob/job/edit',
            'xilujob/job/select_company_address' => 'xilujob/job/add,xilujob/job/edit',
            'xilujob/job/select_company' => 'xilujob/job/add,xilujob/job/edit',
            'xilujob/job/area' => 'xilujob/job/index,xilujob/job/add,xilujob/job/edit',
            'xilujob/job_category/job_category' => 'xilujob/job/index,xilujob/job/add,xilujob/job/edit,xilujob/job_category/index',
            'xilujob/job_category/job_categories' => 'xilujob/job/index,xilujob/job/add,xilujob/job/edit,xilujob/job_category/index',
            'xilujob/site_city/select_city' => 'xilujob/site_city/index,xilujob/site_city/add,xilujob/site_city/edit',
            'category/selectpage' => 'category/index,category/add,category/edit',
            'xilujob/area/selectpage' => 'xilujob/area/index,xilujob/banner/add,xilujob/banner/edit',
            'xilujob/task/selectpage' => 'xilujob/task/index,xilujob/task_enroll/edit',
            'xilujob/task_category/selectpage' => 'xilujob/task_category/index,xilujob/task/add,xilujob/task/edit',
        ];
        foreach (['train_institution','train_category','train_major','train_level'] as $name) {
            $rules["xilujob/$name/selectpage"] = "xilujob/$name/index,xilujob/train_job/add,xilujob/train_job/edit";
        }
        foreach (['general/config','xilujob/config'] as $base) {
            foreach (['check','rulelist','selectpage','get_fields_list','get_table_list'] as $op) {
                $rules["$base/$op"] = "$base/edit,$base/add";
            }
        }
        if ($path === 'xilujob/dashboard/chart_data') {
            return $auth->check('xilujob/dashboard/index') && $auth->check($path);
        }
        if ($path === 'ajax/weigh') {
            return self::canSort($auth, $request->post('table/s',''));
        }
        if (in_array($path, ['ajax/category','ajax/area','ajax/icon','ajax/upload'], true)) {
            // 通用选择器只服务有业务权限的账号，上传还须有写权限。
            foreach ($auth->getRuleList() as $rule) {
                if ($rule === '*' || ($path !== 'ajax/upload' && $rule !== '')
                    || preg_match('~/(add|edit|upload|import|importscores)$~D', $rule)) {
                    return true;
                }
            }
            return false;
        }
        return $auth->check($rules[$path] ?? $path);
    }

    public static function canSort(Auth $auth, string $table): bool
    {
        // 不接受客户端指定任意模块的表和主键。
        if ($table === 'auth_rule') return $auth->isSuperAdmin();
        if ($table === 'category') return $auth->check('category/edit');
        if (!preg_match('/^xilujob_([a-z0-9_]+)$/D', $table, $m)) return false;
        return $auth->check('xilujob/'.$m[1].'/edit');
    }
}
