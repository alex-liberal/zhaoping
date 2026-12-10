define(['require', 'admin-wangeditor'], function (require, WangEditor) {
    'use strict';

    const toolbarKeys = [
        'headerSelect', '|', 'bold', 'italic', 'underline', 'through',
        'color', 'bgColor', 'fontSize', 'clearStyle', '|',
        'justifyLeft', 'justifyCenter', 'justifyRight', 'bulletedList', 'numberedList',
        'blockquote', '|', 'insertLink', 'insertImage', 'uploadImage',
        'insertTable', '|', 'undo', 'redo'
    ];
    const imageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'];

    function loadStyles() {
        ['admin-wang-style.css', 'admin-rich-text-style.css'].forEach(name => {
            const url = new URL(require.toUrl(name), document.baseURI);
            if (name === 'admin-rich-text-style.css') url.searchParams.set('v', '20261210ui177');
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
        const keys = toolbarKeys.filter(key => (key !== 'uploadImage' || options.uploadImage)
            && !(options.managedMedia && key === 'insertImage'));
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
                MENU_CONF: options.uploadImage ? {
                    uploadImage: {
                        maxNumberOfFiles: 1,
                        allowedFileTypes: types,
                        customUpload: options.uploadImage
                    }
                } : {},
                onChange: function () {
                    if (baseline !== undefined) sync();
                }
            }
        });
        WangEditor.createToolbar({
            editor,
            selector: root.querySelector('.news-editor-toolbar'),
            config: { toolbarKeys: keys }
        });
        // UI-177 把页面已有的视频、附件和源码操作并入工具区，沿用原按钮及其状态与事件。
        const toolbar = root.querySelector('.news-editor-toolbar');
        const actions = root.querySelector('.notice-editor-actions');
        if (actions) {
            const header = document.createElement('div');
            header.className = 'ui177-editor-header';
            toolbar.before(header);
            header.append(toolbar, actions);
        }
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
