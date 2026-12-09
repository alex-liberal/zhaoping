<?php

namespace app\admin\controller\companycheck;

use addons\companycheck\library\Gateway;
use app\admin\model\AdminLog;
use app\common\controller\Backend;
use think\Db;
use think\Session;

class Settings extends Backend
{
    protected $noNeedRight = ['review'];

    public function index()
    {
        AdminLog::setContent('企业核查配置与调试');
        [$config, $credential] = Gateway::settings();
        $message = '';
        $result = [];
        $formToken = Session::get('companycheck_settings_token');
        if (!is_string($formToken) || $formToken === '') {
            $formToken = bin2hex(random_bytes(32));
            Session::set('companycheck_settings_token', $formToken);
        }
        if ($this->request->isPost()) {
            $submitted = $this->request->post('companycheck_token/s', '');
            if (!hash_equals($formToken, $submitted)) {
                $this->error('企业核查页面已过期，请关闭该标签页后重新打开');
            }
            $success = false;
            try {
                if ($this->request->post('action/s') === 'save') {
                    $input = [];
                    foreach (Gateway::DEFAULTS as $field => $default) {
                        $input[$field] = trim($this->request->post($field . '/s', $default));
                    }
                    Gateway::validate($input);
                    $secretId = $this->request->post('secret_id', '', null);
                    $secretKey = $this->request->post('secret_key', '', null);
                    if ($secretId !== '' || $secretKey !== '') {
                        if ($secretId === '' || $secretKey === '') {
                            throw new \InvalidArgumentException('请同时填写 SecretId 和 SecretKey');
                        }
                        $credential = Gateway::seal((string) $secretId, (string) $secretKey);
                    }
                    if ($credential === '') {
                        throw new \InvalidArgumentException('首次配置必须填写 SecretId 和 SecretKey。接口地址和字段映射已预填');
                    }
                    Db::name('companycheck_setting')->insert(['id'=>1,'settings'=>json_encode($input),'credential'=>$credential], true);
                    $config = $input;
                    $message = '配置已保存。请发送一次测试请求确认凭据可用。';
                    $success = true;
                } elseif ($this->request->post('action/s') === 'test') {
                    if ($credential === '') {
                        throw new \InvalidArgumentException('当前未保存 SecretId 和 SecretKey。请填写两项，点击保存配置后再测试');
                    }
                    $result = Gateway::lookup($this->request->post('keyword/s', ''));
                    $success = (bool) ($result['name'] && $result['credit']);
                    $message = $result['name'] && $result['credit'] ? '网关请求成功，已提取核查字段' : '网关请求完成，未提取到完整企业信息，请检查返回字段映射';
                } else {
                    throw new \InvalidArgumentException('无效操作');
                }
            } catch (\InvalidArgumentException | \RuntimeException $error) {
                $message = $error->getMessage();
            } catch (\Throwable $error) {
                $message = '操作失败，请检查服务器环境';
            }
            if ($this->request->isAjax()) {
                return json(['code'=>$success ? 1 : 0,'msg'=>$message,'data'=>[
                    'result'=>$result,'configured'=>$credential !== '',
                ]]);
            }
        }
        $configured = $credential !== '';
        // config 是 FastAdmin 的 RequireJS 引导变量，业务配置不能覆盖，否则所有页面按钮脚本都无法启动。
        $this->view->assign('gatewayConfig', $config);
        $this->view->assign(compact('configured','message','result','formToken'));
        return $this->view->fetch();
    }

    public function review()
    {
        AdminLog::setContent('企业入驻工商核查');
        if (!$this->auth->check('xilujob/company_profile/index') || !$this->auth->check('xilujob/company_profile/enterprise_info')) {
            $this->error('没有企业入驻审核权限');
        }
        $id = $this->request->get('id/d');
        $company = \app\admin\model\xilujob\EnterpriseInfo::get(['company_id'=>$id]);
        if (!$id || !$company) {
            $this->error('企业入驻资料不存在');
        }
        $name = trim((string) $company->company_name);
        $credit = strtoupper(trim((string) $company->license_no));
        $message = '';
        $log = Db::name('companycheck_log')->where('company_id',$id)->order('id desc')->find();
        $result = $log ? json_decode($log['snapshot'], true) : [];
        if ($result && ($result['submitted_name'] !== $name || $result['submitted_credit'] !== $credit)) {
            $result = [];
            $message = '企业申报信息已变更，请重新核查';
        }
        if ($this->request->isPost()) {
            $this->token();
            try {
                $result = Gateway::lookup($credit ?: $name);
                $actualCode = strtoupper(trim($result['credit']));
                $matched = $name !== '' && preg_match('/^[0-9A-Z]{18}$/D',$credit) && $actualCode === $credit && $result['name'] === $name;
                $result += ['submitted_name'=>$name,'submitted_credit'=>$credit,'checked_at'=>date('Y-m-d H:i:s')];
                $result['outcome'] = $matched ? '名称与信用代码一致' : '信息不完整或不一致，请人工复核';
                Db::name('companycheck_log')->insert(['company_id'=>$id,'operator_id'=>$this->auth->id,
                    'outcome'=>$matched ? 'matched' : 'review','snapshot'=>json_encode($result,JSON_UNESCAPED_UNICODE),'created_at'=>time()]);
                $message = $result['outcome'];
            } catch (\InvalidArgumentException | \RuntimeException $error) {
                $message = $error->getMessage();
            } catch (\Throwable $error) {
                $message = '核查失败，请检查配置与服务器环境';
            }
        }
        $this->view->assign(compact('name','credit','message','result'));
        return $this->view->fetch();
    }
}
