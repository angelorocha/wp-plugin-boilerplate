import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, readFile, rm, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { listFiles, writeOutputs } from '../files.js';
import { syncVersion } from '../sync-version.js';
import { orderedJavaScript } from '../order.js';
import { recoverableTask } from '../watch.js';
import { safePath, validateContexts } from '../paths.js';
import { digest, readImageState, saveImageState, pruneImages } from '../image-state.js';
import { cleanAssets } from '../clean.js';

async function temporary(t) {
	const root = await mkdtemp(join(tmpdir(), 'boilerplate-'));
	t.after(() => rm(root, { recursive: true, force: true }));
	return root;
}

test('file discovery is deterministic and recursive', async (t) => {
	const root = await temporary(t);
	await mkdir(join(root, 'sub'));
	await writeFile(join(root, 'z.js'), '');
	await writeFile(join(root, 'sub', 'a.js'), '');
	await writeFile(join(root, 'a.js'), '');
	assert.deepEqual(await listFiles(root), [join(root, 'a.js'), join(root, 'sub', 'a.js'), join(root, 'z.js')]);
});

test('output staging replaces existing files and creates directories', async (t) => {
	const root = await temporary(t);
	const file = join(root, 'output', 'bundle.js');
	await writeOutputs([[file, 'first']]);
	await writeOutputs([[file, 'second']]);
	assert.equal(await readFile(file, 'utf8'), 'second');
});

test('version synchronization updates manifest and lockfile without changing dependencies', async (t) => {
	const root = await temporary(t);
	await writeFile(join(root, 'plugin.php'), '<?php\n/**\n * Plugin Name: Sample\n * Version: 2.1.0\n */');
	const deps = { gulp: '^5.0.1' };
	await writeFile(join(root, 'package.json'), JSON.stringify({ version: '1.0.0', devDependencies: deps }));
	await writeFile(join(root, 'package-lock.json'), JSON.stringify({ version: '1.0.0', packages: { '': { version: '1.0.0', devDependencies: deps }, 'node_modules/gulp': { version: '5.0.1' } } }));
	await syncVersion(root);
	const manifest = JSON.parse(await readFile(join(root, 'package.json'), 'utf8'));
	const lock = JSON.parse(await readFile(join(root, 'package-lock.json'), 'utf8'));
	assert.equal(manifest.version, '2.1.0');
	assert.equal(lock.version, '2.1.0');
	assert.equal(lock.packages[''].version, '2.1.0');
	assert.deepEqual(manifest.devDependencies, deps);
	assert.equal(lock.packages['node_modules/gulp'].version, '5.0.1');
});

test('version synchronization works without a lockfile', async (t) => {
	const root = await temporary(t);
	await writeFile(join(root, 'plugin.php'), '<?php\n/**\n * Plugin Name: Sample\n * Version: 1.2.3\n */');
	await writeFile(join(root, 'package.json'), '{"version":"1.0.0"}');
	await syncVersion(root);
	assert.equal(JSON.parse(await readFile(join(root, 'package.json'), 'utf8')).version, '1.2.3');
	await assert.rejects(readFile(join(root, 'package-lock.json')), { code: 'ENOENT' });
});

function context(root, name = 'admin') {
	const assets = join(root, name, 'assets');
	return {
		root, name,
		stylesOrigin: join(assets, 'src', 'sass'), stylesDestination: join(assets, 'css'),
		jsOrigin: join(assets, 'src', 'js'), jsDestination: join(assets, 'js'),
		imagesOrigin: join(assets, 'src', 'images'), imagesDestination: join(assets, 'images'),
		imageState: join(root, '.build', 'asset-cache', `${name}-images.json`),
	};
}

test('explicit JavaScript order precedes deterministic fallback', async (t) => {
	const root = await temporary(t);
	await mkdir(join(root, 'sub'));
	for (const name of ['a.js', 'z.js', 'sub/b.js', 'ignored.txt']) await writeFile(join(root, name), '');
	assert.deepEqual(await orderedJavaScript(root, ['z.js', 'sub\\b.js']), [join(root, 'z.js'), join(root, 'sub', 'b.js'), join(root, 'a.js')]);
	await assert.rejects(orderedJavaScript(root, ['missing.js']), /Unknown or duplicate/);
	await assert.rejects(orderedJavaScript(root, ['z.js', 'z.js']), /Unknown or duplicate/);
});

