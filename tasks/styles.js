import { compileAsync } from 'sass-embedded';
import { relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { portablePath, writeOutputs } from './files.js';

export async function compileStyles(context) {
	const name = `${context.name}.min.css`;
	const result = await compileAsync(resolve(context.stylesOrigin, `${context.name}.scss`), {
		style: 'compressed',
		sourceMap: true,
		sourceMapIncludeSources: true,
	});
	const map = result.sourceMap;
	map.file = name;
	map.sources = map.sources.map((source) => source.startsWith('file:')
		? portablePath(relative(context.stylesDestination, fileURLToPath(source)))
		: source);
	await writeOutputs([
		[resolve(context.stylesDestination, `${name}.map`), JSON.stringify(map)],
		[resolve(context.stylesDestination, name), `${result.css}\n/*# sourceMappingURL=${name}.map */\n`],
	]);
}
