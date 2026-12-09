const { createReadStream, promises: fs } = require('node:fs');
const { spawn } = require('node:child_process');
const { createHash } = require('node:crypto');
const os = require('node:os');
const path = require('node:path');
const { pipeline } = require('node:stream/promises');

function run(command, args) {
  return new Promise((resolve, reject) => {
    const child = spawn(command, args, { stdio: 'inherit' });
    child.once('error', reject);
    child.once('exit', code => code === 0 ? resolve() : reject(new Error(command + ' exited ' + code)));
  });
}

async function main() {
  const [identity, target, backend, pc] = process.argv.slice(2);
  const stage = await fs.mkdtemp(path.join(os.tmpdir(), 'qujing-release-'));
  try {
    const source = path.join(stage, 'source');
    await fs.mkdir(source);
    if (backend) {
      const files = require('node:child_process').execFileSync('tar.exe', ['-tf', backend], { encoding: 'utf8' })
        .split(/\r?\n/).filter(Boolean);
      for (const file of files) {
        if (!/^(fastadmin\/(application|addons|public)\/[a-zA-Z0-9_@+.\/-]+|migrate-[a-zA-Z0-9_-]+\.php)$/.test(file)
            || file.split('/').some(part => part === '..' || part === '.')) {
          throw new Error('后端补丁包含无效路径 ' + file);
        }
      }
      const raw = path.join(stage, 'raw');
      await fs.mkdir(raw);
      await run('tar.exe', ['-xf', backend, '-C', raw]);
      for (const file of files) {
        const original = path.join(raw, file);
        if (!(await fs.lstat(original)).isFile() || !(await fs.realpath(original)).startsWith(raw + path.sep)) {
          throw new Error('后端补丁只接受普通文件 ' + file);
        }
        const destination = file.startsWith('fastadmin/')
          ? path.join(source, 'backend', file.slice('fastadmin/'.length))
          : path.join(source, 'migrations', file);
        await fs.mkdir(path.dirname(destination), { recursive: true });
        await fs.copyFile(original, destination);
      }
    }
    // 在创建上传包之前验证本次后台补丁。仅执行本地受控测试，不执行补丁里的脚本。
    if (backend && (await fs.readdir(source)).includes('backend')) {
      await run(process.execPath, [path.resolve(__dirname, '../fastadmin/ops/check-plugin-access.cjs'),
        '--bundle', path.join(source, 'backend')]);
    }
    if (process.argv.includes('--verify-only')) return;
    if (pc) await fs.copyFile(pc, path.join(source, 'pc.tar.gz'));
    const bundle = path.join(stage, 'bundle.tar.gz');
    await run('tar.exe', ['-czf', bundle, '-C', source, '.']);
    const digest = createHash('sha256');
    for await (const chunk of createReadStream(bundle)) digest.update(chunk);
    const child = spawn('ssh', ['-i', identity, '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes',
      '-o', 'StrictHostKeyChecking=yes', '-o', 'ConnectTimeout=8', '-o', 'ServerAliveInterval=15',
      '-o', 'ServerAliveCountMax=4', target, 'publish-app'], { stdio: ['pipe', 'inherit', 'inherit'] });
    const exit = new Promise((resolve, reject) => {
      child.once('error', reject);
      child.once('exit', code => code === 0 ? resolve() : reject(new Error('服务器发布失败 ' + code)));
    });
    child.stdin.write(digest.digest('hex') + '\n');
    await Promise.all([pipeline(createReadStream(bundle), child.stdin), exit]);
  } finally {
    await fs.rm(stage, { recursive: true, force: true });
  }
}

main().catch(error => { console.error(error.message); process.exitCode = 1; });
