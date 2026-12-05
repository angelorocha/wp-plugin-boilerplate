// Serialise the initial build and subsequent watcher events for one asset
// type. Recover from a compiler error without terminating the watcher.
export function recoverableTask(name, task, report = console.error) {
	let pending = Promise.resolve();
	const run = () => {
		pending = pending.then(async () => {
			try {
				await task();
			} catch (error) {
				report(`[${name}] ${error.stack || error.message || error}`);
			}
		});
		return pending;
	};
	run.displayName = name;
	return run;
}
