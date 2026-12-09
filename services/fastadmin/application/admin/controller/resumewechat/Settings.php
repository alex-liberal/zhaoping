<?php
namespace app\admin\controller\resumewechat;

use addons\resumewechat\library\Settings as Store;
use app\admin\model\AdminLog;
use app\common\controller\Backend;

class Settings extends Backend
{
    public function index()
    {
        AdminLog::setContent('微信支付设置');
        $message = '';
        if ($this->request->isPost()) {
            $this->token();
            $success = false;
            try {
                if ($this->request->post('action/s') === 'check') {
                    $effective=Store::read(true);
                    \addons\resumewechat\library\Client::validate($effective);
                    if ($effective['appid'] !== \addons\xilujob\library\Config::load()['app_id']) throw new \InvalidArgumentException('支付与小程序登录 AppID 不一致');
                    $message='已保存配置的格式、公私钥类型及小程序 AppID 检查通过；尚未发起交易或验证公网回调';
                } elseif ($this->request->post('action/s') === 'save') {
                    $settings = $secret = [];
                    foreach (Store::FIELDS as $field) $settings[$field] = trim((string) $this->request->post($field, '', null));
                    foreach (Store::SECRETS as $field) $secret[$field] = trim((string) $this->request->post($field, '', null));
                    Store::save($settings, $secret);
                    $message = '配置已保存';
                } else { throw new \InvalidArgumentException('无效操作'); }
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
