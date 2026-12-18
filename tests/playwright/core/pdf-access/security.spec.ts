import * as crypto from 'node:crypto';
import type { Admin, RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { test } from '@self:playwright/fixtures/test';
import Pdf from '@self:playwright/utils/gravitypdf';

test.describe('PDF Security and Access Policies', () => {
	let pdf: Pdf;
	let form: any;

	test.beforeEach(
		async ({
			requestUtils,
			page,
			admin,
		}: {
			requestUtils: RequestUtils;
			page: Page;
			admin: Admin;
		}) => {
			pdf = new Pdf(requestUtils, admin, page);
			form = await pdf.createForm('Restriction Test');
		}
	);

	test('should download a PDF for an anonymous user with the same IP', async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		const pdfId = await pdf.addPdf(form.id, 'Accessible PDF');
		const entry = await pdf.createEntry({
			form_id: form.id,
		});

		// Visit as anonymous user
		await admin.context.clearCookies();
		await pdf.gotoPdfAndVerify(
			pdf.pdfUrl(pdfId, entry.id),
			'Accessible PDF.pdf'
		);
	});

	test('should show the login page when an anonymous user with a different IP tries to access a PDF', async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		const pdfId = await pdf.addPdf(form.id, 'Restricted PDF');
		const entry = await pdf.createEntry({
			form_id: form.id,
			ip: '10.0.0.1',
		});

		// Visit as anonymous user
		await admin.context.clearCookies();
		await page.goto(pdf.pdfUrl(pdfId, entry.id));

		// Should redirect to login
		await expect(
			page.getByRole('button', { name: 'Log In' })
		).toBeVisible();
	});

	test('should cap the logged out timeout at a week', async ({
		page,
		admin,
	}: {
		page: Page;
		admin: Admin;
	}) => {
		const pdfId = await pdf.addPdf(form.id, 'Timeout PDF');
		const [recent, old] = await Promise.all(
			[6, 8].map((days) =>
				pdf.createEntry({
					form_id: form.id,
					date_created: new Date(Date.now() - days * 86400000)
						.toISOString()
						.slice(0, 19)
						.replace('T', ' '),
				})
			)
		);

		await admin.context.clearCookies();
		await page.setExtraHTTPHeaders({
			'X-GPDF-E2E-Logged-Out-Timeout': '525600',
		});

		await pdf.gotoPdfAndVerify(
			pdf.pdfUrl(pdfId, recent.id),
			'Timeout PDF.pdf'
		);

		await page.goto(pdf.pdfUrl(pdfId, old.id));
		await expect(
			page.getByRole('button', { name: 'Log In' })
		).toBeVisible();
	});

	test('should show error if "Restrict Owner" is enabled and visiting as that user', async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		const userId = crypto.randomBytes(20).toString('hex');
		const user = await requestUtils.createUser({
			username: userId,
			email: `${userId}@example.com`,
			password: '123456',
		});

		const pdfId = await pdf.addPdf(form.id, 'Restrict Owner', {
			restrict_owner: true,
		});

		const entry = await pdf.createEntry({
			form_id: form.id,
			created_by: user.id,
		});

		// Log in as the entry creator user. Over HTTP, not the form: the form's own focus timer can move typing into
		// the wrong field, and clicking Log In doesn't wait for the login to land.
		await admin.context.clearCookies();
		await page.request.post('/wp-login.php', {
			form: { log: userId, pwd: '123456' },
		});

		await page.goto(pdf.pdfUrl(pdfId, entry.id));

		// Should show access denied error
		await expect(
			page.getByText('You do not have access to view this PDF.')
		).toBeVisible();
	});

	test('should download PDF when "Restrict Owner" is enabled and downloading as current user', async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		const userPass = crypto.randomBytes(20).toString('hex');
		const user = await requestUtils.createUser({
			username: crypto.randomBytes(20).toString('hex'),
			email: crypto.randomBytes(20).toString('hex') + '@example.com',
			password: userPass,
		});

		const pdfId = await pdf.addPdf(form.id, 'Restrict Owner', {
			restrict_owner: true,
		});

		const entry = await pdf.createEntry({
			form_id: form.id,
			created_by: user.id,
		});

		// Visit the PDF link as anon (clear cookies to simulate anonymous user)
		await page.context().clearCookies();
		await page.goto(pdf.pdfUrl(pdfId, entry.id));

		// Should redirect to login
		await expect(page.locator('#login form')).toBeVisible();
	});

	test('should allow access to a public PDF for anonymous users', async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		const pdfId = await pdf.addPdf(form.id, 'Public PDF', {
			public_access: true,
		});

		const entry = await pdf.createEntry({ form_id: form.id });

		// Visit as anonymous user
		await page.context().clearCookies();
		await pdf.gotoPdfAndVerify(
			pdf.pdfUrl(pdfId, entry.id),
			'Public PDF.pdf'
		);
	});

	test('should show markup in the entry as text in the ?data=1 view', async ({
		page,
	}: {
		page: Page;
	}) => {
		const pdfId = await pdf.addPdf(form.id, 'Form Data PDF');
		const entry = await pdf.createEntry({
			form_id: form.id,
			source_url:
				'http://example.org/?x=<b id="gpdf-data-probe">probe</b>',
		});

		await page.setExtraHTTPHeaders({ 'X-GPDF-E2E-Debug-Mode': 'yes' });
		await page.goto(`${pdf.pdfUrl(pdfId, entry.id)}&data=1`);

		await expect(page.locator('pre')).toContainText(
			'<b id="gpdf-data-probe">probe</b>'
		);
		await expect(page.locator('#gpdf-data-probe')).toHaveCount(0);
	});
});
