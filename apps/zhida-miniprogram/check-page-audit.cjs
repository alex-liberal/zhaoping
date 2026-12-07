// 对微信编译目录检查全部页面和组件。传入体验评分 JSON 时，同时核验实际访问过程。
// 调用方式见仓库 AGENTS.md。报告可能包含页面文本，只输出规则、路由和计数。
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const [buildDir, reportFile, ...expectedRoutes] = process.argv.slice(2);
assert.ok(buildDir, '请提供微信小程序编译目录');
const read = file => fs.readFileSync(file, 'utf8').replace(/^\uFEFF/, '');
const errors = [];
let checked = 0;

function inspectTemplates(dir) {
    for (const entry of fs.readdirSync(dir, {withFileTypes:true})) {
        if (entry.name.startsWith('.') || entry.name === 'node_modules') continue;
        const file = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            inspectTemplates(file);
        } else if (file.endsWith('.wxml')) {
            const config = file.replace(/\.wxml$/, '.json');
            if (!fs.existsSync(config)) continue;
            const {usingComponents = {}, componentPlaceholder = {}} = JSON.parse(read(config));
            const template = read(file).replace(/<!--[\s\S]*?-->/g, '');
            const tags = new Set([...template.matchAll(/<([\w:-]+)(?=[\s/>])/g)].map(match => match[1]));
            // 抽象节点和占位组件通过属性引用，允许省略同名标签。
            for (const match of template.matchAll(/\bgeneric:[\w-]+=["']([\w-]+)["']/g)) tags.add(match[1]);
            for (const tag of Object.values(componentPlaceholder)) tags.add(tag);
            for (const tag of Object.keys(usingComponents)) {
                if (!tags.has(tag)) errors.push(path.relative(buildDir, config) + ' 多余声明 ' + tag);
            }
            checked++;
        }
    }
}

assert.ok(JSON.parse(read(path.join(buildDir, 'app.json'))).pages.length, '缺少小程序入口');
inspectTemplates(buildDir);
assert.ok(checked > 0, '未找到编译后的页面');
console.log('已核对 ' + checked + ' 个页面及组件模板。');
if (reportFile) {
    const report = JSON.parse(read(reportFile));
    const tasks = new Map(report.tasks.map(task => [task.meta.id, task]));
    for (const id of ['execute-long-time', 'set-data-no-binding', 'unused-component', 'color-contrast']) {
        const item = tasks.get(id);
        if (item?.status !== 'passed' || !Array.isArray(item.details) || item.details.length) {
            errors.push(id + ' 需复核，命中 ' + (item?.details?.length ?? '未知') + ' 项');
        }
    }
    for (const item of report.tasks) {
        if (item.status === 'failed' && !errors.some(message => message.startsWith(item.meta.id + ' '))) {
            errors.push(item.meta.id + ' 体验检查未通过');
        }
    }
    // 首屏规则有时即使扣分也会标为 passed，必须读取每个页面的毫秒值。
    const timings = tasks.get('first-meaningful-time')?.details || [];
    if (!timings.length) errors.push('报告缺少首屏采样');
    for (const route of new Set(['pages/public/index', ...expectedRoutes])) {
        if (!timings.some(sample => sample.page === route)) errors.push('缺少首屏采样 ' + route);
    }
    for (const {page, time} of timings) {
        if (!Number.isFinite(time) || time <= 0 || time > 2000) errors.push(page + ' 首屏 ' + time + ' ms');
    }
    console.log('体验报告总分 ' + report.score + '，记录首屏 ' + timings.length + ' 页。');
}
if (errors.length) {
    console.error(errors.join('\n'));
    process.exitCode = 1;
}
