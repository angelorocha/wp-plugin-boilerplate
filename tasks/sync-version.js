import { readFile } from 'node:fs/promises';
import { basename, extname, resolve } from 'node:path';
import { readdir } from 'node:fs/promises';
import { writeOutputs } from './files.js';
import { safePath } from './paths.js';

export async function pluginIdentity(root) {
	const candidates = (await readdir(root, { withFileTypes: true }))
		.filter((entry) => entry.isFile() && extname(entry.name) === '.php')
		.map((entry) => resolve(root, entry.name)).sort();
	const plugins = [];
	for (const file of candidates) {
		const header = (await readFile(file, 'utf8')).slice(0, 8192);
		if (/^[ \t/*#@]*Plugin Name:[ \t]*\S/im.test(header)) plugins.push([file, header]);
	}
	if (plugins.length !== 1) throw new Error('Expected exactly one WordPress plugin header in the project root.');
	const [file, header] = plugins[0];
	const version = header.match(/^[ \t/*#@]*Version:[ \t]*([^\r\n]+)$/im)?.[1].trim();
	if (!version || !/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/.test(version)) {
		throw new Error(`Invalid semantic version in ${basename(file)}.`);
	}
	return { file: basename(file), slug: basename(file, '.php'), version };
}

export async function syncVersion(root) {
	const { file, version } = await pluginIdentity(root);
	const outputs = [];
	const manifestPath = resolve(root, 'package.json');
	await safePath(root, manifestPath);
	const manifest = JSON.parse(await readFile(manifestPath, 'utf8'));
	if (manifest.version !== version) {
		manifest.version = version;
		outputs.push([manifestPath, JSON.stringify(manifest, null, 2) + '\n']);
	}
	const lockPath = resolve(root, 'package-lock.json');
	await safePath(root, lockPath);
	let lock;
	try {
		lock = JSON.parse(await readFile(lockPath, 'utf8'));
	} catch (error) {
		if (error.code !== 'ENOENT') throw error;
	}
	if (lock && (lock.version !== version || (lock.packages?.[''] && lock.packages[''].version !== version))) {
		lock.version = version;
		if (lock.packages?.['']) lock.packages[''].version = version;
		outputs.push([lockPath, JSON.stringify(lock, null, 2) + '\n']);
	}
	const readmePath = resolve(root, 'readme.txt');
	await safePath(root, readmePath);
	let readme;
	try { readme = await readFile(readmePath, 'utf8'); }
	catch (error) { if (error.code !== 'ENOENT') throw error; }
	if (readme !== undefined) {
		const stable = /^([ \t]*Stable tag:[ \t]*)([^\r\n]+)$/gim;
		const matches = [...readme.matchAll(stable)];
		if (matches.length !== 1) throw new Error('Expected exactly one Stable tag in readme.txt.');
		if (matches[0][2].trim() !== version) outputs.push([readmePath, readme.replace(stable, (_, prefix) => prefix + version)]);
	}
	await writeOutputs(outputs);
	if (outputs.length) console.log(`[Version Sync] Updated to ${version} (${file}).`);
}
