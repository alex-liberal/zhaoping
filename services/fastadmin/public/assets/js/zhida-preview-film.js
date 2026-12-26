// 曲靖动效场景，共享主地图的 WebGL 渲染器与前景画布。无 WebGL 时使用稀疏点阵。
// 仅在播放时创建几何缓存，所有读数取当前界面的数据源，粒子数不编码业务量。
function createBoardFilm(front,anchors,fmt){
    const PI=Math.PI,T=2*PI,sin=Math.sin,cos=Math.cos;
    const W=900,H=650,X=450,Y=336,k=.94;
    const palette=['#69eaff','#83ffdb','#d7acff'],layers=['#ffb663','#54cdff','#76ffd8'];
    let mode=-1,gl=false,ratio=1,renderer,stats,landmarks;
let seed=47762;
function rand(){seed=(Math.imul(1664525,seed)+1013904223)>>>0;return seed/4294967296}
const clamp=n=>Math.min(1,Math.max(0,n));
function ease(a,b,x){const u=clamp((x-a)/(b-a));return u*u*(3-2*u)}

function view(x,z){return [(x-9434)*.035+(z-14000)*.0028,(z-14000)*.028]}
const areas=boardShapes.map(([name,...rings],i)=>{
    const {x,y}=anchors[i];
    return {name,p:[(x-445)*.9,(y-322)*1.49],rings:rings.map(r=>r.map(q=>view(...q)))};
});
const mask=document.createElement('canvas');
mask.width=800;mask.height=900;
const ctx=mask.getContext('2d',{willReadFrequently:true});
ctx.translate(400,450);
areas.forEach((a,i)=>{
 ctx.fillStyle='rgb('+(i+1)+',0,0)';
 a.rings.forEach(r=>{
 ctx.beginPath();r.forEach(([x,z])=>ctx.lineTo(x,z));ctx.closePath();ctx.fill();
 });
});
const pixels=ctx.getImageData(0,0,800,900).data;
const count=28080, samples=new Float32Array(count*18),draw=new Float32Array(count*7);
let i=0;
// 预计算各点在地图、地层、波形和球面的位置，播放时仅做坐标变换。
while(i<count){
 const x=rand()*760-380,z=rand()*840-420;
 const j=pixels[4*(Math.floor(z+450)*800+Math.floor(x+400))]-1;
 if(j<0||!areas[j])continue;
 const area=areas[j],distance=Math.hypot(x-area.p[0],z-area.p[1]);
 const strength=Math.exp(-distance/37),h=4+7*sin(x/35)*cos(z/26)+4*sin((x+z)/17)+strength*(20);
 const rise=rand()**2*(54)*Math.exp(-distance/45);
 const az=rand()*T,v=2*rand()-1,r=184*Math.sqrt(1-v*v),arm=rand()*Math.PI*2,dr=245+rand()*110;
 const u=rand()*2-1,glow=rand(),layer=i%3;
 samples.set([x,z,h+(rand()>.65?rise:0),strength,glow,layer,rand(),u,rand()*190-95,rand()*T,
 r*cos(az),184*v,r*sin(az),cos(arm)*dr,sin(arm)*dr,rand()**2,j,rand()*2-1],i*18);
 i++;
}

mask.width=mask.height=1;
function gradient(c,x,y,r,col,opacity=1){
 c.save();c.globalAlpha*=opacity;
 const g=c.createRadialGradient(x,y,0,x,y,r);g.addColorStop(0,col);g.addColorStop(1,col.slice(0,7)+'00');
 c.fillStyle=g;c.fillRect(x-r,y-r,r*2,r*2);c.restore();
}

let ca,sa,cp,sp,focus=1460;
function camera(a,p){ca=cos(a);sa=sin(a);cp=cos(p);sp=sin(p)}
function project(x,y,z){
 const dx=x*ca+z*sa,dz=z*ca-x*sa;
 const scale=focus/(focus-dz*cp-y*sp);
 return [dx*scale,(dz*sp-y*cp)*scale-18,scale];
}
function ring(c,x,y,r,yScale,color,angle=0,alpha=1,width=1){
 c.save();c.translate(x,y);c.rotate(angle);c.globalAlpha*=alpha;c.lineWidth=width;
 c.beginPath();c.ellipse(0,0,r,r*yScale,0,0,T);c.strokeStyle=color;c.stroke();c.restore();
}
function rail(c,x,y,x2,y2,color,width=1,alpha=1){
 c.save();c.globalAlpha*=alpha;c.strokeStyle=color;c.lineWidth=width;c.beginPath();c.moveTo(x,y);c.lineTo(x2,y2);c.stroke();c.restore();
}
function border(c,level,color,opacity,width,phase=0){
 c.save();c.globalAlpha*=opacity;c.lineWidth=width;c.strokeStyle=color;
 if(phase){c.setLineDash([38,225]);c.lineDashOffset=-phase;}
 c.beginPath();
 for(const a of areas)for(const r of a.rings){
    for(let n=0;n<r.length;n++){const [x,z]=r[n],[u,v]=project(x,level,z);n?c.lineTo(u,v):c.moveTo(u,v)}
    c.closePath();
 }
 c.stroke();c.restore();
}

function label(i,text,x,y,alpha,color='#d8f5ff'){
 if(alpha<.06)return;
 const c=front;
 c.save();c.globalAlpha=alpha;c.globalCompositeOperation='source-over';
 c.font='600 21px "Microsoft YaHei",sans-serif';c.textAlign='center';
 const width=c.measureText(text).width+26;
 x=Math.max(-435+width/2,Math.min(435-width/2,x));
 c.fillStyle='#051731ee';c.fillRect(x-width/2,y-20,width,39);
 c.strokeStyle=color+'99';c.lineWidth=1.3;c.strokeRect(x-width/2,y-20,width,39);
 c.fillStyle=color;c.fillText(text,x,y+7);c.restore();
}
function layerStep(layer,spread){return (layer-1)*190*spread}
function points(sec,form,spread,sphere){
 const limit=gl?count:6200;
 const orbit=sec*.36, A=cos(orbit),B=sin(orbit);
 const bright=gl?1:1.08;
 let index=0;
 const cpu=front;
 for(let n=0;n<limit;n++){
    const a=n*18, x=samples[a],z=samples[a+1],h=samples[a+2],city=samples[a+3],lum=samples[a+4],layer=samples[a+5],rank=samples[a+6];
    let px=x,py=h*(1-spread*.95)+layerStep(layer,spread),pz=z;
    const blend=clamp(form*1.42-rank*.42);
    let red=.06+city*.57,green=.53+.34*lum+.11*city,blue=1,sz=1.65+lum*2.45+city*2.3,alpha=.43+.43*lum;
    if(lum>.943 && city>.19){red=1;green=.74;blue=.29}
    if(spread>0){
        red+=(layer===0?1-red:.15-red)*spread;green+=(layer===0?.56:layer===1?.72:1)*spread-green*spread;
        blue+=(layer===0?.17:layer===1?1:.74)*spread-blue*spread;
        sz*=1+spread*.13;
    }
    if(sphere>0){
        const v=clamp(sphere*1.36-rank*.36),s=v*v*(3-2*v),burst=sin(PI*s);
        let tx,ty,tz;
        if(rank<.29){
           tx=samples[a+13]*A-samples[a+14]*B;
           tz=(samples[a+13]*B+samples[a+14]*A);
           ty=samples[a+17]*9+3*sin(tz*.1)+tx*.202;
           red=.85;green=.52+lum*.42;blue=1;sz=lum*2.5+1.4;
        }else{
           tx=samples[a+10]*A-samples[a+12]*B;
           tz=samples[a+10]*B+samples[a+12]*A;
           ty=samples[a+11];
           const q=cos(ty*.087+sin(tx*.036+sec*.24)*2+sin(tz*.046)*.9);
           const high=clamp(.5+q*.8);
           red=.27+high*.53;green=.31+high*.23+lum*.24;blue=1;
           alpha*=.48+high*.75;sz*=.65+.36*high;
           if(lum>.957){red=1;green=.84;blue=.6;sz+=1.5}
           if(tz*cp+ty*sp<0)alpha*=.14;
        }
        px=px*(1-s)+tx*s+burst*96*cos(samples[a+9]+v*T);
        py=py*(1-s)+ty*s+burst*92*samples[a+17];
        pz=pz*(1-s)+tz*s+burst*135*sin(samples[a+9]+v*T);
    }
    if(blend<1){
        const u=samples[a+7],d=samples[a+8],a0=samples[a+9];
        const angle=2.15*u+(sec>24?sec-27:sec)*.78+d*.012;
        const xx=u*750,yy=(53*sin(angle)+18*sin(4*u-(sec>24?sec-27:sec)*.8)+.24*d+sin(a0)*19),zz=d+85*cos(angle);
        const s=blend*blend*(3-2*blend),curl=sin(s*PI);
        px=xx*(1-s)+px*s+curl*55*sin(a0);
        py=yy*(1-s)+py*s+curl*125*cos(a0+s*4);
        pz=zz*(1-s)+pz*s;
        red=red*s+(1-s)*(lum>.94?.98:.12);
        green=green*s+(1-s)*(.61+lum*.36);blue=blue*s+(1-s)*(lum>.94?.52:1);
        sz*=.68+.32*s;
    }
    const dx=px*ca+pz*sa,dz=pz*ca-px*sa,depth=dz*cp+py*sp;
    const perspective=focus/(focus-depth);
    let u=X+k*dx*perspective,v=Y+k*((dz*sp-py*cp)*perspective-18);
    const edge=clamp((u-W*(0))/(W*.12))*clamp((W-u)/(.06*W))*clamp((v-45)/60)*clamp((H-v-10)/45);
    alpha*=edge*(!gl?1.35:1)*(.94+.06*sin(rank*80+sec*2));
    if(alpha<.03)continue;
    const size=Math.max(1.35,sz*k*perspective*(gl?1.3:1.45));
    if(gl){
        draw[index++]=2*u/W-1;draw[index++]=1-2*v/H;
        draw[index++]=size*ratio*.85;
        draw[index++]=red;draw[index++]=green;draw[index++]=blue;draw[index++]=alpha*.82;
    }else{
        cpu.fillStyle='rgba('+Math.round(red*255)+','+Math.round(green*255)+','+Math.round(blue*255)+','+Math.min(.93,alpha*bright)+')';
        cpu.fillRect(u,v,size*.5,size*.5);
    }
 }
 if(gl)renderer.cloud(draw,index/7,front.canvas.width,front.canvas.height);
}

function render(sec,engine,values,pins){
 mode=Math.min(2,Math.floor(sec/9));
 const s=sec-mode*9;
 renderer=engine;gl=!!engine;ratio=front.canvas.width/W;
 stats=values;landmarks=pins;
 const form=mode===0?ease(.25,3.45,s):mode===2?1-ease(7.6,9,s):1;
 const rise=mode===0?0:mode===1?ease(.05,2.65,s):1-ease(.15,2.7,s);
 const orbit=mode===2?ease(0,2.9,s):0;
 const hue=palette[mode],fade=mode===2?1-ease(.05,1.65,s):1;
 const tilt=mode===0?.18+.45*ease(.05,3.5,s)+.04*sin(s*.6):mode===1?.60-.398*ease(0,2.65,s)+.016*sin(s*.8):.215+.095*sin(s*.5);
 const spin=mode===0?-.72*(1-ease(0,4,s))+.09*sin(s*.69):mode===1?-.18*ease(0,3,s)+.15*sin(s*.66):-.2*(1-orbit);
 focus=1460+9700*rise;
 camera(spin-.72*ease(25.55,27,sec),tilt+(.18-tilt)*ease(25.55,27,sec));
 const c=front;
 c.clearRect(0,0,W,H);
 c.save();c.translate(X,Y);c.scale(k,k);
 c.globalCompositeOperation='lighter';

 const baseFade=ease(.75,2.9,sec)*fade;
 if(baseFade>.01){
    c.save();
    c.globalAlpha=baseFade;
    c.translate(4,52+rise*131);
    for(let j=0;j<4;j++){
        c.setLineDash(j%2?[46,6,4,6]:[]);
        c.lineDashOffset=sec*(j%2?-10:18);
        ring(c,0,0,389+j*9,.56-rise*.29,hue,0,.26+j*.05,1.25);
    }
    c.setLineDash([]);
    for(let j=0;j<156;j++){
        const a=j*T/156+.064*sec;
        const x=cos(a), y=sin(a)*(.56-rise*.29);
        rail(c,x*405,y*405,x*(j%13===0?421:410),y*(j%13===0?421:410),hue,1.5,j%13===0?.95:.36);
    }
    for(let j=0;j<3;j++){
        const a=sec*.47+j*T/3;
        gradient(c,cos(a)*400,sin(a)*400*(.56-rise*.29),15,hue,.79);
    }
    c.restore();
 }
 if(mode===0&&form<1){
   c.save();c.globalAlpha=1-form;

   for(let j=0;j<19;j++){
      c.beginPath();
      for(let n=0;n<=180;n++){
          const q=n/90-1,d=(j-9)*9;
          const [x,y]=project(q*750,53*sin(2.15*q+sec*.78+d*.012)+18*sin(4*q-sec*.8)+.24*d,d+85*cos(2.15*q+sec*.78+d*.012));
          c.lineTo(x,y);
      }
      c.strokeStyle=j===9?'#e5ffe1bd':'#29c5ff40';c.lineWidth=1;c.stroke();
   }c.restore();
 }
 points(sec,form,rise,orbit);
 if(mode===0||s<2.8&&mode===1){
   const a=ease(.42,.97,form)*(1-rise);
   if(a>.01){
      border(c,-19,'#007cfd',a*.57,2.3);
      border(c,-10,'#057dcf',a*.4,1);
      border(c,1,'#66e2ff',a*.85,1.5);
      border(c,1,'#edffff',a,2,sec*64);
   }
 }
 if(mode===0){
    const a=ease(2.9,4,s);
    areas.forEach(({p,name},i)=>{
        const [x,z]=p,[u,v]=project(x,5,z),h=i===0?76:36;
        const [tx,ty]=project(x,h*a,z);
        const color=i===0?'#ffd889':'#75f7ff';
        gradient(c,tx,ty,14,color,a);
        rail(c,u,v,tx,ty,color,2,.96*a);
        ring(c,u,v,10+16*((sec*.6+i*.15)%1),.56,color,0,a*(1-(sec*.6+i*.15)%1),1.6);
        ring(c,tx,ty,3,.85,'#ffffff',0,a,2);
        if([0,7,8,5].includes(i))label(i,name+'  '+fmt(landmarks[i].jobs),tx,ty-32,ease(3.7,4.55,s));
    });
    if(a>.5 && s>=4){
       const src=project(areas[0].p[0],76*a,areas[0].p[1]);
       for(let j=0;j<2;j++){
          const idx=[7,5,8,2,6,4][(Math.floor((s-4)/1.7)*2+j+6)%6];
          const dst=project(areas[idx].p[0],36,areas[idx].p[1]);
          const u=clamp(((s-4)%1.7)/1.7),m=(src[0]+dst[0])/2,p=Math.min(src[1],dst[1])-78;
          c.beginPath();c.moveTo(...src.slice(0,2));c.quadraticCurveTo(m,p,...dst.slice(0,2));
          c.lineWidth=1.3;c.strokeStyle='#ffeab675';c.stroke();
          for(let n=0;n<22;n++){
            const w=u-n*.009;if(w<0)break;
            const x=src[0]*(1-w)**2+2*w*(1-w)*m+dst[0]*w*w;
            const y=src[1]*(1-w)**2+2*w*(1-w)*p+dst[1]*w*w;
            gradient(c,x,y,n===0?16:4,'#ffcb6b',1-n/22);
          }
       }
    }
 }
 if(mode===1||mode===2&&fade>0){
   const a=fade*ease(.02,.43,rise);
   for(let j=0;j<3;j++){
      const h=layerStep(j,rise),color=layers[j];
      border(c,h-7,color,a*.25,1);
      border(c,h,color,a*.86,1.4);
      border(c,h,color,a*.86,2.3,sec*46+j*86);
      areas.forEach(({p:[x,z]},i)=>{
         const [u,v]=project(x,h,z);
         if(j>0){
            const [x0,y0]=project(x,layerStep(j-1,rise),z);
            rail(c,x0,y0,u,v,color,.8,a*.42);
            const q=(sec*.6+i*.38)%1;
            gradient(c,x0*(1-q)+u*q,y0*(1-q)+v*q,5,'#ffffff',a*.7);
         }
         ring(c,u,v,7,.5,color,0,a,2);
         gradient(c,u,v,17,color,.83*a);
      });
      const [p,q]=project(209,h,0);
      rail(c,p,q,358,q-28,color,1.1,a*.85);
      label(j,stats[j][0]+'  '+fmt(stats[j][1]),340,q-30,a,color);
   }
 }
 if(mode===2){
   const alpha=ease(1.4,3.1,s)*(1-ease(7.6,8.65,s));
   c.save();c.globalAlpha=alpha;
   c.translate(0,-16);
   gradient(c,0,0,302,'#6b38ef',.32);
   ring(c,0,0,191,1,'#aa73ff',0,.12,9);
   ring(c,0,0,199,1,'#aa73ff',0,.07,15);
   ring(c,0,0,185,1,'#c79fff',0,.8,2);
   for(let n=0;n<9;n++){
      const latitude=n/10*PI-1.26;
      ring(c,0,184*sin(latitude),184*cos(latitude),.105,'#b090ff',0,.32,.95);
   }
   for(let j=0;j<8;j++){
      ring(c,0,0,184,Math.max(.035,Math.abs(sin(sec*.22+j*PI/8))),'#a18cff',PI/2,.25,.9);
   }
   for(let n=0;n<4;n++){
     c.setLineDash(n===2?[78,16,8,6]:[]);
     c.lineDashOffset=-sec*17;
     ring(c,0,0,251+n*35,.34,'#d9b4ff',-.21,.28+n*.085,n===2?1.9:1.2);
   }
   c.setLineDash([]);
   for(let j=0;j<9;j++){
      const a=sec*.27+T*j/9;
      const x=354*cos(a)*cos(-.21)+120*sin(a)*sin(.21),y=120*sin(a)*cos(.21)-354*cos(a)*sin(.21);
      const hot=sin(a)>.3;
      const color=hot?'#ffe298':'#d6b7ff';
      gradient(c,x,y,hot?29:16,color,.91);
      ring(c,x,y,hot?4:2.5,1,'#fff',0,.97,2.8);
      if(j%3===0) label(j,areas[j].name,x,y+(sin(a)>0?28:-58),alpha*clamp(Math.abs(x)/125));
   }
   gradient(c,0,0,115,'#120931',.8);
   c.font='600 36px Chakra, sans-serif';c.fillStyle='white';c.textAlign='center';
   c.shadowColor='#241b62';c.shadowBlur=15;c.fillText(fmt(stats[2][1]),0,9);
   c.font='20px Microsoft YaHei, sans-serif';c.fillText(stats[2][0],0,41);
   c.restore();
 }
 c.restore();

}
return render;
}