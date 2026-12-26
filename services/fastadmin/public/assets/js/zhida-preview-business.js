// 展厅样本以区县为最小粒度。真实接口尚未接入，人数、职位条目和招聘名额分开统计。
function createEmploymentModel(areas,fmt,{stream,repeat,svg,icons,colors,copy,short,plusDay}){
    const $=id=>document.getElementById(id);
    const firms = ['云岭智造','珠源数科','麒越新材','云澜教育','星瀚能源','爨乡文旅','沐辰医疗','山海物流','禾谷食品','云启精工'];
    const jobs = [
        ['电气工程师',0,'8–12K',2],['软件开发工程师',1,'10–16K',0],['生产主管',2,'7–11K',1],
        ['高中数学教师',3,'6–10K',3],['光伏设备技术员',4,'7–12K',2],['景区运营专员',5,'5–8K',1],
        ['康复治疗师',6,'6–9K',4],['供应链计划员',7,'6–9K',5],['品控专员',8,'5–7K',1],['数控工艺工程师',9,'8–14K',2]
    ];
    const fairs = [
        ['高校毕业生就业双选会','曲靖市人才服务中心',2],['先进制造业人才专场','经开区人才广场',5],
        ['珠源英才春风招聘会','麒麟区人力资源市场',8],['新能源产业专场招聘会','沾益区就业服务中心',11]
    ];
    // 各区县固定样本依次为岗位、活跃人才、企业、今日投递和平均月薪。
    const samples = {
        '麒麟区':[3628,9860,526,1256,6850],
        '沾益区':[1612,4336,206,617,6180],
        '马龙区':[829,2180,117,286,5600],
        '陆良县':[1156,3392,162,415,5910],
        '师宗县':[586,1724,84,217,5380],
        '罗平县':[930,2375,151,368,5790],
        '富源县':[1306,3117,175,409,6320],
        '会泽县':[693,2948,108,292,5510],
        '宣威市':[2106,6660,327,756,6450]
    };
    for(const a of areas){
        [a.jobs,a.talent,a.firms,a.today,a.pay]=samples[a.name];
    }
    const industries=['装备制造','新能源与新材料','商贸零售','信息技术','教育培训','文旅服务','交通物流','医疗健康'];
    const degrees=['本科','大专','高中 / 中专','初中及以下','硕士及以上'];
    const scenes={
        blue:['就业总览','trend rank degree job notice event'],
        radar:['区县概况','compare trend report'],
        orbit:['人才供需','report degree'],
        gold:['重点产业','rank job report'],
        ice:['服务成果','report notice event job'],
        pulse:['招聘现场','event report extra']
    };
    const metrics={
        blue:[['在招岗位','jobs','职位条目'],['在招企业','firms','家'],['活跃求职者','talent','近30天 · 人']],
        radar:[['今日新增','added','职位条目'],['今日投递','today','份'],['今日面试邀请','invites','次']],
        orbit:[['活跃求职者','talent','近30天 · 人'],['招聘名额','seats','人'],['每名额求职者','ratio','人 / 名额']],
        gold:[['在招企业','firms','家'],['招聘名额','seats','人'],['平均月薪','pay','元 / 月']],
        ice:[['累计确认就业','placed','人 · 已回访'],['累计服务求职者','served','人 · 去重'],['累计举办招聘会','fairs','场']],
        pulse:[['参会企业','booths','家'],['现场签到','arrivals','人'],['初步意向','matches','人']]
    };
    const labels={jobs:'在招岗位',firms:'在招企业',talent:'活跃求职者',today:'今日投递',
        seats:'招聘名额',placed:'确认就业',served:'服务人数',arrivals:'现场签到',matches:'初步意向',added:'今日新增'};
    const switches={blue:['jobs','talent'],radar:['today','added'],orbit:['talent','seats'],gold:['jobs','seats'],
        ice:['placed','served'],pulse:['arrivals','matches']};
    // 按权重取整，余数分配至最大小数项，确保所有分组与合计一致。
    function split(n,weights){
        const total=weights.reduce((a,b)=>a+b,0);
        const scaled=weights.map(x=>n*x/total), values=scaled.map(Math.floor);
        const order=values.map((v,i)=>i).sort((i,j)=>(scaled[j]-values[j])-(scaled[i]-values[i]));
        order.slice(0,n-values.reduce((a,b)=>a+b,0)).forEach(i=>values[i]++);
        return values;
    }
    function daily(n,i,offset){
        return Array.from({length:30},(_,j)=>j===29?n:Math.round(n*(.66+.18*Math.sin(j*1.6+offset+i*.23)+.14*Math.cos(j*.73+i)+j*.005)));
    }
    const rows=areas.map((a,i)=>{
        const added=Math.round(a.jobs*(.035+i%3*.007));
        const seats=Math.round(a.jobs*(1.48+i%5*.22));
        const served=Math.round(a.talent*(3.24+i*.18));
        const arrivals=Math.round(a.today*(.59+i%4*.08));
        const invites=Math.round(a.today*(.27+i%4*.035));
        const factors=(weights,n)=>weights.map((w,j)=>w*(1+.53*Math.sin(i*3+j*1.8+n)));
        const demand=factors([24,20,16,13,10,8,5,4],.4);
        const weight=factors([12,9,22,14,15,12,9,7],1.7);
        const row={...a,added,seats,served,arrivals,invites,placed:Math.round(served*(.31+i%4*.04)),fairs:12+Math.round(a.jobs/61),
            booths:Math.ceil(a.firms*.12),matches:Math.round(arrivals*(.26+i%3*.07)),resumes:Math.round(arrivals*.68),
            interviews:Math.round(arrivals*.51),verified:Math.round(served*.81),salary:a.pay*a.jobs,
            industry:split(a.jobs,demand),quotas:split(seats,demand),seekers:split(a.talent,weight),
            education:split(a.talent,[38-i,29+i%4,18+i%3,10+i/2,5]),applications:daily(a.today,i,0),newJobs:daily(added,i,2),
            priorJobs:a.jobs-added+Math.floor(added*.34),priorFirms:a.firms-1-i%4,priorTalent:a.talent-38*(i+1)};
        Object.assign(a,row);
        return row;
    });
    // 这些合成样本中每名求职者、每家企业仅归属一个区县。接真实数据时需在服务端去重。
    const city={name:'曲靖全市'};
    for(const key of Object.keys(rows[0])){
        if(['name','rings','x','y','dx','dy'].includes(key))continue;
        const sum=f=>rows.reduce((v,r)=>v+f(r),0);
        city[key]=Array.isArray(rows[0][key])?rows[0][key].map((_,i)=>sum(r=>r[key][i])):sum(r=>r[key]);
    }
    city.pay=Math.round(city.salary/city.jobs);
    const percent=(a,b)=>(a/b*100).toFixed(1)+'%';
    const total=list=>list.reduce((a,b)=>a+b,0);
    const heading=(name,note)=>'<div class="heading"><h2>'+name+'</h2><small>'+note+'</small></div>';
    function statistic(label,value,unit=''){
        return '<div><small>'+label+'</small><b>'+fmt(value)+'</b><small>'+unit+'</small></div>';
    }
    function steps(items){
        const max=items[0][1];
        return '<div class="steps">'+items.map(([name,n],i)=>'<div><span>'+name+'</span><b>'+fmt(n)+'</b><i style="--w:'+percent(n,max)+'"></i><small>'+percent(n,max)+'</small></div>').join('')+'</div>';
    }
    function scope(index){return rows[index]||city;}
    function render(scene,index,mode){
        const data=scope(index), local=index>=0, [title,slots]=scenes[scene];
        $('purpose').textContent=title;
        $('scope').value=String(index);
        $('reset').hidden=!local;
        document.querySelectorAll('.layout>.panel').forEach(el=>el.hidden=!slots.split(' ').includes(el.id.replace('slot-','')));
        const order=industries.map((_,i)=>i).sort((a,b)=>data.industry[b]-data.industry[a]);
        const chief=order[0];
        const supply=industries.map((_,i)=>i).sort((a,b)=>data.seekers[a]/data.quotas[a]-data.seekers[b]/data.quotas[b]);
        const ratio=i=>(data.seekers[i]/data.quotas[i]).toFixed(2);
        const diffs={jobs:data.priorJobs,firms:data.priorFirms,talent:data.priorTalent};
        $('metrics').innerHTML=metrics[scene].map(([label,key,unit])=>{
            const val=key==='ratio'?(data.talent/data.seats).toFixed(2):fmt(data[key]);
            const growth=scene==='blue'&&diffs[key]?' <em>较昨日 ↑ '+percent(data[key]-diffs[key],diffs[key])+'</em>':'';
            // 实际数值只写一次，切换范围时只过渡外观，避免同个指标出现不同中间值。
            return '<div class="metric"><span>'+label+'</span><strong data-end="'+val+'">'+val+'</strong><small>'+unit+growth+'</small><i aria-hidden="true"></i></div>';
        }).join('');
        const sorted=[...rows].sort((a,b)=>b[mode]-a[mode]);
        const position=sorted.indexOf(data)+1;
        const insight={
            blue:industries[chief]+'在招 '+fmt(data.industry[chief])+' 个岗位，占'+(local?'本区县':'全市')+' '+percent(data.industry[chief],data.jobs),
            radar:local?data.name+labels[mode]+'位列全市第 '+position+'，占全市 '+percent(data[mode],city[mode]):
                sorted[0].name+labels[mode]+'最多，前三区县合计占 '+percent(total(sorted.slice(0,3).map(a=>a[mode])),city[mode]),
            orbit:industries[supply[0]]+'每个招聘名额对应 '+ratio(supply[0])+' 名求职者，为八个行业最低',
            gold:industries[chief]+'与'+industries[order[1]]+'合计提供 '+percent(data.industry[chief]+data.industry[order[1]],data.jobs)+' 的在招岗位',
            ice:'经回访确认就业 '+fmt(data.placed)+' 人，占全部服务人数 '+percent(data.placed,data.served),
            pulse:'本场累计签到 '+fmt(data.arrivals)+' 人，其中 '+percent(data.matches,data.arrivals)+' 初步达成就业意向'
        };
        $('insight').textContent=insight[scene];
        $('ranks').innerHTML=order.slice(0,5).map((k,i)=>'<li><em>0'+(i+1)+'</em>'+industries[k]+'<b>'+fmt(data.industry[k])+
            '</b><i style="--pct:'+percent(data.industry[k],data.industry[chief])+'"></i></li>').join('');
        const report=$('report');
        if(scene==='radar'){
            $('compare').innerHTML=heading('九区县对比','全市 · '+labels[mode])+'<div class="ranking">'+sorted.map((a,n)=>
                '<button data-district="'+rows.indexOf(a)+'" aria-pressed="'+(data===a)+'"><small>0'+(n+1)+'</small>'+a.name+
                '<i style="--w:'+percent(a[mode],sorted[0][mode])+'"></i><b>'+fmt(a[mode])+'</b></button>').join('')+'</div>';
            const period=total(data.applications.slice(-7)),prior=total(data.applications.slice(-14,-7));
            report.innerHTML=heading('投递周报','固定近 7 天 · 含今日')+'<div class="weekly">'+statistic('本期投递',period,'份')+
                statistic('前 7 天',prior,'份')+'</div><p class="delta">较前期'+(period>=prior?'增加 ':'减少 ')+percent(Math.abs(period-prior),prior)+'</p>';
        }
        if(scene==='orbit'){
            const roof=Math.max(...data.quotas,...data.seekers);
            report.innerHTML=heading('供需对照','近30天活跃人数 / 当前名额')+
                '<div class="pairs">'+supply.map(i=>'<div title="求职 '+fmt(data.seekers[i])+' 人 · '+fmt(data.quotas[i])+' 个名额"><span>'+industries[i]+'</span><b class="'+(Number(ratio(i))<1?'short':'')+'">'+ratio(i)+'</b><i style="--w:'+percent(data.seekers[i],roof)+'"></i><i style="--w:'+percent(data.quotas[i],roof)+'"></i></div>').join('')+
                '</div><div class="keys"><span>求职人数</span><span>招聘名额</span></div>';
        }
        if(scene==='gold'){
            report.innerHTML=heading('重点产业用工','八行业 · 在招岗位前五')+'<div class="sectors"><div><span>行业</span><span>岗位数</span><span>名额</span><span>求职人数</span><span>人数 / 名额</span></div>'+
                order.slice(0,5).map(k=>'<div><span>'+industries[k]+'</span><b>'+fmt(data.industry[k])+'</b><b>'+fmt(data.quotas[k])+'</b><b>'+fmt(data.seekers[k])+'</b><b>'+ratio(k)+'</b></div>').join('')+'</div>';
        }
        if(scene==='ice'){
            report.innerHTML='<div class="milestones"><h2>回访进度</h2>'+statistic('累计服务',data.served,'人')+
                statistic('已回访',data.verified,'人')+statistic('待回访',data.served-data.verified,'人')+
                '<div class="completion"><small>回访覆盖率</small><b>'+percent(data.verified,data.served)+'</b><i style="--w:'+percent(data.verified,data.served)+'"></i></div></div>';
        }
        if(scene==='pulse'){
            report.innerHTML='<div class="fair-hero"><div class="stage-rays" aria-hidden="true"></div><small>活动回放　/　模拟专场</small><h2>珠源英才 · '+(local?data.name+'分会场':'全市招聘联会')+'</h2><span>09:00 — 17:00　'+(local?data.name+'就业服务中心':'曲靖主会场及各区县分会场')+'</span></div>';
            $('extra').innerHTML=heading('本场转化','人数 · 占签到人数比例')+steps([['签到',data.arrivals],['投递',data.resumes],['面试',data.interviews],['意向',data.matches]]);
        }
        document.querySelectorAll('[data-mode]').forEach((el,i)=>{
            el.dataset.mode=switches[scene][i];
            el.textContent=labels[el.dataset.mode];
            el.setAttribute('aria-pressed',String(el.dataset.mode===mode));
        });
        if(scene==='gold'){
            // 产业表保留绝对量，右侧改为名额和求职人数的结构对照，避免重复排序。
            const roof=Math.max(...data.quotas,...data.seekers);
            $('slot-rank').querySelector('h2').textContent='产业供需比';
            $('slot-rank').querySelector('small').textContent='人数 / 名额';
            $('ranks').innerHTML=supply.slice(0,5).map((k,i)=>'<li title="'+fmt(data.seekers[k])+' 人 / '+fmt(data.quotas[k])+' 个名额"><em>0'+(i+1)+'</em>'+industries[k]+'<b>'+ratio(k)+'</b><i style="--pct:'+percent(data.seekers[k],roof)+';--quota:'+percent(data.quotas[k],roof)+'"></i></li>').join('');
        }else{
            $('slot-rank').querySelector('h2').textContent='行业需求排行';
            $('slot-rank').querySelector('small').textContent='在招岗位 / 个';
        }
        return {degrees:split(100,data.education).map((n,i)=>[degrees[i],n]),series:[data.applications,data.newJobs]};
    }
    // 三栏始终使用同一份区县活动清单。各地模拟样本归入同一个全市列表。
    const boardJobs=[],boardNotices=[],boardFairs=[];
    const noticeNames=['教育系统专项招聘','青年就业见习招募','基层服务岗位招考','社区工作者招聘','卫生人才引进','公共服务岗位招聘'];
    areas.forEach((a,i)=>{
        for(let j=0;j<6;j++){
            const [title,company,pay,icon]=jobs[(i+j)%jobs.length];
            boardJobs.push({i,title,company,pay,icon,heat:110+(i*71+j*41)%254});
            boardNotices.push({i,title:a.name+noticeNames[(i+j)%6],delay:2+j*4+i%5,start:j*4+i%5-6});
        }
        for(let j=0;j<4;j++)boardFairs.push({i,title:fairs[(i+j)%4][0],delay:1+j*5+i%6});
    });
    function calendar(scene,scope){
        const group=list=>list.filter(item=>scope<0||item.i===scope);
        const byDate=(a,b)=>a.delay-b.delay;
        const listings=group(boardJobs).sort((a,b)=>b.heat-a.heat).slice(0,10);
        stream('jobs',listings,scene==='ice'?3:4,7,({title,company,pay,icon,i},k)=>
            '<div class="job"><span class="icon" style="--tone:'+colors[k%colors.length]+'">'+svg(icons[icon])+'</span>'+
            copy(title,areas[i].name+' · '+firms[company])+'<b>'+pay.replace('K','')+'</b></div>');
        stream('notices',group(boardNotices).sort(byDate).slice(0,9),scene==='ice'?5:2,8,({title,delay,start})=>
            '<div class="notice">'+(start>0?'<span class="soon">待报名</span>':'<span>报名中</span>')+copy(title)+'<time>'+short.format(plusDay(delay))+'</time></div>');
        stream('events',group(boardFairs).sort(byDate).slice(0,8),scene==='ice'?4:2,10,({title,delay,i})=>{
            const [month,d]=short.format(plusDay(delay)).split('/');
            return '<div class="event"><time><b>'+d+'</b>'+month+'月</time>'+copy(title,'09:00　'+areas[i].name+'就业服务中心')+'</div>';
        });
        const owners=scope<0?firms.map((_,i)=>i):[...new Set(listings.map(j=>j.company))];
        let logos=owners.map(i=>'<div class="company"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="'+colors[(i*3)%5]+'" d="'+marks[i%5]+'"/></svg>'+firms[i]+'</div>').join('');
        if(owners.length<9)logos+=logos;
        $('companies').innerHTML=repeat(logos,'firm-group');
    }
    const marks=[
        'M2 19 12 2l10 17h-5L12 10l-5 9zm7 2 3-6 3 6z',
        'M1 7 12 1l11 6-11 6zm0 4 11 6 11-6v5l-11 6-11-6z',
        'M2 21V9l5-4v16zm7 0V6l6-5v20zm8 0V9l5-4v16z',
        'M2 4q9 0 9 9v9Q2 18 2 9zm20 0q-9 0-9 9v9q9-4 9-13z',
        'M2 12 12 2l10 10-10 10-4-4 6-6-2-2-6 6z'
    ];
    function filmData(index){
        const s=scope(index);
        return [['今日投递',s.today],['在招岗位',s.jobs],['活跃求职者',s.talent]];
    }
    return {render,scope,scenes,switches,labels,calendar,filmData};
}