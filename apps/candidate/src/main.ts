import { createSSRApp } from "vue";
import App from "./App.vue";

// uni-app 会在对应平台挂载根组件，入口不直接操作浏览器 DOM。
export function createApp() {
  return { app: createSSRApp(App) };
}
