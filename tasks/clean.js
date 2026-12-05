import { rm } from 'node:fs/promises';
import { resolve } from 'node:path';
import { pruneImages, readImageState, saveImageState } from './image-state.js';
import { safePath } from './paths.js';

export async function cleanAssets(context) {
	const previous = await readImageState(context);
	for (const [directory, name] of [
		[context.stylesDestination, `${context.name}.min.css`],
		[context.jsDestination, `${context.name}.min.js`],
	]) {
		for (const suffix of ['', '.map']) {
			await rm(await safePath(context.root, resolve(directory, name + suffix)), { force: true });
		}
	}
	await pruneImages(context, previous, new Map());
	await saveImageState(context, new Map());
}
