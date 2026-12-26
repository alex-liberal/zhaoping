// 在本目录执行 node build.mjs <发布预备目录/assets/js>。依赖与许可一起打包，不提交生成物。
import {build} from 'esbuild';
import {readFile} from 'node:fs/promises';
import {join} from 'node:path';
const out=process.argv[2];
if(!out)throw Error('未指定预备目录');
const license=await readFile('node_modules/three/LICENSE','utf8');
await build({entryPoints:['terrain.js'],format:'iife',bundle:true,minify:true,legalComments:'inline',
    banner:{js:'/*! '+license+' */'},outfile:join(out,'zhida-preview-terrain.js')});
