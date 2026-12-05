import gulp from 'gulp';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = fileURLToPath(new URL('.', import.meta.url));
const config = JSON.parse(readFileSync(resolve(root, 'config.json'), 'utf8'));
const taskModule = (name) => import(pathToFileURL(resolve(root, config.tasksPath, `${name}.js`)).href);
// Load task modules on demand, without top-level await in the Gulp entrypoint.
const compileStyles = async (context) => (await taskModule('styles')).compileStyles(context);
const compileJavaScript = async (context) => (await taskModule('javascript')).compileJavaScript(context);
const compileImages = async (context) => (await taskModule('images')).compileImages(context);
const syncVersion = async (directory) => (await taskModule('sync-version')).syncVersion(directory);

const admin = {
	name: 'admin',
	stylesOrigin: resolve(root, config.adminStylesOrigin),
	stylesDestination: resolve(root, config.adminStyleDestination),
	jsOrigin: resolve(root, config.adminJSOrigin),
	jsDestination: resolve(root, config.adminJSDestination),
	imagesOrigin: resolve(root, config.adminImageSrcFolder),
	imagesDestination: resolve(root, config.adminImageDestFolder),
};
const publicAssets = {
	name: 'public',
	stylesOrigin: resolve(root, config.publicStylesOrigin),
	stylesDestination: resolve(root, config.publicStyleDestination),
	jsOrigin: resolve(root, config.publicJSOrigin),
	jsDestination: resolve(root, config.publicJSDestination),
	imagesOrigin: resolve(root, config.imageSrcFolder),
	imagesDestination: resolve(root, config.imageDestFolder),
};

const tasks = {
	'sync-version': () => syncVersion(root),
	'sass-compile': () => compileStyles(publicAssets),
	'sass-compile-admin': () => compileStyles(admin),
	'js-compile': () => compileJavaScript(publicAssets),
	'js-compile-admin': () => compileJavaScript(admin),
	'imagemin': () => compileImages(publicAssets),
	'imagemin-admin': () => compileImages(admin),
};
for (const [name, task] of Object.entries(tasks)) gulp.task(name, task);

// Builds fail on compilation errors. Watch mode reports errors without exiting.
const recoverable = (name) => {
	const task = async () => {
		try {
			await tasks[name]();
		} catch (error) {
			console.error(`[${name}] ${error.stack || error.message || error}`);
		}
	};
	task.displayName = name;
	return task;
};

const sourceGlob = (directory, pattern) => `${directory.replace(/\\/g, '/').replace(/\/$/, '')}/${pattern}`;
async function watchFiles() {
	const sources = [
		[config.publicStylesOrigin, '**/*.scss', 'sass-compile'],
		[config.adminStylesOrigin, '**/*.scss', 'sass-compile-admin'],
		[config.publicJSOrigin, '**/*.js', 'js-compile'],
		[config.adminJSOrigin, '**/*.js', 'js-compile-admin'],
		[config.imageSrcFolder, '**/*', 'imagemin'],
		[config.adminImageSrcFolder, '**/*', 'imagemin-admin'],
	];
	for (const [directory, pattern, name] of sources) {
		gulp.watch(sourceGlob(directory, pattern), { cwd: root }, recoverable(name));
	}
}

const names = Object.keys(tasks).filter((name) => name !== 'sync-version');
export const watch = gulp.series(recoverable('sync-version'), gulp.parallel(...names.map(recoverable)), watchFiles);
export const dev = watch;
export default gulp.series('sync-version', gulp.parallel(...names));
