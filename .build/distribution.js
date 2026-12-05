import { lstat, mkdir, mkdtemp, readFile, readdir, realpath, rename, rm, writeFile } from 'node:fs/promises';
import { resolve, join, dirname, relative, sep } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { createZip, verifyZip } from './zip.js';
import { safePath, isInside } from '../tasks/paths.js';
import { syncVersion, pluginIdentity } from '../tasks/sync-version.js';

const portable = (value) => value.split(sep).join('/');
const compare = (a, b) => a < b ? -1 : a > b ? 1 : 0;
const mandatory = ['.git', '.build', '.github', '.wordpress-org', 'node_modules', '.idea', '.vscode', '.sass-cache', '.phpunit.cache', '.phpunit.result.cache', '.env', '.env.*', '*.zip', '*.log', '*.tmp', '*.bak', '.DS_Store', 'Thumbs.db'];
const sourceKeys = ['adminStylesOrigin', 'adminJSOrigin', 'adminImageSrcFolder', 'publicStylesOrigin', 'publicJSOrigin', 'imageSrcFolder'];

// A deliberately small, portable subset of rsync ignore syntax. Slashless
// rules match basenames at any depth; slash rules are root-relative paths.
export function ignoreMatcher(text, additional = []) {
	const rules = [...text.split(/\r?\n/), ...additional].map((line) => line.trim()).filter((line) => line && !line.startsWith('#')).map((line) => {
		const anchored = line.startsWith('/');
		const rule = line.replace(/^\//, '').replace(/\/$/, '');
		if (!rule || /[!\[\]\\:]/.test(rule) || rule.includes('**') || rule.split('/').some((part) => !part || part === '.' || part === '..')) throw new Error(`Unsupported .distignore rule: ${line}`);
		const pattern = rule.replace(/[.+^${}()|]/g, '\\$&').replace(/\*/g, '[^/]*').replace(/\?/g, '[^/]');
		return { path: anchored || rule.includes('/'), regex: new RegExp(`^${pattern}$`, 'i') };
	});
	return (path) => {
		const parts = path.split('/');
		return rules.some(({ path: anchored, regex }) => anchored ? parts.some((_, i) => regex.test(parts.slice(0, i + 1).join('/'))) : parts.some((part) => regex.test(part)));
	};
}

async function readProject(root, file) {
	await safePath(root, join(root, file));
	return readFile(join(root, file));
}

async function runtimeVendor(root, manifest, includeVendor) {
	const required = Object.keys(manifest.require ?? {}).filter((name) => !/^(php(?:-64bit|-ipv6|-zts|-debug)?|hhvm|ext-.+|lib-.+)$/.test(name));
	if (!required.length) {
		if (includeVendor) throw new Error('No runtime Composer packages are required; vendor must remain excluded.');
		return false;
	}
	if (!includeVendor) throw new Error('Runtime Composer packages require a production-only vendor directory. See README.md.');
	const installed = JSON.parse(await readProject(root, 'vendor/composer/installed.json'));
	const lock = JSON.parse(await readProject(root, 'composer.lock'));
	const production = new Map(lock.packages.map((pkg) => [pkg.name, pkg.version]));
	if (installed.dev !== false || !Array.isArray(installed.packages) || installed.packages.length !== production.size || installed.packages.some((pkg) => production.get(pkg.name) !== pkg.version)) throw new Error('vendor must match a production-only Composer install from composer.lock.');
	await readProject(root, 'vendor/autoload.php');
	return true;
}

export async function collectDistribution(root, { includeVendor = false } = {}) {
	const { slug, version, file } = await pluginIdentity(root);
	if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug)) throw new Error('The plugin main filename must be a lowercase WordPress slug.');
	const composer = JSON.parse(await readProject(root, 'composer.json'));
	const withVendor = await runtimeVendor(root, composer, includeVendor);
	const config = JSON.parse(await readProject(root, 'config.json'));
	const origins = sourceKeys.map((key) => {
		if (typeof config[key] !== 'string' || !config[key]) throw new Error(`Missing asset origin: ${key}`);
		const scope = key.startsWith('admin') ? 'admin' : 'public';
		const path = resolve(root, config[key]);
		if (!isInside(join(root, scope, 'assets'), path)) throw new Error(`Invalid asset origin: ${key}`);
		return portable(relative(root, path));
	});
	const ignored = ignoreMatcher((await readProject(root, '.distignore')).toString(), [...mandatory, ...origins]);
	const vendorIgnored = ignoreMatcher('', mandatory);
	const files = [];
	let bytes = 0;
	async function visit(directory, prefix = '') {
		for (const entry of (await readdir(directory, { withFileTypes: true })).sort((a, b) => compare(a.name, b.name))) {
			const path = prefix + entry.name;
			if (path === 'vendor' || path.startsWith('vendor/')) {
				if (!withVendor || vendorIgnored(path)) continue;
			} else if (ignored(path)) continue;
			const absolute = join(directory, entry.name);
			if (entry.isSymbolicLink()) throw new Error(`Symbolic links are not allowed in distribution: ${path}`);
			if (entry.isDirectory()) await visit(absolute, `${path}/`);
			else if (entry.isFile()) {
				const stat = await lstat(absolute);
				if (!stat.isFile() || stat.isSymbolicLink()) throw new Error(`Not a regular file: ${path}`);
				bytes += stat.size;
				if (bytes > 256 * 1024 * 1024) throw new Error('Distribution exceeds the 256 MiB limit.');
				files.push([`${slug}/${path}`, await readFile(absolute)]);
			} else throw new Error(`Unsupported file: ${path}`);
		}
	}
	await visit(root);
	const map = new Map(files.map(([name, data]) => [name.slice(slug.length + 1), data]));
	const required = [file, 'autoload.php', 'composer.json', 'LICENSE', 'readme.txt', 'admin/classes/PluginInit.php', 'admin/classes/Template.php'];
	for (const scope of ['admin', 'public']) for (const [dir, ext] of [['css', 'css'], ['js', 'js']]) {
		const asset = `${scope}/assets/${dir}/${scope}.min.${ext}`;
		required.push(asset, `${asset}.map`);
	}
	if (withVendor) required.push('vendor/autoload.php');
	for (const path of required) if (!map.has(path) || !map.get(path).length) throw new Error(`Required distribution file missing or empty: ${path}`);
	const stable = map.get('readme.txt').toString().match(/^Stable tag:[ \t]*([^\r\n]+)$/im)?.[1].trim();
	const npm = JSON.parse(await readProject(root, 'package.json'));
	const npmLock = JSON.parse(await readProject(root, 'package-lock.json'));
	if (stable !== version || npm.version !== version || npmLock.version !== version || npmLock.packages?.['']?.version !== version) throw new Error('Plugin header, readme and npm versions must match.');
	return { slug, version, files };
}

