let requestCompleteHandlers = [];
let requestLoadingCount = 0; //显示loading的次数，用户判定何时hideLoading
module.exports = {
	/**
	 * Make request with session info
	 * @param obj Object url, method, data, success, fail
	 */
	request: function(obj) {
		let userinfo = this.getCache('userinfo'),
			currentCity = this.getCurrentCity();
			currentDistrict = this.getCurrentDistrict();
		obj.header = obj.header || {};
		obj.header.cityid = currentCity.id;
		if (userinfo) {
			obj.header.token = userinfo.token;
		}
		if (!/^http/.test(obj.url)) {
			obj.url = getApp({
				allowDefault: true
			}).globalData.apiBaseUri + (/^\//.test(obj.url) ? obj.url : '/' + obj.url);
		}
		let successCall = obj.success;
		let failCall = obj.fail;
		let that = this;
		obj.success = function(res) {
			if (!res.data || typeof res.data !== 'object' || res.data.code !== 1) {
				if (res.data && res.data.code === 401 && userinfo
					&& that.getCache('userinfo') && that.getCache('userinfo').token === userinfo.token) {
					that.logout();
				}
				obj.fail(res);
				return;
			}
			if (typeof successCall === 'function') {
				setTimeout(() => {
					successCall(res.data, res);
				}, 1);

			}
		};
		obj.fail = function(res) {
			setTimeout(() => {
				let showMsg = true;
				//console.log(typeof failCall)
				if (typeof failCall === 'function') {
					showMsg = failCall(res.data, res);
				}
				if (showMsg !== false) {
					uni.showToast({
						'title': (res.data ? res.data.msg || '网络错误' : '网络错误'),
						icon: "none"
					})
				}
			}, 1);
		};
		obj.complete = function(res) {
			if (obj.loading !== false) {
				if (--requestLoadingCount <= 0) {
					requestLoadingCount = 0;
					uni.hideLoading();
				}

			}
			for (let i in requestCompleteHandlers) {
				if (typeof requestCompleteHandlers[i] === 'function') {
					requestCompleteHandlers[i].apply(this, [res.data, res]);
				}
			}
		};
		if (obj.loading !== false) {
			//转菊花，遮蔽操作
			requestLoadingCount++;
			uni.showLoading({
				title: '',
				mask: true
			});
		}
		return uni.request(obj);
	},
	// 发起GET
	get: function(obj) {
		obj.method = 'GET';
		return this.request(obj);
	},
	// 发起POST
	post: function(obj) {
		obj.method = 'POST';
		return this.request(obj);
	},
	//
	onRequestComplete: function(fn) {
		for (let i in requestCompleteHandlers) {
			if (requestCompleteHandlers[i] === fn) {
				//已经有同一个实例, 退出
				return;
			}
		}
		requestCompleteHandlers.push(fn);
	},
	// uploadFile obj.filePath[required]
	// obj.header[optional], obj.success[optional], obj.fail[optional]
	// return res.data.data.url
	uploadFile: function(obj) {
		// obj = Object.assign({url: '/common/upload_qiniu', name: 'file'}, obj);
		let userinfo = this.getCache('userinfo');
		let header = {}
		if (userinfo) {
			header = userinfo.token ? {
				token: userinfo.token
			} : '';
		}
		let tempFilePath = obj.filePath;
		let successCb = obj.success;
		let failCb = obj.fail;
		let fileSystemManager = uni.getFileSystemManager();
		fileSystemManager.getFileInfo({
			filePath: tempFilePath,
			success: res => {
				if (getApp().globalData.uploadOssStatus) {
					let size = res.size;
					let md5 = res.digest;
					let nameParts = tempFilePath.split('.');
					let suffix = nameParts[nameParts.length - 1];
					this.post({
						url: getApp().globalData.apiBaseUri + '/xilujob.common/params',
						data: {
							md5: md5,
							name: 'nouse.' + suffix
						},
						success: (ret, response) => {
							//拿到签名，直传alioss
							let key = ret.data.key; //存储路径
							uni.uploadFile({
								name: 'file',
								filePath: tempFilePath,
								formData: {
									key: ret.data.key,
									OSSAccessKeyId: ret.data.id,
									success_action_status: 200,
									policy: ret.data.policy,
									signature: ret.data.signature
								},
								url: getApp().globalData.alioss.endpoint,
								success: res => {
									if (res.statusCode !== 200) {
										if (typeof failCb === 'function') {
											res.data = {
												code: 0,
												msg: '上传阿里云OSS失败'
											};
											failCb(res.data, res);
										} else {
											uni.showToast({
												'title': "上传阿里云OSS失败",
												icon: "none"
											})
										}
										return;
									}
									res.data = {
										code: 1,
										data: {
											url: getApp().globalData
												.storageBaseUri + '/' +
												key
										}
									};
									successCb(res.data, res);
								},
								fail: (res) => {
									if (typeof failCb === 'function') {
										res.data = {
											code: 0,
											msg: '上传阿里云OSS失败'
										};
										failCb(res.data, res);
									} else {
										uni.showToast({
											'title': "上传阿里云OSS失败",
											icon: "none"
										})
									}
								}
							});
						},
						fail: (ret, response) => {
							if (typeof failCb === 'function') {
								return failCb(ret, response);
							}
						}
					});
				} else {
					uni.showLoading({
						title: '上传中'
					})
					uni.uploadFile({
						name: 'file',
						filePath: tempFilePath,
						formData: {

						},
						url: getApp().globalData.apiBaseUri + '/xilujob.common/upload',
						header: header,
						success: res => {
							uni.hideLoading();
							if (res.statusCode !== 200) {
								if (typeof failCb === 'function') {
									res.data = {
										code: 0,
										msg: '上传失败'
									};
									failCb(res.data, res);
								} else {
									uni.showToast({
										'title': "上传失败",
										icon: "none"
									})
								}
								return;
							}
							let data = JSON.parse(res.data);
							if (data.code == 1) {
								data = {
									code: 1,
									data: {
										url: data.data.fullurl
									}
								};
								successCb(data, res);
							} else {
								uni.showToast({
									'title': "上传失败",
									icon: "none"
								})
							}
						},
						fail: (res) => {
							uni.hideLoading();
							if (typeof failCb === 'function') {
								res.data = {
									code: 0,
									msg: '上传失败'
								};
								failCb(res.data, res);
							} else {
								uni.showToast({
									'title': "上传失败",
									icon: "none"
								})
							}
						}
					});
				}
			},
			error: res => {
				console.log(res);
			}
		});
	},
	uploadFileH5(obj) {
		// obj = Object.assign({url: '/common/upload_qiniu', name: 'file'}, obj);
		let userinfo = this.getCache('userinfo');
		let header = {}
		if (userinfo) {
			header = userinfo.token ? {
				token: userinfo.token
			} : '';
		}
		let tempFilePath = obj.filePath;
		let successCb = obj.success;
		let failCb = obj.fail;
		uni.getFileInfo({
			filePath: tempFilePath,
			success: res => {
				if (getApp().globalData.uploadOssStatus) {
					let size = res.size;
					let md5 = res.digest;
					let nameParts = tempFilePath.split('.');
					let suffix = nameParts[nameParts.length - 1];
					this.post({
						url: getApp().globalData.apiBaseUri + 'xilujob.common/params',
						data: {
							md5: md5,
							name: 'nouse.' + suffix
						},
						success: (ret, response) => {
							//拿到签名，直传alioss
							let key = ret.data.key; //存储路径
							uni.uploadFile({
								name: 'file',
								filePath: tempFilePath,
								formData: {
									key: ret.data.key,
									OSSAccessKeyId: ret.data.id,
									success_action_status: 200,
									policy: ret.data.policy,
									signature: ret.data.signature
								},
								url: getApp().globalData.alioss.endpoint,
								success: res => {
									if (res.statusCode !== 200) {
										if (typeof failCb === 'function') {
											res.data = {
												code: 0,
												msg: '上传阿里云OSS失败'
											};
											failCb(res.data, res);
										} else {
											uni.showToast({
												'title': "上传阿里云OSS失败",
												icon: "none"
											})
										}
										return;
									}
									res.data = {
										code: 1,
										data: {
											url: getApp().globalData
												.storageBaseUri + '/' + key
										}
									};
									successCb(res.data, res);
								},
								fail: (res) => {
									if (typeof failCb === 'function') {
										res.data = {
											code: 0,
											msg: '上传阿里云OSS失败'
										};
										failCb(res.data, res);
									} else {
										uni.showToast({
											'title': "上传阿里云OSS失败",
											icon: "none"
										})
									}
								}
							});
						},
						fail: (ret, response) => {
							if (typeof failCb === 'function') {
								return failCb(ret, response);
							}
						}
					});
				} else {
					uni.showLoading({
						title: '上传中'
					})
					uni.uploadFile({
						name: 'file',
						filePath: tempFilePath,
						formData: {

						},
						url: getApp().globalData.apiBaseUri + '/common/upload',
						header: header,
						success: res => {
							uni.hideLoading();
							//console.log(res);
							if (res.statusCode !== 200) {
								if (typeof failCb === 'function') {
									res.data = {
										code: 0,
										msg: '上传失败'
									};
									failCb(res.data, res);
								} else {
									uni.showToast({
										'title': "上传失败",
										icon: "none"
									})
								}
								return;
							}
							let data = JSON.parse(res.data);
							if (data.code == 1) {
								data = {
									code: 1,
									data: {
										url: data.data.fullurl
									}
								};
								successCb(data, res);
							} else {
								uni.showToast({
									'title': "上传失败",
									icon: "none"
								})
							}
						},
						fail: (res) => {
							uni.hideLoading();
							if (typeof failCb === 'function') {
								res.data = {
									code: 0,
									msg: '上传失败'
								};
								failCb(res.data, res);
							} else {
								uni.showToast({
									'title': "上传失败",
									icon: "none"
								})
							}
						}
					});
				}
			},
			error: res => {
				console.log(res);
			}
		});
	},
	setUserinfo(user) {
		if (!user) {
			return false;
		}
		this.setCache('userinfo', user);
	},
	// 获取当前登录用户信息
	getUserinfo(forceLogin = false) {
		let userinfo = this.getCache('userinfo');
		if (!userinfo && forceLogin) {
			// #ifdef MP-WEIXIN
			this.openLoginSheet();
			// #endif
			// #ifndef MP-WEIXIN
			uni.showModal({
				title: '需要登录',
				content: '此操作需要登录。你也可以暂不登录并继续浏览。',
				cancelText: '暂不登录',
				confirmText: '去登录',
				success: ({confirm}) => {
					if (confirm) uni.navigateTo({url: '/pages/public/login'});
				}
			});
			// #endif
			return false;
		}
		return userinfo;
	},
	notifyLogin(user) {
		uni.$emit(getApp().globalData.Events.UserLogin, user);
	},
	openLoginSheet(afterLogin) {
		const pages = getCurrentPages();
		const page = pages[pages.length - 1];
		const sheet = page && page.selectComponent && page.selectComponent('#zhida-auth-sheet');
		if (sheet) sheet.open(afterLogin);
	},
	//登出
	logout() {
		this.removeCache('userinfo');
		try{
		getApp().globalData.userinfo = null;
		uni.$emit(getApp().globalData.Events.UserLogout, {})
		}catch(e){

		}
	},
	//获取城市
	getCurrentCity() {
		return this.getCache(getApp().globalData.Events.CurrentCityChange, getApp().globalData.defaultCity);
	},
	//设置城市
	setCurrentCity(city) {
		this.setCache(getApp().globalData.Events.CurrentCityChange, city);
		uni.$emit(getApp().globalData.Events.CurrentCityChange, city)
	},
	//获取区县
	getCurrentDistrict(){
		return this.getCache(getApp().globalData.Events.CurrentDistrictChange, getApp().globalData.defaultDistrict);
	},
	//获取经纬度
	getLatLng(obj){
		uni.getLocation({
			type: 'gcj02',
			success: function (res) {
				obj.success(res)
			},
			fail: function(res){
				if(typeof obj.fail == 'function'){
					obj.fail(res)
				}
			}
		});
	},
	//获取定位
	getLocation(){
		var that = this;
		uni.getLocation({
			type: 'gcj02',
			success: function (res) {
				getApp().globalData.location.latitude = res.latitude;
				getApp().globalData.location.longitude = res.longitude;
				that.getCityByLat(res.latitude,res.longitude)
			},
			fail: function(res){
				that.setCurrentCity(that.getCurrentCity());
			}
		});
	},
	getCityByLat(lat,lng){
		this.post({url: 'xilujob.common/get_city_by_lat',loading: false,data: {lat: lat,lng: lng},success: (ret, response) => {
				this.setCurrentCity(ret.data);
			},
			fail: (ret, response) => {
				// uni.showToast({
				// 	title: '城市未开放',
				// 	icon:'none'
				// });
				this.setCurrentCity(this.getCurrentCity());
				return false;
			}
		});
	},

	//打开地图
	async getChooseLocation(params) {
		return await (new Promise(function(resolve, reject) {
			uni.chooseLocation({
				latitude: params.lat,
				longitude: params.lng,
				success:res=>{
					if(res.errMsg=='chooseLocation:ok'){
						resolve({
							name: res.name,
							address: res.address,
							lat: res.latitude,
							lng: res.longitude
						})
					}else{
						uni.showToast({title: '选择失败',icon:'none'})
					}
				},fail:res=>{
					uni.showToast({title: '选择失败',icon:'none'})
				}
			})
		}));
	},

	// 获取缓存数据
	getCache: function(key, defaultValue) {
		let timestampNow = +new Date() / 1e3,
			result = "";
		timestampNow = parseInt(timestampNow);
		try {
			(result = uni.getStorageSync(key + getApp().globalData.appid)).expire > timestampNow || 0 == result
				.expire ? result = result.value : (result = "",
					this.removeCache(key));
		} catch (e) {
			result = void 0 === defaultValue ? "" : defaultValue;
		}
		return result || defaultValue;
	},
	// 设置缓存数据
	setCache: function(key, value, expireInSeconds) {
		let timestampNow = +new Date() / 1e3,
			result = true,
			a = {
				expire: expireInSeconds ? timestampNow + parseInt(expireInSeconds) : 0,
				value: value
			};
		try {
			uni.setStorageSync(key + getApp().globalData.appid, a);
		} catch (e) {
			result = false;
		}
		return result;
	},
	// 移除缓存数据
	removeCache: function(key) {
		let result = true;
		try {
			uni.removeStorageSync(key + getApp().globalData.appid);
		} catch (e) {
			result = false;
		}
		return result;
	},
	//获取年份
	getYears(isJin=false) {
	  let years = isJin?['至今']:[];
	  const currentYear = new Date().getFullYear();
	  for (let i = currentYear; i >= 1900; i--) {
		years.push(i.toString());
	  }
	  return years;
	},
	//获取月份
	getMonths() {
	  let months = [];
	  for (let i = 1; i <= 12; i++) {
		months.push(i < 10 ? '0' + i : i.toString()); // 月份补0显示
	  }
	  return months;
	},
	//支付
	payment(wxconfig,cb,failed) {
		//#ifdef MP-WEIXIN
		uni.requestPayment({
			provider: 'wxpay',
			timeStamp: wxconfig.timeStamp,
			nonceStr: wxconfig.nonceStr,
			package: wxconfig.package,
			signType: wxconfig.signType,
			paySign: wxconfig.paySign,
			success: function(res) {
				uni.showToast({
					title: '支付成功'
				});
				if(typeof cb == 'function') cb()
			},
			fail: function(err) {
				uni.showToast({
					title: '支付失败',
					icon: 'none'
				});
				if(typeof failed == 'function') failed()
			}
		});
		//#endif
	},
	// 每次发起授权都使用新的微信登录凭据，向授权页回传绑定状态和失败原因。
	wxLogin(success, fail, pcAccount = null) {
		const reportFailure = (message, response) => {
			if (typeof fail === 'function') fail(message, response);
		};
		uni.login({
			provider: 'weixin',
			timeout: 10000,
			success: ({code}) => {
				if (!code) {
					reportFailure('未获取到微信登录凭据，请重试');
					return;
				}
				this.post({
					url: pcAccount ? 'xilujob.user/pc_link_login' : 'xilujob.user/wxloginwithoutphone',
					timeout: 12000,
					loading: false,
					data: pcAccount ? {code, mobile: pcAccount.mobile, sms_code: pcAccount.smsCode} : {code},
					success: ({data}) => {
						if (!data || !data.third || !data.third.third_id) {
							reportFailure('微信授权凭据未返回，请重试');
							return;
						}
						success(data);
					},
					fail: (result, response) => {
						reportFailure(result && result.code !== 500 && result.msg, response);
						return false;
					}
				});
			},
			fail: () => reportFailure('微信登录授权失败，请重试')
		});
	},
};
