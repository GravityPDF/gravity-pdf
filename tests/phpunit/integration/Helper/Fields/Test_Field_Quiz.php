<?php

declare( strict_types=1 );

namespace GFPDF\Helper\Fields;

use GPDFAPI;
use WP_UnitTestCase;

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * @group   helper
 * @group   fields
 */
class Test_Field_Quiz extends WP_UnitTestCase {

	/**
	 * @testWith [true]
	 *           [false]
	 */
	public function test_html_keeps_empty_elements_closed( bool $legacy ) {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false' );

		add_filter(
			'gform_entry_field_value',
			function () {
				return '<span class="icon"></span>Answer';
			}
		);

		$form      = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
		$entry     = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$pdf_field = new Field_Quiz( \GFAPI::get_field( $form, 24 ), $entry, GPDFAPI::get_form_class(), GPDFAPI::get_misc_class() );

		$this->assertStringContainsString( '<span class="icon"></span>Answer', $pdf_field->html() );
	}

	public function test_html_loads_local_icon_from_disk() {
		$upload = wp_upload_dir();
		$icon   = '/gravityformsquiz-' . uniqid() . '.png';
		$path   = $upload['basedir'] . $icon;
		touch( $path );

		try {
			$html = $this->html_with_icon( $upload['baseurl'] . $icon );
		} finally {
			unlink( $path );
		}

		$this->assertStringContainsString( 'src="' . $path . '"', $html );
		$this->assertStringContainsString( 'class="gf-quiz-img"', $html );
	}

	public function test_html_keeps_icon_url_when_symlinked_outside_allowed_folders() {
		$upload = wp_upload_dir();
		$icon   = '/gravityformsquiz-' . uniqid() . '.png';
		$link   = $upload['basedir'] . $icon;
		$url    = $upload['baseurl'] . $icon;
		$target = tempnam( get_temp_dir(), 'gfpdf' );
		symlink( $target, $link );

		try {
			if ( GPDFAPI::get_misc_class()->is_allowed_local_file( $target ) ) {
				$this->markTestSkipped( 'The temp folder is inside an allowed folder' );
			}

			$html = $this->html_with_icon( $url );
		} finally {
			unlink( $link );
			unlink( $target );
		}

		$this->assertStringContainsString( 'src="' . $url . '"', $html );
	}

	public function test_html_keeps_external_icon_url() {
		$url = 'https://cdn.example.net/gravityformsquiz/images/red-x-icon.png';

		$this->assertStringContainsString( 'src="' . $url . '"', $this->html_with_icon( $url ) );
	}

	protected function html_with_icon( string $url ): string {
		$markup = static function () use ( $url ) {
			return '<div class="gquiz-field">Second Choice <img src="' . esc_url( $url ) . '" alt="Incorrect" /></div>';
		};

		add_filter( 'gform_entry_field_value', $markup );

		$form      = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
		$entry     = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$pdf_field = new Field_Quiz( \GFAPI::get_field( $form, 24 ), $entry, GPDFAPI::get_form_class(), GPDFAPI::get_misc_class() );

		return $pdf_field->html();
	}
}
