(function () {
    'use strict';

    const inbox = document.querySelector('.admin-task-inbox');
    if (!inbox) return;

    const summary = inbox.querySelector('summary');
    const badge = inbox.querySelector('[data-task-total]');
    const refresh = inbox.querySelector('[data-task-refresh]');
    const status = inbox.querySelector('[data-task-status]');
    const list = inbox.querySelector('[data-task-items]');
    let updatedAt = 0;

    function render(result) {
        const items = document.createDocumentFragment();
        for (const task of result.items) {
            const url = new URL(task.url, location.href);
            if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) continue;

            const row = document.createElement('li');
            const link = document.createElement('a');
            const label = document.createElement('span');
            const count = document.createElement('strong');
            label.textContent = task.group + ' · ' + task.title;
            count.textContent = task.count === null ? '暂不可用' : task.count + ' 项';
            link.className = 'addtabsit';
            link.title = task.title;
            link.href = url.href;
            link.append(label, count);
            row.append(link);
            items.append(row);
        }
        list.replaceChildren(items);

        const total = Number(result.total);
        badge.hidden = total === 0 && !result.partial;
        badge.textContent = total > 0 ? (total > 99 ? '99+' : String(total)) : '!';
        summary.setAttribute('aria-label', '系统待办，' + total + ' 项' + (result.partial ? '，部分队列暂不可用' : ''));
        status.textContent = result.partial ? '部分队列暂不可用' : (total ? '共 ' + total + ' 项待处理' : '暂无待办事项');
    }

    async function load() {
        if (refresh.disabled || document.hidden) return;
        const endpoint = new URL(inbox.dataset.endpoint, location.href);
        if (endpoint.origin !== location.origin) return;
        endpoint.searchParams.set('task_inbox', '1');

        refresh.disabled = true;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 6000);
        try {
            const response = await fetch(endpoint, {
                credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal
            });
            if (!response.ok) throw new Error('Request failed');
            render(await response.json());
            updatedAt = Date.now();
        } catch (_) {
            status.textContent = updatedAt ? '刷新失败，显示上次结果' : '待办事项加载失败，请重试';
        } finally {
            clearTimeout(timeout);
            refresh.disabled = false;
        }
    }

    refresh.addEventListener('click', load);
    inbox.addEventListener('toggle', () => {
        if (inbox.open && Date.now() - updatedAt >= 15000) load();
    });
    // 工作区的 iframe 有独立文档，点击不会传到后台外层。
    const watchedDocuments = new WeakSet();
    function watchClicks(doc) {
        if (!doc || watchedDocuments.has(doc)) return;
        watchedDocuments.add(doc);
        doc.addEventListener('click', event => {
            if (!inbox.open) return;
            if (doc !== document || !inbox.contains(event.target) ||
                event.target.closest?.('[data-task-items] a')) {
                inbox.open = false;
            }
        }, true);
        doc.addEventListener('load', event => {
            if (event.target.tagName === 'IFRAME') watchClicks(event.target.contentDocument);
        }, true);
        doc.querySelectorAll('iframe').forEach(frame => watchClicks(frame.contentDocument));
    }
    watchClicks(document);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && inbox.open) {
            inbox.open = false;
            summary.focus();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (Date.now() - updatedAt >= 60000) load();
    });
    setInterval(load, 60000);
    load();
})();
