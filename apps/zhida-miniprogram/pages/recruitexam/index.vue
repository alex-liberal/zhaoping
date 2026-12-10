<template>
<view v-if="examAccess" class="exam-portal" :class="{'exam-desktop':examDesktop}">
<exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" active="index"/>
<scroll-view scroll-y class="portal-scroll" @scrolltolower="onPortalBottom">
<!-- #ifdef MP-WEIXIN -->
<view class="exam-cover-band" :style="'--exam-bar-color:'+examBarColor">
<swiper v-if="managedBanners.length" class="exam-cover" :circular="managedBanners.length>1"
  :autoplay="managedBanners.length>1 && !bannerVideoId" :interval="5000"
  :indicator-dots="managedBanners.length>1" indicator-active-color="#ffffff" @change="bannerVideoId=0">
  <swiper-item v-for="banner in managedBanners" :key="banner.id">
    <video v-if="banner.video && bannerVideoId===banner.id" class="exam-banner-video"
      :src="banner.media" :poster="banner.cover" autoplay controls object-fit="cover" aria-label="招考横幅视频"/>
    <view v-else class="exam-banner-item" @tap="openManagedBanner(banner)">
      <image :src="failedCovers[banner.cover] ? defaultCover : banner.cover" mode="aspectFill"
        @error="coverFailed(banner.cover)" aria-label="招考首页横幅"/>
      <button v-if="banner.video" class="exam-banner-play" @tap.stop="openManagedBanner(banner)">播放视频</button>
    </view>
  </swiper-item>
</swiper>
<swiper v-else-if="slides.length" class="exam-cover" :circular="slides.length>1" :autoplay="slides.length>1"
  :interval="5000" :indicator-dots="slides.length>1" indicator-active-color="#ffffff">
  <swiper-item v-for="slide in slides" :key="slide.id">
    <navigator :url="'/pages/recruitexam/detail?id='+slide.id" :aria-label="slide.title">
      <image :src="failedCovers[slide.cover_url] ? defaultCover : slide.cover_url" mode="aspectFill"
        @error="coverFailed(slide.cover_url)"/>
      <text class="exam-cover-caption">{{ slide.title }}</text>
    </navigator>
  </swiper-item>
</swiper>
<image v-else class="exam-cover" :src="defaultCover" mode="aspectFill" aria-label="招考服务横幅"/>
</view>
<!-- #endif -->
<view class="portal-inner">
<!-- #ifdef MP-WEIXIN -->
<view class="home-shortcuts exam-shortcuts clearfix col6 fs24 pt20">
  <block v-for="item in examMenu" :key="item.key">
    <view v-if="item.key==='index'" class="quick_link1">
      <image class="quick_icon" src="/static/public/exam-registration.png" mode="aspectFill"/>
      <view class="mt15">{{ item.label }}</view>
    </view>
    <view v-else-if="item.key==='feedback'" class="quick_link1">
      <button class="feedback-shortcut" @tap="openFeedback">
        <view class="quick_icon exam-icon-face">
          <image src="/pages/recruitexam/static/menu-feedback.png" mode="aspectFit"/>
        </view>
        <view class="mt15">{{ item.label }}</view>
      </button>
    </view>
    <navigator v-else class="quick_link1" :url="'/pages/recruitexam/'+item.key" open-type="navigate" hover-class="none">
      <view class="quick_icon exam-icon-face">
        <image :src="'/pages/recruitexam/static/menu-'+item.key+'.png'" mode="aspectFit"/>
      </view>
      <view class="mt15">{{ item.label }}</view>
    </navigator>
  </block>
</view>
<!-- #endif -->
<!-- #ifndef MP-WEIXIN -->
<view v-if="!examDesktop" class="exam-auth-state">
  <text>{{ examAccountName ? examAccountName + "，" : "" }}欢迎登录招考报名系统</text>
  <!-- #ifdef H5 -->
  <button v-if="examWebUser" size="mini" @tap="examWechatLogout">安全退出</button>
  <!-- #endif -->
