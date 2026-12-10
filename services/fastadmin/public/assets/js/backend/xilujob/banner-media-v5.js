define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) {

    var Controller = {
        index: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    index_url: 'xilujob/banner/index' + location.search,
                    add_url: 'xilujob/banner/add',
                    edit_url: 'xilujob/banner/edit',
                    del_url: 'xilujob/banner/del',
                    multi_url: 'xilujob/banner/multi',
                    table: 'xilujob_banner',
                }
            });

            var table = $("#table");
            var groupFilter = $("#banner-group-filter");
            var groupNames = {};
            $.each(Config.bannerGroups, function (key, group) {
                groupNames[key] = group.name;
                $('<option>').val(key).text(group.name).appendTo(groupFilter);
            });

            // 初始化表格
            table.bootstrapTable({
                url: $.fn.bootstrapTable.defaults.extend.index_url,
                pk: 'id',
                sortName: 'weigh',
                dblClickToEdit: false,
                queryParams: function (params) {
                    params.banner_group = groupFilter.val() || '';
                    return params;
                },
                onDblClickCell: function (field, value, row) {
                    if (field !== 'group' || !table.data('operate-edit')) return;
                    var options = table.bootstrapTable('getOptions');
                    var editUrl = Table.api.replaceurl(options.extend.edit_url, $.extend({}, row, {ids: row.id}), table);
                    Fast.api.open(editUrl, __('Edit'));
                },
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id'), operate:false},
                        {field: 'group', title: '显示位置', searchList: groupNames, formatter: function (value) { return $('<span>').text(groupNames[value] || '').prop('outerHTML'); }},
                        {field: 'url', title: 'PC 跳转链接', operate: false, formatter: function (value, row) {
                            if (row.group !== 'pc_index' && row.group !== 'pc_job_fair') return '';
                            return $('<span>').text(value || '').prop('outerHTML');
                        }},
                        {field: 'minapp_url', title: '小程序链接', operate:false},
                        {field: 'image', title: '图片 / 视频', events: Table.api.events.image, formatter: function (value, row, index) {
                            if (/\.(mp4|webm)$/i.test(value || '')) {
                                return $('<a>').attr({href: value, target: '_blank', rel: 'noopener'}).text('预览视频').prop('outerHTML');
                            }
                            return Table.api.formatter.image.call(this, value, row, index);
                        }, operate:false},
                        {field: 'show_count', title: __('展示次数'),operate:false},
                        // {field: 'view_count', title: __('View_count'),operate:false},
                        {field: 'status', title: __('Status'), searchList: {"0":__('Status 0'),"1":__('Status 1')}, formatter: Table.api.formatter.status},
                        {field: 'memo', title: '备注',operate:'like'},
                        {field: 'platform', title: '属性', operate: false, formatter: function (value, row) {
                            return row.group === 'pc_index' || row.group === 'pc_job_fair' ? 'PC 端' : '小程序';
                        }},
                        {field: 'createtime', title: __('Createtime'), operate:'RANGE', addclass:'datetimerange', autocomplete:false, formatter: Table.api.formatter.datetime},
                        {field: 'operate', title: __('Operate'), table: table, events: Table.api.events.operate, formatter: Table.api.formatter.operate}
                    ]
                ]
            });

            groupFilter.on('change', function () {
                table.trigger('uncheckbox');
                table.bootstrapTable('refresh', {pageNumber: 1});
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },
        recyclebin: function () {
            // 初始化表格参数配置
            Table.api.init({
                extend: {
                    'dragsort_url': ''
                }
            });

            var table = $("#table");

            // 初始化表格
            table.bootstrapTable({
                url: 'xilujob/banner/recyclebin' + location.search,
                pk: 'id',
                sortName: 'id',
                columns: [
                    [
                        {checkbox: true},
                        {field: 'id', title: __('Id')},
                        {
                            field: 'deletetime',
                            title: __('Deletetime'),
                            operate: 'RANGE',
                            addclass: 'datetimerange',
                            formatter: Table.api.formatter.datetime
                        },
                        {
                            field: 'operate',
                            width: '130px',
                            title: __('Operate'),
                            table: table,
                            events: Table.api.events.operate,
                            buttons: [
                                {
                                    name: 'Restore',
                                    text: __('Restore'),
                                    classname: 'btn btn-xs btn-info btn-ajax btn-restoreit',
                                    icon: 'fa fa-rotate-left',
                                    url: 'xilujob/banner/restore',
                                    refresh: true
                                },
                                {
                                    name: 'Destroy',
                                    text: __('Destroy'),
                                    classname: 'btn btn-xs btn-danger btn-ajax btn-destroyit',
                                    icon: 'fa fa-times',
                                    url: 'xilujob/banner/destroy',
                                    refresh: true
                                }
                            ],
                            formatter: Table.api.formatter.operate
                        }
                    ]
                ]
            });

            // 为表格绑定事件
            Table.api.bindevent(table);
        },

        add: function () {
            Controller.api.bindevent();
        },
        edit: function () {
            Controller.api.bindevent();
        },
        api: {
            bindevent: function () {
                var form = $("form[role=form]");
                var platforms = form.find('input[name="row[platform]"]');
                var pcFields = form.find('.banner-pc-fields');
                var picker = form.find('.banner-link-picker');
                var category = form.find('#banner-link-category');
                var article = form.find('#banner-link-article');
                var keyword = form.find('#banner-link-keyword');
                var feedback = form.find('.banner-link-feedback');
                var categoriesLoaded = false;
                var requestId = 0;

                function requestPicker(kind, params) {
                    var url = new URL(window.location.href);
                    url.searchParams.set('link_picker', kind);
                    return $.getJSON(url.href, params);
                }

                function resetArticles() {
                    article.find('option:not(:first)').remove();
                    article.val('');
                }

                picker.on('toggle', function () {
                    if (!this.open || categoriesLoaded) return;
                    feedback.text('正在加载文章分类…');
                    requestPicker('categories').done(function (data) {
                        if (!Array.isArray(data.categories)) {
                            feedback.text('文章分类暂时无法加载，请关闭后重试。');
                            return;
                        }
                        data.categories.forEach(function (item) {
                            $('<option>').val(item.id).text(item.name).appendTo(category);
                        });
                        categoriesLoaded = true;
                        feedback.text(data.categories.length ? '' : '暂无可链接的已发布文章。');
                    }).fail(function () { feedback.text('文章分类暂时无法加载，请关闭后重试。'); });
                });

                function loadArticles() {
                    var id = ++requestId;
                    resetArticles();
                    if (!category.val()) {
                        feedback.text('请先选择文章分类。');
                        return;
                    }
                    feedback.text('正在加载文章…');
                    requestPicker('articles', {category_id: category.val(), keyword: keyword.val()})
                        .done(function (data) {
                            if (id !== requestId) return;
                            if (!Array.isArray(data.articles)) {
                                feedback.text('文章暂时无法加载，请重试。');
                                return;
                            }
                            data.articles.forEach(function (item) {
                                $('<option>').val(item.url).text(item.title).appendTo(article);
                            });
                            feedback.text(data.articles.length === 50 ? '已显示前 50 条，输入标题可缩小范围。'
                                : data.articles.length ? '' : '未找到文章。');
                        }).fail(function () {
                            if (id === requestId) feedback.text('文章暂时无法加载，请重试。');
                        });
                }

                category.on('change', loadArticles);
                form.find('#banner-link-search').on('click', loadArticles);
                keyword.on('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        loadArticles();
                    }
                });
                article.on('change', function () {
                    if (this.value) form.find('#c-pc-url').val(this.value).trigger('change');
                });
                function updatePlatform() {
                    var platform = platforms.filter(':checked').val();
                    var pc = platform === 'pc' || platform === 'pc_job_fair';
                    // PC 的位置由后台指定，隐藏的必填下拉框不能参与校验或提交。
                    var group = form.find('#c-group').prop('disabled', pc);
                    if (group.data('selectpicker')) group.selectpicker('refresh');
                    form.find('.banner-minapp-fields').toggle(!pc);
                    pcFields.prop('hidden', !pc).toggle(pc).find(':input').prop('disabled', !pc);
                    form.find('#pc-banner-size').prop('hidden', platform !== 'pc').toggle(platform === 'pc');
                    form.find('#pc-fair-banner-size').prop('hidden', platform !== 'pc_job_fair').toggle(platform === 'pc_job_fair');
                    updatePoster();
                }
                function updatePoster() {
                    var video = /\.(?:mp4|webm)(?:[?#].*)?$/i.test(form.find('#c-image').val().trim());
                    var platform = platforms.filter(':checked').val();
                    var pc = platform === 'pc' || platform === 'pc_job_fair';
                    form.find('.banner-video-cover').prop('hidden', !video).toggle(video).find(':input').prop('disabled', !video);
                    form.find('.banner-pc-cover-size').prop('hidden', !pc).toggle(pc)
                        .text(platform === 'pc' ? '封面建议使用 1600 × 800 像素。' : '封面建议使用 1920 × 360 像素。');
                }
                form.find('#c-image').on('input change', updatePoster);
                platforms.on('change', updatePlatform);
                form.on('reset', function () {
                    ++requestId;
                    resetArticles();
                    picker.prop('open', false);
                    feedback.empty();
                    setTimeout(updatePlatform, 0);
                });
                updatePlatform();
                Form.api.bindevent(form);
            }
        }
    };
    return Controller;
});
