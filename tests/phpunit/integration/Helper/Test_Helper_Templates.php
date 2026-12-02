<?php

declare( strict_types=1 );

namespace GFPDF\Helper;
use Exception;
use GFPDF\Helper\Helper_Templates;
use GPDFAPI;
use GFPDF\Tests\Concerns\CreatesLegacyTemplates;
use GFPDF\Tests\Integration\TestCase;

/**
 * Test Gravity PDF Templates Helper class
 *
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       4.1
 */

/**
 * @since 4.1
 *
 * @group helper-templates
 */
class Test_Helper_Templates extends TestCase {

	use CreatesLegacyTemplates;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		static::load_fixtures( [ 'all-form-fields' ], [ 'all-form-fields' ] );
	}

	/**
	 * Holds our Helper_Templates object
	 * used to ease access to our PDF templates
	 *
	 * @var Helper_Templates
	 *
	 * @since 4.1
	 */
	public $templates;

	/**
	 * The WP Unit Test Set up function
	 *
	 * @since 4.1
	 */
	public function set_up(): void {
		global $gfpdf;

		/* run parent method */
		parent::set_up();

		/* Setup out loader class */
		$this->templates = new Helper_Templates( $gfpdf->log, $gfpdf->data, $gfpdf->gform );

		/* Cleanup the PDF working directory */
		$gfpdf->misc->rmdir( $gfpdf->data->template_location );
		$installer = GPDFAPI::get_mvc_class( 'Model_Install' );
		$installer->create_folder_structures();
	}

	public function tear_down(): void {
		parent::tear_down();

		\GFCache::flush();
	}

	/**
	 * Check the get_template_path() returns correct value
	 *
	 * @since 4.1
	 */
	public function test_get_template_path() {
		$this->assertStringContainsString( '/wp-content/uploads/PDF_EXTENDED_TEMPLATES/', $this->templates->get_template_path() );
		$this->assertDirectoryExists( $this->templates->get_template_path() );
	}

	/**
	 * Check the get_template_url() returns correct value
	 *
	 * @since 4.1
	 */
	public function test_get_template_url() {
		$this->assertStringContainsString( '/wp-content/uploads/PDF_EXTENDED_TEMPLATES/', $this->templates->get_template_url() );
		$this->assertNotFalse( filter_var( $this->templates->get_template_url(), FILTER_VALIDATE_URL ) );
	}

	/**
	 * Test the get_all_templates() functionality
	 * By extension the get_unfiltered_template_list() and parse_unique_templates() are also tested
	 *
	 * @since 4.1
	 */
	public function test_get_all_templates() {
		global $gfpdf;

		$cache_name = $gfpdf->data->template_transient_cache . '-template-list';
		$templates = $this->templates->get_all_templates();

		/* Test the standard templates */
		$this->assertCount( 4, $templates );

		/* Test for additional templates in PDF working directory */
		touch( $gfpdf->data->template_location . 'test.php' );
		touch( $gfpdf->data->template_location . 'test2.php' );

		\GFCache::delete( $cache_name );

		$templates = $this->templates->get_all_templates();
		$this->assertCount( 6, $templates );

		/* Test for override */
		touch( $gfpdf->data->template_location . 'zadani.php' );

		\GFCache::delete( $cache_name );

		$templates = $this->templates->get_all_templates();

		$this->assertCount( 6, $templates );

		/* Check that a configuration.php or configuration.archive.php file don't count */
		touch( $gfpdf->data->template_location . 'configuration.php' );
		touch( $gfpdf->data->template_location . 'configuration.archive.php' );

		\GFCache::delete( $cache_name );

		$templates = $this->templates->get_all_templates();
		$this->assertCount( 6, $templates );

		/* Test for multisite templates */
		if ( is_multisite() ) {
			touch( $gfpdf->data->multisite_template_location . 'test3.php' );

			\GFCache::delete( $cache_name );

			$templates = $this->templates->get_all_templates();
			$this->assertCount( 7, $templates );

			/* Check for override */
			touch( $gfpdf->data->multisite_template_location . 'zadani.php' );

			\GFCache::delete( $cache_name );

			$templates = $this->templates->get_all_templates();
			$this->assertCount( 7, $templates );
		}

		/* Files persist across yarn test:php invocations (Docker volume); a later run's cached template
		 * list still references them after Test_Helper_Templates::set_up rmdirs the directory. */
		foreach ( [ 'test.php', 'test2.php', 'zadani.php', 'configuration.php', 'configuration.archive.php' ] as $file ) {
			@unlink( $gfpdf->data->template_location . $file ); /* phpcs:ignore */
		}
		if ( is_multisite() ) {
			@unlink( $gfpdf->data->multisite_template_location . 'test3.php' ); /* phpcs:ignore */
			@unlink( $gfpdf->data->multisite_template_location . 'zadani.php' ); /* phpcs:ignore */
		}
	}

	/**
	 * Test the get_all_templates_by_group() functionality
	 *
	 * @since 4.1
	 */
	public function test_get_all_templates_by_group() {
		$templates = $this->templates->get_all_templates_by_group();

		$this->assertArrayHasKey( 'Core', $templates );
		$this->assertCount( 4, $templates['Core'] );
	}

	/**
	 * A v3 template is left out of the list the template dropdown is built from, since set_template() refuses to
	 * render one: there is no point offering a selection that cannot produce a PDF
	 */
	public function test_get_all_templates_by_group_omits_legacy_templates() {
		$path = $this->create_legacy_template();

		$templates = $this->templates->get_all_templates_by_group();

		$this->assertArrayNotHasKey( 'Legacy', $templates );

		$this->delete_legacy_templates( $path );
	}

	/**
	 * Check the is_template_compatible() method
	 *
	 * @since 4.1
	 */
	public function test_is_template_compatible() {
		$this->assertTrue( $this->templates->is_template_compatible( (float) PDF_EXTENDED_VERSION - 1 ) );
		$this->assertTrue( $this->templates->is_template_compatible( PDF_EXTENDED_VERSION ) );
		$this->assertFalse( $this->templates->is_template_compatible( (float) PDF_EXTENDED_VERSION + 1 ) );
	}

	/**
	 * Check the maybe_add_template_compatibility_notice() returns correctly
	 *
	 * @since 4.1
	 */
	public function test_maybe_add_template_compatibility_notice() {
		$this->assertSame( 'Template', $this->templates->maybe_add_template_compatibility_notice( 'Template', PDF_EXTENDED_VERSION ) );

		$version = (float) PDF_EXTENDED_VERSION + 1;
		$this->assertSame( 'Template (Requires Gravity PDF v' . $version . ')', $this->templates->maybe_add_template_compatibility_notice( 'Template', $version ) );
	}

	/**
	 * Check the get_all_template_info() returns the correct information
	 *
	 * Also checks get_template_info_by_path() and a side check for get_all_templates()
	 */
	public function test_get_all_template_info() {

		foreach ( $this->templates->get_all_template_info() as $template ) {
			$this->assertArrayHasKey( 'template', $template );
			$this->assertArrayHasKey( 'version', $template );
			$this->assertArrayHasKey( 'description', $template );
			$this->assertArrayHasKey( 'author', $template );
			$this->assertArrayHasKey( 'author uri', $template );
			$this->assertArrayHasKey( 'group', $template );
			$this->assertArrayHasKey( 'required_pdf_version', $template );
			$this->assertArrayHasKey( 'tags', $template );
			$this->assertArrayHasKey( 'id', $template );
			$this->assertArrayHasKey( 'path', $template );
			$this->assertArrayHasKey( 'screenshot', $template );
		}
	}

	/**
	 * Check we get the correct path to the PDF
	 *
	 * @since 4.1
	 */
	public function test_get_template_path_by_id() {
		global $gfpdf;

		/* Test the core template files */
		$path = $this->templates->get_template_path_by_id( 'zadani' );
		$this->assertSame( PDF_PLUGIN_DIR . 'src/templates/zadani.php', $path );

		/* Test our PDF working directory override */
		$test_path = $gfpdf->data->template_location . 'zadani.php';
		touch( $test_path );

		$path = $this->templates->get_template_path_by_id( 'zadani' );
		$this->assertSame( $test_path, $path );

		unlink( $test_path );

		if ( is_multisite() ) {
			$test_path = $gfpdf->data->multisite_template_location . 'zadani.php';
			touch( $test_path );

			$path = $this->templates->get_template_path_by_id( 'zadani' );
			$this->assertSame( $test_path, $path );

			unlink( $test_path );
		}

		/* Check exception */
		try {
			$this->templates->get_template_path_by_id( 'doesnt-exist' );
			$this->fail( 'Expected Exception on missing template path lookup was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Could not find the template: doesnt-exist.php', $e->getMessage() );
		}
	}

	/**
	 * Check we get the expected results from get_template_info_by_id()
	 *
	 * @since 4.1
	 */
	public function test_get_template_info_by_id() {
		$info = $this->templates->get_template_info_by_id( 'zadani' );

		$this->assertSame( 'zadani', $info['id'] );
		$this->assertSame( 'Zadani', $info['template'] );
		$this->assertSame( 'Core', $info['group'] );

		$info = $this->templates->get_template_info_by_id( 'rubix' );

		$this->assertSame( 'rubix', $info['id'] );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_template_files_to_delete_leave_add_on_template_folders_alone() {
		global $gfpdf;

		$addon = $gfpdf->data->template_location . 'addon/';
		wp_mkdir_p( $addon . 'config' );
		wp_mkdir_p( $addon . 'images' );
		touch( $addon . 'addon-only.php' );
		touch( $addon . 'config/shared.php' );
		touch( $addon . 'images/shared.png' );
		touch( $gfpdf->data->template_location . 'shared.php' );

		add_filter(
			'gfpdf_fallback_template_path_by_id',
			function ( $path, $template_id ) use ( $addon ) {
				return $template_id === 'addon-only' ? $addon . 'addon-only.php' : $path;
			},
			10,
			2
		);

		add_filter(
			'gfpdf_template_config_paths',
			function ( $paths ) use ( $addon ) {
				$paths[] = $addon . 'config/';

				return $paths;
			}
		);

		add_filter(
			'gfpdf_template_image_paths',
			function ( $paths ) use ( $addon ) {
				$paths['https://example.org/addon/images/'] = $addon . 'images/';

				return $paths;
			}
		);

		$this->assertSame( $addon . 'addon-only.php', $this->templates->get_template_path_by_id( 'addon-only' ) );
		$this->assertSame( [ realpath( $gfpdf->data->template_location . 'shared.php' ) ], $this->templates->get_template_files_by_id( 'shared' ) );

		try {
			$this->templates->get_template_files_by_id( 'addon-only' );
			$this->fail( 'Expected Exception for a template only in an add-on folder was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Could not find PDF template file', $e->getMessage() );
		}
	}

	/**
	 * Check we get all the correct files
	 *
	 * Tests get_template_path_by_id(), get_config_path_by_id() and get_template_image()
	 *
	 * @since 4.1
	 */
	public function test_get_template_files_by_id() {
		global $gfpdf;

		/* Setup our test files */
		$test_template        = $gfpdf->data->template_location . 'test.php';
		$test_template_config = $gfpdf->data->template_location . 'config/test.php';
		$test_template_image  = $gfpdf->data->template_location . 'images/test.png';

		mkdir( $gfpdf->data->template_location . 'config' );
		mkdir( $gfpdf->data->template_location . 'images' );
		touch( $test_template );
		touch( $test_template_config );
		touch( $test_template_image );

		/* Run our first test */
		try {
			$files = $this->templates->get_template_files_by_id( 'test' );
		} catch ( Exception $e ) {
			//do nothing
		}

		$this->assertStringContainsString( 'PDF_EXTENDED_TEMPLATES/test.php', $files[0] );
		$this->assertStringContainsString( 'PDF_EXTENDED_TEMPLATES/config/test.php', $files[1] );
		$this->assertStringContainsString( 'PDF_EXTENDED_TEMPLATES/images/test.png', $files[2] );

		/* Cleanup config and image directories */
		$gfpdf->misc->rmdir( $gfpdf->data->template_location . 'config' );
		$gfpdf->misc->rmdir( $gfpdf->data->template_location . 'images' );

		/* Test we get the correct number of files returned after removing config and image files */
		try {
			$files = $this->templates->get_template_files_by_id( 'test' );
		} catch ( Exception $e ) {
			//do nothing
		}

		$this->assertCount( 1, $files );

		/* Test for an exception */
		unlink( $test_template );

		try {
			$files = $this->templates->get_template_files_by_id( 'test' );
			$this->fail( 'Expected Exception on missing PDF template file was not thrown.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'Could not find PDF template file', $e->getMessage() );
		}
	}

	/**
	 * Check if we are registering our core custom template appearance settings correctly
	 *
	 * Tests get_config_class(), load_template_config_file() and get_config_class_name()
	 *
	 * @since 4.1
	 */
	public function test_get_template_configuration() {

		/* Test failure first */
		$this->assertInstanceOf( 'stdClass', $this->templates->get_config_class( 'test' ) );

		/* Test default template */
		$this->assertInstanceOf( 'GFPDF\Templates\Config\Zadani', $this->templates->get_config_class( 'zadani' ) );

		/* A v3 template no longer gets the shared Legacy config class */
		$this->assertInstanceOf( 'stdClass', $this->templates->get_config_class( 'default-template' ) );
	}

	/**
	 * Test our PDF template headers are all registered
	 *
	 * @since 4.1
	 */
	public function test_get_template_header_details() {
		$header = $this->templates->get_template_header_details();

		$this->assertArrayHasKey( 'template', $header );
		$this->assertArrayHasKey( 'version', $header );
		$this->assertArrayHasKey( 'description', $header );
		$this->assertArrayHasKey( 'author', $header );
		$this->assertArrayHasKey( 'group', $header );
		$this->assertArrayHasKey( 'required_pdf_version', $header );
	}

	/**
	 * Check we can correctly read the template headers
	 *
	 * @since 4.1
	 */
	public function test_get_template_headers() {
		global $gfpdf;

		$header = $this->templates->get_template_info_by_path( PDF_PLUGIN_DIR . 'src/templates/zadani.php' );

		$this->assertSame( 'Zadani', $header['template'] );
		$this->assertArrayHasKey( 'version', $header );
		$this->assertArrayHasKey( 'description', $header );
		$this->assertArrayHasKey( 'author', $header );
		$this->assertArrayHasKey( 'author uri', $header );
		$this->assertSame( 'Core', $header['group'] );
		$this->assertSame( '4.0-alpha', $header['required_pdf_version'] );
		$this->assertArrayHasKey( 'tags', $header );
		$this->assertArrayHasKey( 'screenshot', $header );

		$this->assertCount( 1, get_transient( $gfpdf->data->template_transient_cache ) );

		$this->templates->flush_template_transient_cache();

		$this->assertFalse( get_transient( $gfpdf->data->template_transient_cache ) );
		$gfpdf->options->update_option( 'debug_mode', 'Yes' );
		$this->templates->get_template_info_by_path( PDF_PLUGIN_DIR . 'src/templates/zadani.php' );
		$this->assertCount( 1, get_transient( $gfpdf->data->template_transient_cache ) );
	}

	/**
	 * Check we can get the core PDF templates
	 *
	 * @since 4.1
	 */
	public function test_get_plugin_pdf_templates() {
		$core_templates = $this->templates->get_core_pdf_templates();
		$this->assertNotCount( 0, $core_templates );
	}

	/**
	 * Check we convert IDs into something human readable
	 *
	 * Tests human_readable_template_name()
	 *
	 * @param  $expected
	 * @param  $name
	 *
	 * @since        4.1
	 *
	 * @dataProvider provider_human_readable
	 */
	public function test_human_readable( $expected, $name ) {
		$this->assertSame( $expected, $this->templates->human_readable_template_name( $name ) );
	}

	/**
	 * Data provider for human_readable test
	 *
	 * @return array
	 *
	 * @since  4.1
	 */
	public function provider_human_readable(): array {
		return [
			[ 'My Pretty Name', 'my_pretty-name' ],
			[ 'Working Title', 'worKing-title' ],
			[ 'Easy Listening', 'Easy Listening' ],
			[ 'Double  Trouble  Listening', 'Double--Trouble__listening' ],
			[ 'Out Of This World', 'OUT_OF_THIS_WORLD' ],
		];
	}

	/**
	 * Test we get the correct image, allowing for override in our PDF working directory
	 *
	 * Tests get_template_image()
	 *
	 * @since 4.1
	 */
	public function test_get_template_image() {
		global $gfpdf;

		$test_path = PDF_PLUGIN_URL . 'src/templates/images/zadani.png';
		$this->assertSame( $test_path, $this->templates->get_template_image( 'zadani' ) );

		/* Test image override */
		mkdir( $gfpdf->data->template_location . 'images' );
		touch( $gfpdf->data->template_location . 'images/zadani.png' );

		$test_path = $gfpdf->data->template_location_url . 'images/zadani.png';
		$this->assertSame( $test_path, $this->templates->get_template_image( 'zadani' ) );

		$gfpdf->misc->rmdir( $gfpdf->data->template_location . 'images' );

		if ( is_multisite() ) {
			mkdir( $gfpdf->data->multisite_template_location . 'images' );
			touch( $gfpdf->data->multisite_template_location . 'images/zadani.png' );

			$test_path = $gfpdf->data->multisite_template_location_url . 'images/zadani.png';
			$this->assertSame( $test_path, $this->templates->get_template_image( 'zadani' ) );

			$gfpdf->misc->rmdir( $gfpdf->data->multisite_template_location . 'images' );
		}
	}

	/**
	 * Check that the appropriate array keys are returned when getting the template arguments
	 *
	 * @since 4.1
	 */
	public function test_get_template_args() {

		/* Get test entry and Gravity Forms settings */
		$results   = $this->form_and_entry();
		$model_pdf = GPDFAPI::get_mvc_class( 'Model_PDF' );
		$misc      = GPDFAPI::get_misc_class();
		$gform     = GPDFAPI::get_form_class();

		$entry = $results['entry'];
		$form  = $gform->get_form( $entry['form_id'] );
		$pdf   = GPDFAPI::get_pdf( $entry['form_id'], '556690c67856b' );

		/* Pass details on to our test method */
		$data = $this->templates->get_template_arguments(
			$form,
			$misc->get_fields_sorted_by_id( $form['id'] ),
			$entry,
			$model_pdf->get_form_data( $entry ),
			$pdf,
			$this->templates->get_config_class( $pdf['template'] )
		);

		/* Check all our keys exist */
		$this->assertArrayHasKey( 'form_id', $data );
		$this->assertArrayHasKey( 'lead_ids', $data );
		$this->assertArrayHasKey( 'lead_id', $data );
		$this->assertArrayHasKey( 'form', $data );
		$this->assertArrayHasKey( 'entry', $data );
		$this->assertArrayHasKey( 'lead', $data );
		$this->assertArrayHasKey( 'form_data', $data );
		$this->assertArrayHasKey( 'settings', $data );
		$this->assertArrayHasKey( 'fields', $data );
		$this->assertArrayHasKey( 'config', $data );
		$this->assertArrayHasKey( 'gfpdf', $data );

		/* Sniff that our keys have the correct details */
		$this->assertEquals( $entry['form_id'], $data['form_id'] );
		$this->assertEquals( $entry['id'], $data['lead_id'] );
		$this->assertEquals( [ $entry['id'] ], $data['lead_ids'] );
		$this->assertIsArray( $data['form'] );
		$this->assertIsArray( $data['entry'] );
		$this->assertIsArray( $data['lead'] );
		$this->assertIsArray( $data['form_data'] );
		$this->assertSame( $data['entry'], $data['lead'] );
		$this->assertSame( $pdf, $data['settings'] );
		$this->assertInstanceOf( 'GFPDF\Router', $data['gfpdf'] );
		$this->assertIsArray( $data['fields'] );
		$this->assertInstanceOf( 'GF_Field_Checkbox', $data['fields'][47] );
		$this->assertInstanceOf( 'GFPDF\Templates\Config\Zadani', $data['config'] );

		/* Check our config class has the settings populated */
		$this->assertSame( $data['settings'], $data['config']->get_settings() );

		/* The seventh argument is still accepted, so a caller on the old signature does not fatal, but it is ignored */
		$data = $this->templates->get_template_arguments( $form, [], $entry, [], $pdf, null, [ 1, 2, 3 ] );

		$this->assertSame( [ $entry['id'] ], $data['lead_ids'] );
	}

	public function test_get_template_path_by_id_ignores_a_folder_sharing_the_name_prefix() {
		global $gfpdf;

		$sibling = untrailingslashit( $gfpdf->data->template_location ) . '-sibling/';
		wp_mkdir_p( $sibling );
		touch( $sibling . 'gfpdf-sibling.php' );

		try {
			$this->expectException( \Exception::class );
			$this->templates->get_template_path_by_id( '../' . basename( $sibling ) . '/gfpdf-sibling', false );
		} finally {
			unlink( $sibling . 'gfpdf-sibling.php' );
			rmdir( $sibling );
		}
	}
}
