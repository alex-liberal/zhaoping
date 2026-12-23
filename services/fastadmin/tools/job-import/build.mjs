// 将解析依赖固定在本站，运行时不向第三方发送文档。输出目录由发布脚本指定。
import {build} from 'esbuild';
import {copyFile, mkdir, readFile, writeFile} from 'node:fs/promises';
const outdir = process.argv[2];
if (!outdir) throw Error('请指定静态资源目录');
await mkdir(outdir, {recursive:true});
await build({entryPoints:['word.js'], bundle:true, format:'iife', minify:true, outdir, legalComments:'eof'});
for (const file of ['pdf','pdf.worker']) {
    await copyFile('node_modules/pdfjs-dist/legacy/build/'+file+'.min.mjs',outdir+'/'+file+'.js');
}

await copyFile('import.js',outdir+'/import.js');
import {createRequire} from 'node:module';
import {dirname,join} from 'node:path';
const resolve = createRequire(import.meta.url).resolve;
let notices = '<!doctype html><meta charset=utf-8><title>文档导入组件许可</title>';
for (const name of ['pdfjs-dist','cfb','fflate','adler-32','crc-32']) {
    const root = dirname(resolve(name+'/package.json',{paths:[dirname(resolve('cfb'))]}));
    const license = await readFile(join(root,'LICENSE'),'utf8');
    notices += '<h2>'+name+'</h2><pre>'+license.replaceAll('&','&amp;').replaceAll('<','&lt;')+'</pre>';
}
await writeFile(join(outdir,'licenses.html'),notices);
