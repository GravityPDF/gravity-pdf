<?php

declare( strict_types=1 );

namespace GFPDF\Tests\Integration;

use GFPDF\Model\Model_Settings;
use GFPDF\Tests\Concerns\UnregistersMvcClasses;
use GPDFAPI;
use RuntimeException;
use WP_Error;

/**
 * Test Gravity PDF Helper Misc Functionality
 *
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       1.0
 */

/**
 * Test the GPDFAPI class
 *
 * @since 4.0
 * @group api
 */
class Test_API extends TestCase {

	use UnregistersMvcClasses;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		static::load_fixtures(
			[ 'all-form-fields', 'form-settings' ],
			[ 'all-form-fields' ]
		);
		static::copy_test_fonts();
	}

	public static function tear_down_after_class(): void {
		static::remove_test_fonts();
		parent::tear_down_after_class();
	}

	/**
	 * Check the correct class is returned
	 *
	 * @param string $expected
	 * @param string $method
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_classes
	 */
	public function test_get_class( $expected, $method ) {
		$this->assertSame( $expected, get_class( GPDFAPI::$method() ) );
	}

	/**
	 * The data provider passing in our class getter methods and expected values
	 *
	 * @since 4.0
	 */
	public function provider_classes(): array {
		return [
			[ 'GFPDF_Vendor\Monolog\Logger', 'get_log_class' ],
			[ 'GFPDF\Helper\Helper_Notices', 'get_notice_class' ],
			[ 'GFPDF\Helper\Helper_Data', 'get_data_class' ],
			[ 'GFPDF\Helper\Helper_Options_Fields', 'get_options_class' ],
			[ 'GFPDF\Helper\Helper_Misc', 'get_misc_class' ],
			[ 'GFPDF\Helper\Helper_Form', 'get_form_class' ],
			[ 'GFPDF\Helper\Helper_Templates', 'get_templates_class' ],
		];
	}

	/**
	 * Check we can get a form's PDF settings
	 *
	 * @since 4.0
	 */
	public function test_get_form_pdfs() {
		$this->assertInstanceOf( \WP_Error::class, GPDFAPI::get_form_pdfs( null ) );

		$pdfs = GPDFAPI::get_form_pdfs( $this->form( 'all-form-fields' )['id'] );
		$this->assertCount( 4, $pdfs );

		$this->assertArrayHasKey( 'id', $pdfs['555ad84787d7e'] );
		$this->assertArrayHasKey( 'filename', $pdfs['555ad84787d7e'] );
		$this->assertArrayHasKey( 'template', $pdfs['555ad84787d7e'] );
		$this->assertArrayHasKey( 'notification', $pdfs['555ad84787d7e'] );
		$this->assertArrayHasKey( 'conditionalLogic', $pdfs['555ad84787d7e'] );
	}

	/**
	 * Check we can get a form's PDF settings
	 *
	 * @since 6.0
	 */
	public function test_get_entry_pdfs() {
		$this->assertInstanceOf( \WP_Error::class, GPDFAPI::get_entry_pdfs( null ) );

		$pdfs = GPDFAPI::get_entry_pdfs( $this->entry( 'all-form-fields' )['id'] );
		$this->assertCount( 2, $pdfs );

		$this->assertArrayHasKey( 'id', $pdfs['fawf90c678523b'] );
		$this->assertArrayHasKey( 'filename', $pdfs['fawf90c678523b'] );
		$this->assertArrayHasKey( 'template', $pdfs['fawf90c678523b'] );
		$this->assertArrayHasKey( 'notification', $pdfs['fawf90c678523b'] );
		$this->assertArrayHasKey( 'conditionalLogic', $pdfs['fawf90c678523b'] );
	}

	/**
	 * Check we are returning the correct class when called
	 *
	 * @since 4.0
	 */
	public function test_get_pdf_class() {
		/* Check View Class */
		$class = GPDFAPI::get_pdf_class();
		$this->assertInstanceOf( 'GFPDF\View\View_PDF', $class );

		/* Check Model Class */
		$class = GPDFAPI::get_pdf_class( 'model' );
		$this->assertInstanceOf( 'GFPDF\Model\Model_PDF', $class );
	}

	/**
	 * Verify our API returns the correct classes
	 *
	 * @since 4.0
	 */
	public function test_get_mvc_class() {
		$class = GPDFAPI::get_mvc_class( 'Model_Install' );

		$this->assertInstanceOf( 'GFPDF\Model\Model_Install', $class );

		$this->assertFalse( GPDFAPI::get_mvc_class( 'Fake_Class' ) );
	}

	/**
	 * Check we can add a new PDF
	 *
	 * @since 4.0
	 */
	public function test_add_update_delete() {

		/* Check we can add a new PDF */
		$id = GPDFAPI::add_pdf( $this->form( 'form-settings' )['id'], [ 'working' => 'yes' ] );
		$this->assertNotFalse( $id );

		/* Check we can get the PDF details */
		$pdf = GPDFAPI::get_pdf( $this->form( 'form-settings' )['id'], $id );
		$this->assertSame( 'yes', $pdf['working'] );

		/* Check we can update the PDF details correctly */
		GPDFAPI::update_pdf( $this->form( 'form-settings' )['id'], $id, [ 'working' => 'no' ] );
		$pdf = GPDFAPI::get_pdf( $this->form( 'form-settings' )['id'], $id );
		$this->assertSame( 'no', $pdf['working'] );

		/* Check we can delete the PDF correctly */
		GPDFAPI::delete_pdf( $this->form( 'form-settings' )['id'], $id );
		$pdf = GPDFAPI::get_pdf( $this->form( 'form-settings' )['id'], $id );
		$this->assertInstanceOf( \WP_Error::class, $pdf );
	}

	/**
	 * @since 7.0
	 */
	public function test_form_methods_accept_a_form() {
		$form_id = $this->form( 'form-settings' )['id'];
		$form    = \GFAPI::get_form( $form_id );

		/* Reads use the passed form's settings */
		$form['gfpdf_form_settings'] = [ 'passed' => [ 'id' => 'passed', 'working' => 'passed' ] ];
		$this->assertSame( $form['gfpdf_form_settings'], GPDFAPI::get_form_pdfs( $form ) );
		$this->assertSame( 'passed', GPDFAPI::get_pdf( $form, 'passed' )['working'] );
		$this->assertInstanceOf( \WP_Error::class, GPDFAPI::get_pdf( $form_id, 'passed' ) );
		$this->assertInstanceOf( \WP_Error::class, GPDFAPI::get_form_pdfs( [ 'title' => 'No ID' ] ) );

		/* Writes take only the form's ID, so its settings are never saved */
		$id = GPDFAPI::add_pdf( $form, [ 'working' => 'yes' ] );
		$this->assertSame( 'yes', GPDFAPI::get_pdf( $form_id, $id )['working'] );
		$this->assertInstanceOf( \WP_Error::class, GPDFAPI::get_pdf( $form_id, 'passed' ) );

		GPDFAPI::update_pdf( $form, $id, [ 'working' => 'no' ] );
		$this->assertSame( 'no', GPDFAPI::get_pdf( $form_id, $id )['working'] );

		GPDFAPI::delete_pdf( $form, $id );
		$this->assertInstanceOf( \WP_Error::class, GPDFAPI::get_pdf( $form_id, $id ) );
		$this->assertArrayNotHasKey( 'passed', \GFAPI::get_form( $form_id )['gfpdf_form_settings'] ?? [] );
	}

	/**
	 * Check we can get the global Gravity PDF settings
	 *
	 * @since 4.0
	 */
	public function test_get_plugin_settings() {

		/* Add some settings */
		GPDFAPI::update_plugin_option( 'item1', 'yes' );
		GPDFAPI::update_plugin_option( 'item2', 'no' );

		/* Select the settings and verify the results */
		$settings = GPDFAPI::get_plugin_settings();

		$this->assertSame( 'yes', $settings['item1'] );
		$this->assertSame( 'no', $settings['item2'] );

		/* Add another option but cause an error */
		$this->assertInstanceOf( \WP_Error::class, GPDFAPI::add_plugin_option( 'item1', 'yes' ) );
		$this->assertTrue( GPDFAPI::add_plugin_option( 'item3', 'maybe' ) );

		/* Check our getter works correctly */
		$this->assertSame( 'maybe', GPDFAPI::get_plugin_option( 'item3' ) );

		/* Check our delete function works correctly */
		GPDFAPI::delete_plugin_option( 'item3' );
		$this->assertSame( '', GPDFAPI::get_plugin_option( 'item3' ) );

		/* Cleanup */
		GPDFAPI::delete_plugin_option( 'item2' );
		GPDFAPI::delete_plugin_option( 'item1' );

		/* Verify cleanup */
		$this->assertCount( 0, GPDFAPI::get_plugin_settings() );
	}

	/**
	 * Ensure we generate the product table correctly
	 *
	 * @since 4.0
	 */
	public function test_product_table() {

		$entry = $this->entry( 'all-form-fields' );

		$table = GPDFAPI::product_table( $entry, true );
		$this->assertStringContainsString( 'class="entry-products"', $table );

		ob_start();
		GPDFAPI::product_table( $entry );
		$table = ob_get_clean();
		$this->assertStringContainsString( 'class="entry-products"', $table );
	}

	/**
	 * The inner likert markup is rendered by GFSurvey's GF_Field_Likert when that addon is
	 * available; when it isn't, the field falls back to base GF_Field and the inner value is
	 * a raw choice id - so this test asserts only the Gravity PDF wrapper that survives both.
	 *
	 * @since 4.0
	 */
	public function test_likert_table() {
		$entry = $this->entry( 'all-form-fields' );

		$html = GPDFAPI::likert_table( $entry, 26, true );
		$this->assertStringContainsString( 'id="field-26"', $html );
		$this->assertStringContainsString( 'gfpdf-field gfpdf-likert gfpdf-survey', $html );
		$this->assertStringContainsString( '<strong>Likert Survey Field</strong>', $html );

		ob_start();
		$echo_return = GPDFAPI::likert_table( $entry, 26 );
		$html        = ob_get_clean();
		$this->assertNull( $echo_return );
		$this->assertStringContainsString( 'id="field-26"', $html );

		$this->assertNull( GPDFAPI::likert_table( $entry, 99999, true ) );
	}

	/**
	 * Test we can add our font correctly
	 *
	 * @since 4.1
	 */
	public function test_add_pdf_font() {

		$settings = GPDFAPI::get_mvc_class( 'Model_Settings' );

		/* Check we get invalid font error */
		$results = GPDFAPI::add_pdf_font( '' );

		$this->assertInstanceOf( \WP_Error::class, $results );
		$this->assertSame( 'font_validation_error', $results->get_error_code() );

		$results = GPDFAPI::add_pdf_font( [ 'font_name' => 'Apple%' ] );

		$this->assertInstanceOf( \WP_Error::class, $results );
		$this->assertSame( 'font_validation_error', $results->get_error_code() );

		/* Test we correctly install the font */
		$ttf_file = PDF_PLUGIN_DIR . '/tools/phpunit/data/fonts/Chewy.ttf';

		$font = [
			'font_name' => 'Test',
			'regular'   => $ttf_file,
		];

		$results = GPDFAPI::add_pdf_font( $font );

		$this->assertNotInstanceOf( \WP_Error::class, $results );
		$this->assertTrue( $results );
		$this->assertFileExists( GPDFAPI::get_data_class()->template_font_location . 'Chewy.ttf' );

		/* Clean up */
		GPDFAPI::delete_pdf_font( 'test' );
	}

	public function test_add_pdf_font_duplicate() {
		$ttf_file = PDF_PLUGIN_DIR . '/tools/phpunit/data/fonts/Chewy.ttf';

		$font = [
			'font_name' => 'Test',
			'regular'   => $ttf_file,
		];

		$this->assertTrue( GPDFAPI::add_pdf_font( $font ) );
		$this->assertTrue( GPDFAPI::add_pdf_font( $font ) );

		$this->assertCount( 1, GPDFAPI::get_pdf_fonts()['User-Defined Fonts'] ?? [] );

		/* Filesystem writes outlive the test transaction; remove the copied TTF so it doesn't collide with later tests' add_pdf_font calls. */
		GPDFAPI::delete_pdf_font( 'test' );
	}

	public function test_add_pdf_font_is_a_no_op_for_a_font_source_family() {
		$font = [
			'font_name' => 'Arimo',
			'regular'   => PDF_PLUGIN_DIR . '/tools/phpunit/data/fonts/Chewy.ttf',
		];

		$this->assertTrue( GPDFAPI::add_pdf_font( $font ) );
		$this->assertSame( [], GPDFAPI::get_options_class()->get_custom_fonts() );
		$this->assertFileDoesNotExist( GPDFAPI::get_data_class()->template_font_location . 'Chewy.ttf' );

		$font['font_name'] = 'Free Sans';
		$this->assertTrue( GPDFAPI::add_pdf_font( $font ) );
		$this->assertSame( [], GPDFAPI::get_options_class()->get_custom_fonts() );
	}

	public function test_add_pdf_font_installs_a_font_source_family_when_the_sources_are_unhooked() {
		$font = [
			'font_name' => 'Arimo',
			'regular'   => PDF_PLUGIN_DIR . '/tools/phpunit/data/fonts/Chewy.ttf',
		];

		$this->assertTrue(
			$this->without_mvc_class(
				'Model_Font_Sources',
				function () use ( $font ) {
					return GPDFAPI::add_pdf_font( $font );
				}
			)
		);
		$fonts = GPDFAPI::get_options_class()->get_custom_fonts();
		$this->assertCount( 1, $fonts );
		$this->assertSame( 'Arimo', $fonts[0]['font_name'] );

		GPDFAPI::delete_pdf_font( $fonts[0]['id'] );
	}

	public function test_delete_pdf_font_errors_when_the_custom_fonts_controller_is_unhooked() {
		$results = $this->without_mvc_class(
			'Controller_Custom_Fonts',
			function () {
				return GPDFAPI::delete_pdf_font( 'arimo' );
			}
		);

		$this->assertInstanceOf( WP_Error::class, $results );
		$this->assertSame( 'invalid_controller', $results->get_error_code() );
	}

	public function test_add_pdf_font_rejects_a_non_string_name() {
		$results = GPDFAPI::add_pdf_font( [ 'font_name' => [ 'Arimo' ] ] );

		$this->assertInstanceOf( WP_Error::class, $results );
		$this->assertSame( [], GPDFAPI::get_options_class()->get_custom_fonts() );
	}

	/**
	 * Test we can correctly delete the font
	 *
	 * @since 4.1
	 */
	public function test_delete_pdf_font() {

		/** @var Model_Settings $settings */
		$settings = GPDFAPI::get_mvc_class( 'Model_Settings' );

		/* Test font not installed */
		$results = GPDFAPI::delete_pdf_font( '' );

		$this->assertInstanceOf( \WP_Error::class, $results );
		$this->assertSame( 'invalid_font_id', $results->get_error_code() );

		/* Add a font and then see if we can remove it */
		$ttf_file = PDF_PLUGIN_DIR . '/tools/phpunit/data/fonts/Chewy.ttf';

		$font = [
			'font_name' => 'Test',
			'regular'   => $ttf_file,
		];

		$results = GPDFAPI::add_pdf_font( $font );
		$this->assertNotInstanceOf( \WP_Error::class, $results );

		/* Now remove the newly added font and verify the results */
		$results = GPDFAPI::delete_pdf_font( 'test' );

		$this->assertTrue( $results );
		$this->assertFileDoesNotExist( GPDFAPI::get_data_class()->template_font_location . 'Chewy.ttf' );
	}

	/**
	 * Verify the appropriate variables are passed in and that a PDF is correctly generated
	 *
	 * @since 4.0
	 *
	 * @group slow
	 */
	public function test_create_pdf() {
		/* Setup our form and entries */
		$results = $this->form_and_entry();
		$entry   = $results['entry'];
		$pid     = '555ad84787d7e';

		/* Check for $entry error first */
		$pdf = GPDFAPI::create_pdf( '', '' );
		$this->assertSame( 'invalid_entry', $pdf->get_error_code() );

		/* Check for $settings error */
		$pdf = GPDFAPI::create_pdf( $entry['id'], '' );
		$this->assertSame( 'invalid_pdf_setting', $pdf->get_error_code() );

		/* Create the PDF and test it was correctly generated */
		add_filter(
			'gfpdf_pdf_config',
			function( $settings ) {
				$settings['template'] = 'zadani';

				return $settings;
			}
		);

		$filename = GPDFAPI::create_pdf( $entry['id'], $pid );

		$this->assertFileExists( $filename );

		unlink( $filename );

	}

	public function test_create_pdf_removes_its_cache_bypass_when_generation_throws() {
		add_action(
			'gfpdf_pre_generate_and_save_pdf',
			function () {
				throw new RuntimeException( 'Generation failed' );
			}
		);

		try {
			GPDFAPI::create_pdf( $this->form_and_entry()['entry']['id'], '555ad84787d7e', true );
			$this->fail( 'The exception should reach the caller' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Generation failed', $e->getMessage() );
		}

		$this->assertFalse( has_filter( 'gfpdf_override_pdf_bypass' ) );
	}

	public function test_create_pdf_keeps_a_callers_cache_bypass() {
		add_filter( 'gfpdf_override_pdf_bypass', '__return_true', 9999 );
		add_action(
			'gfpdf_pre_pdf_generation_initilise',
			function () {
				throw new RuntimeException( 'Render failed' );
			}
		);

		$this->assertInstanceOf( WP_Error::class, GPDFAPI::create_pdf( $this->form_and_entry()['entry']['id'], '555ad84787d7e', true ) );
		$this->assertSame( 9999, has_filter( 'gfpdf_override_pdf_bypass', '__return_true' ) );
	}

	public function test_create_pdf_bypasses_the_cache_for_its_own_render_only() {
		$entry_id = $this->form_and_entry()['entry']['id'];
		$run      = uniqid( '', true );
		add_filter(
			'gfpdf_cache_hash_extra',
			static function ( $extra ) use ( $run ) {
				$extra['api_test'] = $run;

				return $extra;
			}
		);
		add_filter(
			'gfpdf_pdf_config',
			static function ( $settings ) {
				$settings['template'] = 'zadani';

				return $settings;
			}
		);

		/** @var \GFPDF\Model\Model_PDF $model */
		$model = GPDFAPI::get_mvc_class( 'Model_PDF' );
		GPDFAPI::create_pdf( $entry_id, '556690c67856b' );

		$nested_status = null;
		$nest          = static function () use ( &$nest, &$nested_status, $entry_id, $model ) {
			remove_action( 'gfpdf_pre_pdf_generation', $nest );

			$nested_status = $model->get_cache_status( GPDFAPI::create_pdf( $entry_id, '556690c67856b' ) );
		};
		add_action( 'gfpdf_pre_pdf_generation', $nest );

		$outer = GPDFAPI::create_pdf( $entry_id, '555ad84787d7e', true );

		$this->assertSame( 'hit', $nested_status );
		$this->assertSame( 'bypass', $model->get_cache_status( $outer ) );
	}

	/**
	 * @since 5.0
	 */
	public function test_get_form_data() {
		$entry = $this->entry( 'all-form-fields' );

		$results = GPDFAPI::get_form_data( $entry['id'] );

		$this->assertArrayHasKey( 'misc', $results );
		$this->assertArrayHasKey( 'field', $results );
		$this->assertArrayHasKey( 'list', $results );
		$this->assertArrayHasKey( 'signature_details_id', $results );
		$this->assertArrayHasKey( 'products', $results );
		$this->assertArrayHasKey( 'products_totals', $results );
		$this->assertArrayHasKey( 'poll', $results );
		$this->assertArrayHasKey( 'survey', $results );

		$this->assertSame( 'My Single Line Response', $results['field'][1] );
	}

	/**
	 * Check we can retrieve the PDF filename, with and without the extension, and that the
	 * WP_Error paths are returned for invalid entry IDs and invalid PDF IDs.
	 *
	 * @since 7.0
	 */
	public function test_get_pdf_filename() {
		$entry_id = $this->entry( 'all-form-fields' )['id'];
		$pdf_id   = '555ad84787d7e';

		/* The extension is excluded by default */
		$this->assertSame( 'test', GPDFAPI::get_pdf_filename( $entry_id, $pdf_id ) );

		/* Explicitly excluding the extension matches the default */
		$this->assertSame( 'test', GPDFAPI::get_pdf_filename( $entry_id, $pdf_id, false ) );

		/* The extension is included when requested */
		$this->assertSame( 'test.pdf', GPDFAPI::get_pdf_filename( $entry_id, $pdf_id, true ) );

		/* An invalid entry ID returns a WP_Error */
		$invalid_entry = GPDFAPI::get_pdf_filename( '', $pdf_id );
		$this->assertInstanceOf( \WP_Error::class, $invalid_entry );
		$this->assertSame( 'invalid_entry', $invalid_entry->get_error_code() );

		/* A valid entry with an invalid PDF ID returns a WP_Error */
		$invalid_pdf = GPDFAPI::get_pdf_filename( $entry_id, 'does-not-exist' );
		$this->assertInstanceOf( \WP_Error::class, $invalid_pdf );
		$this->assertSame( 'invalid_pdf_setting', $invalid_pdf->get_error_code() );
	}

	/**
	 * @since 7.0
	 *
	 * @group slow
	 */
	public function test_uses_a_passed_entry_and_form() {
		$entry          = $this->entry( 'all-form-fields' );
		$entry['1']     = 'Passed Entry';
		$form           = \GFAPI::get_form( $entry['form_id'] );
		$form['title']  = 'Passed Form';
		$pdf_id         = '555ad84787d7e';
		$seen           = [];
		$record_objects = function( $form, $entry, $context ) use ( &$seen ) {
			$seen[ $context ][] = $form['title'] . '|' . $entry['1'];

			return $form;
		};

		add_filter( 'gfpdf_current_form_object', $record_objects, 10, 3 );

		/* The fixture's template isn't a core template */
		add_filter(
			'gfpdf_pdf_config',
			function( $settings ) {
				$settings['template'] = 'zadani';

				return $settings;
			}
		);

		$form_data = GPDFAPI::get_form_data( $entry, $form );
		$this->assertSame( 'Passed Entry', $form_data['field'][1] );
		$this->assertSame( 'Passed Form', $form_data['form_title'] );

		$this->assertArrayHasKey( 'fawf90c678523b', GPDFAPI::get_entry_pdfs( $entry, $form ) );
		$this->assertSame( 'test', GPDFAPI::get_pdf_filename( $entry, $pdf_id, false, $form ) );

		$path = GPDFAPI::create_pdf( $entry, $pdf_id, true, $form );
		$this->assertFileExists( $path );
		unlink( $path );

		$contexts = [ 'get_form_data', 'helper_abstract_fields', 'get_active_pdfs', 'get_pdf_name', 'generate_and_save_pdf', 'generate_html_structure' ];
		foreach ( $contexts as $context ) {
			$this->assertSame( [ 'Passed Form|Passed Entry' ], array_unique( $seen[ $context ] ?? [] ), $context );
		}
	}

	/**
	 * @since 7.0
	 */
	public function test_rejects_an_unsaved_entry_and_ignores_another_forms_form() {
		$entry   = $this->entry( 'all-form-fields' );
		$form    = \GFAPI::get_form( $entry['form_id'] );
		$unsaved = $entry;
		unset( $unsaved['id'] );

		$this->assertSame( 'invalid_entry', GPDFAPI::get_entry_pdfs( $unsaved, $form )->get_error_code() );
		$this->assertSame( 'invalid_entry', GPDFAPI::get_pdf_filename( [ 'id' => 0 ] + $entry, '555ad84787d7e', false, $form )->get_error_code() );
		$this->assertInstanceOf( WP_Error::class, GPDFAPI::get_form_data( $unsaved, $form ) );

		$other = [
			'id'    => $entry['form_id'] + 1,
			'title' => 'Passed Form',
		] + $form;

		$this->assertNotSame( 'Passed Form', GPDFAPI::get_form_data( $entry, $other )['form_title'] );
	}

	/**
	 * Request data passed in place of an entry ID only picks the saved entry with that ID
	 *
	 * @since 7.0
	 */
	public function test_uses_only_the_id_of_an_entry_passed_without_its_form() {
		$entry      = $this->entry( 'all-form-fields' );
		$forged     = $entry;
		$forged[1]  = 'Forged';
		$form       = \GFAPI::get_form( $entry['form_id'] );
		$other_form = [ 'id' => $entry['form_id'] + 1 ] + $form;

		foreach ( [ null, $other_form ] as $passed ) {
			$this->assertSame( $entry[1], GPDFAPI::get_form_data( $forged, $passed )['field'][1] );
		}

		$this->assertSame( 'Forged', GPDFAPI::get_form_data( $forged, $form )['field'][1] );
		$this->assertSame( $entry[1], GPDFAPI::get_form_data( [ 'id' => $entry['id'] ] )['field'][1] );
	}

	/**
	 * @since 7.0
	 */
	public function test_tables_use_a_passed_form() {
		$entry  = $this->entry( 'all-form-fields' );
		$form   = [ 'title' => 'Passed Form' ] + \GFAPI::get_form( $entry['form_id'] );
		$titles = [];
		add_filter(
			'gfpdf_current_form_object',
			function( $form ) use ( &$titles ) {
				$titles[] = $form['title'];

				return $form;
			}
		);

		$this->assertStringContainsString( 'id="field-26"', GPDFAPI::likert_table( $entry, 26, true, $form ) );
		$this->assertNotEmpty( GPDFAPI::product_table( $entry, true, $form ) );
		$this->assertSame( [ 'Passed Form' ], array_values( array_unique( $titles ) ) );

		/* The field is found in the passed form */
		$this->assertNull( GPDFAPI::likert_table( $entry, 26, true, [ 'fields' => [] ] + $form ) );
		$this->assertStringContainsString( 'id="field-26"', GPDFAPI::likert_table( $entry, 26, true, [ 'id' => $entry['form_id'] + 1, 'fields' => [] ] + $form ) );
	}

	public function test_get_pdf_url() {
		$entry_id = $this->entry( 'all-form-fields' )['id'];
		$pdf      = GPDFAPI::get_mvc_class( 'Model_PDF' );

		$this->assertSame( $pdf->get_pdf_url( '556690c67856b', $entry_id ), GPDFAPI::get_pdf_url( $entry_id, '556690c67856b' ) );
		$this->assertSame( $pdf->get_pdf_url( '556690c67856b', $entry_id, true, true ), GPDFAPI::get_pdf_url( $entry_id, '556690c67856b', [ 'download' => true, 'print' => true ] ) );

		/* A signed URL expires after the Logged Out Timeout, or when asked */
		$signed = GPDFAPI::get_pdf_url( $entry_id, '556690c67856b', [ 'signed' => true ] );
		$this->assertStringStartsWith( $pdf->get_pdf_url( '556690c67856b', $entry_id ), $signed );
		$this->assertStringContainsString( 'signature=', $signed );

		$week = GPDFAPI::get_pdf_url( $entry_id, '556690c67856b', [ 'signed' => true, 'expires' => '1 week' ] );
		parse_str( (string) wp_parse_url( $week, PHP_URL_QUERY ), $query );
		$this->assertEqualsWithDelta( strtotime( '+1 week' ), (int) $query['expires'], 60 );

		/* A saved entry works in place of its ID */
		$entry = \GFAPI::get_entry( $entry_id );
		$this->assertSame( GPDFAPI::get_pdf_url( $entry_id, '556690c67856b' ), GPDFAPI::get_pdf_url( $entry, '556690c67856b' ) );

		$this->assertSame( 'invalid_entry', GPDFAPI::get_pdf_url( 0, '556690c67856b' )->get_error_code() );
		$this->assertSame( 'invalid_pdf_setting', GPDFAPI::get_pdf_url( $entry_id, 'does-not-exist' )->get_error_code() );
	}

	public function test_get_pdf_url_needs_an_available_pdf() {
		$form_id  = $this->gf_factory()->form->create( [], [ 'title' => 'Available PDF', 'fields' => [ new \GF_Field_Text( [ 'id' => 1, 'label' => 'Name' ] ) ] ] );
		$entry_id = $this->gf_factory()->entry->create( [ 'form_id' => $form_id, '1' => 'Jake' ] );
		$rule     = function ( $value ) {
			return [
				'actionType' => 'show',
				'logicType'  => 'all',
				'rules'      => [ [ 'fieldId' => '1', 'operator' => 'is', 'value' => $value ] ],
			];
		};

		$pdfs = $this->gf_factory()->pdf->set_form_id( $form_id );

		$this->assertSame( 'inactive', GPDFAPI::get_pdf_url( $entry_id, $pdfs->create( [ 'active' => false ] ) )->get_error_code() );
		$this->assertSame( 'conditional_logic', GPDFAPI::get_pdf_url( $entry_id, $pdfs->create( [ 'conditionalLogic' => $rule( 'Someone else' ) ] ) )->get_error_code() );
		$jake = $pdfs->create( [ 'conditionalLogic' => $rule( 'Jake' ) ] );
		$this->assertIsString( GPDFAPI::get_pdf_url( $entry_id, $jake ) );

		/* The viewer checks the saved entry, so a passed entry's values don't decide the conditional logic */
		$entry = [ '1' => 'Someone else' ] + \GFAPI::get_entry( $entry_id );
		$this->assertSame( GPDFAPI::get_pdf_url( $entry_id, $jake ), GPDFAPI::get_pdf_url( $entry, $jake ) );
	}
}
