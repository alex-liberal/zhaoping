<template><view v-if="examAccess" class="exam-page" :class="{'exam-desktop':examDesktop}"><exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" inset active="ticket"/>
<view v-if="!id" class="ticket-list">
  <!-- #ifndef MP-WEIXIN -->
  <view class="title">我的准考证</view>
  <!-- #endif -->
  <view v-for="item in tickets" :key="item.id" class="card">
    <view class="title">{{item.title}}</view>
    <view>{{item.position}}</view>
    <template v-if="item.ticket_available">
      <view class="hint">准考证号 {{item.progress.ticket_no}}</view>
      <navigator class="cta" :url="'/pages/recruitexam/document?id='+item.id+'&type=ticket'">准考证下载与打印</navigator>
    </template>
    <view v-else class="hint">{{item.ticket_banned ? '准考证已封禁' : '准考证暂不可打印，请关注招考通知和打印时间。'}}</view>
  </view>
  <view v-if="!tickets.length && !ticketsLoading && !ticketsFailed" class="card">暂无报名记录</view>
  <button class="ticket-retry" v-if="ticketsFailed || ticketsPage<ticketsLast" :disabled="ticketsLoading" @tap="loadTickets(ticketsFailed && !tickets.length ? 1 : ticketsPage+1)">{{ticketsFailed ? '重新加载' : '加载更多'}}</button>
</view>
<view v-if="row" class="card"><view class="title">{{row.title}}</view><view>姓名：{{row.candidate_name}} · 报名编号：{{row.id}}</view><view>岗位：{{row.position}}</view><view>当前进度：{{stageLabel(row.progress.stage)}}</view><view class="hint" v-if="row.progress.review_note">处理意见：{{row.progress.review_note}}</view><view class="workflow-track"><text v-for="stage in steps" :key="stage.key" :class="{'current':row.progress.stage===stage.key}">{{stage.label}}</text></view><navigator class="cta" :url="'/pages/recruitexam/form?id='+row.id">查看 / 下载报名表</navigator><navigator v-if="row.progress.stage==='correction'" class="cta" :url="'/pages/recruitexam/apply?id='+row.exam_id">补正资料并重新提交</navigator><navigator v-if="row.progress.fee_cents>0" class="cta" :url="'/pages/recruitexam/payment?id='+row.id">{{row.fee_paid?'缴费记录':'办理报名缴费'}}</navigator><template v-if="row.ticket_available"><view class="title">准考证信息</view><view>准考证号：{{row.progress.ticket_no}}</view><view>考场与座位：{{row.progress.seat||'待分配，请关注通知'}}</view><view>笔试：{{row.written}}</view><view>面试：{{row.interview}}</view><navigator class="cta" :url="'/pages/recruitexam/document?id='+row.id+'&type=ticket'">准考证下载与打印</navigator></template><view v-else class="hint">准考证尚未开放：须资格有效、完成应缴费用，并在打印时间内。{{row.ticket_banned?'准考证已封禁：'+row.ticket_reason:''}}</view><template v-if="row.score_visible"><view class="title">考试成绩</view><view>笔试：{{row.written_score}} / {{row.policy.written_max}}</view><view>面试：{{row.interview_score}} / {{row.policy.interview_max}}</view><view>综合成绩：{{row.total_score}}</view></template><view v-else class="hint">成绩尚未按场次安排发布</view><view v-if="row.public_code">公示编号：{{row.public_code}}</view><navigator :url="'/pages/recruitexam/bulletins?id='+row.exam_id">查看本场通知与日程 ›</navigator><button v-if="['submitted','correction'].includes(row.progress.stage)" @tap="withdraw">撤回本次报名</button></view><view v-if="row" class="card"><view class="title">复核 / 退费申请</view><view class="hint">成绩复核仅在规定时段开放；提出申请不会自动修改成绩、录用结果或退还费用。</view><picker :range="categories" range-key="label" :value="categoryIndex" @change="categoryIndex=Number($event.detail.value)"><view class="appeal-select">申请类型：{{categories[categoryIndex].label}} ▾</view></picker><textarea v-model="content" maxlength="1500" placeholder="请填写申请事项和理由（5至1500字）" style="width:100%;min-height:110px"/><button class="cta" :disabled="busy" @tap="appeal">提交申请</button><view v-for="item in appeals" :key="item.id" class="appeal-item"><view>{{formatDate(item.created_at)}} · {{item.state==='pending'?'待处理':'已答复'}}</view><view class="notice">{{item.content}}</view><view v-if="item.reply">考务答复：{{item.reply}}</view></view></view></view></template>
<script>
import exam from './exam.js';
export default{mixins:[exam],data(){return{id:0,row:null,tickets:[],ticketsPage:1,ticketsLast:1,ticketsLoading:false,ticketsFailed:false,appeals:[],content:'',categoryIndex:0,busy:false,categories:[{key:'review',label:'资格复核'},{key:'score',label:'成绩复核'},{key:'refund',label:'退费申请'}],steps:[{key:'submitted',label:'报名'},{key:'qualified',label:'初审'},{key:'review',label:'复审'},{key:'interview',label:'面试'},{key:'medical',label:'体检'},{key:'inspection',label:'考察'},{key:'proposed',label:'公示'},{key:'hired',label:'聘用'}]};},onLoad(q){this.id=q.id||0;},onShow(){
  if(this.id)this.load();
  else this.loadTickets(1);
},methods:{
  loadTickets(page){
    if(this.ticketsLoading)return;
    this.ticketsLoading=true;
    this.ticketsFailed=false;
    this.call('mine',{page},data=>{
      this.tickets=page===1?data.data:this.tickets.concat(data.data);
      this.ticketsPage=page;
      this.ticketsLast=data.last_page;
      this.ticketsLoading=false;
    },'get',()=>{
      this.ticketsFailed=true;
      this.ticketsLoading=false;
    });
  },
  load(){this.call('mine',{id:this.id},d=>{this.row=d.data[0]||null;this.call('appeal',{id:this.id},a=>this.appeals=a);});},appeal(){if(this.content.trim().length<5)return;this.busy=true;this.call('appeal',{id:this.id,category:this.categories[this.categoryIndex].key,content:this.content},()=>{this.busy=false;this.content='';this.load();uni.showToast({title:'申请已提交'});},'post',()=>this.busy=false);},withdraw(){uni.showModal({title:'确认撤回报名',content:'撤回后本岗位不自动重新开放报名，请确认本人意愿。',success:r=>{if(r.confirm)this.call('withdraw',{id:this.id},()=>this.load(),'post');}});}}};
</script><style scoped src="./exam.css"></style><style scoped>.ticket-retry{min-height:44px;display:flex;align-items:center;justify-content:center}.workflow-track{display:flex;flex-wrap:wrap;gap:10px;margin:18px 0}.workflow-track text{padding:5px 10px;border-radius:8px;background:#edf1f8;color:#687994;font-size:13px}.workflow-track .current{background:var(--exam-blue,#2058d4);color:#fff}.appeal-select{padding:14px;background:#f0f4fb;border-radius:10px;margin:16px 0}.appeal-item{margin-top:18px;border-top:1px solid #e1e7f0;padding-top:14px}</style>
