import { readFile, writeFile } from 'node:fs/promises';
import { extname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { listFiles } from './files.js';
import { isInside, safePath } from './paths.js';

const project = fileURLToPath(new URL('../', import.meta.url));

// Only visit configured source directories. Generated bundles and dependencies
// are not inputs to either linter, including in explicit fix mode.
export async function lintFiles(root, kind) {
	const config = JSON.parse(await readFile(resolve(root, 'config.json'), 'utf8'));
	const directories = kind === 'js'
		? [['admin', config.adminJSOrigin], ['public', config.publicJSOrigin]]
		: [['admin', config.adminStylesOrigin], ['public', config.publicStylesOrigin]];
	const extension = kind === 'js' ? '.js' : '.scss';
	const files = [];
	for (const [scope, directory] of directories) {
		const origin = resolve(root, directory);
		if (!isInside(resolve(root, scope, 'assets'), origin)) throw new Error(`Invalid lint source: ${origin}`);
		await safePath(root, origin);
		const outputs = scope === 'admin'
			? [config.adminJSDestination, config.adminStyleDestination, config.adminImageDestFolder]
			: [config.publicJSDestination, config.publicStyleDestination, config.imageDestFolder];
		for (const destination of outputs.map((value) => resolve(root, value))) {
			if (origin === destination || isInside(origin, destination) || isInside(destination, origin)) {
				throw new Error(`Lint source overlaps generated assets: ${origin}`);
			}
		}
		files.push(...(await listFiles(origin)).filter((file) => extname(file) === extension && !file.endsWith('.min.js')));
	}
	return [...new Set(files)];
}

async function lintJavaScript(root, files, fix) {
	const { ESLint } = await import('eslint');
	const eslint = new ESLint({ cwd: root, overrideConfigFile: resolve(root, 'eslint.config.js'), fix });
	const results = await eslint.lintFiles(files);
	if (fix) await ESLint.outputFixes(results);
	const formatter = await eslint.loadFormatter('stylish');
	const report = await formatter.format(results);
	if (report) console.log(report);
	return results.some((result) => result.errorCount > 0 || result.fatalErrorCount > 0);
}

async function lintStyles(root, files, fix) {
	const { default: stylelint } = await import('stylelint');
	let failed = false;
	// Pass literal source text to avoid interpreting filenames as glob patterns.
	for (const file of files) {
		const original = await readFile(file, 'utf8');
		const result = await stylelint.lint({
			cwd: root, configFile: resolve(root, 'stylelint.config.js'),
			code: original, codeFilename: file, formatter: 'string', fix,
		});
		if (result.report) console.log(result.report);
		if (fix && typeof result.code === 'string' && result.code !== original) {
			await safePath(root, file);
			await writeFile(file, result.code, 'utf8');
		}
		failed ||= result.errored || result.results.some((entry) => entry.invalidOptionWarnings?.length > 0);
	}
	return failed;
}

// Run every requested check, even when an earlier one reports an error.
// This module is not imported by Gulp or any compilation task.
export async function runChecks(kinds, execute, reportError = console.error) {
	let failed = false;
	for (const kind of kinds) {
		try {
			if (await execute(kind)) failed = true;
		} catch (error) {
			failed = true;
			reportError(`[Lint ${kind}] ${error.message}`);
		}
	}
	return failed ? 1 : 0;
}

async function main(args) {
	const [scope = 'all', ...flags] = args;
	if (!['all', 'js', 'css'].includes(scope) || flags.some((flag) => flag !== '--fix') || flags.length > 1) {
		throw new Error('Usage: node tasks/lint.js [all|js|css] [--fix]');
	}
	const fix = flags.includes('--fix');
	return runChecks(scope === 'all' ? ['js', 'css'] : [scope], async (kind) => {
		const files = await lintFiles(project, kind);
		console.log(`[Lint ${kind}] ${files.length} source file(s)${fix ? ' (fix mode)' : ''}.`);
		if (!files.length) return false;
		const failed = await (kind === 'js' ? lintJavaScript : lintStyles)(project, files, fix);
		console.log(`[Lint ${kind}] ${failed ? 'Errors found.' : 'No errors found.'}`);
		return failed;
	});
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
	try {
		process.exitCode = await main(process.argv.slice(2));
	} catch (error) {
		console.error(error.message);
		process.exitCode = 1;
	}
}
