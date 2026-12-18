Gravity PDF
==========================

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
3. Run `composer install`
4. Run `yarn && yarn start`
5. Access a local development site at `http://localhost:8700` with the login `admin` and `password`.

You can reset the database back to its original state with `yarn wp-env clean all`. When all else fails, delete everything and start again with `yarn wp-env destroy`.

[See the WordPress Developer Handbook for more details about managing the docker environment](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/#wp-env-run-container-command).

### Enable X-Debug

X-Debug is enabled by default for step debugging and profiling. If you need to [use other X-Debug modes](https://xdebug.org/docs/all_settings#mode) you can manually start the environment and pass the appropriate modes in: `yarn wp-env start --xdebug=profile,trace,debug`.

### Switch PHP Versions

The default version that will be configured is PHP 8.5. If you want to change this you can adjust the `phpVersion` value in `tools/wp-env/development.json` and then stop and start the environment with `yarn wp-env start`.

### Captured Email

Local sites can't send mail, so `tools/mu-plugins/mail-catcher.php` saves each email to `wp-content/uploads/mail-capture/<date>-<id>/` instead: a `mail.json` plus a copy of every attachment in `attachments/`. It loads in the dev and E2E environments (not PHPUnit), and nothing clears the folder, so delete it when you're done. Define `GPDF_DISABLE_MAIL_CAPTURE` (constant or environment variable) to send mail normally. For [WordPress Playground](https://wordpress.github.io/wordpress-playground/developers/local-development/wp-playground-cli), mount the mu-plugins: `npx @wp-playground/cli server --mount=./tools/mu-plugins:/wordpress/wp-content/mu-plugins`.

## Building JavaScript

If you are making changes to any of the JavaScript or CSS, run `yarn dev` to ensure the files automatically gets built when you make changes on the file system.

## Linting

To lint your:

1. JS code using `yarn lint:js`
2. CSS code using `yarn lint:css`
3. PHP code using `composer lint`

You can auto-fix many issues with `yarn format` and `composer lint:fix`.

## Automated Tests

The automated test suite can only be run using Docker. 

### E2E

Useful commands include:

```
yarn test:e2e            # headless run
yarn test:e2e:debug      # interactive Playwright UI
```

### PHPUnit

Run full suite of tests using `yarn test:php` or `yarn test:php:multisite`.

### JavaScript

The JavaScript unit tests can be run with `yarn test:js`

# Documentation

All documentation can be found at [https://docs.gravitypdf.com](https://docs.gravitypdf.com).
