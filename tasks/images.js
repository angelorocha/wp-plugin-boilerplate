import { readFile } from 'node:fs/promises';
import { extname, relative, resolve } from 'node:path';
import sharp from 'sharp';
import { optimize } from 'svgo';
import { listFiles, portablePath, writeOutputs } from './files.js';
import { digest, pruneImages, readImageState, saveImageState } from './image-state.js';
import { safePath } from './paths.js';

const extensions = new Set(['.jpg', '.jpeg', '.png', '.gif', '.webp', '.avif', '.svg']);

function isAnimatedPng(input) {
	// APNG uses an acTL chunk before the first IDAT chunk.
	for (let offset = 8; offset + 12 <= input.length;) {
		const length = input.readUInt32BE(offset);
		const type = input.toString('ascii', offset + 4, offset + 8);
		if (type === 'acTL') return true;
		if (type === 'IDAT' || type === 'IEND') return false;
		offset += length + 12;
	}
	return false;
}

export async function optimizeImage(input, extension, file) {
	if (extension === '.svg') {
		// Conservative optimization: keep IDs, definitions, accessibility,
		// viewBox, styles, scripts, animation and externally referenced nodes.
		const svg = input.toString('utf8');
		if (/<(?:!DOCTYPE|script\b|foreignObject\b)|<\?xml-stylesheet/i.test(svg)) return input;
		const result = optimize(svg, {
			path: file,
			plugins: ['cleanupAttrs'],
		});
		const output = Buffer.from(result.data);
		return output.length < input.length ? output : input;
	}
	// Do not re-encode AVIF: libvips cannot guarantee AVIF sequence support.
	if (extension === '.avif') return input;
	const image = sharp(input, { animated: true });
	const metadata = await image.metadata();
	// Copy animations byte-for-byte, preserving all frames and timing.
	if ((metadata.pages ?? 1) > 1 || (extension === '.png' && isAnimatedPng(input))) return input;
	let output;
	switch (extension) {
		case '.jpg':
		case '.jpeg':
			output = await image.autoOrient().jpeg({ quality: 80, mozjpeg: true }).toBuffer();
			break;
		case '.png':
			// Preserve high-bit-depth and unusual colour spaces without conversion.
			if (metadata.depth !== 'uchar' || !['srgb', 'b-w'].includes(metadata.space)) return input;
			output = await image.keepIccProfile().png({ compressionLevel: 9 }).toBuffer();
			break;
		case '.webp':
			output = await image.webp({ lossless: true, effort: 4 }).toBuffer();
			break;
		case '.gif':
			// Even static GIFs can carry loop/timing information; preserve it.
			return input;
		default:
			return input;
	}
	return output.length < input.length ? output : input;
}

export async function compileImages(context) {
	const previous = await readImageState(context);
	const current = new Map();
	const outputs = [];
	for (const file of await listFiles(context.imagesOrigin)) {
		const extension = extname(file).toLowerCase();
		if (!extensions.has(extension)) continue;
		const name = portablePath(relative(context.imagesOrigin, file));
		const destination = await safePath(context.root, resolve(context.imagesDestination, name));
		const output = await optimizeImage(await readFile(file), extension, file);
		current.set(name, digest(output));
		outputs.push([destination, output]);
	}
	// Do not touch existing output if any input fails to process.
	await writeOutputs(outputs);
	await pruneImages(context, previous, current);
	await saveImageState(context, current);
}
