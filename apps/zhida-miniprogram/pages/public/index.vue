<template>
	<view :class="[primarySize()]">
		<view class="page-foot" v-if="userinfo && userinfo.group_id==2">
			<Footer :identity="2" :footState="0" :num="megNum"></Footer>
		</view>
		<view class="page-foot" v-else>
			<Footer :identity="1" :footState="0" :num="megNum"></Footer>
		</view>
		<view class="container">
			<hx-navbar ref="hxnb" :config="config">
				<view class="pl30 flex-box" slot="max">
					<image v-if="logo" :src="logo" mode="aspectFill" class="logo"></image>
					<view class="fwb fs36 colf pl10">{{platform_name}}</view>
				</view>
			</hx-navbar>
			<swiper v-if="banners.length" class="bg_img" circular :autoplay="true" :interval="3000" :duration="1000">
				<swiper-item v-for="banner in banners" :key="banner.id" @click="bindBannerJump(banner.minapp_url)">
					<image :src="banner.displayImage" mode="aspectFill" class="bg_img" @error="restoreBanner(banner)"></image>
				</swiper-item>
			</swiper>
			<!-- 首屏先显示包内招聘横幅，后台配置到达后按最新顺序展示或收起。 -->
			<!-- #ifdef MP-WEIXIN -->
			<image v-else-if="!bannersLoaded" class="bg_img" src="/static/public/home-cover.jpg" mode="aspectFill" aria-label="招聘服务"></image>
			<!-- #endif -->
			<!-- #ifndef MP-WEIXIN -->
			<view v-else-if="!bannersLoaded" class="bg_img"></view>
			<!-- #endif -->
			<view class="pt30"></view>
			<view class="pr z2  plr30 pb30">
				<view class="flex-box search_nav">
					<!-- 城市切换 -->
					<navigator class="flex-box" url="/pages/public/locate" hover-class="none">
						<image :src="iconPath('icon_address.png')" mode="widthFix" class="ico25"></image>
						<view class="address_nav fwb fs24 col2 m-ellipsis">
							{{currentCity?currentCity.name:''}}
						</view>
						<image src="@/static/public/arrow_down.png" mode="widthFix" class="ico17"></image>
					</navigator>
					<navigator class="flex-box flex-grow-1" url="/pages/public/search_result" hover-class="none">
						<text class="inp_nav flex-grow-1 colnor">请输入职位或公司</text>
						<image src="@/static/public/icon_search.png" mode="aspectFill" class="ico28"></image>
					</navigator>
				</view>
				<!-- 金刚区 -->
				<view class="home-shortcuts clearfix col6 fs24 pt20">
					<template>
						<view class="quick_link1" v-for="(item,index) in navigation" @click="onNavigation(item)">
							<image :src="item.icon_image_text" mode="aspectFill" class="quick_icon" :class="{'theme-blue-icon': isOriginalOrangeIcon(item.icon_image_text)}"></image>
							<view class="mt15">{{item.name}}</view>
						</view>
					</template>
				</view>
				<view>
					<view class="notice_con flex-box">
						<view class="notice_line"></view>
						<navigator url="/pages/user/policy_list" hover-class="none" class="notice_tit">
							<text>招聘</text>公告
						</navigator>
						<swiper circular indicator-color='#E1E1E1' @change="swiperTextchange" autoplay vertical
							class="flex-grow-1 swiper_text" interval="5000" :duration="500">
							<swiper-item v-for="(item,index) in newsBanners">
								<navigator hover-class="none" url="/pages/user/policy_list">{{item.title}}
								</navigator>
							</swiper-item>
						</swiper>
						<view class="swiper_text_cir">
							<view v-for="(item,index) in newsBanners" :class="[text_current==index?'active':'']">
							</view>
						</view>
					</view>
				</view>

				<!-- 名企推荐 -->
				<view class="pt15">
					<navigator url="/pages/user/business_list?recommended=1" hover-class="none" class="business_tit flex-box">
						<view class="flex-grow-1">名企推荐</view>
						<image src="@/static/public/arrow-r.png" mode="aspectFit" class="arrow-r"></image>
					</navigator>
					<view class="business_main">
						<business-list v-if="companies.length" :business-list="companies"></business-list>
					</view>
				</view>

				<!-- 列表 -->
				<view class="pt15" v-if="!userinfo || userinfo.group_id == 1">
					<view class="filtrate_wrap">
						<view class="flex-box flex-align-start">
							<view class="filtrate_scroll " style="flex: 1;">
								<view class="business_tit filtrate_tab" :class="[tabIndex==index?'active':'']"
									@click="bindTabChange(index)" v-for="(item,index) in tab" :key="index">{{item}}
								</view>
							</view>
						</view>
					</view>
					<job-list v-if="jobs.length" :jobs="jobs" style="--job-card-shadow: 0 6rpx 18rpx rgba(17, 45, 84, 0.14), 0 2rpx 6rpx rgba(17, 45, 84, 0.06);"></job-list>
					<template v-if="tabIndex!=0 || jobsMore.retry">
						<view class="nothing" v-if="jobsMore.nothing">
							<image src="@/static/public/icon_nothing.png" mode="aspectFit"></image>
							<text>暂无职位</text>
						</view>
						<view class="g-btn3-wrap" v-else>
							<view class="g-btn3" @click="fetchJob()">{{jobsMore.text}}</view>
						</view>
					</template>
				</view>
				<!-- 列表 -->
				<view class="pt15" v-if="userinfo && userinfo.group_id == 2">
					<view class="filtrate_wrap">
						<view class="flex-box flex-align-start">
							<view class="filtrate_scroll " style="flex: 1;">
								<view class="business_tit filtrate_tab active">人才推荐</view>
							</view>
						</view>
					</view>
					<resume-list v-if="resumes.length" :resumes="resumes"></resume-list>
				</view>
			</view>
		</view>
	</view>
