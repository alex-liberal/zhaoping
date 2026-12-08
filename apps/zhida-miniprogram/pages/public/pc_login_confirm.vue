<template>
	<view class="pc-approval">
		<view class="pc-approval__card">
			<view class="pc-approval__device" aria-hidden="true">
				<view class="pc-approval__screen"></view>
			</view>
			<view class="pc-approval__title">{{state === 'done' ? '已确认登录' : state === 'invalid' ? '无法确认登录' : '确认电脑登录'}}</view>

			<view v-if="state === 'ready' || state === 'pending'">
				<view class="pc-approval__description">请核对下方确认码与电脑上显示的是否一致。仅确认你本人发起的登录。</view>
				<view class="pc-approval__verification">
					<text class="pc-approval__label">确认码</text>
					<text class="pc-approval__code" selectable>{{comparisonCode}}</text>
				</view>
				<view v-if="message" class="pc-approval__notice" role="status">{{message}}</view>
				<view class="pc-approval__actions">
					<button class="pc-approval__button pc-approval__button--primary"
						hover-class="pc-approval__button--pressed" :disabled="state === 'pending'" @click="confirm">
						{{state === 'pending' ? '正在确认…' : '确认登录'}}
					</button>
					<button class="pc-approval__button pc-approval__button--secondary"
						hover-class="pc-approval__button--pressed" :disabled="state === 'pending'" @click="close">取消</button>
				</view>
			</view>
			<view v-else>
				<view class="pc-approval__description" role="status">
					{{state === 'done' ? '请返回电脑继续操作。' : message}}
				</view>
				<view class="pc-approval__actions">
					<button class="pc-approval__button pc-approval__button--primary"
						hover-class="pc-approval__button--pressed" @click="close">返回小程序</button>
				</view>
			</view>
		</view>
	</view>
</template>

<script>
	export default {
		data() {
			return {scene: '', state: 'invalid', message: ''};
		},
		computed: {
			comparisonCode() {
				return this.scene.slice(0, 4).toUpperCase();
			}
		},
		onLoad(query) {
			const scene = typeof query.scene === 'string' ? query.scene : '';
			if (/^[a-f0-9]{32}$/.test(scene)) {
				this.scene = scene;
				this.state = 'ready';
			} else {
				this.message = '小程序码无效，请在电脑上重新获取。';
			}
		},
		methods: {
			confirm() {
				if (this.state !== 'ready') return;
				this.state = 'pending';
				this.message = '';

				uni.login({
					provider: 'weixin',
					success: ({code}) => {
						if (!code) {
							this.fail('微信身份验证失败，请重试。');
							return;
						}
						const base = getApp().globalData.apiBaseUri.replace(/\/$/, '');
						uni.request({
							url: base + '/recruitexam.minipclogin/confirm',
							method: 'POST',
							data: { scene: this.scene, code },
							header: { 'Content-Type': 'application/x-www-form-urlencoded' },
							timeout: 15000,
							success: ({data}) => {
								if (data && Number(data.code) === 1) {
									this.state = 'done';
									this.message = '已确认登录，请返回电脑继续操作。';
								} else {
									this.fail(data && data.msg ? data.msg : '确认失败，请在电脑上重新获取小程序码。');
								}
							},
							fail: () => this.fail('连接暂不可用，请重试。')
						});
					},
					fail: () => this.fail('微信身份验证失败，请重试。')
				});
			},
			fail(message) {
				this.state = 'ready';
				this.message = message;
			},
			close() {
				uni.navigateBack({fail: () => uni.switchTab({url: '/pages/public/index'})});
			}
		}
	};
</script>

<style scoped>
	.pc-approval {
		box-sizing: border-box;
		min-height: 100vh;
		padding: 40rpx 28rpx 48rpx;
		padding-bottom: calc(48rpx + env(safe-area-inset-bottom));
		background: #f3f6fb;
		color: #142744;
	}

	.pc-approval__card {
		box-sizing: border-box;
		max-width: 440px;
		margin: 0 auto;
		padding: 42rpx 32rpx 32rpx;
		border: 1px solid #e0e8f3;
		border-radius: 30rpx;
		background: #fff;
		text-align: center;
		box-shadow: 0 8rpx 28rpx rgba(24, 55, 100, .07);
	}

	.pc-approval__device {
		display: flex;
		align-items: center;
		justify-content: center;
		width: 92rpx;
		height: 92rpx;
		margin: 0 auto 24rpx;
		border-radius: 26rpx;
		background: #eaf2ff;
		color: #0757c2;
	}

	.pc-approval__screen {
		position: relative;
		box-sizing: border-box;
		width: 46rpx;
		height: 32rpx;
		margin-bottom: 8rpx;
		border: 4rpx solid currentColor;
		border-radius: 6rpx;
	}

	.pc-approval__screen::before,
	.pc-approval__screen::after {
		position: absolute;
		left: 50%;
		background: currentColor;
		transform: translateX(-50%);
		content: '';
	}

	.pc-approval__screen::before {width: 4rpx; height: 10rpx; bottom: -12rpx}
	.pc-approval__screen::after {width: 23rpx; height: 4rpx; bottom: -13rpx; border-radius: 3rpx}

	.pc-approval__title {font-size: 42rpx; font-weight: 700; line-height: 1.35}

	.pc-approval__description {
		margin: 16rpx auto 0;
		max-width: 310px;
		color: #52647d;
		font-size: 28rpx;
		line-height: 1.6;
		overflow-wrap: break-word;
	}

	.pc-approval__verification {
		margin-top: 30rpx;
		padding: 20rpx 18rpx 24rpx;
		border: 1px solid #dce8ff;
		border-radius: 22rpx;
		background: #f2f7ff;
	}

	.pc-approval__label {display: block; color: #486183; font-size: 26rpx; line-height: 1.4}

	.pc-approval__code {
		display: block;
		margin-top: 4rpx;
		color: #084da5;
		font: 700 60rpx/1.25 ui-monospace, Menlo, Consolas, monospace;
		letter-spacing: .15em;
		text-indent: .15em;
	}

	.pc-approval__notice {
		margin-top: 18rpx;
		padding: 14rpx 18rpx;
		border-radius: 14rpx;
		background: #fff1f0;
		color: #9c302b;
		font-size: 26rpx;
		line-height: 1.5;
		overflow-wrap: break-word;
	}

	.pc-approval__actions {margin-top: 30rpx}

	/* 全局按钮重置会清空内边距和行高。确认操作明确提供足够的点击区域。 */
	button.pc-approval__button {
		display: flex;
		align-items: center;
		justify-content: center;
		box-sizing: border-box;
		width: 100%;
		min-height: 48px;
		padding: 10px 16px;
		border: 1px solid transparent;
		border-radius: 18rpx;
		font-size: 30rpx;
		font-weight: 600;
		line-height: 1.45;
	}

	button.pc-approval__button::after {border: 0}
	button.pc-approval__button--primary {background: #0863df; color: #fff}
	button.pc-approval__button--secondary {
		margin-top: 16rpx;
		border-color: #dce6f4;
		background: #fff;
		color: #36547b;
	}
	button.pc-approval__button--pressed {opacity: .8}
	button.pc-approval__button--primary[disabled] {background: #e6eef9; color: #3e5677}
	button.pc-approval__button--secondary[disabled] {background: #f4f6f9; color: #53657b}
</style>
