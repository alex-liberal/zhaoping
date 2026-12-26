// 视觉场景只消费现有区县样本。共享同一对画布和动画时钟，切换不产生后台轮询或新动画循环。
function createBoardScenes({base,light,areas,hub,outline,glow,line,circle,stroke,choose,pages}) {
    const tau=Math.PI*2;
    // 页面名称取自业务模型。以下仅保存主色、对比色、背景、面板、地图基色和菜单图形。
    const presets = {
        blue:['#57f4ff','#899aff','#041630','#0d284a','#1679cc','M2 17Q11 0 22 11M4 21Q14 4 21 16'],
        radar:['#50ffd3','#b1ed71','#031917','#083932','#0c6b62','M12 2a10 10 0 1 0 10 10H12L19 5M6 12a6 6 0 0 0 6 6'],
        orbit:['#d4a1ff','#65cdff','#110b2b','#2e2054','#7952d9','M2 15Q1 9 15 6T18 15T2 15M9 12a3 3 0 1 0 6 0 3 3 0 1 0-6 0'],
        gold:['#ffdb85','#ff925b','#14110f','#35291f','#92521e','M4 21V11h3v10zM11 21V3h3v18zM18 21V8h3v13z'],
        ice:['#0766b4','#069487','#eaf4ff','#ffffff','#84c3ed','M1 8Q6 4 12 8T23 8M1 13Q6 9 12 13T23 13M1 18Q6 14 12 18T23 18'],
        pulse:['#ff8160','#ffd78c','#100f1d','#281e2c','#ad343c','M3 7l9-5 9 5v10l-9 5-9-5zM3 12h5l2-4 4 8 2-4h5']
    };
    let id='blue', ink, second, land, metric, max;
    const parent=document.body, menu=document.getElementById('scenes'), trigger=document.getElementById('effects');
    const slots=Object.keys(presets);
    const controls=slots.map((name,i)=>{
        const [primary,accent,bg,,,glyph]=presets[name];
        const btn=document.createElement('button');
        btn.type='button';btn.setAttribute('role','menuitemradio');btn.tabIndex=-1;
        btn.dataset.scene=name;
        btn.innerHTML='<svg aria-hidden="true" viewBox="0 0 24 24" style="color:'+primary+';background:linear-gradient(130deg,'+bg+','+accent+'42)"><path d="'+glyph+'"/></svg><span>'+pages[name][0]+'</span><span class="chosen" aria-hidden="true">✓</span>';
        btn.onclick=()=>{
            close(true);

            choose(name);
            try{localStorage.setItem('zhida-preview-scene',name);}catch{}
            if(location.hash) history.replaceState(null,'','#'+name);
        };
        btn.onkeydown=e=>{
            const k=e.key;
            const next={ArrowUp:(i+slots.length-1)%slots.length,ArrowDown:(i+1)%slots.length,Home:0,End:slots.length-1}[k];
            if(Number.isInteger(next)){e.preventDefault();controls[next].focus();}
        };
        menu.append(btn);
        return btn;
    });
    let leaveTimer, fade;
    function cancelDismiss(){
        clearTimeout(leaveTimer);
        if(fade){
            fade.onfinish=null;
            fade.cancel();
            fade=null;
        }
    }
    function dismissLater(event){
        if(event.pointerType!=='mouse'||menu.hidden)return;
        cancelDismiss();
        leaveTimer=setTimeout(()=>{
            fade=menu.animate([{opacity:1},{opacity:0}],{duration:280,easing:'ease-out',fill:'forwards'});
            fade.onfinish=()=>close(menu.contains(document.activeElement));
        },5000);
    }
    for(const element of [trigger,menu]){
        element.addEventListener('pointerleave',dismissLater);
        element.addEventListener('pointerenter',cancelDismiss);
        element.addEventListener('keydown',cancelDismiss);
    }
    function close(focus=false){
        cancelDismiss();
        menu.hidden=true;
        trigger.setAttribute('aria-expanded','false');
        if(focus)trigger.focus({preventScroll:true});
    }
    function open(){
        cancelDismiss();
        menu.hidden=false;
        trigger.setAttribute('aria-expanded','true');
        controls[slots.indexOf(id)].focus({preventScroll:true});
    }
    trigger.onclick=()=>menu.hidden?open():close(true);
    trigger.onkeydown=e=>{
        if(['ArrowDown','ArrowUp'].includes(e.key)){e.preventDefault();open();}
    };
    document.addEventListener('pointerdown',e=>{if(!trigger.parentElement.contains(e.target))close();});
    document.addEventListener('focusin',e=>{if(!trigger.parentElement.contains(e.target))close();});
    document.addEventListener('keydown',e=>{
        if(e.key==='Escape'&&!menu.hidden){e.preventDefault();close(true);}
    });
    function initial(){
        let name=location.hash.slice(1);
        if(!slots.includes(name))try{name=localStorage.getItem('zhida-preview-scene');}catch{}
        return slots.includes(name)?name:'blue';
    }
    window.addEventListener('hashchange',()=>choose(initial()));
    function apply(name){
        id=name;
        const label=pages[name][0];
        const [primary,accent,bg,panel,tint]=presets[name];
        ink=primary;second=accent;land=tint;
        parent.dataset.theme=id;
        for (const [key,value] of Object.entries({ink,second,sky:bg,panel,land})) parent.style.setProperty('--'+key,value);
        trigger.querySelector('span').textContent=label;
        trigger.setAttribute('aria-label','切换大屏页面，当前为'+label);
        controls.forEach(btn=>btn.setAttribute('aria-checked',String(btn.dataset.scene===id)));
        document.querySelector('.source').textContent=id==='orbit'?'区县关联示意':'联动示意 · 非人才流向　DataV.GeoAtlas';
    }

    // 关联图按区县大致方位排布。其余场景保留原始地图和命中区域。
    const orbital=areas.map((area,i)=>{
        if(area===hub)return {x:450,y:342,dx:0,dy:0};
        const order=[1,8,6,5,4,3,2,7].indexOf(i);
        const angle=order*tau/8-Math.PI/2;
        return {x:450+318*Math.cos(angle),y:342+218*Math.sin(angle),dx:0,dy:0};
    });
    function position(a,i){return id==='orbit'?orbital[i]:a;}
    function hit(x,y){
        if(id==='orbit')return orbital.findIndex(p=>Math.hypot(x-p.x,y-p.y)<54);
        if(id==='gold')return areas.findIndex(a=>Math.abs(a.x-x)<17 && y<=a.y && y>=a.y-towerHeight(a));
        return -1;
    }
    const fraction=a=>a[metric]/max;
    const towerHeight=a=>142*fraction(a);
    function pin(a,i){
        const p=position(a,i);
        let x=p.x+p.dx,y=p.y+p.dy;
        if(id==='gold'){
            x=a.x+(i===1?-54:i===0?32:0);
            y=a.y-towerHeight(a)-26;
        }
        return {x,y};
    }
    function disc(c,x,y,r,fill){
        c.beginPath();c.arc(x,y,r,0,tau);c.fillStyle=fill;c.fill();
    }
    function path(c,points,color){
        c.beginPath();points.forEach(([x,y],i)=>i?c.lineTo(x,y):c.moveTo(x,y));
        c.closePath();c.fillStyle=color;c.fill();
    }
    function halo(c,x,y,r,color){
        const g=c.createRadialGradient(x,y,0,x,y,r);
        g.addColorStop(0,color);g.addColorStop(1,color.slice(0,7)+'00');
        c.fillStyle=g;c.fillRect(x-r,y-r,2*r,2*r);
    }
    const city=new Path2D();
    areas.forEach(a=>city.addPath(a.shape));
    function drawBase(key){
        metric=key;
        max=Math.max(1,...areas.map(a=>a[key]));
        const c=base;
        c.clearRect(0,0,900,650);
        let seed=8357;
        const random=()=>((seed=seed*16807%2147483647)/2147483647);
        const ice=id==='ice', radar=id==='radar', gold=id==='gold';
        if(id==='orbit'){
            halo(c,315,300,300,'#973aff59');
            halo(c,638,375,253,'#244ad662');
            for(let i=0;i<760;i++)disc(c,random()*900,random()*650,random()*1.35,i%3?'#917ddd70':'#e7ebffac');
            for(const angle of [-.46,.46,0]){
                c.save();c.translate(450,342);c.rotate(angle);
                circle(c,0,0,angle?325:318,angle?'#b993ff63':'#ecb2ff91',1.2,angle ? .41 : 218/318);
                c.restore();
            }
            circle(c,450,342,273,'#9580eb50',1,.67);
            circle(c,450,342,372,'#905cff66',1,.68);
            return;
        }
        halo(c,440,353,362,land+'50');
        for(let x=30;x<900;x+=36)line(c,x,65,x,599,ink+'16',.8);
        for(let y=76;y<600;y+=36)line(c,30,y,870,y,ink+'16',.8);
        if(radar){
            c.save();c.translate(440,339);c.scale(1,.69);
            for(let i=0;i<120;i++){
                c.rotate(tau/120);
                line(c,411,0,i%5?418:434,0,ink+'b0',i%5?1:2);
            }
            c.restore();
        }
        const depth=gold?28:ice?12:6;
        for(let z=depth;z>0;z-=2){
            c.save();c.translate(0,z);
            stroke(c,outline,z===depth?ink:ice?'#71a7cc':gold?'#784218':land,3);
            c.restore();
        }
        for(const a of areas){
            const g=c.createLinearGradient(a.x-45,a.y-110,a.x+40,a.y+110);
            g.addColorStop(0,ice?'#f9ffff':land);
            g.addColorStop(1,ice?'#8fc8ed':presets[id][2]);
            c.fillStyle=g;c.fill(a.shape);
            c.globalAlpha=(ice ? .35 : .27)*fraction(a);
            c.fillStyle=ink;c.fill(a.shape);c.globalAlpha=1;
            c.save();c.clip(a.shape);
            halo(c,a.x,a.y,120,ink+'49');
            for(let i=0;i<640;i++){
                c.fillStyle=ink+(ice?'44':'66');
                c.fillRect(a.x+(random()-.5)*310,a.y+(random()-.5)*260,1.5,1.25);
            }
            c.restore();
            stroke(c,a.shape,ice?'#4583ae':ink+'c0',1.6);
        }
        stroke(c,outline,ice?'#468cc8':ink,2);
        if(id==='pulse'){
            c.save();c.clip(city);
            const grid=new Path2D();
            for(let j=0;j<44;j++)for(let k=0;k<51;k++){
                const x=35+(k+j%2*.5)*15.59,y=50+j*13.5;
                for(let n=0;n<6;n++){
                    const v=n*tau/6;
                    grid[n?'lineTo':'moveTo'](x+8*Math.sin(v),y+8*Math.cos(v));
                }
                grid.closePath();
            }
            stroke(c,grid,'#ffc59060',1);
            c.restore();
        }
        if(radar){
            for(let i=1;i<=6;i++)circle(c,440,339,68*i,ink+'6a',1,.69);
            line(c,23,339,857,339,ink+'63',1);line(c,440,51,440,627,ink+'63',1);
        }
    }

    // 分场景绘制运动层。每一帧只运行已选择的效果，避免多套动画叠加占用资源。
    function scan(c,t){
        c.save();c.translate(440,339);c.scale(1,.69);c.rotate(t*.8);
        const sweep=c.createConicGradient(0,0,0);
        sweep.addColorStop(0,'#45ffc900');sweep.addColorStop(.81,'#45ffc900');sweep.addColorStop(1,'#67ffd533');
        disc(c,0,0,408,sweep);
        line(c,0,0,409,0,'#afffe9',2.5);c.restore();
    }
    function waves(c,t){
        c.save();c.clip(city);
        for(let i=0;i<5;i++){
            const progress=(t*.16+i*.2)%1;
            c.globalAlpha=(1-progress)*.85;
            circle(c,hub.x,hub.y,progress*550,ink,2,.82);
            circle(c,hub.x,hub.y,progress*550+5,'#ffffff',4,.82);
        }
        c.restore();
    }
    function sweep(c,t){
        const x=(t*138)%1250-175;
        c.save();c.clip(city);
        const band=c.createLinearGradient(x-104,325,x+84,270);
        band.addColorStop(0,'#ff842a00');band.addColorStop(.72,'#ffb3389c');
        band.addColorStop(.75,'#fff6adbc');band.addColorStop(.8,'#ffbd5200');
        c.fillStyle=band;c.fillRect(0,0,900,650);
        c.restore();
        for(let i=0;i<75;i++){
            const a=areas[i%9],v=(t*.3+i*.618)%1;
            c.globalAlpha=1-v;
            disc(c,a.x+Math.sin(i*9)*74,a.y+15-v*139,1+i%3*.42,'#ffd788');
        }
        c.globalAlpha=1;
    }
    function tower(c,a,t,on){
        const h=towerHeight(a),w=on?17:13;
        c.save();c.translate(a.x,a.y);
        halo(c,0,-h,38,'#ffb23799');
        for(const side of [-1,1]){
            const g=c.createLinearGradient(0,0,0,-h);
            g.addColorStop(0,'#ac580d88');g.addColorStop(1,side<0?'#ffc14e':'#c6700f');
            path(c,[[0,6],[side*w,0],[side*w,-h],[0,6-h]],g);
            line(c,side*w,0,side*w,-h,ink,1.2);
            const y=-h*((t*.45+a.x*.01)%1);
            line(c,0,y+6,side*w,y,'#fffadd',2);
        }
        path(c,[[-w,-h],[0,-h-6],[w,-h],[0,-h+6]],'#fff1bc');
        line(c,0,6,0,-h+6,ink,1.5);
        c.restore();
    }
    function star(c,t,i,p,on,enhanced){
        const r=56, color=on?second:ink;
        halo(c,p.x,p.y,r*1.64,color+'85');
        const g=c.createRadialGradient(p.x-r*.33,p.y-r*.46,1,p.x,p.y,r);
        g.addColorStop(0,on?'#336dbb':'#934dc7');g.addColorStop(.85,'#281859');g.addColorStop(1,color);
        disc(c,p.x,p.y,r,g);
        c.save();c.translate(p.x,p.y);c.rotate(i+t*.62);
        if(enhanced){
            c.save();c.rotate(-i-t*.62-.35);
            c.beginPath();c.ellipse(0,0,79,21,0,0,Math.PI);
            c.strokeStyle=color+'cf';c.stroke();
            const u=(t*.75+i)%Math.PI;
            disc(c,79*Math.cos(u),21*Math.sin(u),3,'#ffffff');
            c.restore();
        }
        c.setLineDash([r*1.2,r*.5,3,9]);
        circle(c,0,0,r+6,color,1.8);
        c.restore();
    }
    // 增强效果只绘制当前主题。扫描、波纹、塔柱和星球均保留原有联动及点选范围。
    function accents(c,t){
        c.save();
        if(id==='orbit'){
            c.translate(450,342);
            for(let k=0;k<3;k++){
                const sign=k===1?-1:1;
                c.save();c.rotate(.48*(k-1));
                for(let j=0;j<84;j++){
                    const phase=t*(.14+k*.042)*sign+j*2.39996;
                    const r=245+72*k+12*Math.sin(j*34);
                    c.globalAlpha=.45+.36*Math.sin(t+j);
                    disc(c,r*Math.cos(phase),r*(k===1 ? .65 : .4)*Math.sin(phase),j%7===0?2.1:1.1,k===0?ink:second);
                }
                c.restore();
            }
        }else if(id==='gold'){
            for(const p of areas){
                const height=towerHeight(p);
                halo(c,p.x,p.y,46,'#ffab4766');
                circle(c,p.x,p.y,23,'#ffdd79cc',1.6,.46);
                for(let k=0;k<7;k++){
                    const phase=(t*.31+k*.217+p.x)%1;
                    line(c,p.x-17+k*5,p.y-3,p.x-17+k*5,p.y-phase*height,'#ffdc923f',1);
                }
            }
        }else if(id==='radar'){
            c.translate(440,339);c.scale(1,.69);
            c.rotate(-t*.11);c.setLineDash([60,20,4,12]);
            circle(c,0,0,437,'#67ffcb83',3);
            const progress=t*.24%1;
            c.globalAlpha=1-progress;
            circle(c,0,0,410*progress,ink,1.5);
        }else if(id==='pulse'){
            for(let k=0;k<72;k++){
                const u=k*tau/72,x=445+404*Math.cos(u),y=331+270*Math.sin(u);
                const h=6+Math.pow(Math.sin(k*.31-t*2.3),6)*16;
                line(c,x,y,x+Math.cos(u)*h,y+Math.sin(u)*h,ink+'8c',2.5);
            }
        }else{
            c.clip(city);
            const x=(t*84)%1280-140;
            const reflection=c.createLinearGradient(x-130,390,x+125,300);
            reflection.addColorStop(0,'#ffffff00');reflection.addColorStop(.5,'#ffffffa1');reflection.addColorStop(1,'#ffffff00');
            c.fillStyle=reflection;c.fillRect(0,0,900,650);
        }
        c.restore();
    }
    function frame(c,t,selected,enhanced){
        if(enhanced)accents(c,t);
        const active=areas[selected];
        if(id!=='orbit'){
            stroke(c,active.shape,id==='ice'?'#074880':'#fff',2.7);
        }
        if(id==='radar')scan(c,t);
        if(id==='ice')waves(c,t);
        if(id==='pulse')sweep(c,t);
        if(id==='orbit'){
            for(let j=0;j<4;j++){
                const p=t*.25+j*tau/4;
                halo(c,450+372*Math.cos(p),342+253*Math.sin(p),17,'#f2b4fffa');
            }
        }
        const origin=position(hub,areas.indexOf(hub));
        areas.forEach((a,i)=>{
            if(a===hub || (id!=='orbit' && (i-1)%4!==Math.floor(t/3.2)%4))return;
            const p=position(a,i), hot=a===active, color=hot?second:ink;
            const arc=id==='orbit'?24:id==='gold'?74:32;
            const mx=(origin.x+p.x)/2+Math.sign(p.x-origin.x)*arc*.6;
            const my=(origin.y+p.y)/2-arc;
            c.beginPath();c.moveTo(origin.x,origin.y);c.quadraticCurveTo(mx,my,p.x,p.y);
            c.strokeStyle=color+(hot?'de':'78');c.lineWidth=hot?2.4:1.3;c.stroke();
            const start=id==='orbit'?(t*.33+i*.236)%1:t%3.2/3.2;
            for(let j=0;j<12;j++){
                const u=start-j*.012;
                if(u<0)break;
                const v=1-u, x=v*v*origin.x+2*v*u*mx+u*u*p.x, y=v*v*origin.y+2*v*u*my+u*u*p.y;
                if(!j)halo(c,x,y,12,color+'ef');
                disc(c,x,y,3-j*.22,j || id==='ice'?color:'#ffffff');
            }
        });
        areas.forEach((a,i)=>{
            const on=a===active,p=position(a,i),color=on?second:ink;
            if(id==='orbit')return star(c,t,i,p,on,enhanced);
            if(id==='gold' && a[metric]>0)return tower(c,a,t,on);
            const r=9+fraction(a)*17;
            const phase=(t*.5+i*.35)%1;
            c.globalAlpha=1-phase;
            circle(c,p.x,p.y,r+phase*25,color,2,.8);
            c.globalAlpha=1;
            halo(c,p.x,p.y,r*1.6,color+'db');
            circle(c,p.x,p.y,r,color,1.6,.8);
            disc(c,p.x,p.y,5,id==='ice'?ink:'#fff');
        });
    }
    return {initial,apply,drawBase,frame,pin,hit};
}