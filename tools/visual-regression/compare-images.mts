import pixelmatch from 'pixelmatch';
import { PNG } from 'pngjs';
import { config } from './config.ts';

type Comparison = {
	// Mismatched pixels as a fraction of the image
	ratio: number;
	resized: boolean;
	// The diff image, or null when the files are identical
	difference: Buffer | null;
};

// Pads an image on the right and bottom, in a translucent black that won't match the other image's content
function pad(image: PNG, width: number, height: number): PNG {
	const padded = new PNG({ width, height });

	for (let alpha = 3; alpha < padded.data.length; alpha += 4) {
		padded.data[alpha] = 64;
	}

	PNG.bitblt(image, padded, 0, 0, image.width, image.height, 0, 0);

	return padded;
}

export function compareImages(before: Buffer, after: Buffer): Comparison {
	if (before.equals(after)) {
		return { ratio: 0, resized: false, difference: null };
	}

	let a = PNG.sync.read(before);
	let b = PNG.sync.read(after);

	const width = Math.max(a.width, b.width);
	const height = Math.max(a.height, b.height);
	const resized = a.width !== b.width || a.height !== b.height;

	if (resized) {
		a = pad(a, width, height);
		b = pad(b, width, height);
	}

	const difference = new PNG({ width, height });
	const mismatched = pixelmatch(
		a.data,
		b.data,
		difference.data,
		width,
		height,
		{ threshold: config.pixelTolerance }
	);

	return {
		ratio: mismatched / (width * height),
		resized,
		difference: PNG.sync.write(difference),
	};
}
