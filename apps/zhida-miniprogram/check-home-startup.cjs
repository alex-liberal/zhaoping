// 启动编译产物，验证页面挂载不会覆盖应用，并检查首页实际请求及导航渲染。
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {createRequire} = require('node:module');
const path = require('node:path');

const load = createRequire(path.resolve(process.argv[2], 'app.js'));
const cache = new Map();
const requests = [];
const loadingErrors = [];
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
    ['xilujob.company/lists', {data:[{id:1}]}],
    ['xilujob.news/announcement', {data:[{title:'测试招聘公告'}]}],
    ['xilujob.job/recommend_jobs', {jobs:[{id:1}]}],
]);
global.wx = {
    canIUse: api => api === 'nextTick',
    nextTick: callback => setTimeout(callback,0),
    getSystemInfoSync: () => ({platform:'devtools', windowWidth:375, statusBarHeight:44, SDKVersion:'3.18.1'}),
    getDeviceInfo: () => ({platform:'devtools'}),
    getAppBaseInfo: () => ({SDKVersion:'3.18.1'}),
    getWindowInfo: () => ({statusBarHeight:44, windowWidth:375}),
    getAppAuthorizeSetting: () => ({}),
    getSystemSetting: () => ({}),
    getAccountInfoSync: () => ({miniProgram:{appId:'fixture'}}),
    getMenuButtonBoundingClientRect: () => ({top:45,height:32}),
    getStorageSync: key => cache.get(key),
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
    assert.equal(context.$vm.currentCity.name,'曲靖市');
    for (const endpoint of responses.keys()) assert.ok(requests.includes(endpoint), endpoint);
    assert.equal(context.$vm.companies.length,1);
    assert.equal(context.$vm.jobs.length,1);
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
    assert.match(optimized.displayImage, /miniapp-banners\/d5b7bc64b0f4dda5e8b2656a425b3e67\.jpg$/);
    assert.equal(custom.displayImage, custom.image);
    context.$vm.restoreBanner(optimized);
    assert.equal(optimized.displayImage, context.$vm.cdnurl(optimized.image));
    // 只切换职位分类，其他首屏资源不应重复请求。
    const before = requests.length;
    context.$vm.bindTabChange(1);
    context.$vm.bindTabChange(1);
    context.$vm.bindTabChange(0);
    assert.deepEqual(requests.slice(before), ['xilujob.job/lists', 'xilujob.job/recommend_jobs']);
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
    // 首页图标和内页菜单都要保留来源页，左上角和系统侧滑才有同一个返回目标。
    for (const template of [readAsset(exam.root+'/index.wxml'), header]) {
        const menuLink = template.match(/<navigator\b[^>]*url="[^"]*item\.key[^"]*"[^>]*>/);
        assert.ok(menuLink, '缺少招考菜单入口');
        assert.match(menuLink[0], /open-type="navigate"/, '招考菜单应逐级打开');
    }
    assert.equal(appConfig.usingComponents.footer,'/components/footer/footer');
    for (const page of ['index','mine','ticket','scores','results','bulletins','account']) {
        assert.ok(exam.pages.includes(page) && fs.existsSync(path.resolve(process.argv[2],exam.root,'static','menu-'+page+'.png')),page);
    }
    assert.ok(fs.existsSync(path.resolve(process.argv[2],exam.root,'static','exam-hall.jpg')));
    console.log('通过：启动与挂载仅注册一次应用，首页请求及招考报名入口正常。');
}
verify().catch(error => {
    originalConsoleError(error);
    process.exitCode = 1;
});
