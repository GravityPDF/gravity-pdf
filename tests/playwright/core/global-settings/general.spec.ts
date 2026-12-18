import type { Admin } from '@wordpress/e2e-test-utils-playwright';
import { expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { test } from '@self:playwright/fixtures/test';
import { snapshot } from '@self:playwright/utils/snapshot';
import {
	expectNoticeInPlace,
	watchNoticePlacement,
} from '@self:playwright/utils/notices';

const openGeneralTab = (admin: Admin) =>
	admin.visitAdminPage(
		'admin.php',
		'page=gf_settings&subview=PDF&tab=general'
	);

test.describe('Settings Tab', () => {
	test('should show the saved notice in place', async ({
		page,
		admin,
	}: {
		page: Page;
		admin: Admin;
	}) => {
		await openGeneralTab(admin);
		await watchNoticePlacement(page);

		await page.getByRole('button', { name: 'Save Settings' }).click();

		await expectNoticeInPlace(page, 'Settings updated.');
	});

	test("should keep the colour of an extension's warning on save", async ({
		page,
		admin,
	}: {
		page: Page;
		admin: Admin;
	}, testinfo) => {
		await page.setExtraHTTPHeaders({
			'X-GPDF-E2E-Settings-Warning': 'yes',
		});
		await openGeneralTab(admin);

		await page.getByRole('button', { name: 'Save Settings' }).click();

		const warning = page.locator('.gf-notice.notice-warning', {
			hasText: 'An extension warning',
		});
		const success = page.locator('.gf-notice.notice-success', {
			hasText: 'Settings updated.',
		});

		await expect(warning).toBeVisible();
		await expect(success).toBeVisible();

		await snapshot(page, testinfo, [warning, success]);
	});
});
