<template><view v-if="examAccess" class="exam-page" :class="{'exam-desktop':examDesktop}"><exam-header :desktop="examDesktop" :account-name="examAccountName" :inert="rulesOpen ? '' : null" @logout="examWechatLogout" inset active="detail"/><view v-if="record" class="card" :inert="rulesOpen ? '' : null"><view class="title">{{record.title}}</view><image v-if="record.cover_url" :src="record.cover_url" mode="widthFix" style="width:100%"/><video v-if="record.video_url" :src="record.video_url" controls style="width:100%"/><view>岗位：{{positionNames}}</view><view>报名时间：{{formatDate(record.opens)}} 至 {{formatDate(record.closes)}}</view><view v-if="record.notice_blocks && record.notice_blocks.length" class="notice">
    <view v-for="(block, index) in record.notice_blocks" :key="index">
        <!-- #ifdef H5 -->
        <view v-if="block.kind === 'html'" class="notice-markup" v-html="block.html"></view>
        <!-- #endif -->
        <!-- #ifndef H5 -->
        <rich-text v-if="block.kind === 'html'" :nodes="block.html"/>
        <!-- #endif -->
        <image v-else-if="block.kind === 'image'" :src="block.url" mode="widthFix" class="notice-media"/>
        <video v-else-if="block.kind === 'video'" :src="block.url" class="notice-media" controls/>
    </view>
</view>
<view v-else class="notice">{{record.notice}}</view>
<view v-if="record.attachments && record.attachments.length" class="notice-attachments">
    <view class="title">公告附件</view>
    <button v-for="file in record.attachments" :key="file.url" size="mini" @tap="downloadNotice(file)">{{file.name}} · 下载</button>
</view><view v-if="record.policy" class="policy-summary"><view v-if="record.policy.organization">招考单位：{{record.policy.organization}}</view><view>招聘名额：{{record.policy.quota}} 人</view><view>报名费用：{{record.policy.fee_cents>0?record.policy.fee_cents/100+' 元':'免费'}}</view><view v-if="record.policy.contact">咨询：{{record.policy.contact}}</view><view v-if="record.policy.supervision">监督：{{record.policy.supervision}}</view><view v-if="record.policy.materials" class="notice">材料要求：{{record.policy.materials}}</view><view v-if="record.policy.schedule" class="notice">日程安排：{{record.policy.schedule}}</view><view v-if="record.policy.cancelled">该场次已取消，请关注退费及改报通知。</view></view><navigator :url="'/pages/recruitexam/bulletins?id='+record.id">查看本场招考通知 ›</navigator>
    <button ref="applyEntry" class="cta detail-apply" :disabled="checkingApplication" @tap="checkApplication(false)">立即报名</button>
    <view v-if="!record.can_apply">当前不在报名时段</view>
    <navigator :url="'/pages/recruitexam/results?id='+record.id">查看录用公示</navigator>
</view>
<view v-if="rulesOpen" class="apply-rules-overlay" @tap.self="closeRules()" @keydown.esc="closeRules()">
    <view ref="rulesPanel" class="apply-rules-dialog" role="dialog" aria-modal="true" aria-labelledby="apply-rules-title" tabindex="-1">
        <view class="apply-rules-heading">
            <view id="apply-rules-title" class="title">报名须知</view>
            <button class="apply-rules-close" aria-label="关闭报名须知" @tap="closeRules()">×</button>
        </view>
        <view class="apply-rules-copy">
            <view class="apply-rules-exam">{{record.title}}</view>
            <view>{{record.instructions || '请仔细阅读招考公告，并确保所填报信息真实、准确、完整。'}}</view>
        </view>
        <view class="apply-rules-footer">
            <checkbox-group @change="rulesAccepted = $event.detail.value.includes('accepted')">
                <label class="apply-rules-consent">
                    <checkbox value="accepted" :checked="rulesAccepted" :disabled="checkingApplication"
                        :color="examPrimaryColor || '#2058d4'" role="checkbox" tabindex="0" :aria-checked="String(rulesAccepted)"
                        aria-label="我已阅读报名须知并遵守报名规则" @keydown.space.prevent="toggleRulesWithKeyboard"/>
                    <text>我已阅读报名须知并遵守报名规则</text>
                </label>
            </checkbox-group>
            <button class="apply-rules-confirm" :disabled="!rulesAccepted || checkingApplication"
                @tap="checkApplication(true)">立即报名</button>
        </view>
    </view>