</template>

<script>
	import jobList from '../../components/job-list/job-list.vue';
	import resumeList from '../../components/resume-list/resume-list.vue';
	import businessList from '../../components/business-list/business-list.vue';
	// 仅替换这三张内容已核对的原图。后台更换轮播或使用外部图片时直接显示新地址。
	const mobileCovers = {
		'/uploads/20261202/d5b7bc64b0f4dda5e8b2656a425b3e67.png': '/assets/img/miniapp-banners/d5b7bc64b0f4dda5e8b2656a425b3e67.jpg',
		'/uploads/20261202/73786384da633e0a7986fc4793febd84.png': '/assets/img/miniapp-banners/73786384da633e0a7986fc4793febd84.jpg',
		'/uploads/20261202/f2c0aedff7cc4e82762299ee11059bac.png': '/assets/img/miniapp-banners/f2c0aedff7cc4e82762299ee11059bac.jpg',
	};
	// #ifdef MP-WEIXIN
	mobileCovers['/uploads/20261202/d5b7bc64b0f4dda5e8b2656a425b3e67.png'] = '/static/public/home-cover.jpg';
	// #endif
	const app = getApp();
	// 推荐卡片只展示第一个工作地点。裁掉职位正文、企业详情等字段，避免 Vue 递归处理整份接口响应。
	function recommendedJobCard(job) {
		const place = job.locations?.[0] || job;
		const company = job.enterpriseinfo;
		return {
			id: job.id, job_name: job.job_name, salary_text: job.salary_text,
			in_hurry: job.in_hurry, red_packet: job.red_packet, red_packet_instruction: job.red_packet_instruction,
			direct: job.direct, shop: job.shop, top: job.top,
			education_level: {name: job.education_level?.name || ''},
			work_experience: {name: job.work_experience?.name || ''},
			benefits: (job.benefits || []).map(benefit => ({name: benefit.name})),
			enterpriseinfo: company && {company_name: company.company_name, logo: company.logo},
			distance: place.distance, city: {name: place.city?.name || ''}, district: {name: place.district?.name || ''}
		};
	}
	export default {
		components: {
			jobList,
			resumeList,
			businessList
		},
		data() {
			return {
				config: {
					color: '#101010',
					back: false,
					maxSlot: true,
					//背景颜色;参数一：透明度（0-1）;参数二：背景颜色（array则为线性渐变，string为单色背景）
					backgroundColor: [1, 'var(--primary)'],
					slideBackgroundColor: [1, 'var(--primary)'],
					statusBarFontColor: ['#ffffff', '#ffffff']
				},
				megNum: 0,
				logo: '',
				platform_name: '',
				currentCity: null,
				banners: [],
				bannersLoaded: false,
				navigation: [],
				newsBanners: [],
				text_current: 0,
				userinfo: null,
				companies: [],
				resumes: [],
				resumesMore: {
					text: '加载中',
					page: 1
				},
				tab: ['推荐', '附近'],
				tabIndex: 0,
				query: {
					pos: '',
					lat: '',
					lng: ''
				},
				jobs: [],
				jobsMore: {text:'', nothing:false, retry:false}
			}
		},
		onLoad() {
			this.setHomeIdentity(this.$core.getUserinfo());
			this.eventOnConfigChange(app.globalData.config)
			this.currentCity = this.$core.getCurrentCity();
			uni.$on(app.globalData.Events.ConfigChange, this.eventOnConfigChange);
			uni.$on(app.globalData.Events.CurrentCityChange, this.eventOnCurrentCityChange);
			uni.$on(app.globalData.Events.UserLogin, this.eventOnUserLogin, this);
			uni.$on(app.globalData.Events.UserLogout, this.eventOnUserLogout, this);
			uni.$on(app.globalData.Events.UserinfoUpdate, this.eventOnUserinfoUpdate, this);

			//未读消息
			if (app.globalData.chat_config.SocketTask) {
				this.$chatIM.setMessageBadge(false)
			}
			uni.$on(app.globalData.Events.WebsocketMessageCount, this.eventWebsocketMessageCount, this);
			// 首次进入按当前城市加载，切换城市时再刷新。
			this.refreshPage(true);

		},
		onUnload() {
			clearTimeout(this.homeListTimer);
			this.jobPaging=null;
			uni.$off(app.globalData.Events.ConfigChange, this.eventOnConfigChange);
			uni.$off(app.globalData.Events.CurrentCityChange, this.eventOnCurrentCityChange);
			uni.$off(app.globalData.Events.UserLogin, this.eventOnUserLogin);
			uni.$off(app.globalData.Events.UserLogout, this.eventOnUserLogout);
			uni.$off(app.globalData.Events.UserinfoUpdate, this.eventOnUserinfoUpdate, this);
			uni.$off(app.globalData.Events.WebsocketMessageCount, this.eventWebsocketMessageCount);

		},
		onReachBottom() {
			let userinfo = this.userinfo;
			if (userinfo && userinfo.group_id != 1) {
				this.fetchResume();
			} else {
				this.fetchJob();
			}
		},
		onPullDownRefresh() {
			this.refreshPage();
		},
		onShareAppMessage(e) {

		},
		onShareTimeline() {

		},
		methods: {
			setHomeIdentity(user) {
				// 首页只根据身份选择菜单和列表，完整账号信息留在登录模块。
				this.userinfo = user ? {group_id: user.group_id} : null;
			},
			bindTabChange(e) {
				if (this.tabIndex === e) return;
				this.tabIndex = e;
				this.refreshJobs();
			},
			swiperTextchange(event) {
				this.text_current = event.detail.current;
			},
			bindBannerJump(url) {
				if (url) {
					uni.navigateTo({
						url: url
					})
				}
			},
			eventOnConfigChange(config) {
				this.logo = config.logo;
				this.platform_name = config.platform_name
			},

			//刷新
			refreshPage(firstLoad = false) {
				clearTimeout(this.homeListTimer);
				this.resetJobPaging();
				this.resumes = [];
				this.resumesMore = {
					text: '加载中',
					page: 1
				};
				this.fetchBanners();
				this.fetchNavigation();
				this.fetchNews();
				// 首次挂载先完成顶部导航和轮播，再发起下方列表请求，避免同步准备工作挤在一帧内。
				if (firstLoad) this.homeListTimer = setTimeout(this.fetchHomeLists, 0);
				else this.fetchHomeLists();
				uni.stopPullDownRefresh();
			},
			fetchHomeLists() {
				this.fetchCompany();
				if (this.userinfo && this.userinfo.group_id != 1) this.fetchResume();
				else this.fetchJob();
			},
			fetchBanners() {
				let groupId = this.userinfo && this.userinfo.group_id != 1 ? 2 : 1;
				this.$core.get({
					url: 'xilujob.banner/banners/group/index',
					data: {
						group_id: groupId
					},
					loading: false,
					success: ret => {
						this.banners = ret.data.map(banner => ({
							id: banner.id, image: banner.image, minapp_url: banner.minapp_url,
							displayImage: mobileCovers[banner.image]?.startsWith('/static/')
								? mobileCovers[banner.image] : this.cdnurl(mobileCovers[banner.image] || banner.image)
						}));
						this.bannersLoaded = true;
					},
					fail: () => {
						this.bannersLoaded = true;
					}
				});
			},
			restoreBanner(banner) {
				const original = this.cdnurl(banner.image);
				if (banner.displayImage !== original) banner.displayImage = original;
			},
			isOriginalOrangeIcon(url) {
				// 只给内置的橙色入口图标着色，后台换图后按新图原色显示。
				const file = (url || '').split(/[?#]/)[0].split('/').pop();
				return [
					'deb53e8d9dbcc1e71082c3dc69e2202a.png',
					'd33b45785397dcced53a567dc9dcac41.jpg',
					'08ba7fa40ce9469880aa588bd4769709.png',
					'2282f19709cdc410711a0677bdb69952.png'
				].includes(file);
			},
			fetchNavigation() {
				let groupId = this.userinfo?.group_id ? this.userinfo.group_id : 1;
				this.$core.get({
					url: 'xilujob.common/navigation',
					data: {
						group: groupId
					},
					loading: false,
					success: ret => {
						this.navigation = ret.data.map(item => {
							// 保留后台下发的顺序，只替换求职端原地图入口。
							if (Number(groupId) === 1 && item.url?.split('?')[0] === '/pages/user/map') return {name: '招考报名', icon_image_text: '/static/public/exam-registration.png',
								url: '/pages/recruitexam/index', type: 1, jump_type: 1};
							const {name, url, icon_image_text, type, jump_type, mini_appid} = item;
							return {name, url, icon_image_text, type, jump_type, mini_appid};
						});
					}
				});
			},
			fetchCompany() {
				this.$core.get({
					url: 'xilujob.company/lists',
					data: { recommended: 1, pagesize: 3 },
					loading: false,
					success: ret => {
						this.companies = ret.data.data.slice(0, 3).map(company => {
							const {logo, full_name, company_name} = company.enterpriseinfo || {};
							return {id: company.id, industry_category_name: company.industry_category_name,
								enterpriseinfo: {logo, full_name, company_name}};
						});
					}
				});
			},
			fetchNews() {
				this.$core.get({
					url: '/xilujob.news/announcement?pagesize=1',
					loading: false,
					success: ret => {
						this.newsBanners = ret.data.data.map(item => ({title: item.title}));
					}
				});
			},
			//金刚区
			onNavigation(item) {
				if (item.url === '/pages/recruitexam/index' && !this.$core.getUserinfo()?.token) {
					this.$core.openLoginSheet(() => this.onNavigation(item));
					return;
				}
				if (item.type == 1) {
					if (item.jump_type == 1) {
						uni.navigateTo({
							url: item.url
						})
					} else {
						let query = item.url.split('?');
						if (query.length > 1) {
							let param = query[1].split("=");
							this.$core.setCache(param[0], param[1], 2);
						}
						uni.switchTab({
							url: query[0]
						})
					}
				} else if (item.type == 2) {
					uni.navigateTo({
						url: './web?url=' + item.url
					})
				} else if (item.type == 3) {
					uni.navigateToMiniProgram({
						appId: item.mini_appid,
						path: item.url
					})
				}
			},
			refresh(clearQuery = false) {
				clearTimeout(this.homeListTimer);
				let userinfo = this.$core.getUserinfo();
				if (clearQuery) {
					this.query.category_id = 0;
					this.query.salary_type = '';
					this.query.salary_option_id = '';
					this.query.salary_option_id = '';
					this.query.salary_min = '';
					this.query.salary_max = '';
					this.query.work_experience_id = '';
					this.query.education_level_id = '';
					this.query.benefit_id = [];
					this.filterTab1SubIndex = 0;
					this.filterTab2SubIndex = -1;
					this.filterTab3SubIndex = 0;
				}
				this.fetchBanners();
				this.fetchNavigation();
				this.fetchCompany();
				this.fetchNews();
				if (userinfo && userinfo.group_id != 1) {
					this.resetJobPaging();
					this.resumes = [];
					this.resumesMore = {
						page: 1
					};
					this.fetchResume();
				} else {
					this.refreshJobs();
				}
			},
			resetJobPaging() {
				// 换城市、账号或标签时替换分页对象。旧请求即使返回，也不能写入新列表。
				this.jobPaging = {page: 1, busy: false, done: false};
				this.jobs = [];
				this.jobsMore = {text: '', nothing: false, retry: false};
			},
			refreshJobs() {
				this.resetJobPaging();
				this.fetchJob();
			},
			fetchJob() {
				const paging = this.jobPaging;
				if (!paging || paging.busy || paging.done) return;
				const recommended = this.tabIndex === 0;
				const pagesize = recommended ? 8 : 10;
				const page = paging.page;
				const data = recommended ? {page, pagesize} : {...this.query, page, pagesize};
				paging.busy = true;
				this.jobsMore = {text: '正在加载…', nothing: false, retry: false};
				this.$core.get({
					url: recommended ? 'xilujob.job/recommend_jobs' : 'xilujob.job/lists',
					data, loading: false,
					success: ret => {
						if (paging !== this.jobPaging) return;
						const batch = recommended ? ret.data.jobs : ret.data.data;
						const existing = new Set(this.jobs.map(job => job.id));
						const fresh = batch.filter(job => !existing.has(job.id));
						this.jobs = this.jobs.concat(recommended ? fresh.map(recommendedJobCard) : fresh);
						paging.done = batch.length < pagesize || page * pagesize >= ret.data.total;
						paging.page = page + 1;
						paging.busy = false;
						this.jobsMore = {text: paging.done ? '—— 没有更多了 ——' : '加载更多',
							nothing: !this.jobs.length, retry: false};
					},
					fail: () => {
						if (paging !== this.jobPaging) return;
						paging.busy = false;
						this.jobsMore = {text: '重新加载', nothing: false, retry: true};
					}
				});
			},
			fetchResume() {
				let query = this.query;
				query.pagesize = 10;
				this.$util.fetch(this, 'xilujob.resume/lists', query, 'resumesMore', 'resumes', 'data', data => {

				})
			},
			chooseNav(index) {
				this.nindex = index;
				if (index == 1) {
					//获取定位
					this.query.sort = 'distance';
					this.$core.getLatLng({
						success: res => {
							this.query.pos = res.longitude + ',' + res.latitude;
							this.refresh(true)
						},
						fail: ret => {
							this.refresh(true)
						}
					})
				} else {
					this.query.sort = '';
					this.refresh(true)
				}
			},
			eventOnCurrentCityChange: function(currentCity) {
				this.currentCity = currentCity;
				this.refreshPage();
			},
			eventOnUserLogin(userinfo) {
				this.setHomeIdentity(userinfo);
				this.refresh();
			},
			eventOnUserLogout() {
				this.userinfo = null;
				this.refresh();
			},

			//未读消息
			eventWebsocketMessageCount(data) {
				this.megNum = this.userinfo ? app.globalData.chat_config.messageCount : 0;
				// this.$forceUpdate()
			},
			eventOnUserinfoUpdate(userinfo) {
				this.setHomeIdentity(userinfo);
				this.refresh();
			},
		}
	}
</script>

<style scoped src="../../styles/home-shortcuts.css"></style>
<style lang="scss" scoped>
	.primary_orange .container {
		width: 100%;
		font-family: 'PingFang SC', 'Microsoft Yahei';
		line-height: 1.4;
		font-size: 28rpx;
		color: var(--black);
		background-color: var(--white);
		overflow: hidden;
		min-height: 100vh;
		position: relative;
	}

	.logo {
		width: 56rpx;
		height: 56rpx;

	}

	.bg {
		&_img {
			width: 100%;
			display: block;
			height: 340rpx;
			z-index: 1;
		}
	}

	.pt424 {
		padding-top: 424rpx;
	}

	.search {
		&_nav {
			width: 690rpx;
			height: 86rpx;
			background: #FFFFFF;
			box-shadow: 0rpx 4rpx 20rpx 0rpx rgba(183, 189, 202, 0.3);
			border-radius: 43rpx;
			margin-left: auto;
			margin-right: auto;
			padding: 0 30rpx;

			> navigator {
				height: 100%;
			}

			.address_nav {
				color: #1455a1;
				max-width: 112rpx;
				padding-left: 20rpx;
				padding-right: 15rpx;
			}

			.inp_nav {
				position: relative;
				margin-left: 30rpx;
				padding: 0 30rpx;
				font-size: 28rpx;
				color: var(--normalBlack);
				position: relative;
			}

			.inp_nav:before {
				content: '';
				width: 1px;
				height: 34rpx;
				background: #ECECEC;
				position: absolute;
				top: 50%;
				left: 0;
				transform: translateY(-50%);
			}
		}

	}

	.quick {
		&_link {
			width: 20%;
			display: inline-block;
			vertical-align: top;
			text-align: center;
			line-height: 33rpx;
			margin-top: 25rpx;
		}

	}

	.news {
		&_box {
			width: 690rpx;
			background: #FFFFFF;
			box-shadow: 0rpx 0rpx 20rpx 0rpx rgba(0, 0, 0, 0.03);
			border-radius: 18rpx;
			padding: 35rpx 30rpx 30rpx;
		}

		&_recomd_link {
			margin-top: 35rpx;

			.cover {
				width: 188rpx;
				height: 131rpx;
				border-radius: 10rpx;
			}

			.title {
				height: 82rpx;
				line-height: 41rpx;
			}

			.sub_title {
				margin-top: 30rpx;
				padding-top: 30rpx;
				border-top: 1px solid #D8D8D8;
			}
		}
	}

	.ico22 {
		width: 22rpx;
		height: 22rpx;
	}

	.tab {
		&_nav {
			height: 58rpx;
		}

		&_nav.fixed {
			position: fixed;
			left: 0;
			right: 0;
			z-index: 10077;
			background: #fff;
			height: 88rpx;
		}

		&_item {
			height: 58rpx;
			position: relative;
			line-height: 48rpx;
			font-size: 34rpx;
			color: #666666;
			display: inline-block;
			vertical-align: top;
			margin-right: 48rpx;

			&.active {
				font-weight: bold;
				font-size: 34rpx;
				color: #333333;
			}

			&.active::after {
				content: '';
				width: 28rpx;
				height: 6rpx;
				background: var(--primary);
				border-radius: 26rpx;
				display: block;
				position: relative;
				bottom: 0;
				left: 50%;
				transform: translateX(-50%);
			}
		}
	}


	.popup {
		background: #fff;

		.pop_tab_nav {
			height: 85rpx;
			padding: 0 45rpx;
		}

		.pop_scroll {
			height: 630rpx;
			padding: 0 0 0 45rpx;
			position: relative;

			&.i {
				padding: 0;
			}

			.pop_left {
				width: 200rpx;
				height: 100%;
				float: left;
				background: #fff;
			}

			.pop_left .item {
				width: 100%;
				height: 100rpx;
				line-height: 100rpx;
				padding-right: 20rpx;
				padding-left: 40rpx;
				color: #333333;
				position: relative;
				font-size: 28rpx;
			}

			.pop_left .item.active {
				color: var(--primary);
			}

			.pop_left .item.active::after {
				content: '';
				position: absolute;
				z-index: 1;
				width: 5rpx;
				height: 80rpx;
				display: block;
				left: 10rpx;
				top: 50%;
				transform: translateY(-50%);
				background: var(--primary);
				border-radius: 5rpx;
			}

			.pop_right {
				float: left;
				width: 550rpx;
				height: 100%;
				background: #F6F8FE;
			}

			.scroll_item {
				border: 1px solid #F5EEEE;
				width: 152rpx;
				height: 65rpx;
				line-height: calc(65rpx - 2px);
				text-align: center;
				color: #666666;
				font-size: 24rpx;
				border-radius: 8rpx;
				margin-right: 15rpx;
				margin-top: 20rpx;
				padding: 0 10rpx;
				display: inline-block;
				vertical-align: top;

				&.active {
					border: 1px solid var(--primary);
					color: var(--primary);
				}
			}
		}

		.pop_bottom {
			width: 750rpx;
			height: 98rpx;
			background: #FFFFFF;
			box-shadow: 0rpx -1rpx 0rpx 0rpx rgba(0, 0, 0, 0.05);
			padding-left: 45rpx;
			padding-right: 30rpx;

			.bt1 {
				width: 152rpx;
				height: 74rpx;
				background: rgba(0, 103, 211, .1);
				border-radius: 8rpx;
				font-size: 28rpx;
				color: var(--primary);
				line-height: 74rpx;
				text-align: center;
			}

			.bt2 {
				margin-left: 35rpx;
				width: 486rpx;
				height: 74rpx;
				line-height: 74rpx;
				text-align: center;
				font-size: 28rpx;
				color: #FFFFFF;
				background: var(--primary);
				border-radius: 8rpx;
			}
		}

		.city_item {

			font-size: 26rpx;
			color: #333333;
			line-height: 100rpx;

			&.active {
				font-weight: bold;
				color: var(--primary);
			}
		}
	}

	.page-head {
		z-index: 99999;
	}

	.ico13 {
		width: 13rpx;
		height: 8rpx;
	}

	/* 公告 */
	.notice_line {
		width: 6rpx;
		height: 31rpx;
		background-color: var(--primary);
		border-radius: 6rpx;
	}

	.notice_tit {
		color: #000000;
		font-size: 34rpx;
		font-weight: bold;
		padding: 0 27rpx 0 22rpx;
		border-right: 1rpx solid #F4F4F4
	}

	.notice_tit text {
		color: #1455a1;
	}

	.notice_con {
		border-radius: 4rpx;
		box-shadow: 0px 1rpx 18rpx 0px rgba(0, 0, 0, 0.06);
		border: 1rpx solid #EBEBEB;
		padding: 0 26rpx;
		background: #fff;
		margin-top: 30rpx;
	}

	.swiper_text {
		height: 90rpx;
		font-size: 28rpx;
		color: #333;
		line-height: 90rpx;
	}

	.swiper_text swiper-item {
		padding: 0 20rpx
	}

	.swiper_text_cir view {
		background-color: #E1E1E1;
		width: 8rpx;
		height: 8rpx;
		display: block;
		border-radius: 50%;
		margin: 4rpx
	}

	.swiper_text_cir view.active {
		background-color: var(--primary)
	}

	/* 名企推荐 */
	.business_tit {
		font-size: 34rpx;
		color: #000;
		font-weight: bold;
		padding: 30rpx 0;
	}

	.area_main {
		white-space: nowrap;
		padding-bottom: 20rpx;
	}

	.area_item {
		width: 494rpx;
		height: 244rpx;
		border-radius: 10rpx;
		overflow: hidden;
		position: relative;
		display: inline-block;
		vertical-align: middle;
		margin-right: 21rpx;
	}

	.area_item:nth-child(1) {
		margin-left: 30rpx;
	}

	.area_item:nth-last-child(1) {
		margin-right: 30rpx;
	}

	.area_item>image {
		position: absolute;
		top: 0;
		left: 0;
		width: 100%;
		height: 100%;
		display: block
	}

	.area_item:nth-child(2n+1) .area_color {
		background-color: #6D4638;
		opacity: 0.95;
		position: absolute;
		left: 0;
		top: 0;
		width: 100%;
		height: 100%;
		display: block
	}

	.area_item:nth-child(2n+1) .area_info {
		position: relative;
		z-index: 20;
		color: #fff;
		padding: 42rpx 35rpx 35rpx;
	}

	.area_item:nth-child(2n+1) .area_tit {
		font-size: 38rpx;
		font-weight: bold
	}

	.area_item:nth-child(2n+1) .area_text {
		font-size: 24rpx;
		padding: 10rpx 0 20rpx;
	}

	.area_item:nth-child(2n+1) .look_btn {
		background-color: #fff;
		width: 135rpx;
		height: 52rpx;
		line-height: 52rpx;
		border-radius: 4rpx;
		color: #6d4638;
		font-size: 24rpx;
		text-align: center
	}

	.area_item:nth-child(2n) .area_color {
		background-color: #5B5C73;
		opacity: 0.95;
		position: absolute;
		left: 0;
		top: 0;
		width: 100%;
		height: 100%;
		display: block
	}

	.area_item:nth-child(2n) .area_info {
		position: relative;
		z-index: 20;
		color: #fff;
		padding: 42rpx 35rpx 35rpx;
	}

	.area_item:nth-child(2n) .area_tit {
		font-size: 38rpx;
		font-weight: bold
	}

	.area_item:nth-child(2n) .area_text {
		font-size: 24rpx;
		padding: 10rpx 0 20rpx;
	}

	.area_item:nth-child(2n) .look_btn {
		background-color: #fff;
		width: 135rpx;
		height: 52rpx;
		line-height: 52rpx;
		border-radius: 4rpx;
		color: #6d4638;
		font-size: 24rpx;
		text-align: center
	}

	.backTop {
		width: 100rpx;
		height: 100rpx;
		position: fixed;
		border-radius: 50%;
		background-color: #006eff;
		z-index: 100;
		bottom: 250rpx;
		right: 30rpx;
	}

	.backTop image {
		display: block;
		width: 50rpx;
		height: 50rpx;
		margin: 0 auto;
		margin-top: 25rpx;
	}

	/*  */
	.filtrate_wrap {}

	.filtrate_scroll {
		overflow-x: scroll;
		white-space: nowrap;
	}

	.filtrate_scroll::-webkit-scrollbar {
		display: none;
	}

	.filtrate_wrap .filtrate_tab {
		display: inline-block;
		font-size: 32rpx;
		color: #000;
		line-height: 42rpx;
		font-weight: normal;
		padding-bottom: 20rpx;
	}

	.filtrate_wrap .filtrate_tab+.filtrate_tab {
		margin-left: 56rpx;
	}

	.filtrate_wrap .filtrate_tab.active {
		position: relative;
		font-weight: 700;
		color: #333333;
		font-size: 34rpx;
	}

	.filtrate_wrap .filtrate_tab.active::after {
		content: '';
		position: absolute;
		bottom: 5rpx;
		left: 50%;
		transform: translateX(-50%);
		width: 28rpx;
		height: 6rpx;
		background: var(--primary);
		border-radius: 26rpx;
	}

	.filtrate_wrap .icon1 {
		margin-left: 30rpx;
		display: block;
		width: 40rpx;
		height: 40rpx;
	}

	.filtrate_wrap .fujin {
		padding: 0 0 20rpx;
		border-bottom: 1px solid #EEEEEE;
		font-size: 30rpx;
		color: #333333;
		line-height: 42rpx;
	}

	.filtrate_wrap .fujin .icon2 {
		margin-right: 10rpx;
		display: block;
		width: 30rpx;
		height: 30rpx;
	}

	.filtrate_wrap .btn_dis {
		width: 112rpx;
		height: 52rpx;
		background: #F9F9F9;
		border-radius: 26rpx;
		font-size: 24rpx;
		color: #333333;
		line-height: 52rpx;
		text-align: center;
	}

	.filtrate_wrap .distance {
		padding: 20rpx 0;
		overflow-x: scroll;
		white-space: nowrap;
	}

	.filtrate_wrap .distance .item {
		padding: 0 36rpx;
		margin-right: 20rpx;
		display: inline-block;
		height: 50rpx;
		background: #F9F9F9;
		border-radius: 3rpx;
		font-size: 24rpx;
		color: #333333;
		line-height: 50rpx;
		text-align: center;
	}

	.filtrate_wrap .distance .item.active {
		background: #FFF;
		border: 1px solid var(--primary);
		height: 46rpx;
		line-height: 46rpx;
		color: var(--primary);
	}
</style>
