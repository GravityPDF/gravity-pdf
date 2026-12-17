import type { TestInfo } from '@playwright/test';
import { expect } from '@playwright/test';
import * as path from 'node:path';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import { writeShots } from './snapshot';

const PDFJS_DIR = path.resolve('node_modules/pdfjs-dist');

// pdf.js's Node canvas factory (@napi-rs/canvas), which `canvasFactory` is typed too loosely to show
type CanvasFactory = {
	create: (
		width: number,
		height: number
	) => {
		canvas: HTMLCanvasElement & { toBuffer: (mime: 'image/png') => Buffer };
		context: CanvasRenderingContext2D;
	};
};

/**
 * Each page's size and text, one line per text row, so a changed word shows in the diff
 * @param doc
 */
async function pdfText(doc: PDFDocumentProxy) {
	const pages: string[] = [];
	for (let i = 1; i <= doc.numPages; i++) {
		const page = await doc.getPage(i);
		const [, , width, height] = page.view.map(Math.round);
		const content = await page.getTextContent();

		const text = content.items
			.map((item) =>
				'str' in item ? item.str + (item.hasEOL ? '\n' : '') : ''
			)
			.join('')
			.split('\n')
			.map((line) => line.trim())
			.filter(Boolean)
			.join('\n');

		pages.push(
			`--- Page ${i} of ${doc.numPages} (${width}x${height}pt) ---\n${text}`
		);
	}

	return pages.join('\n\n') + '\n';
}

/**
 * Each page as a PNG at 1px per point, keyed `page-N`
 * @param doc
 */
async function pdfPages(doc: PDFDocumentProxy) {
	const factory = doc.canvasFactory as CanvasFactory;
	const pages: Record<string, Buffer> = {};

	for (let i = 1; i <= doc.numPages; i++) {
		const page = await doc.getPage(i);
		const viewport = page.getViewport({ scale: 1 });
		const { canvas, context } = factory.create(
			viewport.width,
			viewport.height
		);

		await page.render({ canvas, canvasContext: context, viewport }).promise;
		pages[`page-${i}`] = canvas.toBuffer('image/png');
	}

	return pages;
}

/**
 * Snapshot a PDF's text, and write each page as a visual shot
 * @param testinfo
 * @param pdf
 * @param shots    false to snapshot the text only
 */
export async function pdfSnapshot(
	testinfo: TestInfo,
	pdf: Buffer,
	shots = true
) {
	await testinfo.attach('pdf', { body: pdf, contentType: 'application/pdf' });

	// ESM-only, so import dynamically
	const { getDocument } = await import('pdfjs-dist/legacy/build/pdf.mjs');
	const doc = await getDocument({
		data: new Uint8Array(pdf),
		verbosity: 0,
		// E2E's core fonts aren't embedded, so pages are drawn with pdf.js's own copies, never the system's
		disableFontFace: true,
		useSystemFonts: false,
		cMapUrl: `${PDFJS_DIR}/cmaps/`,
		cMapPacked: true,
		standardFontDataUrl: `${PDFJS_DIR}/standard_fonts/`,
	}).promise;

	try {
		expect(await pdfText(doc)).toMatchSnapshot();
		if (shots) {
			await writeShots(testinfo, () => pdfPages(doc));
		}
	} finally {
		await doc.destroy();
	}
}
