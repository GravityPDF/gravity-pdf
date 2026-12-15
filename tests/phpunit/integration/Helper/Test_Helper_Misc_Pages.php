<?php

declare( strict_types=1 );

namespace GFPDF\Helper;

use GFPDF\Statics\Kses;
use GFPDF\Tests\Integration\TestCase;

/**
 * @group helper-misc
 */
class Test_Helper_Misc_Pages extends TestCase {

	public Helper_Misc $misc;

	public function set_up(): void {
		global $gfpdf;
		parent::set_up();
		$this->misc = new Helper_Misc( $gfpdf->log, $gfpdf->gform, $gfpdf->data );
	}

	private function minify( $html ) {
		return preg_replace(
			[ '/\n/', '/\t/', '/\>\s+\</' ],
			[ '', '', '><' ],
			$html
		);
	}

	public function test_is_gfpdf_page() {
		$this->assertFalse( $this->misc->is_gfpdf_page() );

		set_current_screen( 'dashboard-user' );
		$this->assertFalse( $this->misc->is_gfpdf_page() );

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

	public function test_is_gfpdf_settings_tab() {
		$this->assertFalse( $this->misc->is_gfpdf_settings_tab( 'general' ) );

		set_current_screen( 'dashboard-user' );
		$_GET['page']    = 'gf_settings';
		$_GET['subview'] = 'PDF';

		$this->assertTrue( $this->misc->is_gfpdf_settings_tab( 'general' ) );

		$this->assertFalse( $this->misc->is_gfpdf_settings_tab( 'tools' ) );

		$_GET['tab'] = 'tools';
		$this->assertTrue( $this->misc->is_gfpdf_settings_tab( 'tools' ) );
	}

	/**
	 * @dataProvider provider_test_fix_header_footer
	 */
	public function test_fix_header_footer( $expected, $html ) {
		$test_html     = $this->misc->fix_header_footer( $html );
		$minified_html = $this->minify( $test_html );

		$this->assertEqualHTML( $expected, $minified_html );
	}

	public function provider_test_fix_header_footer(): array {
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
	public function test_fix_header_footer_keeps_empty_elements_closed( bool $legacy ): void {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false' );

		$html = $this->misc->fix_header_footer( '<div><span class="icon"></span><img src="my-image.jpg" alt="My Image" /></div>' );

		$this->assertStringContainsString( '<span class="icon"></span>', Kses::parse( $html ) );
	}

	public function test_fix_header_footer_path() {
		$html = $this->misc->fix_header_footer( '<img src="' . PDF_PLUGIN_URL . 'src/assets/images/cap-paws-sitting.png" alt="My Image" />' );
		$this->assertStringNotContainsString( PDF_PLUGIN_URL, $html  );

		$html          = $this->misc->fix_header_footer( '<img src="http://test.com/image.png" alt="My Image" />' );
		$minified_html = $this->minify( $html );
		$this->assertEqualHTML( '<p><img src="http://test.com/image.png" alt="My Image" class="header-footer-img"/></p>', $minified_html );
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
		add_filter( 'pre_option_siteurl', fn() => 'http://example.org/wp' );
		$_SERVER['SCRIPT_FILENAME'] = '/srv/site/wp/index.php';

		try {
			$this->assertSame( '/srv/site/', get_home_path() );
			$this->assertSame( 'http://example.org/wp/wp-includes/file.js', $this->misc->convert_path_to_url( ABSPATH . 'wp-includes/file.js' ) );
			$this->assertSame( 'http://example.org/wp/', $this->misc->convert_path_to_url( untrailingslashit( ABSPATH ) ) );
		} finally {
			$_SERVER['SCRIPT_FILENAME'] = $script_filename;
		}
	}
}
