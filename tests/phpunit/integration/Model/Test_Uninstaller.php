<?php

declare( strict_types=1 );

namespace GFPDF\Model;
use Exception;
use GFPDF\Controller\Controller_Install;
use GFPDF\Controller\Controller_Uninstaller;
use GFPDF\Helper\Helper_Abstract_Fields;
use GFPDF\Model\Model_Custom_Fonts;
use GFPDF\Model\Model_Install;
use GFPDF\Model\Model_Pdf_Cache;
use GFPDF\Model\Model_Uninstall;
use GFPDF\Statics\Cache;
use GFPDF\Statics\Deprecation_V3;
use GFPDF\Tests\Concerns\RecordsFontFailures;
use GFPDF\Tests\Concerns\SwitchesNetwork;
use GFPDF\Tests\Concerns\UnregistersMvcClasses;
use GFPDF\Tests\Integration\TestCase;

/**
 * Test Gravity PDF Uninstall functionality
 *
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       1.0
 */

/**
 * Test the model / controller for the Uninstaller
 *
 * @since 6.0
 * @group uninstaller
 */
class Test_Uninstaller extends TestCase {

	use RecordsFontFailures;
	use SwitchesNetwork;
	use UnregistersMvcClasses;

	/**
	 * Our Controller
	 *
	 * @var Controller_Uninstaller
	 *
	 * @since 6.0
	 */
	public $controller;

