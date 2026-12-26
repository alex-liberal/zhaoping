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
        await page.click('#motion');
        // CSS 动画在下一次合成时落实暂停，等待 ready 后再对照精确位置。
        await tracks.evaluateAll(els=>Promise.all(els.map(async el=>{
            const anim=el.getAnimations()[0];
            await anim.ready;
            if(anim.playState!=='paused') throw Error('滚动没有暂停');
        })));
        const pausedAt=await movement();
        const pixels=()=>page.locator('#light').evaluate(el=>el.toDataURL().slice(-30000));
        const still=await pixels();
        await page.waitForTimeout(180);
        assert.equal((await pixels())===still,true,'暂停后画面仍在改变');
        assert.deepEqual(await movement(),pausedAt);
        const gaps=await tracks.evaluateAll(els=>els.map(el=>{
            const anim=el.getAnimations()[0];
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
            anim.currentTime=saved;
            return Math.abs(end-start);
        }));
        assert(gaps.every(g=>g<1),JSON.stringify(gaps));
        const rect=await page.locator('#light').boundingBox();
        await page.mouse.click(rect.x+rect.width*227/900,rect.y+rect.height*172/650);
        assert.match(await page.innerText('#district'),/会泽县/);
        await page.click('[data-days="30"]');
        assert.equal(await page.locator('.curve').first().evaluate(el=>getComputedStyle(el).animationName),'none');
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
        await page.click('#motion');
        const start=await pixels();
        await page.waitForTimeout(450);
        assert.notEqual((await pixels())===start,true,'没有恢复动态效果');
        await page.emulateMedia({reducedMotion:'reduce'});
        await page.waitForSelector('body.paused');
        // 在减弱动画模式中重新载入，避免首帧数字或曲线停在零。
        await page.reload();
        await page.waitForSelector('body.paused');
        assert.equal(await page.locator('.metric strong').first().innerText(),'12,846');
        assert.equal(await page.locator('#jobs .stream-group:first-child .job').count(),10);
        assert.equal(await page.locator('.stream-group[aria-hidden=true]').count(),3);
        assert.equal(await page.locator('.curve').first().evaluate(el=>getComputedStyle(el).animationName),'none');
        assert.deepEqual(other,[]);
        assert.deepEqual(errors,[]);
        console.log('PASS 大屏预览、九区县、指标、轮播控制、趋势、全屏、六档尺寸、四栏首尾衔接、无业务请求');
    }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1});
