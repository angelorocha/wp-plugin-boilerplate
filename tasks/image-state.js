import { createHash } from 'node:crypto';
import { readFile, rm } from 'node:fs/promises';
import { relative, resolve } from 'node:path';
import { portablePath, writeOutputs } from './files.js';
import { isInside, safePath } from './paths.js';

export const digest = (data) => createHash('sha256').update(data).digest('hex');

export async function readImageState(context) {
	await safePath(context.root, context.imageState);
	let state;
	try {
		state = JSON.parse(await readFile(context.imageState, 'utf8'));
	} catch (error) {
		if (error.code === 'ENOENT') return new Map();
		throw error;
	}
	if (state.destination !== portablePath(relative(context.root, context.imagesDestination))) return new Map();
	if (!Array.isArray(state.files)) throw new Error('Invalid image ownership manifest.');
	const files = new Map();
	for (const [name, hash] of state.files) {
		const path = resolve(context.imagesDestination, name);
		if (typeof name !== 'string' || !isInside(context.imagesDestination, path) || !/^[a-f0-9]{64}$/.test(hash)) {
			throw new Error('Invalid path or hash in image ownership manifest.');
		}
		files.set(name, hash);
	}
	return files;
}

export async function saveImageState(context, files) {
	await safePath(context.root, context.imageState);
	await writeOutputs([[context.imageState, JSON.stringify({
		destination: portablePath(relative(context.root, context.imagesDestination)),
		files: [...files],
	}, null, 2) + '\n']]);
}

// Only remove files produced by a previous build, and only if they have not
// been edited manually since that build. Untracked files are never pruned.
export async function pruneImages(context, previous, current) {
	for (const [name, hash] of previous) {
		if (current.has(name)) continue;
		const path = resolve(context.imagesDestination, name);
		if (!isInside(context.imagesDestination, path)) throw new Error(`Invalid generated image: ${name}`);
		await safePath(context.root, path);
		let data;
		try {
			data = await readFile(path);
		} catch (error) {
			if (error.code === 'ENOENT') continue;
			throw error;
		}
		if (digest(data) !== hash) {
			console.warn(`[Images] Keeping manually modified file: ${name}`);
			continue;
		}
		await rm(path);
	}
}
