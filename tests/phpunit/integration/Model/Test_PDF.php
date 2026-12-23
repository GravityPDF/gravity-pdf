<?php

declare( strict_types=1 );

namespace GFPDF\Model;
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
use GFPDF\Statics\Cache;
use GFPDF\Statics\Notes;
use GFPDF\Tests\Concerns\UnregistersMvcClasses;
use GFPDF\View\View_PDF;
use GFPDF_Vendor\Monolog\Handler\TestHandler;
use GFPDF_Vendor\Monolog\Logger;
use GFPDF_Vendor\Mpdf\Log\Context as LogContext;
use GFPDF_Vendor\Mpdf\Mpdf;
use GPDFAPI;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;
use GFPDF\Tests\Integration\TestCase;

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
class Test_PDF extends TestCase {

	use UnregistersMvcClasses;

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
	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		static::load_fixtures( [ 'all-form-fields' ], [ 'all-form-fields' ] );
		static::copy_test_fonts();
	}

	public static function tear_down_after_class(): void {
		static::remove_test_fonts();
		parent::tear_down_after_class();
	}

	public function set_up(): void {
		global $gfpdf, $wp_settings_errors;

		/* run parent method */
		parent::set_up();

		/*
		 * Clear state that other tests leak and that interferes with the signed URL middleware:
		 *  - $_GET[page/subview] flips is_gfpdf_page() true, which makes set_plugin_settings() consult the transient.
		 *  - The gfpdf_settings_user_data_{user ID} transient is cleared by the base TestCase::set_up().
		 *  - $wp_settings_errors carrying over derails update_settings()'s sanitize branching.
		 *  - Re-sync the in-memory cache with the DB. Older Test_Uninstaller runs wiped the gfpdf_settings
		 *    option but left $gfpdf->options->settings populated; Test_Uninstaller now restores in
		 *    tear_down_after_class(), but the defensive reload here keeps Test_PDF resilient to
		 *    future contamination sources.
		 */
		unset( $_GET['page'], $_GET['subview'] );
		$wp_settings_errors = [];
		$gfpdf->options->set_plugin_settings();

		/* Setup our test classes */
		$this->model = new Model_PDF( $gfpdf->gform, $gfpdf->log, $gfpdf->options, $gfpdf->data, $gfpdf->misc, $gfpdf->notices, $gfpdf->templates, new Helper_Url_Signer() );
		$this->view  = new View_PDF( [], $gfpdf->gform, $gfpdf->log, $gfpdf->options, $gfpdf->data, $gfpdf->misc, $gfpdf->templates );

		$this->controller = new Controller_PDF( $this->model, $this->view, $gfpdf->gform, $gfpdf->log, $gfpdf->misc );
		$this->controller->init();
	}

	/**
	 * @dataProvider provider_not_mpdf
	 *
	 * @param mixed $mpdf
	 */
	public function test_set_watermark_font_passes_on_what_isnt_mpdf( $mpdf ) {
		$this->assertSame( $mpdf, $this->model->set_watermark_font( $mpdf, [], [], [ 'font' => 'dejavusans' ] ) );
	}

	public function provider_not_mpdf(): array {
		return [
			'null'     => [ null ],
			'false'    => [ false ],
			'a string' => [ 'mpdf' ],
		];
	}

	public function test_the_core_styles_fall_back_to_arimo_without_the_font_sources() {
		$data = $this->form_and_entry();

		$styles = $this->without_mvc_class(
			'Model_Font_Sources',
			function () use ( $data ) {
				ob_start();
				$this->view->core_template_styles( [ 'settings' => [ 'font' => 'dejavusans' ], 'form' => $data['form'], 'entry' => $data['entry'] ] );

				return ob_get_clean();
			}
		);

		$this->assertStringContainsString( 'font-family: arimo, sans-serif;', $styles );
	}

	public function test_set_watermark_font_asks_injected_font_sources() {
		global $gfpdf;

		$font_sources = $this->createMock( Model_Font_Sources::class );
		$font_sources->expects( $this->once() )
			->method( 'get_default_font' )
			->with( [ 'freeserif', 'dejavusans' ], null )
			->willReturn( 'freeserif' );

		$model = new Model_PDF( $gfpdf->gform, $gfpdf->log, $gfpdf->options, $gfpdf->data, $gfpdf->misc, $gfpdf->notices, $gfpdf->templates, new Helper_Url_Signer(), null, $font_sources );
		$mpdf  = $model->set_watermark_font( new \stdClass(), [], [], [ 'watermark_font' => 'freeserif', 'font' => 'dejavusans' ] );

		$this->assertSame( 'freeserif', $mpdf->watermark_font );
	}

	/**
	 * Check if all the correct actions are applied
	 *
	 * @since 4.0
	 */
	public function test_actions() {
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
		$this->assertSame( 25, has_filter( 'gfpdf_pdf_middleware', [ $this->model, 'middle_entry_active' ] ) );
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
			$this->fail( 'Expected Exception on PDF creation failure was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'There was a problem creating the PDF', $e->getMessage() );

			return;
		}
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

	public function provider_process_pdf_endpoint_ignores_array_ids(): array {
		return [
			'pid' => [ [ 'x' ], 1 ],
			'lid' => [ '556690c67856b', [ 999 ] ],
		];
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
			$this->fail( 'Expected Exception on timeout_expired error was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Expired', $e->getMessage() );
		}

		try {
			$error = new WP_Error( 'access_denied', 'Denied' );
			$method->invoke( $this->controller, $error );
			$this->fail( 'Expected Exception on access_denied error was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Denied', $e->getMessage() );
		}

		/* Ensure our private errors aren't shown to unauthorised users */
		try {
			$error = new WP_Error( 'other_problem', 'Other' );
			$method->invoke( $this->controller, $error );
			$this->fail( 'Expected Exception on private error for unauthorised user was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'There was a problem creating the PDF', $e->getMessage() );
		}

		/* Authorise the current user and check the message is displayed correctly */
		$user_id = $this->factory->user->create( [ 'role' => 'administrator' ] );
		$this->assertIsInt( $user_id );
		wp_set_current_user( $user_id );

		try {
			$error = new WP_Error( 'other_problem', 'Other' );
			$method->invoke( $this->controller, $error );
			$this->fail( 'Expected Exception on private error for authorised user was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Other', $e->getMessage() );
		}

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
		$results          = $this->form_and_entry();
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

		$results = $this->form_and_entry();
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

	public function provider_signed_url_permalink_structures(): array {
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

		switch_to_blog( self::factory()->blog->create() );

		$form_id  = 0;
		$entry_id = 0;

		try {
			gf_upgrade()->install();

			/* Setup some test data */
			$_SERVER['HTTP_HOST'] = str_replace( [ 'http://', 'http://' ], '', home_url() );
			$results          = $this->form_and_entry();

			$form_id          = $this->gf_factory()->form->create([], $results['form']);
			$entry            = $results['entry'];
			$entry['form_id'] = $form_id;
			$entry_id         = $this->gf_factory()->entry->create($entry);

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
		} finally {
			if ( $entry_id ) {
				GFAPI::delete_entry( $entry_id );
			}
			if ( $form_id ) {
				GFAPI::delete_form( $form_id );
			}
			restore_current_blog();
		}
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
		$this->assertInstanceOf( \WP_Error::class, $this->model->middle_active( '', [ 'id' => 0 ], $settings ) );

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
		$results          = $this->form_and_entry();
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

		$this->assertInstanceOf( \WP_Error::class, $this->model->middle_conditional( true, $entry, $settings ) );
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
		$this->assertInstanceOf( \WP_Error::class, $this->model->middle_owner_restriction( new WP_Error( '' ), [ 'id' => 0 ], [  'id' => '', 'restrict_owner' => 'No' ] ) );

		/* test if we are redirecting */
		try {
			wp_set_current_user( 0 );
			$this->model->middle_owner_restriction( true, [ 'id' => 0 ], [  'id' => '', 'restrict_owner' => 'Yes' ] );
			$this->fail( 'Expected Exception on owner restriction redirect was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Redirecting', $e->getMessage() );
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
		add_filter( 'gfpdf_get_option_logged_out_timeout', fn() => 525600 );

		$results = $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '' ] );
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
		$this->assertInstanceOf( \WP_Error::class, $results );
		$this->assertSame( 'timeout_expired', $results->get_error_code() );

		/* A filtered timeout of 0 expires at once */
		add_filter( 'gfpdf_get_option_logged_out_timeout', '__return_zero' );
		$results = $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] );
		remove_filter( 'gfpdf_get_option_logged_out_timeout', '__return_zero' );

		$this->assertInstanceOf( \WP_Error::class, $results );

		/* Test we get a auth redirect */
		$entry['created_by'] = 5;

		try {
			$this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] );
			$this->fail( 'Expected Exception on logged-out timeout redirect was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Redirecting', $e->getMessage() );
		}

		/* Update timeout settings and check again */
		$gfpdf->options->update_option( 'logged_out_timeout', '33' );
		$this->assertTrue( $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] ) );

		/* Check if the test should be skipped */
		$_SERVER['REMOTE_ADDR'] = '12.123.123.124';
		$this->assertTrue( $this->model->middle_logged_out_timeout( true, $entry, [ 'id' => '', ] ) );
		$this->assertInstanceOf( \WP_Error::class, $this->model->middle_logged_out_timeout( new WP_Error(), $entry, [ 'id' => '', ] ) );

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
		$this->assertInstanceOf( \WP_Error::class, $this->model->middle_auth_logged_out_user( true, $entry, [ 'id' => '', ] ) );

		/* Check for redirect */
		$entry['created_by'] = 5;

		try {
			$this->model->middle_auth_logged_out_user( true, $entry, [ 'id' => '', ] );
			$this->fail( 'Expected Exception on logged-out auth redirect was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Redirecting', $e->getMessage() );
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
		$this->assertInstanceOf( \WP_Error::class, $this->model->middle_user_capability( new WP_Error(), [ 'id' => 0, ], [ 'id' => '', ] ) );

		/* create subscriber and test access */
		$user_id = $this->factory->user->create();
		wp_set_current_user( $user_id );

		/* get the results */
		$results = $this->model->middle_user_capability( true, [ 'id' => 0,  'created_by' => 0 ], [ 'id' => '', ] );

		$this->assertInstanceOf( \WP_Error::class, $results );
		$this->assertSame( 'access_denied', $results->get_error_code() );

		/* make subscriber owner of the entry and test access */
		$this->assertTrue( $this->model->middle_user_capability( true, [ 'id' => 0,  'created_by' => $user_id ], [ 'id' => '', ] ) );

		/* make subscriber owner, but turn on the owner restrict setting and test access */
		$results = $this->model->middle_user_capability( true, [ 'id' => 0,  'created_by' => $user_id ], [ 'id' => '', 'restrict_owner' => 'Yes' ] );

		$this->assertInstanceOf( \WP_Error::class, $results );
		$this->assertSame( 'access_denied', $results->get_error_code() );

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

		$this->assertInstanceOf( \WP_Error::class, $results );
		$this->assertSame( 'access_denied', $results->get_error_code() );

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

		$results = $this->form_and_entry();
		$form_id = $results['form']['id'];
		$entry   = $results['entry'];

		ob_start();
		$this->model->view_pdf_entry_list( $form_id, '', '', $entry );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'View PDFs</a>', $html );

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
		$results = $this->form_and_entry();
		$entry   = $results['entry'];

		/*
		 * get_pdf_url() (the URL builder behind get_pdf_display_list) branches
		 * on $wp_rewrite->using_permalinks(), which only reads the structure
		 * string — the rewrite_rules option is irrelevant, so no flush needed.
		 */
		$wp_rewrite->set_permalink_structure( '' );

		$pdfs = $this->model->get_pdf_display_list( $entry );

		$lid = $entry['id'];
		$this->assertStringContainsString( 'test-', $pdfs[0]['name'] );
		$this->assertStringContainsString( "http://example.org/?gpdf=1&pid=556690c67856b&lid=$lid", $pdfs[0]['view'] );
		$this->assertStringContainsString( "http://example.org/?gpdf=1&pid=556690c67856b&lid=$lid&action=download", $pdfs[0]['download'] );

		$wp_rewrite->set_permalink_structure( '/%postname%/' );

		$pdfs = $this->model->get_pdf_display_list( $entry );

		$this->assertStringContainsString( 'http://example.org/pdf/556690c67856b/', $pdfs[0]['view'] );
		$this->assertStringContainsString( '/download/', $pdfs[0]['download'] );

		$wp_rewrite->set_permalink_structure( '' );
	}

	public function test_view_pdf_gravityflow_inbox() {
		global $wp_rewrite;

		$user = $this::factory()->user->create_and_get();
		$user->add_role( 'administrator' );
		wp_set_current_user( $user->ID );

		/* Setup some test data */
		$results = $this->form_and_entry();
		$form    = $results['form'];
		$entry   = $results['entry'];

		/* using_permalinks() only checks the structure string, no flush needed. */
		$wp_rewrite->set_permalink_structure( '' );

		ob_start();
		$this->model->view_pdf_gravityflow_inbox( $form, $entry, [], [] );
		$html = ob_get_clean();

		$lid = $entry['id'];
		$this->assertStringContainsString( "http://example.org/?gpdf=1&#038;pid=fawf90c678523b&#038;lid=$lid", $html );
		$this->assertStringContainsString( "http://example.org/?gpdf=1&#038;pid=fawf90c678523b&#038;lid=$lid&#038;action=download", $html );

		$wp_rewrite->set_permalink_structure( '/%postname%/' );

		ob_start();
		$this->model->view_pdf_gravityflow_inbox( $form, $entry, [], [] );
		$html = ob_get_clean();

		$id = $entry['id'];
		$this->assertStringContainsString( 'http://example.org/pdf/556690c67856b/' . $id . '/', $html );
		$this->assertStringContainsString( 'http://example.org/pdf/556690c67856b/' . $id . '/download/', $html );

		$wp_rewrite->set_permalink_structure( '' );

		wp_set_current_user( 0 );
	}

	/**
	 * Check that our PDF name gets processed correctly
	 * We'll unit test in more detail do_mergetags and strip_invalid_characters separately so just a quick run through here
	 *
	 * @since 4.0
	 */
	public function test_get_pdf_name() {
		/* Setup some test data */
		$results = $this->form_and_entry();
		$form    = $results['form'];
		$entry   = $results['entry'];

		/* Get our active PDFs */
		$pdfs = ( isset( $form['gfpdf_form_settings'] ) ) ? $this->model->get_active_pdfs( $form['gfpdf_form_settings'], $entry ) : [];

		/* Get a PDF configuration */
		$pdf = $pdfs['556690c67856b'];

		/* Check merge tags and being processed */
		$this->assertSame( 'test-' . $form['id'], $this->model->get_pdf_name( $pdf, $entry ) );

		/* Check invalid characters are stripped */
		$pdf['filename'] = 'my/file"name*willbe:great_{form_id}';
		$this->assertSame( 'my_file_name_willbe_great_' . $form['id'], $this->model->get_pdf_name( $pdf, $entry ) );

		/* Check our filters work correctly */

		add_filter(
			'gfpdf_pdf_filename',
			function() {
				return 'filter';
			}
		);

		$this->assertSame( 'filter', $this->model->get_pdf_name( $pdf, $entry ) );
	}

	/**
	 * get_active_pdfs() evaluates conditional logic against a form passed in, and get_pdf_display_list() the held form
	 *
	 * @since 7.0
	 */
	public function test_get_active_pdfs_uses_passed_form() {
		$results       = $this->form_and_entry();
		$entry         = $results['entry'];
		$form          = $results['form'];
		$form['title'] = 'Passed In';
		$pdf           = [
			'id'               => 'abc',
			'active'           => true,
			'conditionalLogic' => [
				'actionType' => 'show',
				'logicType'  => 'all',
				'rules'      => [
					[
						'fieldId'  => '1',
						'operator' => 'is',
						'value'    => $entry['1'],
					],
				],
			],
		];

		$titles = [];
		add_filter(
			'gform_rule_pre_evaluation',
			function ( $rule, $form ) use ( &$titles ) {
				$titles[] = $form['title'];

				return $rule;
			},
			10,
			2
		);

		$this->assertCount( 1, $this->model->get_active_pdfs( [ $pdf ], $entry, $form ) );
		$this->assertSame( [ 'Passed In' ], $titles );

		$titles = [];
		\GPDFAPI::get_mvc_class( 'Model_Field_Pass' )->with_form( $form, fn() => $this->model->get_pdf_display_list( $entry ) );
		$this->assertNotEmpty( $titles );
		$this->assertSame( [ 'Passed In' ], array_unique( $titles ) );
	}

	/**
	 * A form passed in replaces the lookup, and still runs through gfpdf_current_form_object
	 *
	 * @since 7.0
	 */
	public function test_get_pdf_name_uses_passed_form() {
		$results = $this->form_and_entry();
		$entry   = $results['entry'];
		$pdf     = [ 'filename' => '{form_title}' ];

		$form          = $results['form'];
		$form['title'] = 'Passed In';

		$contexts = [];
		add_filter(
			'gfpdf_current_form_object',
			function ( $form, $entry, $context ) use ( &$contexts ) {
				$contexts[] = $context;

				return $form;
			},
			10,
			3
		);

		$this->assertSame( 'Passed In', $this->model->get_pdf_name( $pdf, $entry, $form ) );
		$this->assertSame( [ 'get_pdf_name' ], $contexts );

		/* A form that isn't the entry's is ignored */
		$form['id'] = 999999;
		$this->assertSame( $results['form']['title'], $this->model->get_pdf_name( $pdf, $entry, $form ) );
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

		/* get_pdf_url() branches on using_permalinks(); flush_rewrite_rules() is not required. */
		$old_permalink_structure = get_option( 'permalink_structure' );
		$wp_rewrite->set_permalink_structure( '/%postname%/' );

		$this->assertSame( $expected, $this->model->get_pdf_url( $pid, $id, $download, $print ) );

		$wp_rewrite->set_permalink_structure( $old_permalink_structure );
	}

	/**
	 * The data provider for the test_get_pdf_url() function
	 *
	 * @since 4.0
	 */
	public function provider_get_pdf_url(): array {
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
		global $wp_rewrite;

		/* Force plain permalinks — get_pdf_url branches on using_permalinks(), and a sibling
		 * test (or multisite's non-empty default) can leave permalink_structure pretty.
		 * flush_rewrite_rules() is not required: using_permalinks() only reads the
		 * structure string. */
		$old_permalink_structure = get_option( 'permalink_structure' );
		$wp_rewrite->set_permalink_structure( '' );

		$this->assertSame( $expected, $this->model->get_pdf_url( $pid, $id, $download, $print ) );

		$wp_rewrite->set_permalink_structure( $old_permalink_structure );
	}

	/**
	 * The data provider for the test_get_pdf_url() function
	 *
	 * @since 4.0
	 */
	public function provider_get_pdf_url_no_perma(): array {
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
		$results = $this->form_and_entry();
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
	public function provider_get_active_pdfs(): array {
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
		$form_class = \GPDFAPI::get_form_class();

		/* Setup some test data */
		$results = $this->form_and_entry();
		$entry   = $results['entry'];
		$form    = $form_class->get_form( $results['form']['id'] );  /* get from the database so the date created is accurate */

		/* Create PDF file so it isn't recreated */
		$path = Cache::get_path( $form, $entry, $form['gfpdf_form_settings']['556690c67856b'] );
		$file   = "test-{$form['id']}.pdf";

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
	 * A PDF that fails to generate is noted on the entry, and logged without dumping the generator
	 *
	 * @since 6.17.1
	 */
	public function test_notifications_notes_a_pdf_that_failed_to_attach() {
		global $gfpdf;

		$results                     = $this->form_and_entry();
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
	 * A PDF attached to a Gravity Forms background notification is generated as the entry's author
	 *
	 * @since 6.18.0
	 */
	public function test_background_notification_pdf_is_generated_as_the_entry_author() {
		$author_id = self::factory()->user->create();
		$results   = $this->form_and_entry();
		$form      = GPDFAPI::get_form_class()->get_form( $results['form']['id'] );
		$entry     = $results['entry'];

		$form['gfpdf_form_settings'] = [ '556690c67856b' => $form['gfpdf_form_settings']['556690c67856b'] ];
		$entry['created_by']         = (string) $author_id;

		/* The author's PDF already exists, so it's attached without being generated again */
		wp_set_current_user( $author_id );
		$authors_pdf = Cache::get_path( $form, $entry, $form['gfpdf_form_settings']['556690c67856b'] ) . "test-{$form['id']}.pdf";
		wp_set_current_user( 0 );

		wp_mkdir_p( dirname( $authors_pdf ) );
		touch( $authors_pdf );

		$render_user_ids = [];
		$record_user     = function () use ( &$render_user_ids ) {
			$render_user_ids[] = get_current_user_id();
		};

		do_action( 'gform_pre_process_async_notifications' );
		add_action( 'gfpdf_pre_generate_and_save_pdf', $record_user );
		$attachments = $this->model->notifications( $form['notifications']['54bca349732b8'], $form, $entry )['attachments'];
		remove_action( 'gfpdf_pre_generate_and_save_pdf', $record_user );

		unlink( $authors_pdf );

		$this->assertSame( [ $authors_pdf ], $attachments );
		$this->assertSame( [ $author_id ], $render_user_ids );
		$this->assertSame( 0, get_current_user_id() );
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
				'form_id' => $this->form( 'all-form-fields' )['id'],
			],
			[ 'id' => '556690c67856b' ],
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);
		$pdf->set_filename( 'unittest' );

		/* A cached PDF must pass Cache::is_hit() */
		$file = $pdf->get_full_pdf_path();
		wp_mkdir_p( $pdf->get_path() );

		try {
			touch( $file );
			$this->assertFalse( $this->model->does_pdf_exist( $pdf ), 'an empty cached PDF is a miss' );
		} finally {
			$gfpdf->misc->rmdir( $pdf->get_path() );
		}

		/* An explicit path only needs the file to exist */
		$pdf->set_path( '/tmp/' );

		touch( '/tmp/unittest.pdf', time() - Cache::get_ttl() - 1 );
		$this->assertTrue( $this->model->does_pdf_exist( $pdf ) );

		unlink( '/tmp/unittest.pdf' );
		$this->assertFalse( $this->model->does_pdf_exist( $pdf ) );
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
				'form_id' => $this->form( 'all-form-fields' )['id'],
			],
			[ 'id' => '556690c67856b' ],
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);

		$pdf->set_output_type( 'display' );
		$this->assertSame( 'DISPLAY', $pdf->get_output_type() );

		$pdf->set_output_type( 'download' );
		$this->assertSame( 'DOWNLOAD', $pdf->get_output_type() );

		$pdf->set_output_type( 'save' );
		$this->assertSame( 'SAVE', $pdf->get_output_type() );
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
				'form_id' => $this->form( 'all-form-fields' )['id'],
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
				'form_id' => $this->form( 'all-form-fields' )['id'],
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
		$this->assertSame( PDF_PLUGIN_DIR . 'src/templates/zadani.php', $pdf->get_template_path() );

		/* Copy the template to our PDF_EXTENDED_TEMPLATES directory and recheck the path */
		copy( PDF_PLUGIN_DIR . 'src/templates/zadani.php', $gfpdf->data->template_location . 'zadani.php' );

		/* Set our current PDF template */
		$pdf->set_template();

		/* Run our new test */
		$this->assertSame( $gfpdf->data->template_location . 'zadani.php', $pdf->get_template_path() );
		@unlink( $gfpdf->data->template_location . 'zadani.php' );

		/* Check the multisite option */
		if ( is_multisite() ) {
			/* Copy the template to our multisite PDF_EXTENDED_TEMPLATES directory and recheck the path */
			copy( PDF_PLUGIN_DIR . 'src/templates/zadani.php', $gfpdf->data->multisite_template_location . 'zadani.php' );

			/* Set our current PDF template */
			$pdf->set_template();

			/* Run our new test */
			$this->assertSame( $gfpdf->data->multisite_template_location . 'zadani.php', $pdf->get_template_path() );
			@unlink( $gfpdf->data->multisite_template_location . 'zadani.php' );
		}

		/* Check for errors */
		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => $this->form( 'all-form-fields' )['id'],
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

		$caught = null;
		try {
			/* Set our current PDF template */
			$pdf->set_template();
		} catch ( Exception $e ) {
			$caught = $e;
		}
		$this->assertNotNull( $caught, 'Expected Exception on missing template was not thrown.' );
		$this->assertSame( 'Could not find the template: non-existant.php', $caught->getMessage() );

		/* Check for incorrect version requirements */
		$template = file_get_contents( PDF_PLUGIN_DIR . 'src/templates/zadani.php' );
		$template = str_replace( 'Required PDF Version: 4.0-alpha', 'Required PDF Version: 10', $template );
		file_put_contents( $gfpdf->data->template_location . 'zadani.php', $template );

		/* Flush the template-info transient cache so the overwritten file's new version is read. */
		delete_transient( $gfpdf->data->template_transient_cache );

		$pdf = new Helper_PDF(
			[
				'id'      => 1,
				'form_id' => $this->form( 'all-form-fields' )['id'],
			],
			[ 'id' => '556690c67856b', 'template' => 'zadani' ],
			$gfpdf->gform,
			$gfpdf->data,
			$gfpdf->misc,
			$gfpdf->templates,
			$gfpdf->log
		);

		try {
			$caught = null;
			try {
				$pdf->set_template();
			} catch ( Exception $e ) {
				$caught = $e;
			}
			$this->assertNotNull( $caught, 'Expected Exception on incompatible template version was not thrown.' );
			$this->assertSame( sprintf( 'The PDF Template %s requires Gravity PDF version %s. Upgrade to the latest version.', '<em>zadani</em>', '<em>10</em>' ), $caught->getMessage() );
		} finally {
			/* Ensure the version-10 override never survives a failing assertion. */
			@unlink( $gfpdf->data->template_location . 'zadani.php' );
			delete_transient( $gfpdf->data->template_transient_cache );
		}
	}

	/**
	 * Check our tmp directory is being cleaned up correctly
	 *
	 * @since 4.0
	 */
	public function test_cleanup_tmp_dir() {
		global $gfpdf;

		$tmp  = $gfpdf->data->template_tmp_location;
		$site = is_multisite() ? get_current_blog_id() . '/' : '';

		delete_site_transient( 'gfpdf_cleanup_tmp_dir' );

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
			/* Just inside the 1 hour cut-off, with slack so a second ticking over mid-test doesn't delete it */
			'mpdf/test2' => time() - 3590,
			'mpdf/test3' => time() - ( 25 * 3600 ),

			'mpdf/ttfontdata/dejavusans.mtx.json' => time() - ( 2 * DAY_IN_SECONDS ),
			'mpdf/ttfontdata/dejavusans.cw.dat'   => time() - WEEK_IN_SECONDS - 60,
			'1234556690c67856b/document.pdf'      => time() - ( 13 * 3600 ),
			'a234556690c67856b/document.pdf'      => time() - ( 11 * 3600 ),

			/* The PDF cache has its own sweep */
			$site . 'cache/e1/pabc-123/document.pdf'   => time() - ( 25 * 3600 ),
			$site . 'uncached/old/document.pdf'        => time() - 3601,
			$site . 'uncached/new/document.pdf'        => time() - 1800,
		];

		$directories = [ 'mpdf/ttfontdata', 'mpdf', '1234556690c67856b', 'f00d1234556690c67', $site . 'cache/e1/pabc-123', $site . 'cache/e1', $site . 'cache', $site . 'uncached/old', $site . 'uncached', rtrim( $site, '/' ) ];
		$directories = array_filter( $directories );

		/* Made as a render makes it, with its index.html */
		Cache::get_uncached_path();

		foreach ( $directories as $directory ) {
			wp_mkdir_p( $tmp . $directory );
		}

		wp_mkdir_p( $tmp . 'a234556690c67856b' );
		wp_mkdir_p( $tmp . $site . 'uncached/new' );

		foreach ( $files as $file => $modified ) {
			touch( $tmp . $file, (int) $modified );
		}

		/* Age the directories last, as creating their files refreshed them */
		foreach ( $directories as $directory ) {
			touch( $tmp . $directory, time() - ( 25 * 3600 ) );
		}

		touch( $tmp . $site . 'uncached/new', time() - 1800 );

		/* Run our cleanup function and test the output */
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
		$this->assertFileExists( $tmp . 'a234556690c67856b/document.pdf' );

		/* mPDF's tempDir is the tmp folder itself, but only its cache folder is treated as mPDF's */
		$this->assertDirectoryDoesNotExist( $tmp . 'f00d1234556690c67' );

		$this->assertFileExists( $tmp . $site . 'cache/e1/pabc-123/document.pdf' );
		$this->assertFileDoesNotExist( $tmp . $site . 'uncached/old/document.pdf' );
		$this->assertFileExists( $tmp . $site . 'uncached/new/document.pdf' );
		$this->assertDirectoryExists( $tmp . $site . 'uncached' );

		/* Cleanup our files */
		foreach ( $files as $file => $modified ) {
			@unlink( $tmp . $file );
		}

		foreach ( $directories as $directory ) {
			@rmdir( $tmp . $directory );
		}

		@rmdir( $tmp . 'a234556690c67856b' );
		@rmdir( $tmp . $site . 'uncached/new' );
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

		delete_site_transient( 'gfpdf_cleanup_tmp_dir' );
		$this->model->cleanup_tmp_dir();

		$this->assertDirectoryExists( $cache . '/ttfontdata' );
	}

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

			delete_site_transient( 'gfpdf_cleanup_tmp_dir' );
			$this->model->cleanup_tmp_dir();

			$this->assertFileExists( $cache . 'font.mtx.json' );
		} finally {
			$gfpdf->misc->rmdir( $gfpdf->data->mpdf_tmp_location );
			remove_filter( 'gfpdf_mpdf_tmp_location', $filter );
			$installer->setup_template_location();
		}
	}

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

			delete_site_transient( 'gfpdf_cleanup_tmp_dir' );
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

	public function test_cleanup_tmp_dir_keeps_the_uncached_folders_index() {
		$index = dirname( Cache::get_uncached_path() ) . '/index.html';
		touch( $index, time() - WEEK_IN_SECONDS );

		delete_site_transient( 'gfpdf_cleanup_tmp_dir' );
		$this->model->cleanup_tmp_dir();

		$this->assertFileExists( $index );
	}

	public function test_cleanup_tmp_dir_uncached_max_age_is_filterable() {
		$dir = dirname( Cache::get_uncached_path() ) . '/filtered/';
		wp_mkdir_p( $dir );
		touch( $dir . 'document.pdf', time() - 600 );

		delete_site_transient( 'gfpdf_cleanup_tmp_dir' );
		add_filter(
			'gfpdf_uncached_pdf_max_age',
			function () {
				return 300;
			}
		);

		$this->model->cleanup_tmp_dir();

		$this->assertFileDoesNotExist( $dir . 'document.pdf' );
		@rmdir( $dir );
	}

	public function test_cleanup_tmp_dir_walks_a_network_once_an_hour() {
		global $gfpdf;

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Not running multisite tests' );
		}

		$file = $gfpdf->data->template_tmp_location . 'network-walk.txt';

		delete_site_transient( 'gfpdf_cleanup_tmp_dir' );
		$this->model->cleanup_tmp_dir();

		touch( $file, time() - DAY_IN_SECONDS );

		switch_to_blog( self::factory()->blog->create() );
		try {
			$this->model->cleanup_tmp_dir();
		} finally {
			restore_current_blog();

			/* A subsite leaves these behind */
			global $wp_settings_errors, $wp_rewrite;
			$wp_settings_errors = [];
			$wp_rewrite->init();
		}

		$this->assertFileExists( $file, 'Another site in the network walked the tree within the hour' );

		delete_site_transient( 'gfpdf_cleanup_tmp_dir' );
		$this->model->cleanup_tmp_dir();

		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * Test our custom fonts are registering correctly
	 *
	 * @since 4.0
	 */
	public function test_register_custom_font_data_with_mPDF() {
		global $gfpdf;

		/* Check our data is being returned correctly */
		$this->assertCount( 2, $this->model->register_custom_font_data_with_mPDF( [ '1', '2' ] ) );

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

		$this->assertSame( 'arial', $results['arialc']['R'] );
		$this->assertSame( 'arialB', $results['arialc']['B'] );
		$this->assertSame( 'arialI', $results['arialc']['I'] );
		$this->assertSame( 'arialBI', $results['arialc']['BI'] );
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

	public function test_a_core_fonts_hashed_copy_of_any_release_is_not_autoloaded_as_a_font() {
		global $gfpdf;

		$hashed = GPDFAPI::get_mvc_class( 'Model_Font_Sources' )->get_hashed_name( 'DejaVuSans.ttf' );
		$older  = 'DejaVuSans-00000000.ttf';
		$paths  = [ $gfpdf->data->template_font_location . $hashed, $gfpdf->data->template_font_location . $older ];
		array_map( 'touch', $paths );

		try {
			$fonts = $this->model->add_unregistered_fonts_to_mPDF( [] );
		} finally {
			array_map( 'wp_delete_file', $paths );
		}

		$this->assertNotContains( $hashed, array_column( $fonts, 'R' ) );
		$this->assertNotContains( $older, array_column( $fonts, 'R' ) );
	}

	/**
	 * Test that our field exists
	 *
	 * @since 4.0
	 */
	public function test_check_field_exists() {

		/* Setup some test data */
		$results = $this->form_and_entry();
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

		$this->assertCount( 1, $results );
		$this->assertSame( 'value', $results['item'] );

		/* Replace the array key and verify the results */
		$results = $this->model->replace_key( $array, 'item', 'donkey' );

		$this->assertCount( 1, $results );
		$this->assertSame( 'value', $results['donkey'] );

	}

	/**
	 * Check the correct field class is being called
	 *
	 * @since 4.0
	 */
	public function test_get_field_class() {
		global $gfpdf;

		/* Setup some test data */
		$results   = $this->form_and_entry();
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
			$this->assertSame( $expected[ $field->id ], get_class( $this->model->get_field_class( $field, $form, $entry, $products ) ) );
		}

		/* Check config setting/getter */
		$class = $this->model->get_field_class( $field, $form, $entry, $products, [ 'settings' => true ] );
		$this->assertArrayHasKey( 'settings', $class->get_pdf_config() );

		/* Check our fallback class */
		$this->assertSame( $namespace . 'Field_Default', get_class( $this->model->get_field_class( new GF_Field(), $form, $entry, $products ) ) );

		/* Check config setting/getter */
		$class = $this->model->get_field_class( new GF_Field(), $form, $entry, $products, [ 'settings' => true ] );
		$this->assertArrayHasKey( 'settings', $class->get_pdf_config() );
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
		$this->assertStringContainsString( 'background-color: #FFF;', $html );
	}

	/**
	 * Check that we're correctly process a valid HTML structure
	 *
	 * @since 4.0
	 */
	public function test_process_html_structure() {

		$results = $this->form_and_entry();
		$entry   = $results['entry'];

		$html = $this->view->process_html_structure( $entry, $this->model, [ 'meta' => [ 'echo' => false ] ] );

		$this->assertStringContainsString( '<td class="grandtotal_amount totals">', $html );
	}

	/**
	 * Check our main html structure generator works correctly
	 *
	 * @since 4.0
	 */
	public function test_generate_html_structure() {
		$results = $this->form_and_entry();
		$entry   = $results['entry'];

		ob_start();
		$this->view->generate_html_structure( $entry, $this->model, [] );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<td class="grandtotal_amount totals">', $html );
	}

	/**
	 * @dataProvider provider_kses_parsers
	 */
	public function test_html_structure_keeps_user_tags_encoded( $legacy ) {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false' );

		$form_id = $this->gf_factory()->form->create(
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

		$entry_id = $this->gf_factory()->entry->create(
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
		$form_id = $this->gf_factory()->form->create(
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

		$entry_id = $this->gf_factory()->entry->create(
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

		/* GFCache is a static, in-process store — clear our write so it can't leak to other tests. */
		GFCache::flush();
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

		$results  = $this->form_and_entry();
		$form     = $results['form'];
		$entry    = $results['entry'];
		$field    = $form['fields'][0];
		$products = new Field_Products( new GF_Field(), $entry, $gfpdf->gform, $gfpdf->misc );

		/* Check for standard output */
		GFCache::flush();
		ob_start();
		$this->view->process_field( $field, $entry, $form, [], $products, new Helper_Field_Container(), $this->model );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<div class="value">My Single Line Response</div>', $html );

		/* Check for empty output */
		GFCache::flush();
		$entry[1] = '';

		ob_start();
		$this->view->process_field( $field, $entry, $form, [], $products, new Helper_Field_Container(), $this->model );
		$html = ob_get_clean();

		$this->assertEmpty( $html );

		/* Enable showing empty fields */
		$config['meta']['empty'] = true;

		ob_start();
		$this->view->process_field( $field, $entry, $form, $config, $products, new Helper_Field_Container(), $this->model );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<div class="value">&nbsp;</div>', $html );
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

		$this->assertStringNotContainsString( '<h3 id="form_title">', $html );

		/* Ensure a positive reading */
		ob_start();
		$this->view->show_form_title( true, $form );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<h3 id="form_title">', $html );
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

		$products = new Field_Products( new GF_Field(), [ 'form_id' => $this->form( 'all-form-fields' )['id'] ], $gfpdf->gform, $gfpdf->misc );

		ob_start();
		$this->view->process_field( $form['fields'][0], [ 'form_id' => $this->form( 'all-form-fields' )['id'] ], $form, $config, $products, new Helper_Field_Container(), $this->model );

		$html = ob_get_clean();

		$this->assertStringContainsString('First Page', $html );
		$this->assertStringContainsString( 'id="page-no-1"', $html );
		$this->assertStringContainsString('class="gfpdf-field gfpdf-page my-test-class"', $html );
		$this->assertStringContainsString('<div class="row-separator odd">', $html );

		ob_start();
		$this->view->process_field( $form['fields'][1], [ 'form_id' => $this->form( 'all-form-fields' )['id'] ], $form, $config, $products, new Helper_Field_Container(), $this->model );

		$html = ob_get_clean();

		$this->assertStringContainsString('Second Page', $html );

		/* Ensure it disables */
		$config['meta']['empty'] = false;

		ob_start();
		$this->view->process_field( $form['fields'][1], [ 'form_id' => $this->form( 'all-form-fields' )['id'] ], $form, $config, $products, new Helper_Field_Container(), $this->model );

		$html = ob_get_clean();

		$this->assertSame( '', $html );
	}

	/**
	 * Check that our PDF settings get preprocessed correctly
	 *
	 * @since 4.0
	 */
	public function test_preprocess_template_arguments() {

		$data = $this->form_and_entry();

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
		$this->assertStringContainsString( 'src="test.png"', $results['settings']['header'] );
		$this->assertStringContainsString( 'class="my-class header-footer-img"', $results['settings']['header'] );
		$this->assertStringContainsString( 'class="header-footer-img"', $results['settings']['first_header'] );
		$this->assertStringNotContainsString( 'width="150"', $results['settings']['first_header'] );
		$this->assertStringContainsString( 'src="going.jpg"', $results['settings']['first_header'] );

		$this->assertStringNotContainsString( 'class="my-class header-footer-img"', $results['settings']['footer'] );
		$this->assertStringContainsString( 'class="class1 class2 header-footer-img"', $results['settings']['first_footer'] );
		$this->assertStringContainsString( 'src="/this/is/my/path/image.gif"', $results['settings']['first_footer'] );

		$this->assertSame( 'testing', $results['settings']['other_value'] );

		/* Test non-related array */
		$results = $this->model->preprocess_template_arguments( [ 'other_array' ] );
		$this->assertSame( 'other_array', $results[0] );
	}

	/**
	 * @dataProvider provider_core_template_font
	 *
	 * @param mixed $font The PDF's font setting, or null for none
	 */
	public function test_core_template_font( $font, string $global_font, string $expected ) {
		add_filter(
			'gfpdf_get_option_default_font',
			static function () use ( $global_font ) {
				return $global_font;
			}
		);

		$data     = $this->form_and_entry();
		$settings = $font === null ? [] : [ 'font' => $font ];

		ob_start();
		$this->view->core_template_styles( [ 'settings' => $settings, 'form' => $data['form'], 'entry' => $data['entry'] ] );
		$results = ob_get_clean();

		$this->assertStringContainsString( "font-family: $expected, sans-serif;", $results );
	}

	public function provider_core_template_font(): array {
		return [
			'a registered PDF font keeps its case'    => [ 'DejaVuSans', 'dejavusanscondensed', 'DejaVuSans' ],
			'an mPDF sans-serif name keeps its case'  => [ 'Arial', 'dejavusanscondensed', 'Arial' ],
			'an mPDF alias to a font of a kind'       => [ 'times', 'dejavusanscondensed', 'times' ],
			'an unknown PDF font'                     => [ 'notafont', 'dejavusanscondensed', 'dejavusanscondensed' ],
			'no PDF font'                             => [ null, 'dejavusanscondensed', 'dejavusanscondensed' ],
			'a non-string PDF font'                   => [ [ 'dejavusans' ], 'dejavusanscondensed', 'dejavusanscondensed' ],
		];
	}

	public function test_preprocess_template_arguments_keeps_a_submitted_tag_as_text() {
		$data       = $this->form_and_entry();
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
		$data  = $this->form_and_entry();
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
		$this->assertStringContainsString( 'font-family: Arial, sans-serif;', $results );
		$this->assertStringContainsString( 'font-size: 12pt;', $results );
		$this->assertStringContainsString( 'color: #CCC', $results );

		$this->assertStringContainsString( 'header: html_TemplateHeader', $results );
		$this->assertStringContainsString( 'footer: html_TemplateFooter', $results );
		$this->assertStringContainsString( 'header: html_TemplateFirstHeader', $results );
		$this->assertStringContainsString( 'footer: html_TemplateFirstFooter', $results );

		$this->assertStringContainsString( 'This is my header', $results );
		$this->assertStringContainsString( 'This is the first header', $results );

		$this->assertStringContainsString( 'This is the footer', $results );
		$this->assertStringContainsString( 'This is the first footer', $results );

		$this->assertStringContainsString( 'background-image: url(/path/image.png?https://gravitypdf.com);', $results );
		$this->assertStringContainsString( 'background-repeat: repeat;', $results );
		$this->assertStringContainsString( 'background-position: 0 0;', $results );
		$this->assertStringContainsString( 'background-image-resize: 4;', $results );

		$this->assertStringContainsString( 'background-color: #FF2222;', $results );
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

		do_action(
			'gfpdf_post_pdf_generation',
			[],
			[],
			[],
			new Helper_PDF(
				[
					'id'      => 1,
					'form_id' => $this->form( 'all-form-fields' )['id'],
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

	}

	/**
	 * Test our PDF generator function works as expected
	 * This function prepares all the details for generating a PDF and is our authentication layer
	 *
	 * @since 4.0
	 *
	 * @group slow
	 */
	public function test_process_pdf() {

		/* Setup our form and entries */
		$results = $this->form_and_entry();
		$lid     = $results['entry']['id'];
		$pid     = '555ad84787d7e';

		/* Test for invalid entry error */
		$results = $this->model->process_pdf( $pid, 0 );
		$this->assertSame( 'not_found', $results->get_error_code() );

		/* Test for invalid PDF settings */
		$results = $this->model->process_pdf( '', $lid );
		$this->assertSame( 'invalid_pdf_id', $results->get_error_code() );

		/* Test our middleware works correctly */
		$results = $this->model->process_pdf( $pid, $lid );
		$this->assertSame( 'conditional_logic', $results->get_error_code() );

		/* Disable all middleware and check if PDF generation begins */
		remove_all_filters( 'gfpdf_pdf_middleware' );

		/* Verify the PDF generation begins and then fails as expected */
		$results = $this->model->process_pdf( $pid, $lid );
		if ( ! is_wp_error( $results ) ) {
			$this->fail( 'This test did not fail as expected' );
		}

		/*
		 * Prior to 6.12 $this->model->process_pdf() would call $this->view->generate_pdf()
		 * and any errors would be output via wp_die(), which could be caught as an exception
		 * in PHPUnit. Now that process_pdf() runs through $this->model->generate_and_save_pdf()
		 * any errors are returned back up the chain for $this->controller->process_pdf_endpoint() to handle.
		 * This is the reason this unit test was modified to explicitly check is_wp_error().
		 */
		$this->assertSame( 'pdf_generation_failure', $results->get_error_code() );
	}

	/**
	 * Check if the PDF is rendered and saved on disk correctly
	 *
	 * @since 4.0
	 *
	 * @group slow
	 */
	public function test_process_and_save_pdf() {
		global $gfpdf;

		/* Setup some test data */
		$results              = $this->form_and_entry();
		$entry                = $results['entry'];
		$form                 = $results['form'];
		$settings             = $form['gfpdf_form_settings']['555ad84787d7e'];
		$settings['template'] = 'zadani';

		/* Create our PDF object */
		$pdf_generator = new Helper_PDF( $entry, $settings, $gfpdf->gform, $gfpdf->data, $gfpdf->misc, $gfpdf->templates, $gfpdf->log );
		$pdf_generator->set_filename( 'Unit Testing' );

		/* Generate the PDF and verify it was successful */
		$handler = new TestHandler();
		$gfpdf->log->pushHandler( $handler );
		add_filter( 'gfpdf_override_pdf_bypass', '__return_true' ); /* an earlier test may have left this PDF on disk */

		$this->assertTrue( $this->model->process_and_save_pdf( $pdf_generator ) );
		$this->assertFileExists( $pdf_generator->get_full_pdf_path() );

		remove_filter( 'gfpdf_override_pdf_bypass', '__return_true' );
		$gfpdf->log->notice( 'After generation' );
		$gfpdf->log->popHandler();

		/* mPDF's statistics name the PDF they came from, and nothing logged afterwards does */
		$ids        = [
			'form_id'  => $entry['form_id'],
			'entry_id' => $entry['id'],
			'pdf_id'   => $settings['id'],
		];
		$records    = $handler->getRecords();
		$statistics = array_filter(
			$records,
			function ( $record ) {
				return ( $record['context']['context'] ?? '' ) === LogContext::STATISTICS;
			}
		);

		$this->assertNotEmpty( $statistics );
		foreach ( $statistics as $record ) {
			$this->assertSame( $ids, array_intersect_key( $record['context'], $ids ) );
		}

		$this->assertArrayNotHasKey( 'pdf_id', end( $records )['context'] );
	}

	/**
	 * @group slow
	 */
	public function test_process_and_save_pdf_records_the_cache_status() {
		global $gfpdf;

		$results              = $this->form_and_entry();
		$settings             = $results['form']['gfpdf_form_settings']['555ad84787d7e'];
		$settings['template'] = 'zadani';

		$pdf_generator = new Helper_PDF( $results['entry'], $settings, $gfpdf->gform, $gfpdf->data, $gfpdf->misc, $gfpdf->templates, $gfpdf->log );
		$pdf_generator->set_filename( 'Cache Status' );
		@unlink( $pdf_generator->get_full_pdf_path() );

		$path = $pdf_generator->get_full_pdf_path();

		$this->assertTrue( $this->model->process_and_save_pdf( $pdf_generator ) );
		$this->assertSame( 'miss', $this->model->get_cache_status( $path ) );

		$this->assertTrue( $this->model->process_and_save_pdf( $pdf_generator ) );
		$this->assertSame( 'hit', $this->model->get_cache_status( $path ) );

		add_filter( 'gfpdf_override_pdf_bypass', '__return_true' );
		try {
			$this->assertTrue( $this->model->process_and_save_pdf( $pdf_generator ) );
			$this->assertSame( 'bypass', $this->model->get_cache_status( $path ) );
		} finally {
			remove_filter( 'gfpdf_override_pdf_bypass', '__return_true' );
		}

		$settings['template'] = 'doesntexist';
		$failing_generator    = new Helper_PDF( $results['entry'], $settings, $gfpdf->gform, $gfpdf->data, $gfpdf->misc, $gfpdf->templates, $gfpdf->log );

		$this->assertFalse( $this->model->process_and_save_pdf( $failing_generator ) );
		$this->assertNull( $this->model->get_cache_status( $failing_generator->get_full_pdf_path() ) );
	}

	/**
	 * Check if the correct PDFs are saved on disk
	 *
	 * @since 4.0
	 *
	 * @group slow
	 */
	public function test_maybe_save_pdf() {
		global $gfpdf;

		$form_class = \GPDFAPI::get_form_class();

		/* Setup some test data */
		$results = $this->form_and_entry();
		$entry   = $results['entry'];
		$form    = $form_class->get_form( $results['form']['id'] );  /* get from the database so the date created is accurate */

		$path = Cache::get_path( $form, $entry, $form['gfpdf_form_settings']['556690c67856b'] );
		$file = "test-{$form['id']}.pdf";

		$saves        = did_action( 'gfpdf_post_save_pdf' );
		$legacy_saves = did_action( 'gfpdf_post_pdf_save' );
		$this->model->maybe_save_pdf( $entry, $form );
		$fired = did_action( 'gfpdf_post_save_pdf' ) - $saves;

		/* Check the results are successful */
		$this->assertFileExists( $path . $file );
		$this->assertGreaterThan( 0, $fired );
		$this->assertSame( $fired, did_action( 'gfpdf_post_pdf_save' ) - $legacy_saves );

		/* A cached PDF still fires the save actions, e.g. when a notification generated it earlier in the submission */
		$saves = did_action( 'gfpdf_post_save_pdf' );
		$this->model->maybe_save_pdf( $entry, $form );
		$this->assertSame( $fired, did_action( 'gfpdf_post_save_pdf' ) - $saves );

		/* Clean up */
		unlink( $path . $file );

		/* Ensure function doesn't run when background processing enabled */
		$gfpdf->options->update_option( 'background_processing', 'Yes' );

		$this->model->maybe_save_pdf( $entry, $form );
		$this->assertFileDoesNotExist( $path . $file );
	}

	/**
	 * Check if we should be always saving the PDF based on the settings
	 *
	 * @since 4.0
	 */
	public function test_maybe_always_save_pdf() {

		$settings['save'] = 'Yes';
		$this->assertTrue( $this->model->maybe_always_save_pdf( $settings ) );

		$settings['save'] = 'No';
		$this->assertFalse( $this->model->maybe_always_save_pdf( $settings ) );

		add_filter( 'gfpdf_post_save_pdf', '__return_true' );
		$this->assertTrue( $this->model->maybe_always_save_pdf( $settings ) );
		remove_filter( 'gfpdf_post_save_pdf', '__return_true' );

		add_action( 'gfpdf_post_pdf_save', '__return_true' );
		$this->assertTrue( $this->model->maybe_always_save_pdf( $settings ) );
		remove_action( 'gfpdf_post_pdf_save', '__return_true' );
	}

	/**
	 * Check if we should attach a PDF to the current notification
	 *
	 * @param bool $expectation
	 * @param array $notification
	 * @param array $settings
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_maybe_attach_to_notification
	 */
	public function test_maybe_attach_to_notification( $expectation, $notification, $settings ) {
		$this->assertSame( $expectation, $this->model->maybe_attach_to_notification( $notification, $settings ) );
	}

	/**
	 * Data provider for test_maybe_attach_to_notification()
	 *
	 * @return array
	 * @since 4.0
	 */
	public function provider_maybe_attach_to_notification(): array {

		$notification = [
			'aasffaa2FAa2',
			'sjfajwa124FAS',
			'91230jfa021AF',
			'0890afjIWFjas',
		];

		return [
			[ false, [ 'id' => '123afjafwij4' ], [ 'notification' => $notification ] ],
			[ true, [ 'id' => 'aasffaa2FAa2' ], [ 'notification' => $notification ] ],
			[ false, [ 'id' => 'koa290' ], [ 'notification' => $notification ] ],
			[ false, [ 'id' => 'AAFwa25940359' ], [ 'notification' => $notification ] ],
			[ true, [ 'id' => 'sjfajwa124FAS' ], [ 'notification' => $notification ] ],
			[ true, [ 'id' => '91230jfa021AF' ], [ 'notification' => $notification ] ],
			[ true, [ 'id' => '0890afjIWFjas' ], [ 'notification' => $notification ] ],
			[ false, [ 'id' => 'fawfja24a90fa' ], [ 'notification' => $notification ] ],
		];
	}

	/**
	 * Verify a PDF is generated and the appropriate PDF path is returned
	 *
	 * @since 4.0
	 *
	 * @group slow
	 */
	public function test_generate_and_save_pdf() {
		global $gfpdf;

		/* Setup our form and entries */
		$results = $this->form_and_entry();
		$entry   = $results['entry'];
		$fid     = $results['form']['id'];
		$pid     = '555ad84787d7e';

		/* Get our PDF */
		$settings             = $gfpdf->options->get_pdf( $fid, $pid );
		$settings['template'] = 'zadani';

		$saves = did_action( 'gfpdf_post_save_pdf' );

		/* Generate our PDF and verify it worked correctly */
		$filename = $this->model->generate_and_save_pdf( $entry, $settings );

		$this->assertFileExists( $filename );

		if ( is_file( $filename ) ) {
			unlink( $filename );
		}

		$this->assertSame( $saves, did_action( 'gfpdf_post_save_pdf' ), 'Only a form submission fires gfpdf_post_save_pdf' );

		$settings['template'] = 'doesntexist';

		/* Trigger an error */
		$error = $this->model->generate_and_save_pdf( $entry, $settings );

		$this->assertInstanceOf( \WP_Error::class, $error );
	}

	/**
	 * @since 7.0
	 */
	public function test_get_entry_trusts_an_entry_only_with_its_form() {
		global $gfpdf;

		$lookup = new WP_Error( 'looked_up' );
		$gform  = $this->createMock( \GFPDF\Helper\Helper_Form::class );
		$gform->method( 'get_entry' )->with( 1 )->willReturn( $lookup );

		$model = new Model_PDF( $gform, $gfpdf->log, $gfpdf->options, $gfpdf->data, $gfpdf->misc, $gfpdf->notices, $gfpdf->templates, new Helper_Url_Signer() );
		$entry = [
			'id'      => '1',
			'form_id' => '2',
		];

		$this->assertSame( $entry, $model->get_entry( $entry, [ 'id' => 2 ] ) );
		$this->assertSame( $lookup, $model->get_entry( 1 ) );

		/* Without its form, e.g. request data passed in place of an ID, only the entry's ID is used */
		foreach ( [ null, [ 'id' => 3 ], [ 'id' => 0 ], [], new WP_Error() ] as $form ) {
			$this->assertSame( $lookup, $model->get_entry( $entry, $form ) );
		}

		$this->assertSame( $lookup, $model->get_entry( [ 'id' => 1 ], [ 'id' => 2 ] ) );

		/* An array without a valid ID is never looked up */
		foreach ( [ [ 'form_id' => 2 ], [ 'id' => 0 ] + $entry, [ 'id' => 'x' ] + $entry ] as $invalid ) {
			$this->assertSame( 'invalid_entry', $model->get_entry( $invalid, [ 'id' => 2 ] )->get_error_code() );
		}
	}

	/**
	 * The form passed to generate_and_save_pdf() reaches every lookup on the render path
	 *
	 * @since 7.0
	 *
	 * @group slow
	 */
	public function test_generate_and_save_pdf_uses_passed_form() {
		global $gfpdf;

		$results              = $this->form_and_entry();
		$entry                = $results['entry'];
		$form                 = $results['form'];
		$form['title']        = 'Passed In';
		$settings             = $gfpdf->options->get_pdf( $form['id'], '555ad84787d7e' );
		$settings['template'] = 'zadani';

		$titles = [];
		add_filter(
			'gfpdf_current_form_object',
			function ( $form, $entry, $context ) use ( &$titles ) {
				$titles[ $context ][] = $form['title'];

				return $form;
			},
			10,
			3
		);

		$filename = $this->model->generate_and_save_pdf( $entry, $settings, true, $form );

		$contexts = [ 'generate_and_save_pdf', 'get_pdf_name', 'initialize_pdf_class', 'get_form_data', 'generate_html_structure', 'helper_abstract_fields', 'get_core_template_styles' ];
		foreach ( $contexts as $context ) {
			$this->assertSame( [ 'Passed In' ], array_values( array_unique( $titles[ $context ] ) ), $context );
		}

		$this->assertFileExists( $filename );
		unlink( $filename );
	}

	/**
	 * @group slow
	 */
	public function test_save_pdf_and_do_action_fires_the_action_and_its_form_variant() {
		global $gfpdf;

		$results  = $this->form_and_entry();
		$entry    = $results['entry'];
		$form_id  = $results['form']['id'];
		$settings = $gfpdf->options->get_pdf( $form_id, '555ad84787d7e' );
		$actions  = [
			'gfpdf_post_save_pdf'              => [],
			'gfpdf_post_save_notification_pdf' => [ [ 'id' => 'notification' ] ],
		];

		$settings['template'] = 'zadani';
		add_filter(
			'gfpdf_current_pdf_settings_object',
			function ( $settings ) {
				return array_merge( $settings, [ 'filtered' => true ] );
			}
		);

		$fired = [];
		add_action(
			'all',
			function ( $hook, ...$args ) use ( &$fired ) {
				if ( strpos( $hook, 'gfpdf_post_save_' ) === 0 ) {
					$fired[ $hook ] = $args;
				}
			}
		);

		/* The first render is a cache miss and the second a hit: the action fires either way */
		foreach ( $actions as $action => $extra_args ) {
			$fired = [];
			$path  = $this->invoke_model( 'save_pdf_and_do_action', $entry, $settings, $action, $extra_args );

			$this->assertSame( [ $action, $action . '_' . $form_id ], array_keys( $fired ) );
			$this->assertSame( [ $path, basename( $path ) ], array_slice( $fired[ $action ], 0, 2 ) );
			$this->assertTrue( $fired[ $action ][2]['filtered'] );
			$this->assertSame( $entry['id'], $fired[ $action ][3]['id'] );
			$this->assertSame( $form_id, $fired[ $action ][4]['id'] );
			$this->assertSame( $extra_args, array_slice( $fired[ $action ], 5 ) );
		}
	}

	/**
	 * @group slow
	 */
	public function test_process_pdf_returns_the_error_when_the_pdf_cannot_be_sent() {
		if ( ! headers_sent() ) {
			$this->markTestSkipped( 'The PDF would be streamed and end the test run' );
		}

		$results = $this->form_and_entry();

		remove_all_filters( 'gfpdf_pdf_middleware' );
		add_filter(
			'gfpdf_current_pdf_settings_object',
			function ( $settings ) {
				return array_merge( $settings, [ 'template' => 'zadani' ] );
			}
		);

		$generations = did_action( 'gfpdf_post_pdf_generation' );
		$saves       = did_action( 'gfpdf_post_save_pdf' );

		$error = $this->model->process_pdf( '555ad84787d7e', $results['entry']['id'], 'download' );

		$this->assertWPError( $error );
		$this->assertSame( 'headers_sent', $error->get_error_code() );
		$this->assertGreaterThan( $generations, did_action( 'gfpdf_post_pdf_generation' ) );
		$this->assertSame( $saves, did_action( 'gfpdf_post_save_pdf' ) );
	}

	/**
	 * A refused PDF request is logged by ID, never with the entry or PDF settings
	 *
	 * @since 6.19.0
	 */
	public function test_process_pdf_logs_ids_on_failure() {
		global $gfpdf;

		$entry  = $this->form_and_entry()['entry'];
		$refuse = function () {
			return new WP_Error( 'refused', 'Refused' );
		};

		$handler = new TestHandler();
		$gfpdf->log->pushHandler( $handler );
		add_filter( 'gfpdf_pdf_middleware', $refuse );

		try {
			$this->model->process_pdf( '555ad84787d7e', 0 );
			$this->model->process_pdf( 'missing', $entry['id'] );
			$this->model->process_pdf( '555ad84787d7e', $entry['id'] );
		} finally {
			remove_filter( 'gfpdf_pdf_middleware', $refuse );
			$gfpdf->log->popHandler();
		}

		$contexts = array_column( $handler->getRecords(), 'context', 'message' );
		$keys     = [ 'form_id', 'entry_id', 'pdf_id', 'WP_Error_Message', 'WP_Error_Code' ];

		$this->assertSame( [ 'entry_id', 'pdf_id', 'WP_Error_Message', 'WP_Error_Code' ], array_keys( $contexts['Invalid Entry'] ) );
		$this->assertSame( $keys, array_keys( $contexts['Invalid PDF Settings'] ) );
		$this->assertSame( 'missing', $contexts['Invalid PDF Settings']['pdf_id'] );
		$this->assertSame( $keys, array_keys( $contexts['PDF Authentication Failure.'] ) );
		$this->assertSame( 'refused', $contexts['PDF Authentication Failure.']['WP_Error_Code'] );
	}

	/**
	 * @dataProvider provider_is_pdf_not_modified
	 */
	public function test_is_pdf_not_modified( $expected, $server ) {
		$original = $_SERVER;
		unset( $_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_IF_MODIFIED_SINCE'] );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER                   = array_merge( $_SERVER, $server );

		try {
			$this->assertSame( $expected, $this->invoke_model( 'is_pdf_not_modified', '"abc-1-2"', 1000000000 ) );
		} finally {
			$_SERVER = $original;
		}
	}

	public function provider_is_pdf_not_modified(): array {
		$modified = 'Sun, 09 Sep 2001 01:46:40 GMT';

		return [
			'no conditional headers'                => [ false, [] ],
			'matching ETag'                         => [ true, [ 'HTTP_IF_NONE_MATCH' => '"abc-1-2"' ] ],
			'weak matching ETag'                    => [ true, [ 'HTTP_IF_NONE_MATCH' => 'W/"abc-1-2"' ] ],
			'matching ETag in a list'               => [ true, [ 'HTTP_IF_NONE_MATCH' => '"old", W/"abc-1-2" , "other"' ] ],
			'wildcard'                              => [ true, [ 'HTTP_IF_NONE_MATCH' => '*' ] ],
			'unquoted ETag'                         => [ false, [ 'HTTP_IF_NONE_MATCH' => 'abc-1-2' ] ],
			'other ETag'                            => [ false, [ 'HTTP_IF_NONE_MATCH' => '"abc-1-3"' ] ],
			'If-None-Match wins over a current date' => [
				false,
				[
					'HTTP_IF_NONE_MATCH'     => '"abc-1-3"',
					'HTTP_IF_MODIFIED_SINCE' => $modified,
				],
			],
			'modified at that date'                 => [ true, [ 'HTTP_IF_MODIFIED_SINCE' => $modified ] ],
			'modified before that date'             => [ true, [ 'HTTP_IF_MODIFIED_SINCE' => 'Sun, 09 Sep 2001 01:46:41 GMT' ] ],
			'modified after that date'              => [ false, [ 'HTTP_IF_MODIFIED_SINCE' => 'Sun, 09 Sep 2001 01:46:39 GMT' ] ],
			'date in the future'                    => [ false, [ 'HTTP_IF_MODIFIED_SINCE' => gmdate( 'D, d M Y H:i:s', time() + DAY_IN_SECONDS ) . ' GMT' ] ],
			'unparsable date'                       => [ false, [ 'HTTP_IF_MODIFIED_SINCE' => 'yesterday-ish' ] ],
			'not a GET request'                     => [
				false,
				[
					'REQUEST_METHOD'     => 'POST',
					'HTTP_IF_NONE_MATCH' => '"abc-1-2"',
				],
			],
		];
	}

	/**
	 * @param string $method A protected Model_PDF method
	 * @param mixed  ...$args
	 *
	 * @return mixed
	 */
	private function invoke_model( $method, ...$args ) {
		$reflection = new ReflectionMethod( Model_PDF::class, $method );
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			$reflection->setAccessible( true );
		}

		return $reflection->invoke( $this->model, ...$args );
	}
}
