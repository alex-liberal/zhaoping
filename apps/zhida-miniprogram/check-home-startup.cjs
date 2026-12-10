// 启动编译产物，验证页面挂载不会覆盖应用，并检查首页实际请求及导航渲染。
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {createRequire} = require('node:module');
const path = require('node:path');

const load = createRequire(path.resolve(process.argv[2], 'app.js'));
const cache = new Map();
const requests = [];
const storageRemovals = [];
const loadingErrors = [];
let windowReads = 0;
let systemReads = 0;
const originalConsoleError = console.error;
console.error = (...args) => loadingErrors.push(args.join(' '));

let app;
let page;
let appRegistrations = 0;
global.getApp = () => app;
global.getCurrentPages = () => [];
global.App = definition => {
    appRegistrations++;
    app = definition;
};
global.Page = global.Component = definition => { page = definition; };

const navigation = [{name:'地图找工作',url:'/pages/user/map',type:1,jump_type:1}];
const responses = new Map([
    ['xilujob.common/navigation', navigation],
    ['xilujob.banner/banners/group/index', [
        {id:1, image:'/uploads/20261202/d5b7bc64b0f4dda5e8b2656a425b3e67.png'},
        {id:2, image:'https://fixture.invalid/new-banner.png'},
    ]],
    ['xilujob.company/lists', {data:[{id:1, enterpriseinfo:{full_name:'合成企业', introduction:'企业详情'}}]}],
    ['xilujob.news/announcement', {data:[{title:'测试招聘公告', content:'公告正文'}]}],
    ['xilujob.job/recommend_jobs', {jobs:[{id:1, description:'职位正文', red_packet_instruction:'补贴规则',
        enterpriseinfo:{logo:'/logo.png',company_name:'合成企业',introduction:'企业详情'},
        benefits:[{name:'餐补',sort:1}], locations:[{city:{name:'甲市'},district:{name:'乙区'},distance:'1 km'}]},
        {id:2, locations:[], city:{name:'丙市'}, district:{name:'丁区'}}]}],
]);
global.wx = {
    canIUse: api => ['nextTick','getWindowInfo','getDeviceInfo','getAppBaseInfo'].includes(api),
    nextTick: callback => setTimeout(callback,0),
    getSystemInfoSync() { systemReads++; return {platform:'devtools', screenWidth:375, windowWidth:375, statusBarHeight:44, SDKVersion:'3.18.1'}; },
    getDeviceInfo: () => ({platform:'devtools'}),
    getAppBaseInfo: () => ({SDKVersion:'3.18.1'}),
    getWindowInfo() { windowReads++; return {statusBarHeight:44, screenWidth:375, windowWidth:375, windowHeight:760}; },
    getImageInfo({success}) { success({width:900, height:450}); },
    getAppAuthorizeSetting: () => ({}),
    getSystemSetting: () => ({}),
    getAccountInfoSync: () => ({miniProgram:{appId:'fixture'}}),
    getMenuButtonBoundingClientRect: () => ({top:45,height:32}),
    getStorageSync: key => cache.get(key) ?? '',
    removeStorageSync(key) { storageRemovals.push(key); cache.delete(key); },
    setStorageSync: (key,value) => cache.set(key,value),
    setStorage: options => {cache.set(options.key,options.data); options.success?.({});},
    setNavigationBarColor() {},
    stopPullDownRefresh() {},
    showToast() {},
    request(options) {
        const endpoint = new URL(options.url).pathname.replace(/^\/api\//,'');
        requests.push(endpoint);
        if (responses.has(endpoint)) {
            const response = {data:{code:1,data:responses.get(endpoint)}};
            options.success(response);
            options.complete?.(response);
        }
        return {abort() {}};
    }
};

async function verify() {
    load('./app.js');
    assert.equal(appRegistrations,1);
    app.onLaunch({});
    load('./pages/public/index.js');
    assert.ok(page?.lifetimes?.attached);
    const context = {
        route:'pages/public/index', properties:{}, data:{},
        setData(data){ Object.assign(this.data,data); },
        selectAllComponents(){ return []; },
        triggerEvent(){},
    };
    Object.assign(context,page.methods);
    page.lifetimes.attached.call(context);
    assert.equal(appRegistrations,1,'页面挂载时应继续使用已注册的应用实例');
    context.onLoad({});
    await new Promise(resolve => setTimeout(resolve,60));
    assert.deepEqual(loadingErrors,[]);
    // 微信端编译器会自动同步 computed。方法仍可调用，工具对象不得进入首屏数据。
    for (const key of ['$u','bem','barHeight','statusBarHeight']) {
        assert.equal(Object.hasOwn(context.data,key),false,key);
    }
    assert.equal(typeof context.$vm.bem,'function');
    assert.ok(context.$vm.$u.http);
    assert.equal(context.$vm.$u.getRect, context.$vm.$uGetRect);
    assert.notEqual(context.$vm.$u, app.$vm.$u, '每个实例应独立保存测量组件的方法');
    assert.deepEqual(storageRemovals,[],'未命中缓存时不能反复调用同步删除');
    const core = context.$vm.$core;
    const fixtureKey = 'audit-check' + app.globalData.appid;
    cache.set(fixtureKey,{expire:0,value:'保留'});
    assert.equal(core.getCache('audit-check'),'保留');
    cache.set(fixtureKey,{expire:1,value:'已过期'});
    assert.equal(core.getCache('audit-check','默认值'),'默认值');
    assert.deepEqual(storageRemovals,[fixtureKey]);
    assert.equal(context.$vm.currentCity.name,'曲靖市');
    for (const endpoint of responses.keys()) assert.ok(requests.includes(endpoint), endpoint);
    assert.equal(context.$vm.companies.length,1);
    assert.equal(context.$vm.jobs.length,2);
    const [nearby, legacy] = context.$vm.jobs;
    assert.equal(nearby.red_packet_instruction,'补贴规则');
    assert.deepEqual(nearby.benefits.map(item => item.name),['餐补']);
    assert.deepEqual([nearby.city.name, nearby.district.name, nearby.distance, legacy.city.name],['甲市','乙区','1 km','丙市']);
    assert.equal(nearby.description,undefined);
    assert.equal(nearby.enterpriseinfo.introduction,undefined);
    assert.equal(context.$vm.companies[0].enterpriseinfo.full_name,'合成企业');
    assert.equal(context.$vm.companies[0].enterpriseinfo.introduction,undefined);
    assert.equal(context.$vm.newsBanners[0].content,undefined);
    assert.equal(context.$vm.newsBanners[0].title,'测试招聘公告');
    assert.equal(context.$vm.navigation[0].name,'招考报名');
    assert.equal(context.$vm.navigation[0].url,'/pages/recruitexam/index');
    // 每个招考路由都必须关闭原生白色顶栏，否则单独进入内页会多出一排空白。
    const readAsset = name => fs.readFileSync(path.resolve(process.argv[2],name),'utf8');
    const appConfig = JSON.parse(readAsset('app.json'));
    // 点击图标或文字都应由完整的微信导航区域响应，避免禁用输入框或遗漏箭头。
    const home = readAsset('pages/public/index.wxml');
    const links = home.match(/<navigator\b[^>]*>[\s\S]*?<\/navigator>/g) || [];
    for (const [route, contents] of [
        ['pages/public/locate', ['address_nav', 'arrow_down.png']],
        ['pages/public/search_result', ['请输入职位或公司', 'icon_search.png']],
    ]) {
        const link = links.find(tag => tag.includes('url="/' + route + '"'));
        assert.ok(link && contents.every(part => link.includes(part)), route);
        assert.ok(appConfig.pages.includes(route));
    }
    const [optimized, custom] = context.$vm.banners;
    assert.equal(optimized.displayImage, '/static/public/home-cover.jpg');
    assert.ok(home.includes('src="/static/public/home-cover.jpg"'));
    assert.ok(fs.statSync(path.resolve(process.argv[2], 'static/public/home-cover.jpg')).size < 40000);
    assert.equal(JSON.parse(readAsset('pages/public/index.json')).initialRenderingCache, 'static');
    assert.equal(custom.displayImage, custom.image);
    context.$vm.restoreBanner(optimized);
    assert.equal(optimized.displayImage, context.$vm.cdnurl(optimized.image));
    // 只切换职位分类，其他首屏资源不应重复请求。
    const before = requests.length;
    context.$vm.bindTabChange(1);
    context.$vm.bindTabChange(1);
    context.$vm.bindTabChange(0);
    assert.deepEqual(requests.slice(before), ['xilujob.job/lists', 'xilujob.job/recommend_jobs']);
    // 推荐职位只在触底后追加。失败重试同一页，切换标签后丢弃迟到的数据。
    const jobCalls = [];
    const originalGet = core.get;
    core.get = options => jobCalls.push(options);
    const homePage = context.$vm;
    const fixtures = Array.from({length:19}, (_,i) => ({id:i+1, job_name:'合成岗位'}));
    const completeJobPage = call => {
        const {page, pagesize} = call.data;
        assert.equal(pagesize,8);
        call.success({data:{jobs:fixtures.slice((page-1)*pagesize,page*pagesize),total:19}});
    };
    homePage.refreshJobs();
    completeJobPage(jobCalls[0]);
    assert.equal(homePage.jobs.length,8);
    assert.equal(jobCalls.length,1);
    context.onReachBottom();
    context.onReachBottom();
    assert.equal(jobCalls.length,2);
    jobCalls[1].fail();
    context.onReachBottom();
    assert.equal(jobCalls[2].data.page,2);
    completeJobPage(jobCalls[2]);
    context.onReachBottom();
    completeJobPage(jobCalls[3]);
    context.onReachBottom();
    assert.equal(jobCalls.length,4);
    assert.deepEqual(homePage.jobs.map(job => job.id),fixtures.map(job => job.id));
    homePage.bindTabChange(1);
    homePage.bindTabChange(0);
    jobCalls[4].success({data:{data:[{id:999}],total:1}});
    assert.equal(homePage.jobs.length,0);
    completeJobPage(jobCalls[5]);
    assert.equal(homePage.jobs.length,8);
    core.get = originalGet;
    // 挂载独立顶栏，回归高度、屏宽和占位共用一次同步测量。改变配置不应再次读取设备信息。
    load('./uni_modules/hx-navbar/components/hx-navbar/hx-navbar.js');
    const navbarDefinition = page;
    const navbar = {...context, data:{}, properties:{config:{height:48}}};
    Object.assign(navbar, navbarDefinition.methods);
    const beforeWindow = windowReads;
    const beforeSystem = systemReads;
    navbarDefinition.lifetimes.attached.call(navbar);
    assert.equal(navbar.$vm.statusBarHeight,44);
    assert.equal(navbar.$vm.screenWidth,375);
    assert.equal(navbar.$vm.navbarHeight,'92px');
    navbar.$vm.conf.height = 50;
    assert.equal(navbar.$vm.navbarHeight,'94px');
    assert.equal(windowReads - beforeWindow,1);
    assert.equal(systemReads - beforeSystem,0);
    const exam = appConfig.subPackages.find(pack => pack.root === 'pages/recruitexam');
    for (const page of exam.pages) {
        const config = JSON.parse(readAsset(exam.root+'/'+page+'.json'));
        assert.equal(config.navigationStyle,'custom',page);
        // 微信初次加载、滚动顶栏和页面内容均使用参考图主色，避免内页切换时闪回旧色。
        assert.equal(config.navigationBarBackgroundColor.toUpperCase(),'#1C42CB',page);
        assert.match(readAsset(exam.root+'/'+page+'.wxss'),/--exam-blue-rgb:\s*28,\s*66,\s*203\b/,page);
        assert.ok(readAsset(exam.root+'/'+page+'.wxml').includes('<exam-header'),page);
    }
    const header = readAsset('components/exam-header/exam-header.wxml');
    assert.ok(header.includes('<hx-navbar') && header.includes('<footer'));
    // 顶栏只保留页名、返回和公共底栏。首页图标仍逐级入栈，内页正文不再重复页名。
    assert.ok(header.includes('mini-title'));
    assert.doesNotMatch(header, /mini-links|<navigator\b/);
    const homeMenu = readAsset(exam.root+'/index.wxml').match(/<navigator\b[^>]*url="[^"]*item\.key[^"]*"[^>]*>/);
    assert.ok(homeMenu, '缺少招考首页图标入口');
    assert.match(homeMenu[0], /open-type="navigate"/, '招考首页图标应逐级打开');
    const duplicateTitles = {mine:'我的报名', ticket:'我的准考证', scores:'我的考试成绩',
        account:'个人信息', guide:'报名须知', payment:'报名缴费', form:'招考报名表'};
    for (const [route, title] of Object.entries(duplicateTitles)) {
        assert.ok(!readAsset(exam.root+'/'+route+'.wxml').includes('>'+title+'</view>'),route);
    }
    assert.ok(readAsset(exam.root+'/document.wxml').includes('print-title'),'打印件需要自己的标题');
    assert.equal(appConfig.usingComponents.footer,'/components/footer/footer');
    for (const page of ['index','mine','ticket','scores','results','bulletins','account']) {
        assert.ok(exam.pages.includes(page) && fs.existsSync(path.resolve(process.argv[2],exam.root,'static','menu-'+page+'.png')),page);
    }
    assert.ok(fs.existsSync(path.resolve(process.argv[2],exam.root,'static','exam-hall.jpg')));
    // 快速切换筛选时后发请求可以先返回。列表应保留新结果、保留报名动作，
    // 并在截止时更新状态，原始响应和请求标记都只能留在逻辑层。
    load('./pages/recruitexam/index.js');
    const definition = page;
    const examContext = {...context, route:'pages/recruitexam/index', data:{}};
    Object.assign(examContext, definition.methods);
    definition.lifetimes.attached.call(examContext);
    const portal = examContext.$vm;
    // 预先加载后台配置，展示图片或封面，视频只在点击后挂载。
    const originalBannerGet = portal.$core.get;
    portal.$core.get = ({url, success}) => {
        assert.equal(url,'xilujob.banner/banners/group/exam_index');
        success({data:[
            {id:11,image:'/uploads/fixture/banner.png'},
            {id:12,image:'/uploads/fixture/banner.mp4',video_cover:'/uploads/fixture/poster.png'},
        ]});
    };
    portal.fetchManagedBanners();
    assert.equal(portal.managedBanners.length,2);
    assert.equal(portal.managedBanners[0].video,false);
    assert.equal(portal.managedBanners[1].video,true);
    assert.equal(portal.bannerVideoId,0);
    assert.match(portal.managedBanners[1].cover,/\/poster\.png$/);
    portal.openManagedBanner(portal.managedBanners[1]);
    assert.equal(portal.bannerVideoId,12);
    portal.$core.get = ({success}) => success({data:[]});
    portal.fetchManagedBanners();
    assert.equal(portal.managedBanners.length,0);
    portal.$core.get = originalBannerGet;
    assert.equal(portal.filter,'open');
    assert.deepEqual(portal.tabs.map(tab=>tab.value),['open','future','closed','all']);
    assert.equal(portal.examMenu[0].label,'招考公告');
    assert.equal(portal.examMenu.at(-1).label,'意见反馈');
    // 意见反馈在已有页面打开，避免热编译仍以旧的页面清单解析跳转。
    const feedbackTemplate = readAsset(exam.root+'/index.wxml');
    assert.ok(feedbackTemplate.includes('openFeedback') && feedbackTemplate.includes('提交反馈'));
    assert.ok(!exam.pages.includes('feedback'));
    assert.ok(fs.existsSync(path.resolve(process.argv[2],exam.root,'static/menu-feedback.png')));
    const submissions = [];
    portal.examAccess = true;
    portal.call = (action, params, succeed, method, fail) => submissions.push({action,params,succeed,method,fail});
    portal.openFeedback();
    assert.equal(portal.feedbackOpen,true);
    portal.feedbackContent = '   ';
    portal.submitFeedback();
    assert.equal(submissions.length,0);
    portal.feedbackContent = ' 合成意见反馈 ';
    portal.submitFeedback();
    portal.submitFeedback();
    assert.equal(submissions.length,1);
    assert.equal(submissions[0].action,'feedback');
    assert.equal(submissions[0].method,'post');
    assert.equal(submissions[0].params.content,'合成意见反馈');
    portal.closeFeedback();
    assert.equal(portal.feedbackOpen,true);
    submissions[0].fail();
    assert.equal(portal.feedbackContent,' 合成意见反馈 ');
    portal.submitFeedback();
    assert.deepEqual(submissions[1].params,submissions[0].params);
    submissions[1].succeed();
    assert.equal(portal.feedbackOpen,false);
    assert.equal(portal.feedbackContent,'');
    if (process.env.EXAM_FEEDBACK_FIXTURE_FILE) {
        fs.writeFileSync(process.env.EXAM_FEEDBACK_FIXTURE_FILE,JSON.stringify(submissions[1].params));
    }
    const queries = [];
    portal.call = (action, params, success) => queries.push(success);
    const now = Math.floor(Date.now()/1000);
    const sample = {id:7, title:'合成公告', position:'岗位', opens:now-60, closes:now+90, application:{id:12}};
    portal.load(1);
    portal.selectFilter('open');
    queries[1]({data:[sample], last_page:2});
    queries[0]({data:[], last_page:1});
    assert.deepEqual(portal.visibleRows.map(row => row.id),[7]);
    assert.equal(portal.visibleRows[0].action.url,'/pages/recruitexam/ticket?id=12');
    assert.equal(portal.visibleRows[0].action.label,'已报名');
    assert.equal(portal.visibleRows[0].action.style,'status-applied');
    assert.equal(portal.visibleRows[0].deadline,portal.formatDate(sample.closes));
    portal.more();
    queries[2]({data:[{...sample,id:8,application:null}], last_page:2});
    assert.deepEqual(portal.visibleRows.map(row => row.id),[7,8]);
    assert.equal(portal.nextStageChange,sample.closes);
    sample.closes=now-1;
    portal.updateVisibleRows();
    assert.deepEqual(portal.visibleRows.map(row => row.id),[8]);
    // 直接使用列表实际生成的操作，验证草稿可续填、截止后的提交记录可查、未开放的按钮无法进入报名。
    portal.filter='all';
    const open = {id:8, opens:now-60, closes:now+90};
    portal.rows = [open, {...open, has_draft:true}, {...open, opens:now+60},
        {...open, has_draft:true, closes:now-1}, sample, {...open, is_applied:true},
        {...open, application:{id:12,stage:'withdrawn'}}, {...open, cancelled:1}];
    portal.updateVisibleRows();
    assert.deepEqual(portal.visibleRows.map(({action})=>[action.label, action.style, action.url || '']), [
        ['立即报名','status-open','/pages/recruitexam/detail?id=8&apply=1'],
        ['立即报名','status-open','/pages/recruitexam/apply?id=8'],
        ['即将开始','status-future',''],
        ['报名结束','status-closed',''],
        ['已报名','status-applied','/pages/recruitexam/ticket?id=12'],
        ['已报名','status-applied','/pages/recruitexam/mine'],
        ['已撤回','status-closed','/pages/recruitexam/ticket?id=12'],
        ['场次已取消','status-closed','']
    ]);
    const listTemplate = readAsset('pages/recruitexam/index.wxml');
    assert.ok(!listTemplate.includes('row.badge'));
    assert.match(listTemplate,/<button\b[^>]*disabled[^>]*>/);
    assert.match(listTemplate,/scrolltolower/);
    const examCalls = [];
    portal.call = (action,params,success,method,fail) => examCalls.push({params,success,fail});
    portal.keyword='岗位';
    portal.search();
    assert.equal(examCalls[0].params.filter,'all');
    assert.ok(!listTemplate.includes('查看录用公示') && !listTemplate.includes('>招考公告</view>'));
    assert.ok(listTemplate.includes('输入公告关键词/岗位/招考单位'));
    const announcements = fixtures.map(job=>({...open, id:job.id}));
    const completeExamPage = call => {
        const {page,pagesize,keyword} = call.params;
        assert.equal(pagesize,8);
        assert.equal(keyword,'岗位');
        call.success({data:announcements.slice((page-1)*8,page*8),last_page:3});
    };
    completeExamPage(examCalls[0]);
    assert.equal(portal.visibleRows.length,8);
    assert.equal(examCalls.length,1);
    portal.keyword='未提交的新关键词';
    portal.onPortalBottom();
    portal.onPortalBottom();
    assert.equal(examCalls.length,2);
    examCalls[1].fail();
    portal.retryList();
    assert.equal(examCalls[2].params.page,2);
    completeExamPage(examCalls[2]);
    portal.onPortalBottom();
    completeExamPage(examCalls[3]);
    portal.onPortalBottom();
    assert.equal(examCalls.length,4);
    assert.deepEqual(portal.visibleRows.map(row=>row.id),fixtures.map(job=>job.id));
    await new Promise(resolve => setTimeout(resolve,20));
    for (const key of ['rows','now','listRequest','listLoading','$u','bem']) {
        assert.equal(Object.hasOwn(examContext.data,key),false,key);
    }
    // 已授权号码免短信，更换号码后恢复验证码框；证书在本页打开并可关闭。
    load('./pages/recruitexam/account.js');
    const profileContext = {...context, route:'pages/recruitexam/account', data:{}};
    Object.assign(profileContext, page.methods);
    page.lifetimes.attached.call(profileContext);
    const profile = profileContext.$vm;
    profile.account = {bound:true, phone_number:'13900000007',verified_login_phone:'13900000007',identity_status:'passed'};
    profile.openDialog('phone',{});
    assert.ok(profile.knownPhone);
    profile.mobile = '13900000008';
    assert.equal(profile.knownPhone,false);
    profile.closeDialog();
    assert.equal(profile.dialog,'');
    assert.ok(profile.photoUrl('certificate',19,true).endsWith('kind=certificate&key=19&thumb=1'));
    profile.localImage = async () => 'wxfile://test-certificate';
    await profile.openCertificate({id:19});
    assert.equal(profile.preview,'wxfile://test-certificate');
    assert.equal(profile.previewSize.width,'343px');
    profile.closePreview();
    assert.equal(profile.preview,'');
    const accountTemplate = readAsset(exam.root+'/account.wxml');
    for (const text of ['联系电话','修改联系电话','已绑定','wechat-bound.png','已认证','preview-backdrop','preview-close','户籍地址','个人证书']) assert.ok(accountTemplate.includes(text),text);
    assert.ok(fs.existsSync(path.resolve(process.argv[2],exam.root,'static/wechat-bound.png')));
    assert.ok(!accountTemplate.includes('已验证') && !accountTemplate.includes('已绑定微信'));
    // 已通过时只展示状态，不能重新打开认证表单或发起认证请求。
    profile.openDialog('identity',{});
    assert.equal(profile.dialog,'');
    profile.identityName = '合成候选人';
    profile.identityNumber = '000000000000000000';
    profile.call = () => assert.fail('已通过认证的账号不应再次提交');
    profile.submitIdentity();
    for (const [status,label] of [['none','去认证'],['checked','审核中'],['failed','重新认证']]) {
        profile.account.identity_status = status;
        profile.openDialog('identity',{});
        assert.equal(profile.dialog,'identity');
        assert.equal(profile.identityLabel,label);
        profile.closeDialog();
    }
    // 模拟请求只核对事件和参数，不发送真实短信。
    assert.ok(accountTemplate.includes('请输入验证码') && !accountTemplate.includes('仅修改招考联系电话'));
    assert.ok(!/class="account-overlay[^"]*"[^>]*closeDialog/.test(accountTemplate));
    const profileRequests = [];
    profile.call = (action, params, succeed) => {
        profileRequests.push(params);
        if (params.operation !== 'send_contact') succeed();
    };
    profile.openDialog('phone',{});
    profile.mobile = '13900000008';
    profile.send();
    assert.deepEqual(profileRequests[0],{operation:'send_contact',mobile:'13900000008'});
    profile.busy = false;
    profile.code = '654321';
    profile.load = () => {};
    profile.bind();
    assert.deepEqual(profileRequests[1],{operation:'save_contact',mobile:'13900000008',code:'654321'});
    const certificate = {id:27,name:'原证书'};
    profile.editCertificateName(certificate);
    profile.certificateName = ' ';
    profile.saveCertificateName(certificate);
    assert.equal(profileRequests.length,2);
    profile.editCertificateName(certificate);
    profile.certificateName = '职业资格证';
    profile.saveCertificateName(certificate);
    assert.deepEqual(profileRequests[2],{operation:'rename_certificate',id:27,name:'职业资格证'});
    assert.equal(certificate.name,'职业资格证');
    assert.deepEqual(loadingErrors,[]);
    console.log('通过：启动与挂载仅注册一次应用，首页请求及招考报名入口正常。');
}
verify().catch(error => {
    originalConsoleError(error);
    process.exitCode = 1;
});
