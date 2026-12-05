import { readFile } from 'node:fs/promises';
import { extname, relative, resolve } from 'node:path';
import sharp from 'sharp';
import { optimize } from 'svgo';
import { listFiles, writeOutputs } from './files.js';

export async function compileImages(context) {
	for (const file of await listFiles(context.imagesOrigin)) {
		const extension = extname(file).toLowerCase();
		if (!['.jpg', '.jpeg', '.png', '.gif', '.webp', '.avif', '.svg'].includes(extension)) continue;
		const input = await readFile(file);
		let output;
		switch (extension) {
			case '.svg':
				output = optimize(input.toString('utf8'), {
					path: file,
					plugins: [{ name: 'preset-default', params: { overrides: { cleanupIds: false, removeUselessDefs: false } } }],
				}).data;
				break;
			case '.jpg':
			case '.jpeg':
				output = await sharp(input).autoOrient().jpeg({ quality: 80, mozjpeg: true }).toBuffer();
				break;
			case '.png':
				output = await sharp(input).png({ compressionLevel: 9 }).toBuffer();
				break;
			// Preserve animation, frame timing, and metadata in existing assets.
			// Additional format-specific optimization belongs to the next increment.
			default:
				output = input;
		}
		await writeOutputs([[resolve(context.imagesDestination, relative(context.imagesOrigin, file)), output]]);
	}
}
