<?php

use GFPDF\Helper\Helper_Abstract_Addon;
use GFPDF\Helper\Helper_Logger;
use GFPDF\Helper\Helper_Notices;
use GFPDF\Helper\Helper_Singleton;

/* Only run on test site and excluded from production build */
if ( ! defined( 'TEST_SUITE' ) || ! TEST_SUITE ) {
	return;
}

add_filter( 'gfpdf_one_time_action_routes', '__return_empty_array' );

/* Only run on E2E site and excluded from production build */
if ( ! defined( 'E2E_TEST_SUITE' ) || ! E2E_TEST_SUITE ) {
	return;
}

/**
 * Register a fake addon with Gravity PDF
 */
$addon = static function () {
	if ( ! class_exists( 'GFForms' ) || ! class_exists( 'GPDFAPI' ) || ! class_exists( '\GFPDF\Helper\Helper_Abstract_Addon' ) ) {
		return;
	}

	if ( ! class_exists( 'E2E_Add_On_Bootstrap' ) ) {
		class E2E_Add_On_Bootstrap extends Helper_Abstract_Addon {
		}
	}

	$name = 'Gravity PDF Example Plugin';
	$slug = 'gravity-pdf-example-plugin';

	$plugin = new E2E_Add_On_Bootstrap(
		$slug,
		$name,
		'Gravity PDF',
		'1.0',
		'',
		GPDFAPI::get_data_class(),
		GPDFAPI::get_options_class(),
		new Helper_Singleton(),
		new Helper_Logger( $slug, $name ),
		new Helper_Notices()
	);

	$plugin->set_edd_download_id( '' );
	$plugin->set_addon_documentation_slug( '' );
	$plugin->init();
};

add_action( 'init', $addon, 20 );

/* Stands in for development's POST /gravity-pdf/v1/form/{id}, which seeds a PDF with every setting left out at its
   default, as the admin UI saves it */
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gravity-pdf/v1',
			'/form/(?P<form>\d+)',
			[
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => static function ( WP_REST_Request $request ) {
					/* The registered fields list the editable roles, an admin-only function */
					require_once ABSPATH . 'wp-admin/includes/user.php';

					$input      = $request->get_json_params();
					$options    = GPDFAPI::get_options_class();
					$registered = $options->get_registered_fields();

					$fields = array_merge(
						$registered['form_settings'],
						$registered['form_settings_appearance'],
						$registered['form_settings_advanced'],
						GPDFAPI::get_mvc_class( 'Model_Form_Settings' )->setup_custom_appearance_settings(
							GPDFAPI::get_templates_class()->get_config_class( $input['template'] ?? 'zadani' )
						)
					);

					$settings = [];
					foreach ( $fields as $id => $field ) {
						if ( in_array( $field['type'] ?? '', [ 'hidden', 'button', 'descriptive_text' ], true ) ) {
							continue;
						}

						$value = $input[ $id ] ?? $field['std'] ?? '';

						switch ( $field['type'] ?? '' ) {
							case 'toggle':
								$value = in_array( $value, [ true, 'Yes', '1', 1 ], true ) ? 'Yes' : 'No';
								break;

							case 'checkbox':
								$value = in_array( $value, [ true, '1', 1 ], true ) ? '1' : '';
								break;

							case 'multicheck':
								$value = is_array( $value ) && ! empty( $value ) ? array_combine( $value, $value ) : [];
								break;

							/* Stored as [ width, height, unit ] */
							case 'paper_size':
								if ( isset( $value['width'] ) ) {
									$value = [ $value['width'], $value['height'], $value['unit'] ];
								}
								break;
						}

						$settings[ $id ] = $value;
					}

					/* Settings that aren't registered fields, e.g. `active` and `conditionalLogic` */
					$pdf_id = GPDFAPI::add_pdf( (int) $request['form'], array_merge( $input, $settings ) );
					if ( $pdf_id === false ) {
						return new WP_Error( 'gfpdf_e2e_add_pdf', 'Could not add the PDF', [ 'status' => 500 ] );
					}

					return new WP_REST_Response( [ 'id' => $pdf_id ], 201 );
				},
			]
		);
	}
);

