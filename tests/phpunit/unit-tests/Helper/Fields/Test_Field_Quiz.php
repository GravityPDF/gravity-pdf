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
}
