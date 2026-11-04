// 当前阶段用虚构岗位验证页面交互。接入真实数据时，由服务端决定哪些岗位可公开展示。
const jobs = [
  { id: 1, title: "设备维护技术员", company: "示例企业 · 云岭装备", district: "麒麟区", salary: "5–7 千元/月", type: "全职", description: "负责生产设备的日常巡检与故障记录。具备基础机械或电气知识，有设备维护经验优先。" },
  { id: 2, title: "仓储运营专员", company: "示例企业 · 珠源物流", district: "沾益区", salary: "4–6 千元/月", type: "全职", description: "办理入库、出库和盘点，核对库存台账。能熟练使用办公软件，能配合仓储班次安排。" },
  { id: 3, title: "客户服务助理", company: "示例企业 · 滇东服务", district: "马龙区", salary: "3–5 千元/月", type: "全职", description: "受理客户咨询，记录并跟进工单。需要清晰的表达和耐心，可接受应届毕业生。" },
  { id: 4, title: "行政文员", company: "示例企业 · 曲城综合服务", district: "麒麟区", salary: "4–5 千元/月", type: "全职", description: "协助整理档案、安排会议和维护办公台账。要求细心，能独立完成日常文档处理。" }
];
const byId = (id) => document.getElementById(id);
const details = byId("details");
const apply = byId("apply");
// 只记岗位编号，不收集简历或个人信息。刷新页面后演示记录自动清空。
const applied = new Set();
let selectedJob;

function showDetails(job) {
  selectedJob = job;
  byId("job-title").textContent = job.title;
  byId("job-company").textContent = [job.company, job.district, job.salary].join(" · ");
  byId("job-description").textContent = job.description;
  updateApplicationStatus();
  details.showModal();
}

function updateApplicationStatus() {
  const alreadyApplied = applied.has(selectedJob.id);
  apply.disabled = alreadyApplied;
  byId("application-status").textContent = alreadyApplied ? "已完成模拟投递，未发送个人资料。" : "";
}

function renderJobs() {
  const keyword = byId("keyword").value.trim().toLowerCase();
  const district = byId("district").value;
  // 关键词与地区同时满足才显示，空筛选条件视为全部。
  const matches = jobs.filter((job) =>
    (!district || job.district === district) &&
    [job.title, job.company].some((text) => text.toLowerCase().includes(keyword))
  );
  byId("count").textContent = `共 ${matches.length} 个岗位`;
  const list = byId("jobs");
  list.replaceChildren();
  if (matches.length === 0) {
    list.textContent = "没有找到匹配岗位，试试更换关键词或重置筛选。";
    return;
  }
  for (const job of matches) {
    const card = document.createElement("article");
    // 使用 textContent 写入岗位字段，后续换成接口数据时也不会把文字当 HTML 执行。
    for (const [tag, content, className] of [
      ["span", `${job.district} · ${job.type}`, "tag"],
      ["h3", job.title, ""],
      ["p", job.company, ""],
      ["strong", job.salary, "salary"]
    ]) {
      const element = document.createElement(tag);
      element.textContent = content;
      element.className = className;
      card.append(element);
    }
    const action = document.createElement("p");
    const button = document.createElement("button");
    button.textContent = "查看详情";
    button.setAttribute("aria-label", `查看详情：${job.title}`);
    button.addEventListener("click", () => showDetails(job));
    action.append(button);
    card.append(action);
    list.append(card);
  }
}

byId("filters").addEventListener("submit", (event) => {
  // 过滤在当前页完成，阻止表单提交触发刷新。
  event.preventDefault();
  renderJobs();
});
// 浏览器先完成表单重置，再读取恢复后的条件。
byId("filters").addEventListener("reset", () => setTimeout(renderJobs, 0));
apply.addEventListener("click", () => {
  applied.add(selectedJob.id);
  updateApplicationStatus();
});
renderJobs();
