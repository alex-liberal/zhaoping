// 从控制台模板提取真实入口，使用合成公开列表验证新标签页独立运行及异常恢复。
// 传 --live 仅匿名读取正式大屏，不访问管理端。
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require(process.env.PW_MODULE || 'playwright');
const root = path.resolve(__dirname,'..');
const live = process.argv.includes('--live');
(async()=>{
    const browser = await chromium.launch({channel:'msedge'});
    try {
        const context = await browser.newContext({viewport:{width:1366,height:768}});
        const base = 'https://www.qjyzt.cn'; // 仅 --live 放行线上请求。
        const template = fs.readFileSync(path.join(root,'application/admin/view/xilujob/dashboard/overview.html'),'utf8');
        // 用整行验证位置和唯一性，防止大屏入口又移回图标栏外。
        const link = template.match(/<ol class="overview-steps">.*?<\/ol>/s)[0];
        assert.equal(template.split('href="/zhida-board.html"').length-1,1);
        const requests = [], errors=[];
        context.on('page',p=>p.on('pageerror',e=>errors.push(e.message)));
        let offline = false;
        await context.route('**/*',async route=>{
            const req = route.request();
            const url = new URL(req.url());
            if (url.origin!==base || req.method()!=='GET') return route.abort();
            if (url.pathname==='/') return route.fulfill({contentType:'text/html;charset=utf-8',body:link});
            if (url.pathname==='/api/portal/site_info') {
                assert(!await req.headerValue('cookie'));
                return live?route.continue():route.fulfill({json:{code:1,data:{logo:'/assets/img/local-logo.png'}}});
            }
            if (!live && url.pathname==='/assets/img/local-logo.png')return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40"/>'});
            if (url.pathname.startsWith('/api/')) {
                assert.equal(url.pathname,'/api/board/snapshot');
                assert(!await req.headerValue('authorization'));
                requests.push([url.pathname,await req.headerValue('cookie')]);
                if (live) return route.continue();
                if (offline) return route.abort();
                const rows = Array.from({length:9},(_,i)=>({
                    job_name:'合成岗位'+i,district:'合成地区', name:'展播单位'+i, title:'测试招考'+i, salary_text:'面议',
                    closes:1800000000,start_date:1800000000,region:'测试区',address:'测试会场'
                }));
                return route.fulfill({json:{code:1,data:Object.fromEntries(['jobs','exams','fairs','firms'].map(k=>[k,{total:9,items:rows}]))}});
            }
            if (live) return route.continue();
            if (url.pathname.endsWith('zhida-preview-terrain.js'))return route.fulfill({path:process.env.BOARD_TERRAIN});
            return route.fulfill({path:path.join(root,'public',url.pathname)});
        });
        if(!live) await context.addCookies([{name:'test',value:'synthetic',url:base}]);
        const parent = await context.newPage();
        await parent.goto(base+'/');

        const tiles = parent.locator('.overview-steps > li');
        assert.equal(await tiles.count(),7);
        const first = tiles.first().locator('a[href="/zhida-board.html"]');
        assert.equal(await first.locator('span').innerText(),'数据大屏');
        assert.equal(await first.locator('i.fa-desktop').count(),1);
        const second=tiles.nth(1).locator('a');
        assert.equal(await second.innerText().then(s=>s.trim()),'演示大屏');
        assert.equal(await second.getAttribute('href'),'/zhida-board-preview.html?tour=1#blue');
        // 用同一份入口打开两个独立页面，演示页任何请求都不能读业务数据。
        const demoEvent=context.waitForEvent('page');
        await second.click();
        const demo=await demoEvent;
        await demo.waitForSelector('#tour[aria-pressed="true"]');
        assert.match(await demo.title(),/演示大屏/);
        assert.equal(await demo.locator('.metric strong').first().getAttribute('data-end'),'12,846');
        assert.equal(requests.length,0);
        const opened = context.waitForEvent('page');
        await first.locator('span').click();
        const board = await opened;
        await parent.close();
        assert(await demo.evaluate(()=>window.opener===null));
        await demo.click('#tour');
        await demo.close();
        // 以四个指标完成加载为准，确保页脚删除后刷新和错误恢复仍工作。
        const ready = () => board.waitForFunction(()=>{
            const totals = document.querySelectorAll('#metrics strong');
            return totals.length===4 && [...totals].every(el=>/\d/.test(el.textContent));
        });
        await ready();
        await board.waitForSelector('#site-logo:not([hidden])');
        assert.equal(await board.locator('footer,#state').count(),0);
        assert.equal(await board.locator('.show #firms').count(),1);
        assert.match(await board.title(),/^数据大屏/);
        assert.equal(await board.locator('script[src*="preview-business"]').count(),0);
        assert(!/云岭智造|模拟数据|演示大屏/.test(await board.innerText('body')));
        assert.match(await board.innerText('#clock'),/\d{2}:\d{2}:\d{2}/);
        assert(await board.evaluate(()=>window.opener===null));
        assert.equal(requests.length,1);
        await board.waitForSelector('body:not(.film)',{timeout:10000});
        assert(requests.every(([,cookie])=>!cookie));
        for (const width of [1920,1366,927,390]) {
            await board.setViewportSize({width,height:width===1920?1080:768});
            const dims = await board.evaluate(()=>[document.documentElement.scrollWidth,document.documentElement.scrollHeight]);
            assert(dims[0]<=width,JSON.stringify(dims));
            if(width>=927) assert(dims[1]<=(width===1920?1080:768)); console.log(width,dims);
            if(!live && width===1366 && process.env.BOARD_PNG) await board.screenshot({path:process.env.BOARD_PNG});
        }
        if(!live) {
            await board.clock.install();
            await board.reload();
            await board.waitForSelector('.line');
            await board.waitForSelector('#jobs-total');
            assert.equal(await board.innerText('#jobs-total'),'9');
            await board.clock.fastForward(12500);
            assert.match(await board.innerText('#jobs'),/合成岗位5/);
            offline=true;
            const before=requests.length;
            await board.clock.fastForward(60000);
            await board.waitForTimeout(300);
            assert.equal(requests.length,before+1);
            assert.equal(await board.innerText('#jobs-total'),'9');
            await board.clock.fastForward(60000);
            assert.equal(requests.length,before+1);
            await board.clock.fastForward(65000);
            await board.waitForTimeout(300);
            assert.equal(requests.length,before+2);
            await board.clock.fastForward(125000);
            await board.waitForFunction(()=>document.querySelectorAll('.rows .empty,.show .empty').length===4);
            assert.equal(await board.innerText('#jobs-total'),'—');
            offline=false;
            await board.clock.fastForward(125000);
            await ready();
            assert.equal(await board.innerText('#jobs-total'),'9');
        } else {
            await board.reload();
            await ready();
        }
        assert(requests.every(([,cookie])=>!cookie));
        assert.deepEqual(errors,[]);
        console.log('PASS',live?'线上匿名访问、关闭来源页、重载':'独立标签、无凭据请求、轮播、断网恢复');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1});