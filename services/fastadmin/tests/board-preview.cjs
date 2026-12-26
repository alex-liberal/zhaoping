// 合成数据单独展播。检查预览页没有业务请求或管理会话依赖，实测地图、轮播控制、全屏和布局。
const {chromium}=require(process.env.PW_MODULE || 'playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
const root=path.resolve(__dirname,'../public');
const live=process.argv.includes('--live');
const base=live?'https://www.qjyzt.cn':'https://preview.test';
(async()=>{
    const browser=await chromium.launch({channel:'msedge'});
    try{
        const page=await browser.newPage({viewport:{width:1600,height:900}});
        page.setDefaultTimeout(6000);
        const errors=[],other=[];
        page.on('pageerror',err=>{errors.push(err.message);console.error(err.message);});
        page.on('console',msg=>{if(msg.type()==='error')console.log(msg.text().slice(0,180));});
        await page.route('**/*',route=>{
            const req=route.request(), url=new URL(req.url());
            if(url.origin!==base||req.method()!=='GET'||!/^\/(zhida-board-preview\.html|assets\/(js|css)\/zhida-preview[-.a-z]+|assets\/fonts\/chakra-petch-600\.woff2)$/.test(url.pathname)){
                other.push(url.pathname);return route.abort();
            }
            return live?route.continue():route.fulfill({path:path.join(root,url.pathname)});
        });
        await page.goto(base+'/zhida-board-preview.html');
        await page.waitForSelector('.pin');
        await page.evaluate(()=>document.fonts.ready);
        await page.waitForTimeout(1800);
        async function capture(name){
            if(process.env.BOARD_PATH) await page.screenshot({path:path.join(process.env.BOARD_PATH,'qujing-'+name+'.png'),fullPage:true});
        }
        await capture('screen');
        assert.equal(await page.locator('.pin').count(),9);
        assert(await page.getByText('模拟数据').isVisible());
        // 反复滚动不能断层。检测一轮结束前后，相同内容在画面里的实际位置。
        const tracks=page.locator('.stream,#companies');
        assert.equal(await tracks.count(),4);
        const movement=()=>tracks.evaluateAll(els=>els.map(el=>{
            const r=el.getBoundingClientRect();
            return el.id==='companies'?r.x:r.y;
        }));
        const before=await movement();
        await page.waitForTimeout(550);
        const after=await movement();
        after.forEach((v,i)=>assert(v<before[i],'列表没有持续上移或向左移动'));
        assert.equal(await page.locator('#motion').count(),0);
        assert.equal(await page.getAttribute('body','data-theme'),'blue');
        // 用测试时钟检查接缝，页面不再提供暂停入口。
        const gaps=await tracks.evaluateAll(els=>els.map(el=>{
            const anim=el.getAnimations()[0];
            anim.pause();
            const saved=anim.currentTime;
            const axis=el.id==='companies'?'x':'y';
            const group=el.firstElementChild, clone=el.lastElementChild;
            const r=group.getBoundingClientRect();
            const vp=el.parentElement.getBoundingClientRect();
            if(group.textContent!==clone.textContent || (axis==='x'?r.width<vp.width:r.height<vp.height))return Infinity;
            anim.currentTime=anim.effect.getTiming().duration-1;
            const end=clone.getBoundingClientRect()[axis];
            anim.currentTime=0;
            const start=group.getBoundingClientRect()[axis];
            anim.currentTime=saved;anim.play();
            return Math.abs(end-start);
        }));
        assert(gaps.every(g=>g<1),JSON.stringify(gaps));
        const rect=await page.locator('#light').boundingBox();
        await page.mouse.click(rect.x+rect.width*227/900,rect.y+rect.height*172/650);
        assert.match(await page.innerText('#district'),/会泽县/);
        await page.click('[data-days="30"]');

        await page.click('[data-mode="talent"]');
        await page.getByRole('button',{name:'宣威市'}).click();
        assert.match(await page.innerText('#district'),/宣威市/);
        assert.match(await page.innerText('#district'),/6,660/);
        await page.click('#next');
        assert.match(await page.innerText('#district'),/麒麟区/);
        await page.click('#degrees button:nth-child(2)');
        assert.equal(await page.innerText('.dial b'),'29%');
        await page.click('#full');
        await page.waitForFunction(()=>!!document.fullscreenElement);
        await page.click('#full');
        await page.waitForFunction(()=>!document.fullscreenElement);
        for(const [width,height] of [[3840,2160],[1920,1080],[1366,768],[1280,720],[1023,951],[390,844]]){
            await page.setViewportSize({width,height});
            await page.waitForTimeout(160);
            const sizes=await page.evaluate(()=>[document.documentElement.scrollWidth,document.documentElement.scrollHeight]);
            console.log(width,sizes);
            if(width!==3840) await capture(width);
            assert(sizes[0]<=width && (width<=1000||sizes[1]<=height));
        }
        await page.setViewportSize({width:1600,height:900});
        await page.waitForTimeout(200);
        const choose=async name=>{
            await page.click('#effects');
            await page.click('[data-scene="'+name+'"]');
            assert.equal(await page.getAttribute('body','data-theme'),name);
            assert(await page.isHidden('#scenes'));
        };
        await page.click('#effects');
        assert.equal(await page.locator('#scenes button').count(),6);
        await page.waitForTimeout(250);
        await capture('picker');
        await page.keyboard.press('Escape');
        assert(await page.isHidden('#scenes'));
        await page.click('#effects');
        await page.click('#metrics');
        assert(await page.isHidden('#scenes'));
        const pixels=()=>page.locator('#light').evaluate(el=>el.toDataURL().slice(0,190000));
        for(const name of ['radar','orbit','gold','ice','pulse','blue']){
            await choose(name);
            await page.waitForTimeout(400);
            assert.equal(await page.getAttribute('[data-days="30"]','aria-pressed'),'true');
            assert.equal(await page.getAttribute('[data-mode="talent"]','aria-pressed'),'true');
            const start=await pixels();
            await page.waitForTimeout(300);
            assert.notEqual((await pixels())===start,true,'没有动效 '+name);
            await capture(name);
            await page.getByRole('button',{name:'罗平县'}).click();
            assert.match(await page.innerText('#district'),/罗平县/);
        }
        await choose('radar');
        await page.setViewportSize({width:1094,height:951});
        await page.click('#effects');
        await page.waitForTimeout(260);
        await capture('user-size');
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Enter');
        assert.equal(await page.getAttribute('body','data-theme'),'orbit');
        await page.setViewportSize({width:390,height:844});
        await page.click('#effects');
        await page.waitForTimeout(200);
        const bounds=await page.locator('#scenes').boundingBox();
        assert(bounds.x>=0 && bounds.x+bounds.width<=390 && bounds.y+bounds.height<=844);
        await page.click('[data-scene="radar"]');
        await page.setViewportSize({width:1600,height:900});
        await page.emulateMedia({reducedMotion:'reduce'});
        await page.reload();
        await page.waitForSelector('body[data-theme="radar"]');
        assert.equal(await page.locator('#motion').count(),0);
        const begin=await movement();
        await page.waitForTimeout(3000);
        (await movement()).forEach((v,i)=>assert(v<begin[i],'减弱动效时仍应默认播放'));
        assert.equal(await page.locator('.metric strong').first().innerText(),'12,846');
        assert.equal(await page.locator('#jobs .stream-group:first-child .job').count(),10);
        assert.equal(await page.locator('.stream-group[aria-hidden=true]').count(),3);
        assert.equal(await page.locator('.curve').first().evaluate(el=>getComputedStyle(el).animationName),'none');
        assert.deepEqual(other,[]);
        assert.deepEqual(errors,[]);
        console.log('PASS 大屏预览、九区县、指标、轮播控制、趋势、全屏、六种效果、默认播放、六档尺寸、四栏首尾衔接、无业务请求');
    }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1});
