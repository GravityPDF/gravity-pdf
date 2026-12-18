import { defineConfig, devices } from '@playwright/test';
import * as path from 'path';

const ARTIFACTS_PATH = path.join(process.cwd(), 'tmp/artifacts');
process.env.WP_ARTIFACTS_PATH = ARTIFACTS_PATH;

const STORAGE_STATE_PATH = path.join(
	ARTIFACTS_PATH,
	'storage-states/e2e.json'
);

const BASE_URL = 'http://localhost:8702';

const config = defineConfig({
	fullyParallel: true,
	workers: 4,
	forbidOnly: !!process.env.CI,
	retries: process.env.CI ? 2 : 0,
	timeout: 100_000,
	reportSlowTests: null,
	quiet: !!process.env.CI,
	maxFailures: process.env.CI ? 5 : 0,

	outputDir: path.join(ARTIFACTS_PATH, 'test-results'),
	snapshotPathTemplate:
		'{testDir}/{testFileDir}/__snapshots__/{arg}-{projectName}{ext}',

	reporter: process.env.CI
		? [['github'], ['./flaky-tests-reporter.ts']]
		: 'list',

	webServer: {
		command: 'yarn wp-env:e2e start',
		port: 8702,
		timeout: 120_000,
		reuseExistingServer: true,
	},

	use: {
		headless: true,
		viewport: { width: 960, height: 700 },
		ignoreHTTPSErrors: true,
		locale: 'en-US',
		contextOptions: { reducedMotion: 'reduce', strictSelectors: true },
		actionTimeout: 10_000,
		screenshot: 'only-on-failure',
		video: 'on-first-retry',
		// Recording a trace for every test costs a third of a short test's run time. CI retries a failure, so
		// tracing the retry still leaves one to debug from.
		trace: process.env.CI ? 'on-first-retry' : 'retain-on-failure',
	},

	projects: [
		{
			name: 'setup-core',
			testDir: path.join(process.cwd(), 'tools/playwright'),
			testMatch: /.*global-setup\.ts/,
			use: {
				baseURL: BASE_URL,
				storageState: { cookies: [], origins: [] },
			},
			metadata: { storageStatePath: STORAGE_STATE_PATH },
		},

		{
			name: 'core',
			dependencies: ['setup-core'],
			testDir: path.join(process.cwd(), 'tests/playwright'),
			testMatch: /(core|permalinks)\/.*(test|spec).(js|ts|mjs)/,
			use: {
				...devices['Desktop Chrome'],
				baseURL: BASE_URL,
				storageState: STORAGE_STATE_PATH,
				// The site runs on pretty permalinks; this project's requests see plain ones (see tools/mu-plugins)
				extraHTTPHeaders: { 'X-GPDF-E2E-Permalinks': 'plain' },
			},
		},

		{
			name: 'core-with-permalinks',
			dependencies: ['setup-core'],
			testDir: path.join(process.cwd(), 'tests/playwright'),
			testMatch: /permalinks\/.*(test|spec).(js|ts|mjs)/,
			use: {
				...devices['Desktop Chrome'],
				baseURL: BASE_URL,
				storageState: STORAGE_STATE_PATH,
			},
		},
	],
});

export default config;
