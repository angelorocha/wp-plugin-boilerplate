import { extname, relative } from 'node:path';
import { listFiles, portablePath } from './files.js';

// An optional list of exact paths runs first; unlisted files follow in a
// deterministic, recursive order. Never silently ignore a misspelled entry.
export async function orderedJavaScript(directory, order = []) {
	if (!Array.isArray(order) || order.some((entry) => typeof entry !== 'string' || !entry)) {
		throw new Error('JavaScript order must be an array of relative file paths.');
	}
	const files = (await listFiles(directory)).filter((file) => extname(file) === '.js');
	const available = new Map(files.map((file) => [portablePath(relative(directory, file)), file]));
	const first = [];
	for (const entry of order) {
		const name = entry.replace(/\\/g, '/');
		if (!available.has(name)) throw new Error(`Unknown or duplicate JavaScript order entry: ${entry}`);
		first.push(available.get(name));
		available.delete(name);
	}
	return [...first, ...available.values()];
}
