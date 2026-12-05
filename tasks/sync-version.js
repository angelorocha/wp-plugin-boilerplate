import { readFile } from 'node:fs/promises';
import { basename, extname, resolve } from 'node:path';
import { readdir } from 'node:fs/promises';
import { writeOutputs } from './files.js';

export async function syncVersion(root) {
	const candidates = (await readdir(root, { withFileTypes: true }))
		.filter((entry) => entry.isFile() && extname(entry.name) === '.php')
		.map((entry) => resolve(root, entry.name)).sort();
	const plugins = [];
	for (const file of candidates) {
		const header = (await readFile(file, 'utf8')).slice(0, 8192);
		if (/^\s*(?:\*\s*)?Plugin Name\s*:\s*[^\r\n]+/im.test(header)) plugins.push([file, header]);
	}
	if (plugins.length !== 1) throw new Error('Expected exactly one WordPress plugin header in the project root.');
	const [file, header] = plugins[0];
	const version = header.match(/^\s*(?:\*\s*)?Version\s*:\s*([^\r\n]+)$/im)?.[1].trim();
	if (!version || !/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/.test(version)) {
		throw new Error(`Invalid semantic version in ${basename(file)}.`);
	}
	const outputs = [];
	const manifestPath = resolve(root, 'package.json');
	const manifest = JSON.parse(await readFile(manifestPath, 'utf8'));
	if (manifest.version !== version) {
		manifest.version = version;
		outputs.push([manifestPath, JSON.stringify(manifest, null, 2) + '\n']);
	}
	const lockPath = resolve(root, 'package-lock.json');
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
	await writeOutputs(outputs);
	if (outputs.length) console.log(`[Version Sync] Updated to ${version} (${basename(file)}).`);
}
