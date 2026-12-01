import type { Admin, RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { test } from '@self:playwright/fixtures/test';
import Pdf, { expectValidPdf } from '@self:playwright/utils/gravitypdf';
import type { CapturedMail } from '@self:playwright/utils/gravityforms';
import { withNotification } from '@self:playwright/utils/gravityforms';

/* Attached to the `e2e` notification `withNotification()` adds, which must be saved first: the REST API checks it */
const attach = { notification: ['e2e'] };

/* The PDF a URL points at, whether the site uses pretty or plain permalinks */
function pdfTarget(url: string) {
	const { pathname, searchParams } = new URL(url);
	const [, pid, lid] = pathname.match(/\/pdf\/([^/]+)\/(\d+)/) ?? [];

	return {
		pid: pid ?? searchParams.get('pid'),
		lid: Number(lid ?? searchParams.get('lid')),
		download:
			pathname.endsWith('/download/') ||
			searchParams.get('action') === 'download',
		print: searchParams.get('print') === '1',
		signed:
			/^\d+$/.test(searchParams.get('expires') ?? '') &&
			!!searchParams.get('signature'),
	};
}

/* Seconds until a signed URL expires */
const secondsLeft = (url: string) =>
	Number(new URL(url).searchParams.get('expires')) - Date.now() / 1000;

/* The same URL pointing at another entry */
const retarget = (url: string, lid: number) =>
	url.replace(/(\/pdf\/[^/]+\/|[?&]lid=)\d+/, `$1${lid}`);

const MINUTE = 60;
const DAY = 24 * 60 * MINUTE;

function expectPdfAttachments(mail: CapturedMail, filenames: string[]) {
	expect(
		mail.attachments.map(({ path }) => path.split('/').pop()).sort()
	).toEqual(filenames.sort());

	for (const attachment of mail.attachments) {
		expect(attachment.exists).toBe(true);

		const pdf = Buffer.from(attachment.content, 'base64').toString(
			'latin1'
		);
		expect(pdf.length).toBe(attachment.size);
		expectValidPdf(pdf);
	}
}

test.describe('PDF notifications', () => {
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
			form = await pdf.createForm('PDF Notifications');
		}
	);

	test.describe('links', () => {
		let pdfId: string;
		let entry: any;

		// from another IP, so a logged out visitor can only reach its PDF with a signed URL
		const createVisitorEntry = () =>
			pdf.createEntry({ form_id: form.id, ip: '10.0.0.1' });

		const shortcode = (attributes = '') =>
			`[gravitypdf id="${pdfId}" entry="{entry_id}"${attributes}]`;

		test.beforeEach(async () => {
			[pdfId, entry] = await Promise.all([
				pdf.addPdf(form.id, 'Notification Link'),
				createVisitorEntry(),
			]);
		});

		/* Send the entry's notification and load its message into the page */
		async function sendNotification(page: Page, message: string) {
			await pdf.updateForm(form.id, withNotification(message));
			const [[mail]] = pdf.captureNotifications(form.id, entry.id);
			expect(mail.attachments).toEqual([]);
			await page.setContent(mail.message);
		}

		const unsigned = () => ({
			pid: pdfId,
			lid: Number(entry.id),
			download: false,
			print: false,
			signed: false,
		});

		test('converts the merge tag and its modifiers', async ({
			page,
		}: {
			page: Page;
		}) => {
			await sendNotification(
				page,
				[
					'',
					':download',
					':print',
					':signed',
					':signed,1 day',
					// the tag signs the URL after applying the modifiers that follow
					':signed,2 years:download:print',
				]
					.map(
						(modifiers) =>
							`<code>{PDF:pdf:${pdfId}${modifiers}}</code>`
					)
					.join('')
			);

			const urls = await page.locator('code').allInnerTexts();

			expect(urls.map(pdfTarget)).toEqual([
				unsigned(),
				{ ...unsigned(), download: true },
				{ ...unsigned(), print: true },
				{ ...unsigned(), signed: true },
				{ ...unsigned(), signed: true },
				{ ...unsigned(), download: true, print: true, signed: true },
			]);

			// the logged out timeout by default, and never past the one year cap
			expect(secondsLeft(urls[3])).toBeCloseTo(20 * MINUTE, -3);
			expect(secondsLeft(urls[4])).toBeCloseTo(DAY, -3);
			expect(secondsLeft(urls[5])).toBeCloseTo(
				(new Date().setUTCFullYear(new Date().getUTCFullYear() + 1) -
					Date.now()) /
					1000,
				-3
			);
		});

		test('converts the shortcode and its attributes', async ({
			page,
		}: {
			page: Page;
		}) => {
			await sendNotification(
				page,
				[
					`<p id="default">${shortcode()}</p>`,
					`<p id="view">${shortcode(' type="view" print="1" text="Open the PDF" class="pdf-link" classes="extra"')}</p>`,
					`<p id="signed">${shortcode(' signed="1" expires="1 day"')}</p>`,
					`<code id="raw">${shortcode(' raw="1"')}</code>`,
					`<code id="raw-signed">${shortcode(' raw="1" signed="1"')}</code>`,
				].join('')
			);

			const defaultLink = page.locator('#default a');
			const viewLink = page.locator('#view a');

			await expect(defaultLink).toHaveText('Download PDF');
			await expect(defaultLink).toContainClass(
				'gravitypdf-download-link'
			);
			await expect(defaultLink).toHaveAttribute('rel', 'nofollow');
			await expect(defaultLink).not.toHaveAttribute('target');

			await expect(viewLink).toHaveText('Open the PDF');
			await expect(viewLink).toContainClass('pdf-link extra');
			await expect(viewLink).not.toContainClass(
				'gravitypdf-download-link'
			);
			await expect(viewLink).toHaveAttribute('target', '_blank');

			const urls = [
				await defaultLink.getAttribute('href'),
				await viewLink.getAttribute('href'),
				await page.locator('#signed a').getAttribute('href'),
				await page.locator('#raw').innerText(),
				await page.locator('#raw-signed').innerText(),
			];
			const [, , signed, , rawSigned] = urls;

			expect(urls.map(pdfTarget)).toEqual([
				{ ...unsigned(), download: true },
				{ ...unsigned(), print: true },
				{ ...unsigned(), download: true, signed: true },
				{ ...unsigned(), download: true },
				{ ...unsigned(), download: true, signed: true },
			]);

			expect(secondsLeft(signed)).toBeCloseTo(DAY, -3);
			expect(secondsLeft(rawSigned)).toBeCloseTo(20 * MINUTE, -3);
		});

		test('signed links open the PDF for a logged out visitor', async ({
			page,
			admin,
		}: {
			page: Page;
			admin: Admin;
		}) => {
			const [other] = await Promise.all([
				createVisitorEntry(),
				sendNotification(
					page,
					[
						`{PDF:pdf:${pdfId}:download}`,
						`{PDF:pdf:${pdfId}:download:signed}`,
						shortcode(' raw="1"'),
						shortcode(' raw="1" signed="1"'),
					]
						.map((tag) => `<code>${tag}</code>`)
						.join('')
				),
			]);

			const [tag, signedTag, code, signedCode] = await page
				.locator('code')
				.allInnerTexts();

			await admin.context.clearCookies();

			await pdf.gotoPdfAndVerify(signedTag, 'Notification Link.pdf');
			await pdf.gotoPdfAndVerify(signedCode, 'Notification Link.pdf');

			// unsigned, or signed for another entry
			for (const url of [
				tag,
				code,
				retarget(signedTag, other.id),
				retarget(signedCode, other.id),
			]) {
				await page.goto(url);
				await expect(
					page.getByRole('button', { name: 'Log In' })
				).toBeVisible();
			}
		});
	});

	test('attaches a PDF', async () => {
		await pdf.updateForm(form.id, withNotification('Single'));
		await pdf.addPdf(form.id, 'Single Attachment', attach);
		const entry = await pdf.createEntry({ form_id: form.id });

		const [mails] = pdf.captureNotifications(form.id, entry.id);

		expect(mails).toHaveLength(1);
		expectPdfAttachments(mails[0], ['Single Attachment.pdf']);
	});

	test('attaches multiple PDFs', async () => {
		await pdf.updateForm(form.id, withNotification('Multiple'));
		await pdf.addPdf(form.id, 'Attachment One', attach);
		await pdf.addPdf(form.id, 'Attachment Two', attach);
		await pdf.addPdf(form.id, 'Not Attached');
		const entry = await pdf.createEntry({ form_id: form.id });

		const [[mail]] = pdf.captureNotifications(form.id, entry.id);

		expectPdfAttachments(mail, [
			'Attachment One.pdf',
			'Attachment Two.pdf',
		]);
	});

	test('attaches a conditional PDF only when its logic matches', async () => {
		await pdf.updateForm(form.id, withNotification('Conditional'));
		await pdf.addPdf(form.id, 'Always Attached', attach);
		await pdf.addPdf(form.id, 'Conditional Attachment', {
			...attach,
			conditional: true,
			conditionalLogic: {
				actionType: 'show',
				logicType: 'all',
				rules: [
					{ fieldId: '1', operator: 'is', value: 'First Choice' },
				],
			},
		});
		const matching = await pdf.createEntry({
			form_id: form.id,
			1: 'First Choice',
		});
		const other = await pdf.createEntry({
			form_id: form.id,
			1: 'Second Choice',
		});

		const [[matched], [unmatched]] = pdf.captureNotifications(
			form.id,
			matching.id,
			other.id
		);

		expectPdfAttachments(matched, [
			'Always Attached.pdf',
			'Conditional Attachment.pdf',
		]);
		expectPdfAttachments(unmatched, ['Always Attached.pdf']);
	});
});
