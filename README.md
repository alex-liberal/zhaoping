# 曲靖招聘平台开发准备包

先打开 [开工与10天计划](docs/START.md)，发起甲方确认，再用 [需求追踪](docs/TRACEABILITY.md) 开需求冻结会。把本包解压到获准的私有仓库根目录，从该目录打开 Codex。根目录的 [AGENTS.md](AGENTS.md) 作为持续项目指令。

首个任务可直接复制 [T-000](tasks/T-000.md)。范围和外部依赖未决时可做工程底座与合成数据验证。业务开发按冻结需求开始，生产开放按 [发布门禁](docs/QUALITY.md) 决定。原需求表在甲方批准的文件库保留原件及版本，仓库只纳入获准的脱敏材料。

- [开发流程](docs/WORKFLOW.md)
- [架构决策](docs/ADR.md)
- [安全与数据](docs/SECURITY.md)
- [测试、验收与放行](docs/QUALITY.md)
- [部署、回滚和接管](docs/OPERATIONS.md)
- [任务及签字模板](docs/TEMPLATES.md)

当前状态为准备稿。未实现应用、CI 或环境，文档中的检查项均待执行。

## 第一次运行自动检查

在项目目录打开 PowerShell，运行：

```powershell
pwsh -NoProfile -File ./scripts/check.ps1
git status --short
```

第一条命令检查项目文档里的相对文件链接，以及当前 Git 差异的格式。第二条列出改动。绿色检查结果代表脚本覆盖的检查通过。后续把同类命令接入服务器端的持续集成，提交代码时自动复跑。

## 构建和运行后端

在项目根目录使用 Java 17、Maven 3.9 和 PowerShell。首次构建需下载依赖。

```powershell
mvn -B -ntp -f services/backend/pom.xml verify
java -jar services/backend/target/recruitment-backend-0.1.0-SNAPSHOT.jar --server.address=127.0.0.1 --server.port=8080
```

第一条运行自动测试并打包。第二条在本机启动服务。在另一个 PowerShell 窗口运行 `Invoke-RestMethod http://127.0.0.1:8080/actuator/health`，预期显示状态 UP。回到启动窗口按 Ctrl+C 停止服务。这个健康状态仅验证当前服务的运行状态。

## 演示与后端

用浏览器打开 [岗位大厅样例](demos/job-hall/index.html)。演示文件在后端构建目录之外，部署包只包含后端运行所需的资源。修改目录结构后，用 mvn clean verify 清除上次构建留下的资源并复验。
