<?php

namespace GFPDF\Tests;

use Exception;
use GFPDF\Controller\Controller_Install;
use GFPDF\Controller\Controller_Uninstaller;
use GFPDF\Helper\Helper_Abstract_Fields;
use GFPDF\Helper\Helper_Pdf_Queue;
use GFPDF\Model\Model_Install;
use GFPDF\Model\Model_Uninstall;
use GFPDF\Statics\Deprecation_V3;
use WP_UnitTestCase;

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
class Test_Uninstaller extends WP_UnitTestCase {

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

	/**
	 * The WP Unit Test Set up function
	 *
	 * @since 6.0
	 */
	public function set_up() {
		parent::set_up();

		$this->controller = Controller_Uninstaller::get_instance();
		$this->model      = $this->controller->model;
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
		$installer_model = new Model_Install( $gfpdf->log, $gfpdf->data, $gfpdf->misc, $gfpdf->notices, new Helper_Pdf_Queue( $gfpdf->log ), $this->model );
		$installer       = new Controller_Install( $installer_model, $gfpdf->gform, $gfpdf->log, $gfpdf->notices, $gfpdf->data, $gfpdf->misc );
		$installer->check_install_status();

		/* Verify the plugin is installed correctly before removing */
		$this->assertTrue( is_dir( $gfpdf->data->template_location ) );
		$this->assertNotFalse( get_option( 'gfpdf_current_version' ) );

		/* Uninstall */
		$this->model->uninstall_plugin();

		/* Check software was uninstalled */
		$this->assertFalse( is_dir( $gfpdf->data->template_location ) );
		$this->assertFalse( get_option( 'gfpdf_current_version' ) );

		/* Reinstall: the version change creates the folders */
		$installer->setup_defaults();
		$installer->check_install_status();

		/* Verify the install works correctly */
		$this->assertTrue( is_dir( $gfpdf->data->template_location ) );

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
		$installer_model = new Model_Install( $gfpdf->log, $gfpdf->data, $gfpdf->misc, $gfpdf->notices, new Helper_Pdf_Queue( $gfpdf->log ), $this->model );
		$installer       = new Controller_Install( $installer_model, $gfpdf->gform, $gfpdf->log, $gfpdf->notices, $gfpdf->data, $gfpdf->misc );
		$installer->check_install_status();

		/* The deprecation notices' record of what this site uses, and the dismissals against it, ride in this row */
		update_option(
			'gfpdf_settings',
			[
				'deprecated_features' => [ 'legacy_endpoint' ],
				'action_dismissal'    => [ 'deprecated_feature_legacy_endpoint' => 'deprecated_feature_legacy_endpoint' ],
			]
		);

		/* The forms a legacy download URL has been served for are recorded in a row of their own */
		update_option( Deprecation_V3::LEGACY_ENDPOINT_OPTION, [ 1 ], false );

		update_option( 'gpdf_sl_abc_123', true );
		update_option( 'gpdf_sl_failed_123', true );
		update_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS, true );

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
		$this->assertFalse( get_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS ) );

		wp_set_current_user( 0 );
	}

	/**
	 * The network-shared license package cache lives in sitemeta, so it needs its own cleanup on uninstall
	 *
	 * @since 6.16.0
	 */
	public function test_remove_plugin_network_options() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network options only exist on Multisite' );
		}

		update_site_option( 'gpdf_sl_net_abc123', [ 'timeout' => time(), 'value' => '{}' ] );
		update_site_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS, true );
		$this->assertNotFalse( get_site_option( 'gpdf_sl_net_abc123' ) );

		$this->model->remove_plugin_network_options();

		/* No cache flush here on purpose — the uninstall must invalidate what it deletes */
		$this->assertFalse( get_site_option( 'gpdf_sl_net_abc123' ) );
		$this->assertFalse( get_site_option( Helper_Abstract_Fields::PROCESS_SUBMITTED_RICH_TEXT_MERGE_TAGS ) );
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

	public function test_remove_folder_structure_logs_a_failed_removal() {
		global $gfpdf;

		$misc = $this->getMockBuilder( \GFPDF\Helper\Helper_Misc::class )->disableOriginalConstructor()->onlyMethods( [ 'rmdir' ] )->getMock();
		$misc->method( 'rmdir' )->willReturn( false );

		$model = new Model_Uninstall( $gfpdf->gform, $gfpdf->log, $gfpdf->data, $misc, $gfpdf->notices, new Helper_Pdf_Queue( $gfpdf->log ) );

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
