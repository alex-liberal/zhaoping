// 大屏只访问现有公开列表，不读取后台会话，也不使用打开它的窗口。
(() => {
    'use strict';
    const byId = id => document.getElementById(id);
    const clock = new Intl.DateTimeFormat('zh-CN', {
        timeZone:'Asia/Shanghai', hourCycle:'h23', hour:'2-digit', minute:'2-digit', second:'2-digit'
    });
    const date = new Intl.DateTimeFormat('zh-CN', {
        timeZone:'Asia/Shanghai', month:'2-digit', day:'2-digit', hour:'2-digit', minute:'2-digit', hourCycle:'h23'
    });
    function tick() {
        byId('clock').textContent = new Date().toLocaleDateString('zh-CN',{timeZone:'Asia/Shanghai'})+'　'+clock.format(new Date());
    }
    tick();
    setInterval(tick,1000);
    function when(seconds) {
        return Number(seconds)>0 ? date.format(new Date(Number(seconds)*1000)) : '时间待定';
    }
    function node(tag, text, cls) {
        const el = document.createElement(tag);
        if (cls) el.className = cls;
        el.textContent = text || '';
        return el;
    }
    // 只把展示字段作为纯文本写入，不渲染接口中的 HTML、外部资源或链接。
    function line(title, detail, value) {
        const row = node('div','','line');
        const copy = node('div');
        copy.append(node('p',title));
        if (detail) copy.append(node('p',detail,'detail'));
        row.append(copy,node('b',value));
        return row;
    }
    const feeds = [
        {id:'jobs',url:'xilujob.job/lists?pagesize=30',size:5,empty:'暂无在招职位',
            row:j=>line(j.job_name,[j.enterpriseinfo?.company_name || j.enterpriseinfo?.full_name,
                j.district?.name || j.city?.name].filter(Boolean).join(' · '),j.salary_text || '—')},
        {id:'exams',url:'recruitexam.exam/public_lists?filter=open&pagesize=12',size:2,empty:'暂无报名中的招考公告',
            row:e=>line(e.title,e.region,when(e.closes))},
        {id:'fairs',url:'xilujob.job_fairs/index?fair_state=upcoming&pagesize=12',size:2,empty:'暂无即将举办的招聘会',
            row:f=>line(f.name,f.address,when(f.start_date))},
        {id:'firms',url:'portal/featured_companies',size:3,empty:'暂无展播企业',row:f=>{
            const item = node('div','','company');
            item.append(document.querySelector('#metrics .metric:last-child svg').cloneNode(true),node('span',f.name));
            return item;
        }}
    ];
    function render(feed) {
        const box = byId(feed.id);
        const items = feed.items || [];
        byId(feed.id+'-total').textContent = feed.total == null ? '—' : feed.total.toLocaleString('zh-CN');
        box.replaceChildren();
        if (!items.length) {
            if (feed.id==='jobs') box.append(byId('mountains').content.cloneNode(true));
            box.append(node('div',feed.failed?'数据暂不可用，稍后自动重试':feed.empty,'empty'));
            return;
        }
        const group = feed.id==='firms' ? node('div','','companies') : box;
        const offset = (page % Math.ceil(items.length/feed.size))*feed.size;
        group.append(...items.slice(offset,offset+feed.size).map(feed.row));
        if (group!==box) box.append(group);
    }
    let page = 0;
    async function update(feed) {
        const controller = new AbortController();
        const timer = setTimeout(()=>controller.abort(),12000);
        try {
            // 职位列表不带 cityid 时使用系统默认城市，传 0 与前台的全部地区一致。
            const response = await fetch('/api/'+feed.url,{
                credentials:'omit',cache:'no-store',redirect:'error',signal:controller.signal,
                headers:feed.id==='jobs'?{cityid:'0'}:{}
            });
            if (!response.ok) throw Error();
            const result = await response.json();
            const items = feed.id==='firms' ? result.data : result.data?.data;
            const total = feed.id==='firms' ? items?.length : result.data?.total;
            if (result.code!==1 || !Array.isArray(items) || !Number.isSafeInteger(total) || total<0) throw Error();
            feed.total = total;
            feed.items = items;
            feed.failed = false;
            render(feed);
        } catch {
            // 无法核实当前状态时清空本栏，避免将过期公告或下架职位继续展播。
            feed.failed = true;
            feed.items = [];
            feed.total = null;
            render(feed);
        } finally {
            clearTimeout(timer);
        }
    }
    async function refresh() {
        await Promise.all(feeds.map(update));
        const warn = feeds.some(f=>f.failed);
        byId('state').classList.toggle('warn',warn);
        byId('state').textContent = (warn?'部分数据不可用 · 最近检查 ':'已更新 ')+clock.format(new Date());
    }
    refresh();
    setInterval(refresh,60000);
    setInterval(()=>{
        page++;
        feeds.filter(f=>f.items?.length>f.size).forEach(render);
    },12000);
    const full = byId('full');
    if (!document.fullscreenEnabled) full.style.display='none';
    full.onclick = async () => {
        try {
            if (document.fullscreenElement) await document.exitFullscreen();
            else await document.documentElement.requestFullscreen();
        } catch { full.querySelector('span').textContent='请按 F11'; }
    };
    document.addEventListener('fullscreenchange',()=>{
        full.querySelector('span').textContent = document.fullscreenElement?'退出全屏':'全屏';
    });
})();
