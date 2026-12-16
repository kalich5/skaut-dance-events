/**
 * End-to-end tests against a WordPress with the plugin ZIP and its demo data (phase 37, ADR-0044).
 * CI prepares the site with `tests/E2E/setup.sh` and sets E2E_BASE_URL, E2E_PAGE, E2E_USER and E2E_PASSWORD.
 */
import { defineConfig, devices } from '@playwright/test';

export default defineConfig( {
	testDir: 'tests/E2E',
	// The specs change one shared site; run them one after another.
	workers: 1,
	fullyParallel: false,
	retries: 0,
	timeout: 60_000,
	expect: { timeout: 15_000 },
	reporter: process.env.CI ? [ [ 'list' ], [ 'github' ] ] : 'list',
	use: {
		baseURL: process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8889',
		locale: 'en-US',
		screenshot: 'only-on-failure',
		trace: 'retain-on-failure',
	},
	projects: [
		{
			name: 'desktop',
			use: { ...devices[ 'Desktop Chrome' ] },
		},
		{
			name: 'phone',
			use: { ...devices[ 'Pixel 7' ] },
			testMatch: /guest\.spec\.ts/,
		},
	],
} );
