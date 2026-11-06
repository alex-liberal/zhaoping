# 求职端双端验证

从仓库根目录运行以下命令。当前使用 Node.js 24.22.1 和 pnpm 11.25.0，依赖由锁文件固定。

```powershell
cd apps/candidate
pnpm install --frozen-lockfile
pnpm run dev:h5 --host 127.0.0.1
```

在浏览器打开终端显示的本机地址，通常是 http://127.0.0.1:5173/。按 Ctrl+C 停止服务。页面使用 4 条合成岗位。

选麒麟区应剩 2 条，输入设备应剩 1 条。展开再收起详情，输入不匹配应显示空结果，重置后恢复 4 条。

## 自动验证移动 Web

```powershell
pnpm run build:h5
$env:PW_MODULE="$env:USERPROFILE/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright"
node check-h5.cjs
```

第二条选择本机 Codex 配套的 Playwright。测试在临时本机端口提供构建产物，调用已安装的 Edge，以 320 和 390 像素宽度复验交互并检查横向溢出及页面异常。其他环境可把该变量指向其 Playwright 模块。
