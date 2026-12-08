<script>
	export default {
		onLaunch: function() {
			let app = this;
			if (app.globalData.primary != 'blue') {
				uni.setNavigationBarColor({
					frontColor: '#ffffff',
					backgroundColor: '#ff7100',
					animation: {
						duration: 300
					},
					success: (ret) => {
						console.log(ret);
					},
					fail(err) {
						console.log(err);
					}
				})
			} else {
				uni.setNavigationBarColor({
					frontColor: '#ffffff',
					backgroundColor: '#006eff',
					animation: {
						duration: 300
					},
				})
			}
			setTimeout(function() {
				// app初始化完成后再执行
				let userinfo = app.$core.getUserinfo();
				if (userinfo) {
					app.globalData.userinfo = userinfo;
					app.$chatIM.connectSocket();
				}
				if(userinfo && userinfo.group_id == 2 && userinfo.group_model.audit_status != 1){
					//企业的身份时查询下状态
					app.$core.get({url: '/xilujob.company/company',loading: false,success(ret, data) {
						userinfo.group_model.audit_status = ret.data.userinfo.group_model.audit_status;
						app.$core.setUserinfo(userinfo);
					}
				});
				}
				
			}, 1);

		},
		globalData: {
			//小程序配置的接口请求域名，为项目部署的服务器路径
			primary: 'blue', // 默认使用官网蓝色主题
			color: '#006eff',
			appid: '',
			// 微信端请求原有招聘接口，图片与附件使用当前招聘站点的资源域名。
			wsDomain: 'wss://www.qjyzt.cn/ws/chat',
			apiBaseUri: "https://www.qjyzt.cn/api",
			storageBaseUri: "https://www.qjyzt.cn",
			//阿里OSS的上传路径
			uploadOssStatus: false,
			alioss: {
				endpoint: 'https://bucket.oss-cn-shanghai.aliyuncs.com'
			},
			Events: {
				ConfigChange: "configChange",
				UserLogin: "userLogin",
				UserLogout: "userLogout",
				UserinfoChange: 'userinfoChange',
				UserinfoUpdate: "userinfoUpdate",
				UserProfileUpdate: "userProfileUpdate",
				UcenterInfoCompleteChange: "ucenterInfoCompleteChange",
				CurrentCityChange: 'currentCityChange',
				CurrentDistrictChange: 'currentDistrictChange',
				JobCreate: "jobCreate",
				JobUpdate: "jobUpdate",
				JobDelete: "jobDelete",
				InterviewCommentAdd: "interviewCommentAdd",
				ResumeFavAdd: "resumeFavAdd",
				ResumeFavRemove: "resumeFavRemove",
				JobFavAdd: 'JobFavAdd',
				JobFavRemove: 'JobFavRemove',
				CompanyFavRemove: "companyFavRemove",
				CompanyFavAdd: "companyFavAdd",
				ClearMessageCount: "clearMessageCount",
				RefreshUserCenter: "refreshUserCenter", //设置refresh标记，回到usercenter后刷新页面

				WebsocketMessageCount: 'websocketMessageCount'
			},
			config: {
				logo: '',
				platform_name: '',
				customer_qrcode: '',
				user_agreement: 0,
				privacy_agreement: 0
			},
			chat_config: {
				SocketTask: null,
				Timer: null,
				ErrorMsg: [],
				MaxRetryCount: 30, // 最大重连次数
				CurrentRetryCount: 0,
				ortherdata: null, //其他通用数据
				emoList: [], //表情
				messageCount: 0, //未读消息数
			},
			location: {
				latitude: '',
				longitude: ''
			},
			defaultCity: {
				id: 530300,
				name: '曲靖市',
			}

		},
		onShow: function(e) {

			if (e.query) {
				if (e.query.scene) {
					let scene = decodeURIComponent(e.query.scene);
					let options = {}
					for (var i = 0; i < scene.split('&').length; i++) {
						var arr = scene.split('&')[i].split('=');
						options[arr[0]] = arr[1];
					}
					if (options.uid != 'undefined' && options.uid > 0) {
						try {
							uni.setStorageSync('recom_pid', options.uid);
						} catch (e) {
							//TODO handle the exception
							console.log(e);
						}

					}
					if (options.group != 'undefined') {
						try {
							uni.setStorageSync('recom_group', options.group)
						} catch (e) {
							//TODO handle the exception
							console.log(e);
						}
					
					}
				}

			}
		},
		onHide: function() {
			console.log('App Hide')
		}
	}
</script>

<style lang="scss">
	@import "@/static/css/global.css";
	@import "@/uni_modules/uview-ui/index.scss";


	/* #ifdef APP-PLUS  || H5*/


	/deep/ .p_swiper .uni-swiper-dots {
		// 指示点整个区域
		right: 0;
		width: auto;
		left: auto;
	}

	/deep/ .find_swiper .uni-swiper-dots {
		// 指示点整个区域
		bottom: 62rpx;
	}

	.find_swiper .uni-swiper-dot-active {
		width: 30rpx;
		height: 15rpx;
		background: #FFFFFF;
		border-radius: 8rpx;
	}

	/* #endif */
	/* #ifdef MP-WEIXIN */

	.p_swiper .wx-swiper-dots.wx-swiper-dots-horizontal {

		right: 0;
		width: auto;
		left: auto;
	}

	.find_swiper .wx-swiper-dots.wx-swiper-dots-horizontal {
		bottom: 62rpx;

	}

	.find_swiper .wx-swiper-dot-active {
		width: 30rpx;
		height: 15rpx;
		background: #FFFFFF;
		border-radius: 8rpx;
	}

	/* #endif */
</style>