</view>
</view></template>
<script>
import exam from './exam.js';
export default {
    mixins: [exam],
    data() { return {record: null, rulesOpen: false, rulesAccepted: false, checkingApplication: false}; },
    computed: {
        positionNames() {
            if (!this.record) return '';
            return this.record.positions ? this.record.positions.map(position => position.name).join('、') : this.record.position;
        },
    },
    onLoad(query) {
        this.call('detail', {id: query.id}, data => {
            this.record = data;
            // 列表的报名入口沿用详情页原有的资格检查与报名须知。
            if (query.apply === '1') this.checkApplication(false);
        });
    },
    methods: {
        // 草稿入口同时返回当前考生的提交记录和受理状态，避免误把草稿当成已报名。
        checkApplication(confirmed) {
            if (this.checkingApplication || (confirmed && (!this.rulesOpen || !this.rulesAccepted))) return;
            const id = this.record.id;
            this.checkingApplication = true;
            this.call('draft', {id}, status => {
                if (confirmed && !this.rulesOpen) {
                    this.checkingApplication = false;
                    return;
                }
                if (status.application) {
                    if (this.rulesOpen) this.closeRules();
                    uni.showToast({title: '您已经报名成功，请勿重复报名！', icon: 'none', duration: 1500});
                } else if (!status.can_edit) {
                    if (this.rulesOpen) this.closeRules();
                    uni.showToast({title: '当前不受理报名，请查看公告', icon: 'none'});
                } else if (confirmed) {
                    uni.navigateTo({
                        url: '/pages/recruitexam/apply?id=' + id,
                        success: () => this.closeRules(false),
                        fail: () => uni.showToast({title: '报名页未打开，请重试', icon: 'none'}),
                        complete: () => { this.checkingApplication = false; }
                    });
                    return;
                } else {
                    this.rulesAccepted = false;
                    this.rulesOpen = true;
                    // #ifdef H5
                    this.$nextTick(() => {
                        const panel = this.$refs.rulesPanel;
                        if (panel) (panel.$el || panel).focus({preventScroll: true});
                    });
                    // #endif
                }
                this.checkingApplication = false;
            }, 'get', () => { this.checkingApplication = false; });
        },
        closeRules(restoreFocus = true) {
            this.rulesOpen = false;
            this.rulesAccepted = false;
            // #ifdef H5
            if (restoreFocus) this.$nextTick(() => {
                const button = this.$refs.applyEntry;
                if (button) (button.$el || button).focus({preventScroll: true});
            });
            // #endif
        },
        toggleRulesWithKeyboard() {
            if (!this.checkingApplication) this.rulesAccepted = !this.rulesAccepted;
        },
    },
};
</script>
<style scoped src="./exam.css"></style>
<style scoped>
.notice-markup {max-width:100%;overflow-x:auto;white-space:normal}
.notice-media {display:block;width:100%;margin:12px 0}
.notice-attachments {padding:12px;margin:12px 0;background:#f1f6fe;border-radius:10px}
.notice-attachments button {display:block;max-width:100%;margin:6px 0;text-align:left;white-space:normal;overflow-wrap:anywhere}
.exam-page .card .detail-apply {
    width:100%; max-width:420px; margin:24px auto; min-height:44px; padding:10px 16px;
    border-radius:12px; font-size:15px; line-height:1.5;
}
.apply-rules-overlay {
    position:fixed; inset:0; z-index:30; display:flex; align-items:center; justify-content:center;
    padding:16px; box-sizing:border-box; background:rgba(var(--exam-blue-rgb,14,31,54),.56);
}
.apply-rules-dialog {
    display:flex; flex-direction:column; width:100%; max-width:600px; max-height:calc(100vh - 32px);
    border-radius:16px; background:#fff; box-shadow:0 16px 50px rgba(var(--exam-blue-rgb,14,31,54),.22);
    overflow:hidden; outline:0;
}
.apply-rules-heading,.apply-rules-footer {
    flex:none; display:flex; align-items:center; justify-content:space-between; gap:12px; padding:14px 20px;
}
.apply-rules-heading {border-bottom:1px solid #e2e9f3}
.apply-rules-heading .title {font-size:20px}
.apply-rules-close {
    width:36px; height:36px; margin:0; padding:0; line-height:36px; font-size:24px;
    border-radius:8px; background:#edf2f8; color:var(--exam-blue,#344965);
}
.apply-rules-copy {
    min-height:0; overflow:auto; overscroll-behavior:contain;
    padding:18px 20px; color:var(--exam-blue,#243f61); font-size:15px; line-height:1.7;
    white-space:pre-wrap; overflow-wrap:anywhere;
}
.apply-rules-exam {margin-bottom:8px; font-weight:700}
.apply-rules-footer {border-top:1px solid #e2e9f3; font-size:14px; line-height:1.5}
.apply-rules-footer checkbox-group {min-width:0}
.apply-rules-consent {display:flex; align-items:center; gap:6px; cursor:pointer}
.apply-rules-consent checkbox {flex:none}
.apply-rules-consent checkbox:focus {outline:none}
.apply-rules-consent checkbox:focus-visible {outline:2px solid var(--exam-blue,#2058d4); outline-offset:2px; border-radius:4px}
.apply-rules-confirm {
    flex:none; margin:0; min-height:40px; padding:0 16px;
    font-size:14px; line-height:40px; border-radius:8px; background:var(--exam-blue,#2058d4); color:#fff;
}
.apply-rules-confirm[disabled] {background:#e4e9ef; color:#58687e; cursor:not-allowed}
.detail-apply::after,.apply-rules-confirm::after,.apply-rules-close::after {border:0}
</style>