test('staging failure preserves every previous output', async (t) => {
	const root = await temporary(t);
	const file = join(root, 'bundle.js');
	const blocked = join(root, 'blocked');
	await writeFile(file, 'previous');
	await mkdir(blocked);
	await assert.rejects(writeOutputs([[file, 'new'], [blocked, 'invalid']]), /regular file/);
	assert.equal(await readFile(file, 'utf8'), 'previous');
	assert.deepEqual(await listFiles(root), [file]);
});

test('watch recovery reports errors and serialises later work', async () => {
	const events = [];
	const errors = [];
	let attempts = 0;
	const run = recoverableTask('sample', async () => {
		const attempt = ++attempts;
		events.push(`start:${attempt}`);
		await new Promise((resolve) => setTimeout(resolve, 5));
		if (attempt === 1) throw new Error('syntax error');
		events.push(`end:${attempt}`);
	}, (message) => errors.push(message));
	await Promise.all([run(), run(), run()]);
	assert.deepEqual(events, ['start:1', 'start:2', 'end:2', 'start:3', 'end:3']);
	assert.equal(errors.length, 1);
	assert.match(errors[0], /syntax error/);
});

test('asset destinations must be disjoint and confined to their context', async (t) => {
	const root = await temporary(t);
	const admin = context(root);
	const front = context(root, 'public');
	await validateContexts(root, [admin, front]);
	await assert.rejects(validateContexts(root, [{ ...admin, stylesDestination: admin.stylesOrigin }]), /overlap/);
	await assert.rejects(validateContexts(root, [{ ...admin, stylesDestination: join(root, 'admin', 'classes') }]), /inside/);
	await assert.rejects(safePath(root, join(root, '..', 'outside')), /outside/);
});

test('output paths reject symbolic links and junctions', async (t) => {
	const root = await temporary(t);
	const real = join(root, 'real');
	await mkdir(real);
	await symlink(real, join(root, 'linked'), process.platform === 'win32' ? 'junction' : 'dir');
	await assert.rejects(safePath(root, join(root, 'linked', 'asset.js')), /Symbolic link/);
});

test('image pruning deletes only unchanged owned files', async (t) => {
	const root = await temporary(t);
	const ctx = context(root);
	const images = ctx.imagesDestination;
	await writeOutputs([[join(images, 'old.png'), 'old'], [join(images, 'edited.png'), 'edited'], [join(images, 'manual.png'), 'manual']]);
	await saveImageState(ctx, new Map([['old.png', digest('old')], ['edited.png', digest('original')]]));
	await pruneImages(ctx, await readImageState(ctx), new Map());
	await assert.rejects(readFile(join(images, 'old.png')), { code: 'ENOENT' });
	assert.equal(await readFile(join(images, 'edited.png'), 'utf8'), 'edited');
	assert.equal(await readFile(join(images, 'manual.png'), 'utf8'), 'manual');
});

test('clean preserves source files and untracked output files', async (t) => {
	const root = await temporary(t);
	const ctx = context(root);
	const source = join(ctx.stylesOrigin, 'admin.scss');
	const style = join(ctx.stylesDestination, 'admin.min.css');
	const manual = join(ctx.stylesDestination, 'manual.css');
	const image = join(ctx.imagesDestination, 'owned.png');
	await writeOutputs([[source, 'source'], [style, 'generated'], [manual, 'manual'], [image, 'owned']]);
	await saveImageState(ctx, new Map([['owned.png', digest('owned')]]));
	await cleanAssets(ctx);
	assert.equal(await readFile(source, 'utf8'), 'source');
	assert.equal(await readFile(manual, 'utf8'), 'manual');
	await assert.rejects(readFile(style), { code: 'ENOENT' });
	await assert.rejects(readFile(image), { code: 'ENOENT' });
	assert.equal((await readImageState(ctx)).size, 0);
});
