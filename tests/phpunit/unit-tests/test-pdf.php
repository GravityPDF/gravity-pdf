<?php

namespace GFPDF\Tests;

use Exception;
use GF_Field;
use GFAPI;
use GFCache;
use GFPDF\Controller\Controller_PDF;
use GFPDF\Helper\Fields\Field_Products;
use GFPDF\Helper\Helper_Field_Container;
use GFPDF\Helper\Helper_PDF;
use GFPDF\Helper\Helper_Url_Signer;
use GFPDF\Model\Model_PDF;
use GFPDF\Plugins\DeveloperToolkit\Loader\Helper;
use GFPDF\Statics\Notes;
use GFPDF\Tests\Concerns\CreatesPdfHelper;
use GFPDF\View\View_PDF;
use GFPDF_Vendor\Monolog\Handler\TestHandler;
use GFPDF_Vendor\Monolog\Logger;
use GFPDF_Vendor\Mpdf\Mpdf;
use GPDFAPI;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;
use WP_UnitTestCase;

/**
 * Test Gravity PDF Endpoint Functionality
 *
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       1.0
 */

/**
 * Test the model / view / controller for the PDF Endpoint functionality
 *
 * @since 4.0
 * @group pdf
 */
class Test_PDF extends WP_UnitTestCase {

	use CreatesPdfHelper;

	/**
	 * Our Settings Controller
	 *
	 * @var Controller_PDF
	 *
	 * @since 4.0
	 */
	public $controller;

	/**
	 * Our Settings Model
	 *
	 * @var Model_PDF
	 *
	 * @since 4.0
	 */
	public $model;

	/**
	 * Our Settings View
	 *
	 * @var View_PDF
	 *
	 * @since 4.0
	 */
	public $view;

	/**
	 * The WP Unit Test Set up function
	 *
	 * @since 4.0
	 */
	public function set_up() {
		global $gfpdf;

		/* run parent method */
		parent::set_up();

		/* Setup our test classes */
		$this->model = new Model_PDF( $gfpdf->gform, $gfpdf->log, $gfpdf->options, $gfpdf->data, $gfpdf->misc, $gfpdf->notices, $gfpdf->templates, new Helper_Url_Signer() );
		$this->view  = new View_PDF( [], $gfpdf->gform, $gfpdf->log, $gfpdf->options, $gfpdf->data, $gfpdf->misc, $gfpdf->templates );

		$this->controller = new Controller_PDF( $this->model, $this->view, $gfpdf->gform, $gfpdf->log, $gfpdf->misc );
		$this->controller->init();
	}

	public function tear_down() {
		parent::tear_down();

		/* Creating a subsite dirties process globals WP_UnitTestCase won't roll back; reset so later tests aren't polluted */
		global $wp_settings_errors, $wp_rewrite;
		$wp_settings_errors = [];
		$wp_rewrite->init();
	}

	/**
	 * Create our testing data
	 *
	 * @since 4.0
	 */
	private function create_form_and_entries() {
		global $gfpdf;

		$form  = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
		$entry = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];

		$gfpdf->data->form_settings[ $form['id'] ] = $form['gfpdf_form_settings'];

