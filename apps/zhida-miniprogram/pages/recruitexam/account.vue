<template>
  <view v-if="examAccess" class="exam-page application-page" :class="{'exam-desktop': examDesktop}">
    <exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" inset active="account"/>
    <view class="application-shell account-shell" :inert="dialog ? '' : null">
      <view class="application-card">
        <!-- #ifndef MP-WEIXIN -->
        <view class="application-heading">个人信息</view>
        <!-- #endif -->
        <template v-if="account">
          <view class="account-row">
            <text class="account-label">姓名</text>
            <text>{{ account.name || '未填写' }}</text>
          </view>
          <view class="account-row">
            <text class="account-label">年龄</text>
            <text>{{ account.age == null ? '未填写' : account.age + ' 岁' }}</text>
          </view>
          <view class="account-row">
            <text class="account-label">电话号码</text>
            <text>{{ account.phone_number || account.phone_mask || '未填写' }}</text>
            <text v-if="account.bound" class="account-status verified">已验证</text>
            <button v-else class="account-action phone-action" @tap="openDialog('phone', $event)">号码验证</button>
          </view>
          <view class="account-row">
            <text class="account-label">微信</text>
            <text>{{ account.wechat_bound ? (account.wechat_name || '已绑定微信') : '未绑定微信' }}</text>
            <button v-if="!account.wechat_bound" class="account-action wechat-action" :disabled="wechatBusy"
              @tap="bindWechat">
              <u-icon name="weixin-fill" size="19" color="#117941"/>
              <text>绑定微信</text>
            </button>
          </view>
          <view class="account-row">
            <text class="account-label">实名认证</text>
            <button class="account-action identity-action" @tap="openDialog('identity', $event)">{{ identityLabel }}</button>
          </view>
        </template>
        <view v-else-if="loadFailed" class="application-hint">
          个人信息加载失败
          <button class="account-action" @tap="load">重试</button>
        </view>
        <view v-else class="application-hint" role="status">正在加载个人信息…</view>
      </view>
    </view>

    <view v-if="dialog" class="account-overlay" @tap.self="closeDialog" @keydown="onDialogKey">
      <view ref="dialogPanel" class="application-card account-dialog" role="dialog" aria-modal="true"
        aria-labelledby="account-dialog-title" tabindex="-1">
        <view class="account-dialog-header">
          <view id="account-dialog-title" class="application-heading">{{ dialog === 'identity' ? '实名认证' : '号码验证' }}</view>
          <button class="account-action account-close" aria-label="关闭窗口" @tap="closeDialog">×</button>
        </view>
        <template v-if="dialog === 'identity'">
          <view v-if="account.identity_status === 'passed'" class="upload-notice">{{ account.real_name }} · 已通过实名认证</view>
          <view v-else-if="account.identity_status === 'checked'" class="application-hint">已提交，等待审核。</view>
          <template v-else>
            <view v-if="account.identity_status === 'failed'" class="application-hint">审核未通过，请核对后重新提交。</view>
            <view class="application-field account-field">
              <label for="identity-name">真实姓名</label>
              <input id="identity-name" v-model="identityName" :disabled="identityBusy" maxlength="30" placeholder="请输入真实姓名"/>
            </view>
            <view class="application-field account-field">
              <label for="identity-number">身份证号码</label>
              <input id="identity-number" v-model="identityNumber" :disabled="identityBusy" maxlength="18" placeholder="请输入 18 位身份证号码"/>
            </view>
            <button class="application-button primary account-submit" :disabled="identityBusy" @tap="submitIdentity">提交实名认证</button>
          </template>
        </template>
        <template v-else>
          <view class="application-hint">验证本人手机号，即可查看该号码下已关联的招考记录。</view>
          <view class="application-field account-field">
            <label for="account-mobile">中国大陆手机号</label>
            <input id="account-mobile" v-model="mobile" :disabled="busy" type="number" maxlength="11" placeholder="请输入本人手机号"/>
          </view>
          <view class="application-field account-field">
            <label for="account-code">短信验证码</label>
            <view class="account-code-row">
              <input id="account-code" v-model="code" :disabled="busy" type="number" maxlength="8" placeholder="请输入验证码"/>
              <button class="application-button secondary" :disabled="busy || seconds > 0" @tap="send">{{ seconds > 0 ? seconds + ' 秒后重发' : '发送验证码' }}</button>
            </view>
          </view>
          <button class="application-button primary account-submit" :disabled="busy" @tap="bind">验证并关联招考资料</button>
        </template>
      </view>
    </view>
  </view>
