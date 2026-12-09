<?php

namespace app\admin\controller;

use app\admin\model\AdminLog;
use app\admin\library\AdminMenuSearch;
use app\common\controller\Backend;
use think\Config;
use think\Hook;
use think\Session;
use think\Validate;

/**
 * 后台首页
 * @internal
 */
class Index extends Backend
{

    protected $noNeedLogin = ['login'];
    protected $noNeedRight = ['index', 'logout'];
    protected $layout = '';

    public function _initialize()
    {
        parent::_initialize();
        //移除HTML标签
        $this->request->filter('trim,strip_tags,htmlspecialchars');
    }

    /**
     * 后台首页
     */
    public function index()
    {
        // 沿用后台首页的会话校验，仅返回粒度有限的只读探测结果。
        if ($this->request->isGet() && $this->request->get('system_health/d', 0) === 1) {
            return $this->systemHealth();
        }
        if ($this->request->isGet() && $this->request->get('task_inbox/d', 0) === 1) {
            return json(\app\admin\library\AdminTaskInbox::snapshot($this->auth))
                ->header('Cache-Control', 'private, no-store');
        }
        $cookieArr = ['adminskin' => "/^skin\-([a-z\-]+)\$/i", 'multiplenav' => "/^(0|1)\$/", 'multipletab' => "/^(0|1)\$/", 'show_submenu' => "/^(0|1)\$/"];
        foreach ($cookieArr as $key => $regex) {
            $cookieValue = $this->request->cookie($key);
            if (!is_null($cookieValue) && preg_match($regex, $cookieValue)) {
                config('fastadmin.' . $key, $cookieValue);
            }
        }
        //左侧菜单
        list($menulist, $navlist, $fixedmenu, $referermenu) = $this->auth->getSidebar([
            'dashboard' => 'hot',
            'addon'     => ['new', 'red', 'badge'],
            'auth/rule' => __('Menu'),
        ], $this->view->site['fixedpage']);
        if ($this->request->isGet() && $this->request->get('menu_search/d', 0) === 1) {
            return json(['items' => \app\admin\library\AdminMenuSearch::find(
                $this->auth,
                $this->request,
                $menulist . $navlist,
                $this->request->get('q/s', '')
            )])->header('Cache-Control', 'private, no-store');
        }
        $action = $this->request->request('action');
        if ($this->request->isPost()) {
            if ($action == 'refreshmenu') {
                $this->success('', null, ['menulist' => $menulist, 'navlist' => $navlist]);
            }
        }
        $this->assignconfig('cookie', ['prefix' => config('cookie.prefix')]);
        $this->view->assign('menulist', $menulist);
        $this->view->assign('navlist', $navlist);
        $this->view->assign('fixedmenu', $fixedmenu);
        $this->view->assign('referermenu', $referermenu);
        $this->view->assign('title', __('Home'));
        return $this->view->fetch();
    }

    // 仅读取主机汇总值。采集受限时单项留空，避免显示虚假的零占用。
    private function serverResources()
    {
        $resources = ['cpu' => null, 'memory' => null, 'disk' => null];
        try {
            $total = disk_total_space(ROOT_PATH);
            $free = disk_free_space(ROOT_PATH);
            if ($total > 0 && $free !== false && $free <= $total) {
                $resources['disk'] = [$total - $free, $total];
            }
        } catch (\Throwable $error) {
            // 文件系统统计不可用时，继续采集其他指标。
        }
        try {
            $memory = file_get_contents('/proc/meminfo');
            if (preg_match('/^MemTotal:\s+(\d+)/m', $memory, $total)
                && preg_match('/^MemAvailable:\s+(\d+)/m', $memory, $available)
                && $total[1] > 0 && $available[1] <= $total[1]) {
                $resources['memory'] = [($total[1] - $available[1]) * 1024, $total[1] * 1024];
            }
        } catch (\Throwable $error) {
            // 部分主机限制 PHP 读取内核统计。
        }
        try {
            // 两次采样计算全部逻辑核的平均忙碌比例，排除 idle 与 iowait。
            $start = $this->cpuSample();
            if ($start) {
                usleep(200000);
                $end = $this->cpuSample();
                if ($end && $end[2] === $start[2] && $end[0] > $start[0]) {
                    $ticks = $end[0] - $start[0];
                    $idle = $end[1] - $start[1];
                    if ($idle >= 0 && $idle <= $ticks) {
                        $resources['cpu'] = [round(100 * ($ticks - $idle) / $ticks, 1), $end[2]];
                    }
                }
            }
        } catch (\Throwable $error) {
            // 读取失败时保留空值，下一轮重试。
        }
        return $resources;
    }

    private function cpuSample()
    {
        $stat = file_get_contents('/proc/stat');
        if (!$stat || !preg_match('/^cpu\s+([0-9 ]+)/', $stat, $line)) {
            return null;
        }
        $cores = preg_match_all('/^cpu\d+\s/m', $stat);
        // guest 已经包含在 user 和 nice，不能重复累加。
        $values = array_slice(preg_split('/\s+/', trim($line[1])), 0, 8);
        if (!$cores || count($values) < 5) {
            return null;
        }
        return [array_sum($values), $values[3] + $values[4], $cores];
    }

