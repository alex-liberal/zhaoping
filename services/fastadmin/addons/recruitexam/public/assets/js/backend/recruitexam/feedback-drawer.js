// 工作台的队列筛选会替换按钮，通过事件委托继续接收点击。抽屉只在打开时读取正文。
(function () {
    'use strict';
    var drawer = document.getElementById('exam-feedback-drawer');
    if (!drawer) return;
    var rows = drawer.querySelector('[data-rows]');
    var scope = drawer.querySelector('[data-scope]');
    var status = drawer.querySelector('[data-status]');
    var more = drawer.querySelector('[data-more]');
    var retry = drawer.querySelector('[data-retry]');
    var cursor = 0, generation = 0, countVersion = 0;

    function badge(value) {
        var el = document.querySelector('[data-feedback-count]');
        if (el) { el.hidden = !value; el.textContent = String(value); }
    }
    async function request(mode, params, body) {
        var url = new URL(drawer.dataset.endpoint,location.href);
        url.searchParams.set('feedback',mode);
        Object.entries(params || {}).forEach(function (pair) { url.searchParams.set(pair[0],pair[1]); });
        var response = await fetch(url,{method:body?'POST':'GET',body:body,credentials:'same-origin',cache:'no-store',
            headers:{'X-Requested-With':'XMLHttpRequest'}});
        var data = await response.json();
        if (!response.ok || typeof data.unread !== 'number') throw new Error(data.msg || '读取失败，请重试');
        return data;
    }
    async function refreshBadge() {
        var version = ++countVersion;
        try {
            var data = await request('count');
            if (version===countVersion) badge(data.unread);
        } catch (_) { /* 下次聚焦或定时刷新时重试，沿用上一次确认的数量。 */ }
    }
    function display(row) {
        var item = document.createElement('article');
        item.className = 'feedback-item';
        var content = document.createElement('p');
        content.textContent = row.content;
        var footer = document.createElement('footer');
        var meta = document.createElement('span');
        meta.textContent = '用户 #'+row.user_id+' · '+new Date(row.created_at*1000).toLocaleString('zh-CN')+' · '+(Number(row.read_at)?'已读':'未读');
        footer.appendChild(meta);
        if (!Number(row.read_at) && drawer.dataset.manage==='1') {
            var mark = document.createElement('button');
            mark.type = 'button'; mark.className = 'btn btn-default btn-sm'; mark.textContent = '标为已读';
            mark.addEventListener('click',async function () {
                mark.disabled = true;
                try {
                    var data = await request('read',{},new URLSearchParams({id:row.id,csrf:drawer.dataset.csrf}));
                    countVersion++; badge(data.unread);
                    if (drawer.open) load(false);
                } catch (err) { status.textContent = err.message; mark.disabled = false; }
            });
            footer.appendChild(mark);
        }
        item.append(content,footer); rows.appendChild(item);
    }
    async function load(append) {
        var version = ++generation;
        if (!append) { cursor = 0; rows.replaceChildren(); }
        more.hidden = retry.hidden = true;
        status.textContent = '正在读取反馈…';
        try {
            var data = await request('list',{unread:scope.value==='unread'?1:0,before:cursor});
            if (version!==generation || !drawer.open) return;
            countVersion++; badge(data.unread);
            data.rows.forEach(display);
            if (data.rows.length) cursor = data.rows[data.rows.length-1].id;
            more.hidden = !data.more;
            status.textContent = rows.children.length ? '' : '暂无'+(scope.value==='unread'?'未读':'')+'反馈';
        } catch (err) {
            if (version===generation) { status.textContent = '反馈加载失败，请重试'; retry.hidden = false; }
        }
    }
    document.addEventListener('click',function (event) {
        if (!event.target.closest('[data-open-feedback]')) return;
        drawer.showModal(); load(false);
    });
    drawer.querySelector('[data-close]').onclick = function () { drawer.close(); };
    drawer.addEventListener('click',function (event) {
        if (event.target===drawer && event.clientX<drawer.getBoundingClientRect().left) drawer.close();
    });
    drawer.addEventListener('close',function () { generation++; });
    scope.onchange = function () { load(false); };
    more.onclick = function () { load(true); }; retry.onclick = function () { load(cursor>0); };
    // 从全局待办打开此标签时直接定位未读反馈。
    if (new URLSearchParams(location.search).get('open_feedback') === '1') {
        scope.value = 'unread';
        drawer.showModal();
        load(false);
    }
    window.addEventListener('focus',refreshBadge);
    window.setInterval(function () { if (!document.hidden) refreshBadge(); },30000);
})();
