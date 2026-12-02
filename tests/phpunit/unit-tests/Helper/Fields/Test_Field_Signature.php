<?php

declare( strict_types=1 );

namespace GFPDF\Helper\Fields;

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
class Test_Field_Signature extends WP_UnitTestCase {

	/**
	 * @var array
	 */
	public $form;

	/**
	 * @var \GF_Field_Signature
	 */
	public $gf_field;

	public function set_up() {
		parent::set_up();

		$this->form = $GLOBALS['GFPDF_Test']->form['all-form-fields'];

		foreach ( $this->form['fields'] as $field ) {
			if ( $field->type === 'signature' ) {
				$this->gf_field = $field;
				break;
			}
		}
	}

	/**
	 * @dataProvider provider_value_file_name
	 */
	public function test_value_file_name( $stored ) {
		$entry                        = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$entry[ $this->gf_field->id ] = $stored;

		$value = ( new Field_Signature( $this->gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() ) )->value();

		$this->assertSame( \GFFormsModel::get_upload_root() . 'signatures/signature.png', $value['path'] );
		$this->assertSame( \GFFormsModel::get_upload_url_root() . 'signatures/signature.png', $value['url'] );
	}

	public function provider_value_file_name() {
		return [
			'file name'     => [ 'signature.png' ],
			'relative path' => [ '../../signature.png' ],
			'absolute path' => [ '/tmp/signature.png' ],
			'windows path'  => [ '..\\..\\signature.png' ],
		];
	}

	public function test_html_with_windows_drive_path() {
		/* Drive letters are only allowed on Windows hosts */
		add_filter( 'gfpdf_wp_kses_allowed_pdf_protocols', fn( $protocols ) => array_merge( $protocols, range( 'a', 'z' ) ) );

		$entry = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$field = new class( $this->gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() ) extends Field_Signature {
			public function value() {
				return [
					'img' => '<img width="150" src="c:\My Documents\Images\image.jpg" />',
				];
			}

			public function is_empty() {
				return false;
			}
		};

		$html = str_replace( "\n", '', $field->html() );

		$this->assertStringContainsString( '<img src="c:\My Documents\Images\image.jpg" width="150">', $html );
	}

	public function test_html_with_windows_unc_path() {
		$entry = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$field = new class( $this->gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() ) extends Field_Signature {
			public function value() {
				return [
					'img' => '<img width="150" src="\\My Documents\Images\image.jpg" />',
				];
			}

			public function is_empty() {
				return false;
			}
		};

		$html = str_replace( "\n", '', $field->html() );

		$this->assertStringContainsString( '<img src="\\My Documents\Images\image.jpg" width="150">', $html );

		/* UNC path pointed to named drive on the network */
		$field = new class( $this->gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() ) extends Field_Signature {
			public function value() {
				return [
					'img' => '<img width="150" src="\\system07\C$\My Documents\Images\image.jpg" />',
				];
			}

			public function is_empty() {
				return false;
			}
		};

		$html = str_replace( "\n", '', $field->html() );

		$this->assertStringContainsString( '<img src="\\system07\C$\My Documents\Images\image.jpg" width="150">', $html );
	}

	public function test_html_with_linux_path() {
		$entry = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$field = new class( $this->gf_field, $entry, \GPDFAPI::get_form_class(), \GPDFAPI::get_misc_class() ) extends Field_Signature {
			public function value() {
				return [
					'img' => '<img width="150" src="/var/www/html/image.jpg" />',
				];
			}

			public function is_empty() {
				return false;
			}
		};

		$html = str_replace( "\n", '', $field->html() );

		$this->assertStringContainsString( '<img src="/var/www/html/image.jpg" width="150">', $html );
	}
}
