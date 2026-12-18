Gravity PDF
==========================

[![codecov](https://codecov.io/gh/GravityPDF/gravity-pdf/branch/development/graph/badge.svg)](https://codecov.io/gh/GravityPDF/gravity-pdf)

Gravity PDF is a GPLv2-licensed WordPress plugin that allows you to automatically generate, email and download PDF documents using the popular form-builder plugin, [Gravity Forms](https://gpdf.us/gf) (affiliate link). Find out more about Gravity PDF at [https://gravitypdf.com](https://gravitypdf.com/).

# About

This Git repository is for developers who want to contribute to Gravity PDF. **Don't use it in production**. For production use, [download from GravityPDF.com](https://gravitypdf.com).

The `development` branch is considered our bleeding edge branch, with all new changes pushed to it. All releases are tagged appropriately.

# Installation

## Prerequisites

* [Git](https://git-scm.com/)
* [Yarn](https://yarnpkg.com/en/docs/install)
* Docker Desktop ([Windows](https://docs.docker.com/docker-for-windows/install/) or [Mac](https://docs.docker.com/docker-for-mac/install/)) / [Docker Toolbox](https://docs.docker.com/toolbox/) or [Composer](https://getcomposer.org/)

## Setup for Docker 

The Docker setup will create a fully functional development environment preconfigured for Gravity PDF. 

1. Clone the repository using `git clone https://github.com/GravityPDF/gravity-pdf/` from the terminal
2. Gravity Forms installs with Composer from composer.gravity.io, so save a valid Gravity Forms license key for it (written to the gitignored `auth.json`): `composer config http-basic.composer.gravity.io <license key> http://localhost`
3. Run `composer install && composer run prefix` (PHP 7.4)
4. Run `yarn && yarn build:production`
5. Start Docker and then run `yarn wp-env start`
6. Access a local development site at `http://localhost:8700` with the login `admin` and `password`.

You can reset the database back to its original state with `yarn wp-env clean all`. When all else fails, delete everything and start again with `yarn wp-env destroy`.

[See the WordPress Developer Handbook for more details about managing the docker environment](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/#wp-env-run-container-command).

### Enable X-Debug

X-Debug is enabled by default for step debugging and profiling. If you need to [use other X-Debug modes](https://xdebug.org/docs/all_settings#mode) you can manually start the environment and pass the appropriate modes in: `yarn wp-env start --xdebug=profile,trace,debug`.

### Switch PHP Versions

The default version that will be configured is PHP 8.5. If you want to change this you can adjust the `phpVersion` value in `tools/wp-env/development.json` and then stop and start the environment with `yarn wp-env start`.

## Setup without Docker

If you would rather use your own development environment, you can build Gravity PDF using the following commands. 

1. Clone the repository using `git clone https://github.com/GravityPDF/gravity-pdf/`
1. Run `yarn && yarn build:production`
1. Save a valid Gravity Forms license key for composer.gravity.io: `composer config http-basic.composer.gravity.io <license key> http://localhost`
1. Run `composer install`
1. Run `composer run prefix`

## Building JavaScript

If you are making changes to any of the JavaScript or CSS, run `yarn build:dev` to ensure the files automatically gets built when you make changes on the file system.

## Linting

To lint your JS code use `yarn lint:js`, and to try automatically fix it use `yarn lint:js:fix`.

To lint your PHP code, use `composer lint`, and to try automatically fix it use `composer lint:fix`.

## Automated Tests

The automated test suite can only be run using Docker. 

### E2E

The Playwright suite in `tests/playwright/` runs against its own environment on port 8702 (`tools/wp-env/e2e.json`), which mounts Gravity Forms from `vendor/gravity/gravityforms`.

```
yarn wp-env:e2e start
yarn test:e2e
yarn test:e2e:debug
```

In CI the specs also screenshot the section under test (`snapshot()`, set `VISUAL=1` to take them locally), and the `visual-regression` job diffs them against `tests/playwright/visual-baselines/`, failing on more than 1% drift or a shot with no baseline. Baselines only hold on the Linux runner, so never commit ones captured locally: add the `update-visual-baselines` label to the PR and the job commits that run's shots to the branch instead. Remove the label and push a new commit to confirm the compare passes.

### PHPUnit

The tests in `tests/phpunit/integration/` run against their own environment on port 8701 (`tools/wp-env/integration.json`); the bootstrap, configs, mocks and fixtures are in `tools/phpunit/`. The Polls, Quiz and Survey add-ons are stubbed (`tools/phpunit/stubs/`), so assert on Gravity PDF's output rather than theirs. The `ajax` group runs on its own.

```
yarn wp-env:integration start
yarn test:php
yarn test:php --group ajax
yarn test:php:multisite
```

### JavaScript

The JavaScript unit tests can be run with `yarn test:js`

# Documentation

All documentation can be found at [https://docs.gravitypdf.com](https://docs.gravitypdf.com).
