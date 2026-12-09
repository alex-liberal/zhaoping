// 独立加载资源卡片，复用后台已有的采样事件。
(function () {
    if (window.parent === window) return;
    function render() {
        const parentPanel = window.parent.document.getElementById('admin-system-health');
        if (!parentPanel) return;
        const time = parentPanel.querySelector('[data-health-time]').textContent;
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
    window.addEventListener('pagehide', () => window.parent.removeEventListener('admin-health:updated', render), {once:true});
})();
