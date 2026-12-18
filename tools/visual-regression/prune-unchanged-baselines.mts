/* eslint-disable no-console -- CLI script: its output is the report */
/*
 * Reverts refreshed baselines whose only difference from the committed ones is capture noise, so a refresh commits
 * the shots that actually moved. A refresh rewrites every baseline, and a re-encoded PNG is a new blob to git even
 * when it decodes (near-)identically.
 *
 * "Unchanged" means a drift `visual:compare` would pass, at the same size. Additions and deletions are left alone.
 *
 * Run after refreshing the baselines and before `git add`.
 */
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { compareImages } from './compare-images.mts';
import { config } from './config.ts';

const { baselineDir, threshold } = config;

const git = (args: string[]) =>
	execFileSync('git', args, { encoding: 'utf8' }).trim();

const modified = git([
	'diff',
	'--diff-filter=M',
	'--name-only',
	'--',
	baselineDir,
])
	.split('\n')
	.filter(Boolean);

const reverted: string[] = [];

for (const file of modified) {
	const committed = execFileSync('git', ['show', `HEAD:${file}`], {
		maxBuffer: 64 * 1024 * 1024,
	});
	const { ratio, resized } = compareImages(committed, readFileSync(file));
	const label = resized ? 'resized' : `${(ratio * 100).toFixed(3)}%`;

	if (!resized && ratio <= threshold) {
		reverted.push(file);
		console.log(`  revert  ${label.padStart(8)}  ${file}`);
	} else {
		console.log(`  update  ${label.padStart(8)}  ${file}`);
	}
}

if (reverted.length) {
	git(['checkout', 'HEAD', '--', ...reverted]);
}

console.log(
	`\n${modified.length} rewritten: ${reverted.length} reverted as noise (threshold ${threshold * 100}%).`
);
