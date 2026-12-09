'use strict';
// 仓库检查扫描控制器与安装源。发布前还要核对暂存文件，并用本地完整应用测试权限。
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
function walk(dir) {
    if (!fs.existsSync(dir)) return [];
    return fs.readdirSync(dir,{withFileTypes:true}).flatMap(item => {
        const file = path.join(dir,item.name);
        return item.isDirectory() ? walk(file) : [file];
    });
}
function validate(route, code) {
    // 保留框架自带的权限管理边界。已有招聘控制器通过超级权限处理数据范围，仍检查拒绝式判断。
    if (/^(auth|general|user)\//i.test(route)) return;
    const legacy = /^xilujob\/(CompanyProfile|Resume|Member)\.php$/i.test(route);
    if ((!legacy && /isSuperAdmin\s*\(/i.test(code)) || /!\s*\$this->auth->isSuperAdmin\s*\(|仅超级管理员|auth->(?:id|username)\s*(?:===?|!==?)/i.test(code))
        throw Error(route+' 存在角色之外的硬编码限制，请核实并补充权限用例');
    if (/\$noNeed(?:Right|Login)\s*=[^;]*['"]\*['"]/i.test(code))
        throw Error(route+' 使用了通配免检');
    if (/function\s+_initialize\s*\(/i.test(code) && !/parent\s*::\s*_initialize\s*\(/i.test(code))
        throw Error(route+' 未调用公共权限初始化');
    if (/^[a-z0-9_]+\/Settings\.php$/.test(route)) {
        if (!/extends\s+(?:\\app\\common\\controller\\)?Backend\b/i.test(code) || !/function\s+index\s*\(/i.test(code))
            throw Error(route+' 配置页缺少 Backend 或 index');
    } else if (!/^(xilujob\/\w+|laborarchive\/(Person|Unit)|recruitexam\/(Exam|Workflow))\.php$/.test(route)) {
        throw Error(route+' 非标准插件入口，需登记路由并补充独立权限回归');
    }
}
// 注入历史缺陷，防止检查逻辑自身失效。
for (const bug of ['if (!$this->auth->isSuperAdmin()) return;',"$noNeedLogin=['*'];",'function _initialize() {}']) {
    assert.throws(()=>validate('fixture/Settings.php','class Settings extends Backend {function index(){} '+bug+'}'));
}
const base='application/admin/controller';
const dirs=[path.join(root,base)];
for (const name of fs.readdirSync(path.join(root,'addons'))) dirs.push(path.join(root,'addons',name,base));
const settings=new Set();
for (const dir of dirs) for (const file of walk(dir)) {
    const route=path.relative(dir,file).split(path.sep).join('/');
    if (dir!==dirs[0] && route.endsWith('.php') && !route.includes('/'))
        throw Error(route+' 插件控制器需要独立命名空间及权限回归');
    if (!route.includes('/') || !/\.php$/i.test(route)) continue;
    validate(route,fs.readFileSync(file,'utf8'));
    if (route.endsWith('/Settings.php')) {
        assert.ok(fs.existsSync(path.join(root,base,route)),route+' 缺少应用控制器');
        settings.add(route);
    }
}
assert.ok(settings.size,'未发现配置页');
console.log('PASS 插件源码与安装源检查，配置页 '+settings.size);
function runtime() {
    const php=path.resolve(root,'../php/php.exe');
    const args=['-d','extension_dir='+path.resolve(root,'../php/ext'),'-d','extension=pdo_mysql','-d','extension=mbstring'];
    for (const mode of [[],['write']]) {
        const result=spawnSync(php,[...args,path.join(__dirname,'check-plugin-login.php'),...mode],{cwd:root,encoding:'utf8'});
        // ThinkPHP 捕获异常后可能以 0 退出，所以还要确认最后一行完成标记。
        const end='PASS '+(mode.length?'POST gate':'GET pages')+' full single parent empty login sidebar search';
        if (result.status!==0 || !result.stdout.trim().endsWith(end))
            throw Error('插件权限测试失败，请在完整本地应用运行 check-plugin-login.php '+mode.join(' '));
        console.log(end);
    }
}
if (process.argv[2]==='--bundle') {
    const stage=path.resolve(process.argv[3]);
    let affected=false;
    for (const file of walk(stage)) {
        const rel=path.relative(stage,file).split(path.sep).join('/');
        if (!/(^|\/)application\/(admin\/(controller|library|view)\/|common\/controller\/Backend\.php)|^addons\/.*\.php$/i.test(rel)) continue;
        assert.ok(fs.readFileSync(file).equals(fs.readFileSync(path.join(root,rel))),rel+' 与本地验证版本不一致');
        affected=true;
    }
    if (affected) runtime();
} else if (process.argv[2]==='--runtime') runtime();
