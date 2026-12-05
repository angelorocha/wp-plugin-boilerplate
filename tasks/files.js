import { mkdir, readdir, rename, rm, writeFile } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';
import { dirname, relative, resolve, sep } from 'node:path';

export const portablePath = (value) => value.split(sep).join('/');

export async function listFiles(directory) {
	const files = [];
	async function visit(current) {
		for (const entry of await readdir(current, { withFileTypes: true })) {
			const path = resolve(current, entry.name);
			if (entry.isDirectory()) await visit(path);
			else if (entry.isFile()) files.push(path);
		}
	}
	try {
		await visit(directory);
	} catch (error) {
		if (error.code !== 'ENOENT' || error.path !== directory) throw error;
	}
	return files.sort((a, b) => {
		const left = portablePath(relative(directory, a));
		const right = portablePath(relative(directory, b));
		return left < right ? -1 : left > right ? 1 : 0;
	});
}

// Stage all outputs before replacing existing files. A compiler failure never
// reaches this function, so the last successful build remains available.
export async function writeOutputs(outputs) {
	const staged = [];
	try {
		for (const [file, contents] of outputs) {
			await mkdir(dirname(file), { recursive: true });
			const temporary = `${file}.${randomUUID()}.tmp`;
			staged.push([temporary, file]);
			await writeFile(temporary, contents, { flag: 'wx' });
		}
		for (const [temporary, file] of staged) await rename(temporary, file);
	} finally {
		await Promise.all(staged.map(([temporary]) => rm(temporary, { force: true })));
	}
}