/* A settings save leaves its notices in the site-wide `settings_errors` transient for the next page load: keep a copy
   per test, keyed by the cookie tools/playwright/fixtures/test.ts sets, and read that instead */
if ( ! empty( $_COOKIE['gpdf_e2e_test'] ) ) {
	$settings_errors_key = 'settings_errors_' . md5( sanitize_text_field( wp_unslash( $_COOKIE['gpdf_e2e_test'] ) ) );

	add_action(
		'set_transient_settings_errors',
		static function ( $value ) use ( $settings_errors_key ) {
			set_transient( $settings_errors_key, $value, 30 );
		}
	);

	/* An empty array, not false, so the shared transient isn't read in its place */
	add_filter(
		'pre_transient_settings_errors',
		static function () use ( $settings_errors_key ) {
			return get_transient( $settings_errors_key ) ?: [];
		}
	);

	add_action(
		'delete_transient_settings_errors',
		static function () use ( $settings_errors_key ) {
			delete_transient( $settings_errors_key );
		}
	);
}

/* Site-wide state a test needs, scoped to the requests that send the matching `X-GPDF-E2E-*` header, so the specs
   needing it run in parallel with the rest instead of changing the site under them. Playwright adds the header to
   every request a page makes, downloads and redirects included */
$gfpdf_e2e_header = static function ( string $name ): string {
	return sanitize_key( wp_unslash( $_SERVER[ 'HTTP_X_GPDF_E2E_' . strtoupper( $name ) ] ?? '' ) );
};

/* The deprecation notices are under test (scoped to the requests asking for them, below), so E2E runs keep them */
remove_filter( 'gfpdf_one_time_action_routes', '__return_empty_array' );

/* The site installs no core fonts, and the notice asking for them would take the place of the ones under test */
add_filter(
	'gfpdf_one_time_action_routes',
	static function ( $routes ) {
		return array_values(
			array_filter(
				$routes,
				static function ( $route ) {
					return ( $route['action'] ?? '' ) !== 'install_core_fonts';
				}
			)
		);
	}
);

/* Give the deprecation detection a third-party filter listener to find, on one hook of each shape the map names:
   a v3-shaped alias and a `gfpdf_legacy_` one. The dynamic `gfpdfe_` prefix walk is covered by PHPUnit instead,
   since it needs a form ID. The callbacks are pass-throughs, so they change nothing for the tests alongside them */
add_action(
	'init',
	static function () {
		if ( ! get_option( 'gfpdf_e2e_deprecated_filter' ) ) {
			return;
		}

		$passthrough = static function ( $value ) {
			return $value;
		};

		add_filter( 'gfpdf_rtl', $passthrough );
		add_filter( 'gfpdf_legacy_templates', $passthrough );
	}
);

/* The site is set up on pretty permalinks, which keeps their rewrite rules and .htaccess in place for the requests
   that need them. Plain permalinks don't read either */
if ( $gfpdf_e2e_header( 'permalinks' ) === 'plain' ) {
	add_filter( 'pre_option_permalink_structure', '__return_empty_string' );
}

if ( $gfpdf_e2e_header( 'debug_mode' ) === 'yes' ) {
	add_filter(
		'gfpdf_get_option_debug_mode',
		static function () {
			return 'Yes';
		}
	);
}

/* Stands in for the Developer Toolkit, which registers the "Toolkit" template header */
if ( $gfpdf_e2e_header( 'toolkit' ) === 'active' ) {
	add_filter(
		'gfpdf_template_header_details',
		static function ( $headers ) {
			$headers['toolkit'] = 'Toolkit';

			return $headers;
		}
	);
}

/* Stands in for a multisite network's media upload limit, which mustn't cap PDF template uploads */
if ( $gfpdf_e2e_header( 'media_upload_limit' ) === 'tiny' ) {
	add_filter(
		'upload_size_limit',
		static function () {
			return KB_IN_BYTES;
		}
	);
}

