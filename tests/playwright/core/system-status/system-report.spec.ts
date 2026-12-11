import type { Admin } from '@wordpress/e2e-test-utils-playwright';
import { expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { test } from '@self:playwright/fixtures/test';
import { gravityFormsIsBelow } from '@self:playwright/utils/gravityforms';

// The table title is its caption, matched from the start so a stray "Checks" elsewhere can't join in
const table = (page: Page, caption: RegExp) =>
	page.locator('table.gform_system_report').filter({
		has: page.locator('caption', { hasText: caption }),
	});

const checks = (page: Page) => table(page, /^\s*Checks\b/);
const details = (page: Page) => table(page, /^\s*Technical details/);

test.describe('System Report', () => {
	test.beforeEach(() => {
		test.skip(
			gravityFormsIsBelow('2.10'),
			'System report section captions need Gravity Forms 2.10+'
		);
	});

	test('should fold the passing checks into one row', async ({
		page,
		admin,
	}: {
		page: Page;
		admin: Admin;
	}) => {
		await admin.visitAdminPage('admin.php', 'page=gf_system_status');

		// The other specs plant failing checks site-wide, so the count can't be pinned, only that one row holds it
		const passed = checks(page).getByRole('row', {
			name: /^(All \d+|\d+ of \d+) checks passed/,
		});

		await expect(passed).toHaveCount(1);
		await expect(passed).toContainText(
			/Nothing (else )?needs your attention\./
		);

		// allow_url_fopen is on in wp-env, so its check passes and only the copied report lists it
		await expect(
			checks(page).getByRole('row', { name: /^Images in PDFs/ })
		).toHaveCount(0);
		await expect(page.locator('#gform-system-report-text')).toContainText(
			'allow_url_fopen: On'
		);
	});

	test('should fold the technical details until they are shown', async ({
		page,
		admin,
	}: {
		page: Page;
		admin: Admin;
	}) => {
		await admin.visitAdminPage('admin.php', 'page=gf_system_status');

		const fold = details(page).locator('caption').getByRole('button');
		const downloads = details(page).getByRole('row', {
			name: /^Font Downloads/,
		});

		await expect(fold).toHaveText('Show');
		await expect(fold).toHaveAttribute('aria-expanded', 'false');
		await expect(downloads).toBeHidden();

		await fold.click();

		await expect(fold).toHaveText('Hide');
		await expect(fold).toHaveAttribute('aria-expanded', 'true');
		await expect(downloads).toBeVisible();

		await fold.click();

		await expect(downloads).toBeHidden();

		// Folding only hides the rows on screen; the copied report keeps them
		await expect(page.locator('#gform-system-report-text')).toContainText(
			'Font Downloads:'
		);
	});

	test('should open the technical details at a row linked to', async ({
		page,
		admin,
	}: {
		page: Page;
		admin: Admin;
	}) => {
		// The Font Downloads row's anchor, which the Site Health font test links to
		await admin.visitAdminPage(
			'admin.php',
			'page=gf_system_status#gfpdf-core-font-downloads'
		);

		await expect(
			details(page).locator('caption').getByRole('button')
		).toHaveText('Hide');
		await expect(
			details(page).getByRole('row', { name: /^Font Downloads/ })
		).toBeInViewport();
	});
});