</template>

<script>
import exam from './exam.js';
// #ifdef H5
import {webSession, webRequest} from './wechat.h5.js';
// #endif

export default {
  mixins: [exam],
  data() {
    return {
      account: null, loadFailed: false, dialog: '', identityName: '', identityNumber: '',
      identityBusy: false, wechatBusy: false, mobile: '', code: '', seconds: 0, busy: false, timer: null
    };
  },
  computed: {
    identityLabel() {
      return {passed: '已认证', checked: '审核中', failed: '重新认证'}[this.account.identity_status] || '去认证';
    }
  },
  onLoad(query) {
    if (query.wechat) {
      const messages = {success: '微信已绑定', failed: '微信绑定未完成，请重试', conflict: '该微信已关联其他招考账号'};
      uni.showToast({title: messages[query.wechat] || messages.failed, icon: 'none'});
    }
  },
  onShow() { this.load(); },
  onUnload() { if (this.timer) clearInterval(this.timer); },
  methods: {
    load() {
      this.loadFailed = false;
      this.call('account', {}, data => { this.account = data; }, 'get', () => { this.loadFailed = true; });
    },
    openDialog(kind, event) {
      if (kind === 'identity') this.identityName = '';
      if (kind === 'phone' && !this.mobile && /^1[3-9]\d{9}$/.test(this.account.phone_number || '')) {
        this.mobile = this.account.phone_number;
      }
      this.dialog = kind;
      // #ifdef H5
      this.dialogTrigger = event.currentTarget;
      this.$nextTick(() => {
        const panel = this.$refs.dialogPanel;
        const el = panel && (panel.$el || panel);
        if (el) el.focus();
      });
      // #endif
    },
    closeDialog() {
      if (this.busy || this.identityBusy) return;
      this.dialog = '';
      this.identityNumber = '';
      this.code = '';
      // #ifdef H5
      this.$nextTick(() => { if (this.dialogTrigger && this.dialogTrigger.isConnected) this.dialogTrigger.focus(); });
      // #endif
    },
    onDialogKey(event) {
      // #ifdef H5
      if (event.key === 'Escape') {
        event.preventDefault();
        this.closeDialog();
      }
      if (event.key === 'Tab') {
        const panel = this.$refs.dialogPanel;
        const element = panel.$el || panel;
        const controls = Array.from(element.querySelectorAll('button:not([disabled]), uni-button:not([disabled]), input:not([disabled])'))
          .filter(control => control.tabIndex >= 0 && control.getClientRects().length > 0);
        const first = controls[0];
        const last = controls[controls.length - 1];
        if ((event.shiftKey && (document.activeElement === first || document.activeElement === element))
          || (!event.shiftKey && document.activeElement === last)) {
          event.preventDefault();
          const target = event.shiftKey ? last : first;
          if (target) target.focus();
        }
      }
      // #endif
    },
    submitIdentity() {
      if (this.identityBusy) return;
      const name = this.identityName.trim();
      const number = this.identityNumber.trim().toUpperCase();
      if (!name || !/^\d{17}[\dX]$/.test(number)) {
        uni.showToast({title: '请核对姓名和身份证号码', icon: 'none'});
        return;
      }
      this.identityBusy = true;
      this.call('account', {operation: 'identity', name, number}, () => {
        this.identityBusy = false;
        this.account.identity_status = 'checked';
        this.closeDialog();
        this.load();
        uni.showToast({title: '已提交，等待审核', icon: 'none'});
      }, 'post', () => { this.identityBusy = false; });
    },
    async bindWechat() {
      // #ifdef H5
      if (this.wechatBusy) return;
      if (!this.account.wechat_available) {
        uni.showToast({title: '微信绑定暂未开通，请联系管理员', icon: 'none'});
        return;
      }
      this.wechatBusy = true;
      try {
        await webSession();
        const channel = /MicroMessenger/i.test(navigator.userAgent) ? 'mp' : 'web';
        const result = await webRequest('wechat/start', {channel}, 'POST');
        window.location.assign(result.url);
      } catch (error) {
        this.wechatBusy = false;
        uni.showToast({title: error.msg || '微信绑定暂不可用，请稍后重试', icon: 'none'});
      }
      // #endif
      // #ifdef MP-WEIXIN
      uni.showToast({title: '请在招考网页绑定微信', icon: 'none'});
      // #endif
    },
    send() {
      if (this.busy || this.seconds > 0) return;
      if (!/^1[3-9]\d{9}$/.test(this.mobile)) {
        uni.showToast({title: '请输入正确手机号', icon: 'none'});
        return;
      }
      this.busy = true;
      this.call('account', {operation: 'send', mobile: this.mobile}, () => {
        this.busy = false;
        this.seconds = 60;
        this.timer = setInterval(() => {
          if (--this.seconds <= 0) {
            clearInterval(this.timer);
            this.timer = null;
          }
        }, 1000);
        uni.showToast({title: '请查收验证码', icon: 'none'});
      }, 'post', () => { this.busy = false; });
    },
    bind() {
      if (this.busy) return;
      if (!/^1[3-9]\d{9}$/.test(this.mobile) || !/^\d{4,8}$/.test(this.code)) {
        uni.showToast({title: '请检查手机号和验证码', icon: 'none'});
        return;
      }
      this.busy = true;
      this.call('account', {operation: 'bind', mobile: this.mobile, code: this.code}, () => {
        this.busy = false;
        this.closeDialog();
        this.load();
        uni.showToast({title: '手机号验证成功'});
      }, 'post', () => { this.busy = false; });
    }
  }
};
</script>

