// 仅供数据大屏。只读匿名公开快照，绝不载入演示模块或私有后台接口。
// 列表有分页上限，因此全站总数来自接口 total，分区统计只计展播列表中可确认的地区。
function createEmploymentModel(areas,fmt){
    const $=id=>document.getElementById(id);
    const scenes={blue:['就业总览'],radar:['区县概况'],orbit:['人才供需'],gold:['重点产业'],ice:['服务成果'],pulse:['招聘现场']};
    const labels={jobs:'在招职位',exams:'招考公告',fairs:'招聘会',firms:'展播企业'};
    const switches={blue:['jobs','exams'],radar:['jobs','fairs'],orbit:['jobs','exams'],gold:['jobs','fairs'],ice:['exams','jobs'],pulse:['fairs','jobs']};
    const date=new Intl.DateTimeFormat('zh-CN',{timeZone:'Asia/Shanghai',month:'2-digit',day:'2-digit',hourCycle:'h23',hour:'2-digit',minute:'2-digit'});
    const when=n=>Number.isFinite(Number(n)) && Number(n)>0 && Number(n)<1e11 ? date.format(new Date(Number(n)*1000)):'时间待定';
    const clean=s=>typeof s==='string'?s.trim().slice(0,120):'';
    function district(s,short=false){
        const text=clean(s);
        return areas.findIndex(a=>text.includes(a.name)||(short&&text===a.name.slice(0,-1)));
    }
    const feeds={
        jobs:{limit:30,empty:'暂无在招职位',row:j=>({
            area:district(j.district,true),
            name:clean(j.job_name),company:clean(j.company),degree:clean(j.degree),kind:({1:'全职',2:'兼职'})[Number(j.type)],
            text:[clean(j.company),clean(j.district)||clean(j.city)].filter(Boolean).join(' · '),
            value:clean(j.salary_text)||'—'})},
        exams:{limit:12,empty:'暂无报名中的招考公告',
            row:e=>({area:district(e.region),name:clean(e.title),text:clean(e.region),value:when(e.closes)})},
        fairs:{limit:12,empty:'暂无即将举办的招聘会',
            row:f=>({area:district(f.address),name:clean(f.name),text:clean(f.address),value:when(f.start_date)})},
        firms:{limit:50,empty:'暂无展播企业',row:f=>({name:clean(f.name)})}
    };
    let page=0,view='blue',index=-1,mode='jobs';
    function node(tag,text,style){
        const el=document.createElement(tag);
        if(style)el.className=style;
        el.textContent=text??'';
        return el;
    }
    const data=(key,i=index)=>!feeds[key].items?[]:feeds[key].items.filter(item=>i<0||key==='firms'||item.area===i);
    const value=(key,i=index)=>feeds[key].total==null?null:i<0||key==='firms'?feeds[key].total:data(key,i).length;
    const status=feed=>feed.failed?'暂时无法获取，稍后自动重试':feed.items?'':'正在获取公开信息…';
    let shownFirms;
    function cards(){
        for(const [key,feed] of Object.entries(feeds)){
            const items=data(key),box=key==='firms'?$('companies'):$(key);
            if(key==='firms')box.classList.toggle('static',items.length<=3);
            if(key==='firms' && box.dataset.ready && feed.items===shownFirms && box.dataset.failed===String(feed.failed))continue;
            if(key==='firms'){shownFirms=feed.items;box.dataset.ready='1';box.dataset.failed=String(feed.failed);}
            box.replaceChildren();
            if(!items.length){
                const empty=status(feed)||(index>=0&&key!=='firms'?'展播列表中暂无本区县信息':feed.empty);
                box.append(node('p',empty,'empty'));
                continue;
            }
            if(key==='firms'){
                const group=node('div','','firm-group');
                for(const f of items)group.append(node('div',f.name,'company'));
                const repeat=group.cloneNode(true);repeat.setAttribute('aria-hidden','true');
                box.append(group,repeat);
                continue;
            }
            const size=key==='jobs'?5:2;
            const offset=page*size%items.length;
            for(let i=0;i<Math.min(size,items.length);i++){
                const item=items[(offset+i)%items.length],row=node('div','','line'),copy=node('div','','copy');
                copy.append(node('p',item.name));
                if(item.text)copy.append(node('small',item.text));
                row.append(copy,node('b',item.value));
                box.append(row);
            }
        }
    }
    function breakdown(){
        const groups=new Map();
        const isFirm=view==='gold',isStudy=view==='orbit',key=view==='pulse'?'fairs':view==='ice'?'exams':'jobs';
        const heading=isFirm?'企业在招职位':isStudy?'岗位学历要求':key==='fairs'?'场次分布':key==='exams'?'招考地区':'用工类型';
        for(const item of data(key)){
            const category=isFirm?item.company:isStudy?item.degree:key==='jobs'?item.kind:areas[item.area]?.name;
            if(category)groups.set(category,(groups.get(category)||0)+1);
        }
        const rank=[...groups].sort((a,b)=>b[1]-a[1]).slice(0,4);
        const box=$('report'),head=node('div','','heading');
        head.append(node('h2',heading),node('small','展播列表'));
        const list=node('div','','live-bars');
        for(const [name,n] of rank){
            const row=node('div'),bar=node('i');
            bar.style.setProperty('--w',n/rank[0][1]*100+'%');
            row.append(node('span',name),bar,node('b',fmt(n)));list.append(row);
        }
        if(!rank.length)list.append(node('p',status(feeds[key])||'暂无可统计的公开信息','empty'));
        box.replaceChildren(head,list);
    }
    function render(scene,region,metric){
        if(index!==region)page=0;
        view=scene;index=region;mode=metric;
        $('purpose').textContent=scenes[scene][0];
        $('scope').value=String(index);
        $('reset').hidden=index<0;
        const source=feeds[mode];
        const count=source.items?.filter(item=>item.area>=0).length;
        const summary=status(source)||(!source.total?source.empty:'展播'+labels[mode]+' '+source.items.length+' 条，已识别区县 '+count+' 条');
        $('insight').textContent=(index<0?'全站公开数据':'当前展播列表 · '+areas[index].name)+'　'+summary;
        for(const key of Object.keys(feeds))$(key+'-total').textContent=fmt(value(key));
        document.querySelectorAll('[data-mode]').forEach((el,i)=>{
            el.dataset.mode=switches[scene][i];el.textContent=labels[el.dataset.mode];
            el.setAttribute('aria-pressed',String(el.dataset.mode===mode));
        });
        const list=$('live-rank');
        list.replaceChildren();
        $('rankFor').textContent='展播 · '+labels[mode];
        const indexes=areas.map((_,i)=>i).sort((a,b)=>areas[b][mode]-areas[a][mode]);
        const high=areas[indexes[0]][mode]||1;
        for(const i of indexes){
            const a=areas[i],button=node('button'),bar=node('i');
            button.type='button';button.dataset.district=i;
            button.setAttribute('aria-pressed',String(i===index));
            bar.style.setProperty('--w',a[mode]/high*100+'%');
            button.append(node('span',a.name),bar,node('b',fmt(a[mode])));
            list.append(button);
        }
        breakdown();cards();
        return {};
    }
    function showDistrict(a){
        const box=$('district');
        box.replaceChildren(node('strong',a.name));
        for(const key of ['jobs','exams','fairs']){
            const el=node('div');
            el.append(node('small',labels[key]),node('b',fmt(a[key])));
            box.append(el);
        }
    }
    // 上次请求失败则清空该项，不把网络错误当作零，不产生示例回退。
    // 只保存在内存。短时断网保留上一次有效列表，长时间失败清空，避免持续展示过期内容。
    async function fetchBoard(){
        const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),12000);
        let data;
        try{
            const response=await fetch('/api/board/snapshot',{credentials:'omit',redirect:'error',cache:'no-store',signal:controller.signal});
            if(response.ok){
                const result=await response.json();
                if(result.code===1)data=result.data;
            }
        }catch(_){ /* 断网、超时及响应异常统一进入退避 */ }
        finally{clearTimeout(timeout);}
        const now=Date.now();
        let complete=true;
        for(const [key,feed] of Object.entries(feeds)){
            const {items,total}=data?.[key]||{};
            if(Array.isArray(items)&&items.length<=feed.limit&&Number.isSafeInteger(total)&&total>=items.length&&
                items.every(row=>row&&typeof row==='object'&&!Array.isArray(row))){
                Object.assign(feed,{items:items.map(feed.row).filter(r=>r.name),total,failed:false,updated:now});
            }else{
                complete=false;
                if(!feed.updated||now-feed.updated>=300000)Object.assign(feed,{items:null,total:null,failed:true});
            }
        }
        return complete;
    }
    function assignRegions(){
        areas.forEach((a,i)=>{for(const key of ['jobs','exams','fairs'])a[key]=value(key,i);});
    }
    assignRegions();
    function start(notify){
        let delay=60000;
        async function refresh(){
            const complete=await fetchBoard();
            delay=complete?60000:Math.min(delay*2,240000);
            // 每轮结束再启动下一轮。上次有效显示达到五分钟时单独清空，不额外请求。
            setTimeout(refresh,delay);
            for(const feed of Object.values(feeds)){
                if(feed.items && !feed.expiry){
                    const expire=()=>{
                        const left=feed.updated+300000-Date.now();
                        if(left>0){feed.expiry=setTimeout(expire,left);return;}
                        Object.assign(feed,{items:null,total:null,failed:true,expiry:null});
                        assignRegions();notify();
                    };
                    feed.expiry=setTimeout(expire,300000);
                }
            }
            assignRegions();notify();
        }
        refresh();
        setInterval(()=>{page++;cards();},12000);
    }
    function filmData(i){return ['fairs','exams','jobs'].map(key=>[labels[key],value(key,i)]);}
    return {live:true,scenes,labels,switches,render,showDistrict,start,filmData};
}