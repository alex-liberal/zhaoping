(function () {
    'use strict';

    const panel = document.getElementById('admin-system-health');
    if (!panel) return;

    const clock = document.querySelector('[data-admin-clock]');
    const refresh = panel.querySelector('[data-health-refresh]');
    const summary = panel.querySelector('[data-health-summary]');
    const checkedAt = panel.querySelector('[data-health-time]');
    const checks = new Map([...panel.querySelectorAll('[data-check]')].map(node => [node.dataset.check, node]));
    const timeFormatter = new Intl.DateTimeFormat('zh-CN', {
        timeZone: 'Asia/Shanghai', hour12: false, hour: '2-digit', minute: '2-digit', second: '2-digit'
    });
    const dateFormatter = new Intl.DateTimeFormat('zh-CN', {
        timeZone: 'Asia/Shanghai', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hour12: false
    });
    const labels = {ok: '已通过', warning: '待核对', error: '异常', unknown: '未取得结果', pending: '暂无记录', restricted: '仅超级管理员'};
    let lastRun = 0;

    function updateClock() {
        if (clock) clock.textContent = dateFormatter.format(new Date());
    }

    // 请求只读、限定当前站点，避免将管理员会话发给第三方。
    async function probe(value, check) {
        const url = new URL(value, location.href);
        if (url.origin !== location.origin) return 'unknown';
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 6000);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal
            });
            return response.ok ? await check(response) : 'error';
        } catch (_) {
            return 'unknown';
        } finally {
            clearTimeout(timeout);
        }
    }

    // 使用固定无效凭据验证公网网关和业务鉴权回执，无需管理员或用户令牌。
    function probeChat() {
        return new Promise(resolve => {
            let socket;
            const timeout = setTimeout(() => finish('error'), 5000);
            function finish(state) {
                clearTimeout(timeout);
                resolve(state);
                if (socket) {
                    socket.onclose = socket.onerror = socket.onmessage = null;
                    socket.close();
                }
            }
            try {
                socket = new WebSocket('wss://' + location.host + '/ws/chat?token=health-probe');
                socket.onmessage = event => {
                    try {
                        const reply = JSON.parse(event.data);
                        finish(reply.type === 'login' && reply.code === 401 ? 'ok' : 'error');
                    } catch (_) {
                        finish('error');
                    }
                };
                socket.onerror = socket.onclose = () => finish('error');
            } catch (_) {
                finish('unknown');
            }
        });
    }

    async function run() {
        if (refresh.disabled || document.hidden) return;
        refresh.disabled = true;
        refresh.textContent = '检测中';
        try {
            const [im, admin, front, mini] = await Promise.all([
                probeChat(),
                probe(panel.dataset.adminUrl, response => response.json()),
                probe(panel.dataset.publicUrl, response => /text\/html/i.test(response.headers.get('content-type') || '') ? 'ok' : 'warning'),
                probe(panel.dataset.miniUrl, async response => {
                    const result = await response.json();
                    return Number(result.code) === 1 && Array.isArray(result.data?.data) ? 'ok' : 'warning';
                })
            ]);
            const result = {
                service: admin?.service || (admin === 'error' ? 'error' : 'unknown'),
                database: admin?.database,
                codeScan: admin?.codeScan,
                backup: admin?.backup,
                codeConfig: admin?.codeConfig,
                publicPage: front,
                im,
                miniApi: mini
            };
            panel.dataset.resources = JSON.stringify(admin?.resources || {});
            let alerts = 0;
            for (const [key, node] of checks) {
                const state = labels[result[key]] ? result[key] : 'unknown';
                node.dataset.state = state;
                node.textContent = labels[state];
                if (state !== 'ok' && state !== 'restricted') alerts++;
            }
            panel.dataset.state = alerts ? 'warning' : 'ok';
            summary.textContent = alerts ? alerts + ' 项需关注' : '已接入项正常';
            checkedAt.textContent = timeFormatter.format(new Date());
            lastRun = Date.now();
            window.dispatchEvent(new Event('admin-health:updated'));
        } finally {
            refresh.disabled = false;
            refresh.textContent = '刷新';
        }
    }

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && panel.open) panel.open = false;
    });
    refresh.addEventListener('click', run);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && Date.now() - lastRun > 90000) run();
    });
    updateClock();
    setInterval(updateClock, 30000);
    setInterval(run, 90000);
    run();
})();
