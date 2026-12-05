import { readFile } from 'node:fs/promises';
import { relative, resolve } from 'node:path';
import { minify } from 'terser';
import { portablePath, writeOutputs } from './files.js';
import { orderedJavaScript } from './order.js';
import { safePath } from './paths.js';

export async function compileJavaScript(context) {
	const name = `${context.name}.min.js`;
	const files = await orderedJavaScript(context.jsOrigin, context.jsOrder);
	const sources = Object.create(null);
	for (const file of files) {
		sources[portablePath(relative(context.jsDestination, file))] = await readFile(file, 'utf8');
	}
	const result = files.length ? await minify(sources, {
		module: false,
		toplevel: false,
		format: { comments: 'some' },
		sourceMap: { filename: name, url: `${name}.map`, includeSources: true },
	}) : {
		code: `//# sourceMappingURL=${name}.map`,
		map: JSON.stringify({ version: 3, file: name, sources: [], names: [], mappings: '' }),
	};
	if (typeof result.code !== 'string' || typeof result.map !== 'string') {
		throw new Error(`JavaScript compilation did not produce both outputs for ${name}.`);
	}
	await safePath(context.root, resolve(context.jsDestination, name));
	await safePath(context.root, resolve(context.jsDestination, `${name}.map`));
	await writeOutputs([
		[resolve(context.jsDestination, `${name}.map`), result.map],
		[resolve(context.jsDestination, name), `${result.code}\n`],
	]);
}
