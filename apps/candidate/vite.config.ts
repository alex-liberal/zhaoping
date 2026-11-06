// 由同一个插件选择 H5 或微信编译目标，页面无需维护两份模板。
import { defineConfig } from "vite";
import uni from "@dcloudio/vite-plugin-uni";
export default defineConfig({ plugins: [uni()] });
