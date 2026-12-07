<template><view v-if="examAccess" class="exam-page" :class="{'exam-desktop':examDesktop}"><exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" inset active="results"/><view class="card" v-for="row in rows" :key="row.public_code"><view class="title">{{row.title}}</view><view>{{row.position}}</view><view>{{row.stage==='proposed'?'拟聘公示':'已聘用'}} · 公示编号：{{row.public_code}}</view></view><view v-if="!rows.length">暂无录用公示</view><button v-if="page<last" @tap="load(page+1)">加载更多</button></view></template>
<script>
import exam from './exam.js';
export default {mixins:[exam],data(){return {rows:[],id:0,page:1,last:1}},onLoad(query){this.id=query.id||0;this.load(1)},methods:{load(page){this.call('results',{id:this.id,page},data=>{this.rows=page===1?data.data:this.rows.concat(data.data);this.page=page;this.last=data.last_page})}}};
</script>
<style scoped src="./exam.css"></style>