export function compileAssets(root) {
	// Use the existing local Gulp CLI without a shell or lint lifecycle hooks.
	const cli = join(root, 'node_modules', 'gulp', 'bin', 'gulp.js');
	const result = spawnSync(process.execPath, [cli], { cwd: root, stdio: 'inherit' });
	if (result.error) throw result.error;
	if (result.status !== 0) throw new Error(`Asset compilation failed (${result.signal ?? result.status}). Run npm ci if dependencies are missing.`);
}

async function publish(root, stage, slug) {
	const targets = [join(root, '.build', 'build_test'), join(root, '.build', `${slug}.zip`)];
	const sources = [join(stage, 'build_test'), join(stage, `${slug}.zip`)];
	const states = [];
	try {
		for (let i = 0; i < targets.length; i++) {
			const target = targets[i], backup = join(stage, `previous-${i}`);
			await safePath(root, target);
			const state = { target, backup, backedUp: false, installed: false };
			states.push(state);
			try {
				const stat = await lstat(target);
				if (i === 0 ? !stat.isDirectory() : !stat.isFile()) throw new Error(`Unexpected output type: ${target}`);
				await rename(target, backup);
				state.backedUp = true;
			} catch (error) { if (error.code !== 'ENOENT') throw error; }
			await rename(sources[i], target);
			state.installed = true;
		}
	} catch (error) {
		const failures = [];
		for (const state of states.reverse()) {
			try {
				if (state.installed) await rm(state.target, { recursive: true, force: true });
				if (state.backedUp) await rename(state.backup, state.target);
			} catch (failure) { failures.push(failure); }
		}
		if (failures.length) throw new AggregateError([error, ...failures], `Distribution rollback failed; recovery files are retained in ${stage}.`);
		throw error;
	}
}

export async function buildDistribution(root, { compile = compileAssets, includeVendor = false } = {}) {
	root = await realpath(root);
	await safePath(root, join(root, '.build'));
	const build = join(root, '.build');
	await mkdir(build, { recursive: true });
	// Exclusive lock prevents concurrent publishers. Never remove another run's lock.
	const lock = join(build, 'distribution.lock');
	try { await mkdir(lock); }
	catch (error) {
		if (error.code === 'EEXIST') throw new Error('Another distribution build is running or its lock needs manual recovery.', { cause: error });
		throw error;
	}
	let stage, keepStage = false;
	try {
		await compile(root);
		await syncVersion(root);
		const { slug, version, files } = await collectDistribution(root, { includeVendor });
		stage = await mkdtemp(join(build, 'distribution-'));
		for (const [name, data] of files) {
			const target = join(stage, 'build_test', ...name.split('/'));
			await mkdir(dirname(target), { recursive: true });
			await writeFile(target, data, { flag: 'wx' });
		}
		const archive = join(stage, `${slug}.zip`);
		await writeFile(archive, createZip(files), { flag: 'wx' });
		const zip = await readFile(archive);
		verifyZip(zip, files);
		try { await publish(root, stage, slug); }
		catch (error) { keepStage = error instanceof AggregateError; throw error; }
		return { slug, version, count: files.length, sha256: createHash('sha256').update(zip).digest('hex'), path: join(build, `${slug}.zip`) };
	} finally {
		try { if (stage && !keepStage) await rm(stage, { recursive: true, force: true }); }
		finally { await rm(lock, { recursive: true, force: true }); }
	}
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
	try {
		const result = await buildDistribution(fileURLToPath(new URL('../', import.meta.url)), { includeVendor: process.env.WPBB_BUILD_INCLUDE_VENDOR === '1' });
		console.log(`Distribution built: ${result.path}\nVersion: ${result.version}\nFiles: ${result.count}\nSHA-256: ${result.sha256}`);
	} catch (error) {
		console.error(`[Distribution] ${error.message}`);
		process.exitCode = 1;
	}
}
