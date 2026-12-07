// 小程序首页图标、内页顶栏标题和网页导航共用同一组入口名称。
export const examBarColor = '#1C42CB';

export default [
  {key: 'index', label: '招考公告'},
  {key: 'mine', label: '我的报名'},
  {key: 'ticket', label: '准考证'},
  {key: 'scores', label: '成绩查询'},
  {key: 'results', label: '录用公示'},
  // #ifdef MP-WEIXIN
  {key: 'bulletins', label: '通知与日程'},
  // #endif
  {key: 'account', label: '个人信息'},
  // #ifdef MP-WEIXIN
  {key: 'feedback', label: '意见反馈'},
  // #endif
];
