import { execSync } from 'node:child_process';
import { mkdirSync, rmSync, statSync } from 'node:fs';
import path from 'node:path';

// Bounded: an unbounded execSync against a wedged Docker hangs the worker until the 6h job cap.
const CLI_TIMEOUT = 120_000;

// Set by tools/playwright/config-multisite.ts
const WP_ENV = process.env.GPDF_WP_ENV ?? 'wp-env:e2e';

// wp-env rewrites its state file on every `run` without a lock, so two at once can wipe it ("Environment not initialized")
const LOCK = path.join(
	__dirname,
	'..',
	'..',
	'..',
	'tmp',
	`${WP_ENV.replace(/\W/g, '-')}.lock`
);

/**
 * Run a callback while holding the lock shared by every Playwright worker, taking over one a crashed worker left behind
 * @param callback
 */
function withLock<T>(callback: () => T): T {
	const wait = new Int32Array(new SharedArrayBuffer(4));

	mkdirSync(path.dirname(LOCK), { recursive: true });

	for (;;) {
		try {
			mkdirSync(LOCK);
			break;
		} catch {
			try {
				if (Date.now() - statSync(LOCK).mtimeMs > CLI_TIMEOUT * 2) {
					rmSync(LOCK, { recursive: true, force: true });
				}
			} catch {
				// Released between the two calls
			}

			Atomics.wait(wait, 0, 0, 100);
		}
	}

	try {
		return callback();
	} finally {
		rmSync(LOCK, { recursive: true, force: true });
	}
}

/**
 * Run one or more WP-CLI commands in the wp-env container under test, stopping at the first that fails, and return their output
 *
 * Pass every command to one call rather than calling this twice: each call pays a `wp-env run` round trip.
 * @param commands
 */
export function wpCli(...commands: string[]) {
	const command = commands.join(' && ');

	try {
		return withLock(() =>
			execSync(`yarn ${WP_ENV} run cli bash -c "${command}"`, {
				stdio: ['ignore', 'pipe', 'pipe'],
				timeout: CLI_TIMEOUT,
			}).toString()
		);
	} catch (err) {
		const e = err as { stderr?: Buffer; stdout?: Buffer; status?: number };

		throw new Error(
			`WP-CLI command failed (exit ${e.status ?? '?'}): ${command}\n--- stdout ---\n${e.stdout?.toString() ?? '(empty)'}\n--- stderr ---\n${e.stderr?.toString() ?? '(empty)'}`
		);
	}
}
