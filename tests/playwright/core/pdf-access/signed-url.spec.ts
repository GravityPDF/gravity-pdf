import * as crypto from 'node:crypto';
import type { Admin, RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { test } from '@self:playwright/fixtures/test';
import Pdf from '@self:playwright/utils/gravitypdf';
import {
	gravityFormsIsBelow,
	withConfirmation,
	withNotification,
} from '@self:playwright/utils/gravityforms';

test.describe('Signed PDF URLs', () => {
	let pdf: Pdf;
	let form: any;
	let pdfId: string;
	let entry: any;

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
			form = await pdf.createForm('Signed URL');
			pdfId = await pdf.addPdf(form.id, 'Signed URL');

			// from another IP, so an anonymous visitor can only reach its PDF with a signed URL
			entry = await pdf.createEntry({ form_id: form.id, ip: '10.0.0.1' });
		}
	);

	const shortcode = (entryId?: number | string) =>
		`[gravitypdf id="${pdfId}"${entryId ? ` entry="${entryId}"` : ''} signed="1" raw="1"]`;

	test('signs the link an administrator publishes', async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		const post = await requestUtils.createPage({
			title: 'Signed URL by an administrator',
			content: `<code id="pdf-url">${shortcode(entry.id)}</code>`,
			status: 'publish',
		});

		await admin.context.clearCookies();
		await page.goto(post.link);
		const url = await page.locator('#pdf-url').innerText();

		expect(url).toContain('signature=');
		await pdf.gotoPdfAndVerify(url, 'Signed URL.pdf');
	});

	test("does not sign the link an author who can't view the entry publishes", async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		const username = crypto.randomBytes(10).toString('hex');
		const contributor = await requestUtils.createUser({
			username,
			email: `${username}@example.com`,
			password: crypto.randomBytes(10).toString('hex'),
			roles: ['contributor'],
		});

		const post: any = await requestUtils.rest({
			method: 'POST',
			path: '/wp/v2/posts',
			data: {
				title: 'Signed URL by a contributor',
				content: `<code id="pdf-url">${shortcode(entry.id)}</code>`,
				status: 'publish',
				author: contributor.id,
			},
		});

		// signing checks the post author, whoever views the post
		await page.goto(post.link);
		expect(await page.locator('#pdf-url').innerText()).not.toContain(
			'signature='
		);

		await admin.context.clearCookies();
		await page.goto(post.link);
		const url = await page.locator('#pdf-url').innerText();

		expect(url).toContain(pdfId);
		expect(url).not.toContain('signature=');

		await page.goto(url);
		await expect(
			page.getByRole('button', { name: 'Log In' })
		).toBeVisible();
	});

	test('signs the links in a form confirmation for a logged out submitter', async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		await pdf.updateForm(
			form.id,
			withConfirmation({
				type: 'message',
				message: `<code id="shortcode-url">${shortcode()}</code><code id="mergetag-url">{PDF:pdf:${pdfId}:signed}</code><code id="named-url">${shortcode(entry.id)}</code>`,
			})
		);

		const formPage = await requestUtils.createPage({
			title: 'Signed URL confirmation',
			content: `[gravityform id="${form.id}" ajax="false"]`,
			status: 'publish',
		});

		await admin.context.clearCookies();
		await page.goto(formPage.link);
		await pdf.submitForm();

		await expect(page.locator('#shortcode-url')).toContainText(
			'signature='
		);
		await expect(page.locator('#mergetag-url')).toContainText('signature=');

		// one naming another entry, which the visitor can't view
		const named = await page.locator('#named-url').innerText();
		expect(named).toContain(`lid=${entry.id}&`);
		expect(named).toContain('signature=');
		await pdf.gotoPdfAndVerify(named, 'Signed URL.pdf');
	});

	test('signs the links in a background notification', async ({
		admin,
	}: {
		admin: Admin;
	}) => {
		test.skip(
			gravityFormsIsBelow('2.10'),
			'Background notifications need Gravity Forms 2.10+'
		);

		await pdf.updateForm(
			form.id,
			withNotification(
				`Entry {entry_id}: <code>{PDF:pdf:${pdfId}:signed}</code><code>${shortcode('{entry_id}')}</code>`
			)
		);

		const mail = pdf.sendBackgroundNotifications(form.id, entry.id);
		const urls = [...mail.matchAll(/<code>(.+?)<\/code>/g)].map(([, url]) =>
			url.replace(/&(#038|amp);/g, '&')
		);

		expect(mail).toContain(`Entry ${entry.id}: <code>http`);
		expect(urls).toEqual([
			expect.stringContaining('signature='),
			expect.stringContaining('signature='),
		]);

		await admin.context.clearCookies();
		await pdf.gotoPdfAndVerify(urls[1], 'Signed URL.pdf');
	});

	test('does not sign a shortcode or merge tag in a field value', async ({
		requestUtils,
		page,
		admin,
	}: {
		requestUtils: RequestUtils;
		page: Page;
		admin: Admin;
	}) => {
		const formPage = await requestUtils.createPage({
			title: 'Signed URL submitter',
			content: `[gravityform id="${form.id}" ajax="false"]`,
			status: 'publish',
		});

		await admin.context.clearCookies();
		await page.goto(formPage.link);
		await page
			.locator(`#input_${form.id}_5`)
			.fill(`${shortcode(entry.id)} {PDF:pdf:${pdfId}:signed}`);
		await pdf.submitForm();
		await expect(page.locator('.gform_confirmation_message')).toBeVisible();

		// the submitter's own PDF, as an administrator sees it
		const submitted = await pdf.getLatestEntry(form.id);
		const html = await pdf.getPdfDebugOutput(pdfId, submitted.id);

		expect(html).toContain('[\uFEFFgravitypdf');
		expect(html).toContain('{\uFEFFPDF:\uFEFFpdf:');
		expect(html).not.toContain('signature=');
	});

	test('does not sign or run what a submitter planted when an administrator resends the notification', async () => {
		const submitted = await pdf.createEntry({
			form_id: form.id,
			ip: '10.0.0.1',
			user_agent: `{PDF:pdf:${pdfId}:signed,2 years} ${shortcode(entry.id)}`,
			5: `{PDF:pdf:${pdfId}:signed,1 year}`,
		});
		await pdf.updateForm(
			form.id,
			withNotification(
				`<code>{PDF:pdf:${pdfId}:signed}</code>{all_fields}{user_agent}`
			)
		);

		const mail = pdf.resendNotifications(form.id, submitted.id);

		expect(mail.match(/signature=/g)).toHaveLength(1);
		expect(mail).not.toContain('[gravitypdf');

		// Gravity Forms 3.2.3+ prints the planted merge tags as text, earlier versions merge them as unsigned links
		if (gravityFormsIsBelow('3.2.3')) {
			expect(mail).toContain(`&#x5b;gravitypdf id="${pdfId}" entry="`);
		} else {
			expect(
				mail.match(new RegExp(`/pdf/${pdfId}/${submitted.id}/`, 'g'))
			).toHaveLength(1);
			expect(mail).toContain(`{PDF:pdf:${pdfId}:signed,1 year}`);
			expect(mail).toContain(`{PDF:pdf:${pdfId}:signed,2 years}`);
			expect(mail).toContain(
				`&#x5b;gravitypdf id=&quot;${pdfId}&quot; entry=&quot;${entry.id}&quot;`
			);
		}
	});
});
