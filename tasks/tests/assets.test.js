import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, mkdir, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { runInNewContext } from 'node:vm';
import sharp from 'sharp';
import { compileStyles } from '../styles.js';
import { compileJavaScript } from '../javascript.js';
import { compileImages } from '../images.js';

async function setup(t) {
	const root = await mkdtemp(join(tmpdir(), 'boilerplate-assets-'));
	t.after(() => rm(root, { recursive: true, force: true }));
	const context = {
		root, name: 'admin',
		stylesOrigin: join(root, 'src', 'sass'), stylesDestination: join(root, 'css'),
		jsOrigin: join(root, 'src', 'js'), jsDestination: join(root, 'js'),
		imagesOrigin: join(root, 'src', 'images'), imagesDestination: join(root, 'images'),
		imageState: join(root, 'state', 'images.json'),
	};
	await Promise.all([context.stylesOrigin, context.jsOrigin, context.imagesOrigin].map((directory) => mkdir(directory, { recursive: true })));
	return context;
}

async function outputPair(directory, filename) {
	return Promise.all([readFile(join(directory, filename), 'utf8'), readFile(join(directory, `${filename}.map`), 'utf8')]);
}

test('Sass compiles its entrypoint and partials with portable source maps; errors retain both outputs', async (t) => {
	const context = await setup(t);
	await writeFile(join(context.stylesOrigin, '_colors.scss'), '$accent: #ff0000;');
	await writeFile(join(context.stylesOrigin, 'admin.scss'), '@use "colors"; .sample { color: colors.$accent; }');
	await writeFile(join(context.stylesOrigin, 'unused.scss'), '.unused { color: blue; }');
	await compileStyles(context);
	const before = await outputPair(context.stylesDestination, 'admin.min.css');
	assert.match(before[0], /\.sample\{color:(?:red|#f00|#ff0000)\}/);
	assert.doesNotMatch(before[0], /\.unused/);
	const map = JSON.parse(before[1]);
	assert.equal(map.file, 'admin.min.css');
	assert.ok(map.sources.some((source) => source.endsWith('/admin.scss')));
	assert.ok(map.sources.every((source) => !source.includes('\\') && !source.startsWith('file:')));
	assert.ok(map.sourcesContent.length > 0);
	await writeFile(join(context.stylesOrigin, 'admin.scss'), '.broken {');
	await assert.rejects(compileStyles(context));
	assert.deepEqual(await outputPair(context.stylesDestination, 'admin.min.css'), before);
});

test('Terser preserves explicit execution order, modern syntax and maps; errors retain both outputs', async (t) => {
	const context = await setup(t);
	context.jsOrder = ['z.js'];
	await writeFile(join(context.jsOrigin, 'z.js'), 'globalThis.results = [];');
	await writeFile(join(context.jsOrigin, 'a.js'), 'globalThis.results.push(({ value: 42 })?.value ?? 0);');
	await compileJavaScript(context);
	const before = await outputPair(context.jsDestination, 'admin.min.js');
	const sandbox = {};
	runInNewContext(before[0], sandbox);
	assert.equal(JSON.stringify(sandbox.results), '[42]');
	const map = JSON.parse(before[1]);
	assert.equal(map.file, 'admin.min.js');
	assert.ok(map.sources.every((source) => source.startsWith('../src/js/') && !source.includes('\\')));
	assert.equal(map.sourcesContent.length, 2);
	await writeFile(join(context.jsOrigin, 'a.js'), 'const invalid = ;');
	await assert.rejects(compileJavaScript(context));
	assert.deepEqual(await outputPair(context.jsDestination, 'admin.min.js'), before);
});

test('real images retain dimensions, transparency, SVG references and original animations', async (t) => {
	const context = await setup(t);
	const source = context.imagesOrigin;
	const dest = context.imagesDestination;
	const pixel = { create: { width: 32, height: 24, channels: 4, background: { r: 255, g: 0, b: 0, alpha: 0.5 } } };
	await sharp(pixel).png({ compressionLevel: 0 }).toFile(join(source, 'transparent.png'));
	await sharp(pixel).flatten({ background: '#ffffff' }).jpeg({ quality: 100 }).toFile(join(source, 'photo.jpeg'));
	await sharp(pixel).webp({ lossless: true }).toFile(join(source, 'static.webp'));
	await sharp(pixel).avif().toFile(join(source, 'static.avif'));
	await mkdir(join(source, 'nested'));
	await writeFile(join(source, 'nested', 'icon.svg'), '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><title>Icon</title><defs><path id="external" d="M0 0L1 1"/></defs><use href="#external"/></svg>');
	await writeFile(join(source, 'index.php'), '<?php // Silence is golden.');
	for (const name of ['animated.gif', 'animated.webp', 'animated.png']) {
		await writeFile(join(source, name), await readFile(new URL(`./fixtures/${name}`, import.meta.url)));
	}
	await compileImages(context);
	for (const name of ['transparent.png', 'photo.jpeg', 'static.webp', 'static.avif']) {
		const original = await readFile(join(source, name));
		const result = await readFile(join(dest, name));
		const metadata = await sharp(result).metadata();
		assert.equal(metadata.width, 32);
		assert.equal(metadata.height, 24);
		assert.ok(result.length <= original.length);
		if (name !== 'photo.jpeg') assert.equal(metadata.hasAlpha, true);
	}
	const originalPixels = await sharp(join(source, 'transparent.png')).raw().toBuffer();
	const resultPixels = await sharp(join(dest, 'transparent.png')).raw().toBuffer();
	assert.deepEqual(resultPixels, originalPixels);
	for (const name of ['animated.gif', 'animated.webp', 'animated.png', 'static.avif']) {
		assert.deepEqual(await readFile(join(dest, name)), await readFile(join(source, name)));
	}
	const svg = await readFile(join(dest, 'nested', 'icon.svg'), 'utf8');
	assert.match(svg, /viewBox="0 0 32 32"/);
	assert.match(svg, /id="external"/);
	assert.match(svg, /href="#external"/);
	assert.match(svg, /<title>Icon<\/title>/);
	await assert.rejects(readFile(join(dest, 'index.php')), { code: 'ENOENT' });
	const before = await readFile(join(dest, 'transparent.png'));
	await writeFile(join(source, 'transparent.png'), 'not an image');
	await assert.rejects(compileImages(context));
	assert.deepEqual(await readFile(join(dest, 'transparent.png')), before);
	await rm(join(source, 'transparent.png'));
	await compileImages(context);
	await assert.rejects(readFile(join(dest, 'transparent.png')), { code: 'ENOENT' });
});
