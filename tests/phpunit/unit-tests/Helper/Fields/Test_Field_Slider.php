<?php

declare( strict_types=1 );

namespace GFPDF\Helper\Fields;

use GF_Field;
use GF_Field_Slider;
use WP_UnitTestCase;

/**
 * @group   helper
 * @group   fields
 */
class Test_Field_Slider extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		if ( version_compare( \GFForms::$version, '3.3', '<' ) ) {
			$this->markTestSkipped( 'The Slider field needs Gravity Forms 3.3+' );
		}
	}

	/**
	 * @dataProvider provider_number_formats
	 */
	public function test_value_matches_entry_details( string $number_format, string $stored, string $expected ) {
		$this->assertSame( $expected, $this->slider( $number_format, $stored )->value() );
	}

	public function provider_number_formats() {
		return [
			'decimal dot'   => [ 'decimal_dot', '7', '7' ],
			'decimal comma' => [ 'decimal_comma', '7.5', '7,5' ],
			'currency'      => [ 'currency', '2500', '$2,500.00' ],
			'zero'          => [ 'decimal_dot', '0', '0' ],
		];
	}

	public function test_form_data_holds_formatted_value() {
		$data = $this->slider( 'currency', '2500' )->form_data();

		$this->assertSame( '$2,500.00', $data['field'][1] );
		$this->assertSame( '$2,500.00', $data['field']['1.Budget'] );
		$this->assertSame( '$2,500.00', $data['field']['Budget'] );
	}

	public function test_html_shows_formatted_value() {
		$this->assertStringContainsString( '$2,500.00', $this->slider( 'currency', '2500' )->html() );
	}

	public function test_html_hides_label_when_asked() {
		$this->assertStringNotContainsString( 'Budget', $this->slider( 'currency', '2500' )->html( '', false ) );
	}

	public function test_html_applies_gform_entry_field_value() {
		add_filter(
			'gform_entry_field_value',
			function( $value ) {
				return $value . ' / 10';
			}
		);

		$this->assertStringContainsString( '7 / 10', $this->slider( 'decimal_dot', '7' )->html() );
	}

	public function test_value_escapes_filtered_array() {
		add_filter(
			'gfpdf_field_value',
			function() {
				return [ '<b>7</b>' ];
			}
		);

		$this->assertSame( [ '&lt;b&gt;7&lt;/b&gt;' ], $this->slider( 'decimal_dot', '7' )->value() );
	}

	public function test_is_empty_only_without_value() {
		$this->assertTrue( $this->slider( 'decimal_dot', '' )->is_empty() );
		$this->assertFalse( $this->slider( 'decimal_dot', '0' )->is_empty() );
	}

	public function test_slider_uses_field_slider_class() {
		$this->assertInstanceOf( Field_Slider::class, $this->field_class( new GF_Field_Slider( [ 'id' => 1 ] ) ) );
	}

	public function test_other_slider_types_fall_back_to_default() {
		$this->assertInstanceOf( Field_Default::class, $this->field_class( new GF_Field( [ 'id' => 1, 'type' => 'slider' ] ) ) );
	}

	private function field_class( GF_Field $field ) {
		$entry    = [ 'id' => 0, 'form_id' => 0, '1' => '7' ];
		$products = new Field_Products( new GF_Field(), $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() );

		return \GPDFAPI::get_mvc_class( 'Model_PDF' )->get_field_class( $field, [], $entry, $products );
	}

	private function slider( string $number_format, string $value ): Field_Slider {
		$field = new GF_Field_Slider(
			[
				'id'           => 1,
				'label'        => 'Budget',
				'numberFormat' => $number_format,
			]
		);

		$entry = [
			'id'       => 0,
			'form_id'  => 0,
			'currency' => 'USD',
			'1'        => $value,
		];

		return new Field_Slider( $field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() );
	}
}
