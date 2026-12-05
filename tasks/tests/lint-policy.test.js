import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, mkdtemp, rm, symlink } from 'node:fs/promises';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';
import { lintFiles, runChecks } from '../lint.js';

const project = fileURLToPath(new URL('../../', import.meta.url));

async function fixture(t) {
	const root = await mkdtemp(join(tmpdir(), 'boilerplate-lint-policy-'));
	t.after(() => rm(root, { recursive: true, force: true }));
	const config = JSON.parse(await readFile(join(project, 'config.json'), 'utf8'));
	config.adminJSOrigin = './admin/assets/custom/scripts';
	await writeFile(join(root, 'config.json'), JSON.stringify(config));
	return { root, config };
}

async function put(root, path, content = '') {
	const file = join(root, path);
	await mkdir(join(file, '..'), { recursive: true });
	await writeFile(file, content);
	return file;
}

test('lint discovers configured sources, including partials, without touching generated files', async (t) => {
	const { root, config } = await fixture(t);
	const admin = await put(root, `${config.adminJSOrigin}/nested/a.js`);
	const front = await put(root, `${config.publicJSOrigin}/public.js`);
	const partial = await put(root, `${config.adminStylesOrigin}/nested/_part.scss`);
	const style = await put(root, `${config.publicStylesOrigin}/public.scss`);
	await put(root, `${config.adminJSDestination}/generated.js`);
	await put(root, `${config.publicStyleDestination}/generated.scss`);
	await put(root, `${config.adminJSOrigin}/vendor.min.js`);
	await put(root, 'admin/assets/src/js/old.js');
	await put(root, 'node_modules/dependency.js');
	assert.deepEqual(await lintFiles(root, 'js'), [admin, front]);
	assert.deepEqual(await lintFiles(root, 'css'), [partial, style]);
});

test('lint rejects output overlap and sources outside the asset scope', async (t) => {
	const { root, config } = await fixture(t);
	config.adminJSOrigin = config.adminJSDestination;
	await writeFile(join(root, 'config.json'), JSON.stringify(config));
	await assert.rejects(lintFiles(root, 'js'), /overlaps generated assets/);
	config.adminJSOrigin = './public/assets/src/js';
	await writeFile(join(root, 'config.json'), JSON.stringify(config));
	await assert.rejects(lintFiles(root, 'js'), /Invalid lint source/);
});

test('lint does not traverse a symlinked source directory', async (t) => {
	const { root, config } = await fixture(t);
	const real = join(root, 'real');
	await mkdir(real);
	const origin = join(root, config.adminJSOrigin);
	await mkdir(join(origin, '..'), { recursive: true });
	await symlink(real, origin, process.platform === 'win32' ? 'junction' : 'dir');
	await assert.rejects(lintFiles(root, 'js'), /Symbolic link/);
});

test('combined lint reports both checks even after a failure', async () => {
	const calls = [];
	const errors = [];
	assert.equal(await runChecks(['js', 'css'], async (kind) => {
		calls.push(kind);
		if (kind === 'js') throw new Error('missing configuration');
		return true;
	}, (error) => errors.push(error)), 1);
	assert.deepEqual(calls, ['js', 'css']);
	assert.match(errors[0], /missing configuration/);
	assert.equal(await runChecks(['js', 'css'], async () => false), 0);
});

test('build and watch scripts have no lint or automatic fix lifecycle hooks', async () => {
	const { scripts } = JSON.parse(await readFile(join(project, 'package.json'), 'utf8'));
	const commands = ['build', 'build:admin', 'build:public', 'build:css', 'build:js', 'build:images', 'watch', 'watch:admin', 'watch:public', 'dev', 'clean', 'rebuild', 'version:sync'];
	for (const command of commands) {
		assert.match(scripts[command], /^gulp(?:\s|$)/);
		assert.equal(scripts[`pre${command}`], undefined);
		assert.equal(scripts[`post${command}`], undefined);
	}
	for (const command of ['install', 'prepare', 'ci']) {
		assert.equal(scripts[command], undefined);
		assert.equal(scripts[`pre${command}`], undefined);
		assert.equal(scripts[`post${command}`], undefined);
	}
	for (const file of ['gulpfile.js', 'tasks/styles.js', 'tasks/javascript.js', 'tasks/images.js', 'tasks/watch.js', 'tasks/clean.js']) {
		assert.doesNotMatch(await readFile(join(project, file), 'utf8'), /(?:eslint|stylelint|lint\.js|lint:fix)/i);
	}
	for (const command of ['lint', 'lint:js', 'lint:css', 'check']) assert.doesNotMatch(scripts[command], /--fix/);
	for (const command of ['lint:fix', 'lint:js:fix', 'lint:css:fix']) assert.match(scripts[command], /--fix/);
});
