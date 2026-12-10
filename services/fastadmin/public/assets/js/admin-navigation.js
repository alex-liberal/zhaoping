(function (window, document) {
    'use strict';

    const baselines = new WeakMap();
    const editable = 'input,textarea,select,[contenteditable="true"]';
    // 只比较显式标记的业务编辑表单。筛选、批量选择和普通配置无需提示。
    function editForm(form) {
        return form?.matches('form[data-warn-unsaved]') && form.method.toLowerCase() === 'post';
    }
    function values(form) {
        const entries = [];
        for (const el of form.querySelectorAll(editable)) {
            if (el.disabled || /^(button|submit|reset|image)$/.test(el.type) ||
                /^__.*token/i.test(el.name) || el.closest('.bootstrap-table thead')) continue;
            let value = el.value;
            if (el.isContentEditable) value = el.innerHTML;
            else if (el.type === 'checkbox' || el.type === 'radio') value = [el.checked, value];
            else if (el.type === 'file') value = Array.from(el.files, f => [f.name,f.size,f.lastModified]);
            else if (el.multiple && el.options) value = Array.from(el.selectedOptions, o => o.value);
            entries.push([el.name || el.id, value]);
        }
        return JSON.stringify(entries);
    }
    function remember(form) {
        if (editForm(form)) {
            if (!baselines.has(form) && window.jQuery) {
                // FastAdmin 的表单保存成功事件通过 triggerHandler 直接派发给表单。
                window.jQuery(form).on('success.form.adminNavigation', () => remember(form));
            }
            baselines.set(form, values(form));
        }
    }
    function start(event) {
        const form = event.target.closest && event.target.closest('form');
        if (editForm(form) && !baselines.has(form)) remember(form);
    }
    ['pointerdown','focusin','keydown','beforeinput'].forEach(type => document.addEventListener(type,start,true));
    function dirty() {
        return Array.from(document.forms).some(form => editForm(form) && baselines.has(form) &&
            baselines.get(form) !== values(form));
    }
    function visit(frame, fn) {
        try {
            const win = frame.contentWindow;
            return fn(win) || Array.from(win.document.querySelectorAll('iframe')).some(child => visit(child,fn));
        } catch (_) { return false; } // 跨域预览不属于后台表单。
    }
    function frameDirty(frame) { return visit(frame, win => win.AdminNavigation && win.AdminNavigation.dirty()); }
    function acceptFrame(frame) {
        visit(frame, win => { if (win.AdminNavigation) win.AdminNavigation.accept(); });
    }
    function ask() {
        return window.AdminConfirm.ask('该页面有未保存的内容，离开后将丢失本次修改。',
            {title:'离开当前页面',cancelLabel:'去保存',confirmLabel:'确认离开'});
    }
    function accept() { Array.from(document.forms).forEach(remember); }
    window.AdminNavigation = {dirty,frameDirty,acceptFrame,ask,accept,remember};

    // 在菜单高亮或 Bootstrap 激活标签之前拦截真实点击。程序触发的切换由 addtabs 处理。
    document.addEventListener('click', event => {
        const link = event.target.closest('.sidebar-menu a[addtabs],.nav-addtabs li[role="presentation"]');
        if (!link || event.target.closest('.close-tab')) return;
        const id = link.getAttribute('addtabs') || link.querySelector('[node-id]')?.getAttribute('node-id');
        const pane = document.querySelector('.tab-addtabs [role="tabpanel"].active');
        const frame = pane?.querySelector('iframe');
        if (!frame || !id || pane.id === 'con_' + id || !frameDirty(frame)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        ask().then(ok => { if (ok) { acceptFrame(frame); link.click(); } });
    },true);

    // 普通同页链接在业务处理器执行后检查，以免拦截弹窗、下载和表单内页签。
    window.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey ||
            event.shiftKey || event.altKey || link.hasAttribute('download') || (link.target && link.target !== '_self') ||
            !/^https?:/.test(link.protocol) || link.getAttribute('href').startsWith('#')) return;
        const pane = document.querySelector('.tab-addtabs [role="tabpanel"].active iframe');
        if (!dirty() && !(pane && frameDirty(pane))) return;
        event.preventDefault();
        ask().then(ok => { if (ok) location.assign(link.href); });
    });
}(window, document));
