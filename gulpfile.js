import gulp from 'gulp';
import { readFileSync } from 'node:fs';
import { relative, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { validateContexts } from './tasks/paths.js';
import { recoverableTask } from './tasks/watch.js';

const root = fileURLToPath(new URL('.', import.meta.url));
const config = JSON.parse(readFileSync(resolve(root, 'config.json'), 'utf8'));
const taskModule = (name) => import(pathToFileURL(resolve(root, config.tasksPath, `${name}.js`)).href);
const admin = {
	root, name: 'admin',
	stylesOrigin: resolve(root, config.adminStylesOrigin),
	stylesDestination: resolve(root, config.adminStyleDestination),
	jsOrigin: resolve(root, config.adminJSOrigin),
	jsDestination: resolve(root, config.adminJSDestination),
	jsOrder: config.adminJSOrder ?? [],
	imagesOrigin: resolve(root, config.adminImageSrcFolder),
	imagesDestination: resolve(root, config.adminImageDestFolder),
	imageState: resolve(root, '.build/asset-cache/admin-images.json'),
};
const publicAssets = {
	root, name: 'public',
	stylesOrigin: resolve(root, config.publicStylesOrigin),
	stylesDestination: resolve(root, config.publicStyleDestination),
	jsOrigin: resolve(root, config.publicJSOrigin),
	jsDestination: resolve(root, config.publicJSDestination),
	jsOrder: config.publicJSOrder ?? [],
	imagesOrigin: resolve(root, config.imageSrcFolder),
	imagesDestination: resolve(root, config.imageDestFolder),
	imageState: resolve(root, '.build/asset-cache/public-images.json'),
};
const contexts = [admin, publicAssets];
const execute = (module, method, context) => async () => {
	await validateContexts(root, contexts);
	await (await taskModule(module))[method](context);
};
const sync = () => taskModule('sync-version').then(({ syncVersion }) => syncVersion(root));
const tasks = { 'sync-version': sync };
const sources = [];
const groups = { admin: [], public: [], css: [], js: [], images: [] };
for (const context of contexts) {
	const suffix = context.name === 'admin' ? '-admin' : '';
	for (const [base, module, method, directory, pattern, group] of [
		['sass-compile', 'styles', 'compileStyles', context.stylesOrigin, '**/*.scss', 'css'],
		['js-compile', 'javascript', 'compileJavaScript', context.jsOrigin, '**/*.js', 'js'],
		['imagemin', 'images', 'compileImages', context.imagesOrigin, '**/*', 'images'],
	]) {
		const name = base + suffix;
		tasks[name] = execute(module, method, context);
		groups[context.name].push(name);
		groups[group].push(name);
		sources.push({ name, directory, pattern, context: context.name });
	}
}
for (const [name, task] of Object.entries(tasks)) gulp.task(name, task);
const all = [...groups.admin, ...groups.public];
const build = gulp.series('sync-version', gulp.parallel(...all));
for (const [group, names] of Object.entries(groups)) {
	gulp.task(`build-${group}`, gulp.series('sync-version', gulp.parallel(...names)));
}
const clean = gulp.parallel(...contexts.map((context) => execute('clean', 'cleanAssets', context)));
gulp.task('clean', clean);
gulp.task('rebuild', gulp.series(clean, build));

const sourceGlob = (directory, pattern) => `${directory.replace(/\\/g, '/').replace(/\/$/, '')}/${pattern}`;
function watchScope(scope) {
	return async function watchFiles() {
		await validateContexts(root, contexts);
		await recoverableTask('sync-version', sync)();
		const watchers = [];
		try {
			const initial = sources.filter((source) => !scope || scope === source.context).map((source) => {
				const run = recoverableTask(source.name, tasks[source.name]);
				const watcher = gulp.watch(sourceGlob(relative(root, source.directory), source.pattern), {
					cwd: root, ignoreInitial: true, queue: true,
				}, run);
				watchers.push(watcher);
				return new Promise((resolve, reject) => {
					watcher.once('error', reject);
					watcher.once('ready', () => {
						watcher.removeListener('error', reject);
						watcher.on('error', (error) => console.error(`[Watch] ${error.message}`));
						resolve(run());
					});
				});
			});
			await Promise.all(initial);
		} catch (error) {
			await Promise.all(watchers.map((watcher) => watcher.close()));
			throw error;
		}
	};
}
export const watch = watchScope();
export const dev = watch;
gulp.task('watch-admin', watchScope('admin'));
gulp.task('watch-public', watchScope('public'));
export default build;
