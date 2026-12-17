import { readFileSync } from 'fs';
import { readFile } from 'fs/promises';
import type { Admin, RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { expect } from '@playwright/test';
import { wpCli } from '@self:playwright/utils/wp-cli';
import versionCompare from '../../../src/assets/js/react/utilities/versionCompare';

type Form = {
	id: number;
	title: string;
};

type Entry = {
	form_id: number;
	created_by?: number;
	ip?: string;
	date_created?: string;
	user_agent?: string;
	[input: string]: unknown;
};

/**
 * A `date_created` for entries whose creation date ends up in a visual snapshot
 *
 * Gravity Forms stamps a new entry with the current UTC time and the entry list renders it to the minute, so a
 * snapshot of that screen differs on every run no matter how long the test waits. GFAPI takes this verbatim when
 * it is supplied. Pass it only where the date is on screen: an entry is also what Gravity PDF times anonymous
 * access from, so backdating one withdraws access a logged out visitor is supposed to still have.
 */
export const FIXED_ENTRY_DATE = '2020-01-01 00:00:00';

/**
 * Whether the Gravity Forms build under test (CI mounts it over vendor/) is older than `version`
 * @param version
 */
export function gravityFormsIsBelow(version: string) {
	const header = readFileSync(
		'vendor/gravity/gravityforms/gravityforms.php',
		'utf8'
	);
	const current = header.match(/^[ *]*Version:\s*(\S+)/m)?.[1] ?? '0';

	return versionCompare(current, version, '<');
}

/**
 * An `updateForm()` patch merging `confirmation` into the form's default confirmation
 * @param confirmation
 */
export function withConfirmation(confirmation: object) {
	return (form: any) => ({
		confirmations: Object.values(form.confirmations).map((existing: any) =>
			existing.isDefault ? { ...existing, ...confirmation } : existing
		),
	});
}

/**
 * An `updateForm()` patch replacing the form's notifications with one sent on submission
 * @param message
 */
export function withNotification(message: string) {
	return {
		notifications: {
			e2e: {
				id: 'e2e',
				name: 'E2E',
				isActive: true,
				event: 'form_submission',
				toType: 'email',
				to: 'recipient@example.com',
				subject: 'E2E',
				message,
			},
		},
	};
}

/* A mail saved by tools/mu-plugins/mail-catcher.php, with each attachment's copy base64-encoded */
export type CapturedMail = {
	to: string | string[];
	subject: string;
	message: string;
	attachments: {
		path: string;
		exists: boolean;
		size: number;
		copy: string;
		content: string;
	}[];
};

/* For `wp eval`: send an entry's notifications, printing each mail's message instead of sending it */
const sendNotifications = (formId: number, entryId: number) =>
	`add_filter( \\"pre_wp_mail\\", fn() => print_r( func_get_arg( 1 )[\\"message\\"] ), 10, 2 ); GFAPI::send_notifications( GFAPI::get_form( ${formId} ), GFAPI::get_entry( ${entryId} ) );`;

export default class GravityForms {
	protected requestUtils: RequestUtils;
	protected admin: Admin;
	protected page: Page;

	constructor(requestUtils: RequestUtils, admin: Admin, page: Page) {
		this.requestUtils = requestUtils;
		this.admin = admin;
		this.page = page;
	}

	/*
	 * Form management
	 */
	/**
	 * Merge `patch` into a form over the REST API
	 *
	 * The endpoint replaces the whole form, so the current one is read back first; pass a function to build the patch
	 * from it. Used for settings the admin UI doesn't offer, and for those it does when the point of the test is
	 * elsewhere.
	 * @param formId
	 * @param patch
	 */
	async updateForm(formId: number, patch: object | ((form: any) => object)) {
		const form: object = await this.requestUtils.rest({
			path: `/gf/v2/forms/${formId}`,
		});

		return await this.requestUtils.rest({
			method: 'PUT',
			path: `/gf/v2/forms/${formId}`,
			data: {
				...form,
				...(typeof patch === 'function' ? patch(form) : patch),
			},
		});
	}

	/**
	 * Create a form from a fixture over REST, returning it
	 * @param title
	 * @param type  the fixture in data/forms
	 * @param patch merged into the fixture before it is saved, as `updateForm()` takes it
	 */
	async createForm(
		title: string,
		type: string = 'standard.json',
		patch: object | ((form: any) => object) = {}
	) {
		const formJson: string = await readFile(
			__dirname + '/../data/forms/' + type,
			'utf8'
		);

		const fixture: Form = JSON.parse(formJson);
		const form: Form = {
			...fixture,
			...(typeof patch === 'function' ? patch(fixture) : patch),
		};

		return await this.addForm(title, form);
	}

	/**
	 * Create a form from a form object over the REST API
	 * @param title
	 * @param form
	 */
	async addForm(title: string, form: object): Promise<Form> {
		/*
		 * Suffixed, because Gravity Forms de-duplicates titles on create and does it in O(n²):
		 * `maybe_increment_title()` loops candidate suffixes, and each `is_unique_title()` reads every form in
		 * the table. Against a long-lived environment — 2,354 forms here, 391 of them one spec's title — a
		 * single create took 28.8 s against 0.11 s for a title nothing else holds, which is under Playwright's
		 * untunable 30 s API timeout by a second and is why `beforeEach` timed out on a different test each run.
		 * Nothing reads a form back by title: every spec uses the id this returns. The `X-GPDF-E2E-Form-Title: unsuffixed`
		 * header strips this suffix again, so keep the two in step.
		 */
		return await this.requestUtils.rest({
			method: 'POST',
			path: `/gf/v2/forms`,
			data: { ...form, title: `${title} ${Date.now()}` },
		});
	}

	async deleteForm(formId: number) {
		await this.requestUtils.rest({
			method: 'DELETE',
			path: `/gf/v2/forms/${formId}`,
			params: { force: 1 },
		});
	}

	async createEntry(entry: Entry) {
		return await this.requestUtils.rest({
			method: 'POST',
			path: `/gf/v2/entries`,
			data: { ...entry },
		});
	}

	async getLatestEntry(formId: number) {
		const { entries }: { entries: any[] } = await this.requestUtils.rest({
			path: `/gf/v2/forms/${formId}/entries`,
		});

		return entries[0];
	}

	/**
	 * Send an entry's notifications through Gravity Forms' background queue and return them instead of mailing them
	 * @param formId
	 * @param entryId
	 */
	sendBackgroundNotifications(formId: number, entryId: number) {
		return wpCli(
			`wp eval 'add_filter( \\"gform_is_asynchronous_notifications_enabled\\", \\"__return_true\\" ); add_filter( \\"wp_gf_notifications_processor_wp_die\\", \\"__return_false\\" ); ${sendNotifications(formId, entryId)} do_action( \\"wp_gf_notifications_processor_cron\\" );'`
		);
	}

	/**
	 * Resend an entry's notifications as an administrator, with background notifications off, and return them
	 * @param formId
	 * @param entryId
	 */
	resendNotifications(formId: number, entryId: number) {
		return wpCli(
			`wp --user=admin eval 'add_filter( \\"gform_is_asynchronous_notifications_enabled\\", \\"__return_false\\" ); ${sendNotifications(formId, entryId)}'`
		);
	}

	/**
	 * Send each entry's notifications now, through `wp_mail()`, and return what the mail catcher saved, per entry
	 * @param formId
	 * @param entryIds
	 */
	captureNotifications(
		formId: number,
		...entryIds: number[]
	): CapturedMail[][] {
		const output = wpCli(
			`wp eval-file /var/www/html/wp-content/plugins/gravity-pdf/tools/playwright/wp-cli/capture-notifications.php ${formId} ${entryIds.join(' ')}`
		);

		return JSON.parse(output.match(/<gpdf-mail>(.*)<\/gpdf-mail>/s)[1]);
	}

	async getFormIdByName(name: string): Promise<number> {
		await this.navigateToFormList();
		const search = this.page.getByRole('searchbox');
		await search.fill(name);
		await search.press('Enter');

		return Number.parseInt(
			await this.page.locator('.id > a').first().innerText()
		);
	}

	async navigateToFormList() {
		await this.admin.visitAdminPage('admin.php', 'page=gf_edit_forms');
	}

	async navigateToFormByName(name: string) {
		const id = await this.getFormIdByName(name);
		await this.navigateToFormById(id);
	}

	async navigateToFormById(formId: number) {
		await this.admin.visitAdminPage(
			'admin.php',
			'page=gf_edit_forms&id=' + formId
		);
	}

	async saveFormEditor() {
		await this.page.getByRole('button', { name: 'Save Form' }).click();
		await this.page.waitForTimeout(3500);
	}

	async navigateToFormSettingsById(formId: number, subview = '') {
		await this.admin.visitAdminPage(
			'admin.php',
			`page=gf_edit_forms&view=settings&subview=settings&id=${formId}&subview=${subview}`
		);
	}

	async navigateToFormConfirmation(
		formId: number,
		label = 'Default Confirmation'
	) {
		await this.navigateToFormSettingsById(formId, 'confirmation');

		await this.page
			.locator('#the-list')
			.getByRole('link', { name: label + '  (Edit)', exact: true })
			.click();
	}

	async navigateToEntryList(formId: number) {
		await this.admin.visitAdminPage(
			'admin.php',
			`page=gf_entries&id=${formId}`
		);
	}

	async navigateToEntryDetail(formId: number, entryId: number) {
		await this.admin.visitAdminPage(
			'admin.php',
			`page=gf_entries&view=entry&id=${formId}&lid=${entryId}`
		);
	}

	async navigateToFormPreview(formId: number) {
		await this.page.goto('/?gf_page=preview&id=' + formId);
	}

	/*
	 * Settings management
	 */
	async addNotification(formId: number, name: string) {
		await this.admin.visitAdminPage(
			'admin.php',
			`subview=notification&page=gf_edit_forms&view=settings&id=${formId}`
		);

		await this.page.getByRole('link', { name: 'Add New' }).click();

		await this.page
			.getByRole('textbox', { name: 'Name' })
			.first()
			.fill(name);
		await this.page
			.getByRole('textbox', { name: 'Send To Email' })
			.fill('hi@example.com');
		await this.page
			.getByRole('textbox', { name: 'Subject' })
			.fill('Subject');
		await this.setRichTextContent('#gform_setting_message', 'Message');

		await this.page
			.getByRole('button', { name: 'Update Notification' })
			.click();
	}

	async setRichTextContent(
		containerSelector: string,
		content: string,
		append = false
	) {
		const container = await this.page.locator(containerSelector);

		// The caller may have only just clicked through to this screen. `switchToCodeEditor()` cannot stand in
		// for the wait: with nothing rendered yet it finds no editor to switch and returns at once, leaving the
		// fill below to time out on a textarea that had not arrived.
		await container.locator('.wp-editor-wrap').waitFor();

		await this.switchToCodeEditor();

		const textbox = container.getByRole('textbox').last();

		if (append) {
			content = (await textbox.inputValue()) + content;
		}

		await textbox.fill(content);

		await this.page.waitForTimeout(500);

		expect(await textbox.inputValue()).toEqual(content);
	}

	/**
	 * Wait for every visible visual editor to initialise, with the images inside it loaded
	 */
	async waitForVisualEditors() {
		await this.page.waitForFunction(
			() => {
				const tinymce = (window as any).tinymce;

				return Array.from(
					document.querySelectorAll('.wp-editor-wrap.tmce-active')
				)
					.filter((wrap) => (wrap as HTMLElement).offsetParent)
					.every((wrap) => {
						const editor = tinymce?.get?.(
							wrap.id.replace(/^wp-/, '').replace(/-wrap$/, '')
						);

						if (!editor?.initialized) {
							return false;
						}

						const doc = editor.getDoc?.();

						return (
							!doc ||
							Array.from(doc.images).every(
								(image: any) => image.complete
							)
						);
					});
			},
			undefined,
			{ timeout: 15000 }
		);
	}

	async switchToCodeEditor() {
		// The Code tab hands off to WordPress' `switchEditor()`, which calls `editor.hide()` and copies the
		// TinyMCE iframe's height onto the textarea it reveals. Both need an initialised editor: clicking early
		// throws out of `hide()` before the class swap below it, leaving the editor in visual mode with its
		// textarea still hidden, and the height it copies is whatever the iframe had reached by then — which is
		// what moves the box between snapshots. The images inside count too, since they are what the editor
		// sizes itself around.
		await this.waitForVisualEditors();

		for (const button of await this.page
			.locator('.wp-editor-tabs')
			.getByRole('button', { name: /^Code$/ })
			.filter({ visible: true })
			.all()) {
			await button.click();
		}
	}

	async submitForm() {
		await this.page
			.getByRole('button', { name: /(save|submit)/i })
			.last()
			.click();
	}
}
