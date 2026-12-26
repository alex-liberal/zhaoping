// 独立加载资源卡片，复用后台已有的采样事件。
(function () {
    const rows = document.querySelectorAll('[data-component]');
    const refresh = document.getElementById('component-refresh');
    const stamp = document.getElementById('component-time');
    const labels = new Map(Object.entries({
        ok:'正常', error:'异常', warning:'待核对', unknown:'未取得结果',
        pending:'等待检测', restricted:'无权限', stale:'已过期'
    }));
    let parentPanel;
    try {
        parentPanel = window.parent.document.getElementById('admin-system-health');
    } catch (_) {
        // 独立预览或非同源嵌入时不能读取后台检测结果。
    }
    function status(row, state) {
        row.dataset.state = labels.has(state) ? state : 'unknown';
        row.textContent = labels.get(row.dataset.state);
    }
    if (!parentPanel) {
        rows.forEach(row => status(row, 'unknown'));
        if (refresh) refresh.hidden = true;
        return;
    }

    const trigger = parentPanel.querySelector('[data-health-refresh]');
    if (refresh && trigger) {
        refresh.disabled = false;
        refresh.addEventListener('click', () => {
            // 由主页面负责请求去重、超时和权限判断，避免新增轮询。
            refresh.disabled = true;
            refresh.textContent = '检测中';
            if (!trigger.disabled) trigger.click();
        });
    }

    let expiry;
    function renderComponents(time) {
        if (!stamp) return;
        stamp.textContent = time;
        if (refresh && trigger) {
            refresh.disabled = false;
            refresh.textContent = '刷新';
        }
        // 正常间隔 90 秒，预留网络超时和事件调度时间。旧版外框首次读到结果时开始计时。
        clearTimeout(expiry);
        const sampledAt = Number(parentPanel.dataset.checkedAt) || Date.now();
        const remaining = sampledAt + 110000 - Date.now();
        const expire = () => rows.forEach(row => status(row,'stale'));
        if (remaining <= 0) return expire();
        rows.forEach(row => {
            const check = parentPanel.querySelector('[data-check="' + row.dataset.component + '"]');
            status(row, check ? check.dataset.state || 'pending' : 'unknown');
        });
        expiry = setTimeout(expire, remaining);
    }
    function render() {
        const time = parentPanel.querySelector('[data-health-time]').textContent;
        renderComponents(time);
        const stamp = document.getElementById('resource-time');
        if (!stamp || !parentPanel.dataset.resources) return;
        stamp.textContent = time;
        const resources = JSON.parse(parentPanel.dataset.resources);
        document.querySelectorAll('[data-resource]').forEach(function (row) {
            const key = row.dataset.resource;
            const sample = resources[key];
            const bar = row.querySelector('progress');
            const detail = row.querySelector('small');
            const value = row.querySelector('strong');
            bar.hidden = !sample;
            if (!sample) {
                detail.textContent = '暂未采集';
                value.textContent = '—';
                return;
            }
            const [used, total] = sample;
            const percent = key === 'cpu' ? used : used / total * 100;
            const gib = bytes => (bytes / 1073741824).toFixed(1);
            detail.textContent = key === 'cpu' ? total + ' 逻辑核' : gib(used) + ' / ' + gib(total) + ' GiB';
            value.textContent = percent.toFixed(1) + '%';
            bar.value = percent;
        });
    }
    render();
    window.parent.addEventListener('admin-health:updated', render);
    window.addEventListener('pagehide', () => {
        clearTimeout(expiry);
        window.parent.removeEventListener('admin-health:updated', render);
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        render();
        window.parent.addEventListener('admin-health:updated', render);
    });
})();
