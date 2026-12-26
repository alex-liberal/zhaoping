// 正式和演示页面共享绘图逻辑，数据源在各自的 HTML 中分别加载，不根据用户参数切换。
(() => {
    'use strict';
    const $ = id => document.getElementById(id);
    const all = selector => [...document.querySelectorAll(selector)];
    const fmt = value => value==null?'—':Math.round(value).toLocaleString('en-US');
    // 在线仅读取同站公开品牌配置，允许离线包内嵌发布时的横幅。加载失败保留文字。
    async function loadLogo(){
        const img=$('site-logo');
        if(!img)return;
        let paths=[];
        if(location.protocol==='file:'){
            if(img.src.startsWith('data:image/'))paths.push(img.src);
        }else{
            try{
                const response=await fetch('/api/portal/site_info',{credentials:'omit',cache:'no-store',redirect:'error',signal:AbortSignal.timeout(6000)});
                const {data}=await response.json();
                paths=[data.banner,data.logo].filter(p=>typeof p==='string'&&/^\/(uploads|assets)\/[\w./-]+\.(png|jpe?g|gif|webp|bmp)$/i.test(p)&&!p.includes('..'));
            }catch{}
            paths.push('/assets/img/admin-zhida-logo.png');
        }
        for(const src of new Set(paths)){
            img.src=src;
            try{await img.decode();img.hidden=false;return;}catch{}
        }
    }
    loadLogo();
    const colors = ['#4eeeff','#488aff','#967aff','#ffbd6c','#44e7b1'];
    const svg = (d,cls='') => '<svg class="'+cls+'" aria-hidden="true" viewBox="0 0 24 24"><path d="'+d+'"/></svg>';
    const marker = svg('M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0ZM15 10a3 3 0 1 1-6 0 3 3 0 1 1 6 0','district-icon');
    const icons = [
        'M8 7l-6 5 6 5m8-10 6 5-6 5M14 4l-4 16',
        'M3 7h18v14H3zM8 7V4h8v3M3 12l9 3 9-3m-9 1v4',
        'M3 21V5h4v9l7-5v5l7-5v12zM8 18h1m5 0h1',
        'M2 9l10-5 10 5-10 5zM6 11v6q6 5 12 0v-6M22 9v8',
        'M10 4h4v6h6v4h-6v6h-4v-6H4v-4h6z',
        'M2 20h20M5 16v-4h3v4zm6 0V8h3v8zm6 0V4h3v12z'
    ];
    // 地图锚点及文字偏移量，不含业务数据。
    const pinsXY = {
        '麒麟区':[411,378,6,33],
        '沾益区':[369,304,-2,-35],
        '马龙区':[246,381,-23,-32],
        '陆良县':[360,447,-25,34],
        '师宗县':[494,527,0,32],
        '罗平县':[614,454,41,26],
        '富源县':[606,350,44,-25],
        '会泽县':[227,172,-7,-36],
        '宣威市':[491,217,16,-36]
    };
    const areas=boardShapes.map(([name,...rings])=>{
        const [x,y,dx,dy]=pinsXY[name];
        return {name,rings,x,y,dx,dy};
    });
    let scene='blue', elapsed=0, selected=0, mode='jobs', degree=0, untilArea=7500, untilDegree=4200;
    const plusDay = offset => new Date(Date.now()+offset*86400000);
    const china = options=>new Intl.DateTimeFormat('zh-CN',{timeZone:'Asia/Shanghai',...options});
    const short = china({month:'2-digit',day:'2-digit'});
    const day = china({year:'numeric',month:'2-digit',day:'2-digit'});
    const time = china({hourCycle:'h23',hour:'2-digit',minute:'2-digit',second:'2-digit'});
    let date = '';
    function clock(){
        $('time').textContent=time.format(new Date());
        const current=day.format(new Date());
        if(date!==current){
            const changed=!!date;
            date=current;
            $('date').textContent=date.replaceAll('/','.');
            if(changed&&!live){saveLists();cursors.clear();calendar();plot();}
        }
    }
    // 全市视图的高亮是九区县巡览。显式点选则锁定范围，直到用户返回全市。
    const stage=createShowStage();
    const model=createEmploymentModel(areas,fmt,{stream,repeat,svg,icons,colors,copy,short,plusDay});
    const live=!!model.live;
    let scope=-1, degrees=[], series=[];
    const currentModes={};
    areas.forEach((a,i)=>$('scope').add(new Option(a.name,String(i))));
    $('scope').onchange=()=>filter(Number($('scope').value));
    $('reset').onclick=()=>filter(-1);
    $('compare').onclick=e=>{
        const button=e.target.closest('[data-district]');
        if(button)filter(Number(button.dataset.district));
    };
    function filter(index){
        stopFilm();scope=index;
        updatePanels();
        selectArea(index<0?0:index);
        if(index>=0)stage.link(index);
    }
    function drawDegree(){
        let end=0;
        const ring=document.querySelector('.dial svg');
        ring.innerHTML='<circle cx="100" cy="100" r="94" stroke="#4d94be" stroke-dasharray="1 5" fill="none"/>'+
            degrees.map(([,value],i)=>{
                const start=end;end+=value;
                return '<circle class="slice" cx="100" cy="100" r="77" transform="rotate(-90 100 100)" pathLength="100" fill="none" stroke="'+colors[i]+'" stroke-width="18" stroke-dasharray="'+(value-.7)+' 100" stroke-dashoffset="'+(-start)+'"/>';
            }).join('');
        $('degrees').innerHTML=degrees.map(([name,n],i)=>'<button style="--tone:'+colors[i]+'"><i></i>'+name+'<b>'+n+'%</b></button>').join('');
        all('#degrees button').forEach((el,i)=>el.onclick=()=>{showDegree(i);untilDegree=elapsed+12000;});
        showDegree(degree);
    }
    function updatePanels(){
        $('fixedScope').textContent=scope<0?(live?'全站公开':'曲靖全市'):areas[scope].name+' · 已锁定';
        ({degrees,series}=model.render(scene,scope,mode));
        if(live)return;
        drawDegree();
        plot();
        calendar();
    }
    function showDegree(n){
        degree=n;
        document.querySelector('.dial b').textContent=degrees[n][1]+'%';
        document.querySelector('.dial span').textContent=degrees[n][0];
        all('.slice').forEach((el,i)=>el.style.strokeWidth=i===n?'25':'17');
        all('#degrees button').forEach((el,i)=>el.setAttribute('aria-pressed',String(i===n)));
    }
    let days=7, hover=0, chartHeight=160, chartDay=-1;
    function trendReading(i){
        if(!series.length || chartDay===i)return;
        chartDay=i;
        const labels=document.querySelector('#slot-trend .keys');
        labels.innerHTML='<span>投递 '+fmt(series[0].at(i-days))+' 份</span><span>新增 '+fmt(series[1].at(i-days))+' 岗</span><time>'+short.format(plusDay(i+1-days))+'</time>';
        const cursorX=48+334*i/(days-1);
        $('cursor')?.setAttribute('d','M'+cursorX+' 10V'+(chartHeight-28));
        all('#trend .spark').forEach((dot,k)=>{
            dot.setAttribute('cx',cursorX);
            dot.setAttribute('cy',dot.dataset.levels.split(',')[i]);
        });
    }
    const chart=$('trend'), graph=chart?.querySelector('svg'), tip=chart?.querySelector('output');
    function plot(){
        tip.hidden=true;
        if(!chart.clientWidth)return;
        const w=400,h=chartHeight=400*chart.clientHeight/chart.clientWidth;
        const x=i=>48+i*334/(days-1);
        graph.setAttribute('viewBox','0 0 '+w+' '+h);
        graph.setAttribute('preserveAspectRatio','none');
        // 两条趋势共用日期轴，分栏标尺避免新增岗位被数量更大的投递曲线挤到基线。
        const height=(h-46)/2;
        const caps=series.map(values=>Math.max(10,Math.ceil(Math.max(...values.slice(-days))/50)*50));
        let content='';
        for(let k=0;k<2;k++){
            const top=10+k*(height+10);
            content+='<path d="M48 '+top+'H382 M48 '+(top+height)+'H382" stroke="#5287b5" opacity=".41" stroke-dasharray="4 5"/>'+
                '<text x="41" y="'+(top+5)+'" text-anchor="end" fill="var(--'+(k?'second':'ink')+')">'+caps[k]+'</text>'+
                '<text x="41" y="'+(top+height)+'" text-anchor="end">0</text>';
        }
        for(let i=0;i<days;i++){
            if(days===30 && ![0,6,12,18,24,29].includes(i))continue;
            if(days===7 && chart.clientWidth<310 && i%2!==0) continue;
            content+='<text x="'+x(i)+'" y="'+(h-5)+'" text-anchor="middle">'+short.format(plusDay(i+1-days))+'</text>';
        }
        graph.innerHTML='<g fill="var(--muted)" font-size="15" font-family="Chakra, sans-serif">'+content+'</g>'+series.map((values,k)=>{
            const a=values.slice(-days), color=k?'var(--second)':'var(--ink)';
            const floor=10+k*(height+10)+height;
            const y=n=>floor-n*height/caps[k];
            let path='M'+x(0)+' '+y(a[0]);
            a.slice(1).forEach((n,i)=>{
                const mid=(x(i)+x(i+1))/2;
                path+=' C'+mid+' '+y(a[i])+' '+mid+' '+y(n)+' '+x(i+1)+' '+y(n);
            });
            return '<defs><linearGradient id="area'+k+'" x2="0" y2="1"><stop stop-color="'+color+'" stop-opacity=".32"/><stop offset="1" stop-color="'+color+'" stop-opacity=".01"/></linearGradient></defs>'+
                '<circle class="spark" fill="'+color+'" r="4" data-levels="'+a.map(y).join(',')+'"/><path d="'+path+' V'+floor+' H48 Z" fill="url(#area'+k+')"/><path class="curve" d="'+path+'" fill="none" pathLength="1" stroke="'+color+'" stroke-width="2.6"/>'+
                a.map((n,i)=>days===7||i===days-1?'<circle cx="'+x(i)+'" cy="'+y(n)+'" r="3.1" fill="var(--panel)" stroke="'+color+'" stroke-width="2"/>':'').join('');
        }).join('')+'<path id="cursor" stroke="#92bdeb" stroke-dasharray="4 3"/>';
        chartDay=-1;
        trendReading(days-1);
    }
    if(chart){
    new ResizeObserver(()=>{if(series.length)plot();}).observe(chart);
    setInterval(()=>{
        if(!document.hidden && chart.clientWidth && tip.hidden){
            trendReading((chartDay+1)%days);
        }
    },5500);
    function inspect(i){
        hover=Math.max(0,Math.min(i,days-1));
        const ratio=hover/(days-1);
        tip.textContent=short.format(plusDay(1-days+hover))+'\n简历投递 '+series[0].at(hover-days)+'\n新增岗位 '+series[1].at(hover-days);
        tip.style.left=ratio>.5?'8%':'48%';
        tip.hidden=false;
        trendReading(hover);
    }
    chart.onpointermove=e=>inspect(Math.round(((e.clientX-chart.getBoundingClientRect().left)/chart.clientWidth*400-48)/334*(days-1)));
    chart.onfocus=()=>inspect(days-1);
    chart.onkeydown=e=>{if(['ArrowLeft','ArrowRight'].includes(e.key)){e.preventDefault();inspect(hover+(e.key==='ArrowLeft'?-1:1));}};
    chart.onblur=chart.onpointerleave=()=>{tip.hidden=true;trendReading(days-1);};
    all('[data-days]').forEach(el=>el.onclick=()=>{
        days=Number(el.dataset.days);
        all('[data-days]').forEach(b=>b.setAttribute('aria-pressed',String(el===b)));
        plot();
    });
    }
    function copy(a,b){
        return '<div class="copy"><p>'+a+'</p>'+(b?'<small>'+b+'</small>':'')+'</div>';
    }
    // 使用两组完全相同的行，CSS 连续向上移动。日期和统计范围变化时刷新两组，避免新旧条目混排。
    function repeat(items,cls){
        return '<div class="'+cls+'">'+items+'</div><div class="'+cls+'" aria-hidden="true">'+items+'</div>';
    }
    // 只对实际显示过的列表推进进度。同一地区跨页共享“下一条”游标，隐藏面板不消耗记录。
    const cursors=new Map();
    const playingLists=new Map();
    function saveLists(){
        for(const record of playingLists.values()){
            const {anim,key,step,visible,start,count}=record;
            const played=Number(anim.currentTime)||0;
            // 不把刚露头的行算成读完；手动快速切页也不跳过一整组。
            if(played>=1400){
                const settled=Math.floor((played-1400)/step);
                cursors.set(key,(start+visible+settled)%count);
            }
            anim.cancel();
        }
        playingLists.clear();
    }
    function stream(id,data,visible,seconds,draw){
        const view=$(id);
        const track=view.firstElementChild||view.appendChild(document.createElement('div'));
        track.className='stream';
        const key=scope+'/'+id;
        const start=(cursors.get(key)||0)%data.length;
        const items=data.map((_,i)=>{
            const n=(start+i)%data.length;
            return draw(data[n],n).replace('<div ', '<div data-record="'+n+'" ');
        }).join('');
        track.innerHTML=repeat(items,'stream-group');
        if(view.closest('[hidden]'))return;
        track.style.setProperty('--span',200*data.length/visible+'%');
        const frames=[];
        for(let i=0;i<data.length;i++){
            const transform='translateY('+(-50*i/data.length)+'%)';
            frames.push({offset:i/data.length,transform},{offset:(i+.74)/data.length,transform,easing:'ease-in-out'});
        }
        frames.push({offset:1,transform:'translateY(-50%)'});
        const anim=track.animate(frames,{duration:seconds*data.length*1000,iterations:Infinity});
        if(document.hidden)anim.pause();
        playingLists.set(view,{anim,key,step:seconds*1000,visible,start,count:data.length});
    }
    function calendar(){
        saveLists();
        model.calendar(scene,scope);
    }
    // 地图底层在尺寸或指标变化时重绘，动态图层单独限帧，保持展厅长时运行占用可控。
    const atlas=$('atlas'), W=900, H=650, tau=Math.PI*2;
    const base=$('base').getContext('2d'), light=$('light').getContext('2d');
    const outline=new Path2D();
    const edges=new Map();
    const project=([x,y])=>{
        const v=(y-484)/27034;
        return [445+((x-594)/17685-.5)*693*(.93+v*.14)+(v-.5)*68,68+v*507];
    };
    // 共享边界只算内部分隔线，外缘单独做发光和分层描边。
    areas.forEach(a=>{
        a.shape=new Path2D();
        a.rings.forEach(points=>{
            const ring=points.map(project);
            ring.forEach(([x,y],i)=>{
                if (!i) return a.shape.moveTo(x,y);
                a.shape.lineTo(x,y);
                const key=[points[i-1].join(','),points[i].join(',')].sort().join('/');
                if(edges.has(key)) edges.delete(key);
                else edges.set(key,[ring[i-1],ring[i]]);
            });
            a.shape.closePath();
        });
    });
    edges.forEach(([a,b])=>{outline.moveTo(...a);outline.lineTo(...b);});
    function circle(c,x,y,r,color,weight=1,scale=1){
        c.beginPath();c.ellipse(x,y,r,r*scale,0,0,tau);
        c.lineWidth=weight;c.strokeStyle=color;c.stroke();
    }
    function glow(c,x,y,r,rgb,power){
        const g=c.createRadialGradient(x,y,0,x,y,r);
        g.addColorStop(0,'rgba('+rgb+','+power+')');
        g.addColorStop(1,'rgba('+rgb+',0)');
        c.fillStyle=g;c.fillRect(x-r,y-r,2*r,2*r);
    }
    function stroke(c,path,color,w){
        c.strokeStyle=color;c.lineWidth=w;c.stroke(path);
    }
    function line(c,x1,y1,x2,y2,color,w){
        c.beginPath();c.moveTo(x1,y1);c.lineTo(x2,y2);
        c.strokeStyle=color;c.lineWidth=w;c.stroke();
    }
    let terrain=null,projected=null;
    function degrade(){
        terrain=null;stopFilm();
        $('mesh').hidden=true;
        document.body.dataset.renderer='canvas';
        if(scene==='blue')chooseScene('blue',true);
    }
    try{
        if(window.createTerrain){
            terrain=window.createTerrain({canvas:$('mesh'),areas,project,base,fallback:degrade});
        }
    }catch(_){terrain=null;}
    function drawMap(){
        if(scene!=='blue') return effects.drawBase(mode);
        const c=base;
        c.clearRect(0,0,W,H);
        let seed=52931;
        const rnd=()=>((seed=seed*16807%2147483647)/2147483647);
        // 绘制等轴网格、轨道和刻度盘。深色底层比高亮投影更靠下。
        c.save();
        c.translate(444,359);
        c.scale(1,.663);
        const haze=c.createRadialGradient(0,0,60,0,0,468);
        haze.addColorStop(0,'#1262b977');haze.addColorStop(.72,'#0071dd29');haze.addColorStop(1,'#00397200');
        c.fillStyle=haze;c.fillRect(-470,-470,940,940);
        for(let i=-12;i<=12;i++){
            const v=i*33;
            const extent=Math.sqrt(425*425-v*v);
            line(c,v,-extent,v,extent,'#57b3ff17',.8);
            line(c,-extent,v,extent,v,'#57b3ff17',.8);
        }
        for(const r of [264,303,343,380,389,419])circle(c,0,0,r,'#3a9df052',1.1);
        for(let i=0;i<240;i++){
            c.rotate(tau/240);
            line(c,393,0,i%10?398:410,0,i%10?'#499ff58c':'#84deffcc',i%10?1:2);
        }
        c.setLineDash([52,7,4,7,8,76]);
        circle(c,0,0,382,'#2683f383',4);
        c.restore();
        for(let i=0;i<540;i++){
            const x=rnd()*900,y=rnd()*650;
            c.fillStyle='rgba(100,202,255,'+rnd()*.57+')';
            c.fillRect(x,y,1+rnd()*1.5,1.5);
        }
        if(terrain)terrain.begin(stage.eco);
        // 厚度、底部冷光和外缘光带分层绘制，区界不重复挤出。
        c.save();
        c.translate(0,37);
        c.shadowColor='#007dff';c.shadowBlur=24;
        stroke(c,outline,'#117bff',5);
        c.shadowBlur=0;
        stroke(c,outline,'#51e7ff',1.3);
        c.restore();
        for(let depth=33;depth>=1;depth--){
            c.save();c.translate(0,depth);
            stroke(c,outline,depth===31?'#49cfff':depth===23?'#266ded':depth===7?'#358cd6':'hsl(215,95%,'+(12+(33-depth)*.76)+'%)',2.1);
            c.restore();
        }
        const max=Math.max(1,...areas.map(a=>a[mode]));
        areas.forEach((a,i)=>{
            c.save();
            c.clip(a.shape);
            const intensity=a[mode]/max;
            const g=c.createLinearGradient(a.x-46,a.y-105,a.x+46,a.y+125);
            g.addColorStop(0,'hsl('+(214-28*intensity)+',84%,'+(28+16*intensity)+'%)');
            g.addColorStop(.95,'hsl('+(219-21*intensity)+',94%,'+(15+16*intensity)+'%)');
            c.fillStyle=g;c.fillRect(0,0,W,H);
            glow(c,a.x,a.y,94,'8,233,255',.18+.45*intensity);
            c.shadowColor='#31dfff';c.shadowBlur=14;
            stroke(c,a.shape,'#60eaff8a',4);
            c.shadowBlur=0;
            // 细小光点和网格模拟城市灯光，不表达街道、企业坐标或个人位置。
            for(let y=32;y<595;y+=5)for(let x=62;x<845;x+=6){
                if(Math.abs(x-a.x)>250 || Math.abs(y-a.y)>210)continue;
                c.fillStyle='rgba(107,226,255,'+(.09+rnd()*.31)+')';
                c.fillRect(x+y%2*3,y,1.35,1);
            }
            for(let j=0;j<62;j++){
                let x=a.x+(rnd()-.5)*245,y=a.y+(rnd()-.5)*180;
                const angle=rnd()*tau;
                c.beginPath();c.moveTo(x,y);
                for(let k=0;k<10;k++){
                    x+=Math.cos(angle+k*.08)*6+rnd()*4-2;
                    y+=Math.sin(angle+k*.08)*4+rnd()*4-2;
                    c.lineTo(x,y);
                }
                c.lineWidth=.7;c.strokeStyle='#60bcff3b';c.stroke();
            }
            for(let j=0;j<700;j++){
                const angle=rnd()*tau,r=Math.pow(rnd(),1.6)*112;
                c.fillStyle=rnd()<.22?'#ffefc2a8':'#9cfcff95';
                c.fillRect(a.x+Math.cos(angle)*r,a.y+Math.sin(angle)*r*.68,1+rnd()*1.5,1);
            }
            c.restore();
            stroke(c,a.shape,'#66defdcc',1.26);
        });
        stroke(c,outline,'#96f6ff',1.85);
        if(!stage.eco){
            c.save();
            c.strokeStyle='#dbffff44';c.lineWidth=1.2;
            // 地形纹理为示意装饰，仅在尺寸或指标变化时重建。
            for(const a of areas){
                c.save();c.clip(a.shape);
                for(let i=0;i<14;i++){
                    c.beginPath();
                    for(let n=0;n<=100;n++){
                        const u=n*tau/100, r=(11+10*i)*(1+.13*Math.sin(5*u+i*.21)+.11*Math.cos(3*u));
                        c.lineTo(a.x+r*Math.cos(u),a.y+.61*r*Math.sin(u));
                    }
                    c.stroke();
                }
                c.restore();
            }
            c.restore();
        }
        if(terrain)terrain.finish();
    }
    const hub=areas.find(a=>a.name==='麒麟区');
    const effects=createBoardScenes({base,light,areas,hub,outline,glow,line,circle,stroke,choose:chooseScene,pages:model.scenes});
    // 直接沿用菜单顺序，启动从第一屏开始，末屏后回到第一屏。手动换主题即退出展播，不影响地图动效。
    const itinerary=all('#scenes [data-scene]').map(item=>item.dataset.scene);
    let tour=false, deadline=0;
    function tourLabel(){
        const button=$('tour');
        document.body.classList.toggle('touring',tour);
        document.documentElement.style.setProperty('--remaining',String(Math.min(1,Math.max(0,deadline-performance.now())/30000)));
        button.setAttribute('aria-pressed',String(tour));
        button.textContent=tour?'停止展播 · '+Math.ceil(Math.max(0,deadline-performance.now())/1000)+'s':'自动展播';
    }
    function tourTick(){
        if(!tour || document.hidden)return;
        if(performance.now()>=deadline){
            const next=itinerary[(itinerary.indexOf(scene)+1)%itinerary.length];
            deadline=performance.now()+30000;
            chooseScene(next,true);
        }
        tourLabel();
    }
    $('tour').onclick=()=>{
        if(tour){
            tour=false;
            tourLabel();
            return;
        }
        tour=true;
        chooseScene(itinerary[0],true);
        deadline=performance.now()+30000;
        tourLabel();
    };
    setInterval(tourTick,250);
    // 正常导航优先于动画。单幕只占开场的几秒，手动展映支持完整三幕；节能模式不启动。
    const filmButton=$('reel');
    let film=null;
    function stopFilm(){
        if(!film)return;
        film=null;
        terrain?.releaseCloud();
        document.body.classList.remove('film');
        $('mesh').hidden=scene!=='blue'||!terrain;
        filmButton.textContent='三幕回放';
        filmButton.setAttribute('aria-pressed','false');
        projected=null;
    }
    function startFilm(part){
        stopFilm();
        if(stage.eco||!window.createBoardFilm||document.hidden||part<0)return;
        const render=createBoardFilm(light,areas,fmt);
        film={render,part,start:performance.now()};
        document.body.classList.add('film');
        $('mesh').hidden=!terrain;
        filmButton.setAttribute('aria-pressed','true');
        filmButton.textContent='返回地图';
    }
    function paintFilm(){
        if(!film)return false;
        const seconds=(performance.now()-film.start)/1000;
        const allParts=film.part===3;
        if(seconds>=(allParts?27:5.4)){
            stopFilm();
            return false;
        }
        const position=allParts?seconds:film.part*9+seconds*1.29;
        try{
            film.render(position,terrain,model.filmData(scope),areas);
            return true;
        }catch(error){
            // 渲染不可用时回到可操作的地图，图表、列表和定时器不受影响。
            stopFilm();
            return false;
        }
    }
    filmButton.onclick=()=>{
        if(film)stopFilm();
        else{
            if(tour){deadline=performance.now()+30000;tourLabel();}
            startFilm(3);
        }
    };
    function chooseScene(name,automatic=false){
        stopFilm();
        const first=!document.body.dataset.theme;
        const old=first||stage.eco?[]:stage.points();
        if(!automatic)tour=false;
        tourLabel();
        scene=name;
        mode=currentModes[name]||model.switches[name][0];
        effects.apply(name);
        updatePanels();
        pins.forEach((pin,i)=>{
            const p=effects.pin(areas[i],i);
            pin.style.left=p.x/W*100+'%';
            pin.style.top=p.y/H*100+'%';
        });
        $('mesh').hidden=scene!=='blue'||!terrain;
        document.body.dataset.renderer=scene==='blue' && terrain?'webgl':'canvas';
        raisedAt=elapsed-1000;
        resize();
        selectArea(scope<0?selected:scope);
        stage.play(old,automatic,first);
        if(first||automatic||name==='orbit'||name==='radar')startFilm(['blue','radar','orbit'].indexOf(name));
    }
    const pins=areas.map((a,i)=>{
        const button=document.createElement('button');
        button.className='pin';button.textContent=a.name;
        button.onclick=()=>filter(i);
        $('pins').append(button);
        return button;
    });
    function selectArea(index){
        const next=(index+areas.length)%areas.length;
        if (next!==selected) {
            raisedAt=elapsed;
            selected=next;
        }
        untilArea=elapsed+10000;
        const a=areas[selected];
        pins.forEach((pin,i)=>{
            pin.setAttribute('aria-pressed',String(i===selected));
            pin.dataset.count=fmt(areas[i][mode]);
            pin.title=areas[i].name+' · '+model.labels[mode]+' '+fmt(areas[i][mode]);
            pin.setAttribute('aria-label',areas[i].name);
        });
        $('scopeState').textContent=scope<0?'巡览':'锁定';
        if(live){
            model.showDistrict(a,mode);
            drawLight(elapsed);
            return;
        }
        $('district').innerHTML='<strong>'+marker+a.name+'</strong>'+
            [[model.labels[mode],fmt(a[mode])],...(scene==='pulse'?[['参会企业',fmt(a.booths)],['面试人数',fmt(a.interviews)]]:scene==='ice'?[['已回访',fmt(a.verified)],['招聘会',fmt(a.fairs)+' 场']]:[[mode==='today'?'面试邀请':'今日投递',fmt(mode==='today'?a.invites:a.today)],['平均月薪','¥'+fmt(a.pay)]])].map(([label,val])=>
                '<div><small>'+label+'</small><b>'+val+'</b></div>').join('');
        drawLight(elapsed);
    }
    $('prev').onclick=()=>filter((selected+8)%9);
    $('next').onclick=()=>filter((selected+1)%9);
    all('[data-mode]').forEach(el=>el.onclick=()=>{
        all('[data-mode]').forEach(b=>b.setAttribute('aria-pressed',String(b===el)));
        stopFilm();mode=el.dataset.mode;
        currentModes[scene]=mode;
        if(live||scene==='radar')updatePanels();
        drawMap();selectArea(selected);
    });
    // 选中区县随轮播抬升。侧壁按投影轮廓挤出，顶面沿用底图纹理，避免逐帧重建点阵。
    let raisedAt = -1500;
    function raise(c,area,t){
        const phase=Math.min(1,(elapsed-raisedAt)/850);
        const lift=(20+3*Math.sin(1.9*t))*(1-(1-phase)**3);
        area.lift=lift;
        c.save();
        c.fillStyle='#021535';
        c.shadowBlur=16;c.shadowColor='#010915';
        c.fill(area.shape);
        c.shadowBlur=0;
        for(let z=0;z<lift;z+=3){
            c.save();
            c.translate(0,-z);
            c.fillStyle='hsl(207,93%,'+(15+z*.95)+'%)';
            c.fill(area.shape);
            if(z===3 || z===12)stroke(c,area.shape,z===3?'#3da7fa':'#65e6ff',1.5);
            c.restore();
        }
        c.translate(0,-lift);
        c.save();
        c.clip(area.shape);
        c.drawImage(base.canvas,0,0,W,H);
        const shine=c.createLinearGradient(area.x-110,area.y-90,area.x+30,area.y+70);
        shine.addColorStop(0,'#ffab3375');
        shine.addColorStop(.56,'#ffda762d');
        shine.addColorStop(1,'#ffaa3263');
        c.fillStyle=shine;c.fill(area.shape);
        c.restore();
        c.shadowColor='#ffbc57';c.shadowBlur=10;
        stroke(c,area.shape,'#ffce73',3);
        c.shadowBlur=0;
        stroke(c,area.shape,'#fff6c2',1.05);
        // 侧光沿顶面轮廓移动，保留地名和连接线的清晰度。
        c.shadowColor='#ffd377';c.shadowBlur=8;
        c.setLineDash([46,195]);c.lineDashOffset=-t*72;
        stroke(c,area.shape,'#fffde5',3);
        c.restore();
    }

    // 每条二次曲线的起点固定为麒麟区，末端跟随区县抬升。控制点错开，避免南北线路重叠。
    const bends = {
        '沾益区':[-42,-28], '会泽县':[-80,-60], '宣威市':[12,-65], '富源县':[0,-94],
        '罗平县':[46,-68], '师宗县':[94,-15], '陆良县':[-72,-9], '马龙区':[-18,-68]
    };
    function transmit(c,origin,destination,i,t){
        const x0=origin.x,y0=origin.y-origin.lift,x2=destination.x,y2=destination.y-destination.lift;
        const [dx,dy]=bends[destination.name];
        const x1=(x0+x2)*.5+dx,y1=Math.min(y0,y2)+dy;
        const active=i===selected;
        const warm=active || (selected===0 && i%2===0);
        const rgb=warm?'255,190,71':'46,228,255';
        c.save();
        c.beginPath();c.moveTo(x0,y0);c.quadraticCurveTo(x1,y1,x2,y2);
        c.strokeStyle='rgba('+rgb+',.17)';c.lineWidth=5;c.stroke();
        c.strokeStyle=warm?'#ffde80e6':'#89faffcc';c.lineWidth=active?2.5:1.5;c.stroke();
        // 先发射亮点，再让尾迹完整抵达终点，最后扩散一圈接收波。
        const phase=t%3.2/3.2*1.46;
        const tail=Math.max(0,phase-.33),head=Math.min(1,phase);
        const at=u=>[(1-u)**2*x0+2*(1-u)*u*x1+u*u*x2,(1-u)**2*y0+2*(1-u)*u*y1+u*u*y2];
        c.globalCompositeOperation='lighter';
        if(tail<head){
            const [sx,sy]=at(tail),[ex,ey]=at(head);
            const color=c.createLinearGradient(sx,sy,ex,ey);
            color.addColorStop(0,'rgba('+rgb+',0)');
            color.addColorStop(.72,'rgba('+rgb+',.84)');
            color.addColorStop(1,'#fff');
            const control=(a,b,d)=>(head-tail)*((1-tail)*(b-a)+tail*(d-b));
            c.beginPath();c.moveTo(sx,sy);
            c.quadraticCurveTo(sx+control(x0,x1,x2),sy+control(y0,y1,y2),ex,ey);
            c.strokeStyle=color;c.lineCap='round';
            c.globalAlpha=.25;c.lineWidth=8;c.stroke();
            c.globalAlpha=1;c.lineWidth=3.1;c.stroke();
            if(!stage.eco)for(let j=1;j<=9;j++){
                const u=head-j*.026;
                if(u<=0)break;
                const [x,y]=at(u);
                c.globalAlpha=1-j/10;
                circle(c,x+Math.sin(t*7+j)*j*.85,y+Math.cos(j+t*5)*j*.85,1.6,'#bdffff',1.6);
            }
            c.globalAlpha=1;
            glow(c,ex,ey,15,rgb,.9);
            circle(c,ex,ey,2,'#fff',2.7);
        }
        if(phase>1){
            const end=(phase-1)/.46;
            glow(c,x2,y2,25,rgb,.9*(1-end));
            circle(c,x2,y2,10+29*end,'rgba('+rgb+','+(1-end)+')',2.3,.56);
        }
        c.restore();
    }
    function drawLight(ms){
        const c=light,t=ms/1000;
        c.clearRect(0,0,W,H);
        if(paintFilm())return;
        areas.forEach(a=>a.lift=0);
        if(scene!=='blue') return effects.frame(c,t,selected,!stage.eco);
        if(!stage.eco){
            c.save();c.translate(444,359);c.scale(1,.663);
            for(let i=0;i<3;i++){
                c.rotate(t*(i===1?-.126:.075));
                c.setLineDash([35+i*8,14,4,8,65,18,2,5]);
                circle(c,0,0,352+i*31,i===1?'#68e9ff99':'#449aff77',i===1?2.4:1.2);
            }
            c.restore();
        }
        c.save();c.translate(444,359);c.scale(1,.663);c.rotate(t*.12);
        for(let i=0;i<4;i++){
            c.rotate(tau/4);c.beginPath();c.arc(0,0,389,0,.44);
            c.lineWidth=2.8;c.strokeStyle='#44ccffbc';c.stroke();
            glow(c,389,0,20,'47,199,255',.67);
            circle(c,389,0,2.4,'#afffff',2);
        }
        c.restore();
        const active=areas[selected];
        if(terrain){
            try{
                const positions=terrain.render(t,selected,1-(1-Math.min(1,(ms-raisedAt)/850))**3);
                if(positions){
                    projected=positions;
                }
            }catch(_){degrade();return;}
        }else{
            raise(c,active,t);

        }
        const points=terrain&&projected?projected:areas;
        const origin=points[0];
        // 每次只强调两条联动线，麒麟区固定为信号源。
        const group=Math.floor(t/3.2)%4;
        points.forEach((p,i)=>{
            if(i>0&&(i-1)%4===group)transmit(c,origin,{...p,name:areas[i].name},i,t);
        });
        const highest=Math.max(1,...areas.map(z=>z[mode]));
        areas.forEach((a,i)=>{
            const on=a===hub;
            const color=on?'255,192,79':'65,248,255';
            const peak=22+64*a[mode]/highest+(on?18:0);
            const pos=points[i];
            // 地标跟随相机，地名按钮固定在屏幕锚点。引导线吸收投影误差，避免指针追逐文字。
            line(c,pos.x,pos.y-pos.lift,a.x+a.dx,a.y+a.dy,'rgba('+color+',.74)',1.2);
            c.save();c.translate(pos.x,pos.y-pos.lift);
            for(let j=0;j<2;j++){
                const p=(t*.48+i*.28+j*.5)%1;
                circle(c,0,0,7+p*(on?40:25),'rgba('+color+','+(1-p)*.95+')',1.4,.54);
            }
            const beam=c.createLinearGradient(0,0,0,-peak);
            beam.addColorStop(0,'rgba('+color+',.85)');
            beam.addColorStop(1,'rgba('+color+',0)');
            c.fillStyle=beam;
            c.beginPath();c.moveTo(-5,0);c.lineTo(-12,-peak);c.lineTo(12,-peak);c.lineTo(5,0);c.fill();
            line(c,0,0,0,-peak,beam,2.6);
            glow(c,0,0,on?26:17,color,1);
            circle(c,0,0,on?13:8,'rgb('+color+')',2.2,.67);
            circle(c,0,0,on?4:2.6,'#fff',3.7);
            c.restore();
        });
    }
    // 根据实际画布像素做命中检测，缩放后点击轮廓与点击地名效果相同。
    const overlay=$('light');
    function hit(e){
        const rect=overlay.getBoundingClientRect();
        const x=(e.clientX-rect.left)*overlay.width/rect.width;
        const y=(e.clientY-rect.top)*overlay.height/rect.height;
        const active=areas[selected];
        if(scene==='blue'&&terrain)return terrain.hit(x*W/overlay.width,y*H/overlay.height);
        const index=effects.hit(x*W/overlay.width,y*H/overlay.height);
        if(index!==-1 || scene==='orbit') return index;
        if(light.isPointInPath(active.shape,x,y+active.lift*overlay.height/H)) return selected;
        return areas.findIndex(a=>light.isPointInPath(a.shape,x,y));
    }
    overlay.onpointermove=e=>overlay.style.cursor=film||hit(e)<0?'default':'pointer';
    overlay.onclick=e=>{
        if(film){stopFilm();return;}
        const i=hit(e);
        if(i>=0) filter(i);
    };
    function resize(){
        if(!atlas.clientWidth||!atlas.clientHeight)return;
        const ratio=stage.eco?Math.min(1.15,devicePixelRatio,1050/atlas.clientWidth):
            Math.min(2,Math.max(1.5,devicePixelRatio),2160/atlas.clientWidth);
        for(const ctx of [base,light]){
            ctx.canvas.width=Math.round(atlas.clientWidth*ratio);
            ctx.canvas.height=Math.round(atlas.clientHeight*ratio);
            ctx.setTransform(ctx.canvas.width/W,0,0,ctx.canvas.height/H,0,0);
        }
        if(document.body.dataset.theme){drawMap();drawLight(elapsed);}
    }
    stage.listen(()=>{stopFilm();resize();});
    new ResizeObserver(resize).observe(atlas);
    // 自动展播忽略上次停留位置及链接中的页面选择；普通链接仍可直达指定页面。
    if(new URLSearchParams(location.search).get('tour')==='1')$('tour').click();
    else chooseScene(effects.initial());
    if(live)model.start(()=>{
        updatePanels();
        drawMap();selectArea(selected);
    });
    clock();setInterval(clock,1000);

    // 所有效果共用一个绘制循环，仅在页面可见时运行。
    let last=0,request=0,hiddenAt=0,frameMs=18;
    function fps(){
        if(stage.eco)return 20;
        return frameMs>38?24:frameMs>21?30:60;
    }
    function animate(now){
        request=requestAnimationFrame(animate);
        if(now-last<1000/fps()-1)return;
        const began=performance.now();
        // 六个页面共用同一播放速度，切回前台时限制首帧步长。
        elapsed+=last?Math.min(150,now-last):35;
        last=now;
        if(!film&&scope<0&&elapsed>=untilArea)selectArea(selected+1);
        if(!live&&elapsed>=untilDegree){showDegree((degree+1)%degrees.length);untilDegree=elapsed+4200;}
        drawLight(elapsed);
        stage.paint(now);
        frameMs=frameMs*.95+(performance.now()-began)*.05;
    }
    function resume(){
        cancelAnimationFrame(request);last=0;
        if(document.hidden){stopFilm();hiddenAt=performance.now();}
        else if(hiddenAt && tour){deadline+=performance.now()-hiddenAt;hiddenAt=0;}
        document.body.classList.toggle('sleeping',document.hidden);
        for(const {anim} of playingLists.values())document.hidden?anim.pause():anim.play();
        if(!document.hidden) request=requestAnimationFrame(animate);
    }
    document.addEventListener('visibilitychange',resume);
    if(!document.fullscreenEnabled) $('full').hidden=true;
    $('full').onclick=async()=>{
        try {
            if(document.fullscreenElement) await document.exitFullscreen();
            else await document.documentElement.requestFullscreen();
        } catch { $('full').title='请按 F11 进入全屏'; }
    };
    document.addEventListener('fullscreenchange',()=>{
        const label=document.fullscreenElement?'退出全屏':'全屏';
        $('full').title=label;$('full').setAttribute('aria-label',label);
    });
    resume();
})();