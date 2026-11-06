<script setup lang="ts">
import { computed, ref } from "vue";

interface Job {
  id: number;
  title: string;
  company: string;
  district: string;
  salary: string;
  description: string;
}

// 合成岗位用于验证跨端交互，正式列表由后端返回已审核的可公开岗位。
const jobs: Job[] = [
  { id: 1, title: "设备维护技术员", company: "示例企业 · 云岭装备", district: "麒麟区", salary: "5–7 千元/月", description: "负责设备巡检与故障记录。具备基础机械或电气知识。" },
  { id: 2, title: "仓储运营专员", company: "示例企业 · 珠源物流", district: "沾益区", salary: "4–6 千元/月", description: "办理出入库和盘点，核对库存台账。" },
  { id: 3, title: "客户服务助理", company: "示例企业 · 滇东服务", district: "马龙区", salary: "3–5 千元/月", description: "受理客户咨询，记录并跟进工单。" },
  { id: 4, title: "行政文员", company: "示例企业 · 曲城综合服务", district: "麒麟区", salary: "4–5 千元/月", description: "整理档案、安排会议和维护办公台账。" }
];

const districts = ["全部地区", "麒麟区", "沾益区", "马龙区"];
const keyword = ref("");
const district = ref(districts[0]);
const selectedJob = ref<Job>();

// 使用响应式状态计算结果，避免依赖浏览器节点。两个条件同时成立才显示岗位。
const matches = computed(() => {
  const query = keyword.value.trim().toLowerCase();
  return jobs.filter((job) =>
    (district.value === districts[0] || job.district === district.value) &&
    [job.title, job.company].some((value) => value.toLowerCase().includes(query))
  );
});

function resetFilters() {
  keyword.value = "";
  district.value = districts[0];
}
</script>

<template>
  <view class="hero">
    <text class="eyebrow">云南 · 曲靖 / 求职端</text>
    <text class="title">在曲靖，找到下一份工作</text>
    <text class="intro">按岗位、企业或地区寻找机会</text>
  </view>

  <view class="content">
    <!-- 只用 uni-app 跨端组件。筛选项直接切换，移动端无需打开额外弹窗。 -->
    <view class="filters">
      <input v-model="keyword" aria-label="搜索岗位或企业" placeholder="搜索岗位或企业" class="search" />
      <view class="districts">
        <button v-for="item in districts" :key="item" class="chip"
                :class="{ active: district === item }" :aria-pressed="district === item"
                @click="district = item">{{ item }}</button>
      </view>
      <button class="reset" @click="resetFilters">重置筛选</button>
    </view>
    <view class="heading"><text>招聘岗位</text><text class="muted">共 {{ matches.length }} 个岗位</text></view>
    <view v-if="!matches.length" class="card">没有匹配岗位，试试更换关键词或地区。</view>

    <view v-for="job in matches" :key="job.id" class="card">
      <text class="badge">{{ job.district }} · 全职</text>
      <text class="job-title">{{ job.title }}</text>
      <text class="muted">{{ job.company }}</text>
      <view class="heading">
        <text class="salary">{{ job.salary }}</text>
        <button class="action" @click="selectedJob = selectedJob?.id === job.id ? undefined : job">
          {{ selectedJob?.id === job.id ? "收起详情" : "查看详情" }}
        </button>
      </view>
      <view v-if="selectedJob?.id === job.id" class="description">{{ job.description }}</view>
    </view>
    <text class="footer">验证环境 · 岗位与企业均为虚构示例</text>
  </view>
</template>

<style scoped>
/* 内容区限制最大宽度，筛选按钮允许换行，适配窄屏和桌面浏览器。 */
.hero { background: #10443a; color: white; padding: 32px 20px 48px; }
.eyebrow, .title, .intro, .job-title, .footer { display: block; }
.eyebrow { color: #b3e8cc; font-size: 13px; }
.title { margin: 10px 0; font-size: 30px; font-weight: 700; }
.intro { color: #d4eee4; font-size: 15px; }
.content { max-width: 680px; margin: -22px auto 0; padding: 0 14px 26px; }
.filters, .card { padding: 16px; border-radius: 14px; background: white; margin-bottom: 12px; }
.search { background: #f1f6f3; padding: 10px 12px; border-radius: 8px; font-size: 16px; }
.districts { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0; }
.chip, .reset, .action { margin: 0; font-size: 14px; line-height: 2.6; padding: 0 10px; }
.chip, .reset { color: #21574a; background: #e9f3ed; }
.active, .action { color: white; background: #176352; }
.heading { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin: 12px 0; }
.badge { color: #21574a; background: #e9f3ed; border-radius: 5px; padding: 4px 7px; font-size: 12px; }
.job-title { font-size: 20px; font-weight: 700; margin: 9px 0 4px; }
.muted, .footer { color: #526a62; font-size: 14px; }
.salary { color: #984911; font-weight: 700; }
.description { border-top: 1px solid #dce7df; padding-top: 10px; line-height: 1.65; }
</style>
