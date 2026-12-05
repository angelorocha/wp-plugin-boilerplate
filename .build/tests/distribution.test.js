import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdir, mkdtemp, readFile, writeFile, rm, symlink, readdir, utimes } from 'node:fs/promises';
import { join, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';
import { spawnSync } from 'node:child_process';
import { buildDistribution, collectDistribution, ignoreMatcher } from '../distribution.js';
import { createZip, verifyZip } from '../zip.js';
import { syncVersion } from '../../tasks/sync-version.js';

const project = fileURLToPath(new URL('../../', import.meta.url));
const noCompile = async () => {};
async function put(root, path, contents = 'fixture') {
	const file = join(root, path);
	await mkdir(dirname(file), { recursive: true });
	await writeFile(file, contents);
	return file;
}
async function fixture(t) {
	const root = await mkdtemp(join(tmpdir(), 'wpbb distribution '));
	t.after(() => rm(root, { recursive: true, force: true }));
	for (const path of ['.distignore', 'config.json', 'composer.json', 'package.json', 'package-lock.json', 'plugin-name.php', 'autoload.php', 'readme.txt', 'LICENSE', 'admin/classes/PluginInit.php', 'admin/classes/Template.php']) {
		await put(root, path, await readFile(join(project, path)));
	}
	for (const scope of ['admin', 'public']) {
		for (const [dir, ext] of [['css', 'css'], ['js', 'js']]) {
			const path = `${scope}/assets/${dir}/${scope}.min.${ext}`;
			await put(root, path, 'compiled');
			await put(root, `${path}.map`, '{}');
		}
		await put(root, `${scope}/assets/src/js/source.js`);
		await put(root, `${scope}/assets/images/nested/image.png`);
		await put(root, `${scope}/templates/index.php`);
	}
	await put(root, 'public/classes/index.php');
	await put(root, 'lang/plugin-name.po');
	return root;
}
const names = (result) => result.files.map(([name]) => name);
const build = (root, options = {}) => buildDistribution(root, { compile: noCompile, ...options });

test('ignore rules have identical slash and basename semantics on every platform', () => {
	const ignore = ignoreMatcher('# comment\r\n/admin/assets/src/\r\n*.log\r\ncache\r\n');
	assert.equal(ignore('admin/assets/src/a.js'), true);
	assert.equal(ignore('public/admin/assets/src/a.js'), false);
	assert.equal(ignore('public/cache/asset.png'), true);
	assert.equal(ignore('public/error.LOG'), true);
	assert.equal(ignore('public/cacheable.php'), false);
	assert.throws(() => ignoreMatcher('!keep.php'), /Unsupported/);
	assert.throws(() => ignoreMatcher('../outside'), /Unsupported/);
});

test('distribution keeps runtime, translations, maps and images but excludes tooling and secrets', async (t) => {
	const root = await fixture(t);
	for (const path of ['.git/config', '.github/workflows/publish.yml', '.wordpress-org/icon.png', '.nvmrc', '.idea/settings.xml', 'tests/Unit/Test.php', 'tasks/build.js', 'tools/local-helper.php', 'vendor/autoload.php', 'node_modules/foo/index.js', '.build/build_test/old.php', '.build/old.zip', '.env.production', 'admin/error.log', 'composer.lock', 'README.md', 'public/.DS_Store']) await put(root, path);
	const result = await collectDistribution(root);
	assert.equal(result.slug, 'plugin-name');
	assert.equal(result.version, '1.0.0');
	for (const path of ['plugin-name.php', 'composer.json', 'autoload.php', 'LICENSE', 'readme.txt', 'lang/plugin-name.po', 'admin/classes/PluginInit.php', 'public/classes/index.php', 'admin/assets/js/admin.min.js.map', 'public/assets/images/nested/image.png']) assert.ok(names(result).includes(`plugin-name/${path}`), path);
	for (const name of names(result)) assert.doesNotMatch(name, /(?:\/src\/|\/vendor\/|\/node_modules\/|\/\.git|\/\.build|\/\.wordpress-org|\/\.env|\.log$|\/tests\/|\/tasks\/|\/tools\/|\/composer\.lock$|\/README\.md$|\/\.nvmrc$)/);
});

test('configured custom asset origins are excluded', async (t) => {
	const root = await fixture(t);
	const config = JSON.parse(await readFile(join(root, 'config.json')));
	config.adminJSOrigin = './admin/assets/custom/scripts';
	await put(root, 'config.json', JSON.stringify(config));
	await put(root, 'admin/assets/custom/scripts/extra.js');
	assert.ok(!names(await collectDistribution(root)).includes('plugin-name/admin/assets/custom/scripts/extra.js'));
});

test('version synchronization includes stable tag without altering changelog or dependencies', async (t) => {
	const root = await fixture(t);
	const header = (await readFile(join(root, 'plugin-name.php'), 'utf8')).replace('Version: 1.0.0', 'Version: 2.4.0');
	await put(root, 'plugin-name.php', header);
	const before = JSON.parse(await readFile(join(root, 'package-lock.json')));
	await syncVersion(root);
	const after = JSON.parse(await readFile(join(root, 'package-lock.json')));
	assert.equal(after.version, '2.4.0');
	assert.equal(after.packages[''].version, '2.4.0');
	before.version = after.version;
	before.packages[''].version = after.packages[''].version;
	assert.deepEqual(after, before);
	const readme = await readFile(join(root, 'readme.txt'), 'utf8');
	assert.match(readme, /Stable tag: 2\.4\.0/);
	assert.match(readme, /= 1\.0\.0 =/);
	assert.equal((await collectDistribution(root)).version, '2.4.0');
});

test('no-op version sync preserves exact manifest and lockfile bytes', async (t) => {
	const root = await fixture(t);
	const paths = ['package.json', 'package-lock.json', 'readme.txt'];
	const before = await Promise.all(paths.map((path) => readFile(join(root, path))));
	await syncVersion(root);
	assert.deepEqual(await Promise.all(paths.map((path) => readFile(join(root, path)))), before);
});

test('ambiguous plugin headers and invalid stable tags fail', async (t) => {
	const root = await fixture(t);
	await put(root, 'second.php', '<?php\n/*\nPlugin Name: Other\nVersion: 1.0.0\n*/');
	await assert.rejects(build(root), /exactly one/);
	await rm(join(root, 'second.php'));
	await put(root, 'readme.txt', 'No stable tag.');
	await assert.rejects(build(root), /Stable tag/);
});

test('missing assets and excluded runtime files fail instead of shipping an incomplete plugin', async (t) => {
	const root = await fixture(t);
	await rm(join(root, 'admin/assets/js/admin.min.js'));
	await assert.rejects(build(root), /Required distribution file missing/);
	await put(root, 'admin/assets/js/admin.min.js');
	await put(root, '.distignore', 'composer.json\n');
	await assert.rejects(build(root), /composer\.json/);
});

test('runtime dependency policy rejects default or development vendor and accepts matching production vendor', async (t) => {
	const root = await fixture(t);
	await assert.rejects(collectDistribution(root, { includeVendor: true }), /No runtime/);
	const manifest = JSON.parse(await readFile(join(root, 'composer.json')));
	manifest.require['example/library'] = '^1.0';
	await put(root, 'composer.json', JSON.stringify(manifest));
	await assert.rejects(collectDistribution(root), /production-only/);
	const packages = [{ name: 'example/library', version: '1.0.0' }];
	await put(root, 'composer.lock', JSON.stringify({ packages }));
	await put(root, 'vendor/composer/installed.json', JSON.stringify({ dev: true, packages }));
	await put(root, 'vendor/autoload.php');
	await assert.rejects(collectDistribution(root, { includeVendor: true }), /production-only/);
	await put(root, 'vendor/composer/installed.json', JSON.stringify({ dev: false, packages }));
	await put(root, 'vendor/example/library/src/Library.php');
	assert.ok(names(await collectDistribution(root, { includeVendor: true })).includes('plugin-name/vendor/example/library/src/Library.php'));
});

test('ZIP writer is deterministic, supports Unicode and detects corruption', () => {
	const entries = [['sample/á.txt', Buffer.from('Hello'.repeat(100))], ['sample/empty', Buffer.alloc(0)], ['sample/a.bin', Buffer.from([1, 2, 3])]];
	const zip = createZip(entries);
	assert.deepEqual(createZip([...entries].reverse()), zip);
	verifyZip(zip, entries);
	const corrupt = Buffer.from(zip);
	corrupt[30 + Buffer.byteLength('sample/a.bin')] ^= 0xff;
	assert.throws(() => verifyZip(corrupt, entries));
	assert.throws(() => createZip([['../escape', Buffer.alloc(0)]]), /Unsafe/);
	assert.throws(() => createZip([['x/CON.txt', Buffer.alloc(0)]]), /Unsafe/);
	assert.throws(() => createZip([['x/file. ', Buffer.alloc(0)]]), /Unsafe/);
	assert.throws(() => createZip([['x/A.php', Buffer.alloc(0)], ['x/a.php', Buffer.alloc(0)]]), /Duplicate/);
});

test('packaging runs compiler first and creates matching reproducible ZIP and stage tree', async (t) => {
	const root = await fixture(t);
	let calls = 0;
	const first = await build(root, { compile: async () => { calls++; await put(root, 'admin/assets/js/admin.min.js', 'fresh'); } });
	assert.equal(calls, 1);
	assert.equal(await readFile(join(root, '.build/build_test/plugin-name/admin/assets/js/admin.min.js'), 'utf8'), 'fresh');
	await utimes(join(root, 'plugin-name.php'), new Date(), new Date());
	const second = await build(root);
	assert.equal(first.sha256, second.sha256);
	const files = (await collectDistribution(root)).files;
	verifyZip(await readFile(second.path), files);
	assert.deepEqual((await readdir(join(root, '.build'))).sort(), ['build_test', 'plugin-name.zip']);
});

test('compiler and packaging failures keep the previous verified artifact', async (t) => {
	const root = await fixture(t);
	const previous = await build(root);
	const bytes = await readFile(previous.path);
	await assert.rejects(build(root, { compile: async () => { throw new Error('compiler failure'); } }), /compiler failure/);
	assert.deepEqual(await readFile(previous.path), bytes);
	await rm(join(root, 'LICENSE'));
	await assert.rejects(build(root), /LICENSE/);
	assert.deepEqual(await readFile(previous.path), bytes);
	assert.equal(await readFile(join(root, '.build/build_test/plugin-name/LICENSE'), 'utf8'), await readFile(join(project, 'LICENSE'), 'utf8'));
});

test('a failed publication restores the previous test directory', async (t) => {
	const root = await fixture(t);
	const previous = await build(root);
	await rm(previous.path);
	await mkdir(previous.path);
	await put(root, 'admin/assets/js/admin.min.js', 'new');
	await assert.rejects(build(root), /Unexpected output type/);
	assert.equal(await readFile(join(root, '.build/build_test/plugin-name/admin/assets/js/admin.min.js'), 'utf8'), 'compiled');
});

test('concurrent distribution runs cannot replace an existing session lock', async (t) => {
	const root = await fixture(t);
	await put(root, '.build/distribution.lock/owner');
	await assert.rejects(build(root), /Another distribution build/);
	assert.equal(await readFile(join(root, '.build/distribution.lock/owner'), 'utf8'), 'fixture');
});

test('symlinked output or included files are rejected', async (t) => {
	const root = await fixture(t);
	try { await symlink(join(root, 'LICENSE'), join(root, 'alias.php')); }
	catch (error) { if (['EPERM', 'EACCES', 'ENOSYS'].includes(error.code)) return t.skip('Symlinks unavailable'); throw error; }
	await assert.rejects(build(root), /Symbolic links/);
	await rm(join(root, 'alias.php'));
	await mkdir(join(root, '.build'), { recursive: true });
	await symlink(join(root, 'admin'), join(root, '.build/build_test'), process.platform === 'win32' ? 'junction' : 'dir');
	await assert.rejects(build(root), /Symbolic link/);
});

test('real CLI refuses missing compiler and publishes no ZIP', async (t) => {
	const root = await fixture(t);
	for (const path of ['.build/distribution.js', '.build/zip.js', 'tasks/sync-version.js', 'tasks/files.js', 'tasks/paths.js']) await put(root, path, await readFile(join(project, path)));
	const result = spawnSync(process.execPath, [join(root, '.build/distribution.js')], { cwd: root, encoding: 'utf8' });
	assert.equal(result.status, 1);
	assert.match(result.stderr, /Asset compilation failed/);
	assert.deepEqual((await readdir(join(root, '.build'))).sort(), ['distribution.js', 'zip.js']);
});

test('CLI uses the local Gulp entrypoint and propagates its exit status', async (t) => {
	const root = await fixture(t);
	for (const path of ['.build/distribution.js', '.build/zip.js', 'tasks/sync-version.js', 'tasks/files.js', 'tasks/paths.js']) await put(root, path, await readFile(join(project, path)));
	const cli = join(root, 'node_modules/gulp/bin/gulp.js');
	await put(root, 'node_modules/gulp/bin/gulp.js', "const fs = require('node:fs'); fs.writeFileSync('admin/assets/js/admin.min.js', 'compiled by CLI fixture');");
	const invoke = () => spawnSync(process.execPath, [join(root, '.build/distribution.js')], { cwd: tmpdir(), encoding: 'utf8' });
	const first = invoke();
	assert.equal(first.status, 0, first.stderr);
	const path = join(root, '.build/plugin-name.zip');
	const zip = await readFile(path);
	assert.equal(await readFile(join(root, '.build/build_test/plugin-name/admin/assets/js/admin.min.js'), 'utf8'), 'compiled by CLI fixture');
	await writeFile(cli, 'process.exitCode = 7;');
	const second = invoke();
	assert.equal(second.status, 1);
	assert.match(second.stderr, /Asset compilation failed \(7\)/);
	assert.deepEqual(await readFile(path), zip);
});
