<?php
/**
 * This file is part of workerman.
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the MIT-LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @author walkor<walkor@workerman.net>
 * @copyright walkor<walkor@workerman.net>
 * @link http://www.workerman.net/
 * @license http://www.opensource.org/licenses/mit-license.php MIT License
 */

/**
 * 用于检测业务代码死循环或者长时间阻塞等问题
 * 如果发现业务卡死，可以将下面declare打开（去掉//注释），并执行php start.php reload
 * 然后观察一段时间workerman.log看是否有process_timeout异常
 */
//declare(ticks=1);
namespace addons\xilujob\chatprograms\GatewayWorker\Applications\YourApp;

use app\common\library\Token;
use app\common\model\User;
use think\Config;
use think\Db;
use think\Hook;
use \GatewayWorker\Lib\Gateway;

/**
 * 主逻辑
 * 主要是处理 onConnect onMessage onClose 三个方法
 * onConnect 和 onClose 如果不需要可以不用实现并删除
 */
class MyEvents
{
    /**
     * 当客户端连接上gateway完成websocket握手时触发的回调函数。
     * @param  [type] $client_id [description]
     * @param  [type] $data      [description]
     * @return [type]            [description]
     */
    public static function onWebSocketConnect($client_id, $data)
    {
        $token = $data['server']['HTTP_TOKEN'] ?? $data['get']['token'] ?? '';
        // 当没有用户token时关掉
        if (!$token) {
            Gateway::closeClient($client_id);
            return;
        }

        // Socket 重连只校验现有会话，保持账号登录审计字段原值。
        $tokenData = is_string($token) && strlen($token) <= 128 ? Token::get($token) : null;
        $userauth = empty($tokenData['user_id'])
            ? null
            : User::get(['id' => (int) $tokenData['user_id'], 'status' => 'normal']);
        if (!$userauth) {
            Gateway::closeClient($client_id, json_encode([
                'code' => 401,
                'msg' => '登录已失效',
                'type' => 'login',
                'data' => null,
            ]));
            return;
        }
        $upload = \app\common\model\Config::upload();
        // 上传信息配置后
        Hook::listen("upload_config_init", $upload);
        Config::set('upload', array_merge(Config::get('upload'), $upload));

        Gateway::bindUid($client_id, 'user_' . $userauth->id);
        $_SESSION['user_id'] = $userauth->id;
        $_SESSION['token'] = $token;
        // 返回当前用户的未读消息个数，
        // 返回当前表情包所有数组数据。
        // 返回当前用户头像、昵称、id。
        $chat = new \addons\xilujob\chatprograms\library\Chat();
        $return_data['chat_memes'] = $chat->chat_memes();
        $return_data['user_info'] = [
            'user_id' => $userauth->id,
            'nickname' => $userauth->nickname,
            'avatar' => $userauth->avatar,
            'gender' => $userauth->gender,
        ];
        $return_data = array_merge($return_data, $chat->init_data($userauth->id));
        $_SESSION['current_user'] = $return_data['user_info'];
        Gateway::sendToClient($client_id, json_encode([
            'code' => 1,
            'msg' => '请求成功',
            'type' => 'login',
            'data' => $return_data,
        ]));
    }

    /**
     * 当客户端发来消息时触发
     * @param int $client_id 连接id
     * @param mixed $message 具体消息
     */
    public static function onMessage($client_id, $message)
    {
        // 客户端传递的是json数据
        $message_data = json_decode($message, true, 16);
        if (!is_array($message_data) || !is_string($message_data['type'] ?? null)) {
            return true;
        }
        if (!isset($_SESSION['user_id']) || !$_SESSION['user_id']) {
            return true;
        }
        $userId = (int) $_SESSION['user_id'];
        if (!Token::check($_SESSION['token'] ?? '', $userId)
            || !Db::name('user')->where(['id' => $userId, 'status' => 'normal'])->value('id')) {
            Gateway::closeClient($client_id);
            return;
        }
        if($message_data['type'] == 'ping'){
            Gateway::sendToClient($client_id, json_encode([
                'code'  =>  1,
                'type'  =>  'pong',
                'msg'   =>  '',
                'data' =>   []
            ]));
            return;
        }
        // 只分发协议中的命令，业务类的内部方法不暴露给客户端。
        $function_name = $message_data['type'];
        if (!in_array($function_name, ['say', 'sessionlist', 'msglist', 'setread', 'getmessagecount', 'delsession', 'delchat'], true)) {
            return;
        }
        if (in_array($function_name, ['say', 'msglist', 'setread', 'delsession'], true)) {
            $peerId = filter_var($message_data['receive_user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$peerId || $peerId === $userId || !Db::name('user')->where(['id' => $peerId, 'status' => 'normal'])->value('id')) {
                return;
            }
            $message_data['receive_user_id'] = $peerId;
        }
        if ($function_name === 'delchat' && !filter_var($message_data['content'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            return;
        }
        if ($function_name === 'say' && !is_scalar($message_data['content'] ?? null)) {
            return;
        }
        $chat = new \addons\xilujob\chatprograms\library\Chat();
        $ret = $chat->$function_name($userId, $message_data);
        Gateway::sendToClient($client_id, json_encode($ret));
        // 删除会话只作用于当前用户，发送和撤回才同步给接收方。
        if ($ret['code'] == 1 && in_array($function_name, ['say', 'delchat'], true) && !empty($ret['data']['to_uid'])) {
            $receive_user_id = 'user_' . $ret['data']['to_uid'];
            if (Gateway::isUidOnline($receive_user_id)
                && Db::name('user')->where(['id' => $ret['data']['to_uid'], 'status' => 'normal'])->value('id')) {
                if($function_name == 'say'){
                    $ret['type'] = 'new_msg'; //返回消息类型
                }
                // 在线就转发消息给对应的uid
                Gateway::sendToUid($receive_user_id, json_encode($ret));
            }
        }
    }

    /**
     * 当用户断开连接时触发
     * @param int $client_id 连接id
     */
    public static function onClose($client_id)
    {
        // 向所有人发送
        // GateWay::sendToAll("$client_id logout\r\n");
    }

}
