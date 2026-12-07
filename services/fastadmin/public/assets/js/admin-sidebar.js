(function () {
    'use strict';

    const body = document.body;
    const sidebar = document.getElementById('admin-sidebar');
    const menu = sidebar?.querySelector('.sidebar-menu');
    if (!menu) return;

    const desktop = matchMedia('(min-width: 768px)');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const minWidth = 218;
    const maxWidth = 420;
    const linkOf = item => item.querySelector(':scope > a');
    const childrenOf = item => item.querySelector(':scope > .treeview-menu');
    const itemsOf = list => Array.from(list.children).filter(item => item.matches('li:not(.hidden)') && linkOf(item));
    const nameOf = link => (link.querySelector('span:first-of-type:not(.pull-right-container)')?.textContent || link.textContent).trim();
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

    const announcement = document.createElement('span');
    announcement.className = 'sr-only';
    announcement.setAttribute('aria-live', 'polite');
    sidebar.append(announcement);

    let expandedWidth = 264;
    let current = null;
    let anchor = null;
    let resize = null;
    let sort = null;
    let frame = 0;
    let trackUntil = 0;
    const animations = new WeakMap();
    const animatedMenus = new WeakMap();

    function setWidth(width) {
        expandedWidth = Math.round(Math.max(minWidth, Math.min(maxWidth, width)));
        body.style.setProperty('--admin-sidebar-width', expandedWidth + 'px');
        resizeHandle.setAttribute('aria-valuenow', expandedWidth);
    }

    function decorate() {
        for (const link of menu.querySelectorAll('li > a')) {
            const item = link.parentElement;
            if (!link.hasAttribute('title')) link.title = nameOf(link);
            if (item.querySelector(':scope > .admin-sidebar-grip')) continue;
            const grip = document.createElement('button');
            grip.type = 'button';
            grip.className = 'admin-sidebar-grip';
            grip.title = '拖动排序，也可按上下方向键';
            grip.setAttribute('aria-label', '调整' + nameOf(link) + '的顺序');
            item.append(grip);
        }
    }

    function positionIndicator() {
        // 从 FastAdmin 已选标签与菜单读取状态，使原有搜索、刷新和跨页导航都能更新高亮。
        const tabId = document.querySelector('.nav-addtabs li.active [node-id]')?.getAttribute('node-id');
        const links = Array.from(menu.querySelectorAll('li.active > a'));
        const tabLink = tabId && Array.from(menu.querySelectorAll('a[addtabs]'))
            .find(link => link.getAttribute('addtabs') === tabId && !link.closest('li.hidden'));
        const selected = tabLink || links.findLast(link => !childrenOf(link.parentElement)) || links.at(-1);
        let visible = selected;
        while (visible && !visible.getClientRects().length) {
            visible = visible.parentElement.parentElement.parentElement.closest('li')?.querySelector(':scope > a');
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

    function makeFlyoutList(source) {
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
                const children = makeFlyoutList(submenu);
                children.hidden = !item.classList.contains('active');
                button.setAttribute('aria-expanded', String(!children.hidden));
                row.append(children);
                button.addEventListener('click', () => {
                    children.hidden = !children.hidden;
                    button.setAttribute('aria-expanded', String(!children.hidden));
                    positionFlyout();
                });
            } else {
                if (item.classList.contains('active')) button.setAttribute('aria-current', 'page');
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
        flyout.replaceChildren(title, makeFlyoutList(childrenOf(link.parentElement)));
        flyout.hidden = false;
        link.setAttribute('aria-expanded', 'true');
        positionFlyout();
        flyout.querySelector('button')?.focus({ preventScroll: true });
    }

    function animateReorder(list, moved, change) {
        const siblings = itemsOf(list).filter(item => item !== moved);
        const before = siblings.map(item => item.getBoundingClientRect().top);
        siblings.forEach(item => animations.get(item)?.cancel());
        change();
        if (!reducedMotion.matches) {
            siblings.forEach((item, index) => {
                const distance = before[index] - item.getBoundingClientRect().top;
                if (Math.abs(distance) < 1) return;
                animations.set(item, item.animate([{ transform: `translateY(${distance}px)` }, { transform: 'none' }],
                    { duration: 210, easing: 'cubic-bezier(.22,.8,.28,1)' }));
            });
        }
        schedule(true);
    }

    function reorderAt(y) {
        const { item, list, offsetY, ghost } = sort;
        const center = y - offsetY + ghost.offsetHeight / 2;
        const siblings = itemsOf(list);
        const index = siblings.indexOf(item);
        const listTop = list.getBoundingClientRect().top;
        const midpoint = sibling => listTop + sibling.offsetTop + linkOf(sibling).offsetHeight / 2;
        const before = siblings.slice(0, index).find(sibling => center < midpoint(sibling));
        const after = siblings.slice(index + 1).findLast(sibling => center > midpoint(sibling));
        if (before) animateReorder(list, item, () => before.before(item));
        else if (after) animateReorder(list, item, () => after.after(item));
    }

    function stopSort(cancel) {
        const { id, item, list, original, ghost, grip, scrollFrame } = sort;
        sort = null;
        cancelAnimationFrame(scrollFrame);
        if (menu.hasPointerCapture(id)) menu.releasePointerCapture(id);
        if (cancel && original.every(row => row.parentElement === list)) {
            animateReorder(list, item, () => {
                const next = original[original.indexOf(item) + 1];
                if (next) next.before(item);
                else original.at(-2)?.after(item);
            });
        }
        body.classList.remove('admin-sidebar-sorting');
        const end = linkOf(item).getBoundingClientRect();
        const start = ghost.getBoundingClientRect();
        const finish = () => {
            ghost.remove();
            item.classList.remove('admin-sidebar-sort-source');
        };
        if (reducedMotion.matches || !item.isConnected) finish();
        else {
            ghost.animate([{ left: start.left + 'px', top: start.top + 'px' },
                { left: end.left + 'px', top: end.top + 'px' }],
            { duration: 170, easing: 'ease-out', fill: 'forwards' }).finished.then(finish, finish);
        }
        if (grip.isConnected) grip.focus({ preventScroll: true });
        announcement.textContent = cancel ? '已取消菜单排序' : nameOf(linkOf(item)) + '已调整顺序';
    }

    function scrollWhileSorting() {
        if (!sort) return;
        const pane = sidebar.querySelector('.sidebar');
        const { top, bottom } = pane.getBoundingClientRect();
        const y = sort.lastY;
        const step = y < top + 28 ? -8 : y > bottom - 28 ? 8 : 0;
        const previous = pane.scrollTop;
        if (step) pane.scrollTop += step;
        if (pane.scrollTop !== previous) reorderAt(y);
        sort.scrollFrame = requestAnimationFrame(scrollWhileSorting);
    }

    menu.addEventListener('pointerdown', event => {
        const grip = event.target.closest('.admin-sidebar-grip');
        if (!grip || event.button !== 0 || event.isPrimary === false || sort || resize) return;
        const item = grip.parentElement;
        if (item.classList.contains('admin-sidebar-sort-source')) return;
        event.preventDefault();
        grip.focus({ preventScroll: true });
        const link = linkOf(item);
        const rect = link.getBoundingClientRect();
        const ghost = document.createElement('div');
        ghost.className = 'admin-sidebar-ghost';
        ghost.setAttribute('aria-hidden', 'true');
        const icon = link.querySelector(':scope > i')?.cloneNode();
        if (icon) ghost.append(icon);
        ghost.append(nameOf(link));
        Object.assign(ghost.style, { left: rect.left + 'px', top: rect.top + 'px',
            width: rect.width + 'px', height: rect.height + 'px' });
        body.append(ghost);
        const list = item.parentElement;
        sort = { id: event.pointerId, item, list, grip, ghost, original: itemsOf(list),
            offsetX: event.clientX - rect.left, offsetY: event.clientY - rect.top, lastY: event.clientY,
            scrollFrame: requestAnimationFrame(scrollWhileSorting) };
        body.classList.add('admin-sidebar-sorting');
        item.classList.add('admin-sidebar-sort-source');
        menu.setPointerCapture(event.pointerId);
    });

    menu.addEventListener('keydown', event => {
        const grip = event.target.closest('.admin-sidebar-grip');
        if (!grip || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        const item = grip.parentElement;
        const list = item.parentElement;
        const siblings = itemsOf(list);
        const up = event.key === 'ArrowUp';
        const neighbor = siblings[siblings.indexOf(item) + (up ? -1 : 1)];
        if (!neighbor) return;
        animateReorder(list, null, () => up ? neighbor.before(item) : neighbor.after(item));
        grip.focus({ preventScroll: true });
        announcement.textContent = nameOf(linkOf(item)) + '已调整顺序';
    });

    resizeHandle.addEventListener('pointerdown', event => {
        if (event.button !== 0 || event.isPrimary === false || resize || sort) return;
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
        if (sort?.id !== event.pointerId) return;
        sort.lastY = event.clientY;
        sort.ghost.style.left = event.clientX - sort.offsetX + 'px';
        sort.ghost.style.top = event.clientY - sort.offsetY + 'px';
        reorderAt(event.clientY);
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
            if (sort?.id === event.pointerId) {
                if (type === 'pointerup') reorderAt(event.clientY);
                stopSort(type !== 'pointerup');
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
        if (sort) stopSort(true);
    });
    document.addEventListener('scroll', () => { if (anchor) positionFlyout(); }, true);

    new MutationObserver(records => {
        if (records.some(record => record.type === 'childList')) {
            if (sort && !sort.item.isConnected) stopSort(true);
            if (!indicator.isConnected) menu.prepend(indicator);
            decorate();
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

    const tabs = document.querySelector('.nav-addtabs');
    if (tabs) new MutationObserver(() => schedule()).observe(tabs, {
        subtree: true, childList: true, attributes: true, attributeFilter: ['class']
    });
    new ResizeObserver(() => schedule()).observe(sidebar);
    desktop.addEventListener('change', () => {
        if (anchor && !isCollapsed()) closeFlyout();
        updateGroups();
        schedule();
    });
    flyout.id = 'admin-sidebar-flyout';
    setWidth(expandedWidth);
    decorate();
    updateGroups();
    sidebar.classList.add('admin-sidebar-enhanced');
    schedule();
}());
