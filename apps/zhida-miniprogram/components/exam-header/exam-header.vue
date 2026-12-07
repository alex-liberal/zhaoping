<template>
  <!-- #ifdef MP-WEIXIN -->
  <view class="exam-mini-header" :class="{'mini-inset':inset}">
    <hx-navbar :config="miniNavbar">
      <text slot="max" class="mini-title">{{ miniTitle }}</text>
    </hx-navbar>
    <view v-if="inset" class="mini-links" :style="{backgroundColor:miniNavbar.backgroundColor[1]}">
      <block v-for="item in items" :key="item.key">
        <view v-if="currentMenuRoute==='pages/recruitexam/'+item.key" class="mini-link mini-current">{{ item.label }}</view>
        <navigator v-else class="mini-link" :class="{'mini-current':active===item.key}"
          :url="'/pages/recruitexam/'+item.key" open-type="navigate">{{ item.label }}</navigator>
      </block>
    </view>
    <view class="page-foot">
      <Footer :identity="identity" :footState="0" :num="messageCount"/>
    </view>
  </view>
  <!-- #endif -->
  <!-- #ifndef MP-WEIXIN -->
  <view class="exam-header" :class="{inset, desktop, compact: desktop && collapsed, 'align-content': alignContent}">
    <view class="header-content">
      <view class="header-brand" :aria-hidden="desktop && collapsed ? 'true' : null">
        <view class="header-brand-inner">
          <view class="header-eyebrow">曲靖人力资源产业园</view>
          <view class="header-title">招考服务</view>
          <view class="header-summary">公告查询 · 网上报名 · 考务服务</view>
        </view>
      </view>
      <!-- #ifdef H5 -->
      <view v-if="desktop" class="header-account portal-account">
        <text class="portal-account-name">{{ accountName || '考生' }}</text>
        <button class="red-logout-button" @tap="$emit('logout')">
          <text class="logout-icon" aria-hidden="true"></text>
          <text>安全退出</text>
        </button>
      </view>
      <!-- #endif -->
      <view class="header-links">
        <navigator v-for="item in items" :key="item.key" :class="{current:active===item.key}"
          :url="'/pages/recruitexam/'+item.key" open-type="redirect">{{ item.label }}</navigator>
      </view>
    </view>
  </view>
  <!-- #endif -->
