// 将合成检测响应送入实际侧栏脚本，验证控制台与外框之间的事件同步。无需管理员凭据。
const {chromium} = require(process.env.PW_MODULE || 'playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const read = file => fs.readFileSync(path.join(__dirname,'..',file),'utf8');
const preview = process.argv[2] ? fs.readFileSync(process.argv[2],'utf8') :
    read('application/admin/view/xilujob/dashboard/overview.html');
const overview = preview.replaceAll('__CDN__','');
const panel = read('application/admin/view/common/system-health.html')
    .replace(/data-admin-url="[^"]+"/,'data-admin-url="/health"')
    .replace(/data-public-url="[^"]+"/,'data-public-url="/pc"')
    .replace(/data-mini-url="[^"]+"/,'data-mini-url="/mini"');
const shell = '<style>iframe{width:100%;height:700px;border:0}body{margin:0}</style>'+panel+
    '<iframe src="/overview"></iframe><script defer src="/assets/js/admin-system-health.js"></script>';
const layout = '<!doctype html><style>*{box-sizing:border-box}body{margin:0}</style>';
assert(!overview.includes('示例任务'));
(async()=>{
    const browser = await chromium.launch({channel:'msedge'});
    try {
        const page = await browser.newPage({viewport:{width:770,height:900}});
        const errors = [];
        page.on('pageerror',e=>errors.push(e.message));
        let mode='ok', probes=0;
        await page.clock.install();
        await page.routeWebSocket('wss://components.test/**',socket=>{
            if (mode!=='timeout') socket.send(JSON.stringify({type:'login',code:mode==='bad'?500:401}));
        });
        await page.route('**/*',route=>{
            const url = new URL(route.request().url());
            assert.equal(url.host,'components.test');
            const name = url.pathname;
            if (name.startsWith('/assets/')) return route.fulfill({body:read('public'+name),
                contentType:name.endsWith('.css')?'text/css':'application/javascript'});
            if (name==='/health') {
                probes++;
                if (mode==='offline') return route.abort();
                return route.fulfill({json:{service:'ok',database:mode==='bad'?'error':'ok',
                    codeConfig:'ok',backup:'restricted',codeScan:'restricted',resources:{cpu:[15,8]}}});
            }
            if (name==='/mini') return route.fulfill({json:{code:1,data:{data:[]}}});
            if (name==='/pc') return route.fulfill({status:mode==='bad'?503:200,contentType:'text/html',body:'PC'});
            return route.fulfill({contentType:'text/html;charset=utf-8',body:layout+(name==='/'?shell:overview)});
        });
        await page.goto('https://components.test/');
        const frame = page.frameLocator('iframe');
        const box = frame.locator('.overview-components');
        const verify = async states=>{
            await box.locator('[data-state="'+states[0]+'"]').first().waitFor({timeout:4000});
            assert.deepEqual(await box.locator('dd').evaluateAll(nodes=>nodes.map(el=>el.dataset.state)),states);
            assert.equal(await frame.locator('#component-time').textContent(),await page.locator('[data-health-time]').textContent());
        };
        const normal = ['ok','ok','ok','ok'];
        await verify(normal);
        assert.equal(probes,1);
        assert.equal(await frame.locator('[data-resource="cpu"] strong').textContent(),'15.0%');
        for (const width of [1440,851,770,401,360]) {
            await page.setViewportSize({width,height:900});
            assert(await box.evaluate(el=>el.scrollWidth<=el.clientWidth),'组件卡超宽 '+width);
            if (width===770 && process.env.COMPONENT_PNG) await box.screenshot({path:process.env.COMPONENT_PNG});
        }
        const refresh = async next=>{
            mode = next;
            await frame.locator('#component-refresh').click();
            await page.waitForFunction(()=>!document.querySelector('[data-health-refresh]').disabled,null,{timeout:4500});
        };
        await refresh('bad');
        await verify(['error','ok','error','error']);
        assert.equal(probes,2);
        await refresh('offline');
        await verify(['ok','unknown','unknown','ok']);
        mode='timeout';
        await frame.locator('#component-refresh').click();
        await page.waitForFunction(()=>document.querySelector('[data-health-refresh]').disabled);
        await page.clock.fastForward(5200);
        await page.waitForFunction(()=>!document.querySelector('[data-health-refresh]').disabled);
        await verify(['ok','ok','ok','error']);
        // 暂停外框轮询，确认上次的绿色状态不会无限期保留。
        await page.evaluate(()=>document.querySelector('[data-health-refresh]').disabled=true);
        await page.clock.fastForward(111000);
        await verify(['stale','stale','stale','stale']);
        await page.evaluate(()=>document.querySelector('[data-health-refresh]').disabled=false);
        await refresh('ok');
        await verify(normal);
        assert.equal(probes,5);
        assert.deepEqual(errors,[]);
        console.log('PASS 组件状态、刷新去重、服务异常、检测失败、IM 超时、过期恢复、资源卡和五档宽度');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1});
