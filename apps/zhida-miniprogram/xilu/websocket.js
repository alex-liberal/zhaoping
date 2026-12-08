const self = {
	// 每个登录会话只保留一个连接，鉴权成功后再发送排队的消息。
	connectSocket: function() {
	  const app = getApp();
	  const config = app.globalData.chat_config;
	  const token = app.globalData.userinfo && app.globalData.userinfo.token;
	  const previous = config.SocketTask;
	  if (token && previous && this.connectionToken === token) {
	    return;
	  }

	  config.SocketTask = null;
	  this.authenticated = false;
	  clearTimeout(config.Timer);
	  config.Timer = null;
	  if (previous) previous.close({});
	  if (this.connectionToken !== token) {
	    config.ErrorMsg = [];
	    config.CurrentRetryCount = 0;
	    this.authenticationRejected = false;
	  }
	  this.connectionToken = token;
	  if (!token || !app.globalData.wsDomain) return;

	  const socket = uni.connectSocket({
	    url: app.globalData.wsDomain,
	    header: { token },
	    complete() {}
	  });
	  config.SocketTask = socket;
	  let rejected = false;
	  const isCurrent = () => config.SocketTask === socket;
	  const disconnect = () => {
	    if (!isCurrent()) return;
	    config.SocketTask = null;
	    this.authenticated = false;
	    clearTimeout(config.Timer);
	    config.Timer = null;
	    if (!rejected) {
	      config.Timer = setTimeout(() => this.retryWebSocket(), 3000);
	    }
	  };
	  // 网络错误和关闭事件可能连续发生，只安排一次重连。
	  config.Timer = setTimeout(() => {
	    if (!isCurrent()) return;
	    disconnect();
	    socket.close({});
	  }, 10000);
	  socket.onError(disconnect);
	  socket.onClose(disconnect);
	  socket.onMessage((event) => {
	    if (!isCurrent()) return;
	    let message;
	    try {
	      message = JSON.parse(event.data);
	    } catch {
	      return;
	    }
	    if (!message || typeof message !== 'object') return;
	    if (message.type === 'login') {
	      if (message.code !== 1 || !message.data) {
	        rejected = true;
	        this.authenticationRejected = true;
	        config.ErrorMsg = [];
	        clearTimeout(config.Timer);
	        socket.close({});
	        return;
	      }
	      this.authenticated = true;
	      config.CurrentRetryCount = 0;
	      clearTimeout(config.Timer);
	      const heartbeat = () => {
	        if (!isCurrent() || !this.authenticated) return;
	        this.wsSend({ type: 'ping' });
	        config.Timer = setTimeout(heartbeat, 25000);
	      };
	      config.Timer = setTimeout(heartbeat, 25000);
	      const queued = config.ErrorMsg.splice(0);
	      queued.forEach((item) => this.wsSend(item));
	    }
	    if (message.code === 0) {
	      uni.showModal({ title: '提示', content: message.msg || '消息操作失败', showCancel: false });
	      return;
	    }
	    if (this.authenticated) this.handleMsg(message);
	  });
	},
	retryWebSocket: function() {
	  const config = getApp().globalData.chat_config;
	  config.Timer = null;
	  if (config.CurrentRetryCount >= Math.min(config.MaxRetryCount, 5)) return;
	  config.CurrentRetryCount++;
	  this.connectSocket();
	},
	wsSend: function(message) {
	  const app = getApp();
	  const config = app.globalData.chat_config;
	  const token = app.globalData.userinfo && app.globalData.userinfo.token;
	  if (!token) return;

	  if (this.connectionToken !== token) this.connectSocket();
	  if (this.authenticated && config.SocketTask) {
	    config.SocketTask.send({
	      data: JSON.stringify(message || { type: 'ping' }),
	      fail: () => {
	        if (message && message.type === 'say') uni.showToast({ title: '消息未发送，请重试', icon: 'none' });
	      }
	    });
	    return;
	  }
	  if (!message || message.type === 'ping') return;
	  if (this.authenticationRejected) {
	    if (message.type === 'say') uni.showToast({ title: '请重新登录后发送消息', icon: 'none' });
	    return;
	  }
	  if (config.ErrorMsg.length >= 20) {
	    uni.showToast({ title: '聊天正在连接，请稍后重试', icon: 'none' });
	    return;
	  }
	  config.ErrorMsg.push(message);
	  if (!config.SocketTask && !config.Timer) this.connectSocket();
	},
	/**
	 * 推送来的消息处理
	 * @param {Object} ret
	 */
	handleMsg: function(ret) {
	  var app = getApp();
	
	  if(ret.code ==2){
		  return '';
	  }
	  switch (ret.type) {
		case 'login':
		  app.globalData.chat_config.emoList = ret.data.chat_memes; // 表情
		  app.globalData.chat_config.messageCount = ret.data.unread_num;
		   //底部未读消息
		  uni.$emit(app.globalData.Events.WebsocketMessageCount,ret.data.unread_num)
		  break;
		case 'session_list':
		  // 处理会话列表
		  this.handleSessionList(ret.data);
		  break;
	  case 'del_chat':
		  // 删除会话
		  uni.$emit('del_chat', ret.data);
		  break;
		case 'del_session':
		  // 删除会话
			uni.$emit('del_session', ret.data);
		  break;
		case 'msg_list':
		  // 聊天记录
		  var data = this.handleMsgList(ret);
		  uni.$emit('msg_list_callback', data);
		  break;
		case 'new_msg':
		  // 好友发消息
		  this.newMsgList(ret.data);
		  this.setMessageBadge()
		  break;
		case 'say':
		  //我发送的消息，推给我
		  uni.$emit('new_msg_callback', ret.data);
		  break;
		case 'set_read':
		  break;
		case "message_count":
		  // 设置底部菜单的角
		  app.globalData.chat_config.messageCount = ret.data.unread_num;
		  console.log(ret.data.unread_num);
		  uni.$emit(app.globalData.Events.WebsocketMessageCount,ret.data.unread_num)
		default:
		  break;
	  }
	},
	/**
	 * 发送消息
	 */
	sendMessage: function(receive_user_id,content, chat_type = 1) {
	  self.wsSend({
		type: 'say',
		receive_user_id: receive_user_id,
		content: content,
		chat_type: chat_type //类型:1=文字,2=图片,3=职位,4=投递,5=,6=人才,7=面试
	  });
	},
  
	//聊天进程列表分页
	handleSessionList: function(data) {
	  uni.$emit('session_list_callback', data);
	},
	/**
	 * 聊天消息列表
	 */
	handleMsgList: function(ret) {
	  var res = ret.data;
	  if (res.total == 0) {
		return {
		  data: res,
		  receive_user: ret.receiveuser
		};
	  }
	  var array = [];
	  var new_arr = [];
	  var min_time = res.data[res.data.length - 1].createtime;
	  var min_time_text = res.data[res.data.length - 1].createtime_text;
	  array[min_time_text] = [];
	  for (let index = res.data.length - 1; index >= 0; index--) {
		const v = res.data[index];
		// 处理表情包
		v.message = v.type == 1 ? self.changeEmotion(v.message) : v.message; // 如果当前时间和最早时间相差不超过10分钟，就分为一组
		if (v.createtime - min_time <= 600) {
		  array[min_time_text].push(v);
		} else {
		  min_time = v.createtime;
		  min_time_text = v.createtime_text;
		  if(array[min_time_text] == undefined ){
			  array[min_time_text] = [];
		  }
		  array[min_time_text].push(v);
		}
	  }
	  for (const key in array) {
		new_arr.push({
		  time: key,
		  data: array[key]
		});
	  }
	  res.data = new_arr;
	  return {
		data: res,
		receive_user: ret.receiveuser
	  };
	},
	//处理一个聊天列表分页-暂时未用到
	handle_msg_data: function(data) {
	  var new_arr = [];
  
	  data.message = data.type == 1 ? self.changeEmotion(data.message) : data.message;
	  new_arr.push({
		time: data.createtime_text,
		data: [data]
	  });
	  return {
		data: new_arr,
	  };
	},
	//好友发消息
	newMsgList: function(data) {
	  let pages = getCurrentPages();
	  if(pages[pages.length - 1].route == 'pages/public/chat'){
		//如果在聊天室
		uni.$emit('new_msg_callback', data);
	  }else{
		var currentPage = pages[pages.length - 1]; //获取当前页面的对象
		var url = currentPage.route; //当前页面url
  
		var arr = ['pages/public/index', 'pages/public/find_talent','pages/public/odd_job_center','pages/public/server','pages/public/profile','pages/public/message_list','pages/public/communicate_list','user/public/message_list'
		];
		if (arr.indexOf(url) == -1) {
		  return false;
		}else{
		  uni.$emit("refresh_session",{})
		}
	  }
	  // wx.vibrateLong({
	  // 	success: function() {
	  // 		console.log('震动成功');
	  // 		self.setMessageBadge(true);
	  // 	}
	  // });
	},
  
	/**
	 * 聊天消息-处理一个聊天记录按时间分组
	 */
	get_msg_list: function(receive_user_id, page) {
	  self.wsSend({
		type: 'msglist',
		page: page,
		receive_user_id: receive_user_id
	  });
	},
	// 设置底部菜单角标 有底部的页面onshow里都要调用该方法
	setMessageBadge: function(is_need_check = false) {
	  
	  if (is_need_check && getCurrentPages().length > 0) {
		var pages = getCurrentPages(); //获取加载的页面
		var currentPage = pages[pages.length - 1]; //获取当前页面的对象
		var url = currentPage.route; //当前页面url
  
		var arr = ['pages/public/index' ,'pages/public/find_talent','pages/public/odd_job_center','pages/public/server','pages/public/profile','pages/public/message_list','pages/public/communicate_list','user/public/message_list'
		];
		if (arr.indexOf(url) == -1) {
		  return false;
		}
	  }
	  //获取未读消息数
	  self.wsSend({
		type: 'getmessagecount'
	  });
	},
	//表情
	changeEmotion: function(contents) {
	  var emotions = getApp().globalData.chat_config.emoList;
	  var pattern1 = /\[[a-zA-Z\u4e00-\u9fa5]+\]/g;
	  // var pattern2 = /\[[\u4e00-\u9fa5]+\]/;
  
	  if (contents) {
		contents = contents.replace(new RegExp(/\<br>/, 'g'), '\n');
		contents = contents.replace(new RegExp(/\<br\/>/, 'g'), '\n');
	  }
  
	  var content = contents.match(pattern1);
	  var str = contents;
	  var now_str = contents;
	  var arr = [];
	  if (content == null)
		return [{
		  type: 1,
		  value: str
		}];
  
	  for (var i = 0; i < content.length; i++) {
		var src = '';
  
		for (var j = 0; j < emotions.length; j++) {
		  if (emotions[j].name == content[i]) {
			src = emotions[j].image;
			break;
		  }
		}
  
		if (!now_str) {
		  break;
		}
  
		var has_i = now_str.indexOf(content[i]);
  
		if (has_i != -1) {
		  arr.push({
			type: 1,
			value: now_str.substring(0, Number(has_i))
		  });
		  arr.push({
			type: 2,
			value: src
		  });
		  now_str = now_str.substring(Number(has_i) + Number(content[i].length));
  
		  if (i == content.length - 1) {
			arr.push({
			  type: 1,
			  value: now_str
			});
		  }
		}
	  }
  
	  return arr;
	},
  };
  
  module.exports = self;  
