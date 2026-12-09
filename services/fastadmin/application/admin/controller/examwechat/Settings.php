<?php
namespace app\admin\controller\examwechat;
use addons\examwechat\library\Settings as Store;
class Settings extends \app\common\controller\Backend {
 public function _initialize() {
  \app\admin\model\AdminLog::setContent('微信网页登录设置（不记录请求凭据）');
  parent::_initialize();
 }
 public function index() {
  // 后台全局日志钩子会记录 POST；在进入保存逻辑前移除敏感字段。
  $secrets=[];
  foreach (['mp_secret','web_secret','mini_secret'] as $field) {
   if ($field !== 'mini_secret') $secrets[$field]=(string)$this->request->post($field,'',null);
   unset($_POST[$field]);
  }
  $post=$this->request->post();unset($post['mp_secret'],$post['web_secret'],$post['mini_secret']);$this->request->post($post);
  \app\admin\model\AdminLog::setContent('微信网页登录设置（凭据不记录）');
  $message='';$checkResult='';
  if ($this->request->isPost()) {
   $this->token();$data=[];foreach (Store::FIELDS as $field) $data[$field]=trim((string)$this->request->post($field,'',null));
   try {
    if ($this->request->post('action/s')==='check') {
     $saved=Store::read(true);$issues=[];
     foreach(['web_appid'=>'网站应用 AppID','callback'=>'固定 HTTPS 回调 URL','return_url'=>'招考 H5 入口 URL','web_secret'=>'网站应用 AppSecret'] as $key=>$label)if(empty($saved[$key]))$issues[]=$label.' 未配置';
     if(!empty($saved['mp_appid']) && empty($saved['mp_secret'])) $issues[]='公众号 AppSecret 未配置';
     try{Store::validate($saved);}catch(\InvalidArgumentException $e){$issues[]=$e->getMessage();}
     if($issues)throw new \InvalidArgumentException(implode('；',array_unique($issues)));
     $checkResult='success';$message='配置检查通过。参数格式正确，密钥可正常读取。';
    }
    else {
     // 历史凭据留在加密存储中，网页登录设置不再接收或使用小程序凭据。
     $data['mini_appid'] = Store::read()['mini_appid'];
     Store::save($data,$secrets);$message='配置已保存';
    }
   } catch (\RuntimeException | \InvalidArgumentException $e) {
    // 后台直接提供可执行的配置指引，不沿用面向考生的“联系管理员”提示。
    $message=$e->getMessage();
    if($message==='招考微信登录尚未配置，请联系管理员')$message='尚未保存微信登录配置，请填写网站应用的 AppID、AppSecret，以及回调 URL 和招考 H5 入口 URL，然后保存。';
    elseif($message==='登录凭据不可用，请联系管理员')$message='已保存的微信登录凭据无法解密，请检查服务器加密密钥是否变更，或重新填写对应 AppSecret 并保存。';
    if($this->request->post('action/s')==='check')$checkResult='error';
   }
  }
  $this->view->assign('checkResult',$checkResult);$this->view->assign('settings',Store::read());$this->view->assign('message',$message);return $this->view->fetch();
 }
}