    private function systemHealth()
    {
        try {
            \think\Db::query('SELECT 1');
            $database = 'ok';
        } catch (\Exception $error) {
            // 响应中不返回 SQL、连接信息或异常详情。
            $database = 'error';
        }
        $maintenance = ['codeScan' => 'restricted', 'backup' => 'restricted'];
        if ($this->auth->isSuperAdmin()) {
            try {
                $maintenance = \addons\systembackup\library\Vault::environment()->monitorSummary();
            } catch (\Exception $error) {
                $maintenance = ['codeScan' => 'unknown', 'backup' => 'unknown'];
            }
        }
        return json([
            'service' => 'ok',
            'resources' => $this->serverResources(),
            'database' => $database,
            'codeConfig' => !config('app_debug') && config('fastadmin.login_failure_retry') ? 'ok' : 'warning',
        ] + $maintenance)->header('Cache-Control', 'private, no-store');
    }

    /**
     * 管理员登录
     */
    public function login()
    {
        $url = $this->request->get('url', '', 'url_clean');
        $url = $url ?: 'index/index';
        if ($this->auth->isLogin()) {
            Session::delete('referer');
            $this->redirect(AdminMenuSearch::loginTarget($this->auth, $this->request, $url));
        }
        $captchaOperation = $this->request->get('captcha_op/s', '');
        if ($captchaOperation !== '') {
            if ($captchaOperation === 'challenge' && ($this->request->isGet() || $this->request->isPost())) {
                return json(\app\common\library\HumanCaptcha::challenge('admin_login'))->header('Cache-Control', 'no-store');
            }
            if ($captchaOperation === 'verify' && $this->request->isPost()) {
                return json(\app\common\library\HumanCaptcha::verify('admin_login', $this->request->getContent()))
                    ->header('Cache-Control', 'no-store');
            }
            return json(['code' => 400, 'msg' => '验证请求无效'])->header('Cache-Control', 'no-store');
        }
        //保持会话有效时长，单位:小时
        $keeyloginhours = 24;
        if ($this->request->isPost()) {
            $username = $this->request->post('username');
            $password = $this->request->post('password', '', null);
            $keeplogin = $this->request->post('keeplogin');
            $token = $this->request->post('__token__');
            $rule = [
                'username'  => 'require|length:3,30',
                'password'  => 'require|length:3,30',
                '__token__' => 'require|token',
            ];
            $data = [
                'username'  => $username,
                'password'  => $password,
                '__token__' => $token,
            ];
            $validate = new Validate($rule, [], ['username' => __('Username'), 'password' => __('Password'), 'captcha' => __('Captcha')]);
            $result = $validate->check($data);
            if (!$result) {
                $this->error($validate->getError(), $url, ['token' => $this->request->token()]);
            }
            if (!\app\common\library\HumanCaptcha::consume('admin_login', $this->request->post('captcha/s', ''))) {
                $this->error('请完成人机验证', $url, ['token' => $this->request->token()]);
            }
            AdminLog::setTitle(__('Login'));
            $result = $this->auth->login($username, $password, $keeplogin ? $keeyloginhours * 3600 : 0);
            if ($result === true) {
                Hook::listen("admin_login_after", $this->request);
                Session::delete('referer');
                $url = AdminMenuSearch::loginTarget($this->auth, $this->request, $url);
                $this->success(__('Login successful'), $url, ['url' => $url, 'id' => $this->auth->id, 'username' => $username, 'avatar' => $this->auth->avatar]);
            } else {
                $msg = $this->auth->getError();
                $msg = $msg ? $msg : __('Username or password is incorrect');
                $this->error($msg, $url, ['token' => $this->request->token()]);
            }
        }

        // 根据客户端的cookie,判断是否可以自动登录
        if ($this->auth->autologin()) {
            Session::delete("referer");
            $this->redirect(AdminMenuSearch::loginTarget($this->auth, $this->request, $url));
        }
        $background = Config::get('fastadmin.login_background');
        $background = $background ? (stripos($background, 'http') === 0 ? $background : config('site.cdnurl') . $background) : '';
        $this->view->assign('keeyloginhours', $keeyloginhours);
        $this->view->assign('background', $background);
        $this->view->assign('title', __('Login'));
        $this->assignconfig('jsname', 'backend/admin-login');
        Hook::listen("admin_login_init", $this->request);
        return $this->view->fetch();
    }

    /**
     * 退出登录
     */
    public function logout()
    {

        if ($this->request->isPost()) {
            // 加强校验referer是否来自服务器，允许referer为空
            $referer = $this->request->server('HTTP_REFERER');
            if ($referer && strtolower(parse_url($referer, PHP_URL_HOST)) != strtolower($this->request->host())) {
                $this->error(__('Invalid request'));
            }

            $this->token();
            $this->auth->logout();
            Hook::listen("admin_logout_after", $this->request);
            $this->success(__('Logout successful'), 'index/login');
        }
        return $this->view->fetch();
    }

}
