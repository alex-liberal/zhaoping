// 展厅环境和临时光效独立于数据。全部高耗费效果在节能模式下停止并释放临时画布。
function createShowStage(){
    const $=id=>document.getElementById(id),body=document.body;
    const button=$('eco'),overlay=$('passage');
    const storageKey='zhida-board-energy';
    let eco=Boolean((navigator.deviceMemory && navigator.deviceMemory<=4)||navigator.hardwareConcurrency<=4||navigator.connection?.saveData);
    try{
        const saved=localStorage.getItem(storageKey);
        if(saved==='on'||saved==='off')eco=saved==='on';
    }catch{}
    let ctx,burst=null,idleTimer,watchdog;
    const point=el=>{
        const box=el.getBoundingClientRect();
        return [box.left+box.width/2,box.top+box.height/2];
    };
    const points=()=>[...document.querySelectorAll('.pin')].map(point);
    const tint=()=>body.style.getPropertyValue('--ink');
    const density=()=>Math.min(1.5,1800/innerWidth,devicePixelRatio);
    const tau=Math.PI*2;
    // 亮窗、山脊与两股汇流线组成珠江源意象。使用本地矢量线稿，不加载远程图像。
    const city=document.querySelector('.skyline');
    let windows='';
    for(const [x,y,w] of [[34,82,15],[62,52,20],[137,64,58],[698,50,18],[653,72,14],[760,76,18],[803,62,11]]){
        for(let u=x;u<x+w;u+=5)for(let v=y;v<104;v+=8){
            if((u*v)%13<5)windows+='<rect x="'+u+'" y="'+v+'" width="2" height="3"/>';
        }
    }
    city.insertAdjacentHTML('beforeend','<g class="lit-city">'+windows+
        '<path d="M0 72 45 47 81 59 122 23 213 80 302 76 400 93 451 70 537 89 625 72 700 84 758 31 790 48 830 26 900 69 M155 108V72h25v36M167 17V0M146 36h42 M130 60h76"/>'+
        '<path d="M1 126 Q117 94 221 118 T433 106 T678 120 T900 109 M0 109 Q130 137 251 114 T529 113 T900 117"/></g>');
    function stop(){
        burst=null;
        clearTimeout(watchdog);
        overlay.hidden=true;
        overlay.width=overlay.height=1;
    }
    function start(params){
        if(eco||document.hidden)return;
        const scale=density();
        overlay.width=innerWidth*scale;
        overlay.height=innerHeight*scale;
        ctx=overlay.getContext('2d');
        ctx.scale(scale,scale);
        overlay.hidden=false;
        burst={...params,start:performance.now(),color:tint()};
        clearTimeout(watchdog);
        watchdog=setTimeout(stop,params.duration+350);
    }
    function play(old,automatic,first){
        if(eco)return;
        const duration=first?2400:automatic?1480:420;
        const targets=points();
        const origin=point($('atlas'));
        const from=first?targets.map(()=>origin):old;
        const particles=[];
        const theme=body.dataset.theme;
        for(let k=0;k<targets.length;k++){
            for(let j=0;j<(first||automatic?44:12);j++){
                const angle=(k*37+j*137)*Math.PI/180;
                const d=(.027+j%10*.007)*Math.min(innerWidth,innerHeight);
                const band=k/8;
                let dx=d*Math.cos(angle),dy=d*Math.sin(angle);
                if(automatic){
                    // 归拢、升起、扫过、扩散四种轨迹随目标页面变化。
                    if(theme==='orbit'){dx+=origin[0]-from[k][0];dy+=origin[1]-from[k][1];}
                    if(theme==='gold')dy+=innerHeight*.17;
                    if(theme==='pulse')dx+=(band-.5)*innerWidth*.22;
                    if(theme==='ice'){dx*=2;dy*=2;}
                    if(theme==='radar')dy-=Math.sin(band*Math.PI)*innerHeight*.18;
                    if(theme==='blue')dy-=innerHeight*.12;
                }
                particles.push({from:from[k],to:targets[k],dx,dy,lag:(j%8)*.022});
            }
        }
        start({particles,duration});
        const ease='cubic-bezier(.19,.74,.2,1)';
        for(const [i,el] of [...document.querySelectorAll('.panel:not([hidden]),.map,#metrics,.focus,.show')].entries()){
            // 动画作用于外框，不改变表内数值和可点击位置的坐标计算。
            const sign=point(el)[0]<innerWidth/2?-1:1;
            const move=el.classList.contains('map')?'scale(.91) translateY(4%)':'translateX('+sign*.96+'rem)';
            el.animate([{opacity:.1,transform:move},{opacity:1,transform:'none'}],
                {duration:duration*.62,delay:(i%5)*duration*.06,easing:ease,fill:'backwards'});
        }
        if(first){
            document.querySelector('.mast').animate([{opacity:0,filter:'blur(8px)'},{opacity:1,filter:'none'}],{duration:820});
            for(const [i,pin] of [...document.querySelectorAll('.pin')].entries()){
                pin.animate([{opacity:0},{opacity:1}],{duration:360,delay:480+i*105,fill:'backwards'});
            }
        }
    }
    function link(index){
        if(eco || innerWidth<760)return;
        const from=points()[index],box=$('atlas').getBoundingClientRect();
        const ends=[];
        for(const el of document.querySelectorAll('.panel:not([hidden])')){
            const target=el.getBoundingClientRect();
            const left=target.right<box.left+20;
            if(!left && target.left<box.right-20)continue;
            const dest=[left?target.right:target.left,target.top+target.height/2];
            if(dest[1]<0||dest[1]>innerHeight)continue;
            ends.push(dest);
            el.animate([{borderColor:tint(),boxShadow:'inset 0 0 16px '+tint()+'55'},{borderColor:'var(--rule)'}],
                {delay:340,duration:550});
        }
        if(ends.length)start({from,ends,duration:830});
    }
    function paint(now){
        if(!burst||eco)return;
        const b=burst,t=Math.max(0,(now-b.start)/b.duration);
        if(t>=1)return stop();
        ctx.clearRect(0,0,innerWidth,innerHeight);
        ctx.fillStyle=b.color;
        if(b.particles){
            for(const p of b.particles){
                const u=Math.max(0,Math.min(1,(t-p.lag)/.84)),s=u*u*(3-2*u),wave=Math.sin(u*Math.PI);
                if(!wave)continue;
                ctx.globalAlpha=.78*wave;
                const x=p.from[0]*(1-s)+p.to[0]*s+p.dx*wave;
                const y=p.from[1]*(1-s)+p.to[1]*s+p.dy*wave;
                ctx.fillRect(x,y,1.3+2*wave,1.3+wave);
            }
        }else{
            const [x,y]=b.from;
            for(const [tx,ty] of b.ends){
                const u=Math.min(1,t*1.65),v=1-u;
                const mx=x+(tx-x)*.45,my=ty-36;
                const px=v*v*x+2*u*v*mx+u*u*tx,py=v*v*y+2*u*v*my+u*u*ty;
                ctx.beginPath();ctx.moveTo(x,y);ctx.quadraticCurveTo(mx,my,tx,ty);
                ctx.strokeStyle=b.color;ctx.lineWidth=1.4;ctx.globalAlpha=.48*(1-t);ctx.stroke();
                ctx.globalAlpha=1-t;ctx.beginPath();ctx.arc(px,py,3.2,0,tau);ctx.fill();
            }
        }
        ctx.globalAlpha=1;
    }
    function sync(){
        body.dataset.power=eco?'eco':'max';
        button.setAttribute('aria-checked',String(eco));
        button.title=eco?'节能模式已开启，点击切换至最强效果':'当前为最强效果，点击启用节能模式';
        if(eco){
            stop();
            // 切换时也取消尚未结束的增强动画，保留列表和基础流光。
            for(const el of document.querySelectorAll('.panel,.map,#metrics,.focus,.show,.mast,.pin')){
                for(const animation of el.getAnimations())if(!animation.animationName)animation.cancel();
            }
        }
    }
    function wake(){
        clearTimeout(idleTimer);
        body.classList.remove('immersive');
        if(!document.fullscreenElement)return;
        idleTimer=setTimeout(()=>{
            if(!document.fullscreenElement||!$('scenes').hidden)return;
            body.classList.add('immersive');
        },5000);
    }
    for(const event of ['pointermove','pointerdown','keydown','focusin','fullscreenchange'])document.addEventListener(event,wake,{passive:true});
    window.addEventListener('resize',stop);
    document.addEventListener('visibilitychange',()=>{if(document.hidden)stop();});
    sync();
    return {
        points,play,paint,link,
        get eco(){return eco;},
        listen(update){
            button.onclick=()=>{
                eco=!eco;
                try{localStorage.setItem(storageKey,eco?'on':'off');}catch{}
                sync();update();
            };
        }
    };
}