</template>
<script>
import examMenu, {examBarColor} from './menu.js';
export default {
  props: {active:String, inset:Boolean, desktop:Boolean, alignContent:Boolean, accountName:String},
  data() {
    return {collapsed:false, items:examMenu,
      // #ifdef MP-WEIXIN
      identity:1, messageCount:0, currentMenuRoute:'',
      miniNavbar:{back:true, maxSlot:true, color:'#ffffff', backgroundColor:[1,examBarColor],
        slideBackgroundColor:[1,examBarColor], statusBarFontColor:['#ffffff','#ffffff']},
      // #endif
    };
  },
  // #ifdef MP-WEIXIN
  computed: {
    miniTitle() {
      const titles = {index:'招考报名', detail:'公告与岗位', apply:'招考报名', bulletins:'通知与日程',
        guide:'报名须知', document:'报名资料', form:'报名表', payment:'报名缴费'};
      const item = this.items.find(link => link.key === this.active);
      return titles[this.active] || (item && item.label) || '招考服务';
    }
  },
  mounted() {
    const pages = getCurrentPages();
    const current = pages[pages.length - 1];
    // 带参数的通知、准考证明细仍可打开对应的总览；总览本身无需重复入栈。
    if (current && !Object.keys(current.options || {}).length) this.currentMenuRoute = current.route;
    const user = this.$core.getUserinfo();
    this.identity = Number(user && user.group_id) === 2 ? 2 : 1;
    const app = getApp();
    this.updateCount = () => { this.messageCount = Number(app.globalData.chat_config.messageCount) || 0; };
    this.updateCount();
    uni.$on(app.globalData.Events.WebsocketMessageCount, this.updateCount);
  },
  beforeDestroy() {
    uni.$off(getApp().globalData.Events.WebsocketMessageCount, this.updateCount);
  },
  // #endif
  // #ifdef H5
  mounted() {
    window.addEventListener('scroll', this.trackScroll, {passive:true, capture:true});
    window.addEventListener('wheel', this.restoreOnWheel, {passive:true, capture:true});
  },
  beforeDestroy() {
    window.removeEventListener('scroll', this.trackScroll, true);
    window.removeEventListener('wheel', this.restoreOnWheel, true);
  },
  watch: {
    desktop() {
      this.collapsed = false;
      this.previousScrollTop = 0;
      this.previousHeaderHeight = 0;
    }
  },
  methods: {
    trackScroll(event) {
      if (!this.desktop || !this.$el.getClientRects().length) return;
      const target = event.target;
      let scroller;
      if (this.inset) {
        // 内页沿用浏览器原生滚动，表单内的下拉列表和弹窗不控制页头。
        if (target !== document) return;
        scroller = document.scrollingElement;
      } else {
        // 首页在 scroll-view 内滚动，直接读取它的原生滚动位置。
        if (!target.closest || !target.closest('.portal-scroll') || !this.$el.parentElement.contains(target)) return;
        scroller = target;
      }
      const top = Math.max(0, scroller.scrollTop);
      const bottom = Math.max(0, scroller.scrollHeight - scroller.clientHeight);
      const height = this.$el.getBoundingClientRect().height;
      const previousTop = this.previousScrollTop || 0;
      const previousHeight = this.previousHeaderHeight;
      this.previousScrollTop = top;
      this.previousHeaderHeight = height;
      // 接近页尾时收缩会缩短文档，浏览器自动修正滚动位置。忽略这次反向变化。
      if (top < previousTop && previousTop > bottom && top >= bottom - 1 && height < previousHeight) return;
      if (top < previousTop || top === 0) this.collapsed = false;
      else if (top > previousTop && top >= 16) this.collapsed = true;
    },
    restoreOnWheel(event) {
      if (this.desktop && event.deltaY < 0 && this.$el.parentElement.contains(event.target)) {
        this.collapsed = false;
      }
    }
  }
  // #endif
};
</script>
<style scoped>
/* #ifdef MP-WEIXIN */
.exam-mini-header{position:relative;z-index:10;flex:none}
.mini-inset{margin:-28rpx -28rpx 22rpx}
.mini-title{font-size:34rpx;font-weight:600;color:#fff}
.mini-links{display:flex;flex-wrap:wrap;gap:8rpx 24rpx;padding:14rpx 28rpx;color:#d7e6ff;font-size:25rpx}
.mini-link{padding:6rpx 0}
.mini-current{color:#fff;font-weight:600;border-bottom:2rpx solid #b7d5ff}
/* #endif */
.exam-header{position:sticky;top:0;z-index:9;flex-shrink:0;padding:22px 20px 16px;background:linear-gradient(115deg,#112b50,#235293);color:#fff;line-height:1.4;box-sizing:border-box}
.exam-header.inset{margin:-28rpx -28rpx 18px}
.header-eyebrow{color:#c7ddff;font-size:13px}
.header-title{font-size:27px;font-weight:700;margin:4px 0}
.header-summary{font-size:14px}
.header-links{display:flex;flex-wrap:wrap;gap:4px 16px;margin-top:12px;font-size:14px}
.header-links navigator{padding:6px 0;color:#d7e6ff}
.header-links .current{color:white;font-weight:700;border-bottom:2px solid #b7d5ff}
.exam-header.desktop{padding:28px max(40px,calc((100vw - 1180px)/2)) 24px}
.exam-header.desktop.inset{margin:-28px calc(0px - max(32px,calc((100vw - 1120px)/2))) 24px}
.desktop .header-title{font-size:32px;margin:8px 0}
/* #ifdef H5 */
.desktop .header-content{position:relative}
.desktop .header-brand{display:grid;grid-template-rows:1fr;opacity:1;transition:grid-template-rows .18s ease,opacity .15s ease}
.desktop .header-brand-inner{min-height:0;overflow:hidden}
.desktop .header-account{position:absolute;top:0;right:0;max-width:240px;transition:top .18s ease,transform .18s ease}
.portal-account{display:flex;align-items:center;gap:14px;font-size:15px;min-width:0}
.portal-account-name{min-width:0;max-width:148px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:600}
@font-face{
  font-family:ExamLogoutIcon;
  src:url('/assets/libs/font-awesome/fonts/fontawesome-webfont.woff2') format('woff2');
  font-display:block;
}
.portal-account .red-logout-button{
  box-sizing:border-box;
  display:inline-flex;
  flex:none;
  align-items:center;
  justify-content:center;
  gap:4px;
  margin:0;
  padding:9px 16px;
  border:1px solid #ca3d36;
  border-radius:10px;
  background:#ca3d36;
  color:#fff;
  font-family:inherit;
  font-size:13px;
  font-weight:600;
  line-height:1.4286;
  white-space:nowrap;
  cursor:pointer;
  transition:background-color .16s ease,box-shadow .16s ease;
}
.red-logout-button::after{border:0}
.logout-icon::before{content:'\f08b';font:13px/1 ExamLogoutIcon}
.portal-account .red-logout-button:not([disabled]):hover{background:#f52713;border-color:#f31f0a}
.portal-account .red-logout-button:not([disabled]):active{background:#db1c09;border-color:#b41708}
.red-logout-button:focus-visible{outline:2px solid #b41708;outline-offset:2px}
.red-logout-button[disabled]{opacity:.65;cursor:not-allowed}
@media (prefers-reduced-motion: reduce){.portal-account .red-logout-button{transition:none}}
.exam-header.desktop{transition:padding .18s ease}
.exam-header.desktop.compact{padding-top:10px;padding-bottom:10px}
.desktop.compact .header-brand{grid-template-rows:0fr;opacity:0;visibility:hidden}
.desktop.compact .header-links{margin-top:0;padding-right:260px}
.desktop.compact .header-account{top:50%;transform:translateY(-50%)}
@media (prefers-reduced-motion: reduce){.exam-header.desktop,.desktop .header-brand,.desktop .header-account{transition:none}}
/* #endif */
.desktop .header-links{gap:28px;margin-top:20px;font-size:15px}
.exam-header.align-content{padding-left:var(--application-page-gutter);padding-right:var(--application-page-gutter)}
.align-content .header-content{
  box-sizing:border-box;
  max-width:var(--application-content-width);
  margin:0 auto;
  /* 对齐卡片内的正文。额外的 1px 与卡片边框同宽。 */
  padding:0 calc(var(--application-card-padding) + 1px);
}
@media print{.exam-header{display:none}}
</style>
