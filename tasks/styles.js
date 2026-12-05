import { compileAsync } from 'sass-embedded';
import { relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { portablePath, writeOutputs } from './files.js';
import { safePath } from './paths.js';

export async function compileStyles(context) {
	const name = `${context.name}.min.css`;
	const entry = await safePath(context.root, resolve(context.stylesOrigin, `${context.name}.scss`));
	const result = await compileAsync(entry, {
		style: 'compressed',
		sourceMap: true,
		sourceMapIncludeSources: true,
	});
	const map = result.sourceMap;
	map.file = name;
	map.sources = map.sources.map((source) => source.startsWith('file:')
		? portablePath(relative(context.stylesDestination, fileURLToPath(source)))
		: source);
	await safePath(context.root, resolve(context.stylesDestination, name));
	await safePath(context.root, resolve(context.stylesDestination, `${name}.map`));
	await writeOutputs([
		[resolve(context.stylesDestination, `${name}.map`), JSON.stringify(map)],
		[resolve(context.stylesDestination, name), `${result.css}\n/*# sourceMappingURL=${name}.map */\n`],
	]);
}
