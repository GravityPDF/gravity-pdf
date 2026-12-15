<?php

namespace GFPDF\Tests;

use GFPDF\Helper\Helper_Misc;
use GFPDF\Statics\Kses;
use WP_UnitTestCase;

/**
 * Test Gravity PDF Helper Misc Functionality
 *
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       1.0
 */

/**
 * Test the Helper_Misc class
 *
 * @since 4.0
 * @group helper-misc
 */
class Test_Helper_Misc extends WP_UnitTestCase {
	/**
	 * Our test class
	 *
	 * @var Helper_Misc
	 *
	 * @since 4.0
	 */
	public $misc;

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
		$this->misc = new Helper_Misc( $gfpdf->log, $gfpdf->gform, $gfpdf->data );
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

		$gfpdf->data->form_settings                = [];
		$gfpdf->data->form_settings[ $form['id'] ] = $form['gfpdf_form_settings'];

		return [
			'form'  => $form,
			'entry' => $entry,
		];
	}

	/**
	 * Ensure we correctly determine when we are on a Gravity PDF admin page
	 *
	 * @since 4.0
	 */
	public function test_is_gfpdf_page() {

		$this->assertFalse( $this->misc->is_gfpdf_page() );

		/* Set admin page */
		set_current_screen( 'dashboard-user' );
		$this->assertFalse( $this->misc->is_gfpdf_page() );

		/* Set up PDF page */
		$_GET['page'] = 'gfpdf-tools';
		$this->assertTrue( $this->misc->is_gfpdf_page() );

		unset( $_GET['page'] );

		$_GET['subview'] = 'PDF';
		$this->assertFalse( $this->misc->is_gfpdf_page() );

		$_GET['page'] = 'gf_settings';
		$this->assertTrue( $this->misc->is_gfpdf_page() );

		$_GET['page'] = 'gf_edit_forms';
		$this->assertTrue( $this->misc->is_gfpdf_page() );

		$_GET['page'] = 'profile';
		$this->assertFalse( $this->misc->is_gfpdf_page() );
	}

	/**
	 * Check if we are on the current settings tab
	 *
	 * @since 4.0
	 */
	public function test_is_gfpdf_settings_tab() {
		$this->assertFalse( $this->misc->is_gfpdf_settings_tab( 'general' ) );

		/* Set admin page */
		set_current_screen( 'dashboard-user' );
		$_GET['page']    = 'gf_settings';
		$_GET['subview'] = 'PDF';

		$this->assertTrue( $this->misc->is_gfpdf_settings_tab( 'general' ) );

		/* Try a different tab */
		$this->assertFalse( $this->misc->is_gfpdf_settings_tab( 'tools' ) );

		$_GET['tab'] = 'tools';
		$this->assertTrue( $this->misc->is_gfpdf_settings_tab( 'tools' ) );
	}

	/**
	 * Check if our HTML DOM manipulator correctly adds the class "header-footer-img" to <img /> tags
	 *
	 * @param  $expected
	 * @param  $html
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_test_fix_header_footer
	 */
	public function test_fix_header_footer( $expected, $html ) {
		$test_html     = $this->misc->fix_header_footer( $html );
		$minified_html = $this->minify( $test_html );

		$this->assertEqualHTML( $expected, $minified_html );
	}

	protected function minify($html) {
		$html = preg_replace(
			[ '/\n/', '/\t/', '/\>\s+\</' ],
			[ '', '', '><' ],
			$html
		);

		return $html;
	}

	/**
	 * Dataprovider for our fix_header_footer method
	 *
	 * @since 4.0
	 */
	public function provider_test_fix_header_footer() {
		return [
			[
				'<p><img src="my-image.jpg" alt="My Image" class="header-footer-img"/></p>',
				'<img src="my-image.jpg" alt="My Image" />',
			],
			[
				'<div id="header"><img src="my-image.jpg" alt="My Image" class="header-footer-img"/></div>',
				'<div id="header"><img src="my-image.jpg" alt="My Image" /></div>',
			],
			[
				'<p><span>Intro</span><img src="my-image.jpg" alt="My Image" class="header-footer-img"/><span>Outro</span></p>',
				'<span>Intro</span> <img src="my-image.jpg" alt="My Image" /> <span>Outro</span>',
			],
			[
				'<p><b>This is bold</b>. <i>This is italics</i><img src="image.jpg" class="header-footer-img"/></p>',
				'<b>This is bold</b>. <i>This is italics</i> <img src="image.jpg" />',
			],
			[
				'<p><img src="my-image.jpg" alt="My Image" class="header-footer-img"/></p>',
				'<img src="my-image.jpg" alt="My Image">',
			],
			[
				'<p><div class="alternate"><img src="my-image.jpg" alt="My Image" class="alternate header-footer-img"/></div></p>',
				'<img src="my-image.jpg" alt="My Image" class="alternate" />',
			],
			[
				'<p><span>Nothing</span></p>',
				'<span>Nothing</span>',
			],
			[
				'',
				'',
			],
			[
				'<p><a href="#"><img src="my-image.jpg" alt="My Image" class="header-footer-img"/></a></p>',
				'<a href="#"><img src="my-image.jpg" alt="My Image" /></a>',
			],
			[
				'<p><div class="alternate"><a href="#"><img src="my-image.jpg" alt="My Image" class="alternate header-footer-img"/></a></div></p>',
				'<a href="#"><img src="my-image.jpg" alt="My Image" class="alternate" /></a>',
			],
		];
	}

	/**
	 * @testWith [true]
	 *           [false]
	 */
	public function test_fix_header_footer_keeps_empty_elements_closed( bool $legacy ) {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false' );

		$html = $this->misc->fix_header_footer( '<div><span class="icon"></span><img src="my-image.jpg" alt="My Image" /></div>' );

		$this->assertStringContainsString( '<span class="icon"></span>', Kses::parse( $html ) );
	}

	/**
	 * Check if our HTML DOM manipulator correctly changes local URLs to Paths
	 *
	 * @since 4.0
	 */
	public function test_fix_header_footer_path() {

		$html = $this->misc->fix_header_footer( '<img src="' . PDF_PLUGIN_URL . 'src/assets/images/cap-paws-sitting.png" alt="My Image" />' );
		$this->assertFalse( strpos( PDF_PLUGIN_URL, $html ) );

		$html = $this->misc->fix_header_footer( '<img src="http://test.com/image.png" alt="My Image" />' );
		$minified_html = $this->minify( $html );
		$this->assertEqualHTML( '<p><img src="http://test.com/image.png" alt="My Image" class="header-footer-img"/></p>', $minified_html );
	}

	public function test_convert_url_to_path_finds_files_in_allowed_folders() {
		$this->assertSame( PDF_PLUGIN_DIR . 'src/assets/images/cap-paws-sitting.png', $this->misc->convert_url_to_path( PDF_PLUGIN_URL . 'src/assets/images/cap-paws-sitting.png' ) );

		$upload = wp_upload_dir();
		$file   = $upload['path'] . '/gfpdf-' . uniqid() . '.png';
		touch( $file );

		try {
			$this->assertSame( $file, $this->misc->convert_url_to_path( $upload['url'] . '/' . wp_basename( $file ) ) );
		} finally {
			unlink( $file );
		}
	}

	public function test_convert_url_to_path_ignores_a_scheme_differing_from_the_request() {
		$path = PDF_PLUGIN_DIR . 'src/assets/images/cap-paws-sitting.png';
		$url  = PDF_PLUGIN_URL . 'src/assets/images/cap-paws-sitting.png';

		foreach ( [ 'http', 'https' ] as $scheme ) {
			$this->assertSame( $path, $this->misc->convert_url_to_path( set_url_scheme( $url, $scheme ) ), $scheme );
		}

		$upload = wp_upload_dir();
		$file   = $upload['path'] . '/gfpdf-' . uniqid() . '.png';
		touch( $file );

		try {
			$this->assertSame( $file, $this->misc->convert_url_to_path( set_url_scheme( $upload['url'], 'https' ) . '/' . wp_basename( $file ) ) );
		} finally {
			unlink( $file );
		}
	}

	public function test_convert_url_to_path_refuses_files_outside_allowed_folders() {
		$upload = wp_upload_dir();
		$dir    = get_temp_dir() . 'gfpdf-outside-' . uniqid();
		$file   = $dir . '/image.png';
		wp_mkdir_p( $dir );
		touch( $file );
		$link = $upload['basedir'] . '/gfpdf-link-' . uniqid() . '.png';
		symlink( $file, $link );

		try {
			if ( $this->is_allowed_local_file( $dir ) ) {
				$this->markTestSkipped( 'The temp folder is inside an allowed folder' );
			}

			$this->assertFalse( $this->misc->convert_url_to_path( $file ) );

			$this->assertFalse( $this->misc->convert_url_to_path( $upload['baseurl'] . '/' . str_repeat( '../', 20 ) . ltrim( $file, '/' ) ) );

			/* A symlink inside an allowed folder may point anywhere, e.g. a Composer-installed plugin */
			$this->assertSame( $link, $this->misc->convert_url_to_path( $upload['baseurl'] . '/' . wp_basename( $link ) ) );

			add_filter(
				'gfpdf_allowed_local_folders',
				function ( $folders ) use ( $dir ) {
					return array_merge( $folders, [ $dir, [ 'nested' ], null, '' ] );
				}
			);

			$this->assertSame( $file, $this->misc->convert_url_to_path( $file ) );
		} finally {
			unlink( $link );
			unlink( $file );
			rmdir( $dir );
		}
	}

	public function test_convert_entry_upload_url_to_path_maps_the_gravity_forms_upload_folder() {
		$dir      = get_temp_dir() . 'gfpdf-gf-out-' . uniqid();
		$file     = $dir . '/image.png';
		$outside  = get_temp_dir() . 'gfpdf-gf-outside-' . uniqid() . '.png';
		$url      = 'http://example.org/qa-gf-out/image.png';
		$entry_id = random_int( 100000, 999999 );
		wp_mkdir_p( $dir );
		touch( $file );
		touch( $outside );

		gform_update_meta(
			$entry_id,
			\GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $url ),
			[
				'path' => $dir,
				'url'  => 'http://example.org/qa-gf-out',
			],
			1
		);

		try {
			if ( $this->is_allowed_local_file( $dir ) ) {
				$this->markTestSkipped( 'The temp folder is inside an allowed folder' );
			}

			$this->assertFalse( $this->misc->convert_url_to_path( $url ) );
			$this->assertSame( $file, $this->misc->convert_entry_upload_url_to_path( $url, $entry_id ) );
			$this->assertFalse( $this->misc->convert_entry_upload_url_to_path( 'http://example.org/qa-gf-out/../' . wp_basename( $outside ), $entry_id ) );

			/* Other files still map through the usual folders */
			$plugin_file = PDF_PLUGIN_DIR . 'src/assets/images/cap-paws-sitting.png';
			$this->assertSame( $plugin_file, $this->misc->convert_entry_upload_url_to_path( PDF_PLUGIN_URL . 'src/assets/images/cap-paws-sitting.png', $entry_id ) );
		} finally {
			unlink( $outside );
			unlink( $file );
			rmdir( $dir );
		}
	}

	public function test_get_entry_upload_folders_returns_the_recorded_folders_not_already_allowed() {
		$entry_id = random_int( 100000, 999999 );
		$base     = 'http://example.org/qa-gf-out/';
		$uploads  = wp_upload_dir()['basedir'] . '/gravity_forms/qa';
		$recorded = [
			'one.png'    => '/srv/gf-out',
			'two.png'    => '/srv/gf-out',
			'three.png'  => '/srv/gf-other',
			'inside.png' => $uploads,
		];

		/* unrecorded.png has no upload record, so Gravity Forms falls back to its own folder inside uploads */
		foreach ( $recorded as $file => $path ) {
			gform_update_meta( $entry_id, \GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $base . $file ), [ 'path' => $path, 'url' => $base ], 1 );
		}

		$form  = [
			'id'     => 1,
			'fields' => [
				new \GF_Field_FileUpload( [ 'id' => 1 ] ),
				new \GF_Field_FileUpload( [ 'id' => 2, 'multipleFiles' => true ] ),
				new \GF_Field_Text( [ 'id' => 3 ] ),
			],
		];
		$entry = [
			'id' => $entry_id,
			'1'  => $base . 'one.png',
			'2'  => wp_json_encode( [ $base . 'two.png', $base . 'three.png', $base . 'inside.png', $base . 'unrecorded.png', 'not a url' ] ),
			'3'  => 'http://example.org/qa-gf-text/four.png',
		];

		$this->assertSame( [ '/srv/gf-out/', '/srv/gf-other/' ], $this->misc->get_entry_upload_folders( $form, $entry ) );
		$this->assertSame( [], $this->misc->get_entry_upload_folders( $form, [ 'id' => 0 ] + $entry ) );
		$this->assertSame( [], $this->misc->get_entry_upload_folders( [], $entry ) );
	}

	public function test_get_entry_upload_folders_includes_image_hopper_fields() {
		$entry_id = random_int( 100000, 999999 );
		$url      = 'http://example.org/qa-gf-out/hopper.png';
		$hopper   = new class( [ 'id' => 1 ] ) extends \GF_Field_FileUpload {
			public $type = 'image_hopper';
		};
		gform_update_meta( $entry_id, \GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $url ), [ 'path' => '/srv/gf-hopper', 'url' => 'http://example.org/qa-gf-out' ], 1 );

		$this->assertSame( [ '/srv/gf-hopper/' ], $this->misc->get_entry_upload_folders( [ 'fields' => [ $hopper ] ], [ 'id' => $entry_id, '1' => wp_json_encode( [ $url ] ) ] ) );
	}

	public function test_convert_url_to_path_never_stats_a_stream_wrapper() {
		stream_wrapper_register( 'gfpdftest', Recording_Stream_Wrapper::class );
		Recording_Stream_Wrapper::$stats = [];

		try {
			$this->assertFalse( $this->misc->convert_url_to_path( 'gfpdftest://host/image.png' ) );
			$this->assertSame( [], Recording_Stream_Wrapper::$stats );
		} finally {
			stream_wrapper_unregister( 'gfpdftest' );
		}
	}

	public function test_convert_url_to_path_follows_a_symlinked_uploads_folder() {
		$dir  = get_temp_dir() . 'gfpdf-uploads-' . uniqid();
		$link = get_temp_dir() . 'gfpdf-uploads-link-' . uniqid();
		wp_mkdir_p( $dir );
		touch( $dir . '/image.png' );
		symlink( $dir, $link );

		$filter = function ( $upload ) use ( $link ) {
			$upload['basedir'] = $link;
			$upload['baseurl'] = 'http://example.org/uploads';

			return $upload;
		};
		add_filter( 'upload_dir', $filter );

		try {
			$this->assertSame( $link . '/image.png', $this->misc->convert_url_to_path( 'http://example.org/uploads/image.png' ) );
		} finally {
			remove_filter( 'upload_dir', $filter );
			unlink( $link );
			unlink( $dir . '/image.png' );
			rmdir( $dir );
		}
	}

	/**
	 * @testWith [""]
	 *           ["/"]
	 */
	public function test_allowed_local_folders_include_the_site_root_above_a_wordpress_subdirectory( $home_suffix ) {
		$folders = $this->misc->get_allowed_local_folders();
		$root    = trailingslashit( dirname( wp_normalize_path( ABSPATH ) ) );
		$this->assertNotContains( $root, $folders );

		$home = get_option( 'home' );
		add_filter(
			'pre_option_home',
			function () use ( $home, $home_suffix ) {
				return $home . $home_suffix;
			}
		);
		add_filter(
			'pre_option_siteurl',
			function () use ( $home ) {
				return $home . '/' . wp_basename( ABSPATH );
			}
		);

		$this->assertContains( $root, $this->misc->get_allowed_local_folders() );
	}

	public function test_is_allowed_local_file_only_accepts_parent_segments_it_can_resolve() {
		$uploads = wp_upload_dir()['basedir'];

		$this->assertFalse( $this->is_allowed_local_file( $uploads . '/../../../missing/../image.png' ) );
		$this->assertTrue( $this->is_allowed_local_file( PDF_PLUGIN_DIR . 'src/../src/assets/images/cap-paws-sitting.png' ) );
		$this->assertTrue( $this->is_allowed_local_file( $uploads . '/missing/image.png' ) );
	}

	private function is_allowed_local_file( $path ) {
		$method = new \ReflectionMethod( $this->misc, 'is_allowed_local_file' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( $this->misc, $path );
	}

	public function test_convert_path_to_url_keeps_slash_after_home_url() {
		$this->assertSame( home_url( '/wp-includes/file.js' ), $this->misc->convert_path_to_url( ABSPATH . 'wp-includes/file.js' ) );
		$this->assertSame( home_url( '/' ), $this->misc->convert_path_to_url( ABSPATH ) );
		$this->assertSame( home_url( '/' ), $this->misc->convert_path_to_url( untrailingslashit( ABSPATH ) ) );
	}

	public function test_convert_path_to_url_keeps_slash_after_site_url() {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$script_filename = $_SERVER['SCRIPT_FILENAME'] ?? null;

		/* WordPress in its own directory, so the home path doesn't contain ABSPATH */
		add_filter(
			'pre_option_siteurl',
			static function () {
				return 'http://example.org/wp';
			}
		);
		$_SERVER['SCRIPT_FILENAME'] = '/srv/site/wp/index.php';

		try {
			$this->assertSame( '/srv/site/', get_home_path() );
			$this->assertSame( 'http://example.org/wp/wp-includes/file.js', $this->misc->convert_path_to_url( ABSPATH . 'wp-includes/file.js' ) );
			$this->assertSame( 'http://example.org/wp/', $this->misc->convert_path_to_url( untrailingslashit( ABSPATH ) ) );
		} finally {
			$_SERVER['SCRIPT_FILENAME'] = $script_filename;
		}
	}

	/**
	 * Check that we can push an associated array item onto the beginning of an existing array
	 *
	 * @since 4.0
	 */
	public function test_array_unshift_assoc() {
		$array = [
			'item1' => 'Yes',
			'item2' => 'Maybe',
			'item3' => 'I do not know',
		];

		$test = $this->misc->array_unshift_assoc( $array, 'item0', 'No' );

		$this->assertEquals( 'No', reset( $test ) );
		$this->assertEquals( 'Yes', next( $test ) );
		$this->assertEquals( 'I do not know', end( $test ) );
	}

	/**
	 * Test we are correctly stripping an extension from the end of a string
	 *
	 * @param  $expected
	 * @param  $string
	 * @param  $type
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_remove_extension_from_string
	 */
	public function test_remove_extension_from_string( $expected, $string, $type ) {
		$this->assertEquals( $expected, $this->misc->remove_extension_from_string( $string, $type ) );
	}

	/**
	 * Data provider for our remove_extension_from_string method
	 *
	 * @return array
	 *
	 * @since  4.0
	 */
	public function provider_remove_extension_from_string() {
		return [
			[ 'mydocument', 'mydocument.pdf', '.pdf' ],
			[ 'mydocument', 'mydocument.jpg', '.Jpg' ],
			[ 'mydocument.pdf', 'mydocument.pdf', '.pda' ],
			[ 'Helper_Document', 'Helper_Document.php', '.php' ],
			[ 'カタ_Document', 'カタ_Document.php', '.php' ],
			[ 'カタ_Document', 'カタ_Document.excel', '.excel' ],
			[ 'Working', 'Working.excel', '.excel' ],
			[ 'Working_漢字', 'Working_漢字.pdf', '.pdf' ],
		];
	}

	/**
	 * Test we correctly convert our v3 config data into the appropriate value
	 *
	 * @param  $expected
	 * @param  $value
	 *
	 * @since        4.0
	 *
	 * @dataProvider provider_update_deprecated_config
	 */
	public function test_update_deprecated_config( $expected, $value ) {
		$this->assertEquals( $expected, $this->misc->update_deprecated_config( $value ) );
	}

	/**
	 * Data provider for testing update_deprecated_config()
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function provider_update_deprecated_config() {
		return [
			[ 'Yes', true ],
			[ 'No', false ],
			[ null, null ],
			[ 'Other', 'Other' ],
			[ [ 1, 2, 3 ], [ 1, 2, 3 ] ],
			[ 'true', 'true' ],
			[ 'false', 'false' ],
		];
	}

	/**
	 * Check our contrast checker returns the correct contrasting colours
	 *
	 * @param string $expected The results we expect
	 * @param string $hexcolor The colour to test
	 *
	 * @dataProvider provider_get_contrast
	 * @since        4.0
	 */
	public function test_get_contrast( $expected, $hexcolor ) {
		$this->assertEquals( $expected, $this->misc->get_contrast( $hexcolor ) );
	}

	/**
	 * Data provider for testing get_contrast() method
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function provider_get_contrast() {
		return [
			[ '#FFF', '#000000' ],
			[ '#FFF', '#000' ],
			[ '#FFF', '#222' ],
			[ '#FFF', '#068a2b' ],
			[ '#FFF', '#a70404' ],
			[ '#000', '#fff' ],
			[ '#000', '#FFFFFF' ],
			[ '#000', '#999' ],
			[ '#000', '#EEE' ],
			[ '#000', '#CCC' ],
		];
	}

	/**
	 * Check our contrast checker returns the correct contrasting colours
	 *
	 * @param string  $expected The results we expect
	 * @param string  $hexcolor The colour to test
	 * @param integer $diff     Whether to go lighter or darker
	 *
	 * @dataProvider provider_change_brightness
	 * @since        4.0
	 */
	public function test_change_brightness( $expected, $hexcolor, $diff ) {
		$this->assertEquals( $expected, $this->misc->change_brightness( $hexcolor, $diff ) );
	}

	/**
	 * Data provider for testing provider_change_brightness() method
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function provider_change_brightness() {
		return [
			[ '#0a0a0a', '#000000', 10 ],
			[ '#0a0a0a', '#000', 10 ],
			[ '#181818', '#222', -10 ],
			[ '#2c2c2c', '#222', 10 ],
			[ '#fefefe', '#CCC', 50 ],
			[ '#9a9a9a', '#CCC', -50 ],
			[ '#ffffff', '#FFFFFF', 25 ],
			[ '#e6e6e6', '#FFF', -25 ],
		];
	}

	/**
	 * Test the basics of the evaluate_conditional_logic() method
	 * when used with show/hide logic
	 *
	 * @since 4.0
	 */
	public function test_evaluate_conditional_logic() {
		$data = $this->create_form_and_entries();

		$logic['actionType'] = 'show';

		$this->assertTrue( $this->misc->evaluate_conditional_logic( $logic, $data['entry'] ) );

		$logic['actionType'] = 'hide';

		$this->assertFalse( $this->misc->evaluate_conditional_logic( $logic, $data['entry'] ) );
	}

	/**
	 * Verify conditional_logic_passes() honours the `conditional` toggle as the source of
	 * truth for whether conditional-logic gating runs.
	 *
	 * Regression coverage for the case where the user disables the toggle in the UI but
	 * a stale `conditionalLogic` rules array remains in the saved settings — the runtime
	 * must not reject entries against rules the UI says are off.
	 *
	 * @since 6.14.3
	 */
	public function test_conditional_logic_passes() {
		$data             = $this->create_form_and_entries();
		$entry            = $data['entry'];
		$entry['form_id'] = $data['form']['id'];

		$failing_rules = [
			'actionType' => 'show',
			'logicType'  => 'all',
			'rules'      => [
				[
					'fieldId'  => '1',
					'operator' => 'is',
					'value'    => 'this-will-never-match',
				],
			],
		];

		$passing_rules = [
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

		/* Toggle off + stale failing rules → passes (the bug we are fixing) */
		$this->assertTrue(
			$this->misc->conditional_logic_passes(
				[ 'conditional' => '', 'conditionalLogic' => $failing_rules ],
				$entry
			),
			'Toggle off with stale failing rules must pass — UI says conditional logic is disabled.'
		);

		/* Toggle off + passing rules → still passes (toggle short-circuits before evaluation) */
		$this->assertTrue(
			$this->misc->conditional_logic_passes(
				[ 'conditional' => '', 'conditionalLogic' => $passing_rules ],
				$entry
			)
		);

		/* Toggle on + passing rules → passes */
		$this->assertTrue(
			$this->misc->conditional_logic_passes(
				[ 'conditional' => '1', 'conditionalLogic' => $passing_rules ],
				$entry
			)
		);

		/* Toggle on + failing rules → fails */
		$this->assertFalse(
			$this->misc->conditional_logic_passes(
				[ 'conditional' => '1', 'conditionalLogic' => $failing_rules ],
				$entry
			)
		);

		/* No conditional logic rules at all → passes regardless of toggle */
		$this->assertTrue( $this->misc->conditional_logic_passes( [ 'conditional' => '1' ], $entry ) );
		$this->assertTrue( $this->misc->conditional_logic_passes( [], $entry ) );

		/* Legacy settings (no `conditional` key) fall back to evaluating the rules */
		$this->assertTrue(
			$this->misc->conditional_logic_passes( [ 'conditionalLogic' => $passing_rules ], $entry ),
			'Legacy settings without the toggle should evaluate the rules normally.'
		);
		$this->assertFalse(
			$this->misc->conditional_logic_passes( [ 'conditionalLogic' => $failing_rules ], $entry ),
			'Legacy settings without the toggle should still reject entries against failing rules.'
		);
	}

	/**
	 * Ensure we correctly return an appropriate class name based on the file path given
	 *
	 * @param string $expected The expected value
	 * @param string $file     The test path
	 *
	 * @dataProvider provider_get_config_class_name
	 *
	 * @since        4.0
	 */
	public function test_get_config_class_name( $expected, $file ) {
		global $gfpdf;

		$this->assertEquals( $expected, $gfpdf->templates->get_config_class_name( $file ) );
	}

	/**
	 * Data provider for our get_config_class_name() test
	 *
	 * @return array
	 *
	 * @since 4.0
	 */
	public function provider_get_config_class_name() {
		return [
			[ 'Manage_Document', '/path/to/templates/manage-document.php' ],
			[ 'Manage_Document', '/path/to/templates/manage_document.php' ],
			[ 'Manage_Document', '/path/to/templates/manage document.php' ],
			[ 'Superawesome_Working_Directory', '/my/path/superawesome-working-directory.php' ],
			[ 'Template', 'template.php' ],
		];
	}

	/**
	 * Check we correctly parse the hex code and spit out the correct background and border values
	 *
	 * @param string $expected
	 * @param string $hex
	 *
	 * @dataProvider provider_get_background_and_border_contrast
	 *
	 * @since        4.0
	 */
	public function test_get_background_and_border_contrast( $expected, $hex ) {
		$contrast = $this->misc->get_background_and_border_contrast( $hex );

		$this->assertEquals( $expected[0], $contrast['background'] );
		$this->assertEquals( $expected[1], $contrast['border'] );
	}

	/**
	 * Our test data for the get_background_and_border_contrast() method
	 *
	 * @return array
	 */
	public function provider_get_background_and_border_contrast() {
		return [
			[ [ '#ebebeb', '#c3c3c3' ], '#FFFFFF' ],
			[ [ '#ebebeb', '#c3c3c3' ], '#FFF' ],
			[ [ '#141414', '#3c3c3c' ], '#000000' ],
			[ [ '#141414', '#3c3c3c' ], '#000' ],
			[ [ '#e82828', '#ff5050' ], '#d41414' ],
			[ [ '#295399', '#517bc1' ], '#153f85' ],
			[ [ '#5cbb50', '#349328' ], '#70cf64' ],
			[ [ '#dfdfdf', '#b7b7b7' ], '#f3f3f3' ],
		];
	}

	/**
	 * Check we are correctly getting our form fields by ID
	 *
	 * @since 4.0
	 */
	public function test_get_fields_sorted_by_id() {

		/* Check for non-existent form */
		$this->assertSame( 0, count( $this->misc->get_fields_sorted_by_id( 0 ) ) );

		/* Check for real form and verify the results */
		$form = $GLOBALS['GFPDF_Test']->form['all-form-fields'];

		$fields = $this->misc->get_fields_sorted_by_id( $form['id'] );

		$this->assertEquals( 56, count( $fields ) );
		$this->assertEquals( 'Section Break', $fields[10]->label );
	}

	/**
	 * Check if our backwards compatible settings conversion works correctly
	 *
	 * @since 4.0
	 */
	public function test_backwards_compat_conversion() {
		$settings = [
			'irrelevant' => 'Yes',
		];

		/* Check all the defaults work as expected */
		$compat = $this->misc->backwards_compat_conversion( $settings, [], [] );

		$this->assertCount( 8, $compat );
		$this->assertArrayNotHasKey( 'irrelevant', $compat );
		$this->assertFalse( $compat['premium'] );
		$this->assertFalse( $compat['rtl'] );
		$this->assertFalse( $compat['security'] );
		$this->assertFalse( $compat['pdfa1b'] );
		$this->assertFalse( $compat['pdfx1a'] );
		$this->assertEquals( '', $compat['pdf_password'] );
		$this->assertEquals( '', $compat['pdf_privileges'] );
		$this->assertEquals( 96, $compat['dpi'] );

		/* Check all the settings get correctly converted */
		$settings = [
			'advanced_template' => 'Yes',
			'rtl'               => 'Yes',
			'image_dpi'         => 300,
			'security'          => 'Yes',
			'password'          => 'password',
			'privileges'        => 'privileges',
			'format'            => 'PDFX1A',
		];

		$compat = $this->misc->backwards_compat_conversion( $settings, [], [] );

		$this->assertTrue( $compat['premium'] );
		$this->assertTrue( $compat['rtl'] );
		$this->assertTrue( $compat['security'] );
		$this->assertFalse( $compat['pdfa1b'] );
		$this->assertTrue( $compat['pdfx1a'] );
		$this->assertEquals( 'password', $compat['pdf_password'] );
		$this->assertEquals( 'privileges', $compat['pdf_privileges'] );
		$this->assertEquals( 300, $compat['dpi'] );
	}

	/**
	 * Check if our backwards compatible output functions work correctly
	 *
	 * @since 4.0
	 */
	public function test_backwards_compat_output() {
		$this->assertEquals( 'save', $this->misc->backwards_compat_output() );
		$this->assertEquals( 'view', $this->misc->backwards_compat_output( 'display' ) );
		$this->assertEquals( 'download', $this->misc->backwards_compat_output( 'download' ) );
	}

	/**
	 * Check our recursive in_array() method works as expected
	 *
	 * @param boolean $expected
	 * @param boolean $strict
	 * @param mixed   $needle
	 * @param array   $haystack
	 *
	 * @dataProvider provider_in_array
	 *
	 * @since        4.0
	 */
	public function test_in_array( $expected, $strict, $needle, $haystack ) {
		$this->assertSame( $expected, $this->misc->in_array( $needle, $haystack, $strict ) );
	}

	public function provider_in_array() {
		return [

			/* basic multi-dimensional search */
			[
				true,
				true,
				'find me',
				[
					'item 1',
					'item 2',
					'item 3' => [ 'test', 'find me' ],
					'item 4',
				],
			],

			/* type check (strict) */
			[
				false,
				true,
				20,
				[
					'item 1',
					'item 2' => [ 'stuff', 'here', [ '20' ] ],
					'item 3',
				],
			],

			/* type check (not strict) */
			[
				true,
				false,
				20,
				[
					'item 1',
					'item 2' => [ 'stuff', 'here', [ '20' ] ],
					'item 3',
				],
			],

			/* deep multi-dimensional array */
			[
				true,
				true,
				'Find Me',
				[
					'item 1' => [ 'hi', 'how', 'are', [ 'you' => [ 'going' ] ] ],
					'item 2' => [ 'stuff', 'here', [ 'Find Me' ] ],
					'item 3',
				],
			],

			/* deep multi-dimensional array */
			[
				true,
				true,
				'Find Me',
				[
					'item 1' => [ 'hi', 'how', 'are', [ 'you' => [ 'going' => [ 'Find Me' ] ] ] ],
					'item 2' => [ 'stuff', 'here', [ 'wow' ] ],
					'item 3',
				],
			],

			/* ensure case sensitive match */
			[
				false,
				true,
				'find me',
				[
					'item 1',
					'item 2' => [ 'stuff', 'here', [ 'Find Me' ] ],
					'item 3',
				],
			],
		];
	}

	/**
	 * Test that the everything inside a directory gets removed
	 *
	 * @since 4.0
	 */
	public function test_cleanup_dir() {

		/* Create our test data */
		$data = \GPDFAPI::get_data_class();
		$path = $data->template_location .'folder/';
		wp_mkdir_p( $path );
		touch( $path . 'test' );

		/* Ensure it created correctly */
		$this->assertFileExists( $path . 'test' );

		/* Run our test */
		$this->misc->cleanup_dir( $path );

		/* Check the file was deleted but the directory still exists */
		$this->assertFileDoesNotExist( $path . 'test' );
		$this->assertDirectoryExists( $path );

		rmdir( $path );

		/* Verify we cannot delete folders outside those the plugin manages */
		$path = sys_get_temp_dir() . '/folder/';
		wp_mkdir_p( $path );
		touch( $path . 'test' );
		$this->assertFileExists( $path . 'test' );

		$this->misc->cleanup_dir( $path );

		$this->assertFileExists( $path . 'test' );
		unlink( $path . 'test' );
		rmdir( $path );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_create_mpdf_cache_folders() {
		$cache = \GPDFAPI::get_data_class()->mpdf_tmp_location . '/mpdf';

		wp_mkdir_p( $cache );
		$this->misc->rmdir( $cache );
		$this->assertDirectoryDoesNotExist( $cache );

		$this->misc->create_mpdf_cache_folders();
		$this->assertDirectoryExists( $cache . '/ttfontdata' );

		/* Folders that already exist are left as they are */
		touch( $cache . '/ttfontdata/dejavusans.mtx.json' );
		$this->misc->create_mpdf_cache_folders();
		$this->assertFileExists( $cache . '/ttfontdata/dejavusans.mtx.json' );

		unlink( $cache . '/ttfontdata/dejavusans.mtx.json' );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_get_tmp_locations() {
		$data = \GPDFAPI::get_data_class();

		/* mPDF's tempDir is the tmp folder by default, so it isn't listed twice */
		$this->assertSame( [ $data->template_tmp_location ], $this->misc->get_tmp_locations() );

		$mpdf_tmp_location       = $data->mpdf_tmp_location;
		$data->mpdf_tmp_location = '/srv/pdf-tmp';

		$outside = $this->misc->get_tmp_locations();

		/* Only the cache is mPDF's, so a parent of tmp/ lists the cache beside it, not the parent */
		$data->mpdf_tmp_location = dirname( $data->template_tmp_location );

		$parent = $this->misc->get_tmp_locations();

		/* A Windows-style path to tmp/ is still inside it */
		$data->mpdf_tmp_location = str_replace( '/', '\\', $data->template_tmp_location ) . 'mpdf';

		$windows = $this->misc->get_tmp_locations();

		$data->mpdf_tmp_location = $mpdf_tmp_location;

		$this->assertSame( [ $data->template_tmp_location, '/srv/pdf-tmp/mpdf' ], $outside );
		$this->assertSame( [ $data->template_tmp_location, dirname( $data->template_tmp_location ) . '/mpdf' ], $parent );
		$this->assertSame( [ $data->template_tmp_location ], $windows );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_rmdir_refuses_a_folder_sharing_the_name_prefix() {
		global $gfpdf;

		$sibling = untrailingslashit( $gfpdf->data->template_location ) . '-sibling';
		wp_mkdir_p( $sibling );

		try {
			$this->assertInstanceOf( \WP_Error::class, $this->misc->rmdir( $sibling ) );
		} finally {
			rmdir( $sibling );
		}
	}

	public function test_rmdir_only_deletes_the_mpdf_cache_of_a_folder_outside_tmp() {
		$data   = \GPDFAPI::get_data_class();
		$saved  = $data->mpdf_tmp_location;
		$folder = get_temp_dir() . 'gfpdf-mpdf-' . wp_generate_password( 8, false );

		wp_mkdir_p( $folder . '/mpdf/ttfontdata' );
		wp_mkdir_p( $folder . '/other-app' );
		$data->mpdf_tmp_location = $folder;

		try {
			$this->assertInstanceOf( \WP_Error::class, $this->misc->rmdir( $folder . '/other-app' ) );
			$this->assertDirectoryExists( $folder . '/other-app' );

			$this->assertTrue( $this->misc->rmdir( $folder . '/mpdf/ttfontdata' ) );
			$this->assertDirectoryDoesNotExist( $folder . '/mpdf/ttfontdata' );
		} finally {
			$data->mpdf_tmp_location = $saved;
			@rmdir( $folder . '/other-app' ); //phpcs:ignore
			@rmdir( $folder . '/mpdf/ttfontdata' ); //phpcs:ignore
			@rmdir( $folder . '/mpdf' ); //phpcs:ignore
			@rmdir( $folder ); //phpcs:ignore
		}
	}

	/**
	 * @since 6.18.0
	 */
	public function test_is_directory_writable() {
		$tmp = \GPDFAPI::get_data_class()->template_tmp_location;

		$this->assertTrue( $this->misc->is_directory_writable( $tmp ) );
		$this->assertSame( [], glob( $tmp . '.gfpdf-write-test-*' ) );

		$this->assertFalse( $this->misc->is_directory_writable( $tmp . 'does-not-exist' ) );
	}

	/**
	 * @since 6.18.0
	 */
	public function test_create_folder_protects_a_recreated_tmp_folder() {
		$tmp = \GPDFAPI::get_data_class()->template_tmp_location;

		$this->misc->rmdir( $tmp );

		$this->assertTrue( $this->misc->create_folder( $tmp . 'f00d1234/' ) );
		$this->assertDirectoryExists( $tmp . 'f00d1234' );
		$this->assertFileExists( $tmp . '.htaccess' );
		$this->assertFileExists( $tmp . 'index.html' );

		$this->assertFalse( $this->misc->create_folder( $tmp . '.htaccess/sub' ) );

		/* A folder that already existed is left to the installer */
		wp_delete_file( $tmp . '.htaccess' );
		$this->assertTrue( $this->misc->create_folder( $tmp . 'f00d1234/' ) );
		$this->assertFileDoesNotExist( $tmp . '.htaccess' );

		$this->misc->protect_tmp_folder();
		$this->misc->rmdir( $tmp . 'f00d1234' );
	}

	public function test_rmdir() {
		/* Create our test data */
		$data = \GPDFAPI::get_data_class();
		$path = $data->template_location .'folder/';
		wp_mkdir_p( $path );
		touch( $path . 'test' );

		/* Ensure it created correctly */
		$this->assertFileExists( $path . 'test' );

		/* Run our test but don't delete the top-level folder */
		$this->misc->rmdir( $path, false );

		$this->assertFileDoesNotExist( $path . 'test' );
		$this->assertDirectoryExists( $path );

		/* Setup and run out test again, but delete the top-level directory as well */
		touch( $path . 'test' );

		/* Ensure it created correctly */
		$this->assertFileExists( $path . 'test' );

		/* Run our test and delete the top-level folder */
		$this->misc->rmdir( $path );

		$this->assertFileDoesNotExist( $path . 'test' );
		$this->assertDirectoryDoesNotExist( $path );

		/* Verify we cannot delete folders outside those the plugin manages */
		$path = sys_get_temp_dir() . '/folder/';
		wp_mkdir_p( $path );
		$this->assertDirectoryExists( $path );

		$results = $this->misc->rmdir( $path );
		$this->assertSame( 'gfpdf_rmdir_directory_not_approved', $results->get_error_code() );

		$this->assertDirectoryExists( $path );
		rmdir( $path );
	}

	/**
	 * @since 6.16.0
	 */
	public function test_is_secondary_network_site_single_site() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Not running single site tests' );
		}

		$this->assertFalse( $this->misc->is_secondary_network_site( 'gravity-pdf/pdf.php' ) );
	}

	/**
	 * @since 6.16.0
	 */
	public function test_is_secondary_network_site_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Not running multisite tests' );
		}

		$plugin          = 'gravity-pdf/pdf.php';
		$network_plugins = [ $plugin => time() ];

		/* Fake the network-activated plugin list without touching the shared option */
		$filter = static function () use ( &$network_plugins ) {
			return $network_plugins;
		};
		add_filter( 'pre_site_option_active_sitewide_plugins', $filter );

		/* The primary site is never treated as secondary, even when the plugin is network activated */
		$this->assertFalse( $this->misc->is_secondary_network_site( $plugin ) );

		/* Pose as a secondary site — we only read a network option, so no real blog is needed */
		switch_to_blog( PHP_INT_MAX );

		/* Secondary site, plugin not network activated */
		$network_plugins = [];
		$this->assertFalse( $this->misc->is_secondary_network_site( $plugin ) );

		/* Secondary site, plugin network activated */
		$network_plugins = [ $plugin => time() ];
		$this->assertTrue( $this->misc->is_secondary_network_site( $plugin ) );

		restore_current_blog();
		remove_filter( 'pre_site_option_active_sitewide_plugins', $filter );
	}
}

/* Records each path PHP stats through it */
class Recording_Stream_Wrapper {
	/** @var resource|null */
	public $context;

	/** @var string[] */
	public static $stats = [];

	public function url_stat( $path, $flags ) {
		self::$stats[] = $path;

		return false;
	}
}
