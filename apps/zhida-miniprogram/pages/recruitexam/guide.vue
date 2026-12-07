<template><view v-if="examAccess" class="exam-page" :class="{'exam-desktop':examDesktop}"><exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" inset active="guide"/><view v-if="record" class="card">
<!-- #ifndef MP-WEIXIN -->
<view class="title">报名须知</view>
<!-- #endif -->
<view>{{record.title}}</view><view class="notice">{{record.instructions||'请仔细阅读招考公告，并确保所填报信息真实、准确、完整。'}}</view><view>报名时间 {{formatDate(record.opens)}} 至 {{formatDate(record.closes)}}</view><navigator v-if="record.can_apply" class="cta" :url="'/pages/recruitexam/apply?id='+record.id">进入报名表</navigator></view></view></template><script>import exam from './exam.js';export default {mixins:[exam],data(){return {record:null}},onLoad(query){this.call('detail',{id:query.id},data=>{this.record=data})}};</script><style scoped src="./exam.css"></style>
