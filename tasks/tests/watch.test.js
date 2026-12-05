import { test } from 'node:test';
import assert from 'node:assert/strict';
import { cp, mkdtemp, mkdir, readFile, rm, symlink, unlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawn } from 'node:child_process';
import { once } from 'node:events';

const project = fileURLToPath(new URL('../../', import.meta.url));
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function until(predicate, label, logs) {
	const deadline = Date.now() + 30000;
	while (Date.now() < deadline) {
		try {
			if (await predicate()) return;
		} catch (error) {
			if (error.code !== 'ENOENT') throw error;
		}
		await wait(100);
	}
	assert.fail(`Timed out waiting for ${label}.\n${logs()}`);
}

test('Gulp watch recovers from real compiler errors and preserves previous assets', { timeout: 180000 }, async (t) => {
	const root = await mkdtemp(join(tmpdir(), 'boilerplate-watch-'));
	let child;
	t.after(async () => {
		if (child && child.exitCode === null && child.signalCode === null) {
			const exited = once(child, 'exit');
			child.kill();
			await exited;
		}
		// Remove the dependency link explicitly; never traverse the real installation.
		await unlink(join(root, 'node_modules')).catch((error) => { if (error.code !== 'ENOENT') throw error; });
		await rm(root, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
	});
	for (const file of ['gulpfile.js', 'config.json', 'package.json', 'plugin-name.php']) await cp(join(project, file), join(root, file));
	await cp(join(project, 'tasks'), join(root, 'tasks'), { recursive: true });
	await symlink(join(project, 'node_modules'), join(root, 'node_modules'), process.platform === 'win32' ? 'junction' : 'dir');
	for (const name of ['admin', 'public']) {
		const assets = join(root, name, 'assets', 'src');
		for (const dir of ['sass', 'js', 'images']) await mkdir(join(assets, dir), { recursive: true });
		await writeFile(join(assets, 'sass', `${name}.scss`), '.initial { color: red; }');
		await writeFile(join(assets, 'js', `${name}.js`), 'globalThis.initial = 1;');
	}
	const admin = join(root, 'admin', 'assets');
	const front = join(root, 'public', 'assets');
	const cssSource = join(admin, 'src', 'sass', 'admin.scss');
	const jsSource = join(front, 'src', 'js', 'public.js');
	const css = join(admin, 'css', 'admin.min.css');
	const js = join(front, 'js', 'public.min.js');
	let logs = '';
	child = spawn(process.execPath, [join(root, 'node_modules', 'gulp', 'bin', 'gulp.js'), 'watch'], { cwd: root, stdio: ['ignore', 'pipe', 'pipe'], windowsHide: true });
	child.stdout.on('data', (data) => { logs += data; });
	child.stderr.on('data', (data) => { logs += data; });
	child.on('error', (error) => { logs += error.stack; });
	await until(async () => (await readFile(css, 'utf8')).includes('.initial') && (await readFile(js, 'utf8')).includes('initial'), 'initial assets', () => logs);
	const originalCss = await readFile(css);
	const originalJs = await readFile(js);
	const originalCssMap = await readFile(`${css}.map`);
	const originalJsMap = await readFile(`${js}.map`);
	await writeFile(cssSource, '.broken {');
	await writeFile(jsSource, 'const broken = ;');
	await until(() => logs.includes('[sass-compile-admin]') && logs.includes('[js-compile]'), 'compiler errors', () => logs);
	assert.deepEqual(await readFile(css), originalCss);
	assert.deepEqual(await readFile(js), originalJs);
	assert.deepEqual(await readFile(`${css}.map`), originalCssMap);
	assert.deepEqual(await readFile(`${js}.map`), originalJsMap);
	assert.equal(child.exitCode, null);
	await writeFile(cssSource, '.recovered { color: blue; }');
	await writeFile(jsSource, 'globalThis.recovered = 2;');
	await until(async () => (await readFile(css, 'utf8')).includes('.recovered') && (await readFile(js, 'utf8')).includes('recovered'), 'recovered assets', () => logs);
	assert.equal(child.exitCode, null);
});
