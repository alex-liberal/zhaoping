// 首页图标和内页快捷导航共用一份入口，保证名称和目的页一致。
export const examBarColor = '#1C42CB';

export default [
  {key: 'index', label: '招考首页'},
  {key: 'mine', label: '我的报名'},
  {key: 'ticket', label: '准考证'},
  {key: 'scores', label: '成绩查询'},
  {key: 'results', label: '录用公示'},
  // #ifdef MP-WEIXIN
  {key: 'bulletins', label: '通知与日程'},
  // #endif
  {key: 'account', label: '个人信息'}
];
