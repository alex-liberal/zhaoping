(function () {
    'use strict';

    const form = document.querySelector('#admin-sidebar .sidebar-form[data-menu-search]');
    if (!form) return;

    const input = form.elements.q;
    const results = form.querySelector('.menuresult');
    let timer;
    let request;
    let version = 0;

    function showStatus(message) {
        const status = document.createElement('div');
        status.className = 'menu-search-status';
        status.setAttribute('role', 'status');
        status.textContent = message;
        results.replaceChildren(status);
        results.classList.remove('hide');
        input.setAttribute('aria-expanded', 'true');
    }

    function cancelSearch() {
        version++;
        clearTimeout(timer);
        if (request) request.abort();
    }

    function closeResults() {
        cancelSearch();
        results.replaceChildren();
        results.classList.add('hide');
        input.setAttribute('aria-expanded', 'false');
    }

    async function search(query, currentVersion) {
        showStatus('正在搜索…');
        const controller = new AbortController();
        request = controller;
        const timeout = setTimeout(() => controller.abort(), 6000);
        try {
            const endpoint = new URL(form.dataset.menuSearch, location.href);
            if (endpoint.origin !== location.origin) throw new Error('Invalid search origin');
            endpoint.searchParams.set('menu_search', '1');
            endpoint.searchParams.set('q', query);
            const response = await fetch(endpoint, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                signal: controller.signal
            });
            if (!response.ok || response.redirected) throw new Error('Search unavailable');
            const payload = await response.json();
            if (currentVersion !== version) return;
            const links = document.createDocumentFragment();
            for (const item of payload.items) {
                const url = new URL(item.url, location.href);
                if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) continue;
                const link = document.createElement('a');
                link.href = url.pathname + url.search + url.hash;
                link.textContent = item.title;
                links.append(link);
            }
            if (links.childElementCount) {
                results.replaceChildren(links);
            } else {
                showStatus('没有可访问的匹配功能');
            }
        } catch (_) {
            if (currentVersion === version) showStatus('菜单搜索暂不可用，请重试');
        } finally {
            clearTimeout(timeout);
            if (request === controller) request = null;
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        cancelSearch();
        const query = input.value.trim();
        if (!query) {
            input.focus();
            showStatus('请输入菜单名称或拼音');
            return;
        }
        search(query, version);
    });

    input.addEventListener('input', () => {
        closeResults();
        const query = input.value.trim();
        if (query) {
            const currentVersion = version;
            timer = setTimeout(() => search(query, currentVersion), 180);
        }
    });

    // 某些浏览器点击按钮或链接时会先失去输入焦点，只在点到表单外才关闭。
    document.addEventListener('pointerdown', event => {
        if (!form.contains(event.target)) closeResults();
    });
    form.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !results.classList.contains('hide')) {
            event.preventDefault();
            closeResults();
            input.focus();
        }
    });

    results.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !window.requirejs) return;
        event.preventDefault();
        const url = link.getAttribute('href');
        const title = link.innerHTML;
        closeResults();
        window.requirejs(['backend'], Backend => Backend.api.addtabs(url, title), () => location.assign(url));
    });
})();
