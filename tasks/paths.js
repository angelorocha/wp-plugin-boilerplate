import { lstat } from 'node:fs/promises';
import { isAbsolute, relative, resolve, sep } from 'node:path';

export function isInside(parent, child) {
	const path = relative(parent, child);
	return path !== '' && path !== '..' && !path.startsWith(`..${sep}`) && !isAbsolute(path);
}

// Never follow a symlink or junction when writing or removing generated assets.
export async function safePath(root, file) {
	const target = resolve(file);
	if (!isInside(root, target)) throw new Error(`Path is outside the project: ${file}`);
	let current = root;
	for (const part of relative(root, target).split(sep)) {
		current = resolve(current, part);
		try {
			if ((await lstat(current)).isSymbolicLink()) throw new Error(`Symbolic link is not allowed: ${current}`);
		} catch (error) {
			if (error.code !== 'ENOENT') throw error;
		}
	}
	return target;
}

export async function validateContexts(root, contexts) {
	const paths = [];
	for (const context of contexts) {
		for (const key of ['stylesOrigin', 'stylesDestination', 'jsOrigin', 'jsDestination', 'imagesOrigin', 'imagesDestination']) {
			const path = context[key];
			if (!isInside(resolve(root, context.name, 'assets'), path)) {
				throw new Error(`Asset path must be inside ${context.name}/assets: ${path}`);
			}
			await safePath(root, path);
			paths.push(path);
		}
		await safePath(root, context.imageState);
	}
	for (let i = 0; i < paths.length; i++) {
		for (let j = i + 1; j < paths.length; j++) {
			if (paths[i] === paths[j] || isInside(paths[i], paths[j]) || isInside(paths[j], paths[i])) {
				throw new Error(`Asset directories must not overlap: ${paths[i]} and ${paths[j]}`);
			}
		}
	}
}
