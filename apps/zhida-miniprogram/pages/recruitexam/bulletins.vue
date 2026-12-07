<template>
  <view v-if="examAccess" class="exam-page" :class="{'exam-desktop':examDesktop}">
    <exam-header :desktop="examDesktop" :account-name="examAccountName" @logout="examWechatLogout" inset active="bulletins"/>
    <view class="title">招考通知</view>
    <navigator v-if="noticeId" class="links" :url="'/pages/recruitexam/bulletins?id='+id" open-type="redirect">查看本场全部通知 ›</navigator>
    <view v-for="row in rows" :key="row.id" class="card">
      <view class="hint">{{labels[row.category]||'招考通知'}} · {{formatDate(row.publish_at)}}</view>
      <view class="title">{{row.title}}</view>
      <view class="notice">{{row.content}}</view>
      <button v-for="file in row.attachments" :key="file.id" size="mini" @tap="downloadNotice(file)">{{file.name}} · 下载</button>
      <navigator :url="'/pages/recruitexam/detail?id='+row.exam_id">查看所属招考 ›</navigator>
    </view>
    <view v-if="!rows.length" class="card">暂无已发布通知</view>
    <button v-if="page<last" @tap="load(page+1)">加载更多</button>
  </view>
</template>
<script>
import exam from './exam.js';
import bulletinLabels from './bulletin-labels.js';

export default {
  mixins: [exam],
  data() { return {id:0,noticeId:0,rows:[],page:1,last:1,labels:bulletinLabels}; },
  onLoad(query) {
    this.id=query.id||0;
    this.noticeId=query.notice_id||0;
    this.load(1);
  },
  methods: {
    load(page) {
      this.call('bulletins',{id:this.id,notice_id:this.noticeId,page},data=>{
        this.rows=page===1?data.data:this.rows.concat(data.data);
        this.page=page;
        this.last=data.last_page;
      });
    }
  }
};
</script>
<style scoped src="./exam.css"></style>