<style scoped src="./exam.css"></style>
<style scoped src="./apply.css"></style>

<style scoped>
.account-row {
  display:flex; align-items:center; flex-wrap:wrap; gap:6px 12px;
  min-height:48px; padding:10px 0; border-top:1px solid #e8edf5;
  color:var(--exam-blue,#182c49); font-size:15px; overflow-wrap:anywhere;
}
.account-label { flex:0 0 88px; color:#506783; font-weight:600; }
.account-action {
  display:inline-flex; align-items:center; justify-content:center; gap:5px;
  width:auto; min-height:36px; margin:0; padding:0 10px; line-height:1.3;
  border-radius:8px; background:#eaf3ff; color:var(--exam-blue,#0758a8); font-size:14px; font-weight:650;
}
.account-action::after { border:0; }
.wechat-action { background:#e6f7ec; color:#117941; }
.account-status { font-size:13px; font-weight:600; }
.verified { color:#176848; }
.account-overlay {
  position:fixed; inset:0; z-index:1000; box-sizing:border-box; padding:20px;
  display:flex; align-items:center; justify-content:center; background:rgba(var(--exam-blue-rgb,14,31,54),.56);
}
.account-dialog { width:100%; max-width:460px; max-height:calc(100vh - 40px); box-sizing:border-box; overflow:auto; outline:0; }
.account-dialog-header { display:flex; justify-content:space-between; align-items:center; gap:12px; }
.account-dialog-header .application-heading { margin:0; }
.account-close { width:36px; padding:0; background:#edf2f8; color:var(--exam-blue,#344965); font-size:24px; }
.account-dialog .account-submit { margin-bottom:0; }
.account-dialog .account-code-row .application-button { padding:0 10px; font-size:14px; }
</style>

<!-- #ifdef H5 -->
<style src="../../static/recruitexam-fields.css"></style>
<!-- #endif -->
