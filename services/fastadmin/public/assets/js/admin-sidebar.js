(function () {
    'use strict';

    const body = document.body;
    const sidebar = document.getElementById('admin-sidebar');
    const menu = sidebar?.querySelector('.sidebar-menu');
    if (!menu) return;
    const panes = document.querySelector('.wrapper > .tab-addtabs');
    const header = document.getElementById('header');

    const desktop = matchMedia('(min-width: 768px)');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const minWidth = 218;
    const maxWidth = 420;
    const linkOf = item => item.querySelector(':scope > a');
    const childrenOf = item => item.querySelector(':scope > .treeview-menu');
    const itemsOf = list => Array.from(list.children).filter(item => item.matches('li:not(.hidden)') && linkOf(item));
    const nameOf = link => (link.querySelector('span:first-of-type:not(.pull-right-container)')?.textContent || link.textContent).trim();
    // 同一旧图标可能用于多个业务入口，按菜单含义细分。
    const menuIcons = new Map([
        ['控制台', 'dashboard'],
        ['招聘管理', 'work'],
        ['招考管理', 'file-edit'],
        ['招聘会', 'calendar-event'],
        ['培训管理', 'education'],
        ['灵活用工', 'task'],
        ['劳务档案', 'card'],
        ['用户管理', 'usergroup'],
        ['内容管理', 'file-copy'],
        ['系统运维', 'control-platform'],
        ['常规管理', 'setting'],
        ['权限管理', 'key'],
        ['企业核查', 'check-circle'],
        ['短信配置', 'chat-message'],
        ['微信支付配置', 'wallet'],
        ['微信登录配置', 'chat-double'],
        ['招考微信登录', 'chat-double'],
        ['安全与备份', 'file-safety'],
        ['插件管理', 'app'],
        ['简历管理', 'file-search'],
        ['职位管理', 'work'],
        ['招考项目', 'folder-open'],
        ['考生与报名', 'usergroup'],
        ['复核与财务', 'wallet'],
        ['招考工作台', 'dashboard'],
        ['管理员日志', 'file-icon'],
        ['公告与考务', 'file-edit'],
        ['公告管理', 'book-open'],
        ['招考通知管理', 'chat-message'],
        ['小程序页面路径', 'desktop'],
        ['档案新增', 'file-copy'],
        ['报名与考务管理', 'task'],
        ['准考证管理', 'card'],
        ['成绩批量导入', 'cloud-upload'],
        ['招聘会管理', 'calendar-event'],
        ['招聘企业', 'building-1'],
    ]);
    function updateMenuIcons() {
        for (const icon of menu.querySelectorAll('li > a > i:first-child')) {
            const name = menuIcons.get(nameOf(icon.parentElement));
            if (name) icon.dataset.menuIcon = name;
            else delete icon.dataset.menuIcon;
            icon.setAttribute('aria-hidden', 'true');
        }
    }

    const isCollapsed = () => desktop.matches && body.classList.contains('sidebar-collapse');
    const indicator = document.createElement('li');
    indicator.className = 'admin-sidebar-indicator';
    indicator.dataset.rel = 'external';
    indicator.setAttribute('aria-hidden', 'true');
    menu.prepend(indicator);

    const resizeHandle = document.createElement('div');
    resizeHandle.className = 'admin-sidebar-resize';
    resizeHandle.tabIndex = 0;
    resizeHandle.setAttribute('role', 'separator');
    resizeHandle.setAttribute('title', '拖动调整侧栏宽度，也可按左右方向键');
    resizeHandle.setAttribute('aria-label', '调整侧栏宽度');
    resizeHandle.setAttribute('aria-orientation', 'vertical');
    resizeHandle.setAttribute('aria-controls', sidebar.id);
    resizeHandle.setAttribute('aria-valuemin', minWidth);
    resizeHandle.setAttribute('aria-valuemax', maxWidth);
    sidebar.append(resizeHandle);

    const flyout = document.createElement('nav');
    flyout.className = 'admin-sidebar-flyout';
    flyout.setAttribute('aria-label', '侧栏子菜单');
    flyout.hidden = true;
    body.append(flyout);

    let expandedWidth = minWidth;
    let current = null;
    let anchor = null;
    let resize = null;
    let frame = 0;
    let trackUntil = 0;
    const animatedMenus = new WeakMap();

    function setWidth(width) {
        expandedWidth = Math.round(Math.max(minWidth, Math.min(maxWidth, width)));
        body.style.setProperty('--admin-sidebar-width', expandedWidth + 'px');
        resizeHandle.setAttribute('aria-valuenow', expandedWidth);
    }

    function selectedLink() {
        // 溢出标签的下拉容器也会标为 active。优先以实际显示的内容页为准，
        // 回退时只读单个标签，避免误取下拉中的第一条菜单。
        const pane = panes?.querySelector(':scope > [role="tabpanel"].active[id^="con_"]');
        const tab = header?.querySelector('.nav-addtabs li[role="presentation"].active > a[node-id]');
        const tabId = pane ? pane.id.slice(4) : tab?.getAttribute('node-id');
        const links = Array.from(menu.querySelectorAll('li.active > a')).filter(link => !link.closest('li.hidden'));
        return (tabId && Array.from(menu.querySelectorAll('a[addtabs]'))
            .find(link => link.getAttribute('addtabs') === tabId && !link.closest('li.hidden')))
            || links.findLast(link => !childrenOf(link.parentElement)) || links.at(-1);
    }

    function positionIndicator() {
        let visible = selectedLink();
        while (visible && !visible.getClientRects().length) {
            const parentGroup = visible.parentElement.parentElement.closest('li');
            visible = parentGroup ? linkOf(parentGroup) : null;
        }
        if (current !== visible) {
            current?.classList.remove('admin-sidebar-current');
            visible?.classList.add('admin-sidebar-current');
            current = visible;
        }
        indicator.style.opacity = visible ? '1' : '0';
        if (!visible) return;
        const rect = visible.getBoundingClientRect();
        const origin = menu.getBoundingClientRect();
        // 延续同一个指示器，避免切换时重建节点造成闪烁。
        indicator.style.transform = `translate(${rect.left - origin.left}px, ${rect.top - origin.top}px)`;
        indicator.style.height = rect.height + 'px';
        indicator.style.width = rect.width + 'px';
    }

    function tick(now) {
        frame = 0;
        positionIndicator();
        if (anchor) positionFlyout();
        if (now < trackUntil) frame = requestAnimationFrame(tick);
    }

    function schedule(trackMotion = false) {
        if (trackMotion && !reducedMotion.matches) trackUntil = performance.now() + 350;
        if (!frame) frame = requestAnimationFrame(tick);
    }

    function updateGroups() {
        for (const sub of menu.querySelectorAll('.treeview-menu')) {
            const group = sub.parentElement;
            const trigger = linkOf(group);
            if (!trigger) continue;
            const open = isCollapsed() ? trigger === anchor
                : group.classList.contains('treeview-open') || sub.classList.contains('menu-open')
                    || (group.classList.contains('active') && sub.style.display !== 'none');
            trigger.setAttribute('aria-expanded', String(open));
            if (isCollapsed()) trigger.setAttribute('aria-controls', 'admin-sidebar-flyout');
            else trigger.removeAttribute('aria-controls');
        }
    }

    function animateChildren(group) {
        if (reducedMotion.matches) return;
        const list = childrenOf(group);
        if (!list || !group.classList.contains('treeview-open')) return;
        for (const [index, item] of itemsOf(list).entries()) {
            animatedMenus.get(item)?.cancel();
            const animation = linkOf(item).animate([{ opacity: .2, translate: '0 -5px' }, { opacity: 1, translate: '0 0' }],
                { duration: 200, delay: Math.min(index, 6) * 27, easing: 'ease-out', fill: 'backwards' });
            animatedMenus.set(item, animation);
        }
    }

    function positionFlyout() {
        if (!anchor?.isConnected || !isCollapsed()) {
            closeFlyout();
            return;
        }
        const rect = anchor.getBoundingClientRect();
        const clip = anchor.closest('.sidebar').getBoundingClientRect();
        if (rect.bottom < clip.top || rect.top > clip.bottom) {
            closeFlyout();
            return;
        }
        flyout.style.left = Math.max(8, Math.min(sidebar.getBoundingClientRect().right + 7,
            innerWidth - flyout.offsetWidth - 8)) + 'px';
        flyout.style.top = Math.max(8, Math.min(rect.top, innerHeight - flyout.offsetHeight - 8)) + 'px';
    }

    function closeFlyout(restoreFocus = false) {
        if (!anchor) return;
        const trigger = anchor;
        anchor = null;
        flyout.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus && trigger.isConnected) trigger.focus({ preventScroll: true });
    }

    function makeFlyoutList(source, selected) {
        const list = document.createElement('ul');
        for (const item of itemsOf(source)) {
            const link = linkOf(item);
            const submenu = childrenOf(item);
            const row = document.createElement('li');
            const button = document.createElement('button');
            const icon = link.querySelector(':scope > i')?.cloneNode();
            button.type = 'button';
            if (icon) {
                icon.setAttribute('aria-hidden', 'true');
                button.append(icon);
            }
            button.append(nameOf(link));
            row.append(button);
            list.append(row);
            if (submenu) {
                const children = makeFlyoutList(submenu, selected);
                children.hidden = !item.contains(selected);
                button.setAttribute('aria-expanded', String(!children.hidden));
                row.append(children);
                button.addEventListener('click', () => {
                    children.hidden = !children.hidden;
                    button.setAttribute('aria-expanded', String(!children.hidden));
                    positionFlyout();
                });
            } else {
                if (link === selected) button.setAttribute('aria-current', 'page');
                button.addEventListener('click', () => {
                    closeFlyout(true);
                    // 使用原入口，交由现有权限、标签页和未保存提醒处理。
                    link.click();
                });
            }
        }
        return list;
    }

    function openFlyout(link) {
        closeFlyout();
        anchor = link;
        const title = document.createElement('h2');
        title.textContent = nameOf(link);
        flyout.replaceChildren(title, makeFlyoutList(childrenOf(link.parentElement), selectedLink()));
        flyout.hidden = false;
        link.setAttribute('aria-expanded', 'true');
        positionFlyout();
        flyout.querySelector('button')?.focus({ preventScroll: true });
    }

    resizeHandle.addEventListener('pointerdown', event => {
        if (event.button !== 0 || event.isPrimary === false || resize) return;
        event.preventDefault();
        resizeHandle.focus({ preventScroll: true });
        resize = { id: event.pointerId, start: event.clientX, width: sidebar.offsetWidth };
        body.classList.add('admin-sidebar-resizing');
        resizeHandle.setPointerCapture(event.pointerId);
    });

    resizeHandle.addEventListener('keydown', event => {
        const widths = { ArrowLeft: expandedWidth - 16, ArrowRight: expandedWidth + 16, Home: minWidth, End: maxWidth };
        if (!Object.hasOwn(widths, event.key)) return;
        event.preventDefault();
        setWidth(widths[event.key]);
    });

    document.addEventListener('pointermove', event => {
        if (resize?.id === event.pointerId) setWidth(resize.width + event.clientX - resize.start);
    });

    for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
        document.addEventListener(type, event => {
            // 例如布局移动导致捕获提前丢失时，仍在文档层接收尚未松开的指针。
            if (type === 'lostpointercapture' && (event.buttons & 1)) return;
            if (resize?.id === event.pointerId) {
                resize = null;
                body.classList.remove('admin-sidebar-resizing');
                schedule();
            }
        });
    }

    document.addEventListener('click', event => {
        const link = event.target.closest('.sidebar-menu li > a');
        if (!link || !menu.contains(link)) return;
        const item = link.parentElement;
        if (isCollapsed() && item.parentElement === menu && childrenOf(item)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (anchor === link) closeFlyout(true);
            else openFlyout(link);
        } else if (childrenOf(item)) {
            requestAnimationFrame(() => animateChildren(item));
        }
    }, true);

    document.addEventListener('pointerdown', event => {
        if (anchor && !anchor.contains(event.target) && !flyout.contains(event.target)) closeFlyout();
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        if (anchor) closeFlyout(true);
    });
    document.addEventListener('scroll', () => { if (anchor) positionFlyout(); }, true);

    new MutationObserver(records => {
        if (records.some(record => record.type === 'childList')) {
            if (!indicator.isConnected) menu.prepend(indicator);
            updateMenuIcons();
        }
        updateGroups();
        const changedGroup = records.some(record => record.attributeName === 'class' && record.target.matches('li, ul'));
        schedule(changedGroup);
    }).observe(menu, { subtree: true, childList: true, attributes: true, attributeFilter: ['class'] });

    new MutationObserver(() => {
        if (anchor && !isCollapsed()) closeFlyout();
        updateGroups();
        schedule(true);
    }).observe(body, { attributes: true, attributeFilter: ['class'] });

    const tabChanges = new MutationObserver(records => {
        if (records.some(({ target }) => target === panes || target.parentElement === panes
            || target.closest?.('.nav-addtabs'))) schedule();
    });
    for (const container of [panes, header]) {
        if (container) tabChanges.observe(container, {
            subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'node-id']
        });
    }
    new ResizeObserver(() => schedule()).observe(sidebar);
    desktop.addEventListener('change', () => {
        if (anchor && !isCollapsed()) closeFlyout();
        updateGroups();
        schedule();
    });
    flyout.id = 'admin-sidebar-flyout';
    setWidth(expandedWidth);
    updateMenuIcons();
    updateGroups();
    sidebar.classList.add('admin-sidebar-enhanced');
    schedule();
}());