</view>
<swiper v-if="slides.length" class="portal-banner" circular autoplay :interval="5000" indicator-dots><swiper-item v-for="slide in slides" :key="slide.id"><navigator :url="'/pages/recruitexam/detail?id='+slide.id"><image :src="slide.cover_url" mode="aspectFill"/><view class="banner-title">{{slide.title}}</view></navigator></swiper-item></swiper>
<!-- #endif -->
<!-- #ifndef MP-WEIXIN -->
<view class="section-title">招考公告</view>
<!-- #endif -->
<view class="search-row"><input v-model="keyword" maxlength="80" placeholder="输入公告关键词/岗位/招考单位" placeholder-style="color:#596579" confirm-type="search" @confirm="search"/><button size="mini" @tap="search">搜索</button></view>
<view class="status-tabs"><view v-for="tab in tabs" :key="tab.value" :class="['status-'+tab.value,{active:filter===tab.value}]" @tap="selectFilter(tab.value)">{{tab.label}}</view></view>
<view class="announcement-list">
  <view v-for="row in visibleRows" :key="row.id" class="announcement" :class="{'announcement-unavailable':row.unavailable}">
    <navigator class="announcement-link" :url="row.detailUrl">
      <view class="announcement-top">
        <!-- #ifndef MP-WEIXIN -->
        <text class="badge" :class="{'badge-applied':row.applied,'badge-closed':row.unavailable}">{{row.badge}}</text>
        <!-- #endif -->
        <text class="announcement-number">公告 #{{row.id}}</text>
      </view>
      <view class="announcement-title">{{row.title}}</view>
      <view class="announcement-meta">{{ row.recruit_count == null ? '招聘人数待公布' : '招聘 ' + row.recruit_count + ' 人' }} · {{row.position_count}} 个岗位</view>
      <view class="announcement-meta">所属地区：{{row.region || '待公布'}}</view>
    </navigator>
    <view class="announcement-footer">
      <navigator v-if="row.action && row.action.url" class="announcement-action" :class="row.action.style"
        :url="row.action.url" :aria-label="row.action.label + '，' + row.title">{{row.action.label}}</navigator>
      <button v-else-if="row.action" class="announcement-action" :class="row.action.style" disabled>{{row.action.label}}</button>
      <view class="deadline">报名截止 {{row.deadline}}</view>
    </view>
  </view>
</view><view v-if="page && !visibleRows.length" class="empty">当前暂无符合条件的公告</view><view class="announcement-end">
  <button v-if="listFailed" @tap="retryList">重新加载公告</button>
  <button v-else-if="page<last" @tap="more">加载更多公告</button>
</view>
<!-- #ifndef MP-WEIXIN -->
<view class="portal-notices" role="region" aria-labelledby="portal-notices-title">
  <view class="portal-notices-heading">
    <view id="portal-notices-title">通知与日程</view>
    <navigator url="/pages/recruitexam/bulletins" aria-label="更多招考通知">更多 ›</navigator>
  </view>
  <navigator v-for="item in noticeItems" :key="item.key" class="portal-notice" :url="item.url">
    <view class="portal-notice-main">
      <view class="portal-notice-title">{{item.title}}</view>
      <view class="portal-notice-preview">{{item.preview}}</view>
      <text class="portal-notice-tag">{{item.category}}</text>
    </view>
    <view class="portal-notice-meta">
      <text>{{item.date}}</text>
      <text class="portal-notice-action">{{item.action}} ›</text>
    </view>
  </navigator>
  <view v-if="!noticeItems.length" class="portal-notice-empty">{{noticeStatus}}</view>
