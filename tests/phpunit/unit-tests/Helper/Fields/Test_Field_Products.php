<?php

declare( strict_types=1 );

namespace GFPDF\Helper\Fields;

use WP_UnitTestCase;
use GPDFAPI;
use GFAPI;

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2022, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * @group   helper
 * @group   fields
 */
class Test_Field_Products extends WP_UnitTestCase {

	/**
	 * @var array
	 */
	public $form;

	/**
	 * @var Field_Product
	 */
	public $pdf_field;

	/**
	 * @var array
	 */
	public $entry;

	public function set_up() {
		parent::set_up();

		$this->form  = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
		$this->entry = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];

		$form_id                = GFAPI::add_form( $this->form );
		$this->entry['form_id'] = $form_id;
		$entry_id               = GFAPI::add_entry( $this->entry );
		$this->pdf_field        = new Field_Products( new \GF_Field_Product(), GFAPI::get_entry( $entry_id ), GPDFAPI::get_form_class(), GPDFAPI::get_misc_class() );
	}

	public function test_value() {
		$value = $this->pdf_field->value();

		$this->assertNotEmpty( $value['products'] );
		$this->assertArrayHasKey( 'name', $value['products'][34] );
		$this->assertArrayHasKey( 'price', $value['products'][34] );
		$this->assertArrayHasKey( 'price_unformatted', $value['products'][34] );
		$this->assertArrayHasKey( 'options', $value['products'][34] );
		$this->assertArrayHasKey( 'quantity', $value['products'][34] );
		$this->assertArrayHasKey( 'subtotal', $value['products'][34] );
		$this->assertArrayHasKey( 'subtotal_formatted', $value['products'][34] );
	}

	public function test_html() {
		$html = $this->pdf_field->html();

		$this->assertStringContainsString( '<li>Product Options for Basic Product: Option 2</li>', $html );
		$this->assertStringContainsString( 'Calculation Price', $html );
		$this->assertStringContainsString( '<li>Option for Calculation Price: Cal - Option 1</li>', $html );
		$this->assertStringContainsString( '<td class="grandtotal_amount totals">$860.25</td>', $html );
	}

	/**
	 * @testWith [true]
	 *           [false]
	 */
	public function test_v3_html_keeps_empty_elements_closed( bool $legacy ) {
		add_filter( 'wp_kses_force_legacy_parser', $legacy ? '__return_true' : '__return_false' );

		$products                         = \GFCommon::get_product_fields( $this->form, $this->entry );
		$products['products'][34]['name'] = '<span class="icon"></span>';

		$this->store_product_info( $products );

		$pdf_field = new Field_V3_Products( new \GF_Field_Product(), $this->pdf_field->entry, GPDFAPI::get_form_class(), GPDFAPI::get_misc_class() );

		$this->assertStringContainsString( '<span class="icon"></span>', $pdf_field->html() );
	}

	public function test_labels_in_html() {
		$products = \GFCommon::get_product_fields( $this->form, $this->entry );
		$products['products'][34]['name'] = '<em>Product Basic</em>';
		$products['products'][34]['options'][0]['option_label'] = '<img src="#"> Option 2';

		$this->store_product_info( $products );

		$html = $this->pdf_field->html();

		$this->assertStringContainsString( '<em>Product Basic</em>', $html );
		$this->assertStringContainsString( '<li><img src="#"> Option 2</li>', $html );
		$this->assertStringContainsString( 'Calculation Price', $html );
		$this->assertStringContainsString( '<li>Option for Calculation Price: Cal - Option 1</li>', $html );
		$this->assertStringContainsString( '<td class="grandtotal_amount totals">$860.25</td>', $html );
	}

	public function test_html_with_an_option_missing_its_price() {
		$products = \GFCommon::get_product_fields( $this->form, $this->entry );
		$products['products'][34]['price']               = '$10.00';
		$products['products'][34]['quantity']            = 3;
		$products['products'][34]['options'][0]['price'] = '';

		$this->store_product_info( $products );

		$html = $this->pdf_field->html();

		$this->assertStringContainsString( '<td class="textright">$10.00</td>', $html );
	}

	private function store_product_info( array $products ) {
		$use_choice_text = true;
		$use_admin_label = false;
		gform_update_meta( $this->pdf_field->entry['id'], "gform_product_info_{$use_choice_text}_{$use_admin_label}", $products, $this->form['id'] );
	}

}
