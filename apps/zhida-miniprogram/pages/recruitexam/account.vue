<template>
  <view v-if="examAccess" class="exam-page application-page candidate-account" :class="{'exam-desktop': examDesktop}">
    <exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" inset active="account"/>
    <view class="application-shell account-shell" :inert="dialog ? '' : null">
      <view class="application-card">
        <!-- #ifndef MP-WEIXIN -->
        <view class="application-heading">个人信息</view>
        <!-- #endif -->
        <template v-if="account">
          <button class="portrait" :disabled="busy" @tap="choosePhoto('portrait')" aria-label="上传或更换证件照">
            <image v-if="portraitSrc" :src="portraitSrc" mode="aspectFill"/>
            <text v-else>＋</text>
            <text class="portrait-caption">{{ account.portrait ? '更换证件照' : '上传证件照' }}</text>
          </button>
          <view class="account-row">
            <text class="account-label">姓名</text>
            <view class="identity-line"><text>{{ account.name || '未填写' }}</text><text v-if="account.gender">{{ account.gender }}</text><text v-if="account.ethnicity">{{ account.ethnicity }}</text></view>
          </view>
          <view class="account-row">
            <text class="account-label">年龄</text>
            <text>{{ account.age == null ? '—' : account.age + ' 岁' }}</text>
          </view>
          <view class="account-row">
            <text class="account-label">户籍地址</text>
            <text class="account-value">{{ account.registered_address || '—' }}</text>
            <button v-if="account.identity_status === 'passed' && (!account.registered_address || !account.ethnicity)" class="account-action" :disabled="busy" @tap="choosePhoto('identity_card')">读取身份证</button>
          </view>
          <view class="account-row certificate-row">
            <view class="certificate-heading"><text class="account-label">个人证书</text><button class="account-action" :disabled="busy" @tap="choosePhoto('certificate')">上传证书</button></view>
            <view v-if="certificates.length" class="certificate-grid">
              <view v-for="item in certificates" :key="item.id" class="certificate">
                <button class="certificate-image" :aria-label="'查看'+item.name" @tap="openCertificate(item)">
                  <image v-if="item.src" :src="item.src" mode="aspectFill"/><text v-else>{{ item.name }}</text>
                </button>
                <input v-if="certificateEditId === item.id" class="certificate-name" aria-label="证书名称"
                  v-model="certificateName" maxlength="80" :focus="true" :disabled="busy"
                  @blur="saveCertificateName(item)" @confirm="saveCertificateName(item)"/>
                <button v-else class="certificate-name" :disabled="busy" :aria-label="'修改证书名称：'+item.name"
                  @tap="editCertificateName(item)">{{ item.name }}</button>
              </view>
            </view>
          </view>
          <view class="account-row">
            <text class="account-label">联系电话</text>
            <text>{{ account.phone_number || account.phone_mask || '未填写' }}</text>
            <button class="account-action" aria-label="修改联系电话" @tap="openDialog('phone', $event)">修改</button>
          </view>
          <view class="account-row">
            <text class="account-label">微信</text>
            <view v-if="account.wechat_bound" class="wechat-bound">
              <text>已绑定</text>
              <image class="wechat-mark" src="/pages/recruitexam/static/wechat-bound.png" mode="aspectFit" aria-hidden="true"/>
            </view>
            <text v-else>未绑定微信</text>
            <button v-if="!account.wechat_bound" class="account-action wechat-action" :disabled="wechatBusy"
              @tap="bindWechat">
              <u-icon name="weixin-fill" size="19" color="#303030"/>
              <text>绑定微信</text>
            </button>
          </view>
          <view class="account-row">
            <text class="account-label">实名认证</text>
            <text v-if="account.identity_status === 'passed'" class="identity-confirmed">已认证</text>
            <button v-else class="account-action" @tap="openDialog('identity', $event)">{{ identityLabel }}</button>
          </view>
        </template>
        <view v-else-if="loadFailed" class="application-hint">
          个人信息加载失败
          <button class="account-action" @tap="load">重试</button>
        </view>
        <view v-else class="application-hint" role="status">正在加载个人信息…</view>
      </view>
    </view>

    <view v-if="preview" class="account-overlay certificate-preview" role="dialog" aria-label="证书预览" @keydown.esc="closePreview">
      <view class="preview-backdrop" @tap="closePreview"></view>
      <image :src="preview" mode="aspectFit" class="preview-photo" :style="previewSize"/>
      <button class="preview-close" aria-label="关闭证书预览" @tap.stop="closePreview">×</button>
    </view>
    <view v-if="dialog" class="account-overlay" @keydown="onDialogKey">
      <view ref="dialogPanel" class="application-card account-dialog" role="dialog" aria-modal="true"
        aria-labelledby="account-dialog-title" tabindex="-1">
        <view class="account-dialog-header">
          <view id="account-dialog-title" class="application-heading">{{ dialog === 'identity' ? '实名认证' : dialog === 'certificate' ? '填写证书名称' : '修改联系电话' }}</view>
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
            <button class="account-action" :disabled="identityBusy" @tap="choosePhoto('card_draft')">{{ cardFile ? '已选身份证人像面 · 重选' : '选择身份证人像面（选填）' }}</button>
            <button class="application-button primary account-submit" :disabled="identityBusy" @tap="submitIdentity">提交实名认证</button>
          </template>
        </template>
        <template v-else-if="dialog === 'certificate'">
          <view class="application-field account-field">
            <label for="certificate-upload-name">证书名称</label>
            <input id="certificate-upload-name" v-model="certificateName" maxlength="80" :disabled="busy" placeholder="请输入证书名称"/>
          </view>
          <button class="application-button primary account-submit" :disabled="busy || !certificateName.trim()" @tap="saveCertificateUpload">上传证书</button>
        </template>
        <template v-else>
          <view class="application-field account-field">
            <label for="account-mobile">中国大陆手机号</label>
            <input id="account-mobile" v-model="mobile" :disabled="busy" type="number" maxlength="11" placeholder="请输入本人手机号" @input="code = ''"/>
          </view>
          <view class="application-field account-field">
            <label for="account-code">短信验证码</label>
            <view class="account-code-row">
              <input id="account-code" v-model="code" :disabled="busy || knownPhone" type="number" maxlength="8" :placeholder="knownPhone ? '当前号码无需重复验证' : '请输入验证码'"/>
              <button class="application-button secondary" :disabled="busy || seconds > 0 || !validMobile || knownPhone" @tap="send">{{ seconds > 0 ? seconds + ' 秒后重发' : '发送验证码' }}</button>
            </view>
          </view>
          <button class="application-button primary account-submit" :disabled="busy" @tap="bind">保存联系电话</button>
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
      account: null, certificates: [], portraitSrc: '', cardFile: '', preview: '', previewSize: {}, loadFailed: false, dialog: '', identityName: '', identityNumber: '',
      certificateEditId: null, certificateName: '', certificateFile: '',
      identityBusy: false, wechatBusy: false, mobile: '', code: '', seconds: 0, busy: false, timer: null
    };
  },
  computed: {
    validMobile() {
      return /^1[3-9]\d{9}$/.test(this.mobile);
    },
    knownPhone() {
      return Boolean(this.account && this.mobile && ((this.account.bound && this.mobile === this.account.phone_number) || this.mobile === this.account.verified_login_phone));
    },
    identityLabel() {
      return {checked: '审核中', failed: '重新认证'}[this.account && this.account.identity_status] || '去认证';
    }
  },
  onLoad(query) {
    if (query.wechat) {
      const messages = {success: '微信已绑定', failed: '微信绑定未完成，请重试', conflict: '该微信已关联其他招考账号'};
      uni.showToast({title: messages[query.wechat] || messages.failed, icon: 'none'});
    }
  },
  onShow() { this.load(); },
  onUnload() { this.closePreview(); this.photoGeneration = (this.photoGeneration || 0) + 1; if (this.timer) clearInterval(this.timer); },
  methods: {
    load() {
      // 返回本页时若已切换登录账号，先清除上一次登录的私有照片。
      // #ifdef MP-WEIXIN
      const token = (this.$core.getCache('userinfo') || {}).token || '';
      if (token !== this.profileSession) {
        this.profileSession = token;
        this.resetProfile();
      }
      // #endif
      this.loadFailed = false;
      const revision = this.photoGeneration = (this.photoGeneration || 0) + 1;
      this.call('personal_profile', {}, data => {
        if (revision !== this.photoGeneration) return;
        const {name, gender, age, ethnicity, registered_address, portrait, phone_number, phone_mask, bound,
          verified_login_phone, identity_status, real_name, wechat_bound, wechat_available} = data;
        this.account = {name, gender, age, ethnicity, registered_address, portrait, phone_number, phone_mask, bound,
          verified_login_phone, identity_status, real_name, wechat_bound, wechat_available};
        this.loadImages(data, revision);
      }, 'get', () => {
        if (revision !== this.photoGeneration) return;
        this.resetProfile();
        this.loadFailed = true;
      });
    },
    resetProfile() {
      this.account = null;
      this.certificates = [];
      this.portraitSrc = '';
      this.loadedPortrait = '';
      this.dialog = '';
      this.certificateEditId = null;
      this.certificateName = this.certificateFile = '';
      this.code = this.cardFile = this.identityNumber = this.mobile = '';
      this.closePreview();
    },
    photoUrl(kind, key, thumb) {
      const base = getApp({allowDefault:true}).globalData.apiBaseUri.replace(/\/$/, '') + '/recruitexam.exam/personal_photo';
      return base + (base.includes('?') ? '&' : '?') + 'kind=' + kind + '&key=' + encodeURIComponent(key) + (thumb ? '&thumb=1' : '');
    },
    async localImage(kind, key, thumb = false) {
      const url = this.photoUrl(kind, key, thumb);
      // #ifdef H5
      return url;
      // #endif
      // #ifdef MP-WEIXIN
      const header = await this.materialHeaders();
      return new Promise((resolve, reject) => uni.downloadFile({url, header,
        success: result => result.statusCode === 200 ? resolve(result.tempFilePath) : reject(new Error('照片加载失败')),
        fail: () => reject(new Error('照片加载失败，请重试'))
      }));
      // #endif
    },
    async loadImages(data, revision) {
      // 列表只拿缩略图；原图在点开预览时读取。弹回页面的旧请求不能覆盖新照片。
      const old = this.certificates;
      this.certificates = (data.certificates || []).map(item => ({
        id:item.id, name:item.name, src:(old.find(row => row.id === item.id) || {}).src || ''
      }));
      try {
        if (data.portrait !== this.loadedPortrait) {
          const src = data.portrait ? await this.localImage('portrait', data.portrait) : '';
          if (revision !== this.photoGeneration) return;
          this.portraitSrc = src;
          this.loadedPortrait = data.portrait;
        }
      } catch (_) { if (revision === this.photoGeneration) this.portraitSrc = ''; }
      const rows = this.certificates.filter(row => !row.src);
      for (let i = 0; i < rows.length && revision === this.photoGeneration; i += 3) {
        await Promise.all(rows.slice(i,i+3).map(async row => {
          try {
            const src = await this.localImage('certificate',row.id,true);
            if (revision === this.photoGeneration) row.src = src;
          } catch (_) { /* 缩略图读取失败时仍可通过名称打开原图。 */ }
        }));
      }
    },
    async openCertificate(item) {
      const revision = this.previewRevision = (this.previewRevision || 0) + 1;
      try {
        const url = await this.localImage('certificate', item.id);
        const image = await new Promise((resolve,reject) => uni.getImageInfo({src:url,success:resolve,fail:reject}));
        if (revision !== this.previewRevision) return;
        const screen = typeof uni.getWindowInfo === 'function' ? uni.getWindowInfo() : uni.getSystemInfoSync();
        const scale = Math.min((screen.windowWidth-32)/image.width, (screen.windowHeight-100)/image.height);
        this.previewSize = {width:Math.round(scale*image.width)+'px',height:Math.round(scale*image.height)+'px'};
        this.preview = url;
      } catch (_) { uni.showToast({title:'照片加载失败，请重试',icon:'none'}); }
    },
    closePreview() { this.previewRevision = (this.previewRevision || 0) + 1; this.preview = ''; },
    choosePhoto(kind) {
      if (this.busy || this.identityBusy) return;
      uni.chooseImage({count:1, sizeType: ['compressed'], success: async result => {
        const path = result.tempFilePaths[0];
        if (!path) return;
        if (kind === 'card_draft') { this.cardFile = path; return; }
        if (kind === 'certificate') {
          this.certificateFile = path;
          this.certificateEditId = null;
          this.certificateName = '';
          this.dialog = 'certificate';
          return;
        }
        this.busy = true;
        try {
          await this.uploadPhoto(kind, path);
          this.load();
          uni.showToast({title:kind === 'identity_card' ? '证载资料已更新' : '上传成功'});
        } catch (error) { uni.showToast({title:error.message,icon:'none'}); }
        finally { this.busy = false; }
      }});
    },
    async uploadPhoto(kind, filePath, fields = {}) {
      const header = await this.materialHeaders();
      const url = getApp({allowDefault:true}).globalData.apiBaseUri.replace(/\/$/, '') + '/recruitexam.exam/personal_profile';
      return new Promise((resolve,reject) => uni.uploadFile({url,filePath,name:'file',header,withCredentials:true,
        formData:{operation:kind,...fields}, success: result => {
          try {
            const body = JSON.parse(result.data);
            if (Number(body.code) !== 1) throw new Error(body.msg || '上传失败');
            resolve();
          } catch (error) { reject(new Error(error instanceof SyntaxError ? '服务暂不可用，请稍后重试' : error.message)); }
        }, fail: () => reject(new Error('上传失败，请检查网络'))
      }));
    },
    async saveCertificateUpload() {
      const name = this.certificateName.trim();
      if (!name || !this.certificateFile || this.busy) return;
      this.busy = true;
      try {
        await this.uploadPhoto('certificate', this.certificateFile, {name});
        this.busy = false;
        this.closeDialog();
        this.load();
        uni.showToast({title:'上传成功'});
      } catch (error) {
        this.busy = false;
        uni.showToast({title:error.message,icon:'none'});
      }
    },
    editCertificateName(item) {
      if (this.busy) return;
      this.certificateName = item.name;
      this.certificateEditId = item.id;
    },
    saveCertificateName(item) {
      if (this.busy || this.certificateEditId !== item.id) return;
      const name = this.certificateName.trim();
      this.certificateEditId = null;
      if (!name) {
        uni.showToast({title:'证书名称不能为空',icon:'none'});
        return;
      }
      if (name === item.name) return;
      this.busy = true;
      this.call('personal_profile',{operation:'rename_certificate',id:item.id,name},() => {
        item.name = name;
        this.busy = false;
      },'post',() => {
        this.busy = false;
        if (this.account && this.certificates.includes(item)) {
          this.certificateName = name;
          this.certificateEditId = item.id;
        }
      });
    },
    openDialog(kind, event) {
      if (kind === 'identity') {
        if (this.account.identity_status === 'passed') return;
        this.identityName = '';
      }
      if (kind === 'phone') this.mobile = /^1[3-9]\d{9}$/.test(this.account.phone_number || '') ? this.account.phone_number : '';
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
      this.cardFile = '';
      this.certificateFile = '';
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
      if (this.identityBusy || this.account.identity_status === 'passed') return;
      const name = this.identityName.trim();
      const number = this.identityNumber.trim().toUpperCase();
      if (!name || !/^\d{17}[\dX]$/.test(number)) {
        uni.showToast({title: '请核对姓名和身份证号码', icon: 'none'});
        return;
      }
      this.identityBusy = true;
      const done = () => {
        this.identityBusy = false;
        this.account.identity_status = 'checked';
        this.closeDialog();
        this.load();
        uni.showToast({title: '已提交，等待审核', icon: 'none'});
      };
      if (this.cardFile) {
        this.uploadPhoto('submit_with_card', this.cardFile, {name, number}).then(done).catch(error => {
          this.identityBusy = false;
          uni.showToast({title:error.message, icon:'none'});
        });
      } else this.call('account', {operation:'identity',name,number}, done, 'post', () => { this.identityBusy = false; });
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
      if (this.busy || this.seconds > 0 || this.knownPhone) return;
      if (!this.validMobile) {
        uni.showToast({title: '请输入正确手机号', icon: 'none'});
        return;
      }
      this.busy = true;
      this.call('personal_profile', {operation: 'send_contact', mobile: this.mobile}, () => {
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
      if (!this.validMobile || (!this.knownPhone && !/^\d{4,8}$/.test(this.code))) {
        uni.showToast({title: '请检查手机号和验证码', icon: 'none'});
        return;
      }
      this.busy = true;
      this.call('personal_profile', {operation: 'save_contact', mobile: this.mobile, code: this.code}, () => {
        this.busy = false;
        this.closeDialog();
        this.load();
        uni.showToast({title: '联系电话已保存'});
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
.account-row > .account-action, .certificate-heading > .account-action, .identity-confirmed {margin-left:auto}
.identity-confirmed {color:#18733c;font-weight:600}
.wechat-bound {display:inline-flex;align-items:center;gap:4px}
.wechat-mark {display:block;width:1.2em;height:1em}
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
.candidate-account,.candidate-account .application-heading,.account-label {color:#161616}
.account-row,.account-value,.identity-line,.account-dialog,.account-dialog .application-hint,.account-dialog .upload-notice,.candidate-account .application-hint {color:#383838}
.account-label {color:#171717}
.account-action,.wechat-action,.account-dialog .application-button {color:#282828;background:#f1f2f4}
.candidate-account .account-dialog .application-field label {color:#171717}
.candidate-account .account-dialog .application-field input {color:#383838}
.candidate-account .account-dialog .account-submit {color:#171717;background:#e5e7ea}
.account-value,.identity-line {flex:1;min-width:0}
.identity-line,.certificate-heading {display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.portrait {display:flex;flex-direction:column;align-items:center;justify-content:center;position:relative;width:84px;height:108px;padding:0;margin:0 auto 16px;background:#f1f2f4;color:#333;font-size:25px;border-radius:8px;overflow:hidden}
.portrait image,.certificate-image image {width:100%;height:100%;display:block}
.portrait-caption {position:absolute;left:0;right:0;bottom:0;background:rgba(255,255,255,.9);font-size:12px;line-height:26px;color:#222}
.certificate-row {display:block}
.certificate-grid {display:flex;flex-wrap:wrap;gap:12px;margin-top:8px}
.certificate {display:flex;align-items:center;flex-direction:column;gap:4px}
.certificate-name {
  box-sizing:border-box;width:82px;height:36px;margin:0;padding:0 3px;
  background:transparent;color:#383838;font-size:14px;font-weight:400;line-height:36px;
  text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
}
.certificate-name::after {border:0}
input.certificate-name {border:1px solid #aebad0;border-radius:5px}
.certificate-image {padding:0;margin:0;width:82px;height:66px;display:flex;align-items:center;justify-content:center;border-radius:8px;font-size:12px;color:#333;background:#f2f2f2}
.certificate-preview {z-index:2000;padding:0;background:rgba(0,0,0,.83)}
.preview-backdrop {position:absolute;inset:0}
.preview-photo {position:relative;max-width:95%;max-height:88%}
.preview-close {position:absolute;right:16px;top:calc(16px + env(safe-area-inset-top));width:48px;height:48px;border-radius:50%;background:white;color:#151515;padding:0;font-size:32px;line-height:46px;box-shadow:0 2px 8px #0005}
</style>

<!-- #ifdef H5 -->
<style src="../../static/recruitexam-fields.css"></style>
<!-- #endif -->
