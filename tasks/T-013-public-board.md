# T-013 公开招聘数据大屏

控制台流程总览第一格的「数据大屏」入口以独立标签页打开 /zhida-board.html。公众可直接访问，无需管理员登录，不向接口发送 Cookie，不展示后台统计或个人简历。未更改既有接口、数据库和权限。

职位使用公开列表全部地区，标题数字为在招总数，轮播前 30 条。招考仅展示报名中，招聘会仅展示待举办，均显示公开筛选总数并轮播前 12 条。展播企业数为公开知名企业接口返回的数量，最多 50 家。每 12 秒轮播，每分钟更新，单个来源不可用时显示横线，恢复后重新填入。

基线 ee1a0b0，Windows / Edge，PW_MODULE 指向 Playwright。在项目根目录运行 node services/fastadmin/tests/zhida-board.cjs。合成列表测试通过，包括关闭来源页、无凭据、轮播、故障和恢复、1920/1366/927/390 宽度。加 --live 验证正式公开页。测试入口取自模板，在隔离页模拟，不含后台登录操作。发布范围为控制台模板、大屏 HTML 和 JS，回退时恢复旧模板并撤下两个静态文件。

脚本检查、插件 GET / POST 权限回归、正式发布检查通过。线上两个静态文件与发布包一致，--live 在关闭模拟入口后匿名加载、刷新及四路公开请求通过。未实测已登录控制台内的鼠标点击。

### 入口移到第一格（基线 3d06bb6）

替换受理图标，移除独立按钮，保留后六项和大屏 URL。只改控制台模板和样式，无迁移和权限变化。Windows Edge 使用本地 PHP 合成数据渲染模板，检查 770、1024、390 像素宽度的排列与图标点击。node services/fastadmin/tests/zhida-board.cjs 验证单入口、首格文字、新窗口、关闭后台后继续轮播和故障恢复，均通过。完整应用的 GET / POST 插件检查及运维手册四项后台权限脚本均通过。回退时同步恢复模板与样式。

发布备份 release.ff4lo3th。正式 CSS 与本地哈希一致。--live 使用本地模板首格打开正式大屏，匿名访问、关闭来源页和重载通过，未实测正式后台登录后的点击。

### 移除大屏页脚（基线 e7179bc）

删除底部更新时间和公开信息说明，收回对应网格行。右上角时钟、各栏失败提示、每分钟刷新和轮播保留。Windows Edge 运行 node services/fastadmin/tests/zhida-board.cjs，验证无页脚、末行知名企业、时钟、四档宽度、匿名加载和断网恢复。仅发布 HTML 和 JS，回退时一起恢复。

正式发布备份 release.50uxh70y，两个线上文件哈希一致，--live 无页脚、时钟及匿名重载检查通过。

### 招聘大屏视觉预览（基线 937288a）

对应 REQ-OPS-001、REQ-JOB-004、REQ-FAIR-001。预览路径 /zhida-board-preview.html 独立于 /zhida-board.html 和管理后台入口。只供评审展示效果，标题区常驻模拟数据标记，日期、岗位、数量、薪资、企业名称和活动均为演示，不能据此投递或报名。预览不请求任何业务接口，不使用管理会话，不写数据库。确认版式后，新增统计项还需明确定义和公开范围。没有真实来源时不得在正式页回退到样本。

操作方式为点击地图轮廓或地名、左右箭头选择区县，点击指标切换热度。趋势支持 7 天和 30 天，悬停或用左右键查看数值。动效采用双层 Canvas，静态轮廓按尺寸或指标重绘，光效层限制帧率，隐藏页面时停止绘制。区县约 7.5 秒切换，手动切换后停留约 18 秒。可暂停与全屏，遵循系统减弱动画偏好。区域中心、连线、点阵和高度仅为视觉示意，不能用于地理测量或真实人员流动分析。

参考 [GitHub 三维数据大屏](https://github.com/knight-L/sc-datav)、[X 数据地形](https://blog.x.com/en/company/the-topography-of-tweets)、[Observable 流向图](https://observablehq.com/%40neocarto/flow-map) 和 [掘金大屏专题](https://juejin.cn/collection/7028526965518761991) 的图层、视觉密度及轮播方式，交互与绘图代码独立实现。

区县外形来自 [DataV.GeoAtlas 曲靖轮廓](https://geo.datav.aliyun.com/areas_v3/bound/530300_full.json)，原文件 SHA256 为 BD37926AA632521F63B733FDF572E5988633444B7FC493CF4DD27DFC7BBFE470。只保留行政区名和轮廓坐标，投影用于区域示意。数字字形来自 [Chakra Petch 600 Latin](https://cdn.jsdelivr.net/npm/@fontsource/chakra-petch@5.2.6/files/chakra-petch-latin-600-normal.woff2)，[SIL OFL 1.1](https://github.com/google/fonts/blob/main/ofl/chakrapetch/OFL.txt) 许可随字体一并提供。

验证环境 Windows、Edge、Node 24。指定 PW_MODULE 为 Playwright 路径，运行 node services/fastadmin/tests/board-preview.cjs，验证六档尺寸、地图选择、趋势和指标切换、暂停恢复、全屏、减弱动画和无业务请求。加 --live 可核对独立预览页。发布仅添加预览模板、样式、两个脚本、字体及许可，撤下同批预览资源即可回退。正式大屏不引用这些文件。

预览发布备份 release.7kpl4pxw。六个静态文件哈希一致，线上与本地六档尺寸测试通过。另以 1366 × 768 连续观察 24 秒，区县、岗位、公告、招聘会轮换通过。离线单文件在断网环境打开并切换区县通过。既有正式大屏、数据库和后台入口均未改动。

预览页主标题按指定原文更新为「职达数据数据中心」，浏览器标签保留模拟数据说明。仅发布预览 HTML，原正式大屏不变。
本地六档尺寸、权限回归和离线标题检查通过。发布备份 release.m9x5pc1o，线上标题及文件哈希已核对。
