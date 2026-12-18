/* eslint-disable no-console -- CLI script: its output is the report */
/*
 * Compares this run's shots with the committed baselines. Fails when a shot drifts past the threshold or has no
 * baseline, and writes an image of each failing difference to `differenceDir`.
 */
import {
	existsSync,
	mkdirSync,
	readdirSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs';
import { join } from 'node:path';
import { compareImages } from './compare-images.mts';
import { config } from './config.ts';

const { shotsDir, baselineDir, differenceDir, threshold } = config;

const listShots = (dir: string) =>
	existsSync(dir)
		? readdirSync(dir).filter((file) => file.endsWith('.png'))
		: [];

const percent = (ratio: number) => `${(ratio * 100).toFixed(3)}%`;

const shots = listShots(shotsDir);
const baselines = listShots(baselineDir);

if (!shots.length) {
	console.error(`No shots found in ${shotsDir}`);
	process.exit(1);
}

rmSync(differenceDir, { recursive: true, force: true });
mkdirSync(differenceDir, { recursive: true });

let failures = 0;

for (const shot of shots) {
	if (!baselines.includes(shot)) {
		failures++;
		console.log(`  new      no baseline  ${shot}`);
		continue;
	}

	const { ratio, resized, difference } = compareImages(
		readFileSync(join(baselineDir, shot)),
		readFileSync(join(shotsDir, shot))
	);
	const passes = ratio <= threshold;

	if (!passes) {
		failures++;
		writeFileSync(join(differenceDir, shot), difference!);
	}

	console.log(
		`  ${passes ? 'pass   ' : 'CHANGED'}  ${percent(ratio).padStart(11)}  ${shot}${resized ? ' (resized)' : ''}`
	);
}

// Not a failure, as a local run may only cover some of the specs
for (const baseline of baselines.filter((file) => !shots.includes(file))) {
	console.log(`  unused   no shot      ${baseline}`);
}

console.log(
	`\n${shots.length} compared: ${failures} failed (threshold ${threshold * 100}%).`
);

if (failures) {
	process.exitCode = 1;
}
