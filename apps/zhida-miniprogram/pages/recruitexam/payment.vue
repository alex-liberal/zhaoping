<template><view v-if="examAccess" class="exam-page" :class="{'exam-desktop':examDesktop}"><exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" inset active="payment"/><view v-if="row" class="card">
<!-- #ifndef MP-WEIXIN -->
<view class="title">报名缴费</view>
<!-- #endif -->
<view>{{row.title}} · {{row.position}}</view><view>报名编号：{{row.id}}</view><view>报名费用：{{row.progress.fee_cents/100}} 元</view><view v-if="row.fee_paid">本报名无需缴费或已完成缴费</view><template v-else><view v-if="row.policy.pay_closes" class="hint">缴费截止：{{formatDate(row.policy.pay_closes)}}</view><view class="hint">请确认报名信息后付款，金额由服务端确定。支付窗口返回成功后仍须以微信回调或主动查单为准，不要重复支付。</view><button class="cta" :loading="busy" :disabled="busy" @tap="pay">确认并使用微信支付</button><image v-if="qr" :src="qr" mode="widthFix" style="width:260px;max-width:100%"/><view v-if="qr">请使用微信扫一扫，完成后点击下方查询。</view><button :disabled="busy" @tap="refresh">我已支付 / 刷新支付状态</button><view v-if="status" class="hint">订单状态：{{status}}</view></template><navigator :url="'/pages/recruitexam/ticket?id='+id">返回报名详情与退费申请</navigator></view></view></template>
<script>
import exam from './exam.js';
export default{mixins:[exam],data(){return{id:0,row:null,busy:false,qr:'',status:''};},onLoad(q){this.id=q.id||0;this.load();},methods:{load(){this.call('mine',{id:this.id},d=>this.row=d.data[0]||null);},refresh(){this.busy=true;this.call('payment',{id:this.id},d=>{this.status={pending:'待支付',paid:'支付成功',refunding:'退款处理中',refunded:'退款成功'}[d.state]||d.state;this.busy=false;this.load();},'get',()=>this.busy=false);},pay(){let channel='mini';
// #ifdef H5
channel=/MicroMessenger/i.test(navigator.userAgent)?'mp':'native';
// #endif
// #ifdef MP-WEIXIN
this.busy=true;uni.login({provider:'weixin',success:r=>this.startPayment(channel,r.code),fail:()=>{this.busy=false;uni.showToast({title:'微信登录票据获取失败',icon:'none'});}});return;
// #endif
this.startPayment(channel,'');},startPayment(channel,loginCode){this.busy=true;this.call('pay',{id:this.id,channel,login_code:loginCode},d=>{this.busy=false;if(d.mode==='native'){this.qr=d.qr;return;}
// #ifdef H5
const invoke=()=>window.WeixinJSBridge.invoke('getBrandWCPayRequest',d.parameters,()=>this.refresh());if(window.WeixinJSBridge)invoke();else document.addEventListener('WeixinJSBridgeReady',invoke,{once:true});
// #endif
// #ifdef MP-WEIXIN
uni.requestPayment({...d.parameters,success:()=>this.refresh(),fail:()=>uni.showToast({title:'支付未完成，可稍后查询状态',icon:'none'})});
// #endif
},'post',()=>this.busy=false);}}};
</script><style scoped src="./exam.css"></style>
