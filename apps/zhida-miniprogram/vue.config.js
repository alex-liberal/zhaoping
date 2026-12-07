// 小程序的登录面板挂载到真实页面。每次构建都注入宿主，避免重新编译后回到独立登录页。
const fs = require('fs');
const path = require('path');

module.exports = {
    chainWebpack(config) {
        // HBuilderX 的 Webpack 4 需要先转换现有源码中的可选链。
        if (process.env.UNI_PLATFORM !== 'mp-weixin' || !process.env.UNI_CLI_CONTEXT) return;
        const compilerModules = path.join(process.env.UNI_CLI_CONTEXT, 'node_modules');
        const packages = ['@babel/plugin-proposal-optional-chaining','@babel/plugin-proposal-nullish-coalescing-operator'];
        const plugins = packages.map(name => path.join(compilerModules,name)).filter(file => fs.existsSync(file));
        if (!plugins.length) return;
        config.module.rule('js').use('babel-loader').tap((options = {}) => ({
            ...options, plugins: [...(options.plugins || []), ...plugins],
        }));
    },
    configureWebpack: {
        plugins: process.env.UNI_PLATFORM === 'mp-weixin' ? [{
            apply(compiler) {
                compiler.hooks.compilation.tap('ZhidaAppEntry', compilation => {
                    compilation.hooks.normalModuleLoader.tap('ZhidaAppEntry', (_, module) => {
                        // uni-app 会给入口模块追加 createApp 转换。隔离 Babel 选项，
                        // 让入口的转换只作用于入口，避免页面挂载时重复注册应用。
                        module.loaders = module.loaders.map(loader => {
                            if (!/[\\/]babel-loader[\\/]/.test(loader.loader) || !loader.options) return loader;
                            const options = {...loader.options};
                            if (options.plugins) options.plugins = [...options.plugins];
                            return {...loader, options};
                        });
                    });
                });
                compiler.hooks.emit.tap({name:'ZhidaAuthSheet',stage:9000}, compilation => {
                    const assets = compilation.assets;
                    if (!assets['app.json']) return;
                    const read = name => Buffer.from(assets[name].source()).toString('utf8');
                    const write = (name, data) => {
                        assets[name] = {source: () => data, size: () => Buffer.byteLength(data)};
                    };
                    const app = JSON.parse(read('app.json'));
                    app.usingComponents = Object.assign({}, app.usingComponents, {
                        'zhida-auth-sheet':'/wxcomponents/zhida-auth-sheet/index',
                    });
                    write('app.json', JSON.stringify(app, null, 2));
                    const pages = app.pages.slice();
                    for (const group of app.subPackages || app.subpackages || []) {
                        for (const name of group.pages) pages.push(group.root.replace(/\/$/, '') + '/' + name);
                    }
                    const tag = '<zhida-auth-sheet id="zhida-auth-sheet"/>';
                    for (const page of pages) {
                        const name = page + '.wxml';
                        if (assets[name] && !read(name).includes(tag)) write(name, read(name) + tag);
                    }
                    const folder = 'wxcomponents/zhida-auth-sheet';
                    for (const name of fs.readdirSync(path.join(__dirname, folder))) {
                        write(folder + '/' + name, fs.readFileSync(path.join(__dirname, folder, name)));
                    }
                });
            },
        }] : [],
    },
};