</view>
<!-- #endif -->
<view v-if="videos.length" class="section-title">招考视频</view><view v-for="media in videos" :key="media.id" class="video-card"><video :src="media.video_url" :poster="media.cover_url" controls :autoplay="false"/><view>{{media.title}}</view></view>
<!-- #ifndef MP-WEIXIN -->
<navigator class="public-link" url="/pages/recruitexam/results">查看录用公示 ›</navigator>
<!-- #endif -->
</view></scroll-view>
<!-- #ifdef MP-WEIXIN -->
<view v-if="feedbackOpen" class="exam-feedback-overlay">
  <view class="exam-feedback-card" role="dialog" aria-label="意见反馈">
    <view class="exam-feedback-head">
      <text>意见反馈</text>
      <button class="exam-feedback-close" aria-label="关闭意见反馈" :disabled="feedbackSending" @tap="closeFeedback">×</button>
    </view>
    <textarea v-model="feedbackContent" maxlength="1000" :disabled="feedbackSending"
      aria-label="反馈内容" placeholder="请描述你在招考报名中遇到的问题或建议"/>
    <text class="exam-feedback-count">{{feedbackContent.length}} / 1000</text>
    <button class="exam-feedback-send" :disabled="feedbackSending || !feedbackContent.trim()" @tap="submitFeedback">{{feedbackSending ? '提交中…' : '提交反馈'}}</button>
  </view>
