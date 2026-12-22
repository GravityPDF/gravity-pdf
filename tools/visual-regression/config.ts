// Baselines must come from the CI runner that verifies them, as macOS anti-aliasing differs. Refresh them with the
// `update-visual-baselines` PR label rather than committing local PNGs.
export const config = {
	// Where tools/playwright/utils/snapshot.ts writes its shots
	shotsDir: 'tmp/visual/current',

	// Under tests/, which .gitattributes export-ignores, so the baselines never ship in the release zip
	baselineDir: 'tests/playwright/visual-baselines',

	differenceDir: 'tmp/visual/difference',

	// Fraction of pixels allowed to differ; absorbs anti-aliasing fringe between Linux runs while still catching layout
	// and content changes
	threshold: 0.01,

	// Per-pixel colour tolerance: absorbs the ±1-level drift Chromium's gradients show between runs, not a 2-level change
	pixelTolerance: 0.005,
};