/* Stands in for DISALLOW_FILE_MODS, which can't be defined per request */
if ( $gfpdf_e2e_header( 'file_mods' ) === 'disallowed' ) {
	add_filter( 'file_mod_allowed', '__return_false' );
}

/* Strips the timestamp addForm() appends to form titles, and the " (1)" GF adds when two share a millisecond */
if ( $gfpdf_e2e_header( 'form_title' ) === 'unsuffixed' ) {
	add_filter(
		'gform_form_post_get_meta',
		static function ( $form ) {
			if ( isset( $form['title'] ) ) {
				$form['title'] = preg_replace( '/ \d{13}(?: \(\d+\))?$/', '', $form['title'] );
			}

			return $form;
		}
	);
}

/* The logged out timeout is a global setting, so the spec testing its cap asks for one per request */
$gfpdf_e2e_logged_out_timeout = $gfpdf_e2e_header( 'logged_out_timeout' );
if ( $gfpdf_e2e_logged_out_timeout !== '' ) {
	add_filter(
		'gfpdf_get_option_logged_out_timeout',
		static function () use ( $gfpdf_e2e_logged_out_timeout ) {
			return (int) $gfpdf_e2e_logged_out_timeout;
		}
	);
}

/* The deprecated features spec plants its signals site-wide, and the notice they raise would otherwise appear on
   every admin page the other specs take snapshots of */
if ( $gfpdf_e2e_header( 'deprecations' ) !== 'yes' ) {
	add_filter( 'gfpdf_get_option_deprecated_features', '__return_empty_array' );
}

/* Keeps a spec's notice dismissals in an option of its own, as the other specs' settings saves overwrite the shared one */
$gfpdf_e2e_own_dismissals = static function ( string $option ): void {
	add_filter(
		'gfpdf_get_option_action_dismissal',
		static function () use ( $option ) {
			return get_option( $option, [] );
		}
	);

	add_filter(
		'gfpdf_update_option_action_dismissal',
		static function ( $value ) use ( $option ) {
			update_option( $option, $value );

			return $value;
		}
	);
};

/* Adds a folder the write check fails on. Its failures are kept in an option of its own, as the other specs' system
   reports overwrite the shared one */
if ( $gfpdf_e2e_header( 'unwritable_folders' ) === 'yes' ) {
	add_filter(
		'gfpdf_installer_create_folders',
		static function ( $folders ) {
			/* Outside the bind mounts, so the mode holds. wp-env never runs PHP as root. Matches the spec's READ_ONLY_FOLDER */
			$dir = '/tmp/gfpdf-e2e-read-only/';
			if ( ! is_dir( $dir ) ) {
				mkdir( $dir, 0555 );
			}

			$folders[] = $dir;

			return $folders;
		}
	);

	add_filter(
		'pre_option_gfpdf_unwritable_folders',
		static function () {
			return get_option( 'gfpdf_e2e_unwritable_folders', [] );
		}
	);

	add_filter(
		'pre_update_option_gfpdf_unwritable_folders',
		static function ( $value, $old_value ) {
			update_option( 'gfpdf_e2e_unwritable_folders', $value );

			return $old_value;
		},
		10,
		2
	);

	$gfpdf_e2e_own_dismissals( 'gfpdf_e2e_action_dismissal' );
}

/* Adds an extension's warning to a settings save, for the spec checking its colour */
if ( $gfpdf_e2e_header( 'settings_warning' ) === 'yes' ) {
	add_filter(
		'pre_update_option_gfpdf_settings',
		static function ( $value ) {
			add_settings_error( 'gfpdf-notices', 'e2e-warning', 'An extension warning', 'warning' );

			return $value;
		}
	);
}

/* The editors open on the Visual tab whatever the last test left them on. WordPress remembers the tab per user, and
   every test shares the one admin */
add_filter(
	'wp_default_editor',
	static function () {
		return 'tinymce';
	}
);