		return [
			'form'  => $form,
			'entry' => $entry,
		];
	}

	/**
	 * Check if all the correct actions are applied
	 *
	 * @since 4.0
	 */
	public function test_actions() {
		$this->assertSame( 1, has_action( 'parse_request', [ $this->controller, 'process_legacy_pdf_endpoint' ] ) );
		$this->assertSame( 1, has_action( 'parse_request', [ $this->controller, 'process_pdf_endpoint' ] ) );

		$this->assertSame(
			10,
			has_action(
				'gform_entries_first_column_actions',
				[
					$this->model,
					'view_pdf_entry_list',
				]
			)
		);
		$this->assertSame( 10, has_action( 'gform_after_submission', [ $this->model, 'maybe_save_pdf' ] ) );
		$this->assertSame(
			9999,
			has_action(
				'gform_after_update_entry',
				[
					$this->model,
					'cleanup_pdf_after_submission',
				]
			)
		);
		$this->assertSame( 9999, has_action( 'gform_post_process_async_notifications', [ $this->model, 'cleanup_pdf_after_async_notifications' ] ) );
		$this->assertSame( 10, has_action( 'gfpdf_cleanup_tmp_dir', [ $this->model, 'cleanup_tmp_dir' ] ) );
	}

	/**
	 * Check if all the correct filters are applied
	 *
	 * @since 4.0
	 */
	public function test_filters() {
		global $gfpdf;

		$this->assertSame( 10, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_public_access' ] ) );
		$this->assertSame( 15, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_signed_url_access' ] ) );
		$this->assertSame( 20, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_active' ] ) );
		$this->assertSame( 30, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_conditional' ] ) );
		$this->assertSame( 40, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_owner_restriction' ] ) );
		$this->assertSame( 50, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_logged_out_timeout' ] ) );
		$this->assertSame( 60, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_auth_logged_out_user' ] ) );
		$this->assertSame( 70, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_user_capability' ] ) );

		$this->assertSame( 9999, has_filter( 'gform_notification', [ $this->model, 'notifications' ] ) );
		$this->assertSame( 10, has_filter( 'gform_notes_avatar', [ Notes::class, 'note_avatar' ] ) );

		$this->assertSame(
			10,
			has_filter(
				'mpdf_font_data',
				[
					$this->model,
					'register_custom_font_data_with_mPDF',
				]
			)
		);
		$this->assertSame( 20, has_filter( 'mpdf_font_data', [ $this->model, 'add_unregistered_fonts_to_mPDF' ] ) );

		$this->assertSame( 10, has_filter( 'gfpdf_pdf_html_output', [ $gfpdf->gform, 'process_tags' ] ) );
		$this->assertSame( 10, has_filter( 'gfpdf_pdf_html_output', 'do_shortcode' ) );

		$this->assertSame( 10, has_filter( 'gfpdf_template_args', [ $this->model, 'preprocess_template_arguments' ] ) );
		$this->assertSame(
			5,
			has_filter(
				'gfpdf_pdf_html_output',
				[
					$this->view,
					'autoprocess_core_template_options',
				]
			)
		);

		/* Backwards compatibility */
		$this->assertSame( 1, has_filter( 'gfpdfe_pre_load_template', [ 'PDFRender', 'prepare_ids' ] ) );
		$this->assertSame(
			10,
			has_filter(
				'gform_before_resend_notifications',
				[
					$this->model,
					'resend_notification_pdf_cleanup',
				]
			)
		);
	}

	/**
	 * Ensure we're cleaning up the tmp directory and set intervals
	 *
	 * @since 4.0
	 */
	public function test_scheduled_tmp_cleanup() {
		$this->assertNotFalse( wp_next_scheduled( 'gfpdf_cleanup_tmp_dir' ) );
	}

	/**
	 * Ensure our PDF endpoint listener is working correctly
	 *
	 * @since 4.0
	 */
	public function test_process_pdf_endpoint() {

		/* Force a failure */
		$this->assertNull( $this->controller->process_pdf_endpoint() );

		/* Test our endpoint is firing correctly */
		$GLOBALS['wp']->query_vars['gpdf'] = 1;
		$GLOBALS['wp']->query_vars['pid']  = 1;
		$GLOBALS['wp']->query_vars['lid']  = 500;

		try {
			$this->controller->process_pdf_endpoint();
		} catch ( Exception $e ) {
			$this->assertEquals( 'There was a problem generating your PDF', $e->getMessage() );

			return;
		}

		$this->fail( 'This test did not fail as expected' );
	}

	public function test_process_pdf_endpoint_only_serves_get_and_head() {
		$GLOBALS['wp']->query_vars['gpdf'] = 1;
		$GLOBALS['wp']->query_vars['pid']  = '556690c67856b';
		$GLOBALS['wp']->query_vars['lid']  = 500;

		$original                  = $_SERVER;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$result                    = $this->controller->process_pdf_endpoint();
		$_SERVER                   = $original;
		unset( $GLOBALS['wp']->query_vars['gpdf'], $GLOBALS['wp']->query_vars['pid'], $GLOBALS['wp']->query_vars['lid'] );

		$this->assertNull( $result );
	}

	/**
	 * @dataProvider provider_process_pdf_endpoint_ignores_array_ids
	 */
	public function test_process_pdf_endpoint_ignores_array_ids( $pid, $lid ) {
		$GLOBALS['wp']->query_vars['gpdf'] = 1;
		$GLOBALS['wp']->query_vars['pid']  = $pid;
		$GLOBALS['wp']->query_vars['lid']  = $lid;

		$result = $this->controller->process_pdf_endpoint();
		unset( $GLOBALS['wp']->query_vars['gpdf'], $GLOBALS['wp']->query_vars['pid'], $GLOBALS['wp']->query_vars['lid'] );

		$this->assertNull( $result );
	}

	public function provider_process_pdf_endpoint_ignores_array_ids() {
		return [
			'pid' => [ [ 'x' ], 1 ],
			'lid' => [ '556690c67856b', [ 999 ] ],
		];
	}

	/**
	 * Ensure our legacy PDF endpoint listener is working correctly
	 *
	 * @since 4.0
	 */
	public function test_process_legacy_pdf_endpoint() {
		$this->setExpectedDeprecated( 'GFPDF\Controller\Controller_PDF::process_legacy_pdf_endpoint' );
		$this->setExpectedDeprecated( 'GFPDF\Model\Model_PDF::get_legacy_config' );

		/* Force a failure */
		$this->assertNull( $this->controller->process_legacy_pdf_endpoint() );

		/* Test our endpoint is firing correctly */
		$_GET['gf_pdf']   = 1;
		$_GET['fid']      = -1;
		$_GET['lid']      = -1;
		$_GET['template'] = 'test';

		try {
			$results = $this->controller->process_legacy_pdf_endpoint();
		} catch ( Exception $e ) {
			$this->assertEquals( 'There was a problem generating your PDF', $e->getMessage() );

			return;
		}

		$this->fail( 'This test did not fail as expected' );
	}

	public function test_process_legacy_pdf_endpoint_only_serves_get_and_head() {
		$_GET['gf_pdf']   = 1;
		$_GET['fid']      = -1;
		$_GET['lid']      = -1;
		$_GET['template'] = 'test';

		$original                  = $_SERVER;
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$result                    = $this->controller->process_legacy_pdf_endpoint();
		$_SERVER                   = $original;

		$this->assertNull( $result );
	}

	/**
	 * @testWith ["lid"]
	 *           ["template"]
	 */
	public function test_process_legacy_pdf_endpoint_ignores_array_parameters( $name ) {
		$_GET['gf_pdf']   = 1;
		$_GET['fid']      = 1;
		$_GET['lid']      = 1;
		$_GET['template'] = 'zadani.php';
		$_GET[ $name ]    = [ 'a' ];

		$this->assertNull( $this->controller->process_legacy_pdf_endpoint() );
	}

	public function test_get_legacy_ids_ignores_an_array_parameter() {
		$_GET['lid'] = [ '1,2' ];

		$this->assertSame( [ 5 ], \GPDFAPI::get_misc_class()->get_legacy_ids( 5, [ 'public_access' => 'Yes' ] ) );
	}

	/**
	 * Ensure the correct error message is shown to the user
	 *
	 * @since 4.0
	 */
	public function test_pdf_error() {

		/* pdf_error is private but we do want to verify the different errors are showing to the correct audience without having to go through the public API */
		$method = new ReflectionMethod(
			'\GFPDF\Controller\Controller_PDF',
			'pdf_error'
		);

		if ( version_compare( PHP_VERSION, '8.1', '<' )  ) {
			$method->setAccessible( true );
		}

		/* Ensure our public errors are shown */

		try {
			$error = new WP_Error( 'timeout_expired', 'Expired' );
			$method->invoke( $this->controller, $error );
		} catch ( Exception $e ) {
			/* Do nothing here */
		}

		$this->assertEquals( 'Expired', $e->getMessage() );

		try {
			$error = new WP_Error( 'access_denied', 'Denied' );
			$method->invoke( $this->controller, $error );
		} catch ( Exception $e ) {
			/* Do nothing here */
		}

		$this->assertEquals( 'Denied', $e->getMessage() );

		/* Ensure our private errors aren't shown to unauthorised users */
		try {
			$error = new WP_Error( 'other_problem', 'Other' );
			$method->invoke( $this->controller, $error );
		} catch ( Exception $e ) {
			/* Do nothing here */
		}

		$this->assertEquals( 'There was a problem generating your PDF', $e->getMessage() );

		/* Authorise the current user and check the message is displayed correctly */
		$user_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		$this->assertIsInt( $user_id );
		wp_set_current_user( $user_id );

		try {
			$error = new WP_Error( 'other_problem', 'Other' );
			$method->invoke( $this->controller, $error );
		} catch ( Exception $e ) {
			/* Do nothing here */
		}

		$this->assertEquals( 'Other', $e->getMessage() );

		wp_set_current_user( 0 );

	}

	/**
	 * Test if our public access middleware works as expected
	 *
	 * @since 4.0
	 */
	public function test_middle_public_access() {

		/* Check if error correctly triggered */
		$settings = [
			'id'            => 0,
			'public_access' => 'No',
		];

		$this->model->middle_public_access( '', [ 'id' => 0 ], $settings );

		/* Run our Tests */
		$this->assertSame( 20, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_active' ] ) );
		$this->assertSame( 30, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_conditional' ] ) );
		$this->assertSame( 40, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_owner_restriction' ] ) );
		$this->assertSame( 50, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_logged_out_timeout' ] ) );
		$this->assertSame( 60, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_auth_logged_out_user' ] ) );
		$this->assertSame( 70, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_user_capability' ] ) );

		/* Check if setting passes */
		$settings['public_access'] = 'Yes';
		$this->model->middle_public_access( '', [ 'id' => 0 ], $settings );

		$this->assertSame( 20, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_active' ] ) );
		$this->assertSame( 25, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_entry_active' ] ) );
		$this->assertSame( 30, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_conditional' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_owner_restriction' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_logged_out_timeout' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_auth_logged_out_user' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_user_capability' ] ) );

	}

	/**
	 * Test the URL signing middleware works as expected
	 *
	 * @since 5.1
	 */
	public function test_middle_signed_url_access() {
		/* Setup some test data */
		$results          = $this->create_form_and_entries();
		$entry            = $results['entry'];
		$entry['form_id'] = $results['form']['id'];
		$options          = GPDFAPI::get_options_class();
		$_SERVER['HTTP_HOST'] = str_replace( [ 'http://', 'http://' ], '', home_url() );

		/* Test it does nothing by default */
		$this->model->middle_signed_url_access( '', [ 'id' => 0 ], [ 'id' => '' ] );

		$this->assertSame( 20, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_active' ] ) );
		$this->assertSame( 25, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_entry_active' ] ) );
		$this->assertSame( 30, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_conditional' ] ) );
		$this->assertSame( 40, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_owner_restriction' ] ) );
		$this->assertSame( 50, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_logged_out_timeout' ] ) );
		$this->assertSame( 60, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_auth_logged_out_user' ] ) );
		$this->assertSame( 70, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_user_capability' ] ) );

		/* Generate a signed URL and verify it validates */
		$url = ( new Helper_Url_Signer() )->sign( $this->model->get_pdf_url( '556690c67856b', $entry['id'], true ), '' );
		$options->set_plugin_settings();
		$_GET['expires']        = '';
		$_GET['signature']      = '';
		$_SERVER['REQUEST_URI'] = str_replace( home_url(), '', $url );

		$this->model->middle_signed_url_access( '', [ 'id' => $entry['id'] ], [ 'id' => '556690c67856b' ] );

		$this->assertSame( 20, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_active' ] ) );
		$this->assertSame( 30, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_conditional' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_owner_restriction' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_logged_out_timeout' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_auth_logged_out_user' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_user_capability' ] ) );
	}

	/**
	 * @dataProvider provider_signed_url_permalink_structures
	 */
	public function test_middle_signed_url_access_permalink_structures( $structure, $download ) {
		global $wp_rewrite;

		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];

		GPDFAPI::get_options_class()->set_plugin_settings();
		$wp_rewrite->set_permalink_structure( $structure );
		$url = ( new Helper_Url_Signer() )->sign( $this->model->get_pdf_url( '556690c67856b', $entry['id'], $download ), '' );
		$wp_rewrite->set_permalink_structure( '' );

		$_SERVER['HTTP_HOST']   = wp_parse_url( home_url(), PHP_URL_HOST );
		$_SERVER['REQUEST_URI'] = str_replace( home_url(), '', $url );
		$_GET['expires']        = '';
		$_GET['signature']      = '';

		$this->model->middle_signed_url_access( '', [ 'id' => $entry['id'] + 1 ], [ 'id' => '556690c67856b' ] );
		$this->assertSame( 40, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_owner_restriction' ] ) );

		$this->model->middle_signed_url_access( '', [ 'id' => $entry['id'] ], [ 'id' => '556690c67856b' ] );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_owner_restriction' ] ) );
	}

	public function provider_signed_url_permalink_structures() {
		return [
			'plain'                     => [ '', false ],
			'plain download'            => [ '', true ],
			'pretty'                    => [ '/%postname%/', false ],
			'pretty download'           => [ '/%postname%/', true ],
			'pretty, no trailing slash' => [ '/%postname%', true ],
			'almost pretty'             => [ '/index.php/%postname%/', false ],
		];
	}

	public function test_multisite_signed_url_access() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped(
				'Not running multisite tests'
			);
		}

		switch_to_blog( $this->factory()->blog->create() );
		gf_upgrade()->install();

		/* Setup some test data */
		$_SERVER['HTTP_HOST'] = str_replace( [ 'http://', 'http://' ], '', home_url() );
		$results          = $this->create_form_and_entries();
		$entry            = $results['entry'];
		$entry['form_id'] = $results['form']['id'];

		$form_id          = GFAPI::add_form( $results['form'] );
		$entry            = $results['entry'];
		$entry['form_id'] = $form_id;
		$entry_id         = GFAPI::add_entry( $entry );

		$options = GPDFAPI::get_options_class();
		$options->set_plugin_settings();

		$url = ( new Helper_Url_Signer() )->sign( $this->model->get_pdf_url( '556690c67856b', $entry_id, true ), '' );

		$_GET['expires']   = '';
		$_GET['signature'] = '';

		$protocol = isset( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
		$domain   = $_SERVER['HTTP_HOST'];

		$_SERVER['REQUEST_URI'] = str_replace( $protocol . $domain, '', $url );

		$this->model->middle_signed_url_access( '', [ 'id' => $entry_id ], [ 'id' => '556690c67856b' ] );

		$this->assertSame( 20, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_active' ] ) );
		$this->assertSame( 30, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_conditional' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_owner_restriction' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_logged_out_timeout' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_auth_logged_out_user' ] ) );
		$this->assertFalse( has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_user_capability' ] ) );
	}

	/**
	 * Test if our active PDF middleware works correctly
	 *
	 * @since 4.0
	 */
	public function test_middle_active() {

		/* Check if error correctly triggered */
		$settings = [
			'id' => '',
			'active' => false,
		];
		$settings['active'] = false;
		$this->assertTrue( is_wp_error( $this->model->middle_active( '', [ 'id' => 0 ], $settings ) ) );

		/* Check if setting passes */
		$settings['active'] = true;
		$this->assertTrue( $this->model->middle_active( true, [ 'id' => 0 ], $settings ) );
	}

	/**
	 * @testWith ["trash"]
	 *           ["spam"]
	 */
	public function test_middle_entry_active_limits_inactive_entries_to_pdf_admins( $status ) {
		$settings = [ 'active' => true ];
		$entry    = [ 'id' => 0, 'status' => $status ];

		$this->assertSame( 'inactive_entry', $this->model->middle_entry_active( true, $entry, $settings )->get_error_code() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertTrue( $this->model->middle_entry_active( true, $entry, $settings ) );
	}

	/**
	 * Test if our conditional logic middleware works correctly
	 *
	 * @since 4.0
	 */
	public function test_middle_conditional() {

		/* Setup some test data */
		$results          = $this->create_form_and_entries();
		$entry            = $results['entry'];
		$entry['form_id'] = $results['form']['id'];

		/* Create a passing condition */
		$settings['conditionalLogic'] = [
			'actionType' => 'show',
			'logicType'  => 'all',
			'rules'      => [
				[
					'fieldId'  => '1',
					'operator' => 'is',
					'value'    => 'My Single Line Response',
				],
			],
		];

		$this->assertTrue( $this->model->middle_conditional( true, $entry, $settings ) );

		/* Create a failing condition */
		$settings['conditionalLogic']['rules'][0]['value'] = 'test';

		$this->assertTrue( is_wp_error( $this->model->middle_conditional( true, $entry, $settings ) ) );
	}

	/**
	 * Check if correct GF entry owner is determined
	 *
	 * @since 4.0
	 */
	public function test_is_current_pdf_owner() {
		/* set up a user to test its privilages */
		$user_id = $this->factory->user->create();
		$this->assertIsInt( $user_id );
		wp_set_current_user( $user_id );

		/* Set up a blank entry array */
		$entry = [
			'id' =>         0,
			'created_by' => '',
			'ip'         => '',
		];

		$this->assertFalse( $this->model->is_current_pdf_owner( $entry ) );

		/* assign our user ID */
		$entry['created_by'] = $user_id;

		$this->assertTrue( $this->model->is_current_pdf_owner( $entry ) );
		$this->assertTrue( $this->model->is_current_pdf_owner( $entry, 'logged_in' ) );
		$this->assertFalse( $this->model->is_current_pdf_owner( $entry, 'logged_out' ) );

		/* logout and retest */
		wp_set_current_user( 0 );
		$this->assertFalse( $this->model->is_current_pdf_owner( $entry ) );
		$this->assertFalse( $this->model->is_current_pdf_owner( $entry, 'logged_in' ) );

		/* Set the IPs */
		$entry['ip']            = '197.64.12.40';
		$_SERVER['REMOTE_ADDR'] = $entry['ip'];

		$this->assertTrue( $this->model->is_current_pdf_owner( $entry ) );
		$this->assertTrue( $this->model->is_current_pdf_owner( $entry, 'logged_out' ) );
		$this->assertFalse( $this->model->is_current_pdf_owner( $entry, 'logged_in' ) );

		/* IP matches server */
		$entry['ip']            = '10.0.0.1';
		$_SERVER['SERVER_ADDR'] = $entry['ip'];
		$_SERVER['REMOTE_ADDR'] = '10.0.0.10';

		$this->assertFalse( $this->model->is_current_pdf_owner( $entry ) );

		wp_set_current_user( 0 );
	}

	/**
	 * Check if our logged out restrictions are being applied correctly
	 *
	 * @since 4.0
	 */
	public function test_middle_owner_restriction() {
		$this->assertTrue( $this->model->middle_owner_restriction( true, [ 'id' => 0 ], [ 'id' => '', 'restrict_owner' => 'No' ] ) );
		$this->assertTrue( is_wp_error( $this->model->middle_owner_restriction( new WP_Error( '' ), [ 'id' => 0 ], [  'id' => '', 'restrict_owner' => 'No' ] ) ) );

		/* test if we are redirecting */
		try {
			wp_set_current_user( 0 );
			$this->model->middle_owner_restriction( true, [ 'id' => 0 ], [  'id' => '', 'restrict_owner' => 'Yes' ] );
		} catch ( Exception $e ) {
			$this->assertEquals( 'Redirecting', $e->getMessage() );
		}

		/* Test if logged in users are ignored */
		$user_id = $this->factory->user->create();
		$this->assertIsInt( $user_id );
		wp_set_current_user( $user_id );
		$this->assertTrue( $this->model->middle_owner_restriction( true, [ 'id' => 0 ], [  'id' => '', 'restrict_owner' => 'Yes' ] ) );

		wp_set_current_user( 0 );
	}

	public function test_middle_logged_out_timeout_is_capped_at_a_week() {
		$entry = [
			'id'           => 0,
			'date_created' => gmdate( 'Y-m-d H:i:s', strtotime( '-8 days' ) ),
			'ip'           => '197.64.12.40',
		];

		wp_set_current_user( 0 );
		$_SERVER['REMOTE_ADDR'] = $entry['ip'];
		$timeout                = function () {
			return 525600;
		};
		add_filter( 'gfpdf_get_option_logged_out_timeout', $timeout );

		$results = $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '' ] );
		remove_filter( 'gfpdf_get_option_logged_out_timeout', $timeout );
		unset( $_SERVER['REMOTE_ADDR'] );

		$this->assertInstanceOf( \WP_Error::class, $results );
	}

	/**
	 * Check if our logged out timeout restrictions are being applied correctly
	 *
	 * @since 4.0
	 */
	public function test_middle_logged_out_timeout() {
		global $gfpdf;

		/* Set up our testing data */
		$entry = [
			'id' => 0,
			'date_created' => gmdate( 'Y-m-d H:i:s', strtotime( '-32 minutes' ) ),
			'ip'           => '197.64.12.40',
		];

		$_SERVER['REMOTE_ADDR'] = $entry['ip'];

		/* Test we get a timeout error */
		$results = $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] );
		$this->assertTrue( is_wp_error( $results ) );
		$this->assertEquals( 'timeout_expired', $results->get_error_code() );

		/* A filtered timeout of 0 expires at once */
		add_filter( 'gfpdf_get_option_logged_out_timeout', '__return_zero' );
		$results = $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] );
		remove_filter( 'gfpdf_get_option_logged_out_timeout', '__return_zero' );

		$this->assertInstanceOf( \WP_Error::class, $results );

		/* Test we get a auth redirect */
		$entry['created_by'] = 5;

		try {
			$this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] );
		} catch ( Exception $e ) {
			$this->assertEquals( 'Redirecting', $e->getMessage() );
		}

		/* Update timeout settings and check again */
		$gfpdf->options->update_option( 'logged_out_timeout', '33' );
		$this->assertTrue( $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] ) );

		/* Check if the test should be skipped */
		$_SERVER['REMOTE_ADDR'] = '12.123.123.124';
		$this->assertTrue( $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] ) );
		$this->assertTrue( is_wp_error( $this->model->middle_logged_out_timeout( new WP_Error(), $entry, [ 'id' => '', ] ) ) );

		$user_id = $this->factory->user->create();
		$this->assertIsInt( $user_id );
		wp_set_current_user( $user_id );
		$this->assertTrue( $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] ) );

		wp_set_current_user( 0 );
	}

	/**
	 * Check if our logged out user has access to our PDF
	 *
	 * @since 4.0
	 */
	public function test_middle_auth_logged_out_user() {

		/* Set up our testing data */
		$entry = [
			'id' => 0,
			'ip' => '197.64.12.40',
		];

		/* Check for WP Error */
		$this->assertTrue( is_wp_error( $this->model->middle_auth_logged_out_user( true, $entry, [ 'id' => '', ] ) ) );

		/* Check for redirect */
		$entry['created_by'] = 5;

		try {
			$this->model->middle_auth_logged_out_user( true, $entry, [ 'id' => '', ] );
		} catch ( Exception $e ) {
			$this->assertEquals( 'Redirecting', $e->getMessage() );
		}

		/* Test that the middleware is skipped */
		$_SERVER['REMOTE_ADDR'] = $entry['ip'];
		$this->assertTrue( $this->model->middle_auth_logged_out_user( true, $entry, [ 'id' => '', ] ) );

		unset( $_SERVER['REMOTE_ADDR'] );
		$user_id = $this->factory->user->create();
		$this->assertIsInt( $user_id );
		wp_set_current_user( $user_id );
		$this->assertTrue( $this->model->middle_auth_logged_out_user( true, $entry, [ 'id' => '', ] ) );

		wp_set_current_user( 0 );
	}

	/**
	 * Check if our logged-in user has access to our PDF
	 *
	 * @since 4.0
	 */
	public function test_middle_user_capability() {
		/* Check for WP Error */
		$this->assertTrue( is_wp_error( $this->model->middle_user_capability( new WP_Error(), [ 'id' => 0, ], [ 'id' => '', ] ) ) );

		/* create subscriber and test access */
		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		/* get the results */
		$results = $this->model->middle_user_capability( true, [ 'id' => 0,  'created_by' => 0 ], [ 'id' => '', ] );

		$this->assertTrue( is_wp_error( $results ) );
		$this->assertEquals( 'access_denied', $results->get_error_code() );

		/* make subscriber owner of the entry and test access */
		$this->assertTrue( $this->model->middle_user_capability( true, [ 'id' => 0,  'created_by' => $user_id ], [ 'id' => '', ] ) );

		/* make subscriber owner, but turn on the owner restrict setting and test access */
		$results = $this->model->middle_user_capability( true, [ 'id' => 0,  'created_by' => $user_id ], [ 'id' => '', 'restrict_owner' => 'Yes' ] );

		$this->assertTrue( is_wp_error( $results ) );
		$this->assertEquals( 'access_denied', $results->get_error_code() );

		/* Elevate user to administrator */
		$user = wp_get_current_user();
		$user->remove_role( 'subscriber' );
		$user->add_role( 'administrator' );

		$this->assertTrue( $this->model->middle_user_capability( true, [ 'id' => 0, 'created_by' => 0 ], [ 'id' => '', 'restrict_owner' => 'Yes'  ] ) );

		/* Remove elevated user privileges and set the default capability 'gravityforms_view_entries' */
		$user->remove_role( 'administrator' );
		$user->add_role( 'subscriber' );

		/* Double check they have been removed */
		$results = $this->model->middle_user_capability( true, [ 'id' => 0, 'created_by' => 0 ], [ 'id' => '', ] );

		$this->assertTrue( is_wp_error( $results ) );
		$this->assertEquals( 'access_denied', $results->get_error_code() );

		/* Add default capability and test */
		$user->add_cap( 'gravityforms_view_entries' );
		$user->get_role_caps();
		$user->update_user_level_from_caps();
		$this->assertTrue( $this->model->middle_user_capability( true, [ 'id' => 0, 'created_by' => 0 ], [ 'id' => '', ] ) );

		wp_set_current_user( 0 );
	}

	/**
	 * Check our PDF list is displaying correctly
	 *
	 * @since 4.0
	 */
	public function test_view_pdf_entry_list() {

		$user = $this::factory()->user->create_and_get();
		$user->add_role( 'administrator' );
		wp_set_current_user( $user->ID );

		$results = $this->create_form_and_entries();
		$form_id = $results['form']['id'];
		$entry   = $results['entry'];

		ob_start();
		$this->model->view_pdf_entry_list( $form_id, '', '', $entry );
		$html = ob_get_clean();

		$this->assertNotFalse( strpos( $html, 'View PDFs</a>' ) );

		wp_set_current_user( 0 );
	}

	/**
	 * Check that an array of PDFs gets correctly returned in the right format
	 *
	 * @since 4.0
	 */
	public function test_get_pdf_display_list() {
		global $wp_rewrite;

		/* Setup some test data */
		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];

		$wp_rewrite->set_permalink_structure( '' );
		flush_rewrite_rules();

		$pdfs = $this->model->get_pdf_display_list( $entry );

		$this->assertStringContainsString( 'test-', $pdfs[0]['name'] );
		$this->assertStringContainsString( 'http://example.org/?gpdf=1&pid=556690c67856b&lid=1', $pdfs[0]['view'] );
		$this->assertStringContainsString( 'http://example.org/?gpdf=1&pid=556690c67856b&lid=1&action=download', $pdfs[0]['download'] );

		/* Process fancy permalinks */
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		flush_rewrite_rules();

		$pdfs = $this->model->get_pdf_display_list( $entry );

		$this->assertStringContainsString( 'http://example.org/pdf/556690c67856b/', $pdfs[0]['view'] );
		$this->assertStringContainsString( '/download/', $pdfs[0]['download'] );

		$wp_rewrite->set_permalink_structure( '' );
		flush_rewrite_rules();
	}

	public function test_view_pdf_gravityflow_inbox() {
		global $wp_rewrite;

		$user = $this::factory()->user->create_and_get();
		$user->add_role( 'administrator' );
		wp_set_current_user( $user->ID );

		/* Setup some test data */
		$results = $this->create_form_and_entries();
		$form    = $results['form'];
		$entry   = $results['entry'];

		$wp_rewrite->set_permalink_structure( '' );
		flush_rewrite_rules();

		ob_start();
		$this->model->view_pdf_gravityflow_inbox( $form, $entry, [], [] );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'http://example.org/?gpdf=1&#038;pid=fawf90c678523b&#038;lid=1', $html );
		$this->assertStringContainsString( 'http://example.org/?gpdf=1&#038;pid=fawf90c678523b&#038;lid=1&#038;action=download', $html );

		/* Process fancy permalinks */
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		flush_rewrite_rules();

		ob_start();
		$this->model->view_pdf_gravityflow_inbox( $form, $entry, [], [] );
		$html = ob_get_clean();

		$id = $entry['id'];
		$this->assertStringContainsString( 'http://example.org/pdf/556690c67856b/' . $id . '/', $html );
		$this->assertStringContainsString( 'http://example.org/pdf/556690c67856b/' . $id . '/download/', $html );

		$wp_rewrite->set_permalink_structure( '' );
		flush_rewrite_rules();

		wp_set_current_user( 0 );
	}

	/**
	 * Check that our PDF name gets processed correctly
	 * We'll unit test in more detail do_mergetags and strip_invalid_characters separately so just a quick run through here
	 *
	 * @since 4.0
	 */
	public function test_get_pdf_name() {
		$this->setExpectedDeprecated( 'gfpdfe_pdf_filename' );

		/* Setup some test data */
		$results = $this->create_form_and_entries();
		$form    = $results['form'];
		$entry   = $results['entry'];

		/* Get our active PDFs */
		$pdfs = ( isset( $form['gfpdf_form_settings'] ) ) ? $this->model->get_active_pdfs( $form['gfpdf_form_settings'], $entry ) : [];

		/* Get a PDF configuration */
		$pdf = $pdfs['556690c67856b'];

		/* Check merge tags and being processed */
		$this->assertEquals( 'test-' . $form['id'], $this->model->get_pdf_name( $pdf, $entry ) );

		/* Check invalid characters are stripped */
		$pdf['filename'] = 'my/file"name*willbe:great_{form_id}';
		$this->assertEquals( 'my_file_name_willbe_great_' . $form['id'], $this->model->get_pdf_name( $pdf, $entry ) );

		/* Check our filters work correctly */

		add_filter(
			'gfpdf_pdf_filename',
			function() {
				return 'filter';
			}
		);

		$this->assertEquals( 'filter', $this->model->get_pdf_name( $pdf, $entry ) );

		add_filter(
			'gfpdfe_pdf_filename',
			function() {
				return 'filter';
			}
		);

		$this->assertEquals( 'filter', $this->model->get_pdf_name( $pdf, $entry ) );
	}

	/**
	 * Check that the returned PDF URL is correct
	 *
	 * @param $pid
	 * @param $id
	 * @param $download
	 * @param $print
	 * @param $expected
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_get_pdf_url
	 *
	 */
	public function test_get_pdf_url( $pid, $id, $download, $print, $expected ) {
		global $wp_rewrite;

		/* Process fancy permalinks */
		$old_permalink_structure = get_option( 'permalink_structure' );
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		flush_rewrite_rules();

		$this->assertEquals( $expected, $this->model->get_pdf_url( $pid, $id, $download, $print ) );

		$wp_rewrite->set_permalink_structure( $old_permalink_structure );
		flush_rewrite_rules();
	}

	/**
	 * The data provider for the test_get_pdf_url() function
	 *
	 * @since 4.0
	 */
	public function provider_get_pdf_url() {
		return [
			[ '240arkj92kda', '50', false, false, 'http://example.org/pdf/240arkj92kda/50/' ],
			[ 'kjoai2', '25', false, false, 'http://example.org/pdf/kjoai2/25/' ],
			[ 'AIfawjoi24012', '9992', false, false, 'http://example.org/pdf/AIfawjoi24012/9992/' ],
			[ 'JJiawfafwwaa', '5020', false, false, 'http://example.org/pdf/JJiawfafwwaa/5020/' ],
			[ 'fa2a20koawas', '2', false, false, 'http://example.org/pdf/fa2a20koawas/2/' ],
			[ 'JJiawfafwwaa', '5020', true, false, 'http://example.org/pdf/JJiawfafwwaa/5020/download/' ],
			[ 'fa2a20koawas', '2', false, true, 'http://example.org/pdf/fa2a20koawas/2/?print=1' ],
			[ 'kjoai2', '25', true, true, 'http://example.org/pdf/kjoai2/25/download/?print=1' ],
			[ 'AIfawjoi24012', '9992', true, true, 'http://example.org/pdf/AIfawjoi24012/9992/download/?print=1' ],
		];
	}

	/**
	 * Check that the returned PDF URL is correct
	 *
	 * @param $pid
	 * @param $id
	 * @param $download
	 * @param $print
	 * @param $expected
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_get_pdf_url_no_perma
	 *
	 */
	public function test_get_pdf_url_no_perma( $pid, $id, $download, $print, $expected ) {
		$this->assertEquals( $expected, $this->model->get_pdf_url( $pid, $id, $download, $print ) );
	}

	/**
	 * The data provider for the test_get_pdf_url() function
	 *
	 * @since 4.0
	 */
	public function provider_get_pdf_url_no_perma() {
		return [
			[ '240arkj92kda', '50', false, false, 'http://example.org/?gpdf=1&pid=240arkj92kda&lid=50' ],
			[ 'kjoai2', '25', false, false, 'http://example.org/?gpdf=1&pid=kjoai2&lid=25' ],
			[
				'AIfawjoi24012',
				'9992',
				false,
				false,
				'http://example.org/?gpdf=1&pid=AIfawjoi24012&lid=9992',
			],
			[ 'JJiawfafwwaa', '5020', false, false, 'http://example.org/?gpdf=1&pid=JJiawfafwwaa&lid=5020' ],
			[ 'fa2a20koawas', '2', false, false, 'http://example.org/?gpdf=1&pid=fa2a20koawas&lid=2' ],
			[
				'JJiawfafwwaa',
				'5020',
				true,
				false,
				'http://example.org/?gpdf=1&pid=JJiawfafwwaa&lid=5020&action=download',
			],
			[
				'fa2a20koawas',
				'2',
				false,
				true,
				'http://example.org/?gpdf=1&pid=fa2a20koawas&lid=2&print=1',
			],
			[
				'kjoai2',
				'25',
				true,
				true,
				'http://example.org/?gpdf=1&pid=kjoai2&lid=25&action=download&print=1',
			],
			[
				'AIfawjoi24012',
				'9992',
				true,
				true,
				'http://example.org/?gpdf=1&pid=AIfawjoi24012&lid=9992&action=download&print=1',
			],
		];
	}

	/**
	 * Check if we are determining active PDFs correctly
	 *
	 * @param bool $expected
	 * @param array $pdf
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_get_active_pdfs
	 */
	public function test_get_active_pdfs( $expected, $pdf ) {

		/* Setup some test data */
		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];

		$result = ( $expected ) ? 1 : 0;
		$this->assertSame( $result, count( $this->model->get_active_pdfs( [ $pdf ], $entry ) ) );
	}

	/**
	 * Data provider for test_get_active_pdfs()
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function provider_get_active_pdfs() {
		return [
			[
				true,
				[
					'id'     => 1,
					'active' => true,
				],
			],

			[
				false,
				[
					'id'     => 2,
					'active' => false,
				],
			],

			[
				false,
				[
					'id'               => 3,
					'active'           => true,
					'conditionalLogic' => [
						'actionType' => 'show',
						'logicType'  => 'all',
						'rules'      => [
							[
								'fieldId'  => '1',
								'operator' => 'is',
								'value'    => 'Test',
							],
						],
					],
				],
			],

			[
				true,
				[
					'id'               => 4,
					'active'           => true,
					'conditionalLogic' => [
						'actionType' => 'show',
						'logicType'  => 'all',
						'rules'      => [
							[
								'fieldId'  => '1',
								'operator' => 'is',
								'value'    => 'My Single Line Response',
							],
						],
					],
				],
			],
		];
	}

	/**
	 * Check if the correct PDFs are attached to Gravity Forms notifications
	 *
	 * @since 4.0
	 */
	public function test_notifications() {
		global $gfpdf;

		/* Setup some test data */
		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];
		$form    = $results['form'];
		$form['gfpdf_form_settings'] = [ $form['gfpdf_form_settings']['556690c67856b'] ];

		/* Create PDF file so it isn't recreated */
		$path = $this->get_pdf_helper( $entry, $form['gfpdf_form_settings'][0] )->get_path();
		$file = "test-{$form['id']}.pdf";

		wp_mkdir_p( $path );
		touch( $path . $file );

		$notifications = $this->model->notifications( $form['notifications']['54bca349732b8'], $form, $entry );

		/* Check the results are successful */
		$this->assertSame( $path . $file, $notifications['attachments'][0] );

		/* Clean up */
		unlink( $notifications['attachments'][0] );

		/* Check we don't process an entry not stored in the database */
		$entry['id'] = null;

		$notifications = $this->model->notifications( $form['notifications']['54bca349732b8'], $form, $entry );

		$this->assertArrayNotHasKey( 'attachments', $notifications );
	}

	/**
	 * A PDF in the pre-6.18 `{form}{entry}{pdf}` folder belongs to whichever entry's ids run together the same way
	 *
	 * @since 6.18.0
	 */
	public function test_notifications_do_not_attach_another_entrys_pdf() {
		global $gfpdf;

		$results                     = $this->create_form_and_entries();
		$entry                       = $results['entry'];
		$form                        = $results['form'];
		$form['gfpdf_form_settings'] = [ $form['gfpdf_form_settings']['556690c67856b'] ];
		$file                        = "test-{$form['id']}.pdf";

		$other = $gfpdf->data->template_tmp_location . "{$form['id']}{$entry['id']}556690c67856b/";
		$path  = $this->get_pdf_helper( $entry, $form['gfpdf_form_settings'][0] )->get_path();
		wp_mkdir_p( $other );
		wp_mkdir_p( $path );
		file_put_contents( $other . $file, 'another entry' );
		file_put_contents( $path . $file, 'this entry' );

		$notifications = $this->model->notifications( $form['notifications']['54bca349732b8'], $form, $entry );

		$this->assertSame( [ $path . $file ], $notifications['attachments'] );
		$this->assertSame( 'another entry', file_get_contents( $other . $file ) );

		$gfpdf->misc->rmdir( $other );
		$gfpdf->misc->rmdir( $path );
	}

	/**
	 * A refused PDF request is logged by ID, never with the entry or PDF settings
	 *
	 * @since 6.19.0
	 */
	public function test_process_pdf_logs_ids_on_failure() {
		global $gfpdf;

		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];
		$refuse  = function () {
			return new WP_Error( 'refused', 'Refused' );
		};

		$handler = new TestHandler();
		$gfpdf->log->pushHandler( $handler );
		add_filter( 'gfpdf_pdf_middleware', $refuse );

		$this->model->process_pdf( 'missing', $entry['id'] );
		$this->model->process_pdf( '556690c67856b', $entry['id'] );

		remove_filter( 'gfpdf_pdf_middleware', $refuse );
		$gfpdf->log->popHandler();

		$contexts = array_column( $handler->getRecords(), 'context', 'message' );
		$keys     = [ 'form_id', 'entry_id', 'pdf_id', 'WP_Error_Message', 'WP_Error_Code' ];

		$this->assertSame( $keys, array_keys( $contexts['Invalid PDF Settings.'] ) );
		$this->assertSame( 'missing', $contexts['Invalid PDF Settings.']['pdf_id'] );
		$this->assertSame( $keys, array_keys( $contexts['PDF Authentication Failure.'] ) );
		$this->assertSame( 'refused', $contexts['PDF Authentication Failure.']['WP_Error_Code'] );
	}

	/**
	 * A PDF that fails to generate is noted on the entry, and logged without dumping the generator
	 *
	 * @since 6.17.1
	 */
	public function test_notifications_notes_a_pdf_that_failed_to_attach() {
		global $gfpdf;

		$results                     = $this->create_form_and_entries();
		$entry                       = $results['entry'];
		$form                        = $results['form'];
		$form['gfpdf_form_settings'] = [ $form['gfpdf_form_settings']['556690c67856b'] ];
		$notification                = $form['notifications']['54bca349732b8'];

		$break_template = function ( $settings ) {
			$settings['template'] = 'doesntexist';

			return $settings;
		};

		$handler = new TestHandler();
		$gfpdf->log->pushHandler( $handler );
		add_filter( 'gfpdf_pdf_config', $break_template );

		$notifications = $this->model->notifications( $notification, $form, $entry );

		remove_filter( 'gfpdf_pdf_config', $break_template );
		$gfpdf->log->popHandler();

		$this->assertSame( [], $notifications['attachments'] );

		$this->assertTrue(
			$handler->hasRecordThatPasses(
				function ( $record ) use ( $entry ) {
					return $record['message'] === 'PDF Generation Error' && $record['context']['entry_id'] === $entry['id'] && ! isset( $record['context']['pdf'] );
				},
				Logger::ERROR
			)
		);

		$notes = GFAPI::get_notes(
			[
				'entry_id'  => $entry['id'],
				'note_type' => Notes::NOTE_TYPE,
				'sub_type'  => 'error',
			]
		);

		$this->assertCount( 1, $notes );
		$this->assertSame( $notification['name'] . ' (ID: ' . $notification['id'] . ')', $notes[0]->user_name );
		$this->assertStringContainsString( 'not attached to this notification.', $notes[0]->value );

		$pdf_url = admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=PDF&id=' . $form['id'] . '&pid=556690c67856b' );
		$this->assertStringContainsString( '<a href="' . esc_url( $pdf_url ) . '">My First PDF Template (copy)</a>', $notes[0]->value );
	}

	/**
	 * Check if our PDF exists on disk
	 *
	 * @since 4.0
	 */
	public function test_does_pdf_exist() {
		global $gfpdf;

		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => 1,
			],
			[ 'id' => '556690c67856b' ],
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);
		$pdf->set_path( '/tmp/' );
		$pdf->set_filename( 'unittest' );

		/* Check that PDF exists */
		touch( '/tmp/unittest.pdf' );
		$this->assertTrue( $this->model->does_pdf_exist( $pdf ) );

		/* Check that PDF does not exist */
		unlink( '/tmp/unittest.pdf' );
		$this->assertFalse( $this->model->does_pdf_exist( $pdf ) );
	}

	/**
	 * Form/entry ids that ran together in the pre-6.18 `{form}{entry}{pdf}` folder name
	 */
	public function provider_colliding_ids() {
		return [
			'form 1 / entry 4463 vs form 14 / entry 463' => [ [ 1, 4463 ], [ 14, 463 ] ],
			'form 12 / entry 3 vs form 1 / entry 23'     => [ [ 12, 3 ], [ 1, 23 ] ],
		];
	}

	/**
	 * @dataProvider provider_colliding_ids
	 *
	 * @since 6.18.0
	 */
	public function test_tmp_path_keeps_ids_apart( $a, $b ) {
		$settings = [ 'id' => '556690c67856b' ];
		$path_a   = $this->get_pdf_helper( [ 'form_id' => $a[0], 'id' => $a[1] ], $settings )->get_path();
		$path_b   = $this->get_pdf_helper( [ 'form_id' => $b[0], 'id' => $b[1] ], $settings )->get_path();

		$blog_id = get_current_blog_id();
		$this->assertSame( $this->get_expected_tmp_path( "$blog_id-{$a[0]}-{$a[1]}-556690c67856b" ), $path_a );
		$this->assertSame( $this->get_expected_tmp_path( "$blog_id-{$b[0]}-{$b[1]}-556690c67856b" ), $path_b );
	}

	/**
	 * Sites share the network tmp folder, so the same form/entry/PDF ids on two blogs need different paths
	 *
	 * @since 6.18.0
	 */
	public function test_tmp_path_is_site_aware() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Not running multisite tests' );
		}

		$entry    = [ 'form_id' => 1, 'id' => 1 ];
		$settings = [ 'id' => '556690c67856b' ];
		$blog_a   = get_current_blog_id();
		$blog_b   = $this->factory()->blog->create();
		$path_a   = $this->get_pdf_helper( $entry, $settings )->get_path();

		switch_to_blog( $blog_b );
		$path_b = $this->get_pdf_helper( $entry, $settings )->get_path();
		restore_current_blog();

		$this->assertSame( $this->get_expected_tmp_path( "$blog_a-1-1-556690c67856b" ), $path_a );
		$this->assertSame( $this->get_expected_tmp_path( "$blog_b-1-1-556690c67856b" ), $path_b );
	}

	protected function get_expected_tmp_path( string $folder ): string {
		global $gfpdf;

		return $gfpdf->data->template_tmp_location . $folder . '-' . substr( wp_hash( $folder ), 0, 16 ) . '/';
	}

	/**
	 * Ensure the PDF output setting is correct
	 *
	 * @since 4.0
	 */
	public function test_get_output_type() {
		global $gfpdf;

		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => 1,
			],
			[ 'id' => '556690c67856b' ],
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);

		$pdf->set_output_type( 'display' );
		$this->assertEquals( 'DISPLAY', $pdf->get_output_type() );

		$pdf->set_output_type( 'download' );
		$this->assertEquals( 'DOWNLOAD', $pdf->get_output_type() );

		$pdf->set_output_type( 'save' );
		$this->assertEquals( 'SAVE', $pdf->get_output_type() );
	}

	public function provider_incomplete_format_settings() {
		return [
			'missing format'   => [ [ 'id' => '556690c67856b', 'security' => 'Yes' ] ],
			'missing security' => [ [ 'id' => '556690c67856b', 'format' => 'Standard' ] ],
		];
	}

	/**
	 * @dataProvider provider_incomplete_format_settings
	 */
	public function test_incomplete_format_settings_raise_no_errors( $settings ) {
		global $gfpdf;

		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => 1,
			],
			$settings,
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);

		$mpdf = $this->createMock( Mpdf::class );
		$mpdf->expects( $this->never() )->method( 'SetProtection' );

		$property = new ReflectionProperty( Helper_PDF::class, 'mpdf' );
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			$property->setAccessible( true );
		}
		$property->setValue( $pdf, $mpdf );

		$errors = [];
		set_error_handler( function ( $errno, $errstr ) use ( &$errors ) {
			$errors[] = $errstr;

			return true;
		}, E_DEPRECATED | E_WARNING );

		try {
			foreach ( [ 'set_pdf_format', 'set_pdf_security' ] as $name ) {
				$method = new ReflectionMethod( Helper_PDF::class, $name );
				if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
					$method->setAccessible( true );
				}
				$method->invoke( $pdf );
			}
		} finally {
			restore_error_handler();
		}

		$this->assertSame( [], $errors );
		$this->assertEmpty( $mpdf->PDFA );
		$this->assertEmpty( $mpdf->PDFX );
	}

	/**
	 * Ensure the correct template path is returned
	 *
	 * @since 4.0
	 */
	public function test_get_template_path() {
		global $gfpdf;

		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => 1,
			],
			[ 'id' => '556690c67856b', 'template' => 'zadani' ],
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);

		/* Cleanup any previous tests */
		@unlink( $gfpdf->data->template_location . 'zadani.php' );

		/* Set our current PDF template */
		$pdf->set_template();

		/* Check our basic struction is correct */
		$this->assertEquals( PDF_PLUGIN_DIR . 'src/templates/zadani.php', $pdf->get_template_path() );

		/* Copy the template to our PDF_EXTENDED_TEMPLATES directory and recheck the path */
		copy( PDF_PLUGIN_DIR . 'src/templates/zadani.php', $gfpdf->data->template_location . 'zadani.php' );

		/* Set our current PDF template */
		$pdf->set_template();

		/* Run our new test */
		$this->assertEquals( $gfpdf->data->template_location . 'zadani.php', $pdf->get_template_path() );
		@unlink( $gfpdf->data->template_location . 'zadani.php' );

		/* Check the multisite option */
		if ( is_multisite() ) {
			/* Copy the template to our multisite PDF_EXTENDED_TEMPLATES directory and recheck the path */
			copy( PDF_PLUGIN_DIR . 'src/templates/zadani.php', $gfpdf->data->multisite_template_location . 'zadani.php' );

			/* Set our current PDF template */
			$pdf->set_template();

			/* Run our new test */
			$this->assertEquals( $gfpdf->data->multisite_template_location . 'zadani.php', $pdf->get_template_path() );
			@unlink( $gfpdf->data->multisite_template_location . 'zadani.php' );
		}

		/* Check for errors */
		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => 1,
			],
			[
				'id' => '556690c67856b',
				'template' => 'non-existant',
			],
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);

		try {
			/* Set our current PDF template */
			$pdf->set_template();
		} catch ( Exception $e ) {
			$this->assertEquals( 'Could not find the template: non-existant.php', $e->getMessage() );
		}

		/* Check for incorrect version requirements */
		$template = file_get_contents( PDF_PLUGIN_DIR . 'src/templates/zadani.php' );
		$template = str_replace( 'Required PDF Version: 4.0-alpha', 'Required PDF Version: 10', $template );
		file_put_contents( $gfpdf->data->template_location . 'zadani.php', $template );

		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => 1,
			],
			[ 'id' => '556690c67856b', 'template' => 'zadani' ],
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);

		try {
			$pdf->set_template();
		} catch ( Exception $e ) {
			$this->assertEquals( sprintf( 'The PDF Template %s requires Gravity PDF version %s. Upgrade to the latest version.', '<em>zadani</em>', '<em>10</em>' ), $e->getMessage() );
		}

		@unlink( $gfpdf->data->template_location . 'zadani.php' );
	}

	/**
	 * Check our tmp directory is being cleaned up correctly
	 *
	 * @since 4.0
	 */
	public function test_cleanup_tmp_dir() {
		global $gfpdf;

		$tmp = $gfpdf->data->template_tmp_location;

		wp_mkdir_p( $gfpdf->data->template_location );

		/* Create our files to test */
		$files = [
			'test'      => time(),
			'test1'     => time() - ( 11.5 * 3600 ),
			'test2'     => time() - ( 12.01 * 3600 ),
			'test3'     => time() - ( 12.5 * 3600 ),
			'test4'     => time() - ( 25 * 3600 ),
			'test5'     => time() - ( 15 * 3600 ),
			'test6'     => time() - ( 5 * 3600 ),
			'.htaccess' => time() - ( 48 * 3600 ),
			'mpdf/test' => time() - ( 0.5 * 3600 ),
			'mpdf/test1' => time() - 3601,
			'mpdf/test2' => time() - 3600,
			'mpdf/test3' => time() - ( 25 * 3600 ),

			'mpdf/ttfontdata/dejavusans.mtx.json' => time() - ( 2 * DAY_IN_SECONDS ),
			'mpdf/ttfontdata/dejavusans.cw.dat'   => time() - WEEK_IN_SECONDS - 60,
			'1234556690c67856b/document.pdf'      => time() - ( 13 * 3600 ),
		];

		$directories = [ 'mpdf/ttfontdata', 'mpdf', '1234556690c67856b', 'f00d1234556690c67' ];

		foreach ( $directories as $directory ) {
			wp_mkdir_p( $tmp . $directory );
		}

		foreach ( $files as $file => $modified ) {
			touch( $tmp . $file, $modified );
		}

		/* Age the directories last, as creating their files refreshed them */
		foreach ( $directories as $directory ) {
			touch( $tmp . $directory, time() - ( 25 * 3600 ) );
		}

		/* Run our cleanup function and test the out put */
		$this->model->cleanup_tmp_dir();

		$this->assertFileExists( $tmp . 'test' );
		$this->assertFileExists( $tmp . 'test1' );
		$this->assertFileDoesNotExist( $tmp . 'test2' );
		$this->assertFileDoesNotExist( $tmp . 'test3' );
		$this->assertFileDoesNotExist( $tmp . 'test4' );
		$this->assertFileDoesNotExist( $tmp . 'test5' );
		$this->assertFileExists( $tmp . 'test6' );
		$this->assertFileExists( $tmp . '.htaccess' );
		$this->assertFileExists( $tmp . 'mpdf/test' );
		$this->assertFileDoesNotExist( $tmp . 'mpdf/test1' );
		$this->assertFileExists( $tmp . 'mpdf/test2' );
		$this->assertFileDoesNotExist( $tmp . 'mpdf/test3' );

		/* mPDF's cache folders stay while their files expire, and font metrics are kept for a week */
		$this->assertDirectoryExists( $tmp . 'mpdf/ttfontdata' );
		$this->assertFileExists( $tmp . 'mpdf/ttfontdata/dejavusans.mtx.json' );
		$this->assertFileDoesNotExist( $tmp . 'mpdf/ttfontdata/dejavusans.cw.dat' );

		$this->assertFileDoesNotExist( $tmp . '1234556690c67856b/document.pdf' );

		/* mPDF's tempDir is the tmp folder itself, but only its cache folder is treated as mPDF's */
		$this->assertDirectoryDoesNotExist( $tmp . 'f00d1234556690c67' );

		/* Cleanup our files */
		foreach ( $files as $file => $modified ) {
			@unlink( $tmp . $file );
		}

		foreach ( $directories as $directory ) {
			@rmdir( $tmp . $directory );
		}
	}

	/**
	 * The cleanup puts back mPDF's cache folders, so no render has to race another to create them
	 *
	 * @since 6.18.0
	 */
	public function test_cleanup_tmp_dir_recreates_the_mpdf_cache_folders() {
		global $gfpdf;

		$cache = $gfpdf->data->mpdf_tmp_location . '/mpdf';

		wp_mkdir_p( $cache );
		$gfpdf->misc->rmdir( $cache );
		$this->assertDirectoryDoesNotExist( $cache );

		$this->model->cleanup_tmp_dir();

		$this->assertDirectoryExists( $cache . '/ttfontdata' );
	}

	/**
	 * A gfpdf_mpdf_tmp_location filter can point at a shared folder, and only mPDF's cache in it is cleaned up
	 *
	 * @since 6.18.0
	 */
	public function test_cleanup_tmp_dir_leaves_the_rest_of_a_filtered_mpdf_folder_outside_tmp() {
		global $gfpdf;

		$installer = GPDFAPI::get_mvc_class( 'Model_Install' );
		$folder    = get_temp_dir() . 'gfpdf-shared-' . wp_generate_password( 8, false );
		$filter    = function () use ( $folder ) {
			return $folder;
		};

		add_filter( 'gfpdf_mpdf_tmp_location', $filter );
		$installer->setup_template_location();

		try {
			wp_mkdir_p( $folder . '/other-app' );
			touch( $folder . '/other-app/file.txt', time() - DAY_IN_SECONDS );
			touch( $folder . '/other-app', time() - DAY_IN_SECONDS );

			$this->model->cleanup_tmp_dir();

			$this->assertFileExists( $folder . '/other-app/file.txt' );
		} finally {
			$gfpdf->misc->rmdir( $gfpdf->misc->get_mpdf_cache_location() );
			@unlink( $folder . '/other-app/file.txt' ); //phpcs:ignore
			@rmdir( $folder . '/other-app' ); //phpcs:ignore
			@rmdir( $folder ); //phpcs:ignore
			remove_filter( 'gfpdf_mpdf_tmp_location', $filter );
			$installer->setup_template_location();
		}
	}

	/**
	 * A gfpdf_mpdf_tmp_location filter can point inside tmp/, and the folder holding mPDF's cache isn't deleted
	 *
	 * @since 6.18.0
	 */
	public function test_cleanup_tmp_dir_keeps_a_filtered_mpdf_folder_inside_tmp() {
		global $gfpdf;

		$installer = GPDFAPI::get_mvc_class( 'Model_Install' );
		$filter    = function ( $path ) {
			return trailingslashit( $path ) . 'mpdf';
		};

		add_filter( 'gfpdf_mpdf_tmp_location', $filter );
		$installer->setup_template_location();

		$cache = $gfpdf->misc->get_mpdf_cache_location() . '/ttfontdata/';

		try {
			wp_mkdir_p( $cache );
			touch( $cache . 'font.mtx.json' );
			touch( $gfpdf->data->mpdf_tmp_location, time() - DAY_IN_SECONDS );

			$this->model->cleanup_tmp_dir();

			$this->assertFileExists( $cache . 'font.mtx.json' );
		} finally {
			$gfpdf->misc->rmdir( $gfpdf->data->mpdf_tmp_location );
			remove_filter( 'gfpdf_mpdf_tmp_location', $filter );
			$installer->setup_template_location();
		}
	}

	/**
	 * Check that our PDF is cleaned up after the Gravity Forms entry save process
	 *
	 * @since 4.0
	 */
	public function test_cleanup_pdf() {
		global $gfpdf;

		/* Setup some test data */
		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];
		$form    = $results['form'];
		$file    = $this->get_pdf_helper( $entry, $form['gfpdf_form_settings']['556690c67856b'] )->get_path() . "test-{$form['id']}.pdf";

		wp_mkdir_p( dirname( $file ) );
		touch( $file );

		$this->assertFileExists( $file );

		$this->model->cleanup_pdf( $entry, $form );

		$this->assertFileDoesNotExist( $file );
	}

	/** Create a placeholder PDF in each active PDF's tmp folder */
	private function create_tmp_pdfs( $entry, $form ) {
		global $gfpdf;

		$files = [];
		foreach ( $this->model->get_active_pdfs( $form['gfpdf_form_settings'], $entry ) as $pdf ) {
			$file = ( new Helper_PDF( $entry, $pdf, $gfpdf->gform, $gfpdf->data, $gfpdf->misc, $gfpdf->templates, $gfpdf->log ) )->get_path() . 'test.pdf';

			wp_mkdir_p( dirname( $file ) );
			touch( $file );

			$files[] = $file;
		}

		$this->assertNotEmpty( $files );

		return $files;
	}

	/**
	 * @since 6.18.0
	 */
	public function test_cleanup_pdf_after_async_notifications() {
		$results = $this->create_form_and_entries();
		$files   = $this->create_tmp_pdfs( $results['entry'], $results['form'] );

		do_action( 'gform_post_process_async_notifications', 'form_submission', [ 'abc' ], $results['form'], $results['entry'], [] );

		foreach ( $files as $file ) {
			$this->assertDirectoryDoesNotExist( dirname( $file ) );
		}
	}

	/**
	 * @since 6.18.0
	 */
	public function test_cleanup_pdf_after_async_notifications_skipped_for_background_processing() {
		global $gfpdf;

		$results = $this->create_form_and_entries();
		$files   = $this->create_tmp_pdfs( $results['entry'], $results['form'] );

		$gfpdf->options->update_option( 'background_processing', 'Yes' );
		try {
			$this->model->cleanup_pdf_after_async_notifications( 'form_submission', [ 'abc' ], $results['form'], $results['entry'] );
		} finally {
			$gfpdf->options->update_option( 'background_processing', 'No' );
		}

		foreach ( $files as $file ) {
			$this->assertFileExists( $file );
		}

		$this->model->cleanup_pdf( $results['entry'], $results['form'] );
	}

	/**
	 * Test our custom fonts are registering correctly
	 *
	 * @since 4.0
	 */
	public function test_register_custom_font_data_with_mPDF() {
		global $gfpdf;

		/* Check our data is being returned correctly */
		$this->assertSame( 2, count( $this->model->register_custom_font_data_with_mPDF( [ '1', '2' ] ) ) );

		/* Add font data to test */
		$fonts = [
			[
				'id'          => 'arialc',
				'font_name'   => 'Arial',
				'regular'     => 'arial',
				'bold'        => 'arialB',
				'italics'     => 'arialI',
				'bolditalics' => 'arialBI',
			],

			[
				'id'          => 'courierc',
				'font_name'   => 'Courier',
				'regular'     => 'courier',
				'bold'        => '',
				'italics'     => '',
				'bolditalics' => '',
			],
		];

		$gfpdf->options->update_option( 'custom_fonts', $fonts );

		/* Check the results are accurate */
		$results = $this->model->register_custom_font_data_with_mPDF( [ '1', '2' ] );
		$this->assertCount( 4, $results );

		$this->assertEquals( 'arial', $results['arialc']['R'] );
		$this->assertEquals( 'arialB', $results['arialc']['B'] );
		$this->assertEquals( 'arialI', $results['arialc']['I'] );
		$this->assertEquals( 'arialBI', $results['arialc']['BI'] );
	}

	/**
	 * Check that any unregistered fonts will be autoloaded into mPDF
	 *
	 * @since 4.0
	 */
	public function test_add_unregistered_fonts_to_mPDF() {
		global $gfpdf;

		touch( $gfpdf->data->template_font_location . 'calibri.ttf' );
		touch( $gfpdf->data->template_font_location . 'aladin.otf' );

		$fonts = $this->model->add_unregistered_fonts_to_mPDF( [] );

		$this->assertArrayHasKey( 'calibri', $fonts );
		$this->assertArrayNotHasKey( 'aladin', $fonts );
	}

	/**
	 * Test that our field exists
	 *
	 * @since 4.0
	 */
	public function test_check_field_exists() {

		/* Setup some test data */
		$results = $this->create_form_and_entries();
		$form    = $results['form'];

		$this->assertTrue( $this->model->check_field_exists( 'text', $form ) );
		$this->assertFalse( $this->model->check_field_exists( 'house', $form ) );
	}

	/**
	 * Check we are replacing the array key correctly
	 *
	 * @since 4.0
	 */
	public function test_replace_key() {

		$array = [
			'item' => 'value',
		];

		/* Check the array remains untouched when the key and replacement key are the same */
		$results = $this->model->replace_key( $array, 'item', 'item' );

		$this->assertSame( 1, count( $results ) );
		$this->assertEquals( 'value', $results['item'] );

		/* Replace the array key and verify the results */
		$results = $this->model->replace_key( $array, 'item', 'donkey' );

		$this->assertSame( 1, count( $results ) );
		$this->assertEquals( 'value', $results['donkey'] );

	}

	/**
	 * Check the correct field class is being called
	 *
	 * @since 4.0
	 */
	public function test_get_field_class() {
		global $gfpdf;

		/* Setup some test data */
		$results   = $this->create_form_and_entries();
		$form      = $results['form'];
		$entry     = $results['entry'];
		$products  = new Field_Products( new GF_Field(), $entry, $gfpdf->gform, $gfpdf->misc );
		$namespace = 'GFPDF\Helper\Fields\\';

		$expected = [
			1  => $namespace . 'Field_Text',
			2  => $namespace . 'Field_Textarea',
			3  => $namespace . 'Field_Select',
			4  => $namespace . 'Field_Multiselect',
			5  => $namespace . 'Field_Number',
			6  => $namespace . 'Field_Checkbox',
			7  => $namespace . 'Field_Radio',
			8  => $namespace . 'Field_Hidden',
			9  => $namespace . 'Field_Html',
			10 => $namespace . 'Field_Section',
			11 => $namespace . 'Field_Name',
			12 => $namespace . 'Field_Date',
			13 => $namespace . 'Field_Time',
			14 => $namespace . 'Field_Phone',
			15 => $namespace . 'Field_Address',
			16 => $namespace . 'Field_Website',
			17 => $namespace . 'Field_Email',
			18 => $namespace . 'Field_Fileupload',
			19 => $namespace . 'Field_Fileupload',
			20 => $namespace . 'Field_List',
			21 => $namespace . 'Field_List',
			22 => $namespace . 'Field_Poll',
			23 => $namespace . 'Field_Poll',
			24 => $namespace . 'Field_Quiz',
			43 => $namespace . 'Field_Quiz',
			25 => $namespace . 'Field_Signature',
			26 => $namespace . 'Field_Survey',
			27 => $namespace . 'Field_Survey',
			44 => $namespace . 'Field_Survey',
			45 => $namespace . 'Field_Survey',
			46 => $namespace . 'Field_Survey',
			47 => $namespace . 'Field_Survey',
			48 => $namespace . 'Field_Survey',
			49 => $namespace . 'Field_Survey',
			50 => $namespace . 'Field_Survey',
			28 => $namespace . 'Field_Post_Title',
			29 => $namespace . 'Field_Post_Excerpt',
			30 => $namespace . 'Field_Post_Tags',
			31 => $namespace . 'Field_Post_Category',
			32 => $namespace . 'Field_Post_Image',
			33 => $namespace . 'Field_Post_Custom_Field',
			34 => $namespace . 'Field_Product',
			35 => $namespace . 'Field_Product',
			51 => $namespace . 'Field_Product',
			52 => $namespace . 'Field_Product',
			53 => $namespace . 'Field_Product',
			54 => $namespace . 'Field_Product',
			36 => $namespace . 'Field_Quantity',
			37 => $namespace . 'Field_Option',
			38 => $namespace . 'Field_Option',
			39 => $namespace . 'Field_Shipping',
			40 => $namespace . 'Field_Total',
			41 => $namespace . 'Field_Poll',
			42 => $namespace . 'Field_Quiz',
			78 => $namespace . 'Field_Post_Custom_Field',
			81 => $namespace . 'Field_Post_Custom_Field',
		];

		foreach ( $form['fields'] as $field ) {
			$this->assertEquals( $expected[ $field->id ], get_class( $this->model->get_field_class( $field, $form, $entry, $products ) ) );
		}

		/* Check config setting/getter */
		$class = $this->model->get_field_class( $field, $form, $entry, $products, [ 'settings' => true ] );
		$this->assertArrayHasKey( 'settings', $class->get_pdf_config() );

		/* Check our fallback class */
		$this->assertEquals( $namespace . 'Field_Default', get_class( $this->model->get_field_class( new GF_Field(), $form, $entry, $products ) ) );

		/* Check config setting/getter */
		$class = $this->model->get_field_class( new GF_Field(), $form, $entry, $products, [ 'settings' => true ] );
		$this->assertArrayHasKey( 'settings', $class->get_pdf_config() );
	}

	/**
	 * Check our legacy configuration is being loaded correctly
	 *
	 * @since 4.0
	 */
	public function test_get_legacy_config() {
		$this->setExpectedDeprecated( 'GFPDF\Model\Model_PDF::get_legacy_config' );

		/* Setup some test data */
		$results = $this->create_form_and_entries();
		$form    = $results['form'];

		/* Test our aid legacy PDF selector is working */
		$config = [
			'fid'      => $form['id'],
			'aid'      => 3,
			'template' => 'Gravity Forms Style',
		];

		$pid = $this->model->get_legacy_config( $config );
		$this->assertEquals( 'fawf90c678523b', $pid );

		/* Test our fallback works */
		unset( $config['aid'] );

		$pid = $this->model->get_legacy_config( $config );
		$this->assertEquals( '555ad84787d7e', $pid );
	}

	/**
	 * Test that we can successfully get the template filename
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_get_template_filename
	 */
	public function test_get_template_filename( $expected, $template ) {
		$this->assertEquals( $expected, $this->view->get_template_filename( $template ) );
	}

	/**
	 * Our data provider for getting View_PDF::get_template_filename()
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function provider_get_template_filename() {
		return [
			[ 'my-pdf-document.php', 'my-pdf-document' ],
			[ 'hello-world.ph.php', 'hello-world.ph' ],
			[ 'gravitypdf.php', 'gravitypdf.php' ],
			[ 'assimilate.p.php', 'assimilate.p' ],
			[ 'groundhog..php', 'groundhog.' ],
		];
	}

	public function test_core_template_styles_ignore_invalid_values() {
		$html = $this->view->load_core_template_styles(
			[
				'font'             => 'dejavusans;} body{background:url(x)',
				'font_colour'      => 'red;background:url(x)',
				'font_size'        => '10;background:url(x)',
				'background_color' => '#000;background:url(x)',
			],
			[ 'id' => 0 ]
		);

		$this->assertStringNotContainsString( 'url(x)', $html );
		$this->assertStringContainsString( 'color: #333;', $html );
		$this->assertStringContainsString( 'font-size: 10pt;', $html );
		$this->assertStringContainsString( 'font-family: dejavusansbodybackgroundurlx, sans-serif;', $html );
		$this->assertStringContainsString( 'background-color: #FFF;', $html );
	}

	/**
	 * Check that we're correctly process a valid HTML structure
	 *
	 * @since 4.0
	 */
	public function test_process_html_structure() {

		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];

		$html = $this->view->process_html_structure( $entry, $this->model, [ 'meta' => [ 'echo' => false ] ] );

		$this->assertNotFalse( strpos( $html, '<td class="grandtotal_amount totals">' ) );
	}

	/**
	 * Check our main html structure generator works correctly
	 *
	 * @since 4.0
	 */
	public function test_generate_html_structure() {
		$results = $this->create_form_and_entries();
		$entry   = $results['entry'];

		ob_start();
		$this->view->generate_html_structure( $entry, $this->model, [] );
		$html = ob_get_clean();

		$this->assertNotFalse( strpos( $html, '<td class="grandtotal_amount totals">' ) );
	}

	/**
	 * @dataProvider provider_kses_parsers
	 */
	public function test_html_structure_keeps_user_tags_encoded( $legacy ) {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false' );

		$factory = new \GF_UnitTest_Factory();
		$form_id = $factory->form->create(
			[],
			[
				'title'         => 'Encoding',
				'markupVersion' => 2,
				'fields'        => [
					new \GF_Field_Text( [ 'id' => 1, 'label' => 'Text' ] ),
					new \GF_Field_Textarea( [ 'id' => 2, 'label' => 'Rich Text', 'useRichTextEditor' => true ] ),
					new \GF_Field_HTML( [ 'id' => 3, 'label' => 'Html', 'content' => 'Form ID: {form_id}' ] ),
				],
			]
		);

		$entry_id = $factory->entry->create(
			[
				'form_id' => $form_id,
				'1'       => '[gravitypdf id="1"] {all_fields} {Text:1}',
				'2'       => '<a href="[gravitypdf id=1]" title="{all_fields}">[gravitypdf id="1"]</a> I <3 {admin_email} >_<',
			]
		);

		$entry = \GFAPI::get_entry( $entry_id );
		$html  = $this->view->process_html_structure( $entry, $this->model, [ 'meta' => [ 'echo' => false, 'html_field' => true ] ] );

		/* As the gfpdf_pdf_html_output filter does: the form editor's tags are processed, the submitter's aren't */
		$html = do_shortcode( \GPDFAPI::get_form_class()->process_tags( $html, \GFAPI::get_form( $form_id ), $entry ) );

		$this->assertStringContainsString( "Form ID: $form_id", $html );
		$this->assertStringContainsString( "[\u{FEFF}gravitypdf", $html );
		$this->assertStringContainsString( "{\u{FEFF}all_fields}", $html );
		$this->assertStringContainsString( "{\u{FEFF}Text:\u{FEFF}1}", $html );
		$this->assertStringContainsString( '%5Bgravitypdf%20id=1%5D', $html );
		$this->assertStringNotContainsString( get_option( 'admin_email' ), $html );
		$this->assertDoesNotMatchRegularExpression( '/[\[{](?!\x{FEFF})/u', $html );
	}

	public function provider_kses_parsers() {
		return [ [ true ], [ false ] ];
	}

	public function test_form_data_keeps_user_tags_encoded() {
		$default = '[gravitypdf id="1"] {entry_id}';
		$factory = new \GF_UnitTest_Factory();
		$form_id = $factory->form->create(
			[],
			[
				'title'  => 'Form Data Encoding',
				'fields' => [
					new \GF_Field_Text( [ 'id' => 1, 'label' => 'Text' ] ),
					new \GF_Field_Text( [ 'id' => 2, 'label' => 'Admin', 'visibility' => 'administrative', 'defaultValue' => $default ] ),
					new \GF_Field_List( [ 'id' => 3, 'label' => 'List' ] ),
				],
			]
		);

		$entry_id = $factory->entry->create(
			[
				'form_id'    => $form_id,
				'1'          => '[gravitypdf id="1"] {all_fields}',
				'2'          => $default,
				'3'          => serialize( [ '[row]' ] ),
				'user_agent' => '[gravitypdf id="1"]',
				'source_url' => 'https://example.org/?a={ip}',
			]
		);

		$data = $this->model->get_form_data( \GFAPI::get_entry( $entry_id ) );

		$this->assertSame( "[\u{FEFF}gravitypdf id=&quot;1&quot;] {\u{FEFF}all_fields}", $data['field'][1] );
		$this->assertSame( "[\u{FEFF}gravitypdf id=\"1\"]", $data['misc']['user_agent'] );
		$this->assertSame( "https:\u{FEFF}//example.org/?a={\u{FEFF}ip}", $data['misc']['source_url'] );
		$this->assertSame( [ "[\u{FEFF}row]" ], $data['list'][3] ?? null );

		/* An administrative field's default tags are trusted, as in html() */
		$this->assertSame( $default, $data['field'][2] );
	}

	/**
	 * @since 4.2
	 */
	public function test_field_middle_exclude() {
		$field           = new GF_Field();
		$field->cssClass = 'exclude';
		$config          = [ 'meta' => [ 'exclude' => false ] ];

		$results = $this->model->field_middle_exclude( false, $field, [], [], $config );
		$this->assertFalse( $results );

		$results = $this->model->field_middle_exclude( false, $field, [], [], [] );
		$this->assertTrue( $results );
	}

	/**
	 * @since 4.2
	 */
	public function test_field_middle_conditional_fields() {
		$field     = new GF_Field();
		$field->id = 2;
		$config    = [ 'meta' => [ 'conditional' => false ] ];

		$results = $this->model->field_middle_conditional_fields( false, $field, [], [], $config );
		$this->assertFalse( $results );

		GFCache::set( 'GFFormsModel::is_field_hidden_1_2', true );
		$results = $this->model->field_middle_conditional_fields( false, $field, [], [ 'id' => 1 ], [] );
		$this->assertTrue( $results );
	}

	/**
	 * @since 4.2
	 */
	public function test_field_middle_product_fields() {
		$field       = new GF_Field();
		$field->id   = 2;
		$field->type = 'product';
		$config      = [ 'meta' => [ 'individual_products' => true ] ];

		$results = $this->model->field_middle_product_fields( false, $field, [], [], $config );
		$this->assertFalse( $results );

		$results = $this->model->field_middle_product_fields( false, $field, [], [ 'id' => 1 ], [] );
		$this->assertTrue( $results );
	}

	/**
	 * @since 4.2
	 */
	public function test_field_middle_html_fields() {
		$field       = new GF_Field();
		$field->id   = 2;
		$field->type = 'html';
		$config      = [ 'meta' => [ 'html_field' => true ] ];

		$results = $this->model->field_middle_html_fields( false, $field, [], [], $config );
		$this->assertFalse( $results );

		$results = $this->model->field_middle_html_fields( false, $field, [], [ 'id' => 1 ], [] );
		$this->assertTrue( $results );
	}

	/**
	 * @since 4.2
	 */
	public function test_field_middle_blacklist() {
		$field       = new GF_Field();
		$field->type = 'html';

		$results = $this->model->field_middle_blacklist( false, $field, [], [], [], null, [] );
		$this->assertFalse( $results );

		$results = $this->model->field_middle_blacklist( false, $field, [], [], [], null, [ 'html' ] );
		$this->assertTrue( $results );
	}

	/**
	 * Test a single field and check if the results are valid
	 *
	 * @since 4.0
	 */
	public function test_process_field() {

		global $gfpdf;

		$results  = $this->create_form_and_entries();
		$form     = $results['form'];
		$entry    = $results['entry'];
		$field    = $form['fields'][0];
		$products = new Field_Products( new GF_Field(), $entry, $gfpdf->gform, $gfpdf->misc );

		/* Check for standard output */
		GFCache::flush();
		ob_start();
		$this->view->process_field( $field, $entry, $form, [], $products, new Helper_Field_Container(), $this->model );
		$html = ob_get_clean();

		$this->assertNotFalse( strpos( $html, '<div class="value">My Single Line Response</div>' ) );

		/* Check for empty output */
		GFCache::flush();
		$entry[1] = '';

		ob_start();
		$this->view->process_field( $field, $entry, $form, [], $products, new Helper_Field_Container(), $this->model );
		$html = ob_get_clean();

		$this->assertTrue( empty( $html ) );

		/* Enable showing empty fields */
		$config['meta']['empty'] = true;

		ob_start();
		$this->view->process_field( $field, $entry, $form, $config, $products, new Helper_Field_Container(), $this->model );
		$html = ob_get_clean();

		$this->assertNotFalse( strpos( $html, "<div class=\"value\">\u{00A0}</div>" ) );
	}

	/**
	 * Test if the form title should be displayed
	 *
	 * @since 4.0
	 */
	public function test_show_form_title() {

		$form['title'] = 'Form Title';

		/* Ensure a false reading */
		ob_start();
		$this->view->show_form_title( false, $form );
		$html = ob_get_clean();

		$this->assertFalse( strpos( $html, '<h3 id="form_title">' ) );

		/* Ensure a positive reading */
		ob_start();
		$this->view->show_form_title( true, $form );
		$html = ob_get_clean();

		$this->assertNotFalse( strpos( $html, '<h3 id="form_title">' ) );
	}

	/**
	 * Test if we should be displaying the page name
	 *
	 * @since 4.0
	 */
	public function test_legacy_display_page_name() {
		$this->setExpectedDeprecated( 'GFPDF\View\View_PDF::display_page_name' );

		$form = [
			'pagination' => [
				'pages' => [
					0 => 'My Test Page',
					1 => '',
					2 => 'Other Test Page',
				],
			],
			'fields'     => [
				new \GF_Field_Page( [ 'pageNumber' => 1, 'cssClass' => 'my-test-class' ] ),
				new \GF_Field_Page( [ 'pageNumber' => 2 ] ),
				new \GF_Field_Page( [ 'pageNumber' => 3, 'label' => 'Other Test Page' ] ),
			],
		];

		ob_start();
		$this->view->display_page_name( 0, $form, new Helper_Field_Container() );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<h3 class="gfpdf-page gfpdf-field my-test-class', $html );
		$this->assertStringContainsString( 'My Test Page', $html );

		ob_start();
		$this->view->display_page_name( 1, $form, new Helper_Field_Container() );
		$html = ob_get_clean();

		$this->assertStringNotContainsString( '<h3 class="gfpdf-page', $html );
		$this->assertStringNotContainsString( 'My Test Page', $html );

		/* test new signature */
		ob_start();
		$this->view->display_page_name( 2, $form, new Helper_Field_Container(), $form['fields'][2] );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<h3 class="gfpdf-page', $html );
		$this->assertStringContainsString( 'Other Test Page', $html );
	}

	public function test_page_break_field() {
		global $gfpdf;

		$form = [
			'id' => 1,
			'fields'     => [
				new \GF_Field_Page( [ 'pageNumber' => 1, 'cssClass' => 'my-test-class', 'content' => 'First Page' ] ),
				new \GF_Field_Page( [ 'pageNumber' => 2, 'content' => 'Second Page' ] ),
				new \GF_Field_Page( [ 'pageNumber' => 3, 'content' => 'Third Page' ] ),
			],
		];

		$config = [
			'meta' => [
				'empty' => true,
			]
		];

		$products = new Field_Products( new GF_Field(), [ 'form_id' => 1 ], $gfpdf->gform, $gfpdf->misc );

		ob_start();
		$this->view->process_field( $form['fields'][0], [ 'form_id' => 1 ], $form, $config, $products, new Helper_Field_Container(), $this->model );

		$html = ob_get_clean();

		$this->assertStringContainsString('First Page', $html );
		$this->assertStringContainsString( 'id="page-no-1"', $html );
		$this->assertStringContainsString('class="gfpdf-field gfpdf-page my-test-class"', $html );
		$this->assertStringContainsString('<div class="row-separator odd">', $html );

		ob_start();
		$this->view->process_field( $form['fields'][1], [ 'form_id' => 1 ], $form, $config, $products, new Helper_Field_Container(), $this->model );

		$html = ob_get_clean();

		$this->assertStringContainsString('Second Page', $html );

		/* Ensure it disables */
		$config['meta']['empty'] = false;

		ob_start();
		$this->view->process_field( $form['fields'][1], [ 'form_id' => 1 ], $form, $config, $products, new Helper_Field_Container(), $this->model );

		$html = ob_get_clean();

		$this->assertSame( '', $html );
	}

	/**
	 * Check that our backwards compatibility filters work as expected
	 *
	 * @since 4.0
	 */
	public function test_apply_backwards_compatibility_filters() {
		foreach ( [ 'gfpdfe_pdf_name', 'gfpdfe_template', 'gfpdf_orientation', 'gfpdf_security', 'gfpdf_privilages', 'gfpdf_password', 'gfpdf_master_password', 'gfpdf_rtl' ] as $hook ) {
			$this->setExpectedDeprecated( $hook );
		}

		$entry            = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$entry['form_id'] = $GLOBALS['GFPDF_Test']->form['all-form-fields']['id'];

		$settings = [
			'filename'        => 'My PDF Document',
			'template'        => 'zadani',
			'orientation'     => 'portrait',
			'security'        => 'Yes',
			'privileges'      => [ 'print' ],
			'password'        => 'fjai2i0ra0if',
			'master_password' => 'A@490fkfkff',
			'rtl'             => 'No',
		];

		/* Test everything passes back the same */
		$results = $this->model->apply_backwards_compatibility_filters( $settings, $entry );

		foreach ( $results as $key => $value ) {
			$this->assertArrayHasKey( $key, $settings );
			$this->assertEquals( $value, $settings[ $key ] );
		}

		/* Add filters to manipulate the data */
		add_filter(
			'gfpdfe_pdf_name',
			function( $item ) {
				return 'big-document.pdf';
			}
		);

		add_filter(
			'gfpdfe_template',
			function( $item ) {
				return 'default-template.php';
			}
		);

		add_filter(
			'gfpdf_orientation',
			function( $item ) {
				return 'landscape';
			}
		);

		add_filter(
			'gfpdf_security',
			function( $item ) {
				return false;
			}
		);

		add_filter(
			'gfpdf_privilages',
			function( $item ) {
				return [ 'print', 'print-highres' ];
			}
		);

		add_filter(
			'gfpdf_password',
			function( $item ) {
				return 'pass';
			}
		);

		add_filter(
			'gfpdf_master_password',
			function( $item ) {
				return '';
			}
		);

		add_filter(
			'gfpdf_rtl',
			function( $item ) {
				return true;
			}
		);

		$test = $this->model->apply_backwards_compatibility_filters( $settings, $entry );

		$this->assertEquals( 'big-document', $test['filename'] );
		$this->assertEquals( 'default-template', $test['template'] );
		$this->assertEquals( 'landscape', $test['orientation'] );
		$this->assertEquals( 'No', $test['security'] );
		$this->assertEquals( 2, count( $test['privileges'] ) );
		$this->assertEquals( 'pass', $test['password'] );
		$this->assertEquals( '', $test['master_password'] );
		$this->assertEquals( 'Yes', $test['rtl'] );
	}

	/**
	 * Check that our PDF settings get preprocessed correctly
	 *
	 * @since 4.0
	 */
	public function test_preprocess_template_arguments() {

		$data = $this->create_form_and_entries();

		/* Setup the testing data */
		$args = [
			'settings' => [
				'header'       => '<img src="test.png" class="my-class" />',
				'first_header' => '<span>Working</span> <img src="going.jpg" width="150" /> <span>Other Stuff</span>',
				'footer'       => '<strong>Footer</strong>',
				'first_footer' => '<img src="/this/is/my/path/image.gif" class="class1 class2" />',
				'other_value'  => 'testing',
			],
			'form'     => $data['form'],
			'entry'    => $data['entry'],
		];

		$results = $this->model->preprocess_template_arguments( $args );

		/* Test the results */
		$this->assertNotFalse( strpos( $results['settings']['header'], 'src="test.png"' ) );
		$this->assertNotFalse( strpos( $results['settings']['header'], 'class="my-class header-footer-img"' ) );
		$this->assertNotFalse( strpos( $results['settings']['first_header'], 'class="header-footer-img"' ) );
		$this->assertFalse( strpos( $results['settings']['first_header'], 'width="150"' ) );
		$this->assertNotFalse( strpos( $results['settings']['first_header'], 'src="going.jpg"' ) );

		$this->assertFalse( strpos( $results['settings']['footer'], 'class="my-class header-footer-img"' ) );
		$this->assertNotFalse( strpos( $results['settings']['first_footer'], 'class="class1 class2 header-footer-img"' ) );
		$this->assertNotFalse( strpos( $results['settings']['first_footer'], 'src="/this/is/my/path/image.gif"' ) );

		$this->assertEquals( 'testing', $results['settings']['other_value'] );

		/* Test non-related array */
		$results = $this->model->preprocess_template_arguments( [ 'other_array' ] );
		$this->assertEquals( 'other_array', $results[0] );
	}

	public function test_preprocess_template_arguments_keeps_a_submitted_tag_as_text() {
		$data       = $this->create_form_and_entries();
		$entry      = $data['entry'];
		$entry['1'] = '{admin_email} {Email:17} {:17}';

		$results = $this->model->preprocess_template_arguments(
			[
				'settings' => [
					'header' => '<p>{Single Line Text:1}</p>',
					'footer' => '<p>{Single Line Text:1}</p>',
				],
				'form'     => $data['form'],
				'entry'    => $entry,
			]
		);

		foreach ( [ 'header', 'footer' ] as $key ) {
			$this->assertSame( $results['settings'][ $key ], \GFCommon::replace_variables( $results['settings'][ $key ], $data['form'], $entry, false, false, false ) );
		}
	}

	/**
	 * Verify our core HTML output is accurate for the input settings we include
	 *
	 * @since 4.0
	 */
	public function test_core_template_options() {
		$data  = $this->create_form_and_entries();
		/* Setup the test data */
		$settings = [
			'font'             => 'Arial',
			'font_colour'      => '#CCC',
			'font_size'        => '12',

			'header'           => 'This is my header',
			'first_header'     => 'This is the first header',

			'footer'           => 'This is the footer',
			'first_footer'     => 'This is the first footer',

			'background_image' => '/path/image.png?{:16}',
			'background_color' => '#FF2222',
		];

		ob_start();
		$this->view->core_template_styles( [ 'settings' => $settings, 'form' => $data['form'] , 'entry' =>  $data['entry'] ] );
		$results = ob_get_clean();

		/* Test the results */
		$this->assertNotFalse( strpos( $results, 'font-family: arial, sans-serif;' ) );
		$this->assertNotFalse( strpos( $results, 'font-size: 12pt;' ) );
		$this->assertNotFalse( strpos( $results, 'color: #CCC' ) );

		$this->assertNotFalse( strpos( $results, 'header: html_TemplateHeader' ) );
		$this->assertNotFalse( strpos( $results, 'footer: html_TemplateFooter' ) );
		$this->assertNotFalse( strpos( $results, 'header: html_TemplateFirstHeader' ) );
		$this->assertNotFalse( strpos( $results, 'footer: html_TemplateFirstFooter' ) );

		$this->assertNotFalse( strpos( $results, 'This is my header' ) );
		$this->assertNotFalse( strpos( $results, 'This is the first header' ) );

		$this->assertNotFalse( strpos( $results, 'This is the footer' ) );
		$this->assertNotFalse( strpos( $results, 'This is the first footer' ) );

		$this->assertNotFalse( strpos( $results, 'background-image: url(/path/image.png?https://gravitypdf.com);' ) );
		$this->assertNotFalse( strpos( $results, 'background-repeat: repeat;' ) );
		$this->assertNotFalse( strpos( $results, 'background-position: 0 0;' ) );
		$this->assertNotFalse( strpos( $results, 'background-image-resize: 4;' ) );

		$this->assertNotFalse( strpos( $results, 'background-color: #FF2222;' ) );
	}

	/**
	 * Check that our backwards compatible Tier 2 add-on works as expected
	 *
	 * @since 4.0
	 */
	public function test_handle_legacy_tier_2_processing() {
		global $gfpdf;

		$this->setExpectedDeprecated( 'gfpdfe_pre_load_template' );

		$settings  = [ 'id' => '556690c67856b', 'template' => 'zadani' ];
		$entry     = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$form      = $gfpdf->gform->get_form( $entry['form_id'] );
		$model_pdf = GPDFAPI::get_mvc_class( 'Model_PDF' );

		$args = $gfpdf->templates->get_template_arguments(
			$form,
			$gfpdf->misc->get_fields_sorted_by_id( $form['id'] ),
			$entry,
			$model_pdf->get_form_data( $entry ),
			$settings,
			$gfpdf->templates->get_config_class( $settings['template'] ),
			$gfpdf->misc->get_legacy_ids( $entry['id'], $settings )
		);

		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => 1,
			],
			$settings,
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);
		$pdf->set_template();
		$pdf->set_output_type( 'save' );

		$this->assertFalse( $this->model->handle_legacy_tier_2_processing( $pdf, $entry, $settings, $args ) );

		/* Set a filter and ensure the test passes */
		add_filter(
			'gfpdfe_pre_load_template',
			function( $form_id ) {
				return true;
			}
		);

		$this->assertTrue( $this->model->handle_legacy_tier_2_processing( $pdf, $entry, $settings, $args ) );
	}

	/**
	 * @since 5.1.1
	 */
	public function test_kses() {
		$html = '<pagebreak orientation="landscape" />
		<table autosize="1"></table>
		<p style="page-break-inside: avoid"></p>
		<barcode code="04210000526" type="UPCE" />
		';

		do_action( 'gfpdf_pre_pdf_generation' );

		/* Check the PDF tags aren't stripped out during while generating a PDF */
		$html = wp_kses_post( $html );
		$this->assertMatchesRegularExpression( '/<pagebreak orientation="landscape">/', $html );
		$this->assertMatchesRegularExpression( '/\<table autosize="1"\>\<\/table\>/', $html );
		$this->assertMatchesRegularExpression( '/\<p style="page-break-inside: avoid"\>\<\/p\>/', $html );
		$this->assertMatchesRegularExpression( '/<barcode code="04210000526" type="UPCE">/', $html );
		$this->assertSame( '<p>a</p>', wp_kses_post( '<p>a</p><script>y();</script>' ) );

		do_action(
			'gfpdf_post_pdf_generation',
			[],
			[],
			[],
			new Helper_PDF(
				[
					'id'      => 1,
					'form_id' => 1,
				],
				[ 'id' => '556690c67856b' ],
				GPDFAPI::get_form_class(),
				GPDFAPI::get_data_class(),
				GPDFAPI::get_misc_class(),
				GPDFAPI::get_templates_class(),
				GPDFAPI::get_log_class()
			)
		);

		/* Verify they are stripped out at all other times */
		$html = wp_kses_post( $html );
		$this->assertDoesNotMatchRegularExpression( '/<pagebreak orientation="landscape">/', $html );
		$this->assertDoesNotMatchRegularExpression( '/\<table autosize="1"\>\<\/table\>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/\<p style="page-break-inside: avoid"\>\<\/p\>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<barcode code="04210000526" type="UPCE">/', $html );
		$this->assertSame( '<p>a</p>', wp_kses_post( '<p>a</p><script>y();</script>' ) );

	}

	public function test_get_legacy_ids_limits_the_list_to_users_who_can_view_entries() {
		$_GET['lid'] = '5,6';

		$this->assertSame( [ 5 ], \GPDFAPI::get_misc_class()->get_legacy_ids( 5, [ 'public_access' => 'Yes' ] ) );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertSame( [ 5, 6 ], \GPDFAPI::get_misc_class()->get_legacy_ids( 5, [ 'public_access' => 'Yes' ] ) );
	}
}
