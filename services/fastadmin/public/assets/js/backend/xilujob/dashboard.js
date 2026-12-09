define(['jquery', 'bootstrap', 'backend', 'table', 'form', 'template', 'echarts', 'echarts-theme'], function ($, undefined, Backend, Table, Form, Template, Echarts) {
    var echartArr = [];

    var dateRange = {'order':''};
    var Controller = {
        index: function () {
            // 原版统计视图才请求业务数据并初始化图表。
            if (document.getElementById('overview-trend')) {
                Controller.api.overview();
                return;
            }
            if (!document.getElementById('echart_order')) return;
            // 表单绑定事件
            Form.api.bindevent($("form[role=form]"));
            setTimeout(function () {
                Controller.api.getChartData({'type': 'order', 'dateType': 'day', 'dateRange': ''});
            },500)
            //切换显示类型
            // $(document).on("click", ".btn-filter", function () {
            //     $(this).addClass('btn-danger').removeClass('btn-success').siblings('.btn-filter').addClass('btn-success').removeClass('btn-danger');
            //     var type = $(this).closest('.echart').data('type');
            //     var dateType = $(this).data('type');
            //     var range = $(this).siblings('.input-group').children(".datetimerange").val();
            //     dateRange[type] = range;
            //     var data = {'type': type, 'dateType': dateType, 'dateRange': range};
            //     Controller.api.getChartData(data);
            // });

            // 日历失焦
            $(".datetimerange").on("blur", function () {
                var type = $(this).closest('.echart').data('type');

                //优化 触发多次失焦
                if(dateRange[type] == $(this).val() && dateRange[type] != '') return false;

                var dateType = $(this).closest('.input-group').siblings('.btn-danger').data('type');
                var range = $(this).val();
                dateRange[type] = range;
                var data = {'type': type, 'dateType': dateType, 'dateRange': range};
                Controller.api.getChartData(data);
            });

            //刷新
            $(document).on("click", ".btn-refresh2", function () {
                var type = $(this).closest('.echart').data('type');
                var dateType = $(this).siblings('.btn-danger').data('type');
                var range = $(this).siblings('.input-group').children(".datetimerange").val();
                dateRange[type] = range;
                var data = {'type': type, 'dateType': dateType, 'dateRange': range};
                Controller.api.getChartData(data);
            });
            //窗口切换
            $(window).resize(function(){
                //自适应窗口
                for (var key in echartArr) {
                    echartArr[key].resize();
                }
            });
        },
        api: {
            overview: function () {
                const trend = document.getElementById('overview-trend');
                const chart = Echarts.init(trend);
                const buttons = Array.from(document.querySelectorAll('[data-trend-range]'));
                const message = document.getElementById('overview-trend-message');
                let pending;
                let loadedRange;

                function dateRangeFor(range) {
                    // 用北京时间确定今天，以 UTC 日期运算避免浏览器时区和夏令时干扰。
                    const parts = new Intl.DateTimeFormat('en', {
                        timeZone:'Asia/Shanghai',year:'numeric',month:'numeric',day:'numeric'
                    }).formatToParts(new Date());
                    const part = key => Number(parts.find(entry => entry.type === key).value);
                    const today = new Date(Date.UTC(part('year'), part('month') - 1, part('day')));
                    const start = new Date(today);
                    if (range === 'half-year') {
                        // 月末对齐到目标月最后一天，避免 31 日滚入下个月。
                        start.setUTCDate(1);
                        start.setUTCMonth(start.getUTCMonth() - 6);
                        const lastDay = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + 1, 0)).getUTCDate();
                        start.setUTCDate(Math.min(today.getUTCDate(), lastDay) + 1);
                    } else {
                        start.setUTCDate(start.getUTCDate() - Number(range) + 1);
                    }
                    return start.toISOString().slice(0, 10) + ' - ' + today.toISOString().slice(0, 10);
                }

                function loadRange(button) {
                    const range = button.dataset.trendRange;
                    if (pending) pending.abort();
                    message.hidden = false;
                    message.textContent = '正在加载' + button.textContent + '趋势';
                    trend.setAttribute('aria-busy', 'true');

                    const request = $.getJSON(trend.dataset.url, {type:'order',dateType:'day',dateRange:dateRangeFor(range)});
                    pending = request;
                    function showFailure() {
                        message.textContent = loadedRange
                            ? '加载失败，仍显示' + loadedRange + '数据。点击时间范围重试。'
                            : '暂未取得趋势数据。点击时间范围重试。';
                    }
                    request.done(function (response) {
                        if (pending !== request) return;
                        const data = response && response.data;
                        if (Number(response?.code) !== 1 || !Array.isArray(data?.xAxis) || !Array.isArray(data?.series)) {
                            showFailure();
                            return;
                        }
                        const colors = ['#006eff','#0aa787','#805bd6','#df8120'];
                        const labels = ['新增企业','新增求职者','套餐订单','套餐金额'];
                        const axis = {type:'value',axisTick:{show:false},axisLine:{show:false}};
                        chart.setOption({
                            color: colors,
                            textStyle:{color:'#526985',fontFamily:'Microsoft YaHei, sans-serif',fontSize:11},
                            tooltip:{trigger:'axis',confine:true,backgroundColor:'#fff',borderColor:'#dce7fa',
                                borderWidth:1,textStyle:{color:'#193250'},axisPointer:{lineStyle:{color:'#96b9ee',type:'dashed'}}},
                            legend:{type:'scroll',top:4,icon:'circle',itemWidth:8,itemHeight:8,itemGap:14,data:labels},
                            grid:{left:4,right:6,top:49,bottom:8,containLabel:true},
                            xAxis:{type:'category',data:data.xAxis,boundaryGap:false,axisTick:{show:false},
                                axisLine:{lineStyle:{color:'#dae5f3'}},axisLabel:{margin:12,hideOverlap:true,formatter:value=>value.slice(5)}},
                            yAxis:[Object.assign({},axis,{minInterval:1,splitLine:{lineStyle:{type:'dashed',color:'#e4ecf8'}}}),
                                Object.assign({},axis,{axisLabel:{formatter:'¥{value}'},splitLine:{show:false}})],
                            series: labels.map(function (name,index) {
                                return {name,type:'line',smooth:0.18,showSymbol:false,symbol:'circle',symbolSize:6,
                                    lineStyle:{width:2.2},areaStyle:{opacity:0.055},yAxisIndex:index===3?1:0,data:data.series[index]};
                            })
                        });
                        loadedRange = button.textContent;
                        buttons.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
                        message.hidden = true;
                    }).fail(function (_, status) {
                        if (pending === request && status !== 'abort') showFailure();
                    }).always(function () {
                        if (pending !== request) return;
                        pending = null;
                        trend.removeAttribute('aria-busy');
                    });
                }
                buttons.forEach(button => button.addEventListener('click', () => loadRange(button)));
                loadRange(buttons[0]);

                if (typeof ResizeObserver === 'function') {
                    const resize = new ResizeObserver(() => chart.resize());
                    resize.observe(chart.getDom());
                } else {
                    window.addEventListener('resize', () => chart.resize());
                }

                // 同一管理后台的 iframe 复用父页面检测结果，避免对前台和小程序重复发请求。
                function showHealth() {
                    const parentPanel = window.parent.document.getElementById('admin-system-health');
                    if (!parentPanel) return;
                    document.querySelectorAll('[data-overview-health]').forEach(function (node) {
                        const check = parentPanel.querySelector('[data-check="'+node.dataset.overviewHealth+'"]');
                        if (!check) return;
                        node.textContent = check.textContent;
                        node.dataset.state = check.dataset.state || 'pending';
                    });
                    const time = parentPanel.querySelector('[data-health-time]').textContent;
                    document.getElementById('overview-health-time').textContent = time;
                }
                if (window.parent !== window) {
                    try {
                        showHealth();
                        window.parent.addEventListener('admin-health:updated',showHealth);
                        window.addEventListener('pagehide',function () {window.parent.removeEventListener('admin-health:updated',showHealth);},{once:true});
                    } catch (_) {
                        // 独立预览时保留等待检测提示。
                    }
                }
            },
            //获取表格所需数据
            getChartData: function(data){
                Fast.api.ajax({
                    url: 'xilujob/dashboard/chart_data',
                    data: data
                }, function (res) {
                    //if(data.dateRange == ''){
                    $("#echart_"+data.type).prev().find('.datetimerange').val(res.range);
                    dateRange[data.type] = res.range;
                    //}
                    Controller.api.charts(data, res);
                    return false;
                });
            },

            // 基于准备好的dom，初始化echarts实例
            charts: function (data, res) {
                var dom = 'echart_' + data.type;
                var myChart = Echarts.init(document.getElementById(dom), 'walden');
                var series = res.series;
                var seriesData = [], item = {};
                for(var i = 0; i < res.legend.length; i++){
                    item = {
                        name: res.legend[i],
                        type: 'line',
                        smooth: true,
                        areaStyle: {
                            normal: {
                            }
                        },
                        lineStyle: {
                            normal: {
                                width: 1.5
                            }
                        },
                        data: series[i]
                    };
                    seriesData.push(item);
                }
                // 指定图表的配置项和数据
                var option = {
                    title: {
                        text: '',
                        subtext: ''
                    },
                    tooltip: {
                        trigger: 'axis'
                    },
                    legend: {
                        data: res.legend,
                        left: '0'
                    },
                    color:['#08B89A','#FE973D','#4AA4DB','#FE6075','#B69B72'],
                    toolbox: {
                        show : true,
                        feature : {
                            mark : {show: true},
                            dataView : {show: true, readOnly: false,lang:['数据视图','关闭','刷新']},
                            magicType : {show: true, type: ['line', 'bar', 'stack', 'tiled']},
                            restore : {show: true},
                            saveAsImage : {show: true}
                        }
                    },
                    calculable:true,
                    xAxis: {
                        type: 'category',
                        boundaryGap: false,
                        data: res.xAxis
                    },
                    yAxis: {
                        boundaryGap: [0, '100%'],
                        type: 'value'
                    },
                    optionToContent: function(opt) {
                        var axisData = opt.xAxis[0].data;
                        var series = opt.series;
                        var table = '<table style="width:100%;text-align:center"><tbody><tr>'
                            + '<td>时间</td>'
                            + '<td>' + series[0].name + '</td>'
                            + '<td>' + series[1].name + '</td>'
                            + '<td>' + series[2].name + '</td>'
                            + '<td>' + series[3].name + '</td>'
                            + '</tr>';
                        for (var i = 0, l = axisData.length; i < l; i++) {
                            table += '<tr>'
                                + '<td>' + axisData[i] + '</td>'
                                + '<td>' + series[0].data[i] + '</td>'
                                + '<td>' + series[1].data[i] + '</td>'
                                + '<td>' + series[2].data[i] + '</td>'
                                + '<td>' + series[3].data[i] + '</td>'
                                + '</tr>';
                        }
                        table += '</tbody></table>';
                        return table;
                    },
                    contentToOption: function(){
                        Controller.api.getChartData(data);
                        return false;
                    },
                    grid: [{
                        left: '15',
                        top: '25',
                        right: '40',
                        bottom: '10',
                        containLabel: true
                    }],
                    series: seriesData
                };
                // 使用刚指定的配置项和数据显示图表。
                myChart.setOption(option);
                echartArr[data.type] = myChart;
            }
        }
    };
    return Controller;
});
