define(['require', 'admin-wangeditor'], function (require, WangEditor) {
    'use strict';

    // 直接沿用个人 UI 组件库 UI-177 的工具顺序和分隔符。
    const toolbarKeys = [
        'headerSelect', '|', 'bold', 'italic', 'underline', 'through', 'color', 'bgColor',
        'uiHtml', 'fontSize', 'clearStyle', '|',
        'justifyLeft', 'justifyCenter', 'justifyRight', 'bulletedList', 'numberedList', 'blockquote', '|',
        'insertLink', 'insertImage', 'uploadImage', 'insertVideo', 'uploadVideo',
        'insertTable', 'uiAttachment', '|', 'undo', 'redo'
    ];
    const imageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'];
    const editorActions = new WeakMap();

    function registerAction(key, title) {
        WangEditor.Boot.registerMenu({
            key,
            factory: () => ({
                title,
                tag: 'button',
                alwaysEnable: true,
                getValue: () => false,
                isActive: () => false,
                isDisabled: () => false,
                exec: editor => editorActions.get(editor)?.[key]?.click()
            })
        });
    }
    registerAction('uiHtml', 'HTML 源码');
    registerAction('uiAttachment', '插入附件');

    function loadStyles() {
        ['admin-wang-style.css', 'admin-rich-text-style.css'].forEach(name => {
            const url = new URL(require.toUrl(name), document.baseURI);
            if (name === 'admin-rich-text-style.css') url.searchParams.set('v', '20261210ui177original');
            const absolute = url.href;
            if (Array.from(document.querySelectorAll('link[rel=stylesheet]')).some(link => link.href === absolute)) return;
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = absolute;
            document.head.appendChild(link);
        });
    }

    function plainParagraphs(value) {
        return value.split(/\r?\n/).map(line => {
            const paragraph = document.createElement('p');
            if (line) paragraph.textContent = line;
            else paragraph.appendChild(document.createElement('br'));
            return paragraph.outerHTML;
        }).join('');
    }

    const blockTags = new Set([
        'ADDRESS', 'ARTICLE', 'ASIDE', 'BLOCKQUOTE', 'DIV', 'DL', 'FIGURE', 'FOOTER',
        'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HEADER', 'HR', 'OL', 'P', 'PRE',
        'SECTION', 'TABLE', 'UL', 'VIDEO'
    ]);

    function groupInline(container, createBlock) {
        const result = document.createDocumentFragment();
        let paragraph;
        Array.from(container.childNodes).forEach(node => {
            if (blockTags.has(node.nodeName)) {
                result.appendChild(node);
                paragraph = null;
                return;
            }
            if (node.nodeType === 8) {
                node.remove();
                return;
            }
            if (!paragraph && node.nodeType === 3 && !node.textContent.trim()) {
                node.remove();
                return;
            }
            if (!paragraph) {
                paragraph = createBlock();
                result.appendChild(paragraph);
            }
            paragraph.appendChild(node);
        });
        return result;
    }

    function htmlForEditor(value, transform) {
        if (!/<[a-z][^>]*>/i.test(value)) return plainParagraphs(value);
        const template = document.createElement('template');
        template.innerHTML = value;
        // 老字段有普通 HTML，载入编辑器前剥离可执行节点及事件属性。
        template.content.querySelectorAll('script,style,iframe,object,embed,svg,math,form,template,link,meta,base').forEach(node => node.remove());
        template.content.querySelectorAll('*').forEach(node => {
            Array.from(node.attributes).forEach(attribute => {
                if (/^on/i.test(attribute.name) || attribute.name === 'srcdoc'
                    || (/^(href|src)$/i.test(attribute.name) && /^(?:javascript|vbscript|data):/i.test(attribute.value.replace(/[\s\u0000-\u001f]/g, '')))) {
                    node.removeAttribute(attribute.name);
                }
            });
        });
        if (transform) transform(template.content);

        // 把旧正文中标题包裹列表、块级元素之间的游离文本转成合法块。
        // 只规范编辑视图，未修改的正文仍提交原始 HTML。
        const blocks = template.content.querySelectorAll('div:not([data-w-e-type]),article,section,aside,header,footer,h1,h2,h3,h4,h5,h6,p');
        Array.from(blocks).reverse().forEach(block => {
            const isWrapper = /^(DIV|ARTICLE|SECTION|ASIDE|HEADER|FOOTER)$/.test(block.tagName);
            if (!isWrapper && !Array.from(block.children).some(child => blockTags.has(child.tagName))) return;
            block.replaceWith(groupInline(block, () => {
                if (!isWrapper) return block.cloneNode(false);
                const paragraph = document.createElement('p');
                if (block.hasAttribute('style')) paragraph.setAttribute('style', block.getAttribute('style'));
                return paragraph;
            }));
        });
        template.content.appendChild(groupInline(template.content, () => document.createElement('p')));
        return template.innerHTML.trim() || '<p><br></p>';
    }

    function mount(source, options = {}) {
        loadStyles();
        const root = options.root || document.createElement('div');
        if (!options.root) {
            root.className = 'news-editor';
            root.hidden = true;
            root.innerHTML = '<div class="news-editor-toolbar"></div><div class="news-editor-body"></div>';
            source.after(root);
        }

        const labels = Array.from(source.labels || []);
        const groupLabel = source.closest('.form-group')?.querySelector('label.control-label');
        if (!labels.length && groupLabel) labels.push(groupLabel);
        labels.forEach((label, index) => {
            if (!label.id) label.id = root.id ? root.id + '-label-' + index : source.id + '-rich-text-label-' + index;
        });
        const prepare = options.prepareHtml || htmlForEditor;
        const labelText = labels[0]?.textContent.trim().replace(/[:：]$/, '');
        const types = options.imageTypes || imageTypes;
        const toolbar = root.querySelector('.news-editor-toolbar');
        const actions = root.querySelector('.notice-editor-actions');
        const videoButton = actions?.querySelector('[data-pick="body-video"]');
        const attachments = actions?.querySelector('[data-pick="document"]')
            || source.form?.querySelector('.news-document-upload, #bulletin-file-pick');
        const menuConfig = {};
        if (options.uploadImage) {
            menuConfig.uploadImage = {
                maxNumberOfFiles: 1,
                allowedFileTypes: types,
                customUpload: options.uploadImage
            };
        }
        let original = source.value;
        let baseline;

        WangEditor.i18nChangeLanguage('zh-CN');
        const editor = WangEditor.createEditor({
            selector: root.querySelector('.news-editor-body'),
            html: prepare(original),
            config: {
                placeholder: options.placeholder || source.placeholder || (labelText ? '请输入' + labelText : '请输入正文'),
                hoverbarKeys: options.managedMedia
                    ? { image: { menuKeys: ['deleteImage'] } }
                    : { image: { menuKeys: ['editImage', 'viewImage', 'deleteImage'] } },
                MENU_CONF: menuConfig,
                onChange: function () {
                    if (baseline !== undefined) sync();
                }
            }
        });
        editorActions.set(editor, {uiHtml: actions?.querySelector('#notice-code-toggle'), uiAttachment: attachments});
        WangEditor.createToolbar({editor, selector: toolbar, config: {toolbarKeys}});
        // 原版上传图标打开后台已有的文件选择器，继续按素材编号插入和保存。
        if (videoButton) toolbar.addEventListener('click', event => {
            if (!event.target.closest('[data-menu-key="uploadVideo"]')) return;
            event.stopImmediatePropagation();
            videoButton.click();
        }, true);
        // 保留原版工具栏的位置和图标。页面没有相应保存能力时，停用对应的媒体入口。
        const unavailable = ['insertVideo'];
        if (!actions?.querySelector('#notice-code-toggle')) unavailable.push('uiHtml');
        if (!attachments) unavailable.push('uiAttachment');
        if (options.managedMedia) unavailable.push('insertImage');
        if (!options.uploadImage) unavailable.push('uploadImage');
        if (!videoButton) unavailable.push('uploadVideo');
        function disableUnavailable() {
            if (!toolbar.querySelector('[data-menu-key="redo"]')) return false;
            for (const key of unavailable) {
                const tool = toolbar.querySelector('[data-menu-key="' + key + '"]');
                tool.inert = true;
                tool.setAttribute('aria-disabled', 'true');
            }
            return true;
        }
        if (!disableUnavailable()) {
            const observer = new MutationObserver(() => {
                if (disableUnavailable()) observer.disconnect();
            });
            observer.observe(toolbar, {childList: true, subtree: true});
        }
        if (actions) actions.hidden = true;
        root.dataset.uiComponent = 'UI-177';
        baseline = editor.getHtml();

        const editable = root.querySelector('[contenteditable="true"]');
        if (labels.length) editable.setAttribute('aria-labelledby', labels.map(label => label.id).join(' '));
        labels.forEach(label => label.addEventListener('click', event => {
            event.preventDefault();
            if (editable.getClientRects().length) editor.focus();
        }));
        source.dataset.richTextSource = '';
        source.hidden = true;
        root.hidden = false;

        function getHtml() {
            const html = editor.getHtml();
            // 仅改标题或其他字段时，完整保存历史 HTML，不提交编辑器规范化的副本。
            return html === baseline ? original : (editor.isEmpty() ? '' : html);
        }

        function sync() {
            source.value = getHtml();
        }

        return {
            editor, editable, getHtml, sync,
            changed: () => editor.getHtml() !== baseline,
            setHtml: function (value) {
                const html = prepare(value);
                // 旧选区在重新解析正文后可能指向已经移除的节点。
                editor.deselect();
                editor.blur();
                editor.setHtml(html);
                original = value;
                baseline = editor.getHtml();
                sync();
            }
        };
    }

    async function uploadImage(file, insertImage) {
        if (!imageTypes.includes(file.type)) throw new Error('请选择 JPG、PNG、GIF、WebP 或 BMP 图片');
        const data = new FormData();
        data.append('file', file);
        const response = await fetch(Fast.api.fixurl(Config.upload.uploadurl), {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
        });
        const result = await response.json();
        if (!response.ok || Number(result.code) !== 1 || !result.data?.url) {
            throw new Error(result.msg || '图片上传失败，请重试');
        }
        insertImage(Fast.api.cdnurl(result.data.url), file.name);
    }

    function mountFields() {
        const forms = new Map();
        document.querySelectorAll('textarea.editor').forEach((source, index) => {
            if (!source.form || source.readOnly || source.disabled) return;
            if (!source.id) source.id = 'admin-rich-text-' + index;
            const form = source.form;
            if (!forms.has(form)) forms.set(form, { fields: [], uploading: 0 });
            const state = forms.get(form);
            const original = source.value;
            const required = source.required || /(?:^|[:;])required(?:;|$)/.test(source.dataset.rule || '');
            const field = mount(source, {
                uploadImage: async (file, insertImage) => {
                    state.uploading++;
                    try {
                        await uploadImage(file, insertImage);
                    } catch (error) {
                        Toastr.error(error.message || '图片上传失败，请重试');
                    } finally {
                        state.uploading--;
                    }
                }
            });
            source.required = false;
            state.fields.push({ field, original, required });
        });

        forms.forEach((state, form) => {
            function waitForUploads(event) {
                if (!state.uploading) return false;
                event.preventDefault();
                event.stopImmediatePropagation();
                Toastr.info('请等待图片上传完成');
                return true;
            }
            form.addEventListener('submit', event => {
                if (waitForUploads(event)) return;
                const empty = state.fields.find(({field, required}) => required && field.editor.isEmpty());
                if (empty) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    Toastr.error('请填写正文');
                    empty.field.editor.focus();
                    return;
                }
                state.fields.forEach(({field}) => field.sync());
            }, true);
            form.addEventListener('reset', event => {
                if (!waitForUploads(event)) setTimeout(() => state.fields.forEach(({field, original}) => field.setHtml(original)), 0);
            }, true);
        });
    }

    return { mount, mountFields, htmlForEditor };
});