</view>
<!-- #endif -->
</view>
</template>
<script>
import exam from './exam.js';
import bulletinLabels from './bulletin-labels.js';
// #ifdef MP-WEIXIN
import examMenu, {examBarColor} from '../../components/exam-header/menu.js';
// #endif
export default {
 mixins:[exam],
 data(){return {
  // #ifdef MP-WEIXIN
  examMenu, examBarColor, feedbackOpen:false, feedbackSending:false, feedbackContent:'', filter:'open', defaultCover:'/pages/recruitexam/static/exam-hall.jpg', failedCovers:{}, managedBanners:[], bannerVideoId:0,
  // #endif
  // #ifndef MP-WEIXIN
  filter:'all',
  // #endif
  keyword:'',visibleRows:[],listFailed:false,page:0,last:0,media:[],bulletins:[],noticeStatus:'正在加载通知与日程…',tabs:[{value:'open',label:'正在报名'},{value:'future',label:'即将开始'},{value:'closed',label:'报名结束'},{value:'all',label:'全部'}]}},
 computed:{
  slides(){return this.media.filter(row=>row.cover_url)},
  videos(){return this.media.filter(row=>row.video_url)},
  // #ifndef MP-WEIXIN
  noticeItems(){
   const notices=this.bulletins.map(row=>({
    key:'notice-'+row.id, title:row.title, preview:row.content, date:this.formatDate(row.publish_at),
    category:bulletinLabels[row.category]||'招考通知', action:'查看通知',
    url:'/pages/recruitexam/bulletins?id='+row.exam_id+'&notice_id='+row.id
   }));
   const schedules=this.media.filter(row=>row.schedule && row.schedule.trim()).slice(0,3).map(row=>({
    key:'schedule-'+row.id, title:row.title, preview:row.schedule, date:'',
    category:'日程安排', action:'查看日程', url:'/pages/recruitexam/detail?id='+row.id
   }));
   return notices.concat(schedules);
  }
  // #endif
 },
 created(){
  // 这些值仅用于分页、防止旧请求覆盖和计算状态，不经 setData 发送。
  this.rows=[]; this.listRequest=0; this.listLoading=false; this.nextStageChange=Infinity;
 },
 onLoad(){
  // #ifdef MP-WEIXIN
  this.fetchManagedBanners();
  // #endif
  this.call('portal',{},data=>{this.media=data;if(this.page)this.$nextTick(this.observeListEnd)});
 },
 onShow(){
  this.updateVisibleRows();
  clearInterval(this.statusClock);
  this.statusClock=setInterval(()=>{if(Date.now()/1000>=this.nextStageChange)this.updateVisibleRows()},30000);
  this.refreshExamWebSession();
  this.load(1);
  // #ifndef MP-WEIXIN
  this.call('bulletins',{page:1},data=>{
   this.bulletins=data.data.slice(0,6);
   this.noticeStatus='暂无已发布的通知与日程';
  },'get',()=>{this.noticeStatus='通知与日程暂不可用，请稍后重试';});
  // #endif
 },
 onHide(){clearInterval(this.statusClock);this.stopListObserver();this.listRequest++},
 onUnload(){clearInterval(this.statusClock);this.stopListObserver();this.listRequest++},
 methods:{
  // #ifdef MP-WEIXIN
  fetchManagedBanners(){
   this.$core.get({
    url:'xilujob.banner/banners/group/exam_index', loading:false, fail:()=>{},
    success:res=>{
     const banners=Array.isArray(res.data)?res.data:[];
     this.managedBanners=banners.filter(row=>row.image).map(row=>{
      const video=/\.(mp4|webm)(?:[?#]|$)/i.test(row.image);
      return {
       id:Number(row.id), video, media:video?this.cdnurl(row.image):'',
       cover:video?(row.video_cover?this.cdnurl(row.video_cover):this.defaultCover):this.cdnurl(row.image),
       link:row.minapp_url||''
      };
     });
    }
   });
  },
  openManagedBanner(banner){
   if(banner.video){this.bannerVideoId=banner.id;return;}
   if(!/^\/pages\/[a-z0-9_/-]+(?:\?[^#]*)?$/i.test(banner.link))return;
   uni.navigateTo({url:banner.link,fail:()=>uni.switchTab({url:banner.link})});
  },
  // #endif
  // #ifdef MP-WEIXIN
  openFeedback(){this.feedbackOpen=true;},
  closeFeedback(){if(!this.feedbackSending)this.feedbackOpen=false;},
  submitFeedback(){
   const content=this.feedbackContent.trim();
   if(!this.examAccess || !this.feedbackOpen || this.feedbackSending || !content) return;
   // 失败重试沿用请求标识，避免网络丢失响应后重复提交。
   if(!this.feedbackRequestKey || this.feedbackLastContent!==content) {
    this.feedbackRequestKey=Array.from({length:32},()=>Math.floor(Math.random()*16).toString(16)).join('');
    this.feedbackLastContent=content;
   }
   this.feedbackSending=true;
   this.call('feedback',{content,request_key:this.feedbackRequestKey},()=>{
    this.feedbackSending=false;
    this.feedbackOpen=false;
    this.feedbackContent='';
    this.feedbackRequestKey='';
    uni.showToast({title:'反馈已提交',icon:'success'});
   },'post',()=>{this.feedbackSending=false;});
  },
  coverFailed(url){if(!this.failedCovers[url]) this.$set(this.failedCovers,url,true);},
  // #endif
  updateVisibleRows(){
   const now=Date.now()/1000;
   this.nextStageChange=Infinity;
   const visible=[];
   for(const row of this.rows){
    const stage=row.cancelled?'cancelled':now<row.opens?'future':now>=row.closes?'closed':'open';
    if(stage==='future')this.nextStageChange=Math.min(this.nextStageChange,row.opens);
    if(stage==='open')this.nextStageChange=Math.min(this.nextStageChange,row.closes);
    if(this.filter!=='all' && this.filter!==stage)continue;
    const detailUrl='/pages/recruitexam/detail?id='+row.id;
    visible.push({
     id:row.id,title:row.title,recruit_count:row.recruit_count,position_count:row.position_count,region:row.region,
     deadline:this.formatDate(row.closes),detailUrl,
     unavailable:stage==='closed'||stage==='cancelled',
     // #ifndef MP-WEIXIN
     applied:stage==='open' && row.is_applied===true,
     badge:stage==='open' && row.is_applied===true?'已报名':{future:'即将开始',open:'正在报名',closed:'报名结束',cancelled:'场次已取消'}[stage],
     // #endif
     action:this.applicationAction(row,stage,detailUrl)
    });
   }
   this.visibleRows=visible;
  },
  applicationAction(row,stage,detailUrl){
   // #ifdef MP-WEIXIN
   // 提交记录仍可在截止后查看。草稿只在受理期间提供续填入口。
   const record=row.application;
   const recordUrl=record?.id ? '/pages/recruitexam/ticket?id='+record.id : '';
   if(stage==='cancelled') return {label:'场次已取消',style:'status-closed',url:recordUrl};
   if(record || row.is_applied===true){
    const ended={withdrawn:'已撤回',disqualified:'资格已取消'}[record?.stage];
    return {label:ended || '已报名',style:ended?'status-closed':'status-applied',url:recordUrl || '/pages/recruitexam/mine'};
   }
   if(stage==='future') return {label:'即将开始',style:'status-future'};
   if(stage==='closed') return {label:'报名结束',style:'status-closed'};
   return {label:'立即报名',style:'status-open',url:row.has_draft?'/pages/recruitexam/apply?id='+row.id:detailUrl+'&apply=1'};
   // #endif
   // #ifndef MP-WEIXIN
   if(row.application){
    const labels={withdrawn:'已撤回',disqualified:'资格已取消'};
    return {label:labels[row.application.stage]||'已报名',url:'/pages/recruitexam/ticket?id='+row.application.id,style:'action-record'};
   }
   if(row.has_draft) {
    return {label:'报名中',url:stage==='open'?'/pages/recruitexam/apply?id='+row.id:'',style:'action-draft'};
   }
   if(stage==='open') return {label:'报名',url:detailUrl+'&apply=1',style:'action-apply'};
   return null;
   // #endif
  },
  // 在有视频的页面，公告列表末尾可能距离整个滚动区域底部很远。
  observeListEnd(){
   // #ifdef MP-WEIXIN
   if(this.listObserver || !this.videos.length || this.page>=this.last)return;
   this.listObserver=uni.createIntersectionObserver(this,{initialRatio:1});
   this.listObserver.relativeTo('.portal-scroll').observe('.announcement-end',entry=>{
    if(entry.intersectionRatio>0 && !this.listFailed)this.more();
   });
   // #endif
  },
  stopListObserver(){if(this.listObserver){this.listObserver.disconnect();this.listObserver=null}},
  onPortalBottom(){
   // #ifdef MP-WEIXIN
   if(!this.listFailed)this.more();
   // #endif
  },
  selectFilter(value){this.filter=value;this.load(1)},
  search(){this.keyword=this.keyword.trim();this.filter=this.keyword?'all':'open';this.load(1)},
  retryList(){if(!this.listLoading)this.load(this.page+1)},
  more(){if(!this.listLoading&&this.page<this.last)this.load(this.page+1)},
  load(page){
   if(page===1){
    this.stopListObserver();
    this.rows=[];this.visibleRows=[];this.page=0;this.last=0;
    this.listKeyword=this.keyword;
   }
   const request=++this.listRequest;
   this.listLoading=true;this.listFailed=false;
   const params={keyword:this.listKeyword,page,filter:this.filter};
   // #ifdef MP-WEIXIN
   params.pagesize=8;
   // #endif
   this.call('lists',params,data=>{
    if(request!==this.listRequest)return;
    // 翻页期间发布新公告时，上一页的最后一项可能再次出现。
    const seen=new Set(this.rows.map(row=>row.id));
    this.rows=this.rows.concat(data.data.filter(row=>!seen.has(row.id)));
    this.updateVisibleRows();
    this.page=page;this.last=data.last_page;this.listLoading=false;
    this.$nextTick(this.observeListEnd);
   },'get',()=>{if(request===this.listRequest){this.listLoading=false;this.listFailed=true}});
  }
 }
};
</script>
<style scoped>
.exam-portal{height:100vh;background:#f3f6fc;display:flex;flex-direction:column;color:var(--exam-blue,#16294b)}.portal-header{flex-shrink:0;background:linear-gradient(120deg,var(--exam-blue,#102653),var(--exam-blue,#2058d4));padding:34rpx 32rpx;color:#fff}.eyebrow{font-size:24rpx;color:#c7ddff}.portal-title{font-size:46rpx;font-weight:700;margin:8rpx 0}.portal-scroll{flex:1;height:0;min-height:0}.portal-inner{padding:26rpx 28rpx calc(40rpx + env(safe-area-inset-bottom))}.portal-banner{height:300rpx;border-radius:24rpx;overflow:hidden;margin-bottom:24rpx}.portal-banner navigator,.portal-banner image{width:100%;height:300rpx}.banner-title{position:absolute;bottom:0;padding:20rpx;color:#fff;background:rgba(var(--exam-blue-rgb,16,38,83),.7);left:0;right:0}.section-title{font-size:34rpx;font-weight:700;margin:32rpx 0 20rpx}.search-row{display:flex;gap:12rpx;align-items:center}.search-row input{flex:1;background:#fff;padding:20rpx;border-radius:16rpx}.search-row button{background:var(--exam-blue,#2058d4);color:#fff}.status-tabs{display:flex;justify-content:space-between;margin:24rpx 0;font-size:24rpx}.status-tabs view{padding:12rpx}.status-tabs .active{background:var(--exam-blue,#2058d4);color:#fff;border-radius:12rpx}.announcement{display:block;background:#fff;border-radius:22rpx;padding:28rpx;margin:18rpx 0;line-height:1.7}.announcement-top{display:flex;justify-content:space-between;font-size:22rpx;color:#546176}.badge{color:var(--exam-blue,#2058d4);background:#e8f0ff;padding:2rpx 12rpx;border-radius:8rpx}.announcement-title{font-size:32rpx;font-weight:600;margin:14rpx 0}.deadline{color:#546176;font-size:24rpx;margin-top:12rpx}.empty{padding:48rpx;text-align:center;color:#546176}.video-card{background:#fff;border-radius:20rpx;overflow:hidden;margin-bottom:22rpx}.video-card video{width:100%}.video-card view{padding:20rpx}.public-link{padding:28rpx;background:#e8f0ff;color:var(--exam-blue,#2058d4);border-radius:16rpx;margin-top:24rpx}
.exam-wechat-login{display:block;width:100%;height:48px;min-height:48px;line-height:48px;padding:0;box-sizing:border-box;background:linear-gradient(120deg,var(--exam-blue,#2058d4),#287cea);color:#fff;border-radius:16rpx;font-size:28rpx}.exam-auth-state{display:flex;align-items:center;justify-content:space-between;background:#fff;padding:20rpx;border-radius:18rpx;color:var(--exam-blue,#173461)}.exam-auth-state button{margin:0}.exam-auth-hint{font-size:24rpx;color:#7a5c24;margin-top:16rpx}</style>


<style scoped src="./desktop.h5.css"></style>
<!-- #ifdef MP-WEIXIN -->
<style scoped src="../../styles/home-shortcuts.css"></style>
<style scoped src="./theme.css"></style>
<!-- #endif -->
<style scoped>
.announcement{display:flex;flex-direction:column;min-width:0}
.announcement-link{display:block;flex:1;overflow-wrap:anywhere}
.announcement-footer{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin-top:10px}
.announcement-footer .deadline{margin:0 0 0 auto;text-align:right}
.announcement-action{
 box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;min-height:36px;
 margin:0;padding:5px 16px;border-radius:8px;font-size:14px;font-weight:650;line-height:1.4;white-space:nowrap;
}
.announcement-action:focus-visible,.announcement-link:focus-visible{outline:2px solid var(--exam-blue,#2058d4);outline-offset:3px}
.announcement-action.action-apply{background:var(--exam-blue,#2058d4);color:#fff}
.announcement-action.action-apply:hover{background:var(--exam-blue,#1846ad)}
.announcement-action.action-draft{background:#fff1d6;color:#794600}
.announcement-action.action-record{background:#e6f5ee;color:#126348}
.announcement-action.action-record:hover,.announcement-action.action-draft:hover{text-decoration:underline}
.announcement-action[disabled],.announcement-unavailable .announcement-action.action-record{background:#e2e6eb;color:#465363}
.announcement-action::after{border:0}
.announcement.announcement-unavailable{background:#edf0f3;border-color:#d7dde4;color:#485466}
.exam-desktop .announcement.announcement-unavailable:hover{border-color:#a1adbd}
.announcement-unavailable .announcement-top,.announcement-unavailable .deadline{color:#566374}
.badge.badge-applied{background:#e6f5ee;color:#126348;font-weight:700}
.badge.badge-closed{background:#bd2731;color:#fff;font-weight:700}
.portal-notices{margin-top:36px}
.portal-notices-heading{position:relative;display:flex;align-items:center;justify-content:space-between;gap:12px;min-height:32px;margin-bottom:24px;padding-left:20px;color:#333;font-size:23px}
.portal-notices-heading::before{position:absolute;left:0;top:0;bottom:0;width:10px;background:#006eff;content:''}
.portal-notices-heading navigator{flex:none;color:#647389;font-size:14px}
.portal-notice{box-sizing:border-box;display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:24px;margin-bottom:12px;padding:20px 26px;border-radius:10px;background:#fff;box-shadow:0 1px 3px rgba(25,52,84,.09);transition:box-shadow .16s ease}
.portal-notice:hover,.portal-notice:focus-within{box-shadow:0 7px 18px rgba(25,52,84,.24),0 2px 5px rgba(25,52,84,.12)}
.portal-notice-main,.portal-notice-meta{min-width:0;display:grid;align-content:start;gap:9px}
.portal-notice-title{color:#151b26;font-size:17px;font-weight:600;overflow-wrap:anywhere}
.portal-notice:hover .portal-notice-title,.portal-notice:focus-within .portal-notice-title{color:#076df0}
.portal-notice-preview{display:-webkit-box;overflow:hidden;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow-wrap:anywhere;color:#536278;font-size:14px;line-height:1.55}
.portal-notice-tag{justify-self:start;padding:3px 7px;border-radius:4px;background:#edf3fc;color:var(--exam-blue,#385572);font-size:13px}
.portal-notice-meta{align-content:space-between;justify-items:end;color:#536278;font-size:14px}
.portal-notice-action{color:var(--exam-blue,#0761c9);white-space:nowrap}
.portal-notice-empty{padding:24px 20px;background:#fff;border-radius:10px;color:#536278;font-size:14px}
/* #ifdef MP-WEIXIN */
.exam-portal{box-sizing:border-box;padding-bottom:calc(98rpx + env(safe-area-inset-bottom))}
.announcement .announcement-link,.announcement .announcement-top,.announcement .deadline{color:#000}
.announcement-number{margin-left:auto}
.announcement-meta{font-size:26rpx;color:#333;line-height:1.65}
.status-tabs{color:#111}
/* 报名按钮与选中的分类共用同一组状态色。用文字同时说明状态。 */
.status-tabs .active.status-all,.status-tabs .active.status-open,.announcement .announcement-action.status-open{
 background:var(--exam-blue,#1c42cb);color:#fff;
}
.announcement .announcement-action.status-applied{background:#147348;color:#fff}
.status-tabs .active.status-future,.announcement .announcement-action.status-future{background:#e8e3dc;color:#514940}
.status-tabs .active.status-closed,.announcement .announcement-action.status-closed{background:#59616b;color:#fff}
/* 垂直留白由外框承担，避免原生 input 的默认高度被上下内边距占满。 */
.search-row {
  padding:4px 4px 4px 14px;
  gap:8px;
  border:1px solid #d4dfef;
  border-radius:12px;
  background:#fff;
  box-shadow:0 3px 10px rgba(var(--exam-blue-rgb,25,60,104),.14);
}
.search-row input {
  flex:1 1 0%;
  min-width:0;
  height:40px;
  padding:0;
  font-size:15px;
  line-height:normal;
  color:var(--exam-blue,#16294b);
}
.search-row button {
  display:flex;
  flex:none;
  align-items:center;
  justify-content:center;
  height:40px;
  margin:0;
  padding:0 18px;
  border-radius:8px;
  font-size:15px;
  line-height:normal;
}
.exam-cover{position:relative;display:block;width:100%;height:var(--exam-cover-height);overflow:hidden;border-radius:18rpx;background:#dbe7f5}
.feedback-shortcut{display:block;width:100%;padding:0;margin:0;border:0;background:transparent;color:inherit;font-size:inherit;font-weight:inherit;line-height:inherit}
.feedback-shortcut::after,.exam-feedback-card button::after{border:0}
.exam-feedback-overlay{position:fixed;inset:0;z-index:1100;display:flex;align-items:center;justify-content:center;padding:28rpx;background:rgba(15,28,52,.58);box-sizing:border-box}
.exam-feedback-card{width:100%;max-width:560px;padding:28rpx;background:#fff;color:#161616;border-radius:24rpx;box-sizing:border-box}
.exam-feedback-head{display:flex;align-items:center;justify-content:space-between;font-size:34rpx;font-weight:600}
.exam-feedback-close{width:44px;height:44px;margin:0;padding:0;background:#f1f4f9;color:#313a49;line-height:44px;font-size:25px}
.exam-feedback-card textarea{width:100%;height:230rpx;box-sizing:border-box;margin-top:16rpx;padding:18rpx;border:1px solid #bfcade;border-radius:12rpx;font-size:28rpx;color:#161616}
.exam-feedback-count{display:block;text-align:right;margin:10rpx 0 20rpx;font-size:24rpx;color:#505967}
.exam-feedback-send{min-height:44px;line-height:44px;margin:0;background:var(--exam-blue,#1c42cb);color:#fff;font-size:30rpx}
.exam-feedback-send[disabled]{background:#e4e7ed;color:#505967}
.exam-cover navigator,.exam-cover image,.exam-banner-item,.exam-banner-video{display:block;width:100%;height:100%}
.exam-banner-item{position:relative}
.exam-banner-play{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);margin:0;padding:0 18rpx;border-radius:10rpx;background:rgba(15,30,58,.8);color:#fff;font-size:24rpx}
.exam-cover-caption{position:absolute;bottom:0;left:0;right:0;padding:34rpx 22rpx 22rpx;background:linear-gradient(transparent,rgba(var(--exam-blue-rgb,14,37,68),.85));color:white;font-size:28rpx;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.exam-cover-band {
  --exam-cover-height:232rpx;
  position:relative;
  padding:26rpx 28rpx 0;
}
/* 让顶栏到图片中线共用一整块底色，避免取整时在图片上下边缘留下细线。 */
.exam-cover-band::before {
  content:'';
  position:absolute;
  top:0;
  right:0;
  bottom:calc(var(--exam-cover-height) / 2);
  left:0;
  background:var(--exam-bar-color);
  pointer-events:none;
}
.portal-inner { padding-top:0; }
.exam-shortcuts { margin:0 2rpx 20rpx; }
.exam-icon-face {
  display:inline-block; position:relative; overflow:hidden;
  border-radius:25%; background:linear-gradient(145deg,#54b9ff,#2469eb);
}
.exam-icon-face image {
  position:absolute; top:18%; left:18%; width:64%; height:64%;
  filter:brightness(0) invert(1);
}
/* #endif */
@media (max-width:600px){
 .portal-notices-heading{font-size:20px;margin-bottom:16px}
 .portal-notice{grid-template-columns:minmax(0,1fr);gap:12px;padding:15px}
 .portal-notice-meta{display:flex;justify-content:space-between;align-items:center}
}
/* #ifdef H5 */
.exam-desktop .portal-scroll ::v-deep .uni-scroll-view{overflow-anchor:none}
@media (prefers-reduced-motion:reduce){.portal-notice{transition:none}}
/* #endif */
</style>
