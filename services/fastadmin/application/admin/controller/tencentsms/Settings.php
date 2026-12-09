<?php
namespace app\admin\controller\tencentsms;

use addons\tencentsms\library\Settings as Store;
use app\admin\model\AdminLog;
use app\common\controller\Backend;

class Settings extends Backend
{
    public function index()
    {
        AdminLog::setContent('短信配置设置');
        $message = '';
        if ($this->request->isPost()) {
            $this->token();
            $success = false;
            try {
                if ($this->request->post('action/s') === 'test') {
                    if ($this->request->post('confirm_send/s') !== '1') throw new \InvalidArgumentException('请确认测试短信可能产生费用');
                    $receipt = \addons\tencentsms\library\Client::send($this->request->post('mobile/s', ''), (string) random_int(100000,999999));
                    $message = '当前厂商已受理测试短信（受理不等于送达）。请求号：'.($receipt['request_id'] ?: '未返回');
                } elseif ($this->request->post('action/s') === 'save') {
                    $settings = $secret = [];
                    foreach (Store::FIELDS as $field) $settings[$field] = trim((string) $this->request->post($field, '', null));
                    foreach (Store::SECRETS as $field) $secret[$field] = trim((string) $this->request->post($field, '', null));
                    Store::save($settings, $secret);
                    $message = '配置已保存';
                } else {
                    throw new \InvalidArgumentException('无效操作');
                }
                $success = true;
            } catch (\InvalidArgumentException | \RuntimeException $error) {
                $message = $error->getMessage();
            } catch (\Throwable $error) {
                $message = '操作失败，请检查配置与服务器环境';
            }
            if ($this->request->isAjax()) {
                return json(['code'=>$success ? 1 : 0,'msg'=>$message,'data'=>['__token__'=>$this->request->token()]]);
            }
        }
        [$settings,$configured] = Store::read();
        $this->view->assign(compact('settings','configured','message'));
        return $this->view->fetch();
    }
}
