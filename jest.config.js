module.exports = {
	clearMocks: true,
	collectCoverageFrom: [
		'src/assets/js/react/**/*.{js,jsx}',
		'!src/assets/js/react/api/*.{js,jsx}',
		'!src/assets/js/react/store/*.{js,jsx}',
		'!src/assets/js/react/utilities/versionCompare.{js,jsx}',
	],
	roots: [ './tests/js-unit' ],
	transform: {
		'^.+\\.js?$': 'babel-jest',
	},
	// Enzyme loads css-what, which only ships as an ES module
	transformIgnorePatterns: [ '/node_modules/(?!css-what/)' ],
	coverageThreshold: {
		global: {
			branches: 75,
			functions: 75,
			lines: 75,
			statements: 75,
		},
	},
	setupFilesAfterEnv: [ './tests/js-unit/setupTests.js' ],
	coverageDirectory: './tmp/jest-coverage',
	testEnvironment: 'jsdom',
	testEnvironmentOptions: {
		customExportConditions: [ 'require', 'node', 'node-addons' ],
	},
};
