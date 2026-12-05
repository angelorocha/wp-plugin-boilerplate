import { copyFile, lstat, mkdir, readdir, rename, rm, writeFile } from 'node:fs/promises';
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

// Stage all files before publishing. Restore previous outputs if a replacement
// fails. Temporary files live beside their destination (same filesystem).
export async function writeOutputs(outputs) {
	const staged = [];
	const destinations = new Set();
	try {
		for (const [file, contents] of outputs) {
			if (destinations.has(file)) throw new Error(`Duplicate output: ${file}`);
			destinations.add(file);
			await mkdir(dirname(file), { recursive: true });
			const entry = { file, temporary: `${file}.${randomUUID()}.tmp`, backup: null, published: false };
			staged.push(entry);
			try {
				const stat = await lstat(file);
				if (!stat.isFile() || stat.isSymbolicLink()) throw new Error(`Output is not a regular file: ${file}`);
				entry.backup = `${file}.${randomUUID()}.bak`;
				await copyFile(file, entry.backup);
			} catch (error) {
				if (error.code !== 'ENOENT') throw error;
				entry.backup = null;
			}
			await writeFile(entry.temporary, contents, { flag: 'wx' });
		}
		for (const entry of staged) {
			await rename(entry.temporary, entry.file);
			entry.published = true;
		}
	} catch (error) {
		const failures = [];
		for (const entry of staged.reverse()) {
			if (!entry.published) continue;
			try {
				if (entry.backup) await rename(entry.backup, entry.file);
				else await rm(entry.file, { force: true });
			} catch (rollbackError) {
				failures.push(rollbackError);
				// Leave the backup on disk if recovery itself fails.
				entry.backup = null;
			}
		}
		if (failures.length) throw new AggregateError([error, ...failures], 'Output replacement and rollback failed.');
		throw error;
	} finally {
		await Promise.all(staged.flatMap(({ temporary, backup }) => [temporary, backup].filter(Boolean)).map((file) => rm(file, { force: true })));
	}
}
