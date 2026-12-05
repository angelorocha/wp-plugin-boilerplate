import { test } from 'node:test';
import assert from 'node:assert/strict';
import { cp, mkdtemp, mkdir, readFile, rm, symlink, unlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFile, spawn } from 'node:child_process';
import { once } from 'node:events';

const project = fileURLToPath(new URL('../../', import.meta.url));
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function fixture(t) {
	const root = await mkdtemp(join(tmpdir(), 'boilerplate-lint-'));
	t.after(async () => {
		await unlink(join(root, 'node_modules')).catch((error) => { if (error.code !== 'ENOENT') throw error; });
		await rm(root, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
	});
	for (const file of ['package.json', 'config.json', 'plugin-name.php', 'gulpfile.js', 'eslint.config.js', 'stylelint.config.js']) await cp(join(project, file), join(root, file));
	await cp(join(project, 'tasks'), join(root, 'tasks'), { recursive: true });
	await symlink(join(project, 'node_modules'), join(root, 'node_modules'), process.platform === 'win32' ? 'junction' : 'dir');
	for (const scope of ['admin', 'public']) {
		const assets = join(root, scope, 'assets', 'src');
		for (const dir of ['js', 'sass', 'images']) await mkdir(join(assets, dir), { recursive: true });
		await writeFile(join(assets, 'js', `${scope}.js`), 'jQuery(function ($) { $(document).data("ajax", global_params.ajax_url); });\n');
		await writeFile(join(assets, 'sass', `${scope}.scss`), '$accent: red;\n.sample { color: $accent; }\n');
	}
	return root;
}

function run(root, command) {
	// Use npm's actual CLI entrypoint, avoiding platform-specific shell wrappers.
	const npm = process.env.npm_execpath;
	assert.ok(npm, 'Run integration tests through npm run test:lint.');
	return new Promise((resolve, reject) => {
		execFile(process.execPath, [npm, 'run', command], { cwd: root, timeout: 60000, windowsHide: true }, (error, stdout, stderr) => {
			if (error && typeof error.code !== 'number') return reject(error);
			resolve({ code: error?.code ?? 0, output: stdout + stderr });
		});
	});
}

async function until(predicate, logs) {
	const deadline = Date.now() + 30000;
	while (Date.now() < deadline) {
		try { if (await predicate()) return; } catch (error) { if (error.code !== 'ENOENT') throw error; }
		await wait(100);
	}
	assert.fail(`Watch did not publish the expected assets.\n${logs()}`);
}

function expectSuccess(result) {
	assert.equal(result.code, 0, result.output);
}

function source(root, scope, type) {
	return join(root, scope, 'assets', 'src', type === 'js' ? 'js' : 'sass', `${scope}.${type === 'js' ? 'js' : 'scss'}`);
}

function output(root, scope, type) {
	return join(root, scope, 'assets', type, `${scope}.min.${type}`);
}

test('WordPress globals, classic scripts, SCSS partials and warning-only diagnostics are supported', { timeout: 120000 }, async (t) => {
	const root = await fixture(t);
	await writeFile(source(root, 'admin', 'js'), 'const unused = 1;\njQuery(function ($) { $(document).data("ajax", global_params.ajax_url); wp.i18n.__("Example"); });\n');
	await writeFile(join(root, 'public', 'assets', 'src', 'sass', '_part.scss'), '$accent: red;\n');
	await writeFile(source(root, 'public', 'css'), '@use "part";\n.sample { color: part.$accent; }\n');
	await mkdir(join(root, 'public', 'assets', 'js'), { recursive: true });
	await writeFile(output(root, 'public', 'js'), 'invalid generated syntax !!!');
	const result = await run(root, 'lint');
	expectSuccess(result);
	assert.match(result.output, /no-unused-vars/);
	assert.doesNotMatch(result.output, /Parsing error/);
	assert.equal(await readFile(output(root, 'public', 'js'), 'utf8'), 'invalid generated syntax !!!');
});

test('lint errors are reported independently and cannot block build or watch', { timeout: 180000 }, async (t) => {
	const root = await fixture(t);
	const js = source(root, 'public', 'js');
	const css = source(root, 'admin', 'css');
	const invalidJs = 'globalThis.probe = missingLintGlobal;\n';
	const invalidCss = '.probe { colour: red; }\n';
	await writeFile(js, invalidJs);
	await writeFile(css, invalidCss);
	const result = await run(root, 'lint');
	assert.equal(result.code, 1, result.output);
	assert.match(result.output, /no-undef/);
	assert.match(result.output, /property-no-unknown/);
	assert.equal(await readFile(js, 'utf8'), invalidJs);
	assert.equal(await readFile(css, 'utf8'), invalidCss);
	expectSuccess(await run(root, 'build'));
	assert.match(await readFile(output(root, 'public', 'js'), 'utf8'), /missingLintGlobal/);
	assert.match(await readFile(output(root, 'admin', 'css'), 'utf8'), /colour:red/);
	// A broken lint configuration must not become a compilation dependency either.
	await writeFile(join(root, 'eslint.config.js'), 'throw new Error("Lint configuration must not be loaded by build");');
	await writeFile(join(root, 'stylelint.config.js'), 'throw new Error("Lint configuration must not be loaded by build");');
	expectSuccess(await run(root, 'build'));
	// Start from fresh outputs so the readiness check cannot see a previous build.
	await rm(output(root, 'public', 'js'));
	await rm(output(root, 'admin', 'css'));
	const child = spawn(process.execPath, [join(root, 'node_modules', 'gulp', 'bin', 'gulp.js'), 'watch'], { cwd: root, stdio: ['ignore', 'pipe', 'pipe'], windowsHide: true });
	try {
		let logs = '';
		child.stdout.on('data', (data) => { logs += data; });
		child.stderr.on('data', (data) => { logs += data; });
		child.on('error', (error) => { logs += error.stack; });
		await until(async () => (await readFile(output(root, 'public', 'js'), 'utf8')).includes('missingLintGlobal') && (await readFile(output(root, 'admin', 'css'), 'utf8')).includes('colour:red'), () => logs);
		await writeFile(js, 'globalThis.updated = anotherMissingGlobal;\n');
		await writeFile(css, '.updated { colour: blue; }\n');
		await until(async () => (await readFile(output(root, 'public', 'js'), 'utf8')).includes('anotherMissingGlobal') && (await readFile(output(root, 'admin', 'css'), 'utf8')).includes('colour:blue'), () => logs);
		assert.equal(child.exitCode, null);
		assert.doesNotMatch(logs, /Lint configuration must not be loaded/);
	} finally {
		if (child.exitCode === null && child.signalCode === null) {
			const exited = once(child, 'exit');
			child.kill();
			await exited;
		}
	}
});

test('only explicit fix commands modify source files', { timeout: 120000 }, async (t) => {
	const root = await fixture(t);
	const js = source(root, 'admin', 'js');
	const css = source(root, 'public', 'css');
	const beforeJs = 'let value = 1;\nwindow.probe = value;\n';
	const beforeCss = '.probe { color: red; color: red; }\n';
	await writeFile(js, beforeJs);
	await writeFile(css, beforeCss);
	const result = await run(root, 'lint');
	assert.equal(result.code, 1, result.output);
	assert.match(result.output, /prefer-const/);
	assert.match(result.output, /declaration-block-no-duplicate-properties/);
	assert.equal(await readFile(js, 'utf8'), beforeJs);
	assert.equal(await readFile(css, 'utf8'), beforeCss);
	expectSuccess(await run(root, 'lint:fix'));
	assert.match(await readFile(js, 'utf8'), /const value/);
	assert.equal((await readFile(css, 'utf8')).match(/color\s*:/g).length, 1);
	expectSuccess(await run(root, 'check'));
});