	/**
	 * Our Model
	 *
	 * @var Model_Uninstall
	 *
	 * @since 6.0
	 */
	public $model;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		static::load_fixtures( [ 'all-form-fields' ] );
	}

	public static function tear_down_after_class(): void {
		global $gfpdf;

		/*
		 * test_remove_plugin_options() wipes the gfpdf_settings DB row but
		 * $gfpdf->options->settings stays at whatever it was before that test
		 * ran. Reloading from the DB after the class finishes keeps the
		 * in-memory state authoritative for later classes that don't
		 * defensively reload settings themselves.
		 */
		$gfpdf->options->set_plugin_settings();

		/* Null the Controller_Uninstaller singleton so its captured Model_Uninstall can't leak into other classes. */
		$instance = new \ReflectionProperty( \GFPDF\Controller\Controller_Uninstaller::class, 'instance' );
		if ( PHP_VERSION_ID < 80100 ) {
			$instance->setAccessible( true ); /* required on PHP <8.1 to write a protected static */
		}
		$instance->setValue( null, null );

		parent::tear_down_after_class();
	}

	public function set_up(): void {
		parent::set_up();

		$this->controller = Controller_Uninstaller::get_instance();
		$this->model      = $this->controller->model;

		/* Reseed the fixture's PDF settings per test — GFAPI writes bypass the WP test transaction, so a prior uninstall test in this class leaves them unset. */
		$fixture_form = $this->form( 'all-form-fields' );
		$current      = \GFAPI::get_form( $fixture_form['id'] );
		if ( $current && ! isset( $current['gfpdf_form_settings'] ) ) {
			$current['gfpdf_form_settings'] = $fixture_form['gfpdf_form_settings'];
			\GFAPI::update_form( $current );
		}
	}

	/**
	 * Check we are uninstalling correctly
	 *
	 * @since 4.0
	 */
	public function test_uninstall_plugin() {
		global $gfpdf;

		/* Set admin screen */
		set_current_screen( 'edit.php' );

		/* Set up authorized user */
		$user_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		$this->assertIsInt( $user_id );

		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}

		wp_set_current_user( $user_id );

		/** @var Controller_Install $installer */
		global $gfpdf;
		$installer_model = new Model_Install( $gfpdf->log, $gfpdf->data, $gfpdf->misc, $gfpdf->notices, $this->model );
		$installer       = new Controller_Install( $installer_model, $gfpdf->gform, $gfpdf->log, $gfpdf->notices, $gfpdf->data, $gfpdf->misc );

		/* Force install_plugin() to run even when a prior test left $data->is_installed=true after wiping the DB option */
		$gfpdf->data->is_installed = false;
		$installer->check_install_status();

		/* Verify the plugin is installed correctly before removing */
		$this->assertDirectoryExists( $gfpdf->data->template_location );
		$this->assertNotFalse( get_option( 'gfpdf_current_version' ) );

		/* Install queued the font sync, and a failed download left its records */
		$this->assertNotFalse( wp_next_scheduled( Model_Font_Downloader::SYNC_EVENT ) );
		$this->set_font_failures( [ 'Garuda.ttf' => $this->failure() ] );
		$this->set_back_off( 'Garuda.ttf' );
		set_transient( Model_Font_Downloader::SYNC_REMAINING, [ 'Garuda.ttf' ], DAY_IN_SECONDS );
		set_site_transient( Model_Font_Sources::LANGUAGE_FONT_KEYS, [ 'garuda' ], DAY_IN_SECONDS );
		update_site_option( Model_Font_Downloader::CLEANUP, true );
		update_site_option( Model_Font_Downloader::WANTED, [ 'Sun-ExtA.ttf' ] );
		wp_schedule_single_event( time(), Model_Font_Downloader::CLEANUP_EVENT );

		/* Uninstall */
		$this->model->uninstall_plugin();

		$this->assertFalse( wp_next_scheduled( Model_Font_Downloader::SYNC_EVENT ) );
		$this->assertFalse( wp_next_scheduled( Model_Font_Downloader::CLEANUP_EVENT ) );
		$this->assertFalse( $this->get_font_failures() );
		$this->assertFalse( $this->get_back_off( 'Garuda.ttf' ) );
		$this->assertFalse( get_transient( Model_Font_Downloader::SYNC_REMAINING ) );
		$this->assertFalse( get_site_transient( Model_Font_Sources::LANGUAGE_FONT_KEYS ) );
		$this->assertFalse( get_site_option( Model_Font_Downloader::CLEANUP ) );
		$this->assertFalse( get_site_option( Model_Font_Downloader::WANTED ) );

		/* Check software was uninstalled */
		$this->assertDirectoryDoesNotExist( $gfpdf->data->template_location );
		$this->assertFalse( get_option( 'gfpdf_current_version' ) );

		/* Reinstall: the version change creates the folders */
		$installer->setup_defaults();
		$installer->check_install_status();

		/* Verify the install works correctly */
		$this->assertDirectoryExists( $gfpdf->data->template_location );

		/* The install's options roll back with the test, so don't leave the in-memory flag ahead of them */
		$gfpdf->data->is_installed = false;

		wp_set_current_user( 0 );
	}

	/**
	 * Check we are removing all traces of our gfpdf options
	 *
	 * @since 4.0
	 */
	public function test_remove_plugin_options() {

		/* Set admin screen */
		set_current_screen( 'edit.php' );

		/* Set up authorized user */
		$user_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		$this->assertIsInt( $user_id );

		if ( is_multisite() ) {
			grant_super_admin( $user_id );
		}

		wp_set_current_user( $user_id );

		/** @var Controller_Install $installer */
		global $gfpdf;
		$installer_model = new Model_Install( $gfpdf->log, $gfpdf->data, $gfpdf->misc, $gfpdf->notices, $this->model );
		$installer       = new Controller_Install( $installer_model, $gfpdf->gform, $gfpdf->log, $gfpdf->notices, $gfpdf->data, $gfpdf->misc );

		/* Force install_plugin() to run even when a prior test left $data->is_installed=true after wiping the DB option */
		$gfpdf->data->is_installed = false;
		$installer->check_install_status();

		/* The deprecation notices' record of what this site uses, and the dismissals against it, ride in this row */
		update_option(
			'gfpdf_settings',
			[
				'deprecated_features' => [ 'legacy_endpoint' ],
				'action_dismissal'    => [ 'deprecated_feature_legacy_endpoint' => 'deprecated_feature_legacy_endpoint' ],
			]
		);

		/* 6.17 recorded the forms a legacy download URL had been served for, and uninstall still clears that row */
		update_option( Deprecation_V3::LEGACY_ENDPOINT_OPTION, [ 1 ], false );

		update_option( 'gpdf_sl_abc_123', true );
		update_option( 'gpdf_sl_failed_123', true );
		update_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS, true );

		Cache::bump_generation();
		Cache::bump_form_generation( 1 );
		update_option( Model_Pdf_Cache::SWEEP_STATE_OPTION, [ 'last_slice_at' => time() ], false );
		update_option( Model_Pdf_Cache::PURGE_REQUEST_OPTION, '1', false );

		$this->assertArrayHasKey( 'deprecated_features', get_option( 'gfpdf_settings' ) );
		$this->assertNotFalse( get_option( Deprecation_V3::LEGACY_ENDPOINT_OPTION ) );
		$this->assertArrayHasKey( 'action_dismissal', get_option( 'gfpdf_settings' ) );

		$this->assertNotFalse( get_option( 'gfpdf_is_installed' ) );
		$this->assertNotFalse( get_option( 'gfpdf_current_version' ) );
		$this->assertNotFalse( get_option( 'gfpdf_settings' ) );
		$this->assertNotFalse( get_option( 'gpdf_sl_abc_123' ) );
		$this->assertNotFalse( get_option( 'gpdf_sl_failed_123' ) );

		$this->model->remove_plugin_options();

		/* No cache flush here on purpose — the uninstall must invalidate what it deletes */
		$this->assertFalse( get_option( 'gfpdf_is_installed' ) );
		$this->assertFalse( get_option( 'gfpdf_current_version' ) );
		$this->assertFalse( get_option( 'gfpdf_settings' ) );
		$this->assertFalse( get_option( Deprecation_V3::LEGACY_ENDPOINT_OPTION ) );
		$this->assertFalse( get_option( 'gpdf_sl_abc_123' ) );
		$this->assertFalse( get_option( 'gpdf_sl_failed_123' ) );
		$this->assertFalse( get_option( 'gfpdf_cache_generation' ) );
		$this->assertFalse( get_option( 'gfpdf_cache_form_generation' ) );
		$this->assertFalse( get_option( Model_Pdf_Cache::SWEEP_STATE_OPTION ) );
		$this->assertFalse( get_option( Model_Pdf_Cache::PURGE_REQUEST_OPTION ) );
		$this->assertFalse( get_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS ) );

		wp_set_current_user( 0 );
	}

	public function test_remove_plugin_network_options() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network options only exist on Multisite' );
		}

		update_site_option( 'gpdf_sl_net_abc123', [ 'timeout' => time(), 'value' => '{}' ] );
		update_site_option( Model_Custom_Fonts::SITE_FONTS_PREFIX . '2', [ 'brand' => [ 'Brand.ttf' ] ] );
		update_site_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS, true );
		$this->assertNotFalse( get_site_option( 'gpdf_sl_net_abc123' ) );
		set_site_transient( 'gfpdf_cleanup_tmp_dir', 1 );

		$this->model->remove_plugin_network_options();

		/* No cache flush here on purpose — the uninstall must invalidate what it deletes */
		$this->assertFalse( get_site_option( 'gpdf_sl_net_abc123' ) );
		$this->assertFalse( get_site_option( Model_Custom_Fonts::SITE_FONTS_PREFIX . '2' ) );
		$this->assertFalse( get_site_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS ) );
		$this->assertFalse( get_site_transient( 'gfpdf_cleanup_tmp_dir' ) );
	}

	/**
	 * Check we are successfully removing our GF PDF Settings
	 *
	 * @since 4.0
	 */
	public function test_remove_plugin_form_settings() {
		global $gfpdf;

		/* Verify the form data is there */
		$forms = $gfpdf->gform->get_forms();
		$found = false;
		foreach ( $forms as $form ) {
			if ( isset( $form['gfpdf_form_settings'] ) ) {
				$found = true;
				break;
			}
		}

		$this->assertTrue( $found );

		/* Verify the form data is removed */
		$this->model->remove_plugin_form_settings();

		$new_forms = $gfpdf->gform->get_forms();
		foreach ( $new_forms as $form ) {
			$this->assertFalse( isset( $form['gfpdf_form_settings'] ) );
		}

		/* Reset forms */
		foreach ( $forms as $form ) {
			$gfpdf->gform->update_form( $form );
		}
	}

	public function test_remove_plugin_transients_clears_settings_user_data_transient() {
		$transients = [
			'gfpdf_settings_user_data_' . get_current_user_id(),
			'gfpdf_settings_user_data_999',
			'gfpdf_settings_user_data',
		];

		foreach ( $transients as $transient ) {
			set_transient( $transient, [ 'key' => 'value' ], HOUR_IN_SECONDS );
		}

		$this->model->remove_plugin_transients();

		foreach ( $transients as $transient ) {
			$this->assertFalse( get_transient( $transient ), $transient );
		}
	}

	public function test_deactivate_plugin_defaults_basename_when_empty() {
		$this->model->deactivate_plugin( '' );

		$this->assertFalse( is_plugin_active( PDF_PLUGIN_BASENAME ) );
	}

	public function test_deactivate_plugin_wraps_string_basename_in_array() {
		$this->model->deactivate_plugin( 'unknown/plugin.php' );

		$this->assertFalse( is_plugin_active( 'unknown/plugin.php' ) );
	}

	public function test_removing_the_font_state_clears_what_every_site_shares() {
		$this->store_font_state();

		$this->model->remove_font_state();

		$this->assert_font_records_removed();
		$this->assertFalse( $this->get_back_off( 'Garuda.ttf' ) );
	}

	public function test_removing_the_font_state_only_clears_the_back_offs_of_font_files() {
		$this->set_back_off( 'not-on-the-manifest.ttf' );

		$this->model->remove_font_state();

		$this->assertNotFalse( $this->get_back_off( 'not-on-the-manifest.ttf' ) );
	}

	public function test_a_subsite_removes_the_font_state_every_site_shares() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}

		$this->store_font_state();

		switch_to_blog( self::factory()->blog->create() );
		try {
			$this->model->remove_font_state();
		} finally {
			restore_current_blog();
		}

		$this->assert_font_records_removed();
	}

	public function test_another_network_removes_the_font_state_from_the_main_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}

		$this->store_font_state();

		$this->on_another_network(
			function () {
				$this->model->remove_font_state();
			}
		);

		$this->assertFalse( $this->get_font_failures() );
		$this->assertFalse( $this->get_font_cleanup() );
	}

	public function test_removing_the_font_state_without_the_font_sources_still_clears_the_records() {
		$this->store_font_state();

		$this->without_mvc_class(
			'Model_Font_Sources',
			function () {
				$this->model->remove_font_state();
			}
		);

		$this->assert_font_records_removed();
		$this->assertNotFalse( $this->get_back_off( 'Garuda.ttf' ), 'Left to expire, as the files it could be for are unknown' );
	}

	private function store_font_state(): void {
		$this->set_font_failures( [ 'Garuda.ttf' => $this->failure() ] );
		$this->set_back_off( 'Garuda.ttf' );
		$this->set_font_cleanup( $this->font_cleanup_state() );
		set_site_transient( Model_Font_Sources::LANGUAGE_FONT_KEYS, [ 'garuda' ], DAY_IN_SECONDS );
	}

	private function assert_font_records_removed(): void {
		$this->assertFalse( $this->get_font_failures() );
		$this->assertFalse( $this->get_font_cleanup() );
		$this->assertFalse( get_site_transient( Model_Font_Sources::LANGUAGE_FONT_KEYS ) );
	}

	public function test_remove_folder_structure_logs_a_failed_removal() {
		global $gfpdf;

		$misc = $this->getMockBuilder( \GFPDF\Helper\Helper_Misc::class )->disableOriginalConstructor()->onlyMethods( [ 'rmdir' ] )->getMock();
		$misc->method( 'rmdir' )->willReturn( false );

		$model = new Model_Uninstall( $gfpdf->gform, $gfpdf->log, $gfpdf->data, $misc, $gfpdf->notices, new \GFPDF\Helper\Helper_Pdf_Queue( $gfpdf->log ) );

		add_filter(
			'gfpdf_uninstall_path',
			function () {
				return [ get_temp_dir() ];
			}
		);

		$gfpdf->notices->clear();
		$model->remove_folder_structure();

		$this->assertTrue( $gfpdf->notices->has_error() );
		$gfpdf->notices->clear();
	}
}
