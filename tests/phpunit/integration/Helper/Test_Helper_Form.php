<?php

declare( strict_types=1 );

namespace GFPDF\Helper;

use WP_UnitTestCase;

/**
 * @package     Gravity PDF
 * @copyright   Copyright (c) 2026, Blue Liquid Designs
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */

/**
 * @group   helper
 */
class Test_Helper_Form extends WP_UnitTestCase {

	public function test_get_file_upload_root_reads_the_entry_meta() {
		$gform    = \GPDFAPI::get_form_class();
		$url      = 'http://example.org/qa-gf-out/image.png';
		$entry_id = random_int( 100000, 999999 );
		$meta_key = \GF_Field_FileUpload::get_file_upload_path_meta_key_hash( $url );

		$this->assertNull( $gform->get_file_upload_root( $url, 0 ) );

		gform_update_meta( $entry_id, $meta_key, [ 'path' => '/srv/gf', 'url' => 'http://example.org/qa-gf-out' ], 1 );
		$this->assertSame(
			[
				'url'  => 'http://example.org/qa-gf-out/',
				'path' => '/srv/gf/',
			],
			$gform->get_file_upload_root( $url, $entry_id )
		);

		gform_update_meta( $entry_id, $meta_key, [ 'path' => '', 'url' => 'http://example.org/qa-gf-out' ], 1 );
		$this->assertNull( $gform->get_file_upload_root( $url, $entry_id ) );
	}

	public function test_process_tags_keeps_a_tag_a_merged_value_adds_as_text() {
		$form       = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
		$entry      = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$entry['1'] = '{admin_email} {Email:17} {:17}';

		$text = \GPDFAPI::get_form_class()->process_tags( 'Name: {Single Line Text:1} Form: {form_title}', $form, $entry );

		$this->assertStringContainsString( 'Form: ' . $form['title'], $text );
		$this->assertSame( $text, \GFCommon::replace_variables( $text, $form, $entry, false, false, false ) );
	}

	public function test_process_tags_keeps_a_tag_a_custom_merge_tag_adds_as_text() {
		$form  = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
		$entry = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$echo  = function ( $text, $form, $entry ) {
			$text = str_replace( '{test_echo}', 'Echo {admin_email} [caption]', $text );

			return strpos( $text, '{test_nested}' ) === false ? $text : str_replace( '{test_nested}', \GFCommon::replace_variables( '{form_title} {test_echo}', $form, $entry, false, false, false ), $text );
		};

		add_filter( 'gform_replace_merge_tags', $echo, 10, 3 );
		$text = \GPDFAPI::get_form_class()->process_tags( '{test_echo} | {test_nested} | {form_title} {unknown} <style>.a{color:red}</style>', $form, $entry );
		$again = \GFCommon::replace_variables( $text, $form, $entry, false, false, false );
		remove_filter( 'gform_replace_merge_tags', $echo );

		$this->assertSame( 'Echo {admin_email} [caption] | ' . $form['title'] . ' Echo {admin_email} [caption] | ' . $form['title'] . ' {unknown} <style>.a{color:red}</style>', str_replace( "\u{FEFF}", '', $text ) );
		$this->assertSame( $text, $again );
	}

	/**
	 * @dataProvider provider_plain_text_values
	 */
	public function test_process_tags_leaves_a_merged_value_as_is_for_plain_text( $value ) {
		$form       = $GLOBALS['GFPDF_Test']->form['all-form-fields'];
		$entry      = $GLOBALS['GFPDF_Test']->entries['all-form-fields'][0];
		$entry['1'] = $value;

		/* As the filename and passwords do */
		$text = wp_specialchars_decode( \GPDFAPI::get_form_class()->process_tags( 'Name: {Single Line Text:1}', $form, $entry, false ), ENT_QUOTES );

		$this->assertSame( 'Name: ' . $value, $text );
	}

	public function provider_plain_text_values() {
		return [
			'merge tag'                      => [ 'Report {Draft}: final' ],
			'brackets, backslash, shortcode' => [ 'pw[1]\\x [gravitypdf id="a"]' ],
		];
	}
}
