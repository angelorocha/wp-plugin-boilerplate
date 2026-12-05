import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { listFiles, writeOutputs } from '../files.js';
import { syncVersion } from '../sync-version.js';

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
