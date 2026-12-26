// 合成数据单独展播。检查预览页没有业务请求或管理会话依赖，实测地图、轮播控制、全屏和布局。
const {chromium}=require(process.env.PW_MODULE || 'playwright');
const assert=require('node:assert/strict');
const path=require('node:path');
const root=path.resolve(__dirname,'../public');
const live=process.argv.includes('--live');
const fallback=process.argv.includes('--fallback');
const base='https://www.qjyzt.cn'; // 本地测试拦截所有请求，保持与品牌接口的 CSP 来源一致。
(async()=>{
    const browser=await chromium.launch({channel:'msedge',args:fallback?['--disable-webgl']:[]});
    try{
        const page=await browser.newPage({viewport:{width:1600,height:900}});
        page.setDefaultTimeout(6000);
        const errors=[],other=[];
        page.on('pageerror',err=>{errors.push(err.message);console.error(err.message);});
        page.on('console',msg=>{if(msg.type()==='error'||msg.text().includes('GL_INVALID'))errors.push(msg.text().slice(0,160));});
        await page.route('**/*',async route=>{
            const req=route.request(), url=new URL(req.url());
            if(url.origin===base && req.method()==='GET' && url.pathname==='/api/portal/site_info'){
                if(await req.headerValue('cookie'))other.push('品牌请求携带凭据');
                return live?route.continue():route.fulfill({json:{code:1,data:{banner:'/uploads/test/brand.png'}}});
            }
            if(url.origin===base && req.resourceType()==='image' && /^\/(uploads|assets)\/.*\.(?:png|jpe?g|gif|bmp|webp)$/i.test(url.pathname)){
                if(live)return route.continue();
                assert.equal(url.pathname,'/uploads/test/brand.png');
                return route.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="90" height="30"><rect width="90" height="30" fill="blue"/></svg>'});
            }
            if(url.origin!==base||req.method()!=='GET'||!/^\/(zhida-board-preview\.html|assets\/(js|css)\/zhida-preview[-.a-z]+|assets\/fonts\/chakra-petch-600\.woff2)$/.test(url.pathname)){
                other.push(url.pathname);return route.abort();
            }
            if(!live && url.pathname.endsWith('-terrain.js'))return route.fulfill({path:process.env.BOARD_TERRAIN});
            return live?route.continue():route.fulfill({path:path.join(root,url.pathname)});
        });
        await page.goto(base+'/zhida-board-preview.html');
        await page.waitForSelector('.pin',{state:'attached'});
        assert.match(await page.title(),/演示大屏/);
        assert.equal(await page.locator('.demo').count(),0);
        await page.waitForSelector('#site-logo:not([hidden])');
        await page.evaluate(()=>document.fonts.ready);
        await page.waitForTimeout(2650);
        const energy=page.getByRole('switch',{name:'节能模式'});
        if(await energy.isChecked())await energy.click();
        await page.waitForTimeout(320);
        async function capture(name){
            if(process.env.BOARD_PATH) await page.screenshot({path:path.join(process.env.BOARD_PATH,'qujing-'+name+'.png'),fullPage:true});
        }
        if(await page.getAttribute('#reel','aria-pressed')==='true')await page.click('#reel');
        await page.waitForSelector('.pin');
        await capture('screen');
        // 复用主画布的三幕按顺序放映。节能开关必须能立即终止并返回原有地图。
        await page.click('#reel');
        await page.waitForSelector('body.film');
        await page.waitForTimeout(500);
        assert.equal(await page.locator('canvas').count(),4);
        // 同一设备重载不丢失手动选择，切换模式不改变主题、区县或读数。
        const volume=()=>page.locator('#light').evaluate(el=>el.width*el.height);
        const high=await volume();
        await energy.click();
        await page.waitForSelector('body:not(.film)');
        assert(await page.isHidden('#reel'));
        const low=await volume();
        assert(low<high,'节能模式应减少地图绘制像素');
        assert.equal(await page.getAttribute('body','data-power'),'eco');
        await page.reload();
        await page.waitForSelector('body[data-power="eco"] .pin');
        assert(await energy.isChecked());
        assert(await page.isHidden('#atmosphere'));
        await capture('eco');
        await energy.click();
        assert.equal(await page.getAttribute('body','data-power'),'max');
        assert(await page.isVisible('#atmosphere'));
        console.log('画布像素',high,low);
        const renderer=await page.getAttribute('body','data-renderer');
        console.log('render', renderer);
        if(fallback)assert.equal(renderer,'canvas');
        assert.equal(await page.locator('#scope').inputValue(),'-1');
        assert.equal(await page.locator('.pin[data-count]').count(),9);
        assert.equal(await page.locator('.metric strong').first().getAttribute('data-end'),'12,846');
        assert.equal(await page.locator('.pin').count(),9);
        assert(!/模拟数据|模拟场景/.test(await page.innerText('body')));
        // 反复滚动不能断层。检测一轮结束前后，相同内容在画面里的实际位置。
        const tracks=page.locator('.stream,#companies');
        assert.equal(await tracks.count(),4);
        // 在整行停留之后向上缓移。直接比较两个关键帧，避免用固定延时误判停留。
        const checkMoves=async()=>{
            const changes=await tracks.evaluateAll(els=>els.map(el=>{
                const anim=el.getAnimations()[0],saved=anim.currentTime;
                const duration=anim.effect.getTiming().duration;
                const axis=el.id==='companies'?'x':'y';
                anim.currentTime=0;
                const start=el.getBoundingClientRect()[axis];
                anim.currentTime=duration*.25;
                const delta=el.getBoundingClientRect()[axis]-start;
                anim.currentTime=saved;
                return delta;
            }));
            assert(changes.every(n=>n<0));
        };
        await checkMoves();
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
        // 提高帧率后镜头仍会摆动。六屏切换不应让地名按钮随之漂移。
        const anchor=page.getByRole('button',{name:'宣威市',exact:true});
        const position=await anchor.boundingBox();
        await page.waitForTimeout(250);
        assert.deepEqual(await anchor.boundingBox(),position);
        const rect=await page.locator('#light').boundingBox();
        await page.mouse.click(rect.x+rect.width*227/900,rect.y+rect.height*172/650);
        assert.match(await page.innerText('#district'),/会泽县/);
        assert.equal(await page.locator('#scope').inputValue(),'7');
        assert.equal(await page.locator('.metric strong').first().getAttribute('data-end'),'693');
        for(const key of ['jobs','notices','events'])assert.match(await page.innerText('#'+key),/会泽县/);
        await energy.click();
        assert.equal(await page.locator('#scope').inputValue(),'7');
        assert.equal(await page.locator('.metric strong').first().textContent(),'693');
        await energy.click();
        await page.click('[data-days="30"]');

        await page.click('[data-mode="talent"]');
        await page.getByRole('button',{name:'宣威市'}).click();
        assert.match(await page.innerText('#district'),/宣威市/);
        assert.match(await page.innerText('#district'),/6,660/);
        await page.click('#next');
        assert.match(await page.innerText('#district'),/麒麟区/);
        await page.click('#degrees button:nth-child(2)');
        assert.equal(await page.innerText('.dial b'),'29%');
        await page.click('#reset');
        assert.equal(await page.locator('#scope').inputValue(),'-1');
        assert.equal(await page.locator('.metric strong').first().getAttribute('data-end'),'12,846');
        await page.click('#full');
        await page.waitForFunction(()=>!!document.fullscreenElement);
        await page.waitForFunction(()=>document.body.classList.contains('immersive'),null,{timeout:8200});
        await page.mouse.move(222,177);
        await page.waitForFunction(()=>!document.body.classList.contains('immersive'));
        await page.click('#full');
        await page.waitForFunction(()=>!document.fullscreenElement);
        for(const [width,height] of [[3840,2160],[1920,1080],[1366,768],[1280,720],[1023,951],[1000,768],[960,540],[2560,1080],[3840,1080],[390,844]]){
            await page.setViewportSize({width,height});
            await page.waitForTimeout(160);
            const sizes=await page.evaluate(()=>[document.documentElement.scrollWidth,document.documentElement.scrollHeight]);
            console.log(width,sizes);
            if(width!==3840) await capture(width);
            assert(sizes[0]<=width && (width<760||sizes[1]<=height));
        }
        await page.setViewportSize({width:1600,height:900});
        await page.waitForTimeout(200);
        // 手动选择、自动展播时，触发器和菜单只使用页面名。
        const names=['就业总览','区县概况','人才供需','重点产业','服务成果','招聘现场'];
        const checkName=async()=>{
            const title=await page.innerText('#purpose');
            assert(names.includes(title));
            assert.equal(await page.textContent('#effects span'),title);
            assert.equal(await page.textContent('#scenes [aria-checked=true] span:first-of-type'),title);
        };
        await checkName();
        const choose=async name=>{
            await page.click('#effects');
            await page.click('[data-scene="'+name+'"]');
            assert.equal(await page.getAttribute('body','data-theme'),name);
            await checkName();
            assert(await page.isHidden('#scenes'));
        };
        await page.click('#effects');
        assert.deepEqual(await page.locator('#scenes button span:first-of-type').allTextContents(),names);
        assert.equal(await page.locator('#scenes small').count(),0);
        await page.waitForTimeout(250);
        await capture('picker');
        const picker=page.locator('#scenes');
        await picker.hover();
        await page.mouse.move(10,10);
        await page.waitForTimeout(3000);
        await picker.hover();
        await page.waitForTimeout(2400);
        assert(await picker.isVisible());
        await page.mouse.move(10,10);
        await page.waitForTimeout(4500);
        assert.equal(await picker.evaluate(el=>getComputedStyle(el).opacity),'1');
        await picker.waitFor({state:'hidden',timeout:2500});
        assert.equal(await page.getAttribute('#effects','aria-expanded'),'false');
        await page.click('#effects');
        await page.keyboard.press('Escape');
        assert(await page.isHidden('#scenes'));
        await page.click('#effects');
        await page.click('#metrics');
        assert(await page.isHidden('#scenes'));
        const pixels=()=>page.locator('#light').evaluate(el=>el.toDataURL().length);
        for(const name of ['radar','orbit','gold','ice','pulse','blue']){
            await choose(name);
            await page.waitForTimeout(400);
            assert.equal(await page.getAttribute('[data-days="30"]','aria-pressed'),'true');
            if(name==='blue')assert.equal(await page.getAttribute('[data-mode="talent"]','aria-pressed'),'true');
            const layout=await page.evaluate(()=>[...document.querySelectorAll('.layout .panel:not([hidden])')].map(el=>el.id));
            assert(layout.length>=2);
            assert.equal(await page.locator('#scope').inputValue(),'-1');
            const start=await pixels();
            await page.waitForTimeout(300);
            assert.notEqual((await pixels())===start,true,'没有动效 '+name);
            await page.waitForTimeout(650);
            if(name==='pulse'){
                assert.match(await page.innerText('#report'),/活动回放/);
                assert(!/今日签到/.test(await page.innerText('#insight')));
            }
            await capture(name);
            await page.getByRole('button',{name:'罗平县',exact:true}).click();
            assert.match(await page.innerText('#district'),/罗平县/);
            assert.equal(await page.locator('#scope').inputValue(),'5');
            assert(await page.locator('.metric strong').evaluateAll(els=>els.every(el=>el.innerText===el.dataset.end)));
            await page.click('#reset');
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
        await page.waitForTimeout(3000);
        assert.equal(await page.locator('.metric strong').first().getAttribute('data-end'),'525');
        assert.equal(await page.locator('.ranking button').count(),9);
        await page.click('[data-district="1"]');
        assert.equal(await page.locator('#scope').inputValue(),'1');
        await page.click('#reset');
        await choose('blue');
        assert.equal(await page.locator('.stream').first().evaluate(el=>el.getAnimations()[0].playState),'running');
        assert.equal(await page.locator('#jobs .stream-group:first-child .job').count(),10);
        assert.equal(await page.locator('.stream-group[aria-hidden=true]').count(),3);
        // 展厅大屏在系统请求减弱动画时也应保留各项动效及默认速度。
        await page.mouse.move(5,5);
        const namesAndSpeed=await page.evaluate(()=>{
            const style=(selector,pseudo=null)=>getComputedStyle(document.querySelector(selector),pseudo);
            return [style('.glint').animationName,style('.glint').animationDuration,
                style('.signal','::before').animationName,style('.curve').animationName,
                style('#ranks i','::after').animationName,style('#companies').animationDuration];
        });
        assert.deepEqual(namesAndSpeed,['travel','7s','ping','draw','grow, bar-glint','82s']);
        const previousOffset=await page.locator('.glint').first().evaluate(el=>getComputedStyle(el).strokeDashoffset);
        await page.waitForFunction(offset=>getComputedStyle(document.querySelector('.glint')).strokeDashoffset!==offset,previousOffset);
        const reading=await page.innerText('#slot-trend .keys time');
        await page.waitForFunction(date=>document.querySelector('#slot-trend .keys time').innerText!==date,reading,{timeout:8500});
        console.log('PASS 减弱动画环境下的流光位移、状态灯、曲线、排行、企业滚动速度和趋势读数轮播');
        // 使用浏览器测试时钟，观察每次 30 秒的主题交接与循环。
        await page.clock.install();
        await page.goto(base+'/zhida-board-preview.html?tour=1#gold');
        await page.waitForSelector('#tour[aria-pressed="true"]');
        // 测试时钟只推进换屏定时器，列表动画按一屏内实际可读时长独立采样。
        assert.equal(await page.innerText('#purpose'),'就业总览');
        const seen={jobs:new Set(),notices:new Set(),events:new Set()};
        for(const expected of ['radar','orbit','gold','ice','pulse','blue']){
            const indexes=await page.evaluate(()=>{
                const read={};
                for(const el of document.querySelectorAll('.rows')){
                    if(!el.offsetHeight)continue;
                    const stream=el.firstElementChild, anim=stream.getAnimations()[0];
                    const n=stream.firstElementChild.children.length;
                    const step=anim.effect.getTiming().duration/n;
                    const visible=Math.round(n*200/parseFloat(stream.style.getPropertyValue('--span')));
                    const ids=Array.from(stream.firstElementChild.children,row=>row.dataset.record);
                    read[el.id]=ids.slice(0,visible+Math.floor(27000/step));
                    anim.pause();anim.currentTime=29000;
                }
                return read;
            });
            for(const [key,list] of Object.entries(indexes))list.forEach(n=>seen[key].add(n));
            await page.clock.fastForward(31000);
            assert.equal(await page.getAttribute('body','data-theme'),expected);
            await checkName();
        }
        assert.deepEqual(Object.values(seen).map(set=>set.size),[10,9,8]);
        await page.click('#tour');
        assert.equal(await page.getAttribute('#tour','aria-pressed'),'false');
        await choose('ice');
        await page.click('#tour');
        assert.equal(await page.innerText('#purpose'),'就业总览');
        await page.clock.fastForward(31000);
        assert.equal(await page.innerText('#purpose'),'区县概况');
        await page.click('#tour');
        await page.clock.fastForward(31000);
        assert.equal(await page.innerText('#purpose'),'区县概况');
        await page.click('#tour');
        assert.equal(await page.innerText('#purpose'),'就业总览');
        assert.deepEqual(other,[]);
        assert.deepEqual(errors,[]);
        console.log('PASS 大屏预览、九区县、指标、轮播控制、趋势、全屏、六个主题、整屏联动、三分钟展播、默认播放、十档尺寸及节能开关、四栏首尾衔接、无业务请求');
    }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1